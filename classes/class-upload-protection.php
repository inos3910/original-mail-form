<?php
namespace Sharesl\Original\MailForm;
if (!defined('ABSPATH')) { exit; }

/** 保存先に置く保護・説明ファイル。内容が違う既存ファイルは上書きしない。 */
class OMF_Upload_Protection
{
  // 1.2.0 までの説明文。既存フォルダを使えなくしないよう、同一内容なら互換として受け入れる。
  private static function legacy_readme(): string
  {
    return "Original Mail Form の非公開添付ファイル保存先です。\nサイト識別子: " . substr(hash('sha256', ABSPATH), 0, 16) . "\n一時添付・配送待ち・保存設定により保持する添付を管理します。\n管理画面の「メールフォーム → 設定 → 一般 → 添付ファイルの保存先」で確認できます。\n使用中のファイルを移動・削除しないでください。\nWeb配信対象外に配置してください。.htaccess はApache向けの追加対策です。Nginxでは別途サーバー設定が必要です。\n";
  }

  private static function files(): array
  {
    return [
      '.htaccess' => "# Original Mail Form: 添付ファイルへの直接アクセスを禁止します。\nRequire all denied\n",
      'index.php' => "<?php\n// Silence is golden.\n",
      'README.txt' => "Original Mail Form の非公開添付ファイル保存先です。\nサイト識別子: " . substr(hash('sha256', ABSPATH), 0, 16) . "\n一時添付・配送待ち・保存設定により保持する添付を管理します。\n管理画面の「メールフォーム → 設定 → 一般 → 添付ファイルの保存先」で確認できます。\n使用中のファイルを移動・削除しないでください。\nuploads内に置く場合は、作成時と設定保存時にURLから直接取得できないことをHTTPで確認済みです。.htaccess と index.php は追加対策です。\nNginxでは .htaccess が効かないため、直接アクセスの拒否をサーバー設定で行う必要があります。公開領域外に置く場合はWeb配信対象外に配置してください。\n",
    ];
  }

  public static function apply(string $base): void
  {
    foreach (self::files() as $name => $content) {
      $path = $base . '/' . $name;
      $accepted = array_merge([$content], $name === 'README.txt' ? [self::legacy_readme()] : []);
      if (is_link($path) || (file_exists($path) && (!is_file($path) || !in_array(file_get_contents($path), $accepted, true)))) {
        throw new \RuntimeException('添付保存先の保護・説明ファイルが競合しています。管理者が内容を確認してください。');
      }
      if (!file_exists($path) && file_put_contents($path, $content, LOCK_EX) === false) {
        throw new \RuntimeException('添付保存先の保護・説明ファイルを作成できません。');
      }
      if (!chmod($path, 0600)) { throw new \RuntimeException('添付保存先の保護ファイルの権限を制限できません。'); }
    }
  }
}
