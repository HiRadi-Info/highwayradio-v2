# V2 実装コントラクト（Lead 確定版）

最終更新: 2026-11-06 / Lead
このファイルに書かれた API・データ形・所有権・受入基準に従う。逸脱が必要なら Lead に相談する。

---

## 1. スコープ（フェーズ1）

- PHP SSR + Hotwire Turbo + 先読み + View Transitions の基盤。
- 属性ルート＋コンパイル済みキャッシュによる新 Route 実装（旧 Route の総当たりを廃止）。
- 主要公開ページを V1 と同等 UI で実装:
  - 必須: /, /about-site, /map（+ /api/map/stations）, /search（+ /search/results）, /docs, /docs/{title}, /detail/{id}, 404/403/500
  - 余力: /notice, /terms, /privacy, /version, /link, /contact, /sitemap.xml
- DB は V1 の MySQL を読み取り専用で共用。ファイルは V1 の data ディレクトリを読み取り参照。
- 今回対象外: アカウント/認証/投稿/編集/いいね/通知の書込、AI、conpane、管理画面、API 全体の移植、UI 刷新。

---

## 2. 所有権（write scopes）

| 担当 | 編集してよい範囲 |
|---|---|
| Lead | docs/, AGENTS.md, README.md, .env*, .gitignore, backend/config.php, backend/composer.json, backend/src/{App.php,Config.php,bootstrap.php,Http/,Routing/,View/,Asset/,Database/}, backend/bin/, public/index.php, public/.htaccess, public/robots.txt, scripts/, storage/, tests/ |
| frontend-ui | frontend/, public/assets/, public/data/, public/favicon.ico, public/favicon.png, public/favicon.avif, public/manifest.webmanifest |
| views | backend/resources/views/, tests/views/ |
| pages | backend/src/Controller/, backend/src/Repository/, backend/src/Support/, backend/src/Data/, tests/pages/ |

- 担当外ファイルを編集しない。必要なら Lead に send_message。
- 共有ファイル（docs/ など）の変更は Lead のみ。
- public/data/ は公開アセットの置き場（画像は public/data/img、コミット対象）。data/ は非公開データ専用で Web から配信しない。

---

## 3. 環境・起動

| 項目 | 値 |
|---|---|
| V2 ルート | C:\Users\user\Documents\highwayradio-v2 |
| V1 参照ルート | C:\Users\user\Documents\highwayradio（編集禁止） |
| PHP | C:\xampp\php\php.exe（php -v で 8.5.2） |
| Node/npm | node v26 / npm 12（frontend-ui が使用） |
| DB | 127.0.0.1:3306 / user root / pass なし / DB名は .env 参照 |
| V2 開発サーバー | php -S 127.0.0.1:8080 -t public scripts/dev-router.php |
| ポート80 | V1 の Apache（触らない） |

- 8080 は Lead が常時起動する。落ちている場合は各担当が 8081 / 8082 等で自前起動してよい（最後に停止）。
- 共通コマンド:
  - php backend/bin/route-cache.php （ルート再コンパイル）
  - php tests/run.php （ルーター単体テスト）
  - php backend/bin/bench-router.php （旧方式との比較ベンチ）
  - powershell -File scripts/smoke.ps1 （HTTP スモーク）
  - cd frontend; npm install; npm run build （アセット生成）

---

## 4. コア API（Lead 実装・確定）

### 4.1 コントローラ

~~~php
<?php
declare(strict_types=1);
namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

final class MapController {
	#[Route('/map', name: 'map', methods: ['GET'])]
	public function index(Request $request): Response {
		return View::render('pages/map', [
			'title' => '放送マップ',
			'status_panel_html' => '',
		]);
	}
}
~~~

- コントローラは引数なしコンストラクタで new される。依存は静的メソッドか自前 new で解決。
- Route 属性: #[Route(path, name:, methods:, requirements:, priority:)]
  - path: 先頭 / 必須。{name} で1セグメントパラメータ。末尾スラッシュは正規化される。
  - name: URL 生成用。全ルートで一意。
  - methods: 大文字配列。GET ルートは HEAD も自動で受ける。
  - requirements: ['id' => '[0-9a-fA-F-]{36}'] のような正規表現（\A...\z で判定）。
- メソッドシグネチャ: 第1引数 Request、以降パスパラメータを path 内の出現順に型付きで受け取る。
- 戻り値は Response 必須（string を返すと 500 になるので注意）。

### 4.2 Request / Response

~~~php
$request->path();          // 正規化済みパス（base 除去・末尾スラッシュ除去、"/" はそのまま）
$request->method();        // GET / POST ...
$request->query('q', '');  // ?q=
$request->cookie('isDark');
$request->header('Turbo-Frame');
$request->isTurboFrame();  // Turbo-Frame ヘッダ有無
$request->basePath();      // "" または "/sub"

Response::html(string $body, int $status = 200, array $headers = []);
Response::json(mixed $data, int $status = 200);
Response::redirect(string $url, int $status = 302);
Response::make(string $body, int $status, array $headers);
$response->withHeader('X-Test', '1');
~~~

### 4.3 View / ヘルパー

~~~php
View::render('pages/home', $data): Response            // layout/app.php でラップ
View::partial('components/station-tile', $data): string
View::renderPartial('components/search-results', $data): Response // レイアウト無し
View::exists('pages/home'): bool
~~~

テンプレートで常に使える変数: $base（"" か "/sub"）, $isDark（bool）, $version（string）
グローバル関数:
- e($value): string （HTML エスケープ。属性は e() で OK）
- asset('app.js' | 'style.css' | 'dark.css' | 'docs.css'): string
- url('route-name', ['param' => 値]): string （BASE 込み）
- static_url('data/img/Header.avif'): string （BASE 込み）
- img_url('Header.avif'): string（= static_url('data/img/' . name)）
- content_path('public/利用規約.md'): string （非公開データ DATA_DIR 配下の実パス）
- public_path('data/img/Header.avif'): string （docroot=public 配下の実パス）
- img_cdn_url($id, $file): string
- config('database.host'), config('img_cdn')
- current_path(): string （正規化済みパス）

### 4.4 例外・エラー

- 未マッチ: RouteNotFoundException → App が View::render('errors/404', ['title'=>'404 Not Found']) を 404 で返す。
- メソッド不一致: MethodNotAllowedException → 405（Allow ヘッダ付き）で View::render('errors/405')。
- その他 Throwable: 500 で View::render('errors/500')（debug 時はログに詳細）。
- /api/* のエラーは JSON（{"status":false,"error":"..."}）。
- App はビューテンプレートが無い場合のフォールバック HTML を内蔵している（views は errors/404.php 等を用意する）。

### 4.5 DB（読み取り専用）

~~~php
use App\Database\Database;
$pdo = Database::map();     // highwayradio_map
$pdo = Database::detail();  // highwayradio_detail
$pdo = Database::notice();  // highwayradio_notice
$pdo = Database::act();     // highwayradio_act（ユーザー名参照のみ）
$pdo = Database::comment(); // highwayradio_comment
$stmt = $pdo->prepare('SELECT ... WHERE id = ?');
$stmt->execute([$id]);
$rows = $stmt->fetchAll();  // FETCH_ASSOC
~~~

- 書き込みクエリ禁止（UPDATE/INSERT/DELETE/DDL）。
- テーブル名・カラムは V1 のスキーマに従う（V1 の src/router・src/function.php を参照）。

---

## 5. ルート一覧（実装対象）

| path | name | methods | Controller::method | 備考 |
|---|---|---|---|---|
| / | home | GET | HomeController::index | トピック局・お知らせ3件 |
| /about-site | about-site | GET | AboutSiteController::index | 静的 |
| /map | map | GET | MapController::index | Leaflet + フィルタ。status_panel_html |
| /api/map/stations | api.map.stations | GET | MapApiController::stations | 全70局のJSON（下記6.3） |
| /search | search | GET | SearchController::index | 都道府県グリッド＋検索フォーム |
| /search/results | search.results | GET | SearchController::results | Turbo Frame 用部分HTML（レイアウト無し） |
| /docs | docs | GET | DocsController::index | 資料一覧 |
| /docs/{title} | docs.show | GET | DocsController::show | タイトルで取得（URLエンコード） |
| /detail/{id} | detail | GET | DetailController::show | 道路コード-局名 または UUID |
| /notice | notice | GET | NoticeController::index | 一般公開のお知らせ一覧 |
| /notice/{id} | notice.show | GET | NoticeController::show | お知らせ詳細（UUID。act はログイン必須） |
| /terms | terms | GET | StaticController::terms | 余力枠（md） |
| /privacy | privacy | GET | StaticController::privacy | 余力枠（md） |
| /version | version | GET | StaticController::version | 余力枠（md） |
| /link | link | GET | StaticController::link | 余力枠（静的HTML） |
| /contact | contact | GET | StaticController::contact | 余力枠（フォームUIのみ） |
| /sitemap.xml | sitemap | GET | SitemapController::index | 余力枠（XML Response） |

- 404 用のキャッチオールルートは登録しない（Router が未マッチを 404 にする）。
- /about は /docs へ 301 リダイレクト（トピック資料がある場合のみ。無ければ /about-site へ）。

---

## 6. ページ別データ契約

配列キーは snake_case。ビューはこの形だけを前提にする。値はすべてプレーン値（HTML を入れる場合はキー名に _html を付ける）。

### 6.0 共通コンポーネントのデータ形

stationTile（components/station-tile.php）:
~~~php
[
 'id' => string, 'name' => string, 'url' => string,
 'thumbnail_url' => string,   // 無ければ static_url('data/img/no-image.avif')
 'numbering_url' => string,   // 例 static_url('data/img/numbering/E1.avif')、無ければ ""
 'road_name' => string, 'operator_html' => string,  // 信頼済みHTML（V1 operatorHtml 移植）
 'operator' => string,
 'status' => int, 'status_text' => string,
 'survey_count' => int, 'img_count' => int, 'audio_count' => int,
 'pref_name' => string,
]
~~~

noticeItem（components/notice-item.php）:
~~~php
['id'=>string,'title'=>string,'type_label'=>string,'date'=>'Y/m/d','url'=>string]
~~~

prefTile（components/pref-tile.php）:
~~~php
['code'=>int,'name'=>string,'station_count'=>int,'surveyed_count'=>int,'rate'=>int,'heat'=>int,
 'message'=>string,'message_type'=>'good'|'warning'|'critical'|'special','url'=>string]
~~~

docsCard（components/docs-card.php）:
~~~php
['id'=>string,'title'=>string,'url'=>string,'excerpt'=>string,'thumbnail_url'=>string,
 'updated_at'=>'Y/m/d','tags'=>string[],'author_name'=>string,'like_count'=>int]
~~~

### 6.1 HomeController::index → pages/home.php / pages/home-member.php
パスは `/` のまま、`Auth::check()` でログイン状態を見て表示を切り替える。
- 未ログイン: `pages/home.php`（従来の一般公開トップ）
- ログイン中: `pages/home-member.php`（`Cache-Control: private, no-cache, no-store, must-revalidate` / `Vary: Cookie`）

pages/home.php:
~~~php
[
 'title' => 'Top',
 'meta' => ['description' => string, 'noindex' => bool, 'og_image' => ?string], // optional
 'topic' => ?stationTile,     // 今日のトピック（getTopicStation 移植）
 'notices' => noticeItem[],   // 最新3件
]
~~~

pages/home-member.php:
~~~php
[
 'title' => 'Top',
 'topic' => ?stationTile,     // 人気局とニュースの間「今日のトピック！」（未ログイン版と同じ）
 'recent_surveys' => [        // 更新情報 > 現地調査（更新順・最大5件・横スクロールカード）
   ['id'=>string,'station_name'=>string,'road_code'=>string,'road_name'=>string,
    'status'=>int,'status_text'=>string,'url'=>string,'numbering_url'=>string,
    'thumbnail_url'=>string, // カードの写真（4:3）。無ければ no-image
    'user'=>editAvatar,      // ['user_id','name','hidden','img_url','user_url']
    'date'=>'Y/m/d',         // 調査日（detail.date）
    'memo'=>string,'img_count'=>int,'audio_count'=>int],
 ],
 'recent_stations' => [       // 更新情報 > 放送局（更新順・最大5件）
   ['id'=>string,'name'=>string,'road_code'=>string,'road_name'=>string,
    'status'=>int,'status_text'=>string,'url'=>string,'numbering_url'=>string,
    'updated_at'=>'Y/m/d','favorite_count'=>int,'survey_count'=>int,
    'img_count'=>int,'audio_count'=>int],
 ],
 'popular_stations' => [      // 人気局（最大5件・rank 付き）
   ['rank'=>int] + recent_stations と同じ形,
 ],
 'notices' => noticeItem[],   // ニュース（最新5件）
]
~~~
- 画面構成: 左サイドバー（`+ 新規調査` = /account/survey/add、`+ データを作成` = /account/check/add、区切り線、現地調査 / 放送局 / 人気 / 今日のトピック / ニュース / 情報板 / その他のアンカーナビ）＋右メイン（局検索バー、更新情報 > 現地調査 / 放送局、人気局、今日のトピック！、ニュース、情報板、その他）。
- サイドバーのアンカーは右メインの表示順と一致させる。今日のトピックはトピック局が取得できた場合のみ表示する。
- 「今日のトピック！」「情報板」「その他」は未ログイン版と同じ `components/station-tile` / `components/home-info-board.php` / `components/home-other-links.php` を使い、文面・スタイルを共通にする。
- 左ナビは右メインのスクロール位置に連動し、現在位置の項目を `.is-active` にする。各項目の左には水色の縦バーを置き、アクティブ時は不透明で強調する。JS は `frontend/src/main.js` の `initMemberTopNav()`。
- 左ナビのクリックはページ内スクロール専用とし、Turbo の遷移（Visit / View Transition）を起こさない。`preventDefault()` してから該当セクションへ `scrollIntoView()` し、ハッシュだけ `history.replaceState()` で同期する（履歴は増やさないので「戻る」は前のページへ戻る）。Turbo は `preventDefault` 済みのクリックを追跡しない。JS 無効時は通常のアンカーとして動く。
- 現地調査は横1列のスクロールカード（`.member-survey-scroll` / `.member-survey-card`）。写真は4:3、`道路名 ・ 調査日`、局名、edit-avatar のユーザー、写真数・音声数を表示する。
- 放送局の各行は右端に 更新日（clock）・お気に入り（star）・現地調査（camera）・写真（photo）・音声（microphone）を並べる。
- 人気局は「お気に入り数 > 現地調査数 > いいね数 > 更新日時」の順で並べ、star / camera / photo / microphone を表示する。
- 未ログイン版の残り（挨拶・情報提供・タイル群・情報板）はテンプレート内の静的マークアップ。V1 src/router/Home.php の HTML を移植。
- 「その他」「情報板」は `components/home-other-links.php` / `components/home-info-board.php` を未ログイン版で使用する。
- 情報板の動的更新はフェーズ1では静的プレースホルダで可。

### 6.2 MapController::index → pages/map.php
~~~php
[
 'title' => '放送マップ',
 'status_panel_html' => string, // V1 statusPanelHtml() 移植（信頼済みHTML）。右カラム用
]
~~~
- 左カラムのフィルタUIは V1 src/router/Map.php のマークアップをそのまま移植（id は #mapFilterStatus / #mapFilterOperator / #map / .map-filter-count を維持）。
- JS は /api/map/stations を1回 fetch して描画（frontend-ui 実装）。

### 6.3 MapApiController::stations → JSON
~~~json
{"status":true,"data":[{"id":"...","name":"...","road_code":"E1","road_name":"東名高速道路",
 "operator":"c-nexco-1","status":0,"pref":13,"description":"...",
 "line_down":[[139.1,35.1],[139.2,35.2]],"line_up":[[139.1,35.1]],
 "survey_count":0,"img_count":0,"audio_count":0,"updated_at":"2026-01-01 00:00:00"}]}
~~~
- line_down / line_up は [[lng,lat],...]。DB の LINESTRING をパースして変換。
- 座標が取れない行は line_down / line_up を [] にしてよい。
- CORS 不要。Content-Type: application/json。

### 6.4 SearchController::index → pages/search.php
~~~php
[
 'title' => '検索',
 'status_panel_html' => string,
 'prefs' => prefTile[],       // 47都道府県（V1 PREF_GROUPS 相当）。調査率・ヒート・メッセージは V1 function.php の prefSurveyStatus 等を移植
 'q' => string, 'pref' => ?int, 'mode' => 'pref'|'free',
 'results' => null or resultsShape,
]
~~~
resultsShape（検索フォーム送信後の初期表示なら index に、Turbo Frame なら results に）:
~~~php
['q'=>string,'pref_name'=>?string,'total'=>int,'page'=>int,'per_page'=>int,
 'items'=>stationTile[],'pagination'=>['prev'=>?string,'next'=>?string,'page_count'=>int]]
~~~

### 6.5 SearchController::results → components/search-results.php（レイアウト無し）
- 戻り値は View::renderPartial('components/search-results', ['title'=>'検索結果','results'=>resultsShape])
- Turbo Frame id="search-results" の中身のみ返す。
- クエリ: ?q=...&pref=...&page=...&mode=...

### 6.6 DocsController::index → pages/docs/index.php
~~~php
['title'=>'資料','docs'=>docsCard[],'tags'=>string[]]
~~~
- データ元: content_path('internal/docs/*.json') を走査し、status=published のみ。V1 src/docs.php の docsAll/docsFilter 等を参考に必要部分を移植。
- サンプルは2件ある（.docs.lock は無視）。

### 6.7 DocsController::show → pages/docs/show.php
~~~php
['title'=>string /* 資料タイトル */,
 'doc'=>['id'=>string,'title'=>string,'html'=>string /* 本文HTML（サニタイズ済み・信頼）*/,
         'toc_html'=>string,'tags'=>string[],'updated_at'=>'Y/m/d','author_name'=>string,
         'editors'=>editAvatar[],'like_count'=>int,'thumbnail_url'=>string,'url'=>string],
 'related'=>docsCard[]]
~~~
- 見つからなければ RouteNotFoundException を投げず、404 Response を自前で返してよい（App の 404 と同じ見た目にすること）。推奨: throw new \App\Routing\RouteNotFoundException()。
- 本文は V1 docsRender 相当（Markdown → HTML → サニタイズ）。Parsedown は backend/vendor に導入済み。
- 編集者アバター: V1 src/router/Docs.php の editorsHtml() 相当。オーナー＋承認済み共同投稿者を `edit-avatars` で表示（カードも同じ）。

### 6.8 DetailController::show → pages/detail.php
~~~php
[
 'title' => $station['name'].'局',
 'station' => [
   'id','name','road_code','road_name','numbering_url','operator_html',
   'status'=>int,'status_text'=>string,'data_status'=>int,'data_status_text'=>string,
   'description_html'=>string, 'kp1','kp2','ic1','ic2','cable_text'=>'',
   'pref_name','updated_at'=>'Y/m/d','started_at'=>'Y/m/d','closed_at'=>'Y/m/d',
   'like_count'=>int, 'move_to'=>null|['name'=>string,'url'=>string],
 ],
 'google_maps_url'=>string,
 'facilities'=>[['code'=>string,'name'=>string,'description'=>string]],
 'surveys'=>[['date'=>'Y-m-d','date_label'=>'Y/m/d',
              'items'=>[['user'=>['name'=>string,'avatar_url'=>string,'url'=>?string],
                         'images'=>string[], 'audio'=>string[], 'youtube_ids'=>string[],
                         'memo'=>string]]]],
 'comments'=>[['id'=>string,'parent_id'=>string,
              'name'=>string,'date'=>'Y/m/d H:i:s','content_html'=>string,
              'user_name'=>string,'user_id'=>string,'user_url'=>?string,'avatar_url'=>string,
              'hidden'=>bool,'can_delete'=>bool]],
 'edit_users'=>editAvatar[],   // 編集者アバター（新しい順・最大15人）
 'edit_users_more'=>bool,      // 16人以上いる場合 true（… を表示）
 'is_logged_in'=>bool,         // コメントフォームの表示可否
 'can_comment'=>bool,          // ログイン＋TOTP認証済み（返信・削除ボタンの表示可否）
 'is_favorite'=>bool,          // お気に入り登録済み
 'favorite_count'=>int,        // お気に入り数
 'login_url'=>string,          // /account/login
 'comment_endpoint'=>string,   // /api/comment
]
~~~
- 編集ボタンはログイン時のみ表示（`edit_url`）。
- お気に入りボタン（`.favorite-btn`）は丸型で、未登録は「☆ 件数」、登録済みは黄色背景＋「★ 件数」。ゲストのクリックはログインページへ（POST /api/act/favorite）。
- コメントフォーム（`.comment-form`）はログイン時のみ表示し、POST /api/comment へ送る（ゲストにはログイン案内）。
- コメントの返信（`.comment-reply-btn`）は POST /api/comment の `parent`、削除（`[data-btn="delete-comment"]`）は DELETE /api/comment を使う。返信は1段まで表示し、親が削除された返信は単独コメントとして表示する。
- 現地調査の画像・音声 URL は img_cdn_url($id,$file) を使う。
- 編集者アバター（`.edit-avatars`）は V1 src/function.php の getEditUsers() 相当（編集履歴の user を新しい順・最大15人、公開設定14は非公開表示）。クリックで GET /api/user?id=… のユーザーカード（public/js/user-card.js）。
- editAvatar の形: ['user_id'=>string,'name'=>string,'hidden'=>bool,'img_url'=>string,'user_url'=>string]
- 旧 V1 src/router/Detail.php の SQL・表示項目を参考にする。

### 6.9 NoticeController
- index → pages/notice.php
~~~php
['title'=>'お知らせ','notices'=>noticeItem[]]
~~~
  - 各お知らせは専用ページ `/notice/{id}` へのリンク（モーダル・本文のインライン表示は廃止）。
- show → pages/notice-show.php
~~~php
[
 'title'=>string, // お知らせタイトル
 'notice'=>['id'=>string,'title'=>string,'type_label'=>string,'for_label'=>string,
            'date'=>'Y/m/d H:i','html'=>string], // html はサニタイズ済み
 'back_url'=>string,
 'back_label'=>string,
]
~~~
  - `for='act'` のお知らせはログイン必須（未ログインはログインへ）。`normal` / `all` は公開。
- お知らせ管理（/account/notice/admin）の削除は、管理者（role>=3）は全件、それ以外は自分が作成したお知らせのみ可能。UI は削除不可ボタンを disabled 表示し、API 側でも 403 で拒否する。

### 6.10 StaticController（余力枠）
- terms / privacy / version: ['title'=>string,'html'=>string] → pages/static/legal.php
  - content_path('public/利用規約.md') 等を Parsedown で HTML 化。version は APP_VERSION を表示。
- link: ['title'=>'相互リンク'] → pages/static/link.php（V1 src/router/Link.php を移植）
- contact: ['title'=>'お問い合わせ'] → pages/static/contact.php（フォームUIのみ。送信処理はフェーズ2）
- /about: docsFindByTitle('ハイウェイラジオとは') があれば資料URLへ 301、無ければ /about-site へ 301。

---

## 7. ビュー契約（views 担当）

- テンプレートパス: backend/resources/views/
  - layout/app.php
  - partials/head.php, partials/header.php, partials/footer.php, partials/modal.php, partials/scripts.php（任意分割）
  - components/station-tile.php, notice-item.php, pref-tile.php, docs-card.php, search-results.php, edit-avatars.php
  - pages/home.php, about-site.php, map.php, search.php, docs/index.php, docs/show.php, detail.php, notice.php, static/legal.php, static/link.php, static/contact.php
  - errors/404.php, errors/403.php, errors/405.php, errors/500.php
- V1 の HTML をできるだけそのまま移植する。CSS クラス名・id・data 属性・aria 属性を変えない（frontend-ui の JS/CSS が依存）。
- layout/app.php の head に必ず含める:
  - meta charset / viewport / site-base（値 $base）
  - meta name="view-transition" content="same-origin"
  - title: ハイウェイラジオ 情報まとめ | {title}
  - description / og 系（V1 index.php 相当。$meta で上書き可）
  - asset('style.css') の link、$isDark のとき asset('dark.css') の link（data-turbo-track="reload"）
  - docs ページのみ asset('docs.css')
  - FontAwesome / Google Fonts / Leaflet の CDN link（V1 と同じ。Leaflet CSS は全ページで可）
  - asset('app.js') を script type="module" で読み込む
- body 直下の構造は V1 index.php と同等: div.page > header / main / footer、モーダル、back-to-top。
  - V1 の #loading オーバーレイと .page-fade は使わない（Turbo と競合するため）。
- main 内: alert2・h1（titleFlag 相当）・本文。V1 は titleFlag で h1 を出し分けていた。V2 はページごとに title 表示要否を 'show_title' => bool（既定 true）で制御してよい。
- ナビゲーション: V1 index.php の $nav と同じ7項目。現在地は current_path() で active 判定。
- 全リンクは通常の a href でよい（Turbo が処理）。ダウンロードや外部リンクはそのまま。
- 検索ページ: form は action=url('search.results') method=GET、data-turbo-frame="search-results" を付ける。turbo-frame id="search-results" 内に components/search-results 相当の結果を初期表示。
- モーダルは V1 と同じ input#modal-terms + .modal 構造を維持（frontend-ui の JS が操作）。
- 画像パスは必ず e(static_url('data/img/...')) または e(img_url(...)) を使う（base 対応）。
- 外部 URL は target="_blank" rel="noopener noreferrer"。

---

## 8. フロントエンド契約（frontend-ui 担当）

### 8.1 Vite
- frontend/package.json、type: module。dependencies: @hotwired/turbo（8.x）。devDependencies: vite。
- vite.config.mjs:
  - build.outDir: ../public_html/assets
  - build.emptyOutDir: true
  - build.manifest: true
  - build.rollupOptions.input: { app: src/main.js, style: src/styles/style.css, dark: src/styles/dark.css, docs: src/styles/docs.css }
- 出力 manifest（public/assets/.vite/manifest.json）のキーは src/main.js 等。config の aliases で論理名に対応済み。
- CSS は V1 css/style.css・dark.css・docs.css をコピーして調整する。font は Google Fonts CDN のまま（V1 と同じ）。
- public/data/img へ V1 data/img を丸ごとコピー（215ファイル, 約11.9MB）。public/data/img が公開画像の正で、data/ 側には置かない。favicon.ico/png/avif、manifest.webmanifest も public/ にコピー（V1 ルート直下）。
- public/robots.txt は Lead が作成。触らない。
- Turbo 用に V1 CSS の #loading / .page-fade 系は不要（残っていても害はないが、レイアウトには出さない）。
- Turbo progress bar のスタイルを追加: .turbo-progress-bar { height: 3px; background: #2d7ef7; z-index: 9999; }
- View Transitions: サーバー側 meta で有効。必要なら ::view-transition-old/new の調整 CSS を追加。header/footer を view-transition-name で固定してよい（任意）。
- dark.css は V1 では条件付き読込（サーバーが cookie で出し分け）。V2 もサーバー側条件付き + link に data-turbo-track="reload"。テーマ切替 JS は cookie を書いて location.reload() でよい（V1 踏襲）。

### 8.2 main.js（src/main.js）
- import * as Turbo from '@hotwired/turbo';（バンドル）
- 初期化は turbo:load と初回 DOMContentLoaded の両方で行う（二重初期化ガード付き）。
- turbo:before-cache で後始末（Leaflet 破棄、モーダルを閉じる、スクロール位置系の後始末）。
- 実装する操作（V1 の見た目を保つ範囲）:
  - ハンバーガーメニュー開閉（V1 の CSS クラスに合わせる。V1 js/main.js を参照）
  - モーダル制御: 設定メニュー（data-btn="settingMenu"）からダークモード切替 UI を出す。アカウントメニュー（data-btn="actMenu"）は「V2 準備中」表示。
  - モーダルは input#modal-terms をトグルする V1 方式を維持。showAlert / modalControl 相当を移植。
  - back-to-top ボタンの表示制御とスクロール
  - 画像拡大オーバーレイ（V1 js/img-overlay.js を Turbo 対応で移植）
  - マップページ: #map があれば Leaflet 初期化。fetch('/api/map/stations') → line_up/line_down を polyline（up #0063c6 / down #009ec6）、駅マーカー（divIcon は V1 map.js を参考）。フィルタ #mapFilterStatus / #mapFilterOperator のチェック状態で再描画、件数バッジ更新。popup に局名・道路・ステータス・/ detail へのリンク。fitBounds。
  - 検索ページ: Turbo Frame の自動サブミット（input の debounce 300ms 任意）。フォーム送信ボタンは Turbo 任せ。
- 外部スクリプト（Leaflet）はレイアウトの head で CDN defer 読込（V1 と同じ）。Turbo 遷移で再実行されない前提で、グローバル L の有無を確認して使う。
- window.Turbo を export せずとも Turbo.start() は import 時に自動。動作確認用に document.documentElement.dataset.turboReady = '1' を turbo:load 時に設定してよい（スモークテストが参照）。

### 8.3 受入
- npm run build が成功し、public/assets/.vite/manifest.json に app.js / style.css / dark.css / docs.css が存在。
- ヘッドレス Edge（C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe --headless --disable-gpu --dump-dom URL）でトップページの DOM に data-turbo-ready="1" が現れ、JS エラーで停止しないこと。
- /map で .leaflet-container と polyline（svg path）が DOM に現れること。

---

## 9. DB・データの参照元

| 用途 | 参照 |
|---|---|
| map テーブル | highwayradio_map.map（SELECT のみ） |
| detail / gps_report | highwayradio_detail.detail 等 |
| お知らせ | highwayradio_notice.list（for IN ('normal','all')） |
| ユーザー名 | highwayradio_act.users（SELECT id,user_id,name のみ） |
| コメント | highwayradio_comment.comment（カラムは V1 src/router/Api/Comment.php 等を参照） |
| 資料 JSON | content_path('internal/docs/') |
| 規約等 md | content_path('public/利用規約.md') 等 |
| 調査画像 | img_cdn_url($detailId, $file)（https://img.highwayradio.f5.si/...） |
| V1 定数 BASE / VERSION | V2 では $base / $version / url() / asset() を使う |

V1 の参照ファイル索引:
- 共通関数: C:\Users\user\Documents\highwayradio\src\function.php
- 資料: src\docs.php / src\router\Docs.php
- 各ページ: src\router\{Home,AboutSite,Map,Search,Detail,Link,Terms,Privacy,Version,Contact}.php
- レイアウト: index.php（head/header/footer/modal）
- CSS/JS: css\style.css, css\dark.css, css\docs.css, js\main.js, js\map.js, js\img-overlay.js, js\show.js
- DB スキーマ: MySQL 本体（SHOW CREATE TABLE）と src\router\Api\*.php

---

## 10. 受入基準（全体）

1. php -l 全ファイルエラーなし。
2. php backend/bin/route-cache.php が正常終了し、ルート数・静的/動的件数を表示。
3. php tests/run.php が全テスト成功（Lead 作成のルーターテスト）。
4. 8080 の開発サーバーで以下が HTTP 200（404 系は 404）:
   - /, /about-site, /map, /search, /docs, /docs/ハイウェイラジオとは（存在する資料タイトル）, /detail/...（実在データ）, /api/map/stations
   - /nonexistent → 404 ページ
5. HTML に meta view-transition / asset('app.js') / style.css が含まれる。
6. マップページで Leaflet が描画され、フィルタが動く。
7. 検索が Turbo Frame で結果だけ更新される（ヘッダーが再描画されない）。
8. PHP の warning / notice / deprecation が storage/logs に出ない（読み取り系）。
9. ベンチ: php backend/bin/bench-router.php で新方式が旧方式シミュレーションより高速。

---

## 11. 協業プロトコル

- 着手前に team_task_list で自分のタスクを確認し、team_task_update (action=claim) する。
- 作業完了時: 変更ファイル一覧・検証コマンド結果・残課題を send_message で Lead へ。その後 team_task_update (action=complete)。
- 他担当のファイルに変更が必要になった場合は、勝手に編集せず Lead に理由と必要変更を送る。
- ブロッカー（コア API の不足・データ形の不一致）は即 Lead へ。判断を待たずに進められない場合のみ待機。
- 1回のターンで大きすぎる作業は分割し、進捗を細かく共有する。
- 同じファイルを2人で同時編集しない。Task の write_scopes を守る。
---

## 12. フェーズ1.5 追加変更（2026-11-06 / ユーザー指摘対応）

### 12.1 追加ルート
| path | name | methods | Controller::method | 備考 |
|---|---|---|---|---|
| /history/{id} | history | GET | HistoryController::show | UUID または 道路コード-局名。V1 data/detail/{uuid}/edit.db（SQLite）を読み取り専用で参照 |
| /analyze | analyze | GET | ComingSoonController::analyze | 200 の「準備中」ページ |
| /my | my | GET | ComingSoonController::my | 同上 |
| /api-docs | api-docs | GET | ComingSoonController::apiDocs | 同上（/api プレフィックスと誤認しないよう App の JSON 判定を /api または /api/ のみに修正） |
| /config-site | config-site | GET | ComingSoonController::configSite | 同上 |
| /account/benefits | account-benefits | GET | ComingSoonController::accountBenefits | 同上 |
| /app/windows | app-windows | GET | ComingSoonController::appWindows | 同上 |
| /web/numbering | web-numbering | GET | ComingSoonController::webNumbering | 同上 |
| /discord | discord | GET | ComingSoonController::discord | 同上 |
| /app/ai | app-ai | GET | ComingSoonController::appAi | 同上 |
| /logo/highway | logo-highway | GET | ComingSoonController::logoHighway | 同上（フッターはモーダル救済のままでも可） |

### 12.2 DetailController の追加データ
~~~php
[
 'status_panel_html' => string, // StatusPanel::html()（稼働状況＋最新更新のSSR）
 'history_url' => string,
 'map' => null | [
   'line_up' => list<array{0:float,1:float}>,   // [lng,lat]
   'line_down' => list<array{0:float,1:float}>,
   'center' => null|array{0:float,1:float},     // [lat,lng]
   'distance_text' => string,
 ],
]
~~~

### 12.3 HistoryController の View データ
~~~php
[
 'title' => string,
 'station' => ['name'=>string,'detail_url'=>string],
 'history' => list<[
   'id'=>int,'type'=>'create'|'edit','type_label'=>string,'time'=>'Y/m/d H:i',
   'user'=>['name'=>?string,'user_id'=>?string,'hidden'=>bool],
   'changes'=>list<[
     'label'=>string,
     'line_note'=>?string,
     'old_text'=>string,'new_text'=>string,
     'lines'=>list<['type'=>'add'|'remove'|'same','text'=>string]>,
   ]>,
 ]>,
]
~~~

### 12.4 StatusPanel
- App\Support\StatusPanel::html() はDB集計（全局数・調査済み・現地調査・画像・音声）と最新5件（現地調査更新/予備調査更新/コメント更新）をSSRで埋め込む。V1の "---" プレースホルダは廃止。

### 12.5 prefTile の追加フィールド
- 'survey_count' => int（現地調査数）, 'img_count' => int（写真数）, 'audio_count' => int（音声数）
- views の components/pref-tile.php は V1 同様に camera/image/microphone アイコン付きで表示する。

### 12.6 layout / docs.css
- docs.css は全ページ常時読込（条件読込＋data-turbo-track="reload" を廃止）。資料ページへの/からの Turbo 遷移をフルリロードさせない。
- head に meta name="site-version" content="$version" を追加し、設定モーダルは「Ver {version}+--MAIN_JS」と表示する。

### 12.7 404/500 のちらつき対策
- Turbo は非2xx応答で head を丸ごと差し替えるため、CSS再読込中に素のモーダルが見える。main.js の turbo:before-fetch-response で status>=400 のとき preventDefault し window.location.assign(url) でフルロードにフォールバックする。
---

## 13. フェーズ1.6 追加変更（2026-11-06 / ユーザー指摘 第2弾）

### 13.1 詳細ページの基本情報
- 基本情報テーブルは V1 と同じ項目を表示する:
  管理会社 / 道路名 / 都道府県 / 世代（上り・下り: 標識 / 電光掲示板。88/89 は路側情報板）/ 漏洩同軸ケーブル / キロポスト / 施設 / 放送開始年 / 放送終了年 / 施設{更新|廃止|統合}年
- 世代表示は generation_rows として pages が組み立てる:
  generation_map = [1=>初代,2=>第2世代,3=>第3世代,4=>第4世代,5=>第5世代,88=>路側情報板（縦）,89=>路側情報板（横）,99=>なし]（不明は非分類・不明）
  上り: generation2 が 88/89 のとき label='【上り線】世代' value=generation2 の表示
        それ以外で generation!=99 || generation2!=99 のとき label='【上り線】世代（標識 / 電光掲示板）' value='generation / generation2'
  下りも generation_2 / generation2_2 で同様。
- 「最終更新日」テーブル行は廃止し、本データバッジの横に更新バッジを表示する:
  <span class="badge station-updated-badge"><?= ti_icon('clock') ?> YYYY/MM/DD HH:II:SS</span>
  station['updated_at'] は 'Y/m/d H:i:s' 形式（V1と同じ date フォーマット）。
- station['updated_at_map']（施設更新年。年または '—'）と station['updated_name']（更新/廃止/統合）を追加。

### 13.2 検索（絞り込み・ユーザー）
- 検索フォームのクエリパラメータ:
  - type: station | user（結果種別。既定 station。ページ内ペインの mode=pref|free とは別物）
  - status[] または status=0,1,...（局の状態フィルタ）
  - operator[] または operator=e-nexco-1,...（管理会社フィルタ）
  - logic: and | or（複数キーワードの結合。UI上は検索方法）
- resultsShape 追加: 'kind' => 'station'|'user', 'filters' => ['status'=>list<int>, 'operator'=>list<string>, 'logic'=>'and'|'or']
- type=user の resultsShape:
  ['kind'=>'user','q'=>string,'total'=>int,'page'=>int,'per_page'=>20,
   'items'=>[['id'=>string,'user_id'=>string,'name'=>string,'description'=>string,'url'=>url('user',['user_id'=>...]),
             'avatar_url'=>url('api.act.img',['id'=>...]),'point'=>int,'role'=>int,
             'role_label'=>string,'role_icon'=>string,'hidden_point'=>bool,'hidden_role'=>bool]],
   'pagination'=>['prev'=>?string,'next'=>?string,'page_count'=>int]]
  - アバターは /api/act/img（未アップロードは頭文字SVG・全非公開は「?」）。ポイント/ロールは
    profile_visibility の bit 1/2 に従い、非公開時はタイルに「非公開」を表示する。
  - 退会・BAN・一時停止（status -3/-2/-4）とプロフィール全体非公開（visibility & 14 === 14）は検索結果から除外する（V1 準拠）。
  - キーワードは name / user_id / description の部分一致。
- 検索結果（Turbo Frame内）の局・ユーザータイルは data-turbo-frame="_top" を付与し、クリックでトップレベル遷移させる（Content missing 防止）。ページネーションは Frame 内のまま。
- 検索フォームに type の隠し input、現在の filters を保持する隠し input（status[]/operator[]/logic）、data-search-filters 属性（JSON）を追加。
- #filterBtn は V1 同様のモーダル（#modalFilterStatusChecks / #modalFilterOperatorChecks / #modalFilterMode=logic / #modalFilterApply）を開き、適用時に form の hidden を更新して requestSubmit() する。
- ユーザータブは type=user に切替。filterBtn はユーザー時非表示。

### 13.3 地図
- /map と #detail-map の両方に V1 と同じベースマップ切替（L.control.layers）を追加:
  OpenStreetMap / 地理院地図 / 地理院地図 航空写真 / Google マップ / Google 航空写真
- /map の局popupに管制ロゴ（E_NEXCO_2.avif / C_NEXCO_2.avif / W_NEXCO_2.avif）を追加。

### 13.4 その他
- /user/{user_id} を準備中ページ（200）として追加（name: user）。
- scripts/dev-router.php: URLエンコードされた日本語ファイル名を rawurldecode してから静的ファイル判定する（相互リンク画像の404解消。Apache本番は従来通り）。
---

## 14. フェーズ1.7（/detail 現地調査の指摘対応）

- DetailController の survey item['user'] を拡張: name, user_id, url(/user/{user_id}), avatar_url(/api/act/img?id=...)。
- HistoryController の entries に user_id / user_url / user_avatar_url を追加。
- 新規ルート GET /api/act/img（name: api.act.img, query id=外部user_id）:
  - 非公開ユーザー（profile_visibility 14）は「?」のSVG
  - V1 data/account/{内部id}/avatar.avif（avatar_source=upload）があれば image/avif 配信（ETag/Last-Modified/Cache-Control）
  - それ以外は名前の頭文字 + 決定的背景色のSVGプレースホルダ（V1 Api/Act/Img.php 準拠・外部通信なし）
- /detail 現地調査:
  - 画像/音声URLは既に絶対URLなら再エンコードしない（従来 img_cdn_url の二重適用で https%3A%2F%2F... になっていたバグ修正）
  - ユーザーは /user/{user_id} へのリンク + アバター画像を表示（V1同等）
  - 日付タブは JS で .survey-tab / .survey-content の active を切り替える
- /history のユーザー表示もリンク + アバター化
---

## 15. フェーズ1.8（周辺の局）

- DetailController の View データに 'nearby' を追加:
  list<['id'=>string,'name'=>string,'url'=>string,'numbering_url'=>string,'road_name'=>string,'distance_text'=>string]>
- StationRepository::nearby(lat, lng, excludeId, limit=4): map 全行の上り/下りライン始点・終点の中点までの距離（haversine）を計算し、近い順に最大4件。現在の局は除外。座標が無い局は対象外。
- pages/detail.php: 現地調査とコメントの間に「周辺の局」セクション（h2 + .tile-container）。各タイルは V1 同様に 局名 / ナンバリング画像 + 道路名 / 距離。0件時は「周辺に局はありません。」。
---

## 16. フェーズ1.9（地図移動データの復活）

- /map の初期表示位置は「URLハッシュ（#lat=..&lng=..&z=..）→ localStorage の地図移動データ → 既定位置（35.652832, 139.839478 / zoom 5）」の順で復元する（V1 map.js 同等）。
  - 地図移動データを復元した場合は初回の fitBounds で視点を上書きしない。
- 地図を移動（moveend）すると localStorage "saveLatLng" に {latlng:{lat,lng}, z} を保存する（V1 互換）。
- 設定メニューに「地図移動データの削除」ボタンを追加（V1 js/main.js の remove-latlng 相当）。
  - 確認モーダル（OK/キャンセル）→ localStorage.removeItem("saveLatLng") → 完了アラート。
  - モーダル内のボタンでモーダル本体を書き換えるため、クリックイベントの伝播を止めて背景クリック判定で閉じないようにする。

---

## 17. フェーズ1.10（残りページのV2移行）

### 移行したページ（公開・読み取り専用）
- /analyze, /analyze/deepseek-1, /analyze/deepseek-2（分析記事）
- /my（自己紹介）, /config-site（サイトの仕様・仕組み）, /api-docs（APIドキュメント 22セクション）, /account/benefits（アカウントの利点）
- /app/windows（Windowsアプリ）, /discord, /logo, /logo/highway, /beta
- /web/numbering（ナンバリングジェネレーター）+ GET /api/web/numbering（画像生成API、読み取り専用）
- /user/{user_id}（プロフィール: 公開範囲・貢献度グラフ・最近の現地調査・ソート）
- /gps/{id}（GPS記録詳細: gps_report + 地図。ローカルDBは0件のため実データ表示は未検証）

### 実装方式
- V1 の静的ページ本文は heredoc から抽出して backend/resources/views/pages/*.php に移行（{$base} 等をPHPへ置換）。
- /api-docs は V1 src/router/ApiDocs.php を Support/ApiDocs.php に移植（サイドバーJSも移植）。
- /api/web/numbering は V1 Api/Web/Numbering.php を移植。フォールバックSVGはV1のテンプレート全文を復元（移行時に切れていたため修正）。
- /user は UserPrivacy の公開範囲ビット（1=pt, 2=role, 4=現地調査, 14=すべて非公開）、status（-2/-4/1=利用不可, -1=警告）をV1準拠で反映。貢献度は point + comment テーブルから過去1年を集計。
- /discord のiframeテーマは App::isDark で切替。

### 準備中として残すもの（フェーズ2）
- /app/ai（V1のAIチャット。外部AI API・V1 ai.php が必要）
- /app/mobile（V1のPWA。モバイル向けAPI群が必要）
- /account, /account/login, /account/signup, /account/help, /account/recover（認証・書き込み系。V2は読み取り専用フェーズ）

---

## 18. フェーズ2（/account/* と /app/mobile のV2移行）

### 18.1 書き込み可能環境
V1 とスキーマが同一のため、V2 は V1 と同じ DB を共有する（V2 専用の複製DBは持たない）。
- MySQL: highwayradio_{map,detail,notice,act,comment}（V1 と共通。V2 の書き込みもここへ行う）
- data/: V1 data の複製（V2/data。.env の DATA_DIR で指定）。img は含めない（公開画像は public/data/img）
- セットアップ: pwsh -File scripts/setup-phase2.ps1（非公開 data と public/data を V1 から同期。-Force で上書き）
- 接続先は backend/config.php / .env の DB_* と DATA_DIR で切替。V1 の data・Apache は変更しない。

### 18.2 レガシー移行基盤（※フェーズ3で撤去済み。現行構成は §19 を参照）
- backend/src/Legacy/: V1の function.php / class.php / docs.php を移植（DBシムは共通DBへ接続、dataパスは HWR_ROOT/data）。
- LegacyBootstrap: BASE / VERSION / $prefList などの定数、Router\\* オートローダー、V1 vendor autoload。
- LegacyBridge: V1 Router\\* クラスをV2のResponseへ変換。
  - ページ: pages/legacy ビューでV2レイアウトに埋め込み。非2xxはステータス・ヘッダ（WWW-Authenticate等）を保持。
  - API: 出力バッファとヘッダをキャプチャしてJSON Responseへ。
- App: ルート未登録時、/account* は handlePage、/api/* は handleApi へフォールバック（V2既存APIが優先）。
- セッションは Highway1620（V1互換）。originチェックはV2既存実装。
- V1 JS: public/js/act.js（アカウント情報編集・お気に入り・通知・TOTP・パスキー等）、account-auth.js（ログイン/新規登録フォーム）、line-editor.js（予備調査・現地調査ページ）。V2 main.js が window.showAlert / modalControl / modalConfirm / PREF_GROUPS を提供。
- Turnstile: 開発環境（secret未設定かつ app.env != production）はサーバー側検証をスキップ。本番は CLOUDFLARE_SECRET 設定でV1同様の検証。localhostではウィジェット描画をスキップして110200エラーを回避し、本番ドメインでは明示レンダリング。

### 18.3 移行対象
- /account/*（V1 Account.php + Account/ 全23ページ）: ダッシュボード、ログイン/ログアウト/新規登録/認証、パスワード再設定、ユーザー情報（編集・セキュリティ・グラフ・通知・お気に入り・退会）、ポイント、お知らせ、リンク共有、予備調査（check）、現地調査（survey）、TOTP、Basic認証、管理パネル（role>=3）、お知らせ管理（role>=2）。
- /api/act/*（18）、/api/check/*（4）、/api/survey/*（4）、/api/info、/api/detail、/api/status、/api/mobile/*（13）、/api/reception*（3）
- /app/mobile: public/app/mobile にPWAを静的配置し、/app/mobile/ で配信（manifest/SW/オフライン対応、APIはV2ネイティブ実装）。
- /app/ai はV1で廃止のため削除。

### 18.4 テスト用アカウント
- php tests/account/setup-test-user.php [role] で highwayradio_act（V1 と共通）に test-account / test@example.com / testpass123 を作成（冪等）。後片付けは `--delete --force`（test-account でログイン中のセッションはログアウトする点に注意）。
- 検証: tests/account/probe-http.ps1（GET）、tests/account/account-e2e.mjs（Playwrightログイン→ダッシュボード→ユーザー情報→ログアウト）、tests/pages/verify-api.php（API 21項目）、tools/verify/verify-mobile.mjs（PWA 29項目）。

### 18.5 既知の制約
- パスワード再設定・認証メールはSMTP認証情報が必要（開発環境では code 98/99 で安全に失敗）。
- TOTP/パスキーは実際の端末・登録が必要なためE2E対象外（APIの入力検証・401/400は確認済み）。
- 管理画面の一部POST（メール返信・削除等）はPHPMailer設定とV1依存のためGET表示のみ検証。
- V1 vendor は backend/composer.json に統合済み（backend/vendor はgitignore。デプロイ時 composer install）。

### 18.6 追加改善（2026-11-07 / ユーザー指摘対応）
- アカウントメニュー: ヘッダーのアカウントボタンで /api/act/info を取得し、ゲストはログイン/新規登録、ログイン済みはアバター・名前・役職・ポイント・状態・TOTP警告・アカウントホーム/ユーザー情報/管理/お知らせ管理/ログアウトをモーダル表示（V1同等、conpaneリンクなし）。
- Turnstile:
  - 開発（APP_ENV=develop）は Cloudflare 公式テストキー（sitekey 1x00000000000000000000AA / secret 1x0000000000000000000000000000000AA）を既定で使用し、ウィジェットを表示する（テストシークレットはサーバー側検証をスキップ）。
  - 本番は .env の TURNSTILE_SITEKEY / TURNSTILE_SECRET（実キー）と APP_ENV=production を設定。config.php の既定は公開sitekeyのみでsecretは空のため、未設定のまま本番公開するとログインは失敗する（安全側）。
  - ページHTMLの data-sitekey は LegacyBridge が TURNSTILE_SITEKEY 定数へ置換。account-auth.js が ?render=explicit で明示レンダリング。
- メール/セキュリティキー: .env の MAIL_APP_PASSWORD / VALID_KEY を Config legacy 経由で定数へ反映。.env.example を追加。
- V1 vendor の Composer 統合:
  - backend/composer.json に phpmailer/phpmailer, spomky-labs/otphp, endroid/qr-code, bacon/bacon-qr-code, paragonie/constant_time_encoding, dasprid/enum, lbuchs/webauthn を追加（composer.lock も管理）。
  - Router 名前空間を src/Legacy/Router のPSR-4に追加。Legacy/Router/Api/Vendor のコピーと独自autoloadは廃止（LegacyVendor::ensure() は互換no-op）。
  - デプロイ時は backend で composer install --no-dev -o が必要。
- パスキー（WebAuthn）:
  - RP ID を SERVER_NAME ではなく HTTP_HOST のホスト名から算出するよう修正（localhost / 本番ドメインで一致）。
  - 127.0.0.1 などIPアドレスではWebAuthn仕様上RP IDを設定できないため、act.jsでボタン押下時に案内メッセージを表示（SecurityErrorを出さない）。
  - localhost + 仮想認証器（CDP WebAuthn）で登録（createArgs→processCreate→一覧表示）まで確認。

### 18.7 修正（2026-11-07 / アカウント・お知らせの指摘対応）

ユーザー指摘 7 件（現地/予備調査の作成・編集画面、現地調査の地図、予備調査ポップアップの編集ボタン、通知・お気に入りの「読み込み中...」、Gravatar、アカウントのお知らせ、Top のお知らせカード）に対する修正。

- GET /api/notice（Legacy 移植: backend/src/Legacy/Router/Api/Notice.php、V1 src/router/Api/Notice.php 準拠）
  - `for=act|normal|all`（不正値は act）、`id` 指定で1件（無し/不一致は 404 `{"status":false}`）、無指定で一覧。title は htmlspecialchars。
  - 一覧: `{"status":true,"notice":[{id,title,type,updated_at,user,for}]}` / 詳細: `{"status":true,"notice":{...,content}}`。
  - アカウントのお知らせ一覧（.notice-display）と Top のお知らせカードのモーダルが使用する。
- GET /api/act/img の Gravatar 連携（App\Controller\AvatarController）
  - source=upload の AVIF 配信・非公開「?」SVG・頭文字 SVG フォールバックは従来どおり。
  - アップロード以外は `md5(strtolower(trim(email)))` の Gravatar URL を確認し、登録があれば 302 で gravatar.com へリダイレクト。
  - `data/account/{内部id}/gravatar` マーカーで24時間キャッシュ（V1 互換）。存在確認は 3 秒タイムアウトの HEAD。
- frontend/src/main.js（V1 js/main.js・js/map.js の未移植部分を Turbo 対応で移植）
  - お知らせ: /account/notice の .notice-display 一覧・詳細・戻る、Top の `[data-notice-open]` カード → モーダル。
  - 通知 `#notificationList`（GET/PUT /api/act/notification、全既読）とお気に入り `#favTiles`（GET /api/act/favorite?list=1&detail=1）。
  - 現地調査の地図 `#survey-map`（/api/survey/map、上り/下りライン・調査済みマーカー・popup から /account/survey/add?map= と /account/survey/edit?id=）。
  - 予備調査の局ポップアップ: `#map[data-detail-url]` があるページだけ「編集」ボタン（/account/check/edit?id=）を表示。/map には表示しない。
- 受入スクリプト: `node tools/verify/verify-fixes.mjs`（上記7件 + 主要ページ回帰の 38 項目）。

### 18.8 更新履歴のタブ修正（2026-11-07）

- /history/{id} は V1 と同じ 2 カラム（左 .history-tabs の縦タブ + 右 .history-panel の diff）に戻す。
  - pages/history.php: 各エントリのタブ（日時 + ユーザー）と .history-content（最初の1件だけ active）を出力。全件スタック表示や `grid-template-columns:1fr` の上書きは廃止。
  - frontend/src/main.js: initHistoryTabs() を追加（.history-tab クリックで active と #history-{id} を切り替え。Turbo 遷移ごとに再バインド）。
- 受入: tools/verify/verify-fixes.mjs に /history のタブ表示・2カラム・1件表示・切替の4チェックを追加（計 44 項目）。

---

## 19. フェーズ3（Legacy 完全移行・2026-11-08）

`backend/src/Legacy` と `LegacyBridge` フォールバックを撤去し、`/account/*` と `/api/*` を V2 アーキテクチャへ移行した。詳細は [docs/MIGRATION.md](MIGRATION.md)。

### 19.1 変更点
- `backend/src/App.php`: ルート未マッチ時の Legacy フォールバックを削除。未登録の `/api/*` は V1 互換 JSON 404、その他は 404 ページ。
- `backend/src/Legacy/` を削除（Router 64 クラス、functions.php / class.php / docs.php / push.php）。
- `backend/composer.json`: PSR-4 の `Router\\` を削除（`App\\` のみ）。`composer dump-autoload -o` 済み。
- `backend/src/Config.php`: dot 記法の子キー上書き（例 `legacy.turnstile_sitekey`）を親配列にも反映するよう修正。
- `backend/src/Routing/RouteCache.php`: 複数プロセス同時再コンパイル時の置換失敗をリトライし、失敗時もコンパイル済みルートで処理する。
- `backend/resources/views/layout/app.php`: ページ固有 JS を `page_scripts` で受け取る。`/account` 配下は V1 と同じ JS を自動付与。

### 19.2 追加した主なクラス
- `App\Support\{Auth,Input,Uuid,ErrCode,Points,AccountPage,AccountFiles,NoticeState,Image,Turnstile,LoginSecurity,SecurityToken,Mail,LineString,EditRecord,Media,Push,Mobile}`
- `App\Repository\{Account,Auth,Admin,NoticeAdmin,Notification,Check,Survey,Mobile,StationApi}`
- `App\Controller\Account\...`（ダッシュボード・ユーザー情報・認証・調査・管理）、`App\Controller\Api\...`（act/check/survey/reception/mobile/admin/notice/info/status/detail）

### 19.3 仕様差（意図的）
- TOTP 未認証の API は V1 の 302 ではなく 401 `{"status":false,"code":-1}` に統一。
- JSON は compact 出力（キー・status・code は V1 同一）。
- 未文書化 HTTP メソッドは 405 JSON（documented メソッドは V1 と同じ）。

### 19.4 検証
- Lint 520 ファイル 0 エラー / `tests/run.php` 38/38 / `verify-repositories.php` 70/70
- `probe-http.ps1` 48/48（`-Admin` 57/57） / `verify-api.php` 21/21 / `smoke.ps1` 27 ページ OK
- `check.mjs` 116/116 / `verify-fixes.mjs` 44/44 / `account-e2e.mjs` 23/23 / `verify-mobile.mjs` ALL OK

---

## 20. ユーザープロフィール刷新（2026-11-28）

`/user/{user_id}` を2カラム化し、フォロー・プロフィールリンク・予備調査タブ・貢献度/報告モーダルを追加した。
ページ/API/DB の詳細契約とマークアップ・JS のクラス契約は [docs/USER-PAGE-SPEC.md](USER-PAGE-SPEC.md) §3〜§10 を正とする。

### 20.1 ページデータ契約（UserController::show → pages/user.php）

既存キーに加えて `user.followers`（int）/`user.following`（int）/`user.is_self`/`user.is_following`/
`user.can_follow`/`user.can_report`/`user.links`（最大5件: id,name,url,host）、
`contrib_summary`（total/survey/check/comment）、`activity_api_url` を渡す。
予備調査一覧は初期表示では取得せず、JS がタブ初回表示時に API から取得する（ページ TTFB を守るため）。

### 20.2 追加 API

- `GET /api/user/activity?user_id=&type=survey|check&sort=&order=`
  - `type=survey`: sort=`date`(既定)/`posted`、`type=check`: sort=`updated`(既定)/`count`/`name`。最大10件。
  - 200: `{"status":true,"data":{"html":string,"type":"survey|check","sort":...,"order":...,"count":int}}`。
    html は `components/user-activity-list` の partial（信頼済み HTML。クライアントは innerHTML 挿入）。
  - 400 code 1 / 404 code 2（不存在・利用不可）/ 403 code 3（visibility & 14）。`Cache-Control: private, no-store`。
  - visibility & 4 のときは survey/check とも非公開メッセージ（count 0）。
- `POST /api/user/follow` body `{"target":"<外部ID>","action":"follow"|"unfollow"}`
  - `Auth::check(false)`（TOTP 未認証可）。401 code -1 / 400 code 1（入力）/ 404 code 2（対象なし・非公開）/
    400 code 3（自分自身）/ 500 code 99。
  - 200: `{"status":true,"following":bool,"followers":int}`。二重フォロー・未フォロー解除は成功扱い。
- `POST /api/report/user` body `{"target","reason","detail"}`
  - V1 `src/router/Api/Report/User.php` の移植。1ユーザー1分5件のレート制限（HTTP 429）、
    保存先 `data/internal/report_user/YYYYmmdd-HHMMSS_乱数.txt`（管理画面の既存形式）。
    code 1（入力不足）/2（detail > 1000字）/3（対象なし）/4（自己報告）/99（保存失敗）/429（レート制限）。
- `POST /api/act/edit` に `links` 配列（最大5件・全置換）を追加。6件以上は code 10（links_too_many）、
  要素不正は code 11。`links` キー未送信時は既存リンクを維持（旧クライアント互換）。
- 上記は `/api-docs`（ApiDocs）にも追記済み。

### 20.3 追加テーブル（highwayradio_act・V1 と共通・遅延生成）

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

- テーブル生成失敗時はプロフィールを 500 にせず、フォロー数0/リンクなしにフォールバックする。
- 既存の「リンク共有」`link` テーブルとは別管理（プロフィール専用リンクは最大5件）。

### 20.4 予備調査（CheckHistory）

- 各局の `data/detail/{mapId}/edit.db`（SQLite）から `COUNT(*)` と `MAX(created_at)` を集計。
- 全 edit.db の (path, mtime, size) 署名が一致する場合は `data/internal/check_history/{userId}.json`
  の集計キャッシュを使う（初回のみ全走査 ~0.5秒）。局名等は毎回 map DB から解決しキャッシュしない。
- 失敗した走査がある場合はキャッシュを書かず次回再試行。userId は UUID 検証してからファイル名に使う。

### 20.5 フロントエンド

- `public_html/js/dev/user.js`（`/user/*` のみ読み込み）: タブ・並び替え fetch・フォロー・貢献度/報告モーダル。
  Turbo の `turbo:load` と初回 `DOMContentLoaded` の両対応、WeakSet で二重初期化防止。
- CSS: `frontend/src/styles/style.css` / `dark.css` に `.user-page` ほかを追加（<=900px で1カラム）。
- プロフィール編集のリンク行は `public_html/js/dev/act.js` が追加/削除・5件上限を担当。


---

## 21. プロフィール公開設定拡張・フォロー通知・通知ポップアップ（2026-11-28 第2次）

ユーザー要望（フォロー一覧モーダル / 公開設定の追加 / フォロー通知 / 通知ポップアップ化）の実装契約。
詳細は [docs/USER-PAGE-SPEC.md](USER-PAGE-SPEC.md) の「追補（2026-11-28 第2次）」§A〜§E。

### 21.1 公開設定ビット（profile_visibility）

| bit | 意味 | 備考 |
|---|---|---|
| 1 | ポイント | 既存 |
| 2 | 役職（ロール） | 既存 |
| 4 | 現地調査の記録 | 既存（ラベルを「履歴」→「記録」に変更） |
| 8 | プロフィール全体の非公開マーカー | 既存。全体非公開判定は従来どおり `(flags & 14) === 14`（V1 互換） |
| 16 | 予備調査の記録 | 新規 |
| 32 | フォロー・フォロワー | 新規 |

- 「全体非公開」を保存するときは **63**（1|2|4|8|16|32）。V1 は bit16/32 を無視するが `&14` が 14 のため全体非公開として扱われる。
- 定数は `App\Support\UserPrivacy`（VIS_POINT / VIS_ROLE / VIS_SURVEY / VIS_ALL / VIS_CHECK / VIS_FOLLOW / VIS_ALL_FLAGS）。補助として `hasFlag()` / `isHiddenBy()` を持つ。
- 反映先:
  - UserController: `user.hidden_follow`（32）/ `user.hidden_check`（16）/ `user.follows_api_url` / top-level `checks_hidden`。
  - UserActivityController: survey=bit4 / check=bit16 で個別 hidden。hidden 時は type 別メッセージ（components/user-activity-list）。
  - ユーザーページ: フォロー数は bit32 のとき「フォロワー 非公開 ・ フォロー 非公開」、予備調査タブは bit16 のとき非公開メッセージ（並び替え・lazy 取得なし）。
  - Security 画面（/account/info/security）と act.js の読み書きを 6 項目対応に変更。

### 21.2 フォロー・フォロワー一覧 API

- `GET /api/user/follows?user_id=<外部ID>&type=followers|following`（name: `api.user.follows`、認証不要）
- 200: `{"status":true,"data":{"type":"followers","total":int,"users":[{"user_id":string,"name":?string,"avatar_url":string,"profile_url":?string,"hidden":bool}]}}`
  - 最大100件・新しいフォロー順。退会/BAN/メール未認証は除外。一覧内の全非公開（visibility 14）は name/profile_url=null・hidden=true。
- エラー: 400 code1（入力）/ 404 code2（対象なし・利用不可）/ 403 code3（対象が全体非公開）/ 403 code4（bit32 によりフォロー・フォロワー非公開）。
- `Cache-Control: private, no-store`。
- ページ側は件数を `.user-follow-stat-btn`（data-follow-list / data-api-url / data-user-id）にし、user.js がグローバルモーダルで一覧を表示する。

### 21.3 フォロー通知

- `NotificationRepository::TYPES` に `follow` を追加（既定 ON・通知設定で変更可能）。
- `POST /api/user/follow` は **INSERT IGNORE で新規挿入されたときだけ** 対象ユーザーへ通知を作成:
  - type=follow / title=「{フォローした人の表示名}」さんにフォローされました / body=プロフィールを確認できます。 / link=`/user/{外部ID}`
  - 通知作成失敗でもフォロー成功レスポンスは変えない。再フォロー・unfollow では通知しない。
- /account/info の通知設定フォームに「フォロー」チェックボックス（value=follow）を追加。

### 21.4 通知ポップアップ（常設）と通知ページ廃止

- ヘッダーに通知ベルを**アカウントログイン中のみ**常設（アカウント/設定ボタンの前。未ログインは非表示）。`data-btn="notificationMenu"` / `data-logged-in="0|1"`（`Auth::id()` のみで判定）/ `.nav-badge[data-notification-badge]`。
- クリックでアカウント/設定と同じ `openMenuPopover()` を使う（main.js の `initNotificationBell`）:
  - 未ログイン: ログイン案内。
  - ログイン中: GET /api/act/notification を最大20件表示、未読表示、「すべて既読にする」（`[data-notification-read-all]`）、「通知設定」リンク（`/account/info#notification-settings`、`[data-notification-settings-link]`）。
  - 項目クリックで PUT /api/act/notification により既読化してから link へ遷移。
  - 未読数は turbo:load ごとに取得してバッジ更新（0 は非表示 / 99+）。
- `/account/info/notifications` ページは廃止: InfoController のルート/メソッド、ビュー、アカウントサイドバー、account/info の「通知」ボタン、AccountMenuCatalog の notifications 項目を削除。旧 URL `/account/notifications` は `/account` へ 302。
- 通知設定フォームは /account/info に残し、セクションに `id="notification-settings"` を付与。

### 21.5 検証

- `php tests/pages/verify-user-page.ps1`: 91/91 OK（公開設定 16/32/63・follow 通知1件/再フォローで増えない・一覧 API・通知ポップアップ関連の HTTP）。
- `node tools/verify/user-page.mjs`: 42/42 OK（フォロワーモーダル含む）。
- `node tools/verify/verify-fixes.mjs`: 通知ポップオーバー/通知ページ404 は OK。既存2項目（Top お知らせカード・アカウントメニューの旧モーダル前提）は今回と無関係の既存失敗。
- `pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080`: 51/51 OK。
- `php tests/run.php` 38/38 / `verify-repositories.php` 70/70 / `verify-api.php` 21/21、lint 0 エラー、route-cache 最新。

---

## 22. プロフィールリンクの rel="me" 本人確認・編集画面の削除ボタン修正（2026-11-28 第3次）

ユーザー指摘（/account/info/edit のリンク削除ボタンが保存後に「変更」ボタンへ置き換わる不具合、
削除ボタンの赤 outline 化、Mastodon などの rel="me" 本人確認対応）の実装契約。

### 22.1 削除ボタン置換バグの修正

- 原因: `public_html/js/dev/act.js` の保存処理が `form.querySelector("button")` で送信ボタンを
  取得していたため、先頭のリンク削除ボタンを「変更中...」→「変更」に書き換えていた。
- 修正: 送信ボタンに `data-edit-submit` を付与し、保存処理はそれだけを対象にする。
  保存後もリンク行の削除ボタン（`[data-link-remove]`）は残る。
- 削除ボタンは `btn outline red icon-only`（赤の outline）にする。

### 22.2 rel="me" 本人確認

- 公開プロフィールのリンクは `rel="me noopener noreferrer"` で出力（Mastodon 側の本人確認に対応）。
- `App\Support\ProfileLinkVerifier`:
  - 保存時に各リンク先を取得し、プロフィール URL（`/user/{外部ID}`）への rel="me" リンクの有無を確認する。
  - 結果は act DB の `profile_link_verify`（user, url_hash, url, verified, failed, checked_at）にキャッシュ。
    テーブルは初回アクセス時に `CREATE TABLE IF NOT EXISTS` で遅延生成。失敗時はバッジ無しで継続。
  - キャッシュ TTL 24時間。URL が変わった/期限切れのときだけ取得する。通信エラーは1時間後に再試行。
  - 1回の保存で外部へアクセスする合計時間は最大4秒（`FETCH_BUDGET`）。
- セキュリティ（SSRF 対策）:
  - http/https のみ。本番はポート 80/443 のみ（`$allowPrivate` はテスト専用で本番コードから渡さない）。
  - localhost / private / reserved IP を拒否。DNS 解決後の IP を検査し `CURLOPT_RESOLVE` で固定。
  - リダイレクト最大3回（都度 URL を再検査）、512KiB 上限、タイムアウト付き、User-Agent 明示。
- 表示:
  - 公開プロフィール: verified のリンクに `user-link-verified`（circle-check アイコン）。
  - 編集画面: `data-link-verified` バッジ。保存成功時は API レスポンスの `links[].verified` を反映。
- API: `POST /api/act/edit` のレスポンスに `links`（`[{"url","verified"}]`）を追加（既存キーは不変）。
- 検証:
  - `php tests/pages/verify-profile-link-verifier.php`（backlink 判定・SSRF 拒否・ローカルサーバーでの取得/302）
  - `pwsh tests/pages/verify-user-page.ps1`（rel="me"・赤 outline・verified レスポンス・バッジ表示）
  - `cd tools/verify; node user-page.mjs`（保存後に削除ボタンが置換されない回帰・rel="me"・行の削除/追加）

---

## 23. 戻るボタンの履歴対応（2026-11-29）

- 汎用の「戻る」ボタン（ラベルが「戻る」）には `data-back-btn="<既定の遷移先URL>"` を付ける。
  `href` は JS 無効時のフォールバックとして従来どおり残す。
- `frontend/src/main.js` の capture クリックハンドラが `data-back-btn` を処理する:
  - ブラウザ履歴に戻り先があれば `history.back()`。Navigation API の `navigation.canGoBack` を優先し、
    未対応ブラウザでは `history.length > 1` で判定する（`about:blank` などのスキップ対象で誤判定しないため）。
  - 履歴が無ければ `data-back-btn` のURLへ `location.assign()`。
  - 修飾キー付きクリック（Ctrl/Cmd/Shift/Alt）・中クリック・`defaultPrevented` は通常のリンク動作に任せる。
- 対象は汎用の戻るボタンのみ。「〜へ戻る」「トップページへ戻る」のような明示的な遷移ボタンは対象外とし、
  既定の遷移先を維持する。

---

## 24. 管理パネルの新着バッジ（2026-11-29）

- 対象: 管理パネルのユーザー管理 / 問い合わせ一覧 / ユーザー報告。
- マーカーファイル（空ファイル）:
  - `data/internal/admin/{users,contact,report_user}`: 各一覧の最終更新時刻。
    - users: `users.updated_at` の最大値
    - contact: `data/internal/contact/*.txt` の最新 mtime
    - report_user: `data/internal/report_user/*.txt` の最新 mtime
    - 実データがマーカーより新しい場合はマーカーを進める。マーカーの方が新しい場合は
      マーカーを優先する（`touch data/internal/admin/users` で新着を再現できる）。
    - データが無いセクションは mtime=0 の空ファイルを作成し、未閲覧扱いにはしない。
  - `data/account/{uuid}/admin/{users,contact,report_user}`: その管理者が最後に一覧を見た時刻。
    - 初回のバッジ判定時に3セクション分を mtime=0 で作成し、閲覧したセクションだけ現在時刻に `touch`。
    - 対象は /account/admin/users・/account/admin/contact・/account/admin/report/user の表示成功時。
- 判定は `App\Support\AdminBadge`:
  - `unseen(uuid)` がセクションごとの未閲覧有無、`hasAny(uuid)` が「いずれかに新着あり」。
  - 最終更新 > 最終閲覧 のときに未閲覧とする。
- 赤バッジ（`.tile-badge.is-dot`）の表示箇所:
  - /account/admin の対象3タイル
  - /account ダッシュボードの「管理パネル」タイル
  - ヘッダーのアカウントメニュー（/api/act/account-menu の catalog[].badge）の「管理パネル」項目
- 管理者が問い合わせに返信したときは、その管理者の contact 既読時刻も更新する（自分の返信で自分のバッジが出ないように）。
- 検証: `php tests/pages/verify-admin-badge.php`、`php tests/views/render.php` の
  admin-index-badges / admin-index-no-badges / account-dashboard-admin-badge。
