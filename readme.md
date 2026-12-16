# WordPress プラグイン Original Mail Form

## バージョン

v1.3.0 開発版（2026-12-16・利用者確認待ち）

## 管理画面方式と配送拡張

項目ごとのコードを不要にするフォーム編集・専用URLでの自動描画、項目/メールの拡張フック、同期直列・同期並列・WordPress非同期・サーバーcron非同期に対応。

サーバーcronは「メールフォーム」→「送信状況」でサイト専用コマンドをコピーして登録できます。WP-CLIや設置パスの入力は不要です。[サーバー共通の設定手順](docs/guide/server-cron.md)を参照してください。

- [動作確認手順書](docs/guide/acceptance-checklist.md)
- [配送設計と制限事項](docs/spec/delivery-design.md)
- [カスタマイズフック](docs/spec/extension-hooks.md)
- [タスク進捗](docs/tasks/TASK.md)

非同期・並列の配送用データは通常DB保存OFFでも最長7日間保持し、全処理成功時には本文・添付を消去する。並列送信は管理画面の環境確認が必要。SMTP受理後の結果不明は自動再送しない。

## 設定とフォームのエクスポート・インポート

ローカルで作ったフォームや設定を、本番サイトへ管理画面だけで移せます。「メールフォーム」→「設定」→「エクスポート・インポート」タブで操作します（管理者のみ）。

### 書き出し（移す元のサイト）

書き出したファイルは、別サイトの「インポート」で取り込めます。送信データ、メールIDの連番、秘密情報（reCAPTCHA・Turnstile・Google連携のキー、Slack Webhook URL）は含まれません。

1. 「1. 書き出す範囲」を選ぶ。
   - 丸ごとすべて：全フォームの全項目と、プラグイン共通の設定
   - フォームを選ぶ：「2. フォームと項目」で、書き出すフォームと項目を選ぶ（項目は選んだ全フォームに共通。「プラグイン共通の設定も含める」は初期オフ）
   - 共通設定だけ：「一般」「reCAPTCHA」タブの設定（REST API の利用、送信データの保存期間、reCAPTCHA の判定スコア・項目名）
2. ボタンの上の要約（例：「フォーム2件（メール文面・バリデーション）を書き出します」）を確認する。何も選んでいない時はボタンを押せない。
3. 「JSONをダウンロード」を押す。`omf-export-サイト名-日時.json` が保存される。

書き出せる項目（parts）は次のとおり。ファイルには各フォームの `parts` として記録される。

| 項目 | 中身 |
| --- | --- |
| フォーム情報 `info` | タイトル・公開状態・入力方式・項目の定義 |
| バリデーション `validation` | コード方式の検証設定・フロント側の入力チェック |
| 画面設定 `screen` | 入力・確認・完了画面、確認画面を飛ばす設定、完了メッセージ、表示条件、連携ページ |
| メール文面 `mail` | 通知メール・自動返信メール |
| その他の設定 `other` | reCAPTCHA／Turnstile の使用、DB保存、送信方法、Slack のチャンネル、スプレッドシート連携、上記以外の `cf_omf_` 設定 |

### 取り込み（移す先のサイト）

1. 移す先のサイトで同じタブを開き、JSONファイル（2MBまで）を選んで「内容を確認する」を押す。
2. 確認画面で、設定の変更有無、フォームごとの「新規作成／上書き」と取り込む項目、見つからないページの警告を確認する。この時点ではまだ何も変更されない。
3. 問題なければ「取り込みを実行」を押す。結果（作成・上書き件数、警告、中止したフォームとその理由）が表示される。取りやめる場合は「取りやめる」を押す。

### 取り込みのルール

- 同じスラッグのフォームがあれば上書きする。記事IDとメールIDは取り込み先のまま維持するため、保存済みの送信データも引き継がれる。同じスラッグが無ければ新規作成する。
- ファイルに含まれる項目だけを更新する。取り込み先にあってファイルに無い `cf_omf_` 設定の削除も、含まれる項目に属するものだけ（確認画面に削除されるキーを表示）。メールIDは常に残す。
- タイトル・公開状態は「フォーム情報」が含まれる時だけ、表示条件と連携ページは「画面設定」が含まれる時だけ更新する。
- 新規作成では、含まれる項目だけで作成する。全項目でない場合、含まれない項目は未設定のまま作成されることを確認画面と結果に表示する。
- `parts` の無い従来のファイルは、全項目入りとして取り込む。未知の項目や、宣言された項目に属さない設定は警告して無視する。
- 管理画面方式の項目定義が不正なフォームは、そのフォームだけ取り込みを中止し、理由を表示する。ほかのフォームは取り込む。
- 許可された設定項目と `cf_omf_` で始まるフォーム設定だけを取り込む。それ以外は無視し、警告に出す。
- ファイルに含まれない設定（サイト全体のオプション）は変更しない。

### 秘密情報の扱い

- 秘密情報（reCAPTCHA・Turnstile・Google連携のサイトキー／シークレット、Slack Webhook URL）は書き出さない。移した先で改めて設定する。
- 古いファイルに秘密情報が入っていても取り込まず、取り込み先の値を残して警告する。
- Google連携の認証トークンとリダイレクトURIも移らない。取り込み先で改めて認証する。

### 秘密情報の保存

- reCAPTCHA・Turnstile のシークレットキー、Google連携のクライアントシークレット、Slack Webhook URL は暗号化して保存する（Google連携の認証トークンと同じ方式）。以前の平文の値は、最初に読み出した時に自動で暗号化して保存し直す。
- 設定画面とフォーム編集画面には保存済みの値を表示しない。「設定済み（末尾4文字：xxxx）」とだけ表示する。空欄のまま保存すると現在の値を維持し、「削除する」にチェックして保存すると削除する。変更する時だけ新しい値を入力する。
- 暗号化の鍵は `wp-config.php` の認証用ソルト（`AUTH_KEY` `AUTH_SALT`）から作る。ソルトを変更すると保存済みの秘密情報を読み取れなくなるため、各画面の表示に従って再入力する。

### ページIDの扱い

環境ごとに記事IDが違うため、表示条件のページIDと連携ページは「投稿タイプ＋パス」（例：固定ページ `about/team`）で書き出し、取り込み先で同じパスのページを探してIDに戻す。見つからないページは確認画面と結果に警告し、そのページへは設定しない。取り込み先に同じ投稿タイプ・パスのページを先に作っておくこと。

### 移らないもの

保存済みの送信データ（`omf_db_*`）、送信状況・配送の内部状態、郵便番号データ、メールID（連番）は移らない。

## コードを書かずに設置する（FSE対応）

ページ側の「メールフォーム連携」は全設置方式で必要です。PHP・本文ブロック・本文ショートコードとも、各専用ページで同じフォームとの連携をONにして保存してください。「連携しない」・未設定・別フォームとの連携では表示・送信できません。

公開済みの「画面でかんたんに作成」フォームを用意し、画面設定で入力・確認・完了の専用ページを指定する。確認を省略する場合は入力・完了の2ページを指定する。各ページの本文に「お問い合わせフォーム」ブロックを追加し、同じフォームを選ぶ。本文設置ではPHP編集は不要。各専用ページの「メールフォーム連携」で同じフォームとの連携をONにして保存する。

ショートコード `[omf_render_form slug="フォームのスラッグ"]` でも設置できる。フォーム編集画面の「ページに設置する」にコピー欄を用意。旧 `[original_mail_form id="フォームID"]` も利用できる。項目編集は共通の管理画面で行い、ブロックは入力欄の見本と編集リンクを表示する。

1ページに1フォーム。グループと同期パターン内に対応し、複数設置・循環参照・クエリーループ内は拒否する。状態・認証・添付・トークンはフォーム単位で専用ページ間に共有し、別フォームとは分離する。設定不足・ページ重複・各ページのフォーム指定不一致では送信を許可せず、フォーム編集画面に修正内容を表示する。サイトエディターのテンプレート/パーツへの直接設置は対象外。

ブロック・ショートコードは共通のページPOST経路で送信する。旧REST送信APIへは渡さない。既存のPHP関数とコード方式も維持する。PHPテンプレートでは、設置先ページの「メールフォーム連携」で対象フォームを選び、`OMF::render_form(['slug' => 'フォームのスラッグ']);` を1行記述する。自動描画も利用できる。各画面を自由に組む場合は `OMF::form_context()` から管理定義・入力値・エラー・完了メッセージを取得し、3画面を別々のテーマテンプレートで実装する。項目は `OMF::get_fields()` のHTML配列をforeachで囲むだけで、種類別のHTMLや検証属性をテーマに書く必要はない。ボタンも `OMF::render_buttons()` で共通HTMLを出力し、引数で文言を指定できる。見出し・外枠・ボタン/リンクの配置とCSSはテーマで管理する。完了の自動描画はメッセージだけを出力する。[PHPでの設置例](docs/spec/extension-hooks.md#各画面をテーマのphpで組む場合)を参照する。`echo do_shortcode('[omf_render_form slug="フォームのスラッグ"]');` も同じ条件で利用できる。

入力への通常アクセスは初期値に戻す。認証済みの修正とエラーの直後だけ値を1回保持する。確認は検証済みセッションがある場合にGET・リロードでも表示する。完了は正常送信後の1回だけ表示し、必要な情報をリクエスト内へ退避してから対象フォームのセッションを消す。完了のリロード・再訪・直接アクセスは入力へ戻す。有効なPOST後は303で遷移する。一般ページへの移動では利用済みフォームの状態を消し、REST・静的ファイル・favicon取得では状態を初期化しない。

## 変更履歴

### v1.3.0（2026-12-16）

- 添付の保存先から一時フォルダ（`get_temp_dir`・`upload_tmp_dir`・`sys_get_temp_dir`）を除外し、初期値を `wp-content/uploads/omf-private-{識別子16文字}/` に変更。`.htaccess`・空の `index.php`・`README.txt` を置く。
- uploads配下の保存先は、作成時と設定保存時にHTTPで直接取得できないことを確認する。取得できた・確認できない場合は保存せずエラー（自動で別の場所へ切り替えない）。NginxなどでURLを拒否できない場合は、公開領域外のフォルダを指定するか `OMF_PRIVATE_UPLOAD_DIR` を定義する。
- 保存先が一時フォルダの場合、設定画面とプラグインの管理画面で警告する（ファイルは自動移動しない）。

### v1.2.0（2026-09-26）

- Page/RESTの送信・検証を共通化。CAPTCHA通過をフォーム、入力内容、トークンに結び付け、15分保持する。送信成功時に破棄する。
- 管理画面方式は定義した項目だけを受け付ける。旧コード方式は検証設定のない通常入力・hiddenも維持する。メール等の単一値項目への配列、添付情報の偽装、ネストした入力は拒否する。
- 選択肢の値チェック、文字列 `0`、欠落値、メールタグの再置換を修正。電話番号はハイフンを除いた0始まりの10〜11桁で検証する。
- 自動返信の添付を禁止。添付実体を公開領域外に保存する。旧コード方式はメディアID・プレビュー・添付タグと送信後のメディア保管を維持し、管理画面方式は配送後に実体を削除する。未受付の添付は1時間で削除対象になる。非同期・並列の受付済み添付は配送処理完了または保持期限まで保護する。
- 送信失敗時は入力とトークンを保持。片方だけ成功した場合は同じ入力で未送信分だけ再送する。DB記録は同じ試行の記録を更新する。
- フォームページと認証済み対象RESTのみセッション開始。HTTPS時だけsecure cookieを設定し、303リダイレクトでPOST再送を防ぐ。旧コード方式は原型の完了画面の履歴抑止を維持する。
- Google OAuthの権限・state・解除POSTのnonce検証、メタ保存の権限・nonce・投稿種別確認を追加。
- GoogleトークンをランダムIVの認証付き暗号へ移行。旧暗号を読めた際に移行し、サイトsaltが変わった場合は再接続が必要。
- 通知メールに任意のReply-To設定を追加（空欄で無効）。From未設定時はWordPressの既定値を使い、他のメールのFromに影響させない。
- CSVの対象制限と数式対策、DBの保存期間、WordPressの個人データ出力・消去へ対応。
- 原型の「プラグインの更新」を維持し、権限・nonce確認とWordPressの展開処理を使用する。公開GitHub Releaseの配布ZIPもWordPress標準の更新画面へ表示する。フォーム方式の変更は更新処理から独立している。
- ビルド依存更新、非推奨css-mqpacker等の削除、npm lockfileへ統一。

### 管理画面の操作結果

設定の保存、フォーム更新、郵便番号・プラグイン更新、Google接続・解除、送信状況の操作、cronキー再発行、CSV出力は、押した操作の成功・失敗を画面上で通知します。一括保存は通知を1件にまとめ、失敗時に成功通知を併記しません。変更なしの保存も成功を通知します。非同期メールの再試行は受付結果を表示し、配送結果は送信状況で確認します。フォームの更新・公開・下書き保存の成功はWordPress標準の通知を使用します。フォーム設定の検証エラーは選択中のタブへ戻して表示します。権限やnonceの不備はWordPress標準のエラーで操作を停止します。

### 更新時の互換性と設定

- PHP 8.0以上、WordPress 6.9.9以上。WordPress本体は利用中の系列の最新セキュリティ版を使用する。手動でプラグインを交換しても既存フォームは旧コード方式・同期直列を維持する。設定保存・再有効化・WordPressの更新イベントは不要。[載せ替え試験と注意点](docs/audit/upgrade-compatibility-20261001.md)。
- 新方式を利用する場合は、フォーム編集画面の「作成方法」で「画面でかんたんに作成」を選び、項目を用意して保存する。テーマも新APIへ調整する。旧テンプレートのHTMLから項目を自動生成する機能ではない。
- 添付には `enctype="multipart/form-data"` が必要。旧コード方式は既存の拡張子指定を維持し、指定なしならWordPressの許可形式を使う。危険な実行形式・HTML・SVGは常に拒否する。管理画面方式の既定値は jpg/jpeg/png/gif/webp/pdf。
- 旧コード方式のサイズ上限はフォーム設定とサーバー上限のうち最小。管理画面方式はさらに10MB以下。未完了の保存上限はサイト全体100件（`omf_max_pending_uploads` フィルター）。
- 保存先は追加設定なしで、WordPressの隣の非公開領域を優先して選ぶ。既存の一時添付がある場合はその保存先を引き継ぐ。利用できない場合はサーバーの一時ディレクトリを使う。選択結果は保存し、以後同じ場所を使用する。`OMF_PRIVATE_UPLOAD_DIR` で公開領域外の絶対パスも指定できる。非公開領域に書き込めない場合は安全のため添付を拒否する。保管・バックアップ対象にはこの領域も含める。一時ディレクトリを使用するサーバーでは自動消去の設定を確認する。
- 旧方式のプレビューURLは本人のセッションまたはメディアを編集できる利用者だけが取得できる。更新前の確認セッションの添付は、メディアIDを保ったまま非公開へ移す。過去に送信済みの公開メディアは一括移動・削除しない。必要な保管を確認したうえで管理者が整理する。
- DB保存期間は「メールフォーム → 設定」で日数を指定。0は無期限。個人データの出力・消去はWordPressの「ツール」から行い、メール検証を設定した項目の完全一致で本人データを探す。外部サービスや受信済みメールは対象外。
- 自動返信失敗・通知成功時も画面は失敗を表示する。同じ入力の再送は返信だけを再試行する。入力を変更した場合は新しい送信として扱う。
- 既存REST v0は原型どおり、入力不正・配送失敗・認証NGもHTTP 200のJSONで返す。JSONの `valid`・`is_sended`・`errors` を確認する。認証NGのJSONには `error_data.failed.status:404` が入る。nonce・ワンタイムトークン・CAPTCHAの検証は維持する。
- 新規添付の保存は送信／確認の検証後に行う。`OMF::get_post_values()` の復元時には、更新前の確認セッションにある添付を非公開へ移す場合がある。
- 更新前に開いていたCAPTCHA付きの確認画面は、入力画面へ戻って再認証が必要な場合がある。更新後に入力から進んだ確認画面は通過記録を利用する。外部通信のTLS証明書検証は有効のまま、旧HTTPヘルパーとGoogle認証の待機上限は60秒を維持する。

### Turnstile

管理画面の「Turnstile設定」にサイトキーとシークレットキーを登録し、フォームのTurnstileを有効にする。入力フォーム内に `OMF::turnstile_field()` を配置する。RESTでは取得した `cf-turnstile-response` を検証リクエストへ含め、Cookieと入力内容を送信時まで維持する。有効化したのにキーやトークンがない場合は送信を拒否する。

[Cloudflare公式のテストキー](https://developers.cloudflare.com/turnstile/troubleshooting/testing/)にも対応する。公式テストサイトキー・成功用テストシークレットキー・公式ダミートークンの組み合わせで、Siteverifyの認証が成功した場合だけ、テスト応答のホスト名とサイトURLの不一致を許容する。通常キーや通常トークンではホスト名の一致を必須とし、通信エラー・認証失敗はテストキーでも拒否する。公開時は通常キーへ変更する。

### 配布と開発

`npm ci` → `npm run build` → `npm run test:php`。ビルドにはNode 22.18以上を使用する。配布ZIPはトップ階層を `original-mail-form/` とし、PHP・classes・templates・dist・assets・blocks・autoload.phpを含める。tests・node_modules・Git情報は含めない。

`npm run package` でビルドしてから、配布に含めるファイルだけを `release/` に集める。`release/original-mail-form/` はテスト環境などへ FTP でそのまま置く用、`release/original-mail-form.zip` は管理画面の「プラグインのアップロード」や GitHub リリースの添付用。`release/` は Git 管理外。生成時は既存の `release/` を削除して作り直す。一時的な `ENOTEMPTY` などの削除エラーは最大5回再試行し、解消しない場合は処理を停止する。

GitHubで `v1.2.0` のような正式リリースを作り、ビルド済みの `original-mail-form.zip` を添付すると標準更新で検出する。masterの更新だけでは配布しない。リリース公開は別途行う。

### v1.1.1（2026-09-26）セキュリティ修正

- 添付ファイル機能で、フォーム設定で file 型として定義していない項目や、許可していない拡張子のファイルも uploads に保存できてしまう不具合を修正
  - 保存前に「拡張子の許可リスト」「`wp_check_filetype_and_ext()` による実体と拡張子の一致」「サイズ上限」を検証するように変更（検証NGの場合は保存せずエラーにする）
  - 実行可能な拡張子（`.php` など）・`.html`・`.htm`・`.svg` は許可リストに関係なく常に拒否
  - 保存するファイル名をランダムな文字列にし、元のファイル名は添付のメタとして保持するように変更
  - 保存はフォーム送信の nonce が正しい場合だけ行うように変更（画面の描画だけでは保存しない）
- 送信データに配列を送り込むことで、メールアドレスの検証やメールタグの置換をすり抜けられる不具合を修正
  - ファイル項目以外の POST 値は文字列のみ受け付けるように変更（チェックボックスなど正当に配列を送る項目は、文字列だけで構成された配列のみ許可）
  - 自動返信・通知メールの宛先にメールタグ（`{email}` など）を使っている場合、置換後の値が単一の正しいメールアドレスの時だけ送信するように変更（固定で複数指定した宛先は従来どおり送信）
- 添付ファイルの情報（`attachment_id` など）を POST から偽装することで、他人がアップロードした添付ファイルをメールに付けられてしまう不具合を修正
  - 添付にはサーバー側で検証・保存したファイルの情報だけを使うように変更（POST のファイル情報は信用しない）

## 修正・変更

- 確認画面なしでもフォームの送信が可能に。
- 自動返信メールの無効化が可能に。
- 設定 から　 REST API の ON／OFF 切り替えが可能に。
- セッションのクリア方法を変更（複数フォーム設置時にセッションが消える不具合の解消）
- 問い合わせ内容の DB 保存機能をテーブルを増やさずに実現する方法で追加
  - 「メールフォーム」投稿タイプ配下に「問い合わせデータ」メニューを追加
  - 問い合わせデータは各メールフォームの ID を suffix とした投稿タイプにする。`omf_db_{ID}`
  - 各メールフォームごとにメール送信時に問い合わせデータ投稿タイプのカスタムフィールドに保存。
  - 問い合わせデータのメールフォーム一覧を作成。
  - 問い合わせデータの各メールフォームごとの一覧を作成。
  - 問い合わせデータの詳細を作成 `add_meta_box` で詳細を表示
- Slack 通知機能の追加
- Google スプレッドシートに書き込む機能の追加（OAuth + Google Sheets API）

## 概要

- MW WP Form のクローズに伴い、移行用に作成した簡易なメールフォームプラグイン
- インストールすると「メールフォーム」というメニューが管理画面に出てくる
- 入力画面・確認画面・完了画面の 3 つの画面を、投稿または固定ページで 3 ページ用意して使う。もしくは入力画面と完了画面の 2 ページのみでも OK。
- バリデーション機能あり
- reCAPTCHA 設定あり
- ThrowsSpamAway プラグインとの連携機能あり
- 提案可能なクライアントは、フォームプラグインを必要としない（MW WP Form などのプラグインを導入しても自ら設定変更はせず、フォーム改修案件として逐一業者に依頼する）場合に限る
- フォームをクライアント側で変更する必要がある場合は、Snow Monkey Forms・Contact Form 7・Contact Form by WPForms、または Google Forms を検討する

## MW WP Form と類似する機能

- 自動返信メールあり
- メールタグ`{mail_tag}`を使ったメール本文の設定が管理画面から可能
- バリデーション設定が可能
- メールフォームを複数作成可能
- フィルターフックで自動返信・管理者宛メールどちらも本文を変更可能
- メール内容を DB に保存可能

## MW WP Form との違い

- ショートコードはない
- フォームはエディターで作らない（php ファイルをハードコーディングして作る）
- 添付ファイルは通知メールだけに送信できる。自動返信にはファイル名のみ記載する。
- ~~確認画面が必須（現状、確認画面なしでは動作しない）~~ → 確認画面なしでも送信可能に変更
- hook はほとんど無い。既存のプロジェクトで必要なものだけ追加する予定。
- 個別のエラー画面は設定不可。エラーの場合は入力画面に戻ってそこでエラーを取得して表示。
- エラー表示は自分で PHP を使って作成する必要がある
- ショートコードがないため、プラグイン管理画面上の「表示条件」で表示する固定ページもしくは投稿タイプを選択した上で、該当の投稿・固定ページ上で「メールフォーム連携」を有効化設定する必要がある
- WP REST API の専用エンドポイントでバリデーション・メール送信ができる
- Slack の Incoming Webhook を利用してして任意のチャンネルにメール内容を通知できる
- Google スプレッドシートに送信内容を記録できる

## 主な使い方

### 1, メールフォームの入力画面・確認画面・送信画面を用意する

固定ページ、もしくは投稿ページで 3 ページ用意する

例）

- 入力 /contact/
- 確認 /contact/confirm/
- 完了 /contact/complete/

### 2, 管理画面で各種設定

- 「メールフォーム」投稿タイプから新規追加
- タイトル、スラッグ、画面設定、自動返信メール、管理者宛メール、バリデーション設定、表示条件、reCAPTCHA 設定を全て設定する
- 画面設定で入力画面、確認画面、完了画面を設定（ サイト名は省略可能。`https://example.com/contact/` の場合、`/contact/`で OK。
- メール本文にはメールタグが使える。入力画面で POST 送信した値はすべてメールタグとして使える。

```
<form action="" method="post">

  <label for="name">氏名</label>
  <input type="text" name="name" id="name" value="">

  <label for="email">メールアドレス</label>
  <input type="email" name="email" id="email" value="">

  <label for="tel">電話番号</label>
  <input type="tel" name="tel" id="tel" value="">

  <label for="message">お問い合わせ内容</label>
  <textarea name="message" id="message" cols="30" rows="10"></textarea>

  <button type="submit">確認</button>
</form>

この場合、メール本文で使えるタグは下記のようになる。

{name} → 送信された氏名
{email} → 送信されたメールアドレス
{tel} → 送信された電話番号
{message} → 送信されたお問い合わせ内容

```

- バリデーション設定は「項目を追加」で追加し、バリデーション項目に POST されたキーを設定し、必要なものを入力もしくはチェックを入れる。
  - 「条件付き必須」に項目名と値を入れると、その項目の送信値が値と完全一致する時だけ必須になる（例：項目名 `same_as_address`・値 `no` で「いいえ」の時だけ住所を必須にする）。条件が一致しない時も、入力があれば文字数などの他の検証は行う。項目名・値のどちらかが空なら条件は無視する。入力欄の表示切替はテーマ側で行う。
- 表示条件は、管理画面でフォーム連携メタボックスを表示する表示するページを指定して保存し、該当ページの編集画面に進むと、「メールフォーム連携」というメタボックスがサイドエリアに追加され、作成したどのフォームと連携するかラジオボタンで選択できるようになっているので、、任意の問い合わせフォームを選んで保存することでフォームが連携可能となる。連携を無効化する場合は連携しないを選択して保存。
- reCAPTCHA 設定はサブメニューの「reCAPTCHA 設定」から詳細設定が必要

### 3, コーディングする

MW WP Form と違い、エディターで作ることを想定していない。そのため HTML コーディングが必須。<br>
入力画面で POST するとバリデーションが実行される。<br>
エラーがある場合はエラー情報を持って入力画面に返る。<br>
エラーがない場合は確認画面が表示される。

**▼ 入力画面**

```
<?php
use Sharesl\Original\MailForm\OMF;

$values  = class_exists('Sharesl\Original\MailForm\OMF') ? OMF::get_post_values() : null;
$name    = !empty($values['name']) ? $values['name'] : '';
$email   = !empty($values['email']) ? $values['email'] : '';
$tel     = !empty($values['tel']) ? $values['tel'] : '';
$message = !empty($values['message']) ? $values['message'] : '';

//エラー
$errors  = class_exists('Sharesl\Original\MailForm\OMF') ? OMF::get_errors() : null;
if(!empty($errors)){
  ?>
  <div class="errors">
    <h2>入力エラーがあります</h2>
    <ul class="errors__list">
      <?php
      foreach ((array)$errors as $key => $error) {
        foreach((array)$error as $e){
          ?>
          <li class="error"><a href="<?php echo esc_attr("#field_{$key}")?>">・<?php echo esc_html($e)?></a></li>
          <?php
        }
      }
      ?>
    </ul>
  </div>
  <!-- /.errors -->
  <?php
}
?>

<form action="" method="post">

  <fieldset id="field_name">
    <label for="name">氏名</label>
    <input type="text" name="name" id="name" value="<?php echo esc_attr($name)?>">
  </fieldset>

  <fieldset id="field_email">
    <label for="email">メールアドレス</label>
    <input type="email" name="email" id="email" value="<?php echo esc_attr($email)?>">
  </fieldset>

  <fieldset id="field_tel">
    <label for="tel">電話番号</label>
    <input type="tel" name="tel" id="tel" value="<?php echo esc_attr($tel)?>">
  </fieldset>

  <fieldset id="field_message">
    <label for="message">お問い合わせ内容</label>
    <textarea name="message" id="message" cols="30" rows="10"><?php echo esc_html($message)?></textarea>
  </fieldset>

  <?php
  if(class_exists('Sharesl\Original\MailForm\OMF')){
    // nonceフィールドの出力
    OMF::nonce_field();
    // reCAPTCHAフィールドの出力
    OMF::recaptcha_field();
  }
  ?>

  <button type="submit" name="confirm" value="confirm">確認</button>

  <?php /*
  nameとvalueをsendにすると確認画面をスキップして送信可能
  <button type="submit" name="send" value="send">送信</button>
  */?>
</form>
```

確認ボタンは`name="confirm" value="confirm"`が必須。

**▼ 確認画面**

入力した内容の確認を表示する。<br>
入力画面からではなく直接このページに遷移したり、入力内容にバリデーションエラーがあった場合は強制的に入力画面にリダイレクトされる。<br>
確認画面で送信ボタンを押すと、メールが送信される。<br>
送信時も再度バリデーションを実行するため、エラーがあれば入力画面に戻る。

```
<?php
use Sharesl\Original\MailForm\OMF;

$values  = class_exists('Sharesl\Original\MailForm\OMF') ? OMF::get_post_values() : null;
$name    = !empty($values['name']) ? $values['name'] : '';
$email   = !empty($values['email']) ? $values['email'] : '';
$tel     = !empty($values['tel']) ? $values['tel'] : '';
$message = !empty($values['message']) ? $values['message'] : '';
?>
<form action="" method="post">
  <button type="submit" name="submit_back" value="back">← 戻る</button>

  <p>氏名</p>
  <p><?php echo esc_html($name)?></p>

  <p>メールアドレス</p>
  <p><?php echo esc_html($email)?></p>

  <p>電話番号</p>
  <p><?php echo esc_html($tel)?></p>

  <p>お問い合わせ内容</p>
  <p><?php echo esc_html($message)?></p>

  <?php
  if(class_exists('Sharesl\Original\MailForm\OMF')){
    // nonceフィールドの出力
    OMF::nonce_field();
  }
  ?>
  <button type="submit" name="send" value="send">送信</button>
</form>
```

戻るボタンは`name="submit_back" value="back"`が必須。<br>
送信ボタンは`name="send" value="send"`が必須。

**▼ 送信完了画面**

送信完了画面は、送信処理が正常終了した場合に遷移する。<br>
その他の送信処理以外でのアクセスの場合は、強制的に入力画面にリダイレクトされる。<br>
特に埋め込むタグはないので、自由にデザイン変更可能。

```
<h1>フォーム送信完了</h1>
<p>送信完了しました。</p>
```

## 備考

- メールの送信には `wp_mail()` を使用
- SMTP 設定は`WP Mail SMTP`などのプラグイン利用を想定 → wp に内蔵されている phpmailer で設定できるように変更する？
- メールの送信者名は今のところカスタマイズできないので自動返信・管理者宛でそれぞれフィールドを追加予定。

## REST API

カスタムエンドポイントを 2 つ用意。

- POST `/omf-api/v0/validate` バリデーション
- POST `/omf-api/v0/send` 送信

### 基本設定

管理画面「設定」から REST API を有効化しておく。<br>
その上でコードを追加していく。<br>
API に必須項目があるので、まず WP 側でそれを出力しておく。

```
function add_omf_scripts()
{
  $handle = 'omf';
  wp_register_script(
    //ハンドルネーム
    $handle,
    //パス
    get_theme_file_uri('js/script.js'),
    //依存スクリプト
    [],
    //version
    false,
    //wp_footerに出力
    true
  );

  $arr = [
    'root'       => esc_url_raw(rest_url()), //rest apiのルートURL
    'omf_nonce'  => wp_create_nonce('wp_rest'), //認証用のnonce
    'post_id'    => get_the_ID() //記事ID
  ];

  //グローバル変数からインスタンスを取得
  global $global_omf;
  //入力画面のみ
  if (!empty($global_omf) && $global_omf->is_page('entry')) {
    //ワンタイムトークンを発行
    $arr['omf_token'] = $global_omf->get_omf_token();
  }

  wp_localize_script($handle, 'OMF_VALUES', $arr);

  wp_enqueue_script($handle);
}
add_action('wp_enqueue_scripts', 'add_omf_scripts');
```

### バリデーション

▼script.js（主要部分のみ抜粋）

```
async validate() {
  const requestUrl = `${OMF_VALUES.root}omf-api/v0/validate`;

  const requestBody = {
    user_name: 'しぇあする太郎',
    user_email: 'sharesl@example.com',
    message: 'お問い合わせ内容'
  };

  const res = await fetch(requestUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': OMF_VALUES.omf_nonce, //nonceをヘッダーに追加
      'X-OMF-Post-ID': OMF_VALUES.post_id, //記事IDをヘッダーに追加
    },
    body: JSON.stringify(requestBody),
    credentials: 'include', //セッション（Cookie）を共有する
  });
  const json = await res.json();
  if (res.status === 403) { throw new Error('有効期限が切れました。入力画面を開き直してください。'); }
  if (res.status === 400 || res.status === 502) {
    // json.errors を画面へ表示し、入力を保持して再試行する。
    return json;
  }
  if (!res.ok) { throw new Error('通信に失敗しました。'); }
}
```

#### バリデーション成功時のレスポンス

```
{
  valid: true
  data: {
    user_name: 'しぇあする太郎',
    user_email: 'sharesl@example.com',
    message: 'お問い合わせ内容',
    post_id: 'xxx',
  }
}
```

#### バリデーション失敗のレスポンス

```
{
  valid: false
  errors: {
    user_email: ['必須項目です','正しいメールアドレスを入力してください']
  },
  data: {
    user_name: 'しぇあする太郎',
    user_email: '',
    message: 'お問い合わせ内容',
    post_id: 'xxx',
  }
}
```

### 送信

▼script.js（主要部分のみ抜粋）

```
async sendMail() {
  const requestUrl = `${OMF_VALUES.root}omf-api/v0/send`;

  const requestBody = {
    user_name: 'しぇあする太郎',
    user_email: 'sharesl@example.com',
    message: 'お問い合わせ内容',
  };

  const res = await fetch(requestUrl, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': OMF_VALUES.omf_nonce, //nonceをヘッダーに追加
      'X-OMF-Token': OMF_VALUES.omf_token, //ワンタイムトークンをヘッダーに追加
      'X-OMF-Post-ID': OMF_VALUES.post_id, //記事IDをヘッダーに追加
    },
    body: JSON.stringify(requestBody),
    credentials: 'include',
  });
  const json = await res.json();
  if (res.status === 403) { throw new Error('有効期限が切れました。入力画面を開き直してください。'); }
  if (res.status === 400 || res.status === 502) {
    // json.errors を画面へ表示し、入力を保持して再試行する。
    return json;
  }
  if (!res.ok) { throw new Error('通信に失敗しました。'); }

  //完了画面に遷移
  if ('redirect_url' in json && json.redirect_url) {
    window.location.href = json.redirect_url;
  }
}
```

ワンタイムトークンは、ボタン連打などの多重送信を回避でき、CSRF 対策にもなる。

### バリデーション失敗

送信時もバリデーションチェックが走るので、失敗するとエラーが返る

```
{
  valid: false
  errors: {
    user_email: ['必須項目です','正しいメールアドレスを入力してください']
  },
  data: {
    user_name: 'しぇあする太郎',
    user_email: '',
    message: 'お問い合わせ内容',
    post_id: 'xxx',
  }
}
```

### 送信成功時のレスポンス

```
{
  is_sended : true,
  data : {
    user_name: 'しぇあする太郎',
    user_email: 'sharesl@example.com',
    message: 'お問い合わせ内容',
    post_id: 'xxx',
  },
  redirect_url : 'https://example.com/contact/complete/'
}
```

完了画面にリダイレクトするための URL を含めて返ってくる。

### 送信失敗時のレスポンス

```
{
  is_sended : false,
  data : {
    user_name: 'しぇあする太郎',
    user_email: 'sharesl@example.com',
    message: 'お問い合わせ内容',
    post_id: 'xxx',
  },
  errors : {
    reply_mail : ['自動返信メールの送信処理に失敗しました'],
    admin_mail : ['通知メールの送信処理に失敗しました']
  }
}
```

送信処理に失敗した場合にはエラーを含めて返ってくる。

## フィルターフック

### 本文にフォームを設置できる投稿タイプの変更

```
/**
 * 本文へのフォーム設置（ブロック・ショートコード）、ページ検索、連携判定の対象にする投稿タイプ
 * 既定は公開されている投稿タイプ（添付ファイル・OMF自身・保存データ用を除く。post・pageを含む）
 *
 * @param Array $post_types 投稿タイプ名の配列
 * @return Array 変更後の投稿タイプ名の配列
 */
add_filter('omf_embed_post_types', function ($post_types) {
  return array_diff($post_types, ['naniwa_lp']); // 例）naniwa_lp を対象から外す
});
```

独自投稿タイプの本文にブロックを置くには、その投稿タイプがブロックエディター（`show_in_rest` が有効）に対応している必要がある。

### 通知メール変更

```
/**
 * 通知メール変更
 *
 * @param String $message_body メール本文
 * @param Array $tags メールタグ情報
 * @return String メール本文
 */
function my_custom_admin_mail($message_body, $tags) {
  /*
   *メール本文をゴニョゴニョ
  **/

  return $message_body;
}
add_filter('omf_admin_mail', 'my_custom_admin_mail', 10, 2);
```

### 自動返信メール変更

```
/**
 * 自動返信メール変更
 *
 * @param String $message_body メール本文
 * @param Array $tags メールタグ情報
 * @return String メール本文
 */
function my_custom_reply_mail($message_body, $tags) {
  /*
   *メール本文をゴニョゴニョ
  **/

  return $message_body;
}
add_filter('omf_reply_mail', 'my_custom_reply_mail', 10, 2);
```

### メールタグの内容変更

```
/**
 * メールタグの内容変更
 *
 * @param String $replacement_text 現在のメールタグの置換内容
 * @param String $tag メールタグのキー
 * @return String カスタマイズ後のメールタグの置換内容
 */
add_filter('omf_mail_tag', function ($replacement_text, $tag) {
  if ($tag === 'type') {
    $replacement_text = 'カスタマイズ';
  }

  return $replacement_text;
}, 10, 2);
```

この場合は{type}というメールタグが「カスタマイズ」に置換される。

例）空のラベルに特定の条件の時だけ表示させる。`Sharesl\Original\MailForm\OMF::get_post_values()`でフォームの送信情報を取得できる。

```
add_filter('omf_mail_tag', function ($replacement_text, $tag) {
  if ($tag === 'local_address') {
    $values      = Sharesl\Original\MailForm\OMF::get_post_values();
    $postal_code = !empty($values['postal_code']) ? $values['postal_code'] : '';
    $prefecture  = !empty($values['prefecture']) ? $values['prefecture'] : '';
    $address     = !empty($values['address']) ? $values['address'] : '';
    if ($postal_code || $prefecture || $address) {
      $replacement_text =  "" . "\n";
      $replacement_text .= "■現地住所" . "\n";
      $replacement_text .= "{$postal_code} {$prefecture}{$address}" . "\n";
    } else {
      return '';
    }
  }

  return $replacement_text;
}, 10, 2);
```

### 送信データの項目名表示（CSV 出力表示）変更

```
/**
 * 送信データの項目名変更
 *
 * @param String $field_key フィールド名
 * @return String 変更後のフィールド名
 */
add_filter('omf_data_custom_field_key_{$post_type}', function ($field_key) {
  if ($field_key === 'custom') {
    return 'カスタマイズ';
  }

  if ($field_key === 'example') {
    return '例';
  }

  return $field_key;
});
```

### 送信データの値表示（CSV 出力表示）変更

```
/**
 * 送信データの値表示（CSV 出力表示）変更
 *
 * @param String $field_value フィールド値
 * @param String $field_key フィールド名
 * @return String 変更後のフィールド名
 */
add_filter('omf_data_custom_field_value_{$post_type}', function ($field_value, $field_key) {
  if ($field_key === 'postal_code') {
    if(empty($field_value)){
      return $field_value;
    }

   $formatted_zip_code = substr($field_value, 0, 3) . '-' . substr($field_value, 3);
   return $formatted_zip_code;
  }

  return $field_value;
}, 10, 2);
```

### CSV 出力データの選択をパターンとしてボタンに登録する

```
/**
 * CSV 出力データの選択をパターンとしてボタンに登録する
 * @param Array 出力するフィールド名の配列（初期値は空なのでボタンは非表示）
 * @return Array 変更後の出力するフィールド名の配列
 */
add_filter('omf_output_data_patterns_massyou', function ($patterns) {
$patterns = [
['user_name', 'furigana', 'tel', 'email', 'postal_code', 'pref', 'city', 'address', 'message'],
['user_name', 'postal_code', 'pref', 'city', 'address']
];
return $patterns;
});
```

この場合は配列が 2 つ入っているのでパターン 1 とパターン 2 ボタンが表示され、それぞれをクリックすると一括で指定したフィールドを選択できる

## アクションフック

### メール送信前

```
/**
 * メール送信前
 *
 * @param String $post_data フォーム送信情報
 * @param Array $linked_mail_form メールフォームの情報
 * @param Array $post_id フォーム送信時の記事ID
 */
add_action('omf_before_send_mail', function ($post_data, $linked_mail_form, $post_id) {
  /*
   * 送信前にゴニョゴニョ
  **/
}, 10, 3);
```

### メール送信後

```
/**
 * メール送信後
 *
 * @param Array $post_data フォーム送信情報
 * @param Object $linked_mail_form メールフォームの情報
 * @param String $post_id フォーム送信時の記事ID
 */
add_action('omf_after_send_mail', function ($post_data, $linked_mail_form, $post_id) {
  /*
   * 送信後にゴニョゴニョ
  **/
}, 10, 3);
```

#### 自動返信送信前

```
/**
 * メール送信後
 *
 * @param Arrray $tags メールタグ情報
 * @param String $mail_to 送信先メールアドレス
 * @param String $form_title 件名
 * @param String $mail_template メールテンプレート
 * @param String $mail_from 送信元メールアドレス
 * @param String $from_name 送信元の名前
 */
add_action('omf_before_send_reply_mail', function ($tags, $mail_to, $form_title, $mail_template, $mail_from, $from_name) {
  /*
   * 送信後にゴニョゴニョ
  **/
}, 10, 6);
```

#### 自動返信送信後

```
/**
 * メール送信後
 *
 * @param Arrray $tags メールタグ情報
 * @param String $reply_mailaddress 送信先メールアドレス
 * @param String $reply_subject 件名
 * @param String $reply_message メッセージ内容
 * @param String $reply_headers ヘッダー情報
 */
add_action('omf_after_send_reply_mail', function ($tags, $reply_mailaddress, $reply_subject, $reply_message, $reply_headers) {
  /*
   * 送信後にゴニョゴニョ
  **/
}, 10, 6);
```

#### 管理者宛 送信前／送信後

- `omf_before_send_admin_mail`
- `omf_after_send_admin_mail`

使い方は自動返信と同じ。

## MW WP Forms からの移行方法

- MW WP Form を使った元のファイルはいじらずに、新しくカスタムテンプレートファイルを作る
- テスト環境で動作確認
- 移行作業
  1. reCAPTCHA for MW WP Form など、MW WP Form を拡張しているプラグインがある場合は移行作業前にあらかじめ無効化しておく。
  2. Original Mail Form プラグインをインストール
  3. 管理画面メニュー「メールフォーム」からフォームを作成し、メール文面などを設定
  4. 入力画面、完了画面、確認画面の編集画面で作成したカスタムテンプレートに切り替え、同時に「メールフォーム連携」から作成したフォームを選択して更新
  5. MW WP Form の該当のフォームを下書きに変更。もしくは削除。
- 移行作業をフォームの数だけ繰り返す
- すべての移行が終われば MW WP Forms をアンインストール（2023-10-20 現在、WP からアンインストールするとエラーでできないため手動で削除が必要）

この手順で移行すれば、ダウンタイムほぼなして切り替え可能。<br>
→ 固定ページの切り替え時間と MW WP Form のステータス変更の時間はかかるので 1 分ぐらいはかかるかも？
