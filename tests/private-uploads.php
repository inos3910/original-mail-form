<?php
namespace {
  // サーバー・DBなしの境界テスト。実ファイルは指定したHerd配下だけに作る。
  $root = $argv[1] ?? '';
  $herd = realpath('/Users/Yosuke/Herd');
  if (!$herd || dirname($root) !== $herd || basename($root) !== 'omf-private-storage-check' || file_exists($root)) {
    throw new \RuntimeException('未作成の /Users/Yosuke/Herd/omf-private-storage-check を指定してください。');
  }
  mkdir($root, 0700);
  mkdir($root . '/public', 0700);
  mkdir($root . '/private', 0700);
  mkdir($root . '/temporary', 0700);
  mkdir($root . '/public/wp-content/uploads', 0700, true);
  define('ABSPATH', $root . '/public/');
  define('HOUR_IN_SECONDS', 3600);
  $GLOBALS['root'] = $root;
  $GLOBALS['options'] = [];
  $GLOBALS['fake_roots'] = true;
  $GLOBALS['extra_roots'] = [];
  $GLOBALS['can_manage'] = true;
  $GLOBALS['valid_nonce'] = true;
  $GLOBALS['checks'] = 0;
  $GLOBALS['http_mode'] = '403';
  $GLOBALS['http_calls'] = 0;
  $GLOBALS['screen_type'] = 'original_mail_forms';
  class WP_Error { public function __construct(public $code, public $message) {} public function get_error_message() { return $this->message; } }
  function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
  function update_option($key, $value, ...$args) { if (!empty($GLOBALS['fail_update'])) { return false; } $GLOBALS['options'][$key] = $value; return true; }
  function add_option($key, $value, ...$args) { if (isset($GLOBALS['options'][$key])) { return false; } $GLOBALS['options'][$key] = $value; return true; }
  function wp_cache_delete(...$args) {}
  function apply_filters($hook, $value, ...$args) { return $hook === 'omf_additional_public_directories' ? $GLOBALS['extra_roots'] : $value; }
  function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
  function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0700, true); }
  function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
  function get_current_screen() { return (object) ['post_type' => $GLOBALS['screen_type']]; }
  function wp_upload_dir($time = null, $create = true) {
    return ['basedir' => $GLOBALS['root'] . '/public/wp-content/uploads', 'baseurl' => 'https://example.test/wp-content/uploads', 'error' => $GLOBALS['upload_error'] ?? false];
  }
  // 実HTTPは使わず、URLを実ファイルへ対応させて公開・拒否・確認不能を模擬する。
  function wp_remote_get($url, $args = []) {
    $GLOBALS['http_calls']++;
    $GLOBALS['http_args'] = $args;
    $mode = $GLOBALS['http_mode'];
    if ($mode === 'error') { return new WP_Error('http_request_failed', 'ループバック接続に失敗しました'); }
    if ($mode === 'public') {
      $file = str_replace('https://example.test/wp-content/uploads', $GLOBALS['root'] . '/public/wp-content/uploads', rawurldecode($url));
      return is_file($file) ? ['code' => 200, 'body' => file_get_contents($file)] : ['code' => 404, 'body' => ''];
    }
    return ['code' => (int) $mode, 'body' => '<html>' . $mode . '</html>'];
  }
  function wp_remote_retrieve_response_code($response) { return $response['code']; }
  function wp_remote_retrieve_body($response) { return $response['body']; }
  function rmtree($path) {
    if (!is_dir($path)) { return; }
    foreach (scandir($path) as $entry) { if ($entry !== '.' && $entry !== '..') { is_dir("$path/$entry") ? rmtree("$path/$entry") : unlink("$path/$entry"); } }
    rmdir($path);
  }
  function get_temp_dir() { return $GLOBALS['root'] . '/temporary/'; }
  function sanitize_file_name($value) { return basename($value); }
  function is_wp_error($value) { return $value instanceof WP_Error; }
  function current_user_can($capability) { return $GLOBALS['can_manage']; }
  function wp_die($message, ...$args) { throw new RuntimeException($message); }
  function check_admin_referer($action) { if (!$GLOBALS['valid_nonce']) { throw new RuntimeException('nonce拒否'); } }
  function check($ok, $label) { if (!$ok) { throw new RuntimeException('FAIL: ' . $label); } $GLOBALS['checks']++; echo 'PASS: ' . $label . PHP_EOL; }
  function rejected(callable $operation) { try { $operation(); return false; } catch (RuntimeException $e) { return true; } }
  $GLOBALS['wpdb'] = new class {
    public $options = 'test_options';
    public function prepare($sql, $key, $value) { return [$key, $value]; }
    public function query($query) { [$key, $value] = $query; if (get_option($key) === $value) { unset($GLOBALS['options'][$key]); } }
  };
}
namespace Sharesl\Original\MailForm {
  // 公開領域の境界だけを模擬し、テスト用添付もHerd配下に閉じ込める。
  function file_get_contents($path, ...$args) {
    if ($GLOBALS['fake_roots'] && str_ends_with($path, '/config/valet/config.json')) { return json_encode(['paths' => [ABSPATH]]); }
    return \file_get_contents($path, ...$args);
  }
  function sys_get_temp_dir() { return $GLOBALS['root'] . '/temporary'; }
  class OMF_Config { const NAME = 'original_mail_forms'; }
  class OMF_Legacy_Uploads {
    public static function retained($id) { return $id === ($GLOBALS['retained'] ?? ''); }
    public static function discard($id) {}
  }
}
namespace {
  use Sharesl\Original\MailForm\OMF_Upload_Directory as Directory;
  use Sharesl\Original\MailForm\OMF_Upload_Lock as Lock;
  use Sharesl\Original\MailForm\OMF_Upload_Settings as Settings;
  use Sharesl\Original\MailForm\OMF_Uploads as Uploads;
  use Sharesl\Original\MailForm\OMF_Admin_Notices as Notices;
  foreach (['upload-directory', 'upload-protection', 'upload-probe', 'upload-lock', 'upload-settings', 'uploads', 'admin-notices'] as $file) { require dirname(__DIR__) . '/classes/class-' . $file . '.php'; }
  $uploads = realpath($root . '/public/wp-content/uploads');
  try {
    $planned = Directory::inspect();
    check(!$planned['exists'] && $planned['error'] === '' && $planned['path'] === $uploads . '/omf-private-' . substr(hash('sha256', ABSPATH), 0, 16) && $planned['needs_check'] && !$planned['verified'] && $planned['warning'] === '', '未作成の保存先をuploads内の専用名で案内し、未確認として扱う');
    $before = $GLOBALS['options'];
    check(Uploads::path(str_repeat('a', 40)) === '', '未作成の添付参照は空文字');
    Uploads::cleanup();
    check(!file_exists($planned['path']) && $GLOBALS['options'] === $before, '状態表示・参照・掃除でフォルダもオプションも作らない');
    foreach ([ABSPATH . 'uploads', $root . '/public', $root . '/public/../private/x', 'relative/path', $root . '/missing/child', '/', $root . "/bad\npath"] as $bad) {
      check(rejected(fn() => Directory::validate($bad)), '公開領域・相対パス・不正パスを拒否: ' . json_encode($bad));
    }
    symlink(ABSPATH, $root . '/public-alias');
    check(rejected(fn() => Directory::validate($root . '/public-alias/secret')), '親シンボリックリンク経由の公開領域を拒否');
    symlink($root . '/private', $root . '/private-alias');
    check(rejected(fn() => Directory::validate($root . '/private-alias')), '保存先自体のシンボリックリンクを拒否');
    $GLOBALS['extra_roots'] = [$root . '/private'];
    check(rejected(fn() => Directory::validate($root . '/private/secret')), '別サイト・別名公開先を追加して拒否');
    $GLOBALS['extra_roots'] = [];
    $GLOBALS['fake_roots'] = false;
    check(rejected(fn() => Directory::validate($root . '/private/secret')), '実際のHerd公開対象配下を拒否');
    $GLOBALS['fake_roots'] = true;
    $target = $root . '/private/attachments';
    check(!is_wp_error(Settings::save($target)) && !file_exists($target), '設定保存だけではフォルダを作らない');
    check(is_wp_error(Settings::save(ABSPATH . 'uploads')) && get_option(Directory::OPTION) === $target, '危険な設定を拒否し以前の値を保持');
    $GLOBALS['can_manage'] = false;
    check(rejected(fn() => Settings::handle()), '管理者権限なしの設定操作を拒否');
    $GLOBALS['can_manage'] = true;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    check(rejected(fn() => Settings::handle()), 'GETによる設定操作を拒否');
    $_SERVER['REQUEST_METHOD'] = 'POST'; $GLOBALS['valid_nonce'] = false;
    check(rejected(fn() => Settings::handle()), 'nonceなしの設定操作を拒否');
    $GLOBALS['valid_nonce'] = true;
    file_put_contents($root . '/sample.txt', 'テスト添付');
    $id = Uploads::import($root . '/sample.txt', 'sample.txt');
    check(file_get_contents(Uploads::path($id)) === 'テスト添付', '初回保存で作成して添付を参照');
    check(is_file($target . '/README.txt') && file_get_contents($target . '/.htaccess') === "# Original Mail Form: 添付ファイルへの直接アクセスを禁止します。\nRequire all denied\n", '用途説明とApacheアクセス拒否を作成');
    check((fileperms($target) & 0777) === 0700 && (fileperms(Uploads::path($id)) & 0777) === 0600, '保存先0700・添付0600に制限');
    check(is_wp_error(Settings::save($root . '/private/next')) && get_option(Directory::OPTION) === $target, '添付がある間は保存先を切り替えない');
    $GLOBALS['retained'] = $id;
    touch(dirname(Uploads::path($id)), time() - 7200); Uploads::cleanup();
    check(Uploads::path($id) !== '', '保存対象の既存添付を掃除で消さない');
    $GLOBALS['retained'] = ''; Uploads::cleanup();
    check(Uploads::path($id) === '' && is_dir($target), '古い添付を掃除して用途説明のある親を維持');
    check(!is_wp_error(Settings::save($root . '/private/next')) && is_dir($target) && !is_dir($root . '/private/next'), '空の保存先だけ切り替え、旧フォルダは自動削除しない');
    $ignored = $root . '/temporary/omf-' . substr(hash('sha256', ABSPATH), 0, 16);
    mkdir($ignored); mkdir($ignored . '/' . str_repeat('c', 40));
    unset($GLOBALS['options'][Directory::OPTION]);
    check(Directory::selected() === $uploads . '/omf-private-' . substr(hash('sha256', ABSPATH), 0, 16), '一時フォルダ内の旧フォルダは引き継がず、uploads内の自動選定にする');
    rmtree($ignored);
    $legacy = $root . '/omf-' . substr(hash('sha256', ABSPATH), 0, 16);
    mkdir($legacy); mkdir($legacy . '/' . str_repeat('b', 40));
    file_put_contents($legacy . '/' . str_repeat('b', 40) . '/old.txt', '既存添付');
    check(Uploads::path(str_repeat('b', 40)) === $legacy . '/' . str_repeat('b', 40) . '/old.txt' && !is_file($legacy . '/README.txt'), 'WordPressの1つ上の旧フォルダにある添付を移動せず読み、参照時には説明ファイルも作らない');
    check(is_wp_error(Settings::save($target)), '旧方式の添付がある場合も切り替えを拒否');
    Uploads::remove(str_repeat('b', 40));
    check(!is_wp_error(Settings::save($target)), '旧方式の添付がなくなれば切り替え可能');
    file_put_contents($target . '/.htaccess', '既存独自設定');
    check(rejected(fn() => Uploads::import($root . '/sample.txt', 'sample.txt')) && file_get_contents($target . '/.htaccess') === '既存独自設定', '保護ファイルの競合は上書きせず保存を拒否');
    check(!get_option(Lock::OPTION), '保存失敗後もロックを解放');
    file_put_contents($target . '/.htaccess', "# Original Mail Form: 添付ファイルへの直接アクセスを禁止します。\nRequire all denied\n");
    $GLOBALS['options'][Lock::OPTION] = (time() + 300) . ':別処理';
    check(is_wp_error(Settings::save($target)) && rejected(fn() => Uploads::import($root . '/sample.txt', 'sample.txt')), '設定変更と添付保存の競合を拒否');
    $GLOBALS['options'][Lock::OPTION] = (time() - 1) . ':期限切れ';
    check(!is_wp_error(Settings::save($target)), '異常終了した期限切れロックを回復');
    $GLOBALS['fail_update'] = true;
    check(is_wp_error(Settings::save($root . '/private/new')), '設定保存失敗を成功扱いしない');
    $GLOBALS['fail_update'] = false;
    // --- uploads内の保存先（OMF-022〜026） ---
    $auto = $uploads . '/omf-private-' . substr(hash('sha256', ABSPATH), 0, 16);
    $guide = static fn($e) => str_contains($e, 'OMF_PRIVATE_UPLOAD_DIR') && str_contains($e, 'Nginx');
    $GLOBALS['options'] = []; $GLOBALS['http_calls'] = 0;
    check(Directory::selected() === $auto && Directory::suggested() === $auto, '自動選定はuploads内の1候補だけ');
    $GLOBALS['upload_error'] = 'uploadsを作成できません';
    check(rejected(fn() => Directory::suggested()), 'wp_upload_dirがエラーなら自動選定を例外にする');
    $GLOBALS['upload_error'] = false;
    check(rejected(fn() => Directory::validate($uploads)) && rejected(fn() => Directory::validate($root . '/public/wp-content/plugins/x')), 'uploads自身と他の公開領域は拒否');
    check(Directory::validate($uploads . '/a') === $uploads . '/a', 'uploads直下のフォルダは公開領域内でも検証を通る（HTTP確認が別途必要）');
    file_put_contents($root . '/sample.txt', 'テスト添付');
    $id = Uploads::import($root . '/sample.txt', 'sample.txt');
    check(is_dir($auto) && file_get_contents($auto . '/index.php') === "<?php\n// Silence is golden.\n" && is_file($auto . '/.htaccess') && is_file($auto . '/README.txt'), '作成時に.htaccess・index.php・README.txtを置く');
    check(get_option(Directory::VERIFIED) === $auto && get_option(Directory::OPTION) === $auto && $GLOBALS['http_calls'] === 1, 'HTTP確認に合格して確認済みパスと設定を保存');
    check($GLOBALS['http_args']['timeout'] === 10 && $GLOBALS['http_args']['sslverify'] === false && glob($auto . '/omf-access-check-*') === [], '確認用ファイルは必ず削除する');
    Uploads::import($root . '/sample.txt', 'sample.txt');
    check($GLOBALS['http_calls'] === 1 && Uploads::path($id) !== '', '確認済みなら保存のたびにHTTP確認しない');
    unset($GLOBALS['options'][Directory::VERIFIED]);
    check(rejected(fn() => Directory::resolve()) && Uploads::path($id) === '', '未確認のuploads配下はresolve(false)で使用不可');
    check(Directory::inspect()['needs_check'] && !Directory::inspect()['verified'], '設定画面の状態は未確認');
    Uploads::import($root . '/sample.txt', 'sample.txt');
    check($GLOBALS['http_calls'] === 2 && get_option(Directory::VERIFIED) === $auto, '未確認ならresolve(true)で確認し直す');
    // 旧README（1.2.0）の既存フォルダは使用不可にしない。
    $legacy_readme = "Original Mail Form の非公開添付ファイル保存先です。\nサイト識別子: " . substr(hash('sha256', ABSPATH), 0, 16) . "\n一時添付・配送待ち・保存設定により保持する添付を管理します。\n管理画面の「メールフォーム → 設定 → 一般 → 添付ファイルの保存先」で確認できます。\n使用中のファイルを移動・削除しないでください。\nWeb配信対象外に配置してください。.htaccess はApache向けの追加対策です。Nginxでは別途サーバー設定が必要です。\n";
    file_put_contents($auto . '/README.txt', $legacy_readme); unlink($auto . '/index.php');
    Uploads::import($root . '/sample.txt', 'sample.txt');
    check(file_get_contents($auto . '/README.txt') === $legacy_readme && is_file($auto . '/index.php'), '1.2.0の説明文は上書きせず受け入れ、不足するindex.phpだけ補う');
    file_put_contents($auto . '/index.php', '独自');
    check(rejected(fn() => Uploads::import($root . '/sample.txt', 'sample.txt')) && file_get_contents($auto . '/index.php') === '独自', 'index.phpの内容が違えば上書きせず拒否');
    foreach (glob($auto . '/*', GLOB_ONLYDIR) as $dir) { rmtree($dir); }
    unlink($auto . '/index.php');
    // 公開されている・確認できない場合は保存せず、別の場所にも切り替えない。
    foreach (['public' => 'Web公開されています', 'error' => '確認できませんでした', '500' => '確認できませんでした'] as $mode => $message) {
      rmtree($auto); $GLOBALS['options'] = []; $GLOBALS['http_mode'] = $mode;
      $error = '';
      try { Uploads::import($root . '/sample.txt', 'sample.txt'); } catch (RuntimeException $e) { $error = $e->getMessage(); }
      check(str_contains($error, $message) && $guide($error) && $GLOBALS['options'] === [] && glob($auto . '/omf-access-check-*') === [], 'HTTP確認が「' . $mode . '」なら保存せずエラー・オプションを保存しない');
      $result = Settings::save('');
      check(is_wp_error($result) && str_contains($result->get_error_message(), $message) && $GLOBALS['options'] === [], '設定保存でも「' . $mode . '」ならオプションを保存しない');
    }
    foreach (['403', '404', '401'] as $mode) {
      rmtree($auto); $GLOBALS['options'] = []; $GLOBALS['http_mode'] = $mode;
      check(!is_wp_error(Settings::save('')) && get_option(Directory::OPTION) === $auto && get_option(Directory::VERIFIED) === $auto, 'HTTP ' . $mode . ' は合格として空欄保存でuploads内に作成');
    }
    $GLOBALS['http_mode'] = 'public'; $before = $GLOBALS['options'];
    check(is_wp_error(Settings::save($uploads . '/custom')) && $GLOBALS['options'] === $before && is_dir($uploads . '/custom'), '公開状態のuploads配下指定は保存せず、既存の設定を保持');
    $GLOBALS['http_mode'] = '403';
    check(!is_wp_error(Settings::save($uploads . '/custom')) && get_option(Directory::OPTION) === $uploads . '/custom' && get_option(Directory::VERIFIED) === $uploads . '/custom', 'uploads配下の指定は作成・確認して保存（空の旧保存先からも切り替え可）');
    check(is_wp_error(Settings::save($uploads)) && is_wp_error(Settings::save($root . '/public/wp-content/plugins/x')), 'uploads自身とuploads以外の公開領域は拒否');
    $calls = $GLOBALS['http_calls'];
    check(!is_wp_error(Settings::save($root . '/private/outside')) && $GLOBALS['http_calls'] === $calls && !is_dir($root . '/private/outside') && get_option(Directory::VERIFIED, '') === '', '公開領域外はHTTP確認せずパスだけ保存し、フォルダは作らない');
    // --- 一時フォルダ警告（OMF-026） ---
    check(Directory::is_temporary($root . '/temporary/x') && Directory::is_temporary('/tmp/omf') && Directory::is_temporary('/var/tmp/omf') && !Directory::is_temporary($root . '/private/x') && !Directory::is_temporary($auto), '一時フォルダ配下だけを判定（/tmp系はrealpathで吸収）');
    $GLOBALS['options'][Directory::OPTION] = $root . '/temporary/omf-saved';
    $info = Directory::inspect();
    check($info['error'] === '' && str_contains($info['warning'], '一時フォルダ') && str_contains($info['warning'], '空欄'), '一時フォルダの保存先は警告を返す（使用は止めない）');
    ob_start(); Notices::storage_warning(); $html = ob_get_clean();
    check(str_contains($html, 'notice-warning') && str_contains($html, '一時フォルダ'), 'プラグインの管理画面で警告を表示');
    $_GET = ['page' => 'omf_settings'];
    ob_start(); Notices::storage_warning(); check(ob_get_clean() === '', '設定の「一般」タブは画面内の警告と重複させない');
    $_GET = []; $GLOBALS['screen_type'] = 'post';
    ob_start(); Notices::storage_warning(); check(ob_get_clean() === '', '他の投稿タイプの画面には出さない');
    $GLOBALS['screen_type'] = 'original_mail_forms'; $GLOBALS['can_manage'] = false;
    ob_start(); Notices::storage_warning(); check(ob_get_clean() === '', '管理者権限がなければ表示しない');
    $GLOBALS['can_manage'] = true;
    $GLOBALS['options'][Directory::OPTION] = $root . '/private/ok';
    ob_start(); Notices::storage_warning(); check(ob_get_clean() === '' && Directory::inspect()['warning'] === '', '一時フォルダでなければ警告しない');
    // --- 定数指定（uploads配下でも同じ確認を行う） ---
    $constant = $uploads . '/omf-constant-check';
    define('OMF_PRIVATE_UPLOAD_DIR', $constant);
    $GLOBALS['options'] = []; $GLOBALS['http_mode'] = 'public';
    check(rejected(fn() => Uploads::import($root . '/sample.txt', 'sample.txt')) && !isset($GLOBALS['options'][Directory::VERIFIED]), '定数がuploads配下で公開されていれば保存を拒否');
    $GLOBALS['http_mode'] = '403';
    $id = Uploads::import($root . '/sample.txt', 'sample.txt');
    check(Uploads::path($id) !== '' && get_option(Directory::VERIFIED) === $constant && get_option(Directory::OPTION, '') === '', '定数がuploads配下なら確認して使用（オプションは書かない）');
    check(is_wp_error(Settings::save($root . '/private/new')) && Directory::selected() === $constant, '定数指定を優先し管理画面での変更を拒否');
    echo '非公開添付保存先テスト完了: ' . $GLOBALS['checks'] . "項目\n";
  } finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($root);
  }
}
