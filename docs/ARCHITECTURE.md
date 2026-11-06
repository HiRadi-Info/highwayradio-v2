# V2 アーキテクチャ

## 全体像
- PHP 8.4+ による完全 SSR。レスポンスは HTML（Turbo Drive が body を差し替える）。
- Hotwire Turbo 8 を Vite でバンドル。同一オリジンのリンクは Turbo Drive、ホバー時の先読みは Turbo の prefetch、画面遷移は View Transitions API（meta name="view-transition" content="same-origin"）。
- ルーティングは PHP 属性 #[Route] で宣言し、ビルド時に「静的ルートの完全一致ハッシュ + 動的ルートのセグメントTrie」へコンパイルして PHP ファイルにキャッシュする。実行時のファイルスキャン・候補クラス総当たり・class_exists ループは行わない。

## ディレクトリ
~~~
highwayradio-v2/
  backend/
    src/
      App.php, Config.php, bootstrap.php
      Http/         Request, Response
      Routing/      Route(属性), Router, RouteCompiler, RouteCache, 例外
      View/         View.php, helpers.php
      Asset/        AssetManager.php
      Database/     Database.php
      Controller/   (属性ルート付きコントローラ) ← pages担当
      Repository/   (読み取り専用リポジトリ)     ← pages担当
      Support/      (V1ヘルパーの移植)           ← pages担当
    resources/views/ (layout, partials, pages, components) ← views担当
    bin/route-cache.php, bin/bench-router.php
    config.php
  frontend/
    src/main.js, src/styles/*.css
  public/            docroot: index.php, .htaccess, assets/ (Vite出力), data/img
  scripts/           dev-router.php, dev.ps1, smoke.ps1
  storage/           cache/routes.php, logs/
  tests/             run.php (ルーター単体テスト)
~~~

## リクエストライフサイクル
1. public/index.php → backend/src/bootstrap.php（autoload, .env, config, エラーハンドラ）
2. App::run()
   - Request::fromGlobals()、basePath 検出、セキュリティヘッダ、同一オリジン検査（非GET）
   - セッション開始、View/AssetManager 初期化、共有変数（base, isDark, version）設定
   - RouteCache::load()（development 時のみコントローラ mtime を見て自動再コンパイル）
   - Router::handle(Request) → Controller::method(Request, ...params) → Response
   - 例外: RouteNotFoundException → 404、MethodNotAllowedException → 405、その他 → 500
   - Response::send()（HEAD は body 抑制）
3. Turbo のリクエストも同じ HTML を返す。フレーム要求は Controller がレイアウト無しの部分テンプレートを返す。

## Route クラス（旧 Route との違い）
- 旧: URL セグメント→クラス名変換し、候補を class_exists で順に試す（毎リクエストのコスト大・衝突しやすい）。
- 新: コントローラメソッドの #[Route] からルート表をコンパイル。
  - 静的ルート: 完全一致の連想配列（O(1)）
  - 動的ルート: セグメントTrie。静的セグメント優先、次に {param}。パラメータは rawurldecode。
  - requirements でパラメータの正規表現制約、methods で 405 判定、name で URL 生成。
  - コンパイル結果は storage/cache/routes.php に保存。production は必須、development は自動更新。
- コントローラ呼び出しは new + 位置引数（Request の次にパスパラメータを宣言順で渡す）。

属性の書き方:
~~~
#[Route('/detail/{id}', name: 'detail', methods: ['GET'])]
public function show(Request $request, string $id): Response
~~~

URL生成: url('detail', ['id' => 'C2-東京']) → /detail/C2-%E6%9D%B1%E4%BA%AC
（route name が未登録なら例外。テンプレートでは url() ヘルパーを使う）

## View
- View::render('pages/home', $data) が layout/app.php でラップして Response を返す。
- View::partial() はレイアウト無しの文字列、View::renderPartial() はレイアウト無し Response（Turbo Frame 用）。
- 共通ヘルパー: e(), asset(), url(), static_url(), img_url(), content_path(), img_cdn_url(), config()
- 共有変数: $base, $isDark, $version などは layout / 全テンプレートから参照可能。

## Asset
- Vite ビルド（frontend → public/assets）が .vite/manifest.json を出力する。
- AssetManager は論理名 app.js / style.css / dark.css / docs.css を config の aliases で manifest に解決する。未ビルド時は /assets/<name> にフォールバック。
- レイアウトは meta name="view-transition" content="same-origin" を含む。script type="module" src=asset('app.js')。

## データ
- MySQL は V1 の DB（highwayradio_map / detail / notice / act / comment）を読み取り専用で共用。
- ファイルは V1 の data ディレクトリ（DATA_DIR）を読み取り参照（docs JSON、規約等 md、internal HTML）。
- 画像は public/data/img に V1 からコピーして配信。調査写真等は V1 と同じ img CDN を参照。
- 書き込み機能（アカウント・投稿・編集・いいね）はフェーズ2。

## セキュリティ
- V1 と同等のヘッダ: X-Content-Type-Options / X-Frame-Options / Referrer-Policy / Permissions-Policy。
- 非GETは Origin 同一オリジン検査（V1 index.php と同じロジック）。
- ビューは e() でエスケープ、DB はプリペアドステートメント。
- .env・storage/logs・vendor は公開しない（docroot は public/ のみ）。

## パフォーマンス方針
- ルーティング: コンパイル済み配列 require（OPcache 有効前提）+ 完全一致ハッシュ + Trie。
- ビューは素の PHP include（テンプレートコンパイル無し）。
- アセットは Vite のハッシュ付きファイル名 + 長期キャッシュ（.htaccess）。
- 起動時のファイルスキャンは development のみ。production ではルートキャッシュを再生成しない。

## フェーズ2（今回対象外）
アカウント・認証・通知・投稿/編集・API・AI・conpane・管理画面・サイトマップ生成の完全移植、UI刷新。
