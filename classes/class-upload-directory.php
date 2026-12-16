<?php
namespace Sharesl\Original\MailForm;
if (!defined('ABSPATH')) { exit; }

/** 保存先の選定・検証。参照時にはファイルやオプションを作らない。 */
class OMF_Upload_Directory
{
  const OPTION = 'omf_private_upload_directory';
  const VERIFIED = 'omf_private_upload_directory_verified';
  const TEMP_WARNING = '保存先が一時フォルダです。サーバーの掃除で添付が削除される可能性があります。保存先の詳細設定で、空欄（uploads内に自動作成）または永続的なフォルダを指定し直してください。添付が残っている間は切り替えできないため、配送待ちの添付がなくなってから変更してください。';

  public static function public_roots(): array
  {
    $roots = [ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? '', $_SERVER['CONTEXT_DOCUMENT_ROOT'] ?? ''];
    // Herd/Valetは親ディレクトリ全体とリンク先もサイトとして配信する。
    $configs = [dirname(PHP_BINARY, 2) . '/config/valet'];
    if (defined('VALET_HOME_PATH')) { $configs[] = VALET_HOME_PATH; }
    if (!empty($_SERVER['HERD_HOME'])) { $configs[] = $_SERVER['HERD_HOME'] . '/config/valet'; }
    foreach (array_unique($configs) as $config) {
      if (!is_readable($config . '/config.json')) { continue; }
      $settings = json_decode(file_get_contents($config . '/config.json'), true);
      foreach ($settings['paths'] ?? [] as $path) {
        if (!is_string($path)) { continue; }
        $roots[] = $path;
        foreach (glob(rtrim($path, '/\\') . '/*') ?: [] as $site) {
          if (is_link($site) && is_dir($site)) { $roots[] = $site; }
        }
      }
    }
    return array_filter(array_unique(array_merge($roots, (array) apply_filters('omf_additional_public_directories', []))));
  }

  private static function inside(string $path, string $root): bool
  {
    $root = rtrim($root, '/\\');
    return $path === $root || str_starts_with($path . '/', $root . '/');
  }

  /** wp_upload_dir() の basedir（実パス）。参照時にフォルダは作らない。 */
  private static function uploads_base(): string
  {
    $uploads = wp_upload_dir(null, false);
    if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['basedir'])) {
      throw new \RuntimeException('uploadsフォルダを特定できません。保存先の詳細設定で保存先を指定してください。');
    }
    return rtrim(realpath($uploads['basedir']) ?: $uploads['basedir'], '/\\');
  }

  /** uploadsの配下（uploads自身は不可）か。該当する保存先はHTTP確認が必要。 */
  public static function requires_probe(string $resolved): bool
  {
    try { $base = self::uploads_base(); } catch (\RuntimeException $e) { return false; }
    return $resolved !== $base && self::inside($resolved, $base);
  }

  /** 初回作成・設定保存の直前に、未作成のuploadsを用意する（uploads配下を指定する場合だけ）。 */
  public static function prepare(string $value): void
  {
    $uploads = wp_upload_dir(null, false);
    $raw = rtrim((string) ($uploads['basedir'] ?? ''), '/\\');
    if ($raw !== '' && !is_dir($raw) && ($value === '' || str_starts_with(rtrim($value, '/\\'), $raw . '/'))) { wp_mkdir_p($raw); }
  }

  public static function validate(string $path): string
  {
    if ($path === '' || str_contains($path, "\0") || preg_match('~[\r\n]~', $path) || !preg_match('~^(?:/|[A-Za-z]:[/\\\\])~', $path) || preg_match('~(?:^|[/\\\\])\.{1,2}(?:[/\\\\]|$)~', $path)) {
      throw new \RuntimeException('保存先は「.」「..」を含まない絶対パスで指定してください。');
    }
    $path = rtrim($path, '/\\');
    $parent = realpath(dirname($path));
    if ($path === '' || !$parent || !is_dir($parent) || is_link($path) || (file_exists($path) && !is_dir($path))) {
      throw new \RuntimeException('保存先の親フォルダが存在しないか、保存先がフォルダ以外・シンボリックリンクです。');
    }
    $resolved = is_dir($path) ? realpath($path) : $parent . '/' . basename($path);
    foreach (self::public_roots() as $root) {
      $root = realpath($root);
      if (!$root || !self::inside($resolved, $root)) { continue; }
      // uploads配下はHTTP確認を条件に許可する。それ以外の公開領域は拒否。
      if (!self::requires_probe($resolved) || !self::inside(self::uploads_base(), $root)) {
        throw new \RuntimeException('公開領域内の保存先は使用できません。サイトの配信対象外の場所を指定するか、uploads配下（Web公開の確認が必要）を指定してください。');
      }
    }
    return $resolved;
  }

  public static function suggested(): string
  {
    $path = self::uploads_base() . '/omf-private-' . substr(hash('sha256', ABSPATH), 0, 16);
    $path = self::validate($path);
    if (!is_writable(is_dir($path) ? $path : dirname($path))) {
      throw new \RuntimeException('uploads内に保存先を作成できません。書き込み権限を確認するか、保存先の詳細設定で保存先を指定してください。');
    }
    return $path;
  }

  public static function selected(): string
  {
    if (defined('OMF_PRIVATE_UPLOAD_DIR')) { return (string) OMF_PRIVATE_UPLOAD_DIR; }
    $saved = get_option(self::OPTION, '');
    if (is_string($saved) && $saved !== '') { return $saved; }
    // オプション導入前の添付を優先。危険な保存先でも黙って別の場所へ切り替えない。
    $old = dirname(rtrim(ABSPATH, '/\\')) . '/omf-' . substr(hash('sha256', ABSPATH), 0, 16);
    if (is_dir($old) && (glob($old . '/*', GLOB_ONLYDIR) ?: []) !== []) { return $old; }
    return self::suggested();
  }

  /** 保存先が一時フォルダ配下か。サーバーの掃除で添付が消える可能性がある。 */
  public static function is_temporary(string $path): bool
  {
    $path = rtrim($path, '/\\');
    $real = realpath($path) ?: ((realpath(dirname($path)) ?: dirname($path)) . '/' . basename($path));
    foreach ([get_temp_dir(), ini_get('upload_tmp_dir'), sys_get_temp_dir(), '/tmp', '/var/tmp'] as $temp) {
      $temp = is_string($temp) && $temp !== '' ? realpath($temp) : false;
      if ($temp && rtrim($temp, '/\\') !== '' && self::inside($real, $temp)) { return true; }
    }
    return false;
  }

  public static function inspect(): array
  {
    $path = '';
    try {
      $path = self::validate(self::selected());
      $probe = self::requires_probe($path);
      return [
        'path' => $path, 'exists' => is_dir($path), 'error' => '', 'needs_check' => $probe,
        'verified' => $probe && get_option(self::VERIFIED, '') === $path,
        'warning' => self::is_temporary($path) ? self::TEMP_WARNING : '',
      ];
    } catch (\RuntimeException $e) {
      return ['path' => $path, 'exists' => is_dir($path), 'error' => $e->getMessage(), 'needs_check' => false, 'verified' => false, 'warning' => ''];
    }
  }

  public static function resolve(bool $create = false): string
  {
    if ($create) { self::prepare(self::selected()); }
    $base = self::validate(self::selected());
    $probe = self::requires_probe($base);
    if (!$create) {
      if ($probe && get_option(self::VERIFIED, '') !== $base) {
        throw new \RuntimeException('保存先がWeb公開されないか未確認です。管理画面の保存先設定を保存し直してください。');
      }
      return is_dir($base) ? $base : '';
    }
    // 確認は初回作成時と未確認のときだけ。確認済みの既存フォルダでは毎回しない。
    self::provision($base, $probe && !(get_option(self::VERIFIED, '') === $base && is_dir($base)));
    if (!defined('OMF_PRIVATE_UPLOAD_DIR')) {
      update_option(self::OPTION, $base, false);
      if (get_option(self::OPTION) !== $base) { throw new \RuntimeException('添付保存先の設定を保存できません。'); }
    }
    return $base;
  }

  /** 保存先の作成・保護と、必要ならHTTP確認。確認に失敗した場合は設定を保存しない。 */
  public static function provision(string $base, bool $verify): void
  {
    if ((!is_dir($base) && !mkdir($base, 0700)) || !is_writable($base)) {
      throw new \RuntimeException('添付保存先を作成できません。書き込み権限を確認してください。');
    }
    if (!chmod($base, 0700)) { throw new \RuntimeException('添付保存先の権限を制限できません。'); }
    OMF_Upload_Protection::apply($base);
    if (!$verify) { return; }
    OMF_Upload_Probe::verify($base);
    update_option(self::VERIFIED, $base, false);
    if (get_option(self::VERIFIED) !== $base) { throw new \RuntimeException('Web公開の確認結果を保存できません。'); }
  }
}
