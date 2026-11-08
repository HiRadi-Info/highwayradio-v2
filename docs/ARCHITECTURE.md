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
      Controller/   (属性ルート付きコントローラ)
        Account/    (ダッシュボード・ユーザー情報・認証・調査・管理)
        Api/        (act / check / survey / reception / mobile / admin / notice ほか)
      Repository/   (DB アクセス。読み取り + V2複製DBへの書き込み)
      Support/      (Auth / Points / Turnstile / 表示・変換ヘルパー)
    resources/views/ (layout, partials, pages, components, pages/account/...)
    bin/route-cache.php, bin/bench-router.php
    config.php
  frontend/
    src/main.js, src/styles/*.css
  public/            docroot: index.php, .htaccess, assets/ (Vite出力), data/img
  scripts/           dev-router.php, dev.ps1, smoke.ps1, setup-phase2.ps1, fix-v2-foreign-keys.php
  storage/           cache/routes.php, logs/
  tests/             run.php (ルーター単体テスト), account/, pages/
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
- 公開ページの読み取りは V2 複製 DB（highwayradio_*_v2）を使用。V1 DB は変更しない。
- アカウント・通知・調査・編集などの書き込みも V2 複製 DB / V2 data（DATA_DIR）へ行う（scripts/setup-phase2.ps1 で複製）。
- V2 DB の外部キーが V1 DB を参照している場合は scripts/fix-v2-foreign-keys.php で *_v2 へ貼り替える（setup-phase2.ps1 が自動実行）。
- 非公開データ（account/internal/detail/csv 等）は DATA_DIR（V1 data の複製、img を除く）を参照。公開画像は public/data/img に置き、静的配信と番号画像 API（/api/web/numbering）の両方が参照する。調査写真等は V1 と同じ img CDN を参照。
- 公開ページの一部は V1 DB を読み取り専用で参照していた名残があるが、書き込みは常に V2 側。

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

## フェーズ3（完了: Legacy 完全移行 2026-11-08）
- `backend/src/Legacy`（V1 移植層）と `LegacyBridge` フォールバックを撤去した。
- `/account/*` と `/api/*` はすべて `App\Controller\...` の `#[Route]` 実装になり、未登録 `/api/*` は JSON 404、その他は 404 ページを返す。
- 認証・通知・調査・管理画面などのロジックは `App\Support\...` / `App\Repository\...` へ移植済み。
- 詳細・移行一覧・仕様差は docs/MIGRATION.md を参照。

## 残る対象外
AI チャット（V1 で廃止）、conpane、UI 刷新。