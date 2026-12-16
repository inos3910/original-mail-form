<?php
namespace Sharesl\Original\MailForm;
if (!defined('ABSPATH')) { exit; }

/** uploads内の保存先が、URLから直接取得できないことをHTTPで確認する。 */
class OMF_Upload_Probe
{
  const GUIDE = '管理画面の「保存先の詳細設定」でWeb公開されない場所（公開領域外の絶対パス）を指定するか、wp-config.php に OMF_PRIVATE_UPLOAD_DIR を定義してください。NginxではURLの直接アクセス拒否をサーバー設定で行う必要があります。';

  public static function url(string $base): string
  {
    $uploads = wp_upload_dir(null, false);
    $root = rtrim((string) (realpath($uploads['basedir']) ?: $uploads['basedir']), '/\\');
    if (!str_starts_with($base . '/', $root . '/') || $base === $root) {
      throw new \RuntimeException('保存先がuploads配下ではないため、確認URLを作れません。');
    }
    $relative = array_map('rawurlencode', explode('/', trim(substr($base, strlen($root)), '/')));
    return rtrim($uploads['baseurl'], '/') . '/' . implode('/', $relative);
  }

  /** 合格時は何も返さない。公開されている・確認できない場合は例外。 */
  public static function verify(string $base): void
  {
    $url = self::url($base);
    $token = bin2hex(random_bytes(16));
    $name = 'omf-access-check-' . bin2hex(random_bytes(8)) . '.txt';
    $file = $base . '/' . $name;
    if (file_put_contents($file, $token, LOCK_EX) === false) {
      throw new \RuntimeException('Web公開の確認用ファイルを作成できません。書き込み権限を確認してください。');
    }
    try {
      chmod($file, 0644); // Webサーバーが読める状態で、拒否設定が効いているかを確認する。
      // 自サイトへのループバック確認。送るのは乱数トークンだけで秘密は含まないため、証明書検証は行わない。
      $response = wp_remote_get($url . '/' . $name, ['timeout' => 10, 'sslverify' => false, 'headers' => ['Cache-Control' => 'no-cache']]);
    } finally {
      if (is_file($file) && !unlink($file)) {
        throw new \RuntimeException('Web公開の確認用ファイルを削除できません。' . $name . ' を手動で削除してください。');
      }
    }
    if (is_wp_error($response)) {
      throw new \RuntimeException('保存先がWeb公開されないか確認できませんでした（' . $response->get_error_message() . '）。' . self::GUIDE);
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    if ($status >= 500 || $status < 100) {
      throw new \RuntimeException('保存先がWeb公開されないか確認できませんでした（HTTP ' . $status . '）。' . self::GUIDE);
    }
    if ($status >= 200 && $status < 300 && str_contains((string) wp_remote_retrieve_body($response), $token)) {
      throw new \RuntimeException('保存先がWeb公開されています。URLから直接ファイルを取得できました。' . self::GUIDE);
    }
  }
}
