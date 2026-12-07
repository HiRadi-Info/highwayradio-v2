# /user/{user_id} プロフィールページ リニューアル仕様（Lead 確定）

最終更新: 2026-11-28 / Lead
対象: `/user/{user_id}`（UserController）とプロフィール編集、関連 API / JS / CSS。

## 1. 目的・完成イメージ

`/user/{user_id}` を「左プロフィールサイド + 右アクティビティ」の2カラムに刷新する。

左サイド（プロフィールカード）:
- アバター + ユーザー名（フォローボタンを同居）
- ポイント ・ 場所 ・ ロール（公開設定ビットに従い個別に非表示）
- @ID ・ フォロワー XX ・ フォロー XX
- 貢献度ボタン（クリックでモーダル表示）／報告ボタン（アイコンのみ）
- リンク一覧（プロフィール編集から最大5件登録。未登録なら非表示）
- プロフィール説明

右メイン:
- タブ「現地調査」「予備調査」
- 並び替えセレクト（変更時に API で取得し、ページ遷移しない）
- アクティビティ一覧（現地調査=タイル、予備調査=局の行）

フォロー機能は新規追加（user_follow テーブル）。既存の「リンク共有」とは別に
プロフィール専用リンク（profile_link テーブル）を持つ。予備調査タブは各局の
編集履歴（`data/detail/{mapId}/edit.db`）から集計する。

## 2. ファイル所有権（このタスク内）

| 担当 | 編集してよいファイル |
|---|---|
| backend（teammate） | backend/src/Repository/{FollowRepository.php, ProfileLinkRepository.php, UserRepository.php}（新規2 + 追記）/ backend/src/Support/CheckHistory.php（新規）/ backend/src/Controller/UserController.php / backend/src/Controller/Api/UserActivityController.php（新規）/ backend/src/Controller/Api/UserFollowController.php（新規）/ backend/src/Controller/Api/Report/UserController.php（新規）/ backend/src/Controller/Api/Act/EditController.php / backend/src/Controller/Account/InfoController.php / backend/src/Support/ApiDocs.php |
| views-ui（teammate） | backend/resources/views/pages/user.php / backend/resources/views/components/user-activity-list.php（新規）/ backend/resources/views/pages/account/info/edit.php / backend/resources/views/layout/app.php / frontend/src/styles/style.css / frontend/src/styles/dark.css / public_html/js/dev/user.js（新規）/ public_html/js/dev/act.js / tests/views/render.php |
| Lead | docs/ すべて、最終 route-cache、統合・E2E 検証、必要に応じた修正 |

担当外ファイルは編集しない。競合しそうなら Lead に send_message。

## 3. DB 追加（act DB。V1 と共通。CREATE TABLE IF NOT EXISTS をリポジトリ内で遅延実行）

### 3.1 user_follow

```sql
CREATE TABLE IF NOT EXISTS user_follow (
  follower CHAR(36) NOT NULL,
  followed CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower, followed),
  KEY idx_followed (followed, created_at),
  KEY idx_follower (follower, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### 3.2 profile_link

```sql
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

- ensureTable() は NotificationRepository::ensureTable() と同じ「static bool 済みフラグ」パターン。
- 失敗時は error_log し、表示は空扱い（500 にしない）。

## 4. ページデータ契約（UserController::show → pages/user.php）

既存キーは維持し、以下を追加する。

```php
'user' => [
  // 既存: id, user_id, name, avatar_url, icon_url, description_html,
  //       location, point, point_text, role_text, role_label, role_icon,
  //       hidden_point, hidden_role, hidden, hidden_profile, unavailable, warning,
  //       status, visibility, surveys_hidden, state
  'followers' => int,          // フォロワー数（公開）
  'following' => int,          // フォロー数（公開）
  'is_self' => bool,
  'is_following' => bool,      // ログイン中のみ意味あり（未ログインは false）
  'can_follow' => bool,        // ログイン中 && 自分以外 && 表示可能
  'can_report' => bool,        // ログイン中 && 自分以外
  'links' => [                 // プロフィールリンク（最大5件）。0件なら []
    ['id'=>string,'name'=>string,'url'=>string,'host'=>string],
  ],
],
'contribution_html' => string, // 既存
'contrib_total' => int,        // 既存
'contrib_summary' => ['total'=>int,'survey'=>int,'check'=>int,'comment'=>int],
'surveys' => list<既存 survey item>, // 既存
'surveys_hidden' => bool,      // 既存
'sort' => 'date'|'posted',     // 既存
'order' => 'ASC'|'DESC',       // 既存
'activity_api_url' => string,  // url('api.user.activity') 例: /api/user/activity
'hidden_flags' => [...],       // 既存
```

- 非表示/利用不可/未存在時（renderState）: `user` は null のまま。追加キーは不要。
- フォロー数・リンクは `Database::act()` の新テーブルから取得。テーブル未作成でも 0 / [] を返す。
- 予備調査一覧は**ページ初期表示では取得しない**（右メインの「予備調査」タブは JS が初回表示時に API 取得）。
- 現地調査一覧は従来どおり SSR（最大10件）。
- 自分自身のページでもフォロー数・リンク・貢献度は表示。フォローボタンは出さない。

survey item 形状（既存のまま）:
`date, station_name, name, road_code, road_name, detail_url, url, memo, posted_date, posted_title`

## 5. 新規 API

### 5.1 GET /api/user/activity（name: api.user.activity）

クエリ: `user_id`（外部ID・必須）, `type=survey|check`（既定 survey）, `sort`, `order`。

- survey の sort: `date`（調査日・既定） | `posted`（投稿日）。order 既定 DESC。
- check の sort: `updated`（最終編集・既定） | `count`（編集回数） | `name`（局名）。order 既定 DESC。
- 件数は最大10件。
- レスポンス 200:
```json
{"status":true,"data":{"html":"<div class=\"user-activity-list\">...</div>","type":"check","sort":"updated","order":"DESC","count":3}}
```
  `html` は `components/user-activity-list` の partial 結果（信頼済み HTML。クライアントは innerHTML で挿入）。
- エラー（JSON）:
  - 400 `{"status":false,"code":1}` user_id/type/sort/order 不正
  - 404 `{"status":false,"code":2}` ユーザーなし・利用不可
  - 403 `{"status":false,"code":3}` 非公開（visibility & 14 === 14）
- 非公開設定（visibility & 4）のときは survey/check とも
  `<div class="alert2 info">このユーザーは現地調査の履歴を非公開にしています。</div>` を返す（count 0）。
- 認証不要。Cache-Control: private, no-store を付ける。

### 5.2 POST /api/user/follow（name: api.user.follow）

JSON body: `{"target":"<外部 user_id>","action":"follow"|"unfollow"}`。
- 認証: `Auth::check(false)`（TOTP 未認証でも可）。未ログインは 401 `{"status":false,"code":-1}`。
- 自分自身は 400 code 3、対象なし/非公開は 404 code 2、target/action 不正は 400 code 1。
- 成功: `{"status":true,"following":bool,"followers":int,"following":int}`（対象ユーザーの数）。
- 二重フォロー・未フォロー解除はエラーにせず成功扱い（INSERT IGNORE / DELETE）。
- DB エラーは 500 `{"status":false,"code":99}`。

### 5.3 POST /api/report/user（name: api.report.user）

V1 `src/router/Api/Report/User.php` を移植。`backend/src/Support/ApiDocs.php` の
「api-report-user」記載のコード体系に一致させる（401/400/404/429/500、code 1/2/3/4/99）。
- 認証: `Auth::check(false)`。
- レート制限: 1ユーザー1分5件（V1 と同じ sys_get_temp_dir ファイル方式）。
- 保存先: `content_path('internal/report_user/YYYYmmdd-HHMMSS_乱数.txt')`。
  管理者ページ（AdminRepository::reportFiles）と同じ形式（Date/Reporter/ReporterID/Target/TargetID/Reason/Detail 行）。
- reason は spam/abuse/impersonation/illegal/other、不正値は other。detail 1000文字以内。
- Content-Type: application/json。

### 5.4 プロフィール編集のリンク（既存 API を拡張）

`POST /api/act/edit` の JSON に `links`（配列）を追加。
```json
{"name":"...","email":"...","desc":"...","location":"...","pass0":"","pass1":"","pass2":"",
 "cf-turnstile-response":"...",
 "links":[{"name":"X","url":"https://x.com/..."}]}
```
- 最大5件。超過は 400 `{"status":false,"code":10,"message":"links_too_many"}`。
- 各要素: name 1〜50文字必須、url 1〜2048文字。URL はスキーム無しなら https:// を補完し、
  FILTER_VALIDATE_URL で検証。不正は 400 code 11。
- 保存は「全置換」（transaction: DELETE → INSERT）、sort は配列順。
- プロフィール本体の更新より前にリンク検証を行い、不正なら何も更新しない。
- Turnstile 検証は従来どおり必須。
- レスポンスは保存後の本人確認結果を返す:
  `{"status":true,"code":0,"links":[{"url":"https://...","verified":true|false},...]}`（保存した順）。

### 5.5 rel="me" 本人確認（Mastodon 等）

Mastodon のプロフィール「リンクの本人確認」と同じ仕組みを実装する。

- 公開プロフィール（`/user/{user_id}`）のリンクは `rel="me noopener noreferrer"` で出力する。
  相手側（Mastodon 等）がこのプロフィール URL への rel="me" リンクを持っていれば、相手側で本人確認できる。
- 逆方向の確認: `POST /api/act/edit` でリンクを保存したとき、各 URL を取得して
  「このプロフィール URL への rel="me" リンク」が含まれているかを確認し、結果を
  `profile_link_verify` テーブル（act DB）へキャッシュする。
  - URL が前回と同じでキャッシュが新しい（24時間）場合は再取得しない。
  - 通信エラーは 1時間後に再試行（既存の結果は維持）。
  - 1回の保存で外部へアクセスする合計時間は最大4秒（`ProfileLinkVerifier::FETCH_BUDGET`）。
- 表示: 本人確認済みのリンクには緑のチェック（`user-link-verified` / `profile-link-verified`）を付ける。
- セキュリティ: 外部取得は `App\Support\ProfileLinkVerifier` が担当し、
  - http/https のみ・ポート80/443のみ（テスト用の `$allowPrivate` は本番コードから使わない）
  - private/reserved IP・localhost を拒否（DNS 解決後の IP を検査し CURLOPT_RESOLVE で固定）
  - リダイレクトは最大3回・都度 URL を再検査、レスポンスは 512KiB・タイムアウト付き
- テーブル生成に失敗しても 500 にせず、本人確認なし（バッジ非表示）で動作する。

## 6. 予備調査（CheckHistory）

`App\Support\CheckHistory::forUser(string $internalUserId, string $sort='updated', string $order='DESC', int $limit=10): list<array>`

- データ源: `content_path('detail')` 配下の UUID ディレクトリの `edit.db`（SQLite, edits テーブル）。
  `SELECT COUNT(*) AS c, MAX(created_at) AS m FROM edits WHERE user = ? GROUP BY user` を局ごとに実行。
- ファイルは EditHistoryRepository と同じ読み取り専用 PDO オプションで開く（Pdo\Sqlite 定数）。
- キャッシュ: 全 edit.db の (path, mtime, size) から署名を作り、
  `content_path('internal/check_history/' . $userId . '.json')` に
  `{"signature":"...","stations":{"<mapId>":{"count":n,"last":"Y-m-d H:i:s"}}}` を保存。
  - 署名一致ならファイルを読むだけ（stat 70件程度で高速）。
  - 不一致・キャッシュ無しなら全 edit.db を走査して再生成（初回 ~500ms を許容）。
  - ディレクトリが無ければ mkdir。書き込み失敗は無視してそのまま返す。
  - `$userId` は UUID 検証してからファイル名に使う（パストラバーサル防止）。
- 並び: `updated`=`last`、`count`=`count`、`name`=局名。order で反転。同値は last 降順で安定化。
- 上位 limit 件について `StationRepository::findSummariesByIds()` で局情報を解決し、以下を返す:
```php
['map_id'=>string,'name'=>string,'road_code'=>string,'road_name'=>string,
 'url'=>string,          // url('detail', ['id'=>StationPresenter::detailId($station)])
 'numbering_url'=>string,// road_code が無ければ ''
 'edit_count'=>int,'last_edit'=>'Y/m/d H:i']
```
（JSON キャッシュには集計値のみ保存し、局情報は毎回 DB から解決する）

## 7. ビュー / マークアップ契約（pages/user.php）

`$user !== null` かつ表示可能な場合の構造。クラス名は JS/CSS と共通の契約。

```html
<div class="user-page">
  <aside class="user-profile-card">
    <div class="user-profile-head">
      <img class="user-icon" src="..." alt="名前">
      <div class="user-profile-info">
        <div class="user-profile-name-row">
          <h1 class="user-name">名前</h1>
          <!-- can_follow のときだけ -->
          <button type="button" class="btn user-follow-btn" data-follow-user="外部ID"
                  data-following="0|1" data-api-url="/api/user/follow" aria-pressed="false">
            <span class="user-follow-label">フォロー</span>
          </button>
        </div>
      </div>
    </div>
    <!-- メタ情報はアバター行の外に置き、カード全幅で折り返しを抑える -->
    <p class="user-profile-meta">coins ポイント ・ map-pin 場所 ・ role ロール</p>
    <p class="user-profile-id">
      <span class="user-id">@外部ID</span> ・
      <span class="user-follow-stat">フォロワー <strong data-followers-count>12</strong></span> ・
      <span class="user-follow-stat">フォロー <strong data-following-count>3</strong></span>
    </p>
    <div class="user-profile-actions">
      <button type="button" class="btn" data-contribution-open>chart-column 貢献度</button>
      <!-- can_report のときだけ。アイコンのみ -->
      <button type="button" class="btn icon-only user-report-btn" data-report-user="外部ID"
              title="報告" aria-label="報告">flag</button>
    </div>
    <!-- links が1件以上のときだけ -->
    <div class="user-links">
      <h2 class="user-links-title">リンク</h2>
      <ul class="user-link-list">
        <li><a class="user-link" href="..." target="_blank" rel="me noopener noreferrer">
          <img class="user-link-favicon" src="https://t2.gstatic.com/faviconV2?...&url=ENCODED_URL" alt="" loading="lazy">
          <span class="user-link-name">名前</span>
          <!-- verified=true のときだけ -->
          <span class="user-link-verified" title="本人確認済み" aria-label="本人確認済み">circle-check</span>
          <span class="user-link-host">host</span>
        </a></li>
      </ul>
    </div>
    <div class="user-profile-desc"><p>説明（改行保持）</p></div>
  </aside>

  <section class="user-main">
    <div class="user-tabs" role="tablist" aria-label="アクティビティ">
      <button type="button" class="user-tab is-active" data-user-tab="survey"
              role="tab" aria-selected="true">camera 現地調査</button>
      <button type="button" class="user-tab" data-user-tab="check"
              role="tab" aria-selected="false">edit 予備調査</button>
    </div>
    <div class="user-tab-panels">
      <section class="user-tab-panel" data-user-panel="survey" role="tabpanel">
        <div class="user-panel-toolbar">
          <label class="user-sort"><span>並び替え</span>
            <select class="input" data-user-sort data-api-url="/api/user/activity"
                    data-user-id="外部ID" data-type="survey">
              <option value="date:DESC">調査日（新しい順）</option>
              ...
            </select>
          </label>
        </div>
        <div class="user-activity" data-user-activity>SSR の一覧 HTML</div>
      </section>
      <section class="user-tab-panel" data-user-panel="check" role="tabpanel" hidden>
        <div class="user-panel-toolbar">
          <label class="user-sort"><span>並び替え</span>
            <select class="input" data-user-sort data-api-url="/api/user/activity"
                    data-user-id="外部ID" data-type="check">
              <option value="updated:DESC">更新日（新しい順）</option>
              ...
            </select>
          </label>
        </div>
        <div class="user-activity" data-user-activity data-lazy="1" data-api-url="/api/user/activity"
             data-user-id="外部ID" data-type="check">
          <div class="alert2 info">読み込んでいます...</div>
        </div>
      </section>
    </div>
    <!-- 貢献度モーダル用の隠しソース -->
    <div id="user-contribution-source" hidden>
      <div class="user-contribution-modal">
        <p>過去1年の貢献 <strong>N</strong> 件</p>
        <div class="contrib-summary">survey/check/comment の badge</div>
        {contribution_html}
      </div>
    </div>
  </section>
</div>
```

- `surveys_hidden` のとき両パネルに
  `<div class="alert2 info">このユーザーは現地調査の履歴を非公開にしています。</div>`
  を出し、並び替えは非表示（もしくは disabled）。
- 現地調査0件: `<div class="alert2 info">まだ現地調査の投稿はありません。</div>`
- 予備調査0件（API 返却時）: `<div class="alert2 info">まだ予備調査の記録はありません。</div>`
- 状態表示（not_found/hidden/unavailable/warning）は現行の alert2 を維持。
- `show_title=false` のまま。ページ h1 は left card のユーザー名。

### 7.1 コンポーネント `components/user-activity-list.php`

API と SSR の両方で使う。データ:
```php
['type'=>'survey'|'check', 'items'=>list<...>, 'hidden'=>bool]
```
- survey: 既存の `.tile-container` + `.tile`（日付 - 局名リンク、ナンバリング、道路名、投稿日、memo）。
- check: `<div class="user-check-list">` + `.user-check-item`（詳細ページへのリンク、ナンバリング画像、
  局名、道路名、編集回数、最終更新日）。
- 上記 empty/hidden メッセージ。

## 8. JS 契約（public_html/js/dev/user.js）

`/user/*` でのみ layout/app.php が読み込む（`$requestPath` が `^/user/` のとき user.js を追加）。
Turbo 対応のため `turbo:load` と初回 DOMContentLoaded の両方で初期化し、二重初期化ガードを持つ
（user-card.js と同じ IIFE + window フラグ）。`window.showAlert`, `window.modalControl` を利用。

- タブ: `.user-tab` クリックで `is-active` / `aria-selected` を切替、対応する `[data-user-panel]` の
  `hidden` を切替。予備調査パネル初回表示時、`[data-user-activity][data-lazy="1"]` なら
  select の値で API を fetch して innerHTML を差し替える（ローディング表示→失敗時 alert2）。
- 並び替え: `[data-user-sort]` の change で
  `GET {api-url}?user_id=...&type=...&sort=...&order=...` を fetch。
  `data.html` を `[data-user-activity]` に innerHTML 挿入。fetch 中は select を disabled。
  失敗時は `window.showAlert` でエラー表示し、既存表示は保持。
- フォロー: `[data-follow-user]` クリックで POST `/api/user/follow`
  `{"target":..., "action": following ? "unfollow" : "follow"}`。成功時に `data-following`、
  ラベル（フォロー/フォロー中）、`aria-pressed`、`[data-followers-count]` を更新。
  未ログイン（401）はログインページへ誘導する旨を showAlert。
- 貢献度: `[data-contribution-open]` クリックで `#user-contribution-source` の innerHTML を
  `modalControl(true, "貢献度", html)` で表示。
- 報告: `[data-report-user]` クリックでモーダルを組み立てる。
  - reason select（スパム/迷惑行為/なりすまし/違法/その他 = spam/abuse/impersonation/illegal/other）
  - detail textarea（maxlength 1000, required）
  - 送信 → POST `/api/report/user` `{"target","reason","detail"}`。
  - 成功でモーダルを閉じ `showAlert("報告しました。","success")`。エラーはコード別メッセージ。
- XSS: 動的 HTML はサーバー返却 HTML のみ innerHTML。ユーザー入力は escHtml してから挿入。
- `/* html */` コメントを HTML テンプレート先頭に付ける（プロジェクト流儀）。

## 9. プロフィール編集（account/info/edit.php）

「基本情報」fieldset の後に追加:

```html
<fieldset class="form-section" data-profile-links>
  <legend class="section-title">link リンク（最大5件）</legend>
  <p class="section-desc">プロフィールに表示するリンクです。X・Instagram・ブログなど最大5件。<br>
    リンク先のページに、このプロフィールへの <code>rel="me"</code> リンクを貼ると本人確認済みマークが付きます。</p>
  <div class="profile-link-rows" data-profile-link-rows>
    <!-- 既存分 -->
    <div class="profile-link-row">
      <input class="input" data-link-name maxlength="50" placeholder="表示名（例: X）" value="...">
      <input class="input" data-link-url maxlength="2048" placeholder="https://..." value="...">
      <span class="profile-link-verified" data-link-verified title="本人確認済み（rel=&quot;me&quot;）"
            aria-label="本人確認済み" hidden>circle-check</span>
      <button type="button" class="btn outline red icon-only" data-link-remove title="削除" aria-label="削除">trash</button>
    </div>
  </div>
  <button type="button" class="btn light" data-link-add>plus 追加</button>
  <small data-link-limit>最大5件まで登録できます。</small>
</fieldset>
...
<button class="btn blue" data-edit-submit>pencil 変更</button>
```

- `account/info/edit` の `$profile_links`（配列。`verified` を含む）を表示。
- act.js: 行追加/削除、5件で追加ボタン disabled。
- 削除ボタンは赤の outline（`btn outline red icon-only`）。
- 保存処理は送信ボタンを `[data-edit-submit]` で特定する（リンク行の削除ボタンを書き換えない）。
  旧実装は `form.querySelector("button")` が先頭の削除ボタンを指し、保存後に削除ボタンが
  「変更」ボタンへ置き換わるバグがあった。
- 保存成功時はレスポンスの `links[].verified` を各行の `[data-link-verified]` に反映する。
  フォーム送信時に `links` 配列（name/url が両方入っている行のみ）を JSON に含める。
- サーバー側エラー code 10/11 のメッセージを act.js の errorMessages に追加。

## 10. CSS

既存の `.member-top` 系のトーン（白カード、#e5e5e5 border、radius 16px、薄い影）に合わせる。
- `.user-page`: grid `320px minmax(0,1fr)`, gap 24px, align-items start。
- `.user-profile-card`: sticky (top: 84px), 白カード。モバイル（<=900px）は1カラム、sticky 解除。
- タブは下線式。アクティブは緑 #006432。select は既存 `.input` を流用。
- `.btn.icon-only`: 40x40 程度の正方形、テキスト非表示。`.user-report-btn` は赤系。
- 貢献度モーダルは `.modal-content:has(.user-contribution-modal)` で max-width 880px に広げ、グラフの横切れを防ぐ。
- フォロー中は薄い緑背景。
- `.user-check-item`: 行型カード。ナンバリング画像 36px、右端に回数・日付。
- dark.css: 新クラスの背景・境界・文字色を既存ダークトーン（#121a16 / #2a3a2e / #d6e6da）で追加。

## 11. 受入基準（Lead が検証）

1. `php -l` 全変更 PHP / `php backend/bin/route-cache.php` 成功。
2. 未ログイン `GET /user/yu-` 200: 左カード（名前・@ID・フォロワー/フォロー・貢献度ボタン・リンク・説明）、
   右タブ・並び替え select・現地調査一覧が出力される。報告/フォローボタンは出ない。
3. `GET /api/user/activity?user_id=yu-&type=survey&sort=posted&order=ASC` 200 JSON + html。
   `type=check&sort=count` でも 200。存在しないユーザーは 404 code 2。
4. test-account ログイン後: フォローボタン表示 → POST follow → ページのフォロワー数が +1、
   unfollow で戻る。報告ボタン表示 → POST /api/report/user 成功 → data/internal/report_user にファイル、
   管理画面で確認後削除。
5. `/account/info/edit`: リンク fieldset が表示。API で6件送信は 400 code 10、5件は保存され
   `/user/test-account` 左カードに5件表示。
6. ブラウザ E2E（tools/verify）: タブ切替で予備調査が API 取得され表示、並び替え変更で
   ページ遷移せず一覧が更新、貢献度モーダル表示、報告モーダル表示、ライト/ダーク両方で崩れなし、
   モバイル幅（390px）で1カラム。
7. `php tests/views/render.php` が警告なく完了し、user 系サンプルが新レイアウトで出力される。
8. `php backend/bin/route-cache.php` 後のルートに新 API が登録されている。


---

## 追補（2026-11-28 第2次）: フォロー一覧モーダル / 公開設定拡張 / フォロー通知

ユーザー要望:
1. フォロー・フォロワーを確認できるモーダルを追加（API も実装）
2. プロフィール公開設定に「フォロー・フォロワー」「現地・予備調査の記録」を追加
3. フォローされたときに通知。通知はアカウント/設定と同じポップアップ方式で常時設置し、
   `/account/info/notifications` ページは廃止する。

### A. 公開設定ビット（profile_visibility）

| bit | 意味 | 既存/新規 |
|---|---|---|
| 1 | ポイント | 既存 |
| 2 | 役職（ロール） | 既存 |
| 4 | 現地調査の記録 | 既存（ラベル変更） |
| 8 | プロフィール全体の非公開マーカー（V1 互換） | 既存 |
| 16 | 予備調査の記録 | 新規 |
| 32 | フォロー・フォロワー | 新規 |

- 「全体非公開」は従来どおり `(flags & 14) === 14` で判定する（V1 互換）。
- 「全体非公開」を保存するときの flags は **63**（1|2|4|8|16|32）。
- 部分設定の例: フォロー数だけ非公開 = 32 / 予備調査だけ = 16 / 現地のみ = 4。
- V1 は bit 16/32 を無視するため互換性に影響なし。V2 が 63 を書いても V1 は `&14` が 14 のため全体非公開として扱う。
- サーバー側は `UserPrivacy` に定数（`VIS_POINT`〜`VIS_FOLLOW`, `VIS_ALL_FLAGS=63`）と補助メソッドを追加する。
- `/account/info/security` の「プロフィール公開設定」に以下を並べる:
  ポイント / 役職 / **現地調査の記録** / **予備調査の記録** / **フォロー・フォロワー** / プロフィール全体
- 保存ロジック（act.js）: hidden_all チェック時は全項目を checked+disabled にし flags=63。
  通常時は checked の value を OR。読み込み時は `(flags & 14) === 14` なら全体非公開表示、
  それ以外は各 value の bit で checked を復元する。

### B. フォロー・フォロワー一覧 API / モーダル

- 新 API: `GET /api/user/follows?user_id=<外部ID>&type=followers|following`（name: api.user.follows）
  - 認証不要（プロフィールと同じ公開範囲）。
  - 200: `{"status":true,"data":{"type":"followers","total":int,"users":[{"user_id":string,"name":?string,"avatar_url":string,"profile_url":?string,"hidden":bool}]}}`
  - 並び: followers は新しいフォロー順、following は新しいフォロー順。最大100件。
  - 一覧内の「全非公開（visibility 14）」ユーザーは `hidden:true` / name・profile_url は null
    （avatar は /api/act/img が「?」を返す）。退会・BAN は一覧から除外。
  - エラー: 400 code 1（入力不正）/ 404 code 2（対象なし・利用不可）/ 403 code 3（対象が全体非公開）/
    403 code 4（公開設定 bit 32 によりフォロー・フォロワー非公開）。`Cache-Control: private, no-store`。
- ページデータ（UserController）:
  - `user.hidden_follow`（bool）/ `user.hidden_check`（bool）/ `user.follows_api_url`（string）
  - top-level `checks_hidden`（bool）
- 左カードの表示:
  - `hidden_follow` が false: フォロワー数・フォロー数を
    `<button type="button" class="user-follow-stat-btn" data-follow-list="followers|following"
    data-api-url="/api/user/follows" data-user-id="外部ID">… <strong data-followers-count>N</strong></button>`
    にする（クリックでモーダル）。
  - `hidden_follow` が true: ボタンにせず `フォロワー 非公開 ・ フォロー 非公開` と表示。
- モーダル（public_html/js/dev/user.js）: グローバルモーダル（window.modalControl）に
  読み込み中→一覧を表示。空状態・エラー（code 3/4）文言あり。
  一覧項目はアバター・表示名・@ID でプロフィールへのリンク。hidden ユーザーはリンクなし「非公開ユーザー」。
  タイトルは「フォロワー」「フォロー」。総件数も表示。

### C. 予備調査の公開設定

- `UserController`: 現地調査 `surveys_hidden` = bit 4、予備調査 `checks_hidden` = bit 16。
- `GET /api/user/activity` も type ごとに判定（survey=4 / check=16）。hidden のときは
  `<div class="alert2 info">このユーザーは現地調査（予備調査）の記録を非公開にしています。</div>` と count 0。
- ページの各タブ: 非公開なら並び替えを出さず、非公開メッセージのみ。予備調査タブは lazy 取得しない。
- 公開設定「プロフィール全体」の場合は従来どおりページ自体を非公開表示。

### D. フォロー通知

- `NotificationRepository::TYPES` に `follow` を追加（既定 ON）。
- `POST /api/user/follow` で**新規にフォローが成立したときだけ**、対象ユーザーに通知を作成:
  - type: `follow`
  - title: `「{フォローした人の表示名}」さんにフォローされました`
  - body: `プロフィールを確認できます。`
  - link: `/user/{フォローした人の外部ID}`
  - 通知作成失敗でもフォローの成功レスポンスは変えない。
- `/account/info` の「通知設定」に「フォロー」チェックボックス（value=follow）を追加。
- 通知ポップアップの種別アイコンに follow（user-plus）を追加。

### E. 通知ポップアップ（常時設置）と通知ページ廃止

- ヘッダー（partials/header.php）に通知ベルを**アカウントログイン中のみ常時**設置（アカウント/設定ボタンの前。未ログインは非表示）:
  ```html
  <li>
    <button class="cursor-pointer notification-bell" data-btn="notificationMenu"
            aria-label="通知" data-logged-in="<?= ログインセッション有無 ?>">
      bell icon<span class="nav-badge" data-notification-badge hidden>0</span>
    </button>
  </li>
  ```
  ログイン判定は `Auth::id() !== null`（DB アクセスなし）。
- クリックで、アカウントメニュー/設定メニューと同じ `openMenuPopover()` のポップアップを開く。
  - 未ログイン: 「通知を見るにはログインが必要です。」+ ログインボタン。
  - ログイン中: 読み込み中 → 通知一覧（最大20件程度、スクロール）、未読表示、
    「すべて既読にする」ボタン、「通知設定」リンク（`/account/info#notification-settings`）。
  - 項目クリック: PUT /api/act/notification で既読化してから link へ遷移（ポップアップを閉じる）。
- 未読バッジ: ログイン中は turbo:load ごとに一覧 API から未読数を取得して表示（0 なら非表示、99+）。
- `/account/info/notifications` ページは廃止:
  - InfoController の notifications メソッド/ルート、ビュー `pages/account/info/notifications.php`、
    アカウントサイドバーの「通知」、account/info ホームの「通知」ボタン、AccountMenuCatalog の
    `notifications` 項目を削除する。
  - 旧 URL `/account/notifications` は `/account` へ 302。
  - 通知設定フォームは /account/info ホームに残し、セクションに `id="notification-settings"` を付ける。
- main.js の旧 `initNotificationList()`（#notificationList 前提）は削除し、
  `initNotificationBell()` に置き換える。

### F. 担当・検証

- backend: UserPrivacy/UserController/UserActivityController/UserFollowsController/
  FollowRepository/UserFollowController/NotificationRepository/InfoController/
  NotificationsController/AccountMenuCatalog/ApiDocs。
- views-ui: header.php/main.js/user.php/user.js/security.php/act.js/home.php/shell.php/
  通知ビュー削除/CSS/tests/views/render.php。
- Lead: tests（verify-user-page.ps1 / verify-fixes.mjs / probe-http.ps1 / verify-http.ps1）、
  tools/verify/user-page.mjs、docs、統合 E2E・スクリーンショット。
- 受入:
  - 公開設定で「フォロー・フォロワー」ON → ページで件数が「非公開」、API が 403 code 4。
  - 「予備調査の記録」ON → 予備調査タブが非公開メッセージ、activity API type=check が hidden。
  - 「全体非公開」（flags=63）→ ページ非公開のまま、V1 互換（&14==14）。
  - フォロワー数クリック → モーダルにユーザー一覧、hidden ユーザーは「非公開ユーザー」。
  - A が B をフォロー → B に type=follow の通知が1件だけ作成される（再フォローでは増えない）。
  - ヘッダー通知ベル（常時）→ ポップオーバーで一覧・既読・通知設定リンク。未読バッジ表示。
  - /account/info/notifications は 404、/account/notifications は /account へ 302。
