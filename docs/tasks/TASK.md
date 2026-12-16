# タスク管理

完了した文書は `complete/` に置く。状態は 未着手 / 進行中 / レビュー待ち / 完了 / 保留。

| ID | 優先度 | 状態 | タスク | 依存 |
| --- | --- | --- | --- | --- |
| OMF-013 | P0 | レビュー待ち | [画面遷移・セッション構造の復元](screen-flow-session-restoration.md) | OMF-004, OMF-011 |
| OMF-001 | P0 | 完了 | [既存修正の結合検証](complete/baseline-verification.md) | — |
| OMF-002 | P1 | 完了 | [共通の項目定義と互換設計](complete/field-schema.md) | OMF-001 |
| OMF-003 | P1 | 完了 | [管理画面で項目を編集・並べ替え](complete/admin-form-builder.md) | OMF-002 |
| OMF-004 | P1 | 完了 | [関数1つで入力・確認・完了を描画](complete/managed-form-renderer.md) | OMF-002, OMF-003 |
| OMF-005 | P1 | 完了 | [カスタマイズフックの整理と追加](complete/extension-hooks.md) | OMF-002 |
| OMF-006 | P1 | 完了 | [送信時間の計測と4方式の共通設計](complete/delivery-design.md) | OMF-001 |
| OMF-007 | P1 | 完了 | [永続的な送信待ち・結果管理](complete/delivery-storage.md) | OMF-005, OMF-006 |
| OMF-008 | P2 | 完了 | [2種類の非同期送信とcron案内](complete/async-delivery.md) | OMF-007 |
| OMF-009 | P2 | 完了 | [同期並列送信と適用条件](complete/parallel-delivery.md) | OMF-007 |
| OMF-011 | P1 | 完了 | [FSE向けフォームブロック・ショートコード](complete/fse-embedding.md) | OMF-004, OMF-005 |
| OMF-012 | P1 | レビュー待ち | [管理項目の一括設定・共通バリデーション・住所自動入力](builder-input-validation.md) | OMF-003, OMF-004 |
| OMF-010 | P2 | レビュー待ち | [全方式の結合検証と利用手順](release-readiness.md) | OMF-004, OMF-005, OMF-008, OMF-009, OMF-011, OMF-013 |
| OMF-014 | P1 | 完了 | [設定・フォームのエクスポート／インポート](import-export.md) | — |
| OMF-015 | P0 | 完了 | CSV出力のファイル名がmd5になる不具合（sanitize_file_name を WP Multibyte Patch が md5 化）を修正 | — |
| OMF-016 | P1 | 完了 | コード方式の検証設定に条件付き必須（`required_if_target` / `required_if_value`：指定項目の値が一致する時だけ必須）を追加 | — |
| OMF-017 | P1 | 完了 | [エクスポート・インポート画面の整理（範囲の選択・項目の選択・秘密情報の廃止）](port-ui.md) | OMF-014 |
| OMF-018 | P0 | 完了 | [秘密情報の暗号化保存と画面への非表示](secret-storage.md) | — |
| OMF-019 | P1 | 完了 | [管理画面の操作結果の通知・CSV出力の画面遷移なし化](../review/admin-action-notices-20261008.md)（2026-10-08 作業分を develop へ統合。CSVのファイル名は OMF-015 の方式に統一） | — |
| OMF-020 | P2 | 完了 | 配布用ファイルだけを集める npm スクリプト（`npm run package`：ビルド → `release/original-mail-form/` と ZIP を作成） | — |
| OMF-021 | P1 | 完了 | 本文へのフォーム設置（ブロック・ショートコード）・ページ検索・連携メタボックスを、公開されている独自投稿タイプにも対応させる（対象はフィルター `omf_embed_post_types` で絞れる） | OMF-011 |
| OMF-022 | P0 | 完了 | 添付保存先の候補から一時フォルダ（`get_temp_dir`・`upload_tmp_dir`・`sys_get_temp_dir`）を除外する（旧フォルダの引き継ぎ候補からも除外） | — |
| OMF-023 | P0 | 完了 | 添付保存先の初期値を `wp-content/uploads/omf-private-{識別子16文字}/` にし、`.htaccess`・空の `index.php`・`README.txt` を置く | OMF-022 |
| OMF-024 | P0 | 完了 | uploads内の保存先は作成時にHTTPで直接取得できないか確認し、取得できた・確認できない場合は保存せずエラーにする（自動で別の場所へ切り替えない） | OMF-023 |
| OMF-025 | P1 | 完了 | 管理画面の保存先指定で、uploads配下はHTTP確認に通れば許可する（それ以外の公開領域は従来どおり拒否） | OMF-024 |
| OMF-026 | P1 | 完了 | 保存済みの保存先が一時フォルダなら、設定画面とプラグインの管理画面で警告して再設定を促す（ファイルは自動移動しない） | OMF-022 |
| OMF-027 | P1 | 完了 | プラグインのバージョンを 1.3.0 に上げ、仕様書 `docs/spec/private-attachments.md` を更新する | OMF-022〜026 |

レビュー: [2026-10-01](../review/complete/2026-10-01-rereview.md)

## 残り

- OMF-013: 修正・ローカル反映・検証済み、利用者レビュー待ち。専用URL・完了単回表示・3画面の独立テンプレート・動的API・foreach用の項目HTML配列・引数で文言を指定する共通ボタン出力・全設置方式の連携ON/OFFを実装。[検証記録](../guide/verification-20261001-flow.md)。
- OMF-012: 利用者確認（狭幅の実機、実送信）
- OMF-010: OMF-013の検証記録を反映済み。利用者の最終確認と実サービス確認後にリリース判断。[動作確認手順書](../guide/acceptance-checklist.md)

## 2026-10-01 載せ替え互換性の修正

原型の設定・未変更テンプレートを維持する修正を実施。手動ファイル交換後の旧方式、管理画面での新方式切り替え、旧方式への復帰、添付・REST・更新メニューを隔離試験で確認。載せ替え81項目（WP 7.1.2／PHP 8.3.33、WP 6.3／PHP 8.0.30）、既存HTTP214項目、PHP回帰9スクリプト、PHP 8.0構文80ファイルが成功。実サービス・公開Release・最終承認はOMF-010のレビュー待ちとして残す。[修正と注意点](../audit/upgrade-compatibility-20261001.md)。
