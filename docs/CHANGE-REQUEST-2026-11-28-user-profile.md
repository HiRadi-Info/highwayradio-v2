# 変更リクエスト（CR-2026-11-28-01）ユーザープロフィール刷新・フォロー機能・通知ポップアップ

| 項目 | 内容 |
|---|---|
| CR 番号 | CR-2026-11-28-01 |
| 起案日 | 2026-11-28 |
| 起案 | Lead（AI エージェント / highwayradio-v2） |
| 対象ブランチ | master（作業ツリー変更・未コミット） |
| 基準コミット | `cc29558 2.0.0-dev8 ー 人気局の数字部分を変更` |
| 対象リリース | 2.0.0-dev9 |
| ステータス | 起案（レビュー待ち） |
| 承認者 | （記入欄） |
| 承認日 | （記入欄） |

---

## 1. 概要

`/user/{user_id}` を「左プロフィールカード + 右アクティビティ（現地調査・予備調査タブ）」の2カラムに刷新し、
フォロー機能、プロフィールリンク、貢献度/報告モーダル、予備調査タブ、フォロー通知、
ヘッダー通知ポップアップを追加する。あわせてプロフィール公開設定を拡張し、通知ページ（`/account/info/notifications`）を廃止する。

本 CR は 2026-11-28 のセッションで実施した以下 3 つの変更をまとめたものである。

1. ユーザープロフィールのレイアウト刷新（2カラム化）
2. 公開設定拡張・フォロー一覧モーダル・フォロー通知・通知ポップアップ化
3. 通知ベルの表示条件変更（ログイン中のみ常時表示）

---

## 2. 背景・目的

- `/user/{user_id}` が単一カラムで、ユーザー情報・貢献度・現地調査が縦に並んでおり、
  プロフィールとしての情報整理と回遊性が低かった。
- ユーザー要望により、以下を新規に提供する。
  - フォロー・フォロワー機能（件数表示と一覧確認）
  - プロフィールに表示するリンク（プロフィール編集から最大5件）
  - 予備調査（放送局の編集履歴）タブ
  - フォローされたときの通知
  - アカウント/設定と同じポップアップ形式で常時参照できる通知 UI
- プロフィール公開設定で「フォロー・フォロワー」「予備調査の記録」も非公開にできるようにする。
- 通知ページはヘッダーのポップオーバーへ統合し、ページ遷移を減らす。

---

## 3. 変更スコープ

### 3.1 対象（In scope）

- `/user/{user_id}` のレイアウト・表示項目・タブ・並び替え
- フォロー/フォロー解除、フォロワー/フォロー一覧 API・モーダル
- プロフィール専用リンク（最大5件）とプロフィール編集 UI
- 貢献度モーダル・報告モーダル（報告 API は V1 から移植）
- 予備調査タブ（`data/detail/{mapId}/edit.db` の集計・キャッシュ）
- プロフィール公開設定ビット（16=予備調査 / 32=フォロー・フォロワー）と各画面への反映
- フォロー通知（`notifications` の type=follow）
- ヘッダー通知ベル＋通知ポップオーバー（ログイン中のみ表示）
- 通知ページの廃止と旧 URL リダイレクト
- バージョン表記の更新（`backend/config.php`: 2.0.0-dev8 → 2.0.0-dev9）
- 関連する CSS / JS / 管理用ドキュメント / 検証スクリプト

### 3.2 対象外（Out of scope）

- フォロワー/フォロー一覧のページング（最大100件で打ち切り）
- フォロー通知の一覧ページ・プッシュ通知・リアルタイム更新
- V1 側 UI のフォロー対応（DB は共通だが V1 UI は未対応）
- 通知設定のポップオーバーへの移設（通知設定は従来どおり `/account/info`）
- 本 CR と無関係な既存の未コミット変更（後述 §12）

---

## 4. 変更内容詳細

### 4.1 ユーザープロフィールの2カラム化

- 左サイド（プロフィールカード）
  - アバター・ユーザー名・フォローボタン
  - ポイント・場所・ロール（公開設定ビットに従い個別非表示）
  - `@ID ・ フォロワー XX ・ フォロー XX`（件数クリックで一覧モーダル）
  - 貢献度ボタン（モーダルで内訳＋GitHub風グラフ）、報告ボタン（アイコンのみ）
  - プロフィールリンク一覧（ホスト・favicon 付き）
  - プロフィール説明
- 右メイン
  - 「現地調査 / 予備調査」タブ
  - 並び替え select（変更時に API 取得・ページ遷移なし）
  - 現地調査は SSR、予備調査はタブ初回表示時に API 取得
- レスポンシブ: 900px 以下で1カラム。ダークモード対応。
- 既存のユーザーによる CSS 調整（`.user-page` の `grid-template-columns: 420px minmax(0,1fr)` / `margin-top: 6px`）は維持。

### 4.2 フォロー機能

- 新テーブル `user_follow`（follower / followed / created_at、複合 PK）。
- 新 API:
  - `POST /api/user/follow`: `{"target":"<外部ID>","action":"follow|unfollow"}`
  - `GET /api/user/follows?user_id=&type=followers|following`: 一覧（最大100件・新しい順）
- プロフィールのフォロー/フォロワー件数クリックでモーダル表示。全非公開ユーザーは「非公開ユーザー」として伏せ字、
  退会/BAN/メール未認証ユーザーは一覧から除外。
- 自分自身へのフォローは 400、非公開（visibility 14）ユーザーは 404、公開設定 bit32 で一覧 API は 403 code4。

### 4.3 プロフィールリンク（最大5件）

- 新テーブル `profile_link`（id / user / name / url / sort / created_at / updated_at）。
- `/account/info/edit` に「リンク（最大5件）」fieldset を追加。追加/削除 UI、5件で追加ボタン無効化。
- 保存は `POST /api/act/edit` の `links` 配列で全置換。6件以上は 400 code10、URL 不正は 400 code11。
- URL は http/https のみ許可（スキーム無しは https:// を補完）。表示は必ず `e()` エスケープ。
- 既存の「リンク共有」（`link` テーブル / `/account/link`）とは別管理。

### 4.4 貢献度・報告モーダル

- 貢献度: 従来ページ内に常時表示していたグラフをボタン＋モーダル表示に変更。
  モーダルではグラフが欠けないよう `:has(.user-contribution-modal)` で最大幅を拡張。
- 報告: V2 未実装だった V1 `POST /api/report/user` を移植。アイコンのみのボタンからモーダルで
  理由（spam/abuse/impersonation/illegal/other）と詳細（1000文字以内）を送信。
  ログイン中かつ自分以外のみ表示。1ユーザー1分5件のレート制限、保存先は
  `data/internal/report_user/`（管理画面の既存形式）。

### 4.5 予備調査タブ

- `data/detail/{mapId}/edit.db`（SQLite）から `COUNT(*)` / `MAX(created_at)` を集計。
- 全 edit.db の (path, mtime, size) 署名付きで `data/internal/check_history/{userId}.json` に集計のみキャッシュ。
  局情報は毎回 map DB から解決。初回のみ全走査（約0.5秒）、以降はキャッシュ。
- 並び替え: 更新日 / 編集回数 / 局名（昇順・降順）。
- userId は UUID 検証してからファイル名に使用（パストラバーサル対策）。

### 4.6 プロフィール公開設定の拡張

```
bit 1  = ポイント（既存）
bit 2  = 役職（既存）
bit 4  = 現地調査の記録（既存。ラベルを「履歴」→「記録」に変更）
bit 8  = プロフィール全体の非公開マーカー（既存・V1 互換）
bit 16 = 予備調査の記録（新規）
bit 32 = フォロー・フォロワー（新規）
全体非公開時の保存値 = 63（1|2|4|8|16|32）
```

- 全体非公開の判定は従来どおり `(flags & 14) === 14` を維持（V1 互換）。
- 反映: プロフィールページ（件数・各タブ）、`GET /api/user/activity`、`GET /api/user/follows`。
- `/account/info/security` の設定 UI と `act.js` の読み書きを6項目対応に変更。

### 4.7 フォロー通知

- `NotificationRepository::TYPES` に `follow` を追加（既定 ON・通知設定で ON/OFF 可能）。
- 新規フォロー成立時のみ、対象ユーザーへ通知を作成。
  - type=follow / title=「{フォローした人の表示名}」さんにフォローされました /
    body=プロフィールを確認できます。/ link=`/user/{外部ID}`
- 再フォロー・unfollow では通知しない。通知作成失敗でもフォロー自体は成功扱い。
- `/account/info` の通知設定に「フォロー」チェックボックスを追加。

### 4.8 通知ポップアップ化・通知ページ廃止

- ヘッダーに通知ベルを設置。**アカウントログイン中のみ常時表示**（未ログインは非表示）。
- アカウント/設定と同じ `menu-popover` で以下を表示。
  - 通知一覧（最大20件・未読表示）
  - 「すべて既読にする」
  - 「通知設定」リンク（`/account/info#notification-settings`）
  - 未読バッジ（ログイン中のみ・0で非表示 / 99+）
  - 項目クリックで既読化（PUT）してリンクへ遷移
- `/account/info/notifications` を廃止（404）。
  - `InfoController` のルート/メソッド、ビュー、アカウントサイドバー、
    `/account/info` の「通知」ボタン、`AccountMenuCatalog` の notifications 項目を削除。
  - 旧 `/account/notifications` は `/account` へ 302。
  - 通知設定フォームは `/account/info` に残す（`id="notification-settings"`）。

---

## 5. 画面・UI 変更

- `/user/{user_id}`: 2カラム化、フォロー件数ボタン、タブ、並び替え、リンク一覧、各種モーダル。
- `/account/info/edit`: プロフィールリンク（最大5件）追加。
- `/account/info/security`: 公開設定を6項目に拡張。
- `/account/info`: 通知設定に「フォロー」追加、通知ボタン削除、通知設定アンカー追加。
- ヘッダー: 通知ベル（ログイン中のみ）。
- 通知ページ（`/account/info/notifications`）: 廃止。
- ダークモード・モバイル（390px）対応。

---

## 6. API 変更一覧

| メソッド | パス | 状態 | 概要 |
|---|---|---|---|
| GET | `/api/user/activity` | 新規 | 現地調査/予備調査の一覧 HTML + 並び替え（公開） |
| POST | `/api/user/follow` | 新規 | フォロー/解除（要ログイン） |
| GET | `/api/user/follows` | 新規 | フォロワー/フォロー一覧（公開・最大100件） |
| POST | `/api/report/user` | 新規 | ユーザー報告（V1 移植・要ログイン・レート制限） |
| POST | `/api/act/edit` | 拡張 | `links` 配列（最大5件・全置換）を追加 |
| GET/PUT | `/api/act/visibility` | 仕様拡張 | ビット16/32 を追加（API 形は不変） |
| GET/PUT | `/api/act/notification` | 仕様拡張 | type=follow の通知を返す（API 形は不変） |

API ドキュメント（`/api-docs` / `ApiDocs.php`）にも新規 API・公開設定・通知の説明を追記済み。

---

## 7. ルーティング変更

| 変更 | パス | 内容 |
|---|---|---|
| 追加 | `GET /api/user/activity` | アクティビティ一覧 |
| 追加 | `POST /api/user/follow` | フォロー/解除 |
| 追加 | `GET /api/user/follows` | フォロー一覧 |
| 追加 | `POST /api/report/user` | ユーザー報告 |
| 削除 | `GET /account/info/notifications` | 通知ページ廃止（404） |
| 変更 | `GET /account/notifications` | 302 先を `/account/info/notifications` → `/account` に変更 |

ルートキャッシュ（`php backend/bin/route-cache.php`）は再生成済み。
静的140 / 動的末端10 / 名前付き159。

---

## 8. DB・データ変更

### 8.1 追加テーブル（act DB・V1 と共通。初回アクセス時に `CREATE TABLE IF NOT EXISTS` で遅延生成）

```sql
CREATE TABLE IF NOT EXISTS user_follow (
  follower CHAR(36) NOT NULL,
  followed CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower, followed),
  KEY idx_followed (followed, created_at),
  KEY idx_follower (follower, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_link (
  id CHAR(36) NOT NULL,
  user CHAR(36) NOT NULL,
  name VARCHAR(50) NOT NULL,
  url VARCHAR(2048) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user (user, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 8.2 既存データへの影響

- `profile_visibility`（`data/account/{id}/profile_visibility`）: 新しいビット16/32を追加。
  既存の 1/2/4/8 の意味は不変。全体非公開は 63 を保存するが、V1 の `&14` 判定は維持される。
- `notifications`: テーブル変更なし（type は VARCHAR）。type=follow の行が追加されうる。
- `data/internal/check_history/`: 予備調査の集計キャッシュ（非公開データ・gitignore 対象）。
- `data/internal/report_user/`: 報告ファイル（既存の管理画面と同じ形式）。
- V1 のデータ・Apache・DB スキーマは変更しない（追加テーブルのみ）。

### 8.3 デプロイ時の DB 権限

遅延生成を利用するため、アプリ用 DB ユーザーに `CREATE TABLE` 権限が必要。
権限を絞る場合はリリース前に上記 DDL を手動適用すること（未適用の場合はフォロー/リンク機能が
エラーまたは空表示にフォールバックする）。

---

## 9. ファイル変更一覧

### 9.1 新規

- `backend/src/Controller/Api/UserActivityController.php`
- `backend/src/Controller/Api/UserFollowController.php`
- `backend/src/Controller/Api/UserFollowsController.php`
- `backend/src/Controller/Api/Report/UserController.php`
- `backend/src/Repository/FollowRepository.php`
- `backend/src/Repository/ProfileLinkRepository.php`
- `backend/src/Support/CheckHistory.php`
- `backend/src/Support/UserActivityPresenter.php`
- `backend/resources/views/components/user-activity-list.php`
- `public_html/js/dev/user.js`
- `tests/pages/verify-user-page.ps1`
- `tests/pages/follow-notification-check.php`
- `tools/verify/user-page.mjs`
- `docs/USER-PAGE-SPEC.md`
- `docs/screenshots/v2/*.png`（14枚: プロフィール各状態・フォロワーモーダル・通知ポップオーバー・公開設定など）

### 9.2 変更（本変更に関係する箇所）

- ページ/ビュー: `pages/user.php`, `pages/account/info/edit.php`, `pages/account/info/home.php`,
  `pages/account/shell.php`, `pages/account/auth/security.php`, `partials/header.php`,
  `layout/app.php`
- コントローラ: `UserController.php`, `Account/InfoController.php`,
  `Account/NotificationsController.php`, `Api/Act/EditController.php`（links 追加）
- リポジトリ/サポート: `Support/UserPrivacy.php`, `Support/AccountMenuCatalog.php`,
  `Repository/NotificationRepository.php`, `Support/ApiDocs.php`
- フロント: `frontend/src/main.js`, `frontend/src/styles/style.css`,
  `frontend/src/styles/dark.css`, `public_html/js/dev/act.js`
- テスト/検証: `tests/views/render.php`, `tests/account/probe-http.ps1`,
  `tools/verify/verify-fixes.mjs`
- ドキュメント: `README.md`, `docs/CONTRACT.md`, `docs/VERIFICATION.md`,
  `docs/screenshots/v2/v2-user.png`, `docs/CHANGE-REQUEST-2026-11-28-user-profile.md`
- 設定: `backend/config.php`（バージョン 2.0.0-dev9）

### 9.3 削除

- `backend/resources/views/pages/account/info/notifications.php`

### 9.4 生成物（gitignore 対象・デプロイ時に再生成）

- `public_html/assets/*`（`npm run build`）
- `public_html/js/minify/*`（`pwsh scripts/js-file-minify.ps1`）
- `storage/cache/routes.php`（`php backend/bin/route-cache.php`）

---

## 10. 既存機能・V1 互換性への影響

- DB は V1 と共通。追加テーブル・追加ビットのみで、既存テーブルの変更・削除はなし。
- V1 のプロフィール表示は従来どおり（bit 16/32 は未知ビットとして無視）。
- V2 で「全体非公開」を保存すると flags=63 になるが、V1 の `&14 === 14` 判定で従来どおり非公開として扱われる。
- 通知ページ廃止により、`/account/info/notifications` へのブックマーク・外部リンクは 404 になる
  （旧 `/account/notifications` は `/account` へ 302）。
- アカウントメニューに「通知」を保存していたユーザーは、保存済みメニューから自動的に除外される
  （`AccountMenuController` が許可 ID でフィルタするため）。
- 通知ベルはログイン中のみ表示。ゲストのヘッダー構成は従来と同じ。
- 既存「リンク共有」（`/account/link`）は変更なし。プロフィールリンクは別テーブル・別 UI。

---

## 11. セキュリティ・プライバシー

- 新規 API の入力は既存の `Input` ヘルパで検証。SQL はすべてプリペアドステートメント。
- フォロー一覧 API は公開設定（bit 32・visibility 14）を尊重し、非公開ユーザーの名前・リンクを伏せる。
- 予備調査キャッシュは userId を UUID 検証してからファイル名に使用（パストラバーサル対策）。
- プロフィールリンクは http/https のみ許可し、表示時に `e()` でエスケープ。
- 報告 API はログイン必須・1分5件制限・詳細1000文字上限・自己報告禁止。
- 通知ポップオーバーはサーバー生成 HTML のみを `innerHTML` に挿入し、ユーザー入力は `escHtml`。
- 通知ベルの未読取得はログイン中のみ（ゲストは API を呼ばない）。
- POST API は既存の同一オリジン検査（`App::checkOrigin`）の対象。

---

## 12. 本 CR と無関係な既存の未コミット変更（レビュー対象外）

以下は本セッション開始前から存在する未コミット変更で、本 CR には含めない（触れていない）。
レビュー時は本 CR の記載箇所のみ確認すること。

- `backend/src/App.php`, `backend/src/Controller/Api/Act/{Challenge,Signup}Controller.php`,
  `backend/src/Controller/Api/InfoController.php`, `backend/src/Controller/AvatarController.php`,
  `backend/src/Support/{DocsSanitizer,LoginSecurity,Mail,Mobile,Push,Turnstile}.php`,
  `backend/src/Support/ClientIp.php`（新規）
- `backend/resources/views/pages/account/{check/form,help,notice}.php`,
  `pages/{home-member,search}.php`, `pages/static/link.php`
- `security-check/2026-11-28_report.md`
- 上記のうち `ApiDocs.php`・`Act/EditController.php`・`frontend/src/styles/style.css` は
  既存変更と本 CR の変更が同一ファイルに混在している。差分レビュー時は注意すること。

---

## 13. パフォーマンス

- プロフィールページ: フォロー件数（2サブクエリ）・リンク（1クエリ）を追加。予備調査一覧は初期表示では取得しない。
- 予備調査タブ: 初回 API 約0.5秒（70 edit.db 走査）→ 以降は署名付きキャッシュで高速。
- 通知: ログイン中のみ、ページ表示ごとに未読数取得の API 1回。通知ポップオーバーを開いたときのみ一覧取得。
- フォロー一覧 API: 最大100件・JOIN 1クエリ＋COUNT 1クエリ。
- CSS/JS は既存ビルドに追加（新規バンドルなし）。

---

## 14. 検証結果

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint（作業ツリーの変更/新規 .php 44ファイル。既存未コミット分を含む） | `php -l` | エラー0 |
| ルーター単体テスト | `php tests/run.php` | 38 / 38 OK |
| ルートキャッシュ | `php backend/bin/route-cache.php --check` | 最新 |
| リポジトリ実DB | `php tests/pages/verify-repositories.php` | 70 / 70 OK |
| API 回帰 | `php tests/pages/verify-api.php http://127.0.0.1:8080` | 21 / 21 OK |
| ユーザーページ HTTP | `pwsh tests/pages/verify-user-page.ps1 -BaseUrl http://127.0.0.1:8080` | 91 / 91 OK |
| ユーザーページ E2E | `cd tools/verify; node user-page.mjs` | 42 / 42 OK |
| 通知ポップオーバー E2E | `node tools/verify/verify-fixes.mjs` | 通知関連 OK（既存2項目は対象外の既存失敗） |
| アカウント HTTP プローブ | `pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080` | 51 ok / 0 ng |
| ビューレンダリング | `php tests/views/render.php` | 48ケース・home-member 3件のみ既存NG |
| 通知ベルの表示条件 | HTTP 確認 | 未ログイン: 非表示 / ログイン中: 表示 |

主な確認内容:

- 未ログイン/ログイン中のプロフィール表示、フォロー/解除、フォロワー数 ±1。
- フォロー通知が新規時のみ1件作成され、再フォローでは増えないこと（DB 件数）。
- 公開設定 4/16/32/63 の各表示と API の 403 コード。
- フォロワー一覧モーダル（API 200・一覧・非公開ユーザーの伏せ字）。
- 通知ポップオーバー（一覧・未読・すべて既読・通知設定リンク・未読バッジ）。
- 通知ページ廃止（404）と旧 URL リダイレクト。
- ダークモード・390px モバイル・コンソールエラーなし。

### 未検証・制約

- 本番 Turnstile 実キー環境でのプロフィール編集・報告の送信。
- MySQL の DDL 権限が制限された本番 DB でのテーブル自動生成。
- 実データ量が増えた場合の edit.db 走査時間（現在70局）。
- フォロー通知の実ブラウザでの受信表示（DB 作成と API 返却で代替確認）。
- `tools/verify/verify-fixes.mjs` の既存2失敗（Top お知らせカード0件・アカウントメニュー旧モーダル前提）は本 CR と無関係。

---

## 15. リスクと対策

| リスク | 影響 | 対策 |
|---|---|---|
| DB ユーザーに CREATE TABLE 権限がない | フォロー/リンク機能が使用不可 | リリース前に §8.1 の DDL を手動適用、または権限付与 |
| 通知ページ廃止でブックマークが 404 | 一部ユーザーの導線断 | 旧 `/account/notifications` は `/account` へ 302。ヘッダー通知で代替 |
| 通知 type=follow が既定 ON | 新種別の通知が届く | 通知設定で OFF 可能。既存ユーザーにも設定 UI を表示 |
| 予備調査タブの初回が遅い | 体感速度低下 | 署名付きキャッシュ。初回のみ約0.5秒 |
| edit.db の数が将来増加 | 走査時間増 | 現在70局。増加時はグローバルインデックス化を検討（残課題） |
| visibility 63 の V1 互換 | V1 で表示崩れ | `&14 === 14` 判定を維持。V1 は新ビットを無視 |
| ログイン中ページで未読取得 API が1回増える | 僅かな負荷 | 未読数のみ取得。ゲストは呼ばない |

---

## 16. デプロイ手順

1. コードを配置（本 CR のファイル一式）。
2. 必要に応じて DB に §8.1 の DDL を適用（または CREATE 権限を確認）。
3. `cd frontend; npm install; npm run build`
4. `pwsh scripts/js-file-minify.ps1`
5. `php backend/bin/route-cache.php`
6. `data/`（特に `data/internal/`, `data/detail/`）の読み書き権限を確認。
7. HTTP スモーク（`pwsh tests/account/probe-http.ps1`, `pwsh tests/pages/verify-user-page.ps1` など）。

---

## 17. ロールバック手順

1. 本 CR のコード変更を revert（削除した通知ビューの復元を含む）。
2. `cd frontend; npm run build` / `pwsh scripts/js-file-minify.ps1` / `php backend/bin/route-cache.php` を再実行。
3. 任意: `DROP TABLE user_follow, profile_link`（V1 は参照しないため残置も可）。
4. 任意: `data/internal/check_history/` を削除（キャッシュのみ）。
5. 公開設定 flags 63 は V1 互換のためそのままで問題ないが、新ビットのみの設定（16/32 単独）は
   V1 では無視され表示される点に注意。

---

## 18. 既知の残課題・対象外

- フォロワー/フォロー一覧のページング・無限スクロール（現在最大100件）。
- フォロー通知のリアルタイム更新（ポーリング・WebSocket なし。ページ表示時に取得）。
- 通知のプッシュ通知連携。
- V1 UI のフォロー表示・通知ポップアップ対応（DB 共通のため V1 は未対応のまま）。
- edit.db が大幅に増えた場合の予備調査集計のスケール対策。
- `home-member.php` の既存未コミット変更に起因するビューテスト3件NG（本 CR 対象外）。

---

## 19. レビュー・承認観点

- [ ] プロフィール2カラムのレイアウト・レスポンシブ・ダークモード
- [ ] フォロー一覧の公開範囲（bit32）と非公開ユーザーの伏せ字
- [ ] 公開設定ビット16/32 と V1 互換性（flags 63 / `&14` 判定）
- [ ] 通知ページ廃止の周知・旧 URL の扱い
- [ ] フォロー通知の既定 ON・通知設定 UI
- [ ] 通知ベルのログイン中のみ表示
- [ ] DB 追加テーブルの本番適用方法（DDL 権限）
- [ ] 予備調査集計のパフォーマンスとキャッシュの扱い
- [ ] プロフィールリンクの URL 検証・XSS 対策

---

## 20. 参考ドキュメント

- `docs/USER-PAGE-SPEC.md`（実装仕様・追補）
- `docs/CONTRACT.md` §20 / §21
- `docs/VERIFICATION.md`（2026-11-28 の検証履歴）
- `docs/screenshots/v2/`（スクリーンショット一式）
- `security-check/2026-11-28_report.md`（既存のセキュリティレポート・対象外）
