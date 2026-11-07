# Legacy 移行 完了レポート（backend/src/Legacy → V2 アーキテクチャ）

完了日: 2026-11-08 / Lead + 5 担当
関連: AGENTS.md, docs/CONTRACT.md, docs/ARCHITECTURE.md, docs/VERIFICATION.md

## 1. 概要

フェーズ2 まで `backend/src/Legacy`（V1 の `src/router` / `src/function.php` / `src/class.php` の移植）に
フォールバックしていた `/account/*` と `/api/*` を、V2 の現行アーキテクチャへ移行した。

- ルーティング: `#[Route]` 属性 + コンパイル済みキャッシュ（`App\Routing`）
- コントローラ: `App\Controller\...`（`Request` を受け取り `Response` を返す）
- データ: `App\Repository\...`（`App\Database\Database` 経由・V2 複製 DB）
- ロジック: `App\Support\...`
- HTML: `backend/resources/views/pages/...`（`e()` エスケープ）

**LegacyBridge フォールバックと `backend/src/Legacy` は削除済み。**
未登録の `/api/*` は V1 互換の JSON 404（`{"status":false,"code":404}`）、その他は 404 ページ。

## 2. 移行規模

| 項目 | 移行前 | 移行後 |
|---|---|---|
| Legacy Router クラス | 64 | 0（削除） |
| functions.php / class.php / docs.php / push.php | 4 ファイル / 約 4,000 行 | 0（App\Support / Repository へ移植） |
| ルート | 属性ルート + Legacy フォールバック | 属性ルートのみ（静的 131 / 動的末端 9 / 名前付き 147） |
| /account/* | 23 ページが Legacy | 全ページが `App\Controller\Account\*` |
| /api/* | 45 本が Legacy | 全 API が `App\Controller\Api\*` |

移植時に V1 で未移植だった API も補完した（`/api/admin/{mode,point,user/edit}`, `/api/notice/admin`）。

## 3. 最終構成

~~~
backend/src/
  Controller/
    Account/        Dashboard, Info, Point, Link, Help, Notice, Notifications, Favorites
    Account/Auth/   Login, Signup, Logout, Recover, ResetPassword, Verify, Totp,
                    Challenge, BasicAuth, Ban, Security, LoginHistory
    Account/Admin/  Admin, Users, Check, Survey, Mode, Comment, Contact, Point, ReportUser + AdminAccess/Presenter
    Account/NoticeAdmin/
    Api/            Info, Status, Detail, NoticeApi, Mobile + Admin/
                    Act/（18 本）, Check/（4）, Survey/（4）, Reception/（3）, Notice/
  Repository/       Account, Auth, Admin, NoticeAdmin, Notification, Check, Survey, Mobile,
                    StationApi, Notice, Detail, Station, User, Docs, Comment, EditHistory
  Support/          Auth, Input, Uuid, ErrCode, Points, AccountPage, AccountFiles, NoticeState,
                    Notification（Repository）, Image, Turnstile, LoginSecurity, SecurityToken, Mail,
                    LineString, EditRecord, Media, Push, Mobile, 既存の UserRole/UserAvatar/UserPrivacy/
                    Dates/EditHistory/ContributionGraph など
backend/resources/views/pages/account/  … ダッシュボード・info・認証・管理・通知・調査ページ
~~~

- アカウントページ共通シェル: `App\Support\AccountPage::render()` + `views/pages/account/shell.php`
- ページ固有 JS: View データの `page_scripts`（layout が `<script defer>` を出力）。
  `/account` 配下は V1 と同じく act.js / account-auth.js / line-editor.js を layout 側でも自動付与する。

## 4. 移行したルート（概要）

| 区分 | ルート |
|---|---|
| 認証 API | /api/act/{login,logout,signup,reset-password,totp,challenge,basic-auth,edit,leave,visibility,suspicious-login,notification,notification/settings,favorite,link,authn,avatar,info,img} |
| 調査 API | /api/check/{add,edit,remove,conflict}, /api/survey/{map,form,upload,audio}, /api/reception{,/history,/report} |
| モバイル API | /api/mobile/{list,version,gps,gps/delete,pass,passes,notices,notice/{id},notice/read,push/key,push/subscribe,push/unsubscribe} |
| 管理 API | /api/admin/{mode,point,user/edit}, /api/notice/admin |
| 公開 API | /api/info, /api/status, /api/detail, /api/notice |
| 認証ページ | /account/{login,signup,logout,recover,reset-password,verify,totp,challenge,basic-auth,ban} |
| アカウント | /account, /account/{point,link,help,notice,notifications,favorites} |
| ユーザー情報 | /account/info{,/edit,/security,/login-history,/graph,/notifications,/favorites,/leave} |
| 調査ページ | /account/check{,/add,/edit}, /account/survey{,/add,/edit} |
| 管理画面 | /account/admin{,/users,/users/edit,/check,/survey,/mode,/comment,/contact,/contact/view,/point,/report/user,/report/user/view,/sendReply,/deleteContact,/reportUserDelete}, /account/notice/admin{,/add,/edit} |

## 5. 仕様差・注意点（意図的なもの）

- API の TOTP 未認証時は 401 `{"status":false,"code":-1}` に統一（V1 は accountCheck() が 302 を返す箇所があった）。
- 未文書化の HTTP メソッド（例: GET /api/act/login）は 405 JSON。documented メソッドは V1 と同じ。
- JSON は compact 出力（V1 の echoJson は pretty print）。キー・status・code 値は同一。
- 認証ページの Turnstile sitekey は `config('legacy.turnstile_sitekey')`（develop は公式テストキー）。
- V2 複製 DB の外部キーが V1 DB を参照していた問題を修正:
  `scripts/fix-v2-foreign-keys.php` で `highwayradio_{map,act}` → `*_v2` へ貼り替え。
  `scripts/setup-phase2.ps1` も複製後に自動実行する。
- SMTP・画像/音声 CDN は開発では安全に失敗する（V1 と同じ code 98/99 系）。

## 6. 検証結果（最終）

| 検証 | 結果 |
|---|---|
| PHP lint（backend/public/scripts/tests/tools、vendor 除く） | 520 ファイル エラー 0 |
| `php tests/run.php` | 38 / 38 OK |
| `php tests/pages/verify-repositories.php` | 70 / 70 OK |
| `php backend/bin/route-cache.php` | OK（静的 131 / 動的末端 9 / 名前付き 147） |
| `pwsh tests/account/probe-http.ps1` | 48 / 48 OK（管理者 role>=3 は -Admin で 57 / 57 OK） |
| `php tests/pages/verify-api.php` | 21 / 21 OK |
| `pwsh scripts/smoke.ps1` | 27 ページ + assets OK |
| `node tools/verify/check.mjs` | 116 / 116 OK |
| `node tools/verify/verify-fixes.mjs` | 44 / 44 OK |
| `node tests/account/account-e2e.mjs` | 23 / 23 OK |
| `node tools/verify/verify-mobile.mjs` | ALL OK（29 項目） |
| Legacy vs V2 の JSON/HTML 比較 | 各担当が移行前後で `status`・JSON キー・code・主要 DOM を比較し一致（差分は動的日時・JSON 整形のみ） |

## 7. 今後の運用

- 新規ページ/API は `#[Route]` コントローラ + Repository/Support + View で追加する（本ドキュメントの規約を踏襲）。
- コントローラを追加・変更したら `php backend/bin/route-cache.php` を実行し、`--check` で最新を確認する。
- 本番デプロイ時は `cd backend; composer install --no-dev -o`（PSR-4 は `App\\` のみ）。
- V2 DB を再作成したら `php scripts/fix-v2-foreign-keys.php` を実行する（setup-phase2.ps1 は自動実行）。
- 回帰テスト: 上記 6 章のコマンド一式（開発サーバー 8080 起動・test-account 作成済みが前提）。