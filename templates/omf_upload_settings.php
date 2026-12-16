<?php
if (!defined('ABSPATH')) { exit; }
$storage = \Sharesl\Original\MailForm\OMF_Upload_Directory::inspect();
$fixed = defined('OMF_PRIVATE_UPLOAD_DIR');
?>
<section class="omf-upload-settings" aria-labelledby="omf-upload-title">
  <h2 id="omf-upload-title">添付ファイルの保存先</h2>
  <p>フォームの添付ファイルを、通常は wp-content/uploads 内の専用フォルダに保管します。アクセス拒否ファイル（.htaccess・index.php）を置き、作成時と設定保存時にURLから直接取得できないことをHTTPで確認します。</p>
  <dl>
    <dt>状態</dt>
    <dd><?php
      if ($storage['error'] !== '') { $state = '使用不可：設定を確認してください'; }
      elseif ($storage['needs_check'] && !$storage['verified']) { $state = '未確認（作成時にWeb公開されないか確認します）'; }
      elseif ($storage['exists']) { $state = $storage['needs_check'] ? '作成済み（Web公開されないことを確認済み）' : '作成済み'; }
      else { $state = '未作成（添付の初回保存時に作成）'; }
      echo esc_html($state);
    ?></dd>
    <dt>フォルダ名<?php echo $storage['exists'] ? '' : '（予定）'; ?></dt>
    <dd><code><?php echo esc_html($storage['path'] !== '' ? basename(str_replace('\\', '/', rtrim($storage['path'], '/\\'))) : '未設定'); ?></code></dd>
  </dl>
  <?php if ($storage['error'] !== '') : ?>
    <p class="omf-upload-settings__error" role="alert"><?php echo esc_html($storage['error']); ?></p>
  <?php endif; ?>
  <?php if ($storage['warning'] !== '') : ?>
    <p class="omf-upload-settings__warning" role="status"><?php echo esc_html($storage['warning']); ?></p>
  <?php endif; ?>
  <p class="description">掃除や参照ではフォルダを作成しません。配送待ち・保存対象の添付が残っている場合は、フォルダを移動・削除しないでください。</p>
  <p class="description">uploads内に置いた場合、Apacheでは .htaccess でも拒否します。Nginxでは .htaccess が効かないため、確認に失敗したときは詳細設定で公開領域外のフォルダを指定するか、サーバー設定でURLの直接アクセスを拒否してください。</p>
  <details>
    <summary>保存先の詳細設定</summary>
    <p>サーバー管理者向けの設定です。空欄ならuploads内に自動作成します。uploads配下を指定した場合はHTTPで直接取得できないことを確認し、確認できないときは保存しません。それ以外の公開領域は指定できません。公開ディレクトリ、別サイト、別名URLからも配信されない場所（公開領域外の絶対パス）を指定することもできます。サーバーのすべての公開設定をプラグインだけで確認することはできません。</p>
    <p>公開領域外の保存先を指定する場合や、確認に失敗する場合は、サーバー側の設定（Nginxでは直接アクセスの拒否）が必要です。</p>
    <?php if ($fixed) : ?>
      <dl>
        <dt>保存先の絶対パス</dt>
        <dd><code><?php echo esc_html($storage['path'] ?: '未設定'); ?></code></dd>
      </dl>
      <p>保存先はサーバー設定で固定されています。変更はサーバー管理者に依頼してください。</p>
    <?php else : ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="omf_save_upload_directory">
        <?php wp_nonce_field('omf_save_upload_directory'); ?>
        <label for="omf-upload-directory">保存先の絶対パス</label>
        <input type="text" id="omf-upload-directory" name="omf_upload_directory" value="<?php echo esc_attr($storage['path']); ?>" class="large-text code" aria-describedby="omf-upload-directory-help" autocomplete="off" spellcheck="false">
        <p id="omf-upload-directory-help" class="description">親フォルダを事前に用意してください。空欄で保存するとuploads内に自動作成し、Web公開の確認を行います。uploads配下以外では設定の保存だけではフォルダを作成しません。添付が残っている間は別の保存先へ切り替えできません。</p>
        <?php submit_button('添付ファイルの保存先を設定', 'secondary', 'omf_upload_submit'); ?>
      </form>
    <?php endif; ?>
  </details>
</section>
