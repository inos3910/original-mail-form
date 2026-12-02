<?php

namespace Sharesl\Original\MailForm;

if (!defined('ABSPATH')) {
  exit;
}

use WP_Post;
use WP_Query;

class OMF_Admin
{
  use OMF_Trait_Form, OMF_Trait_Cryptor, OMF_Trait_Google_Auth, OMF_Trait_Output_Csv, OMF_Trait_Update;

  public function __construct()
  {
    // プラグインのルートパスを取得し、メインファイルのパスを設定
    $plugin_root_path = plugin_dir_path(__DIR__);
    $mainfile_path = "{$plugin_root_path}original-mail-form.php";

    // プラグイン有効化時に実行
    register_activation_hook($mainfile_path, [$this, 'set_slug_visible_for_all_users']);
    // 新規ユーザー作成時にも実行
    add_action('user_register', [$this, 'set_slug_visible_for_all_users']);

    //管理画面
    add_action('init', [$this, 'init']);
    add_action('delete_omf_old_temp_files', [$this, 'delete_omf_old_temp_files']);
    add_action('admin_init', [$this, 'redirects']);
    add_action('admin_init', [$this, 'register_omf_settings']);
    add_action('admin_init', [$this, 'register_omf_google_settings']);
    add_action('admin_init', [$this, 'register_recaptcha_settings']);
    add_action('admin_init', [$this, 'register_turnstile_settings']);
    add_filter('manage_edit-' . OMF_Config::NAME . '_columns', [$this, 'custom_posts_columns']);
    add_action('manage_' . OMF_Config::NAME . '_posts_custom_column', [$this, 'add_column'], 10, 2);
    add_action('admin_menu', [$this, 'add_admin_submenus']);
    add_action('add_meta_boxes_' . OMF_Config::NAME, [$this, 'add_meta_box_omf']);
    add_action('add_meta_boxes', [$this, 'add_meta_box_posts'], 10, 2);
    add_action('save_post', [$this, 'save_omf_custom_field']);
    add_filter('redirect_post_location', [$this, 'keep_editor_tab'], 10, 2);
    add_action('edit_form_after_title', static function () { wp_nonce_field('omf_save_meta', 'omf_meta_nonce'); });
    add_action('admin_enqueue_scripts', [$this, 'add_omf_srcs']);
    add_action('post_row_actions', [$this, 'admin_omf_data_list_row'], 10, 2);

    // CSV出力。旧URLへのPOSTもここで受ける。
    $page = sanitize_key($_GET['page'] ?? '');
    if ($page === 'omf_data' || $page === 'omf_output_data') {
      add_action('admin_init', [$this, 'output_csv']);
    }
  }

  //初期化
  public function init()
  {
    $this->create_post_type();
    $this->create_save_data_post_types();
    $this->create_media_tag_taxonomy();
    $this->schedule_cleanup_event();
  }

  //リダイレクト
  public function redirects()
  {
    $this->oauth_redirect();
    $this->disconnect_oauth_redirect();
    $this->redirect_legacy_admin_pages();
  }

  /**
   * フォーム編集のタブを保存後の画面でも維持する。
   *
   * @param string $location
   * @param integer $post_id
   * @return string
   */
  public function keep_editor_tab(string $location, int $post_id): string
  {
    if (get_post_type($post_id) !== OMF_Config::NAME) {
      return $location;
    }
    $tab = $_POST['omf_editor_tab'] ?? '';
    if (!is_string($tab) || !in_array($tab, ['fields', 'mail', 'settings'], true)) {
      return $location;
    }
    return add_query_arg('omf_tab', $tab, $location);
  }

  /**
   * CSS・JSの追加
   *
   * @return void
   */
  public function add_omf_srcs()
  {
    $this->add_omf_styles();
    $this->add_omf_scripts();
  }

  /**
   * CSSの追加
   *
   * @return void
   */
  public function add_omf_styles()
  {
    wp_enqueue_style('omf-admin-style', plugins_url('dist/css/style.css', __DIR__), [], (string) filemtime(dirname(__DIR__) . '/dist/css/style.css'));

    //送信データの場合は新規投稿ボタンを非表示にする
    global $post_type;
    if (!empty($post_type) && $this->is_omf_data_post_type($post_type)) {
      echo '<style>.wrap .wp-heading-inline + .page-title-action{display: none;}</style>';
    }
  }

  /**
   * JSを追加
   *
   * @return void
   */
  public function add_omf_scripts()
  {
    if (($_GET['page'] ?? '') === 'omf_data' && ($_GET['tab'] ?? '') === 'csv') {
      wp_enqueue_script('omf-admin-csv', plugins_url('assets/admin-csv.js', __DIR__), [], filemtime(dirname(__DIR__) . '/assets/admin-csv.js'), true);
    }
    global $post_type;
    if (!empty($post_type)) {
      if ($post_type === OMF_Config::NAME) {
        wp_enqueue_script('omf-script', plugins_url('dist/js/main.js', __DIR__), [], '1.0', true);
      }

      if ($this->is_omf_data_post_type($post_type)) {
        wp_enqueue_script('omf-data-list-script', plugins_url('dist/js/data-list.js', __DIR__), [], '1.0', true);
      }
    }
  }

  /**
   * メディアにタグを付けるためのタクソノミーを作成
   *
   * @return void
   */
  private function create_media_tag_taxonomy()
  {
    register_taxonomy(
      'media_tag',
      'attachment',
      [
        'label'        => __('Media Tags'),
        'rewrite'      => ['slug' => 'media_tag'],
        'hierarchical' => false,
      ]
    );
  }

  /**
   * メディアの一時ファイルを削除するイベントを定期実行
   *
   * @return void
   */
  private function schedule_cleanup_event()
  {
    if (!wp_next_scheduled('delete_omf_old_temp_files')) {
      wp_schedule_event(time(), 'hourly', 'delete_omf_old_temp_files');
    }
  }

  /**
   * メディア内の一時ファイルを削除する　
   *
   * @return void
   */
  public function delete_omf_old_temp_files()
  {
    $args = [
      'post_type'      => 'attachment',
      'post_status'    => 'inherit',
      'tax_query'      => [
        [
          'taxonomy' => 'media_tag',
          'field'    => 'slug',
          'terms'    => 'temporary',
        ],
      ],
      'date_query' => [
        [
          'column' => 'post_date_gmt',
          'before' => '1 hour ago',
        ],
      ],
      'posts_per_page' => -1,
    ];

    $query = new WP_Query($args);

    if ($query->have_posts()) {
      while ($query->have_posts()) {
        $query->the_post();
        wp_delete_attachment(get_the_ID(), true);
      }
      wp_reset_postdata();
    }
  }


  /**
   *メールフォーム投稿タイプを作成
   *
   * @return void
   */
  private function create_post_type()
  {
    $labels = [
      'name'                => 'メールフォーム',
      'singular_name'       => 'メールフォーム',
      'add_new'             => '新規追加',
      'add_new_item'        => '新規追加',
      'edit_item'           => 'フォームを編集',
      'new_item'            => '新規追加',
      'view_item'           => 'フォームを表示',
      'search_items'        => 'フォームを検索',
      'not_found'           => 'フォームが見つかりません',
      'not_found_in_trash'  => 'ゴミ箱に記事はありません',
      'parent_item_colon'   => ''
    ];
    $args = [
      'labels'              => $labels,
      'has_archive'         => false,
      'public'              => false,
      'exclude_from_search' => true,
      'publicly_queryable'  => false,
      'show_ui'             => true,
      'query_var'           => true,
      'rewrite'             => [
        'with_front' => false
      ],
      'capability_type'     => 'page',
      'hierarchical'        => false,
      'menu_position'       => 5,
      'menu_icon'           => 'dashicons-email',
      'show_in_rest'        => false,
      'supports'            => [
        'title'
      ]
    ];
    register_post_type(OMF_Config::NAME, $args);
  }

  /**
   * 送信データ投稿タイプを作成
   *
   * @return void
   */
  private function create_save_data_post_types()
  {
    //フォームを取得
    $mail_forms = $this->get_forms();
    if (empty($mail_forms)) {
      return;
    }

    //送信データの投稿タイプを作成
    foreach ((array)$mail_forms as $form) {
      $data_post_type = $this->get_data_post_type_by_id($form->ID);
      if (empty($data_post_type)) {
        continue;
      }

      //送信データの投稿タイプを登録
      $data_labels = [
        'name'                => "{$form->post_title} 送信データ",
        'singular_name'       => "{$form->post_title} 送信データ",
        'edit_item'           => "{$form->post_title} 送信データを編集",
        'new_item'            => '新規追加',
        'view_item'           => '送信データを表示',
        'search_items'        => '送信データを検索',
        'not_found'           => '送信データが見つかりません',
        'not_found_in_trash'  => 'ゴミ箱に送信データはありません',
      ];
      $data_args = [
        'label'               => "{$form->post_title} 送信データ",
        'labels'              => $data_labels,
        'capability_type'     => 'page',
        'public'              => false,
        'show_ui'             => true,
        'show_in_menu'        => false,
        'has_archive'         => false,
        'supports'            => ['title']
      ];
      register_post_type($data_post_type, $data_args);

      //送信データ一覧のカラムを編集
      add_filter("manage_edit-{$data_post_type}_columns", [$this, 'custom_data_columns']);
      //送信データ一覧のカラムを追加
      add_action("manage_{$data_post_type}_posts_custom_column", [$this, 'add_data_column'], 10, 2);

      //詳細ページにメタボックス追加
      add_action("add_meta_boxes_{$data_post_type}", [$this, 'add_meta_box_data_detail']);
    }
  }

  /**
   * サブメニューの追加
   *
   * @return void
   */
  public function add_admin_submenus()
  {
    $this->add_admin_setting();
    $this->add_admin_data_settings();
    $this->register_hidden_admin_pages();
  }

  /**
   * 旧URLを開ける状態で残し、メニューには出さない。
   * 未登録の管理画面は admin_init より前に拒否される。
   *
   * @return void
   */
  private function register_hidden_admin_pages(): void
  {
    $parent = 'edit.php?post_type=' . OMF_Config::NAME;
    $pages = [
      ['reCAPTCHA設定', 'manage_options', 'omf_recaptcha_settings'],
      ['Turnstile設定', 'manage_options', 'omf_turnstile_settings'],
      ['Google連携', 'manage_options', 'omf_google_settings'],
      ['プラグインの更新', 'manage_options', 'omf_update'],
      ['送信データCSV出力', 'edit_others_posts', 'omf_output_data'],
      ['送信状況', 'manage_options', 'omf-deliveries'],
    ];
    foreach ($pages as [$title, $capability, $slug]) {
      add_submenu_page($parent, $title, $title, $capability, $slug, [$this, 'load_admin_template']);
      remove_submenu_page($parent, $slug);
    }
  }

  /**
   * 設定オプションページを追加
   *
   * @return void
   */
  public function add_admin_setting()
  {
    add_submenu_page(
      'edit.php?post_type=' . OMF_Config::NAME,
      '設定',
      '設定',
      'manage_options',
      'omf_settings',
      [$this, 'load_admin_template']
    );
  }

  /**
   * 設定オプションページ 項目の登録
   *
   * @return void
   */
  public function register_omf_settings()
  {
    register_setting('omf-settings-group', 'omf_is_rest_api');
    register_setting('omf-settings-group', 'omf_retention_days', ['type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0]);
  }

  /**
   * 送信データ詳細ページにメタボックスを追加
   *
   * @param WP_Post $post
   * @return void
   */
  public function add_meta_box_data_detail(WP_Post $post)
  {
    //送信データ詳細
    add_meta_box('omf-metabox-data-detail', '送信データ詳細', [$this, 'data_detail_meta_box_callback'], $post->post_type, 'normal', 'default');
    //メモ
    add_meta_box('omf-metabox-data-memo', 'メモ', [$this, 'data_memo_meta_box_callback'], $post->post_type, 'normal', 'default');
  }

  /**
   * 送信データ詳細のメタボックス
   *
   * @param WP_Post $post
   * @return void
   */
  public function data_detail_meta_box_callback(WP_Post $post)
  {
    $all_fields = get_post_custom($post->ID);
    $form_slug = $this->get_form_slug_by_data_post_id($post->ID);
    $label = get_post_type_object($post->post_type)->label;
    $fields = $this->filter_hidden_custom_field($all_fields);
    if (!empty($fields)) { ?>
      <div class="omf-data__frame">
        <table class="omf-data__table">
          <?php
          foreach ((array)$fields as $key => $value) :
            //メモはスキップ
            if ($key === 'cf_omf_data_memo') {
              continue;
            }
          ?>
            <tr>
              <th>
                <?php
                $field_key = apply_filters('omf_data_custom_field_key_' . $form_slug, $key);
                $field_key = $this->replace_custom_field_default_key($field_key);
                echo esc_html($field_key);
                ?>
              </th>
              <td>
                <?php
                if (!empty($value)) {
                  foreach ((array)$value as $val) {
                    $unserialized = maybe_unserialize($val);
                    if (
                      is_array($unserialized) &&
                      !empty($unserialized) &&
                      !empty($unserialized['name'])
                    ) {
                ?>
                      <p>
                        <a href="<?php echo esc_url($unserialized['url']) ?>" target="_blank" rel="noopener"><?php echo esc_html($unserialized['name']) ?></a>
                      </p>
                      <?php
                      if (!empty($unserialized['src'])) {
                      ?>
                        <a href="<?php echo esc_url($unserialized['url']) ?>" target="_blank" rel="noopener">
                          <img src="<?php echo esc_url($unserialized['src']) ?>" alt="">
                        </a>
                      <?php
                      }
                      ?>
                <?php
                    } else {
                      $sanitized = sanitize_textarea_field(wp_unslash($unserialized));
                      $formatted_value = apply_filters('omf_data_custom_field_value_' . $form_slug, $sanitized, $key);
                      echo '<div class="pre">' . wp_kses_post($formatted_value) . '</div>';
                    }
                  }
                }
                ?>
              </td>
            </tr>
          <?php
          endforeach;
          ?>
        </table>
        <p>
          <a href="<?php echo esc_url(admin_url("edit.php?post_type={$post->post_type}")) ?>">→ <?php echo esc_html($label) ?>一覧へ戻る</a>
        </p>

      </div>
    <?php
    }
  }

  /**
   *メモのメタボックス
   *
   * @param WP_Post $post
   * @return void
   */
  public function data_memo_meta_box_callback(WP_Post $post)
  {
    $this->omf_meta_box_textarea($post, 'メモ', 'cf_omf_data_memo');
  }

  /**
   * 送信データの投稿IDから連携しているフォームのスラッグ名を取得
   *
   * @param integer|string $data_id
   * @return string
   */
  private function get_form_slug_by_data_post_id(int|string $data_id): string
  {
    //CFがない場合
    if (empty($data_id)) {
      return '';
    }

    //投稿タイプ名から取得
    $data_post_type = get_post_type($data_id);
    preg_match('/' . OMF_Config::DBDATA . '(\d+)/', $data_post_type, $matches);
    $form_id = $matches[1] ?? null;
    $form_slug = !empty($form_id) ? get_post_field('post_name', $form_id) : '';
    return $form_slug;
  }

  /**
   * 送信データの投稿IDから連携しているフォームのスラッグ名を取得
   *
   * @param string $post_type
   * @return integer
   */
  private function get_form_id_by_data_post_type(string $post_type): int
  {
    if (empty($post_type)) {
      return 0;
    }

    preg_match('/' . OMF_Config::DBDATA . '(\d+)/', $post_type, $matches);
    $form_id = $matches[1] ?? 0;
    return $form_id;
  }


  /**
   * プラグイン側で生成されるカスタムフィールドのキーの名前を日本語に置き換える
   *
   * @param string $field_key
   * @return string
   */
  private function replace_custom_field_default_key(string  $field_key): string
  {
    if ($field_key === 'omf_mail_title') {
      return '件名';
    }

    if ($field_key === 'omf_mail_to') {
      return '通知メール送信先';
    }

    if ($field_key === 'omf_admin_mail_sended') {
      return '通知メール';
    }

    if ($field_key === 'omf_reply_mail_sended') {
      return '自動返信メール';
    }

    if ($field_key === 'site_url') {
      return 'WEBサイトURL';
    }

    if ($field_key === 'site_name') {
      return 'WEBサイト名';
    }

    if ($field_key === 'send_datetime') {
      return '送信日時';
    }

    if ($field_key === 'mail_id') {
      return 'メールID';
    }

    if ($field_key === 'user_agent') {
      return 'OS・ブラウザ情報';
    }

    if ($field_key === 'user_ip') {
      return 'IPアドレス';
    }

    if ($field_key === 'host') {
      return 'ホスト情報';
    }

    return $field_key;
  }

  /**
   * 隠しデータはフィルタリングする
   *
   * @param array $fields
   * @return array
   */
  private function filter_hidden_custom_field(array $fields): array
  {
    if (empty($fields)) {
      return [];
    }

    $new_fields = [];
    foreach ((array)$fields as $key => $value) {
      if (!(preg_match("/^_/", $key))) {
        $new_fields[$key] = $value;
      }
    }

    return $new_fields;
  }

  /**
   * OMF用の送信データをフィルタリングする
   *
   * @param array $fields
   * @return array
   */
  private function filter_omf_field(array $fields): array
  {
    if (empty($fields)) {
      return [];
    }

    $new_fields = [];
    foreach ((array)$fields as $key => $value) {
      if (!(preg_match("/^omf_|^(site_name|site_url|user_agent|user_ip|host)$/", $key))) {
        $new_fields[$key] = $value;
      }
    }

    return $new_fields;
  }

  /**
   * 投稿タイプ一覧画面のカスタマイズ
   *
   * @param array $columns
   * @return array
   */
  public function custom_posts_columns(array $columns): array
  {
    unset($columns['author']);
    //「日時」列を最後に持ってくる為、一旦クリア
    if (isset($columns['date'])) {
      $date = $columns['date'];
      unset($columns['date']);
    }

    $columns['omf_slug']          = "スラッグ";
    $columns['omf_entry']         = "フォーム入力画面";
    $columns['omf_recaptcha']     = "reCAPTCHA設定";
    $columns['omf_save_db']       = "データベース保存";
    $columns['omf_slack']         = "Slack通知";
    $columns['omf_google_sheets'] = "Googleスプレッドシート書き込み";

    // 「日時」列を再セット
    if (isset($date)) {
      $columns['date']   = $date;
    }

    return $columns;
  }

  /**
   * 投稿タイプ一覧画面に値を出力
   *
   * @param string $column_name
   * @param integer $post_id
   * @return void
   */
  public function add_column(string $column_name, int $post_id)
  {
    //スラッグ
    if ($column_name === 'omf_slug') {
      $post = get_post($post_id);
      if (!empty($post)) {
        echo esc_html($post->post_name);
      }
    }
    //入力画面
    elseif ($column_name === 'omf_entry') {
      $entry_page = get_post_meta($post_id, 'cf_omf_screen_entry', true);
      echo esc_html($entry_page);
    }
    // reCAPTCHA設定
    elseif ($column_name === 'omf_recaptcha') {
      $is_recaptcha = get_post_meta($post_id, 'cf_omf_recaptcha', true);
      if (!empty($is_recaptcha) && $is_recaptcha == 1) {
        echo esc_html('有効');
      } else {
        echo esc_html('無効');
      }
    }
    // データベース保存
    elseif ($column_name === 'omf_save_db') {
      $is_use_db = get_post_meta($post_id, 'cf_omf_save_db', true);
      if ($is_use_db === '1') {
        echo esc_html('有効');
      } else {
        echo esc_html('無効');
      }
    }
    // Slack通知
    elseif ($column_name === 'omf_slack') {
      $is_use_db = get_post_meta($post_id, 'cf_omf_is_slack_notify', true);
      if ($is_use_db === '1') {
        echo esc_html('有効');
      } else {
        echo esc_html('無効');
      }
    }
    // Googleスプレッドシート書き込み
    elseif ($column_name === 'omf_google_sheets') {
      $is_use_db = get_post_meta($post_id, 'cf_omf_is_google_sheets', true);
      if ($is_use_db === '1') {
        echo esc_html('有効');
      } else {
        echo esc_html('無効');
      }
    }
    //それ以外
    else {
      // 何もしない
    }
  }

  /**
   * 送信データ投稿タイプ一覧画面のカスタマイズ
   *
   * @param array $columns
   * @return array
   */
  public function custom_data_columns(array $columns): array
  {
    //「日時」列クリア
    unset($columns['date']);

    global $wp_query;
    if (!empty($wp_query->posts)) {
      $_columns = [];
      foreach ($wp_query->posts as $post) {
        $custom_field_keys = get_post_custom_keys($post->ID);
        if (empty($custom_field_keys)) {
          continue;
        }

        foreach ($custom_field_keys as $key) {
          //隠しデータとメモ機能はスキップ
          if (preg_match("/^_/", $key) || $key === 'cf_omf_data_memo') {
            continue;
          }

          $form_slug = $this->get_form_slug_by_data_post_id($post->ID);
          $field_key = apply_filters('omf_data_custom_field_key_' . $form_slug, $key);
          $field_key = $this->replace_custom_field_default_key($field_key);

          $_columns[$key] = $field_key;
        }
      }

      $columns = array_merge($columns, $_columns);
    }

    return $columns;
  }

  /**
   * 送信データ投稿タイプ一覧画面に値を出力
   *
   * @param string $column_name
   * @param integer $post_id
   * @return void
   */
  public function add_data_column(string $column_name, int $post_id)
  {
    $value = get_post_meta($post_id, $column_name, false);
    if (!empty($value)) {
      foreach ((array)$value as $val) {
        if (
          is_array($val) &&
          !empty($val) &&
          !empty($val['name']) &&
          !empty($val['url'])
        ) {
          echo '<a href="' . esc_url($val['url']) . '" target="_blank" rel="noopener">' . esc_html($val['name']) . '</a>';
          if (!empty($val['src'])) {
            echo '<a href="' . esc_url($val['url']) . '" target="_blank" rel="noopener"><img src="' . esc_url($val['src']) . '"></a>';
          }
        } else {
          $sanitized = sanitize_textarea_field(wp_unslash($val));
          $form_slug  = $this->get_form_slug_by_data_post_id($post_id);
          $formatted_value = apply_filters('omf_data_custom_field_value_' . $form_slug, $sanitized, $column_name);
          echo '<div class="content">' . esc_html($formatted_value) . '</div>';
        }
      }
    }
  }

  /**
   * 引数の投稿タイプが送信データの投稿タイプかどうかの判定
   *
   * @param string $post_type
   * @return boolean
   */
  public function is_omf_data_post_type(string $post_type): bool
  {
    return !empty($post_type) && strncmp($post_type, OMF_Config::DBDATA, strlen(OMF_Config::DBDATA)) === 0;
  }

  /**
   * 送信データオプションページを追加
   *
   * @return void
   */
  public function add_admin_data_settings()
  {
    if (current_user_can('manage_options')) {
      add_submenu_page(
        'edit.php?post_type=' . OMF_Config::NAME,
        '送信データ',
        '送信データ',
        'edit_others_posts',
        'omf_data',
        [$this, 'load_admin_template']
      );
    } elseif (current_user_can('edit_others_posts')) {
      add_menu_page(
        '送信データ',
        '送信データ',
        'edit_others_posts',
        'omf_data',
        [$this, 'load_admin_template'],
        'dashicons-list-view'
      );
    } else {
      return;
    }
  }

  /**
   * 管理画面テンプレートの読み込み
   *
   * @return void
   */
  public function load_admin_template()
  {
    $slug = sanitize_key($_GET['page'] ?? '');
    $legacy = [
      'omf_recaptcha_settings' => ['omf_settings', 'recaptcha'],
      'omf_turnstile_settings' => ['omf_settings', 'turnstile'],
      'omf_google_settings' => ['omf_settings', 'google'],
      'omf_update' => ['omf_settings', 'update'],
      'omf_output_data' => ['omf_data', 'csv'],
      'omf-deliveries' => ['omf_data', 'deliveries'],
    ];
    if (isset($legacy[$slug])) {
      $_GET['tab'] = $legacy[$slug][1];
      $slug = $legacy[$slug][0];
    }
    if ($slug === 'omf_settings') {
      if (!current_user_can('manage_options')) {
        return;
      }
      $tabs = [
        'general' => '一般',
        'recaptcha' => 'reCAPTCHA',
        'turnstile' => 'Turnstile',
        'google' => 'Google連携',
        'port' => 'エクスポート・インポート',
        'update' => 'プラグインの更新',
      ];
      $files = [
        'general' => 'omf_settings.php',
        'recaptcha' => 'omf_recaptcha_settings.php',
        'turnstile' => 'omf_turnstile_settings.php',
        'google' => 'omf_google_settings.php',
        'port' => 'omf_port.php',
        'update' => 'omf_update.php',
      ];
      $tab = sanitize_key($_GET['tab'] ?? '');
      if (!isset($tabs[$tab])) {
        $tab = 'general';
      }
      $this->render_admin_tabs('設定', '設定', $tabs, $tab, 'omf_settings');
      require plugin_dir_path(__DIR__) . 'templates/' . $files[$tab];
      echo '</div></div>';
      return;
    }
    if ($slug === 'omf_data') {
      if (!current_user_can('edit_others_posts')) {
        return;
      }
      $tabs = ['list' => '一覧', 'csv' => 'CSV出力'];
      if (current_user_can('manage_options')) {
        $tabs['deliveries'] = '送信状況';
      }
      $tab = sanitize_key($_GET['tab'] ?? '');
      if (!isset($tabs[$tab])) {
        $tab = 'list';
      }
      $this->render_admin_tabs('送信データ', '送信データ', $tabs, $tab, 'omf_data');
      if ($tab === 'csv') {
        require plugin_dir_path(__DIR__) . 'templates/omf_output_data.php';
      } elseif ($tab === 'deliveries') {
        OMF_Delivery_Admin::screen();
      } else {
        require plugin_dir_path(__DIR__) . 'templates/omf_data.php';
      }
      echo '</div></div>';
      return;
    }
  }

  /**
   * 設定・送信データのページ内タブ
   *
   * @param string $title
   * @param string $label
   * @param array $tabs
   * @param string $current
   * @param string $page
   * @return void
   */
  private function render_admin_tabs(string $title, string $label, array $tabs, string $current, string $page): void
  {
    echo '<div class="wrap omf-admin-screen">';
    echo '<h1>' . esc_html($title) . '</h1>';
    OMF_Admin_Notices::show($page === 'omf_settings' ? 'settings' : 'data');
    echo '<div class="omf-editor-tabs" role="tablist" aria-label="' . esc_attr($label) . '">';
    foreach ($tabs as $key => $text) {
      $selected = $key === $current;
      echo '<a role="tab" id="omf-tab-' . esc_attr($key) . '" href="' . esc_url($this->plugin_admin_url($page, ['tab' => $key])) . '" aria-selected="' . ($selected ? 'true' : 'false') . '"' . ($selected ? ' aria-controls="omf-panel-' . esc_attr($current) . '"' : '') . '>' . esc_html($text) . '</a>';
    }
    echo '</div>';
    echo '<div class="omf-editor-panel" role="tabpanel" id="omf-panel-' . esc_attr($current) . '" aria-labelledby="omf-tab-' . esc_attr($current) . '">';
  }

  /**
   * プラグイン管理画面のURL
   *
   * @param string $page
   * @param array $args
   * @return string
   */
  private function plugin_admin_url(string $page, array $args = []): string
  {
    $args = ['page' => $page] + $args;
    if ($page === 'omf_data' && !current_user_can('manage_options')) {
      return admin_url(add_query_arg($args, 'admin.php'));
    }
    return admin_url(add_query_arg(['post_type' => OMF_Config::NAME] + $args, 'edit.php'));
  }

  /**
   * メニューから外した旧ページを、対応するタブへ移す。
   *
   * @return void
   */
  private function redirect_legacy_admin_pages(): void
  {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
      return;
    }
    $page = sanitize_key($_GET['page'] ?? '');
    $map = [
      'omf_recaptcha_settings' => ['omf_settings', 'recaptcha'],
      'omf_turnstile_settings' => ['omf_settings', 'turnstile'],
      'omf_google_settings' => ['omf_settings', 'google'],
      'omf_update' => ['omf_settings', 'update'],
      'omf_output_data' => ['omf_data', 'csv'],
      'omf-deliveries' => ['omf_data', 'deliveries'],
    ];
    if (!isset($map[$page]) || ($page === 'omf_google_settings' && isset($_GET['code']))) {
      return;
    }
    [$target, $tab] = $map[$page];
    $args = ['tab' => $tab];
    if ($page === 'omf_output_data' && isset($_GET['omf_data_id']) && is_string($_GET['omf_data_id'])) {
      $args['omf_data_id'] = sanitize_key($_GET['omf_data_id']);
    }
    if ($page === 'omf-deliveries' && isset($_GET['done'])) {
      $args['done'] = '1';
    }
    wp_safe_redirect($this->plugin_admin_url($target, $args));
    exit;
  }

  /**
   * 送信データ一覧の不要な項目を削除
   *
   * @param array $actions
   * @return array
   */
  public function admin_omf_data_list_row(array $actions): array
  {

    global $post_type;
    if (empty($post_type)) {
      return $actions;
    }

    if ($this->is_omf_data_post_type($post_type)) {
      unset($actions['edit']); //編集
      unset($actions['inline hide-if-no-js']); //クイック編集
      unset($actions['trash']); //ゴミ箱
      unset($actions['view']); //プレビュー
    }
    return $actions;
  }



  /**
   * Google連携設定オプションページ 項目の登録
   *
   * @return void
   */
  public function register_omf_google_settings()
  {
    register_setting('omf-google-settings-group', 'omf_google_client_id');
    OMF_Secrets::register_setting('omf-google-settings-group', 'omf_google_client_secret');
    register_setting('omf-google-settings-group', 'omf_google_redirect_uri');
  }

  /**
   * OAuth認証リダイレクト時にトークン生成・保存してリダイレクト
   *
   * @return void
   */
  private function oauth_redirect()
  {
    if (!current_user_can('manage_options')) { return; }
    $is_oauth_page = isset($_GET['page']) && $_GET['page'] === 'omf_google_settings' && (isset($_GET['code']) || isset($_GET['error']));
    if (!$is_oauth_page) {
      return;
    }

    $state = isset($_GET['state']) && is_string($_GET['state']) ? wp_unslash($_GET['state']) : '';
    $expected = get_transient('omf_oauth_state_' . get_current_user_id());
    if (!is_string($expected) || $state === '' || !hash_equals($expected, $state)) {
      OMF_Admin_Notices::remember('settings', 'Googleに接続できませんでした。認証の有効期限が切れたため、接続操作をやり直してください。', true);
      wp_safe_redirect($this->plugin_admin_url('omf_settings', ['tab' => 'google']));
      exit;
    }
    delete_transient('omf_oauth_state_' . get_current_user_id());
    $client_id     = get_option('omf_google_client_id');
    $client_secret = OMF_Secrets::option('omf_google_client_secret');
    $redirect_uri  = admin_url('edit.php?post_type=original_mail_forms&page=omf_google_settings');
    $success = !isset($_GET['error']) && $this->set_tokens((string) $client_id, (string) $client_secret, $redirect_uri);
    OMF_Admin_Notices::remember('settings', $success ? 'Googleに接続しました。' : 'Googleに接続できませんでした。設定を確認して再度お試しください。', !$success);

    wp_redirect($this->plugin_admin_url('omf_settings', ['tab' => 'google']));
    exit;
  }

  /**
   * OAuthを解除した後にリダイレクト
   *
   * @return void
   */
  private function disconnect_oauth_redirect()
  {
    if (!current_user_can('manage_options')) { return; }
    $is_remove_oauth_page = isset($_POST['omf_disconnect']) && $_POST['omf_disconnect'] === '1';
    if (!$is_remove_oauth_page) {
      return;
    }
    check_admin_referer('omf_disconnect');
    //OAuth接続を解除
    $this->remove_google_tokens();
    $success = !get_option('_omf_google_access_token') && !get_option('_omf_google_refresh_token');
    OMF_Admin_Notices::remember('settings', $success ? 'Googleとの接続を解除しました。' : 'Googleとの接続を解除できませんでした。再度お試しください。', !$success);
    //OAuth接続を解除したらリダイレクト
    wp_redirect($this->plugin_admin_url('omf_settings', ['tab' => 'google']));
    exit;
  }

  /**
   * reCAPTCHA設定オプションページ 項目の登録
   *
   * @return void
   */
  public function register_recaptcha_settings()
  {
    register_setting('recaptcha-settings-group', 'omf_recaptcha_site_key');
    OMF_Secrets::register_setting('recaptcha-settings-group', 'omf_recaptcha_secret_key');
    register_setting('recaptcha-settings-group', 'omf_recaptcha_score');
    register_setting('recaptcha-settings-group', 'omf_recaptcha_field_name');
  }

  /**
   * Cloudflare Turnstile設定オプションページ 項目の登録
   *
   * @return void
   */
  public function register_turnstile_settings()
  {
    register_setting('turnstile-settings-group', 'omf_turnstile_site_key');
    OMF_Secrets::register_setting('turnstile-settings-group', 'omf_turnstile_secret_key');
  }

  /**
   * カスタムフィールドの保存
   *
   * @param integer $post_id
   * @return void
   */
  public function save_omf_custom_field(int $post_id)
  {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) { return; }
    $nonce = $_POST['omf_meta_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce($nonce, 'omf_save_meta')) { return; }
    $type = get_post_type($post_id);
    if ($type !== OMF_Config::NAME && !$this->is_omf_data_post_type($type)) {
      if (isset($_POST['cf_omf_select']) && is_string($_POST['cf_omf_select'])) {
        update_post_meta($post_id, 'cf_omf_select', sanitize_text_field(wp_unslash($_POST['cf_omf_select'])));
      }
      return;
    }
    if ($this->is_omf_data_post_type($type)) {
      if (isset($_POST['cf_omf_data_memo']) && is_string($_POST['cf_omf_data_memo'])) {
        update_post_meta($post_id, 'cf_omf_data_memo', sanitize_textarea_field(wp_unslash($_POST['cf_omf_data_memo'])));
      }
      return;
    }

    $delivery_mode = OMF_Delivery_Admin::validate($post_id, wp_unslash($_POST));
    if (is_wp_error($delivery_mode)) { $this->editor_save_error($post_id, $delivery_mode->get_error_message()); }
    $builder = OMF_Form_Builder::prepare($post_id, wp_unslash($_POST));
    if (is_wp_error($builder)) {
      $detail = $builder->get_error_data();
      $position = isset($detail['field_index']) ? '項目' . ($detail['field_index'] + 1) . '：' : '';
      $this->editor_save_error($post_id, $position . $builder->get_error_message());
    }
    if (is_array($builder)) { OMF_Form_Builder::persist($post_id, $builder); }

    update_post_meta($post_id, 'cf_omf_delivery_mode', $delivery_mode);
    $this->save_single_custom_fields($post_id);
    $this->save_array_custom_fields($post_id);
    $this->save_validation_custom_fields($post_id);
  }

  /** 保存に失敗した理由を編集画面へ戻して表示する。 */
  private function editor_save_error(int $post_id, string $message): void
  {
    OMF_Admin_Notices::remember('editor_' . $post_id, 'フォーム設定を保存できませんでした。' . $message, true);
    $location = $this->keep_editor_tab(admin_url('post.php?post=' . $post_id . '&action=edit'), $post_id);
    wp_safe_redirect($location);
    exit;
  }

  /**
   * 単一データのカスタムフィールド保存
   *
   * @param integer $post_id
   * @return void
   */
  private function save_single_custom_fields(int $post_id)
  {
    //単一データのフィールド
    $update_meta_keys = [
      'cf_omf_disable_reply_mail',
      'cf_omf_reply_title',
      'cf_omf_reply_mail',
      'cf_omf_reply_to',
      'cf_omf_reply_from',
      'cf_omf_reply_from_name',
      'cf_omf_reply_address',
      'cf_omf_admin_title',
      'cf_omf_admin_mail',
      'cf_omf_admin_to',
      'cf_omf_admin_reply_to',
      'cf_omf_admin_from',
      'cf_omf_admin_from_name',
      'cf_omf_condition_id',
      'cf_omf_select',
      'cf_omf_screen_entry',
      'cf_omf_screen_confirm',
      'cf_omf_screen_complete',
      'cf_omf_recaptcha',
      'cf_omf_turnstile',
      'cf_omf_save_db',
      'cf_omf_mail_id',
      'cf_omf_is_slack_notify',
      'cf_omf_slack_channel',
      'cf_omf_data_memo',
      'cf_omf_is_google_sheets',
      'cf_omf_google_sheets_id',
      'cf_omf_google_sheets_name',
    ];

    foreach ((array)$update_meta_keys as $key) {
      if (isset($_POST[$key]) && is_string($_POST[$key])) {
        update_post_meta($post_id, $key, sanitize_textarea_field(wp_unslash($_POST[$key])));
      }
    }
    $this->save_secret_custom_fields($post_id);
  }

  /**
   * 秘密情報のカスタムフィールド保存（Slack Webhook URL）。空欄なら維持、削除チェックで削除、入力があれば置き換え
   *
   * @param integer $post_id
   * @return void
   */
  private function save_secret_custom_fields(int $post_id)
  {
    $key = 'cf_omf_slack_webhook_url';
    $input = isset($_POST[$key]) && is_string($_POST[$key]) ? esc_url_raw(trim(wp_unslash($_POST[$key]))) : '';
    $delete = ($_POST[OMF_Secrets::delete_field_name($key)] ?? '') === '1';
    OMF_Secrets::save_meta($post_id, $key, $input, $delete);
  }

  /**
   * 配列のカスタムフィールド保存
   *
   * @param integer $post_id
   * @return void
   */
  private function save_array_custom_fields(int $post_id)
  {
    //配列のフィールド
    $update_array_meta_keys = [
      'cf_omf_condition_post'
    ];
    foreach ((array)$update_array_meta_keys as $key) {
      if (isset($_POST[$key]) && is_array($_POST[$key])) {
        $raw_array = array_filter(wp_unslash($_POST[$key]), 'is_string');
        $sanitized_array = array_map('sanitize_text_field', $raw_array);
        update_post_meta($post_id, $key, $sanitized_array);
      }
    }
  }

  /**
   * バリデーションのカスタムフィールド保存
   *
   * @param integer $post_id
   * @return void
   */
  private function save_validation_custom_fields(int $post_id)
  {
    //バリデーションの場合
    $valid_key = 'cf_omf_validation';
    if (isset($_POST[$valid_key]) && is_array($_POST[$valid_key])) {
      $raw_validations = wp_unslash($_POST[$valid_key]);
      $validations     = [];
      foreach ((array)$raw_validations as $key => $value) {
        if (!is_array($value)) { continue; }
        $sanitized_validations = array_map([$this, 'sanitize_validation_custom_fields'], $value);
        if (empty($sanitized_validations) || empty($sanitized_validations['target'])) {
          continue;
        }

        $validations[] = $sanitized_validations;
      }

      update_post_meta($post_id, $valid_key, $validations);
    }
  }

  /**
   * バリデーション項目のCFをサニタイズする
   *
   * @param array|string $field
   * @return void
   */
  private function sanitize_validation_custom_fields(mixed $field)
  {
    if (is_array($field)) {
      return array_map([$this, 'sanitize_validation_custom_fields'], $field);;
    } else {
      return is_scalar($field) ? sanitize_text_field((string) $field) : '';
    }
  }

  /**
   * メールフォーム投稿ページにメタボックスを追加
   *
   * @return void
   */
  public function add_meta_box_omf()
  {
    //画面設定
    add_meta_box('omf-metabox-screen', '画面設定', [$this, 'screen_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
    //自動返信メール本文
    add_meta_box('omf-metabox-reply_mail', '自動返信メール', [$this, 'reply_mail_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
    //通知メール本文
    add_meta_box('omf-metabox-admin_mail', '通知メール', [$this, 'admin_mail_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
    //表示する投稿タイプ
    add_meta_box('omf-metabox-condition', '表示条件', [$this, 'condition_meta_box_callback'], OMF_Config::NAME, 'side', 'default');
    //recaptchaのオン・オフ
    add_meta_box('omf-metabox-recaptcha', 'reCAPTCHA設定', [$this, 'recaptcha_meta_box_callback'], OMF_Config::NAME, 'side', 'default');
    //Cloudflare Turnstileのオン・オフ
    add_meta_box('omf-metabox-turnstile', 'Turnstile設定', [$this, 'turnstile_meta_box_callback'], OMF_Config::NAME, 'side', 'default');
    //データベース保存のオン・オフ
    add_meta_box('omf-metabox-save_db', 'データベース保存設定', [$this, 'save_db_meta_box_callback'], OMF_Config::NAME, 'side', 'default');
    //バリデーション
    add_meta_box('omf-metabox-validation', 'バリデーション設定', [$this, 'validation_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
    //メールID
    add_meta_box('omf-metabox-mail_id', 'メールID', [$this, 'mail_id_meta_box_callback'], OMF_Config::NAME, 'side', 'default');
    //slack通知
    add_meta_box('omf-metabox-slack_notify', 'Slack通知', [$this, 'slack_notify_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
    //スプレッドシート連携
    add_meta_box('omf-metabox-google_sheets', 'Googleスプレッドシート連携', [$this, 'google_sheets_meta_box_callback'], OMF_Config::NAME, 'normal', 'default');
  }

  /**
   * すべてのフォームを取得
   *
   * @return array
   */
  private function get_forms(): array
  {
    //すべてのフォームを取得
    $args = [
      'numberposts'   => -1,
      'post_type'     => OMF_Config::NAME,
      'post_status'   => 'publish',
      'order'         => 'ASC',
      'orderby'       => 'menu_order',
      'no_found_rows' => true,
    ];
    $mail_forms = get_posts($args);
    return $mail_forms;
  }

  /**
   * 表示条件に合致した投稿・固定ページにメタボックスを追加する
   *
   * @return void
   */
  public function add_meta_box_posts(string $post_type = '', ?WP_Post $post = null)
  {

    if (!$post) { $post = get_post(); }
    if (!$post) { return; }
    if ($post_type === '') { $post_type = $post->post_type; }

    //すべてのフォームを取得
    $mail_forms = $this->get_forms();
    if (empty($mail_forms)) {
      return;
    }

    //現在のページのID
    $current_post_id = (int) $post->ID;

    foreach ((array)$mail_forms as $form) {
      //投稿タイプの条件取得
      $post_types = get_post_meta($form->ID, 'cf_omf_condition_post', true);
      if (empty($post_types)) {
        continue;
      }

      //投稿タイプの条件判定
      $is_match_post_type = in_array($post_type, $post_types, true);
      if (!$is_match_post_type) {
        continue;
      }

      //特定のIDの条件取得
      $raw_specific_post_ids = get_post_meta($form->ID, 'cf_omf_condition_id', true);

      //特定のIDに入力がある場合
      if (!empty($raw_specific_post_ids)) {
        //特定のID
        $specific_post_ids = explode(",", $raw_specific_post_ids);
        $specific_post_ids = array_map('trim', $specific_post_ids);

        //IDが合致する場合のみ追加
        foreach ((array)$specific_post_ids as $specific_post_id) {
          if ((int)$current_post_id !== (int)$specific_post_id) {
            continue;
          }

          add_meta_box('omf-metabox-link_form', 'メールフォーム連携', [$this, 'select_mail_form_meta_box_callback'], $post_type, 'side', 'default');
        }
      }
      //特定のIDに入力がない場合
      else {

        //スラッグで判定
        $page_paths = array_values($this->get_form_page_paths($form->ID));
        if (!empty($page_paths)) {
          foreach ($page_paths as $path) {
            $page = get_page_by_path($path, OBJECT, array_values((array)$post_types));
            if (empty($page) || (int)$current_post_id !== (int)$page->ID) {
              continue;
            }

            add_meta_box('omf-metabox-link_form', 'メールフォーム連携', [$this, 'select_mail_form_meta_box_callback'], $post_type, 'side', 'default');
          }
        }
      }
    }
  }

  /**
   * バリデーション設定
   *
   * @param WP_Post $post
   * @return void
   */
  public function validation_meta_box_callback(WP_Post $post)
  {
    ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_validation($post, 'バリデーション設定', 'cf_omf_validation');
      ?>
    </div>
  <?php
  }

  /**
   * reCAPTCHA設定
   *
   * @param WP_Post $post
   * @return void
   */
  public function recaptcha_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_boolean($post, 'reCAPTCHAを設定する', 'cf_omf_recaptcha');
      ?>
    </div>
  <?php
  }

  /**
   * Cloudflare Turnstile設定
   *
   * @param WP_Post $post
   * @return void
   */
  public function turnstile_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_boolean($post, 'Cloudflare Turnstileを設定する', 'cf_omf_turnstile');
      ?>
    </div>
  <?php
  }

  /**
   * データベース保存設定
   *
   * @param WP_Post $post
   * @return void
   */
  public function save_db_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_boolean($post, '送信内容をデータベースに保存する', 'cf_omf_save_db');
      ?>
    </div>
  <?php
  }

  /**
   * 画面設定
   *
   * @param WP_Post $post
   * @return void
   */
  public function screen_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <p>入力・確認・完了に使う投稿または固定ページを指定します。タイトルで検索して選ぶか、ページのパスを直接入力してください。各ページの「メールフォーム連携」でも、このフォームを選んで保存してください。</p>
      <?php
      $this->omf_meta_box_text($post, '入力画面', 'cf_omf_screen_entry');
      $this->omf_meta_box_text($post, '確認画面', 'cf_omf_screen_confirm');
      $this->omf_meta_box_text($post, '完了画面', 'cf_omf_screen_complete');
      ?>
      <p data-omf-confirm-skipped hidden>確認省略中は確認画面の設定を使用しません。入力したパスは保持されます。</p>
    </div>
  <?php
  }

  /**
   * 自動返信メール
   *
   * @param WP_Post $post
   * @return void
   */
  public function reply_mail_meta_box_callback(WP_Post $post)
  {
    $is_disable_reply_mail = get_post_meta($post->ID, 'cf_omf_disable_reply_mail', true);
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_boolean($post, '自動返信メールを無効化する', 'cf_omf_disable_reply_mail');

      if (empty($is_disable_reply_mail)) {
        OMF_Mail_Defaults::button('reply');
        $this->omf_meta_box_text($post, '件名', 'cf_omf_reply_title');
        $this->omf_meta_box_textarea($post, '自動返信メール本文', 'cf_omf_reply_mail', OMF_Mail_Defaults::tag_description());
        $this->omf_meta_box_text($post, '宛先', 'cf_omf_reply_to');
        $this->omf_meta_box_text($post, '送信元メールアドレス', 'cf_omf_reply_from');
        $this->omf_meta_box_text($post, '送信者', 'cf_omf_reply_from_name');
        $this->omf_meta_box_text($post, 'Reply-To（返信先メールアドレス）', 'cf_omf_reply_address');
      }
      ?>
    </div>
  <?php
  }

  /**
   * 通知メール
   *
   * @param WP_Post $post
   * @return void
   */
  public function admin_mail_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      OMF_Mail_Defaults::button('admin');
      $this->omf_meta_box_text($post, '件名', 'cf_omf_admin_title');
      $this->omf_meta_box_textarea($post, '通知メール本文', 'cf_omf_admin_mail', OMF_Mail_Defaults::tag_description());
      $this->omf_meta_box_text($post, '宛先', 'cf_omf_admin_to');
    $this->omf_meta_box_text($post, '返信先（Reply-To）', 'cf_omf_admin_reply_to', '既定は空欄。問い合わせ者へ返信する場合は {email} など単一のメール項目を指定してください。');
      $this->omf_meta_box_text($post, '送信元メールアドレス', 'cf_omf_admin_from');
      $this->omf_meta_box_text($post, '送信者', 'cf_omf_admin_from_name');
      ?>
    </div>
  <?php
  }

  /**
   * 表示条件
   *
   * @param WP_Post $post
   * @return void
   */
  public function condition_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_post_types($post, '投稿タイプ', 'cf_omf_condition_post');
      $this->omf_meta_box_side_text($post, '投稿/固定ページID', 'cf_omf_condition_id');
      ?>
    </div>
  <?php
  }

  /**
   * メールID
   *
   * @param WP_Post $post
   * @return void
   */
  public function mail_id_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_number($post, 'メールID', 'cf_omf_mail_id', 'メール本文内{mail_id}として使える。フォーム送信毎に自動で1ずつ増加する。');
      ?>
    </div>
  <?php
  }

  /**
   * Slack通知
   *
   * @param WP_Post $post
   * @return void
   */
  public function slack_notify_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      $this->omf_meta_box_boolean($post, '送信内容をSlackに通知する', 'cf_omf_is_slack_notify');
      OMF_Secret_Field::render_meta_box('Webhook URL', 'cf_omf_slack_webhook_url', OMF_Secrets::meta_status($post->ID, 'cf_omf_slack_webhook_url'), 'SlackアプリのIncoming Webhookで生成されるWebhook URL');
      $this->omf_meta_box_text($post, 'チャンネル名', 'cf_omf_slack_channel', '先頭の # は不要');
      ?>
    </div>
  <?php
  }

  /**
   * スプレッドシート連携
   *
   * @param WP_Post $post
   * @return void
   */
  public function google_sheets_meta_box_callback(WP_Post $post)
  {
    $values        = $this->get_google_settings_values();
    $client_id     = $values['client_id'];
    $client_secret = $values['client_secret'];
    $redirect_uri  = $values['redirect_uri'];
    $access_token  = $values['access_token'];
    $is_credential = !empty($access_token) && !empty($client_id) && !empty($redirect_uri) && !empty($client_secret);
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      if (!$is_credential) {
      ?>
        <p>スプレッドシート連携には<a href="<?php echo esc_url($this->plugin_admin_url('omf_settings', ['tab' => 'google'])) ?>">Google連携設定</a>が必要です。</p>
      <?php
      } else {
        $this->omf_meta_box_boolean($post, '送信内容をスプレッドシートに書き込む', 'cf_omf_is_google_sheets');
        $this->omf_meta_box_text($post, 'スプレッドシートID', 'cf_omf_google_sheets_id', 'シートIDはURLから取得(https://docs.google.com/spreadsheets/d/XXXXX/edit#gid=0のXXXXXの部分)');
        $this->omf_meta_box_text($post, 'シート名', 'cf_omf_google_sheets_name', '画面下部シートタブのいずれかのシートの名前を入力');
      }
      ?>
    </div>
  <?php
  }

  /**
   * メールフォームを選択
   *
   * @param WP_Post $post
   * @return void
   */
  public function select_mail_form_meta_box_callback(WP_Post $post)
  {
  ?>
    <div class="omf-metabox-wrapper">
      <?php
      // ブロックエディターでも連携設定の保存に必要なnonceを出力する。
      wp_nonce_field('omf_save_meta', 'omf_meta_nonce');
      $this->omf_meta_box_select_mail_forms($post, '連携するメールフォームを選択', 'cf_omf_select');
      ?>
    </div>
  <?php
  }

  /**
   * バリデーションのメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @param string $description
   * @return void
   */
  public function omf_meta_box_validation(WP_Post $post, string $title, string $meta_key, string $description = '')
  {
    $values = get_post_meta($post->ID, $meta_key, true);
    $values = is_array($values) && $values !== [] ? $values : [[]];
    $max_upload = min(wp_max_upload_size(), 10 * MB_IN_BYTES);
    $max_upload_size = size_format($max_upload);
    $file_sizes = [
      'default' => $max_upload,
      '1MB'     => 1048576,
      '5MB'     => 5242880,
      '10MB'    => 10485760,
    ];
  ?>
    <div class="omf-metabox omf-metabox--repeat">
      <?php
        foreach ((array)$values as $key => $value) :
          $target           = !empty($value['target']) ? sanitize_text_field(wp_unslash($value['target'])) : '';
          $min              = !empty($value['min']) ? sanitize_text_field(wp_unslash($value['min'])) : '';
          $max              = !empty($value['max']) ? sanitize_text_field(wp_unslash($value['max'])) : '';
          $required         = !empty($value['required']) ? sanitize_text_field(wp_unslash($value['required'])) : '';
          $tel              = !empty($value['tel']) ? sanitize_text_field(wp_unslash($value['tel'])) : '';
          $email            = !empty($value['email']) ? sanitize_text_field(wp_unslash($value['email'])) : '';
          $url              = !empty($value['url']) ? sanitize_text_field(wp_unslash($value['url'])) : '';
          $numeric          = !empty($value['numeric']) ? sanitize_text_field(wp_unslash($value['numeric'])) : '';
          $alpha            = !empty($value['alpha']) ? sanitize_text_field(wp_unslash($value['alpha'])) : '';
          $alphanumeric     = !empty($value['alphanumeric']) ? sanitize_text_field(wp_unslash($value['alphanumeric'])) : '';
          $katakana         = !empty($value['katakana']) ? sanitize_text_field(wp_unslash($value['katakana'])) : '';
          $hiragana         = !empty($value['hiragana']) ? sanitize_text_field(wp_unslash($value['hiragana'])) : '';
          $kana             = !empty($value['kana']) ? sanitize_text_field(wp_unslash($value['kana'])) : '';
          $throws_spam_away = !empty($value['throws_spam_away']) ? sanitize_text_field(wp_unslash($value['throws_spam_away'])) : '';
          $matching_char    = !empty($value['matching_char']) ? sanitize_text_field(wp_unslash($value['matching_char'])) : '';
          $date             = !empty($value['date']) ? sanitize_text_field(wp_unslash($value['date'])) : '';
          $postal_code      = !empty($value['postal_code']) ? sanitize_text_field(wp_unslash($value['postal_code'])) : '';
          $extension        = !empty($value['extension']) ? array_map([$this, 'sanitize_validation_custom_fields'], $value['extension']) : [];
          $file_size        = !empty($value['file_size']) ? sanitize_text_field(wp_unslash($value['file_size'])) : '';
          $required_if_target = !empty($value['required_if_target']) ? sanitize_text_field(wp_unslash($value['required_if_target'])) : '';
          $required_if_value  = !empty($value['required_if_value']) ? sanitize_text_field(wp_unslash($value['required_if_value'])) : '';
      ?>

          <div class="omf-metabox__list js-omf-repeat-field" data-omf-validation-count="<?php echo esc_attr($key) ?>" draggable="true">
            <div class="omf-metabox__head">
              <div class="omf-metabox__remove js-omf-remove"></div>
              <div class="omf-metabox__head__title js-omf-field-title"><?php echo esc_attr($target) ?></div>
              <div class="omf-metabox__toggle js-omf-toggle"></div>
            </div>
            <div class="omf-metabox__body js-omf-toggle-field">
              <div class="omf-metabox__body-inner">
                <div class="omf-metabox__row">
                  <span>バリデーションする項目</span>
                  <span>
                    <input class="js-omf-input-field-title" type="text" name="<?php echo esc_attr("{$meta_key}[{$key}][target]") ?>" value="<?php echo esc_attr($target) ?>">
                  </span>
                </div>
                <div class="omf-metabox__row"><span>入力種別</span><span>
                  <select name="<?php echo esc_attr("{$meta_key}[{$key}][type]") ?>">
                    <?php foreach (['' => '既存設定（自動）', 'text' => '単一の文字列', 'multiple' => '複数選択', 'file' => '添付ファイル'] as $kind => $label) : ?>
                      <option value="<?php echo esc_attr($kind) ?>" <?php selected(($value['type'] ?? ''), $kind); ?>><?php echo esc_html($label) ?></option>
                    <?php endforeach; ?>
                  </select></span></div>
                <div class="omf-metabox__row">
                  <span>最小文字数</span>
                  <span>
                    <input type="number" name="<?php echo esc_attr("{$meta_key}[{$key}][min]") ?>" value="<?php echo esc_attr($min) ?>" min="0" max="9999" step="1">
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>最大文字数</span>
                  <span>
                    <input type="number" name="<?php echo esc_attr("{$meta_key}[{$key}][max]") ?>" value="<?php echo esc_attr($max) ?>" min="0" max="9999" step="1">
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>一致する文字（カンマ区切りで複数指定）</span>
                  <span>
                    <input class="large-text" type="text" name="<?php echo esc_attr("{$meta_key}[{$key}][matching_char]") ?>" value="<?php echo esc_attr($matching_char) ?>">
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>添付ファイルサイズ上限</span>
                  <span>
                    <select name="<?php echo esc_attr("{$meta_key}[{$key}][file_size]") ?>">
                      <?php
                      foreach ((array)$file_sizes as $unit => $_file_size) {
                        $selected = $_file_size === (int)$file_size;
                        $label = $unit === 'default' ? "サーバーの上限値（{$max_upload_size}）" : $unit;
                      ?>
                        <option value="<?php echo esc_attr($_file_size) ?>" <?php if ($selected) : ?>selected<?php endif ?>><?php echo esc_html($label) ?></option>
                      <?php
                      }
                      ?>
                    </select>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>添付ファイルの許可する拡張子</span>
                  <span class="checks">
                    <?php
                    foreach ((array)OMF_Config::ALLOWED_TYPES as $ext => $type) {
                      $checked = false;
                      if (!empty($extension)) {
                        $checked = in_array($ext, (array)$extension, true);
                      }
                    ?>
                      <label>
                        <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][extension][]") ?>" value="<?php echo esc_attr($ext) ?>" <?php if ($checked) : ?>checked<?php endif ?>>
                        <span><?php echo esc_html($ext) ?></span>
                      </label>
                    <?php
                    }
                    ?>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>必須</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][required]") ?>" value="1" <?php if ($required) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>条件付き必須（左の項目の値が右と一致する時だけ必須）</span>
                  <span>
                    <input type="text" name="<?php echo esc_attr("{$meta_key}[{$key}][required_if_target]") ?>" value="<?php echo esc_attr($required_if_target) ?>" placeholder="項目名" aria-label="条件にする項目名">
                    <input type="text" name="<?php echo esc_attr("{$meta_key}[{$key}][required_if_value]") ?>" value="<?php echo esc_attr($required_if_value) ?>" placeholder="値" aria-label="必須にする値">
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>電話番号</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][tel]") ?>" value="1" <?php if ($tel) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>メールアドレス</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][email]") ?>" value="1" <?php if ($email) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>URL</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][url]") ?>" value="1" <?php if ($url) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>半角数字</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][numeric]") ?>" value="1" <?php if ($numeric) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>半角英字</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][alpha]") ?>" value="1" <?php if ($alpha) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>半角英数字</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][alphanumeric]") ?>" value="1" <?php if ($alphanumeric) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>カタカナ</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][katakana]") ?>" value="1" <?php if ($katakana) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>ひらがな</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][hiragana]") ?>" value="1" <?php if ($hiragana) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>カタカナ or ひらがな</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][kana]") ?>" value="1" <?php if ($kana) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>日付</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][date]") ?>" value="1" <?php if ($date) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>郵便番号</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][postal_code]") ?>" value="1" <?php if ($postal_code) echo esc_attr(' checked') ?>>
                  </span>
                </div>
                <div class="omf-metabox__row">
                  <span>ThrowsSpamAway</span>
                  <span>
                    <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[{$key}][throws_spam_away]") ?>" value="1" <?php if ($throws_spam_away) echo esc_attr(' checked') ?>>
                  </span>
                </div>
              </div>
              <!-- /.omf-metabox__body-inner -->
            </div>
          </div>
        <?php
        endforeach;

      ?>
      <button class="omf-metabox__add-button" type="button" id="js-omf-repeat-add-button">項目を追加</button>
    </div>
  <?php
  }


  /**
   * テキストエリアのメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @param string $description
   * @return void
   */
  public function omf_meta_box_textarea(WP_Post $post, string $title, string $meta_key, string $description = '')
  {
    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_textarea_field(wp_unslash($value)) : '';
    $value = OMF_Mail_Defaults::value($post, $meta_key, $value);
  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <table>
          <tbody>
            <th>
              <label for="<?php echo esc_attr($meta_key) ?>"><?php echo esc_html($title) ?></label>
            </th>
            <td>
              <textarea class="widefat" id="<?php echo esc_attr($meta_key) ?>" name="<?php echo esc_attr($meta_key) ?>" cols="160" rows="10"><?php echo esc_attr($value) ?></textarea>
              <?php
              if (!empty($description)) {
              ?>
                <p class="description">
                  <?php echo wp_kses_post($description) ?>
                </p>
              <?php
              }
              ?>
            </td>
          </tbody>
        </table>
      </div>
    </div>
  <?php
  }

  /**
   * 真偽値のメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @return void
   */
  public function omf_meta_box_boolean(WP_Post $post, string $title, string $meta_key)
  {
    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_text_field(wp_unslash($value)) : '';
  ?>
    <div class="omf-metabox">
      <p>
        <b><?php echo esc_html($title) ?></b>
      </p>
      <div class="omf-metabox__item">
        <label>
          <input type="radio" name="<?php echo esc_attr($meta_key) ?>" value="1" <?php if ($value == 1) echo ' checked'; ?>>
          <span>はい</span>
        </label>
        <label>
          <input type="radio" name="<?php echo esc_attr($meta_key) ?>" value="0" <?php if (empty($value)) echo ' checked'; ?>>
          <span>いいえ</span>
        </label>
      </div>
    </div>
  <?php
  }

  /**
   * テキストのメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @param string $description
   * @return void
   */
  public function omf_meta_box_text(WP_Post $post, string $title, string $meta_key, string $description = '')
  {
    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_text_field(wp_unslash($value)) : '';
    $value = OMF_Mail_Defaults::value($post, $meta_key, $value);
  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <table>
          <tbody>
            <th>
              <label for="<?php echo esc_attr($meta_key) ?>"><?php echo esc_html($title) ?></label>
            </th>
            <td>
              <input class="widefat" type="text" id="<?php echo esc_attr($meta_key) ?>" name="<?php echo esc_attr($meta_key) ?>" value="<?php echo esc_attr($value) ?>">
              <?php
              if (!empty($description)) {
              ?>
                <p class="description">
                  <?php echo wp_kses_post($description) ?>
                </p>
              <?php
              }
              ?>
            </td>
          </tbody>
        </table>
      </div>
    </div>
  <?php
  }

  /**
   * 投稿タイプ選択のメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @return void
   */
  public function omf_meta_box_post_types(WP_Post $post, string $title, string $meta_key)
  {

    $value = get_post_meta($post->ID, $meta_key, true);
    if (!empty($value)) {
      $value = array_map(function ($val) {
        if (empty($val)) {
          return $val;
        }
        return sanitize_text_field(wp_unslash($val));
      }, $value);
    }

    $args = [
      'public' => true,
      '_builtin' => false
    ];
    $post_types = get_post_types($args);
    $post_types = array_merge(['post', 'page'], array_values($post_types));

  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <?php foreach ((array)$post_types as $post_type) {
          $post_type_obj = get_post_type_object($post_type);
          $checked = in_array($post_type, (array)$value, true);
        ?>
          <label>
            <input type="checkbox" name="<?php echo esc_attr("{$meta_key}[]") ?>" value="<?php echo esc_attr($post_type) ?>" <?php if ($checked) echo ' checked'; ?>>
            <span><?php echo esc_html($post_type_obj->labels->name) ?></span>
          </label>
        <?php
        } ?>
      </div>
    </div>
  <?php
  }

  /**
   * 数値のメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @param string $description
   * @return void
   */
  public function omf_meta_box_number(WP_Post $post, string $title, string $meta_key, string $description = '')
  {
    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_text_field(wp_unslash($value)) : '';
  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <label class="label" for="<?php echo esc_attr($meta_key) ?>"><?php echo esc_html($title) ?></label>
        <input type="number" id="<?php echo esc_attr($meta_key) ?>" name="<?php echo esc_attr($meta_key) ?>" value="<?php echo esc_attr($value) ?>" min="0" step="1">
        <?php
        if (!empty($description)) {
        ?>
          <p class="description">
            <?php echo wp_kses_post($description) ?>
          </p>
        <?php
        }
        ?>
      </div>
    </div>
  <?php
  }

  /**
   * テキストのメタボックス（サイド）
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @param string $description
   * @return void
   */
  public function omf_meta_box_side_text(WP_Post $post, string $title, string $meta_key, string $description = '')
  {
    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_text_field(wp_unslash($value)) : '';
  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <label for="<?php echo esc_attr($meta_key) ?>"><?php echo esc_html($title) ?></label>
        <input class="widefat" type="text" id="<?php echo esc_attr($meta_key) ?>" name="<?php echo esc_attr($meta_key) ?>" value="<?php echo esc_attr($value) ?>">
        <?php
        if (!empty($description)) {
        ?>
          <p class="description">
            <?php echo wp_kses_post($description) ?>
          </p>
        <?php
        }
        ?>
      </div>
    </div>
  <?php
  }

  /**
   * メールフォームを選択のメタボックス
   *
   * @param WP_Post $post
   * @param string $title
   * @param string $meta_key
   * @return void
   */
  public function omf_meta_box_select_mail_forms(WP_Post $post, string $title, string $meta_key)
  {

    $current_post_id = (int) $post->ID;
    $mail_forms = $this->get_forms();
    if (empty($mail_forms)) {
      return;
    }

    $value = get_post_meta($post->ID, $meta_key, true);
    $value = !empty($value) ? sanitize_text_field(wp_unslash($value)) : '';

  ?>
    <div class="omf-metabox">
      <div class="omf-metabox__item">
        <?php
        $no_checked = true;
        foreach ((array)$mail_forms as $form) {

          $is_omf_form = false;
          $page_paths = array_values($this->get_form_page_paths($form->ID));
          // 表示条件の投稿タイプで探す。未設定の旧フォームは従来どおり固定ページ。
          $cond_types = array_values(array_filter((array) get_post_meta($form->ID, 'cf_omf_condition_post', true)));
          if (!empty($page_paths)) {
            foreach ($page_paths as $path) {
              $page = get_page_by_path($path, OBJECT, $cond_types ?: 'page');
              if (empty($page) || (int)$current_post_id !== (int)$page->ID) {
                continue;
              } else {
                $is_omf_form = true;
              }
            }
          }

          //連携フォームがない場合はスキップ
          if (!$is_omf_form) {
            continue;
          }

          $checked = in_array($form->post_name, (array)$value, true);
          if ($checked) {
            $no_checked = false;
          }
        ?>
          <label>
            <input type="radio" name="<?php echo esc_attr("$meta_key") ?>" value="<?php echo esc_attr($form->post_name) ?>" <?php if ($checked) echo ' checked'; ?>>
            <span>「<?php echo esc_html(get_the_title($form->ID)) ?>」と連携</span>
          </label>
        <?php
        }
        ?>
        <label>
          <input type="radio" name="<?php echo esc_attr("$meta_key") ?>" value="" <?php if ($no_checked) echo ' checked'; ?>>
          <span>連携しない</span>
        </label>
      </div>
    </div>
<?php
  }

  /**
   * 全ユーザー、または特定ユーザーにスラッグ表示設定を適用
   *
   * @param int|null $user_id 新規ユーザーID（新規作成時のみ設定される）
   */
  public function set_slug_visible_for_all_users($user_id = null)
  {
    // 対象のカスタム投稿タイプ
    $post_type = OMF_Config::NAME;

    // 全ユーザー、または新規ユーザーのみ取得
    $users = $user_id ? [get_user_by('id', $user_id)] : get_users();

    foreach ($users as $user) {
      // 非表示にするメタボックス（'slugdiv' は設定しないことで常に表示）
      update_user_meta(
        $user->ID,
        "metaboxhidden_{$post_type}",
        array(
          'authordiv',
          'postcustom',
          'trackbacksdiv',
        )
      );

      // メタボックスの配置順（必要なら設定）
      update_user_meta(
        $user->ID,
        "meta-box-order_{$post_type}",
        array(
          'side' => 'submitdiv,slugdiv,postimagediv',
          'normal' => '',
        )
      );
    }
  }
}
