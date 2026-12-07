# ハイウェイラジオ 情報まとめ V2

PHP SSR + Hotwire Turbo（先読み / View Transitions）で作り直した次世代版。
当面の UI は V1 と同一（UI 刷新は後フェーズ）。ルーティングは属性ルート＋コンパイル済みキャッシュ。

## 構成
- backend/ : PHP アプリ本体（App\ 名前空間 / src, views, bin, config.php）
- frontend/ : Vite プロジェクト（Turbo・CSS・JS。ビルド先は public_html/assets）
- public_html/ : docroot（index.php, .htaccess, assets, data/img＝公開画像, favicon 等）
- storage/ : ルートキャッシュ・ログ
- docs/ : ARCHITECTURE.md / CONTRACT.md
- tests/ : ルーター単体テスト

## ローカル起動
~~~powershell
# 依存関係（初回のみ）
cd backend; composer install; cd ..
cd frontend; npm install; npm run build; cd ..

# ルートキャッシュ生成
php backend/bin/route-cache.php

# 開発サーバー（http://127.0.0.1:8080）
pwsh -File scripts/dev.ps1
~~~

## 本番配備（Apache）
- ドキュメントルートを public_html/ に向ける（サブディレクトリ配備なら BASE_PATH を設定）。
- .htaccess が全リクエストを index.php へ転送する。
- ルートキャッシュはデプロイ時に php backend/bin/route-cache.php を実行する。
- /terms・/privacy・/version は `data/public/website/{terms,privacy,update}.md`（DATA_DIR 配下・gitignore 対象）を読む。初回配備時はこのディレクトリも必ず配置する（無いと「コンテンツを読み込めませんでした。」になる）。

## メンテナンス / サイトロック
- data/internal/.maintenance があると、一般ユーザーには 503 + Retry-After: 3600 と案内文を返す。
- data/internal/.lock があると、一般ユーザーには 503（本文なし）を返す。メンテナンスより強い制限。
- ログイン中の role >= 2（モデレータ・管理者）は通常どおり閲覧でき、レイアウト上部に注意書きが表示される。
- /api/*、/sitemap.xml、/map.xml は V1 と同様に常に応答する。
- 管理画面 /account/admin/mode（POST /api/admin/mode）から切り替えられる。

## テスト
~~~powershell
php tests/run.php
php tests/pages/verify-repositories.php
php tests/pages/verify-api.php http://127.0.0.1:8080
php backend/bin/bench-router.php
pwsh -File scripts/smoke.ps1
pwsh -File tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080
~~~


## アーキテクチャ（フェーズ3以降）
- すべてのページ/API は `#[Route]` 属性付きコントローラ（`App\Controller\...`）で実装されている。
  `backend/src/Legacy`（V1 移植層）とフォールバックは撤去済み。
- データは `App\Repository\...`、共通ロジックは `App\Support\...`、HTML は `backend/resources/views/...`。
- ルート追加・変更時は `php backend/bin/route-cache.php` でキャッシュを再生成する。
## 環境変数
.env.example を .env にコピーして設定する。DB は V1 と共通（highwayradio_*）。DATA_DIR は V2 の data（非公開データ専用）を指し、公開画像は public_html/data/img に置く。
## E2E 検証（既存 Edge を利用）
~~~powershell
# 事前: 開発サーバー（8080）起動とフロントビルド
cd tools/verify
npm install
node check.mjs          # Turbo/prefetch/View Transitions/検索フレーム/Leaflet/ダークモード/モバイルを検証
~~~
- スクリーンショットは docs/screenshots/v2/ に出力。
- 参考として V1 のスクリーンショットを docs/screenshots/ に置いている（UI 比較用）。

## 実装済みページ
- / , /about-site , /map , /search , /docs , /docs/{title} , /detail/{id} , /history/{id}
- /history/{id}（更新履歴）, /notice , /notice/{id}（お知らせ詳細） , /terms , /privacy , /version , /link , /contact , /sitemap.xml
- /user/{user_id}（プロフィール・2カラム/フォロー/プロフィールリンク/予備調査タブ）, /gps/{id}（GPS記録）, /api/web/numbering（ナンバリング画像）
- /analyze, /analyze/deepseek-1, /analyze/deepseek-2, /my, /config-site, /api-docs, /account/benefits, /app/windows, /discord, /logo, /logo/highway, /beta, /web/numbering
- /account/*（ログイン・新規登録・ユーザー情報・予備/現地調査・ポイント・お知らせ・管理パネル等）, /account/benefits
- 通知はログイン中のみヘッダーのベルからポップオーバー表示（/account/info/notifications ページは廃止、通知設定は /account/info）
- /app/mobile/（ハイウェイラジオ 受信マップ PWA）+ /api/mobile/*, /api/reception*, /api/act/*, /api/check/*, /api/survey/*
- /app/ai はV1で廃止のため削除
- /api/map/stations（JSON）
- 準備中（200）: /analyze, /my, /api-docs, /config-site, /account/benefits, /app/windows, /web/numbering, /discord, /app/ai, /logo/highway

## ドキュメント
- docs/ARCHITECTURE.md — 全体設計
- docs/CONTRACT.md — 実装契約（§19 がフェーズ3: Legacy 完全移行）
- docs/MIGRATION.md — Legacy → V2 移行の完了レポート（移行一覧・仕様差・検証結果）
- docs/PERFORMANCE.md — ルーティング性能（旧方式比 8.45x 等）
- docs/VERIFICATION.md — 検証結果の履歴