# ハイウェイラジオ 情報まとめ V2

PHP SSR と Hotwire Turbo をベースに再構築した「ハイウェイラジオ 情報まとめ」の V2 リポジトリです。
属性ベースのルーティングとコンパイル済みルートキャッシュを採用し、ページ遷移の高速化と保守性の向上を図っています（UI は現行版を踏襲しており、刷新は別フェーズで進める予定です）。

## 技術スタック

- **Backend**: PHP（SSR / `#[Route]` 属性ルーター・コンパイル済みキャッシュ）
- **Frontend**: Vite / Hotwire Turbo（先読み・View Transitions） / Leaflet
- **Web Server**: Apache（`.htaccess` によるフロントコントローラ方式）

## ディレクトリ構成

| パス | 概要 |
| --- | --- |
| `backend/` | PHP アプリケーション本体（`App\` 名前空間、`src`, `resources/views`, `bin`, `config.php`） |
| `frontend/` | Vite プロジェクト（Turbo・CSS・JS。ビルド出力先は `public_html/assets`） |
| `public_html/` | ドキュメントルート（`index.php`, `.htaccess`, `assets`, `data/img`, favicon 等） |
| `storage/` | ルートキャッシュ・ログ出力先 |
| `tests/` | ルーター単体テスト・API / リポジトリ検証スクリプト |
| `tools/verify/` | E2E 検証スクリプト（ローカルの Edge を使用） |
| `docs/` | 設計・仕様・ベンチマーク等のドキュメント |

## ローカル環境構築

### 1. 環境変数の設定

`.env.example` を `.env` にコピーし、環境に合わせて設定します。

- データベースは V1 と共通（`highwayradio_*`）です。
- `DATA_DIR` には非公開データ格納用のディレクトリを指定します。
- 公開画像は `public_html/data/img` に配置します。

### 2. 依存関係のインストールとビルド

```powershell
# バックエンド
cd backend
composer install
cd ..

# フロントエンド
cd frontend
npm install
npm run build
cd ..
```

### 3. ルートキャッシュの生成と開発サーバーの起動

```powershell
# ルートキャッシュを生成
php backend/bin/route-cache.php

# 開発サーバーを起動（http://127.0.0.1:8080）
pwsh -File scripts/dev.ps1
```

## アーキテクチャ概要

- **コントローラ**: すべてのページおよび API は `App\Controller\*` に `#[Route]` 属性付きで実装されています。
- **データ・ロジック層**: データ取得は `App\Repository\*`、共通処理は `App\Support\*`、テンプレートは `backend/resources/views/` に配置しています。
- **ルートキャッシュ**: ルートを追加・変更した場合は、以下のコマンドでキャッシュを再生成してください。

```powershell
php backend/bin/route-cache.php
```

## 主な機能・エンドポイント

- **基本ページ**: トップ（`/`）、マップ（`/map`）、検索（`/search`）、詳細・更新履歴（`/detail/{id}`, `/history/{id}`）、ドキュメント（`/docs`, `/docs/{title}`）、お知らせ（`/notice`, `/notice/{id}`）、規約・更新情報（`/terms`, `/privacy`, `/version`）など
- **ユーザー・アカウント**: プロフィール（`/user/{user_id}`）、GPS 記録（`/gps/{id}`）、アカウント・調査・ポイント・管理パネル（`/account/*`）
  - 通知はログイン時のみヘッダーのベルアイコンからポップオーバー表示されます（通知設定は `/account/info`）。
- **モバイル PWA・API**: 受信マップ PWA（`/app/mobile/`）、各種 API（`/api/map/stations`, `/api/mobile/*`, `/api/reception*`, `/api/act/*`, `/api/check/*`, `/api/survey/*`, `/api/web/numbering`）

※ 一部ページ（`/analyze`, `/my`, `/api-docs`, `/config-site`, `/account/benefits`, `/app/windows`, `/web/numbering`, `/discord`, `/logo/highway` 等）は準備中ページとして公開しています。

## テスト・検証

### 単体・API・スモークテスト

```powershell
# 単体・リポジトリテスト
php tests/run.php
php tests/pages/verify-repositories.php

# ルーターベンチマーク
php backend/bin/bench-router.php

# HTTP / API 検証（開発サーバー起動中に実行）
php tests/pages/verify-api.php http://127.0.0.1:8080
pwsh -File scripts/smoke.ps1
pwsh -File tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080
```

### E2E 検証

インストール済みの Microsoft Edge を利用し、Turbo・先読み・View Transitions・検索フレーム・Leaflet・ダークモード・モバイル表示を検証します。事前にフロントエンドのビルドと開発サーバー（`8080`）の起動が必要です。

```powershell
cd tools/verify
npm install
node check.mjs
```

実行時に取得されたスクリーンショットは `docs/screenshots/v2/` に保存されます（UI 比較用の V1 スクリーンショットは `docs/screenshots/` に配置）。

## 本番デプロイ・運用

### Apache 設定

- ドキュメントルートを `public_html/` に向けてください。サブディレクトリ配下に配備する場合は、環境変数 `BASE_PATH` を設定します。
- `.htaccess` により、すべてのリクエストが `index.php` へ転送されます。
- デプロイ時は必ず `php backend/bin/route-cache.php` を実行してルートキャッシュを生成してください。

### 静的コンテンツの配置

`/terms`・`/privacy`・`/version` の各ページは、`DATA_DIR` 配下の以下ファイルを参照します（`.gitignore` 対象）。

- `data/public/website/terms.md`
- `data/public/website/privacy.md`
- `data/public/website/update.md`

初回デプロイ時はこれらのファイルも忘れずに配置してください（未配置の場合、ページ上で「コンテンツを読み込めませんでした。」と表示されます）。

### メンテナンスモード / サイトロック

フラグファイルの有無によって、公開状態を制御できます。管理画面 `/account/admin/mode`（`POST /api/admin/mode`）からの切り替えにも対応しています。

- **メンテナンスモード**（`data/internal/.maintenance`）: 一般ユーザーへ `503 Service Unavailable`（`Retry-After: 3600`）と案内ページを返します。
- **サイトロック**（`data/internal/.lock`）: 一般ユーザーへ `503`（本文なし）を返します。メンテナンスモードより強い制限として機能します。
- **管理者アクセス**: ログイン中の `role >= 2`（モデレータ・管理者）は通常どおり閲覧でき、画面上部に制限中である旨の注意書きが表示されます。
- **除外パス**: `/api/*`、`/sitemap.xml`、`/map.xml` は制限中も常に応答します。

## ドキュメント

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — 全体設計
- [docs/CONTRACT.md](docs/CONTRACT.md) — 実装契約・仕様
- [docs/MIGRATION.md](docs/MIGRATION.md) — V1 からの移行記録・仕様差分・検証結果
- [docs/PERFORMANCE.md](docs/PERFORMANCE.md) — ルーティング性能の測定結果
- [docs/VERIFICATION.md](docs/VERIFICATION.md) — 検証履歴