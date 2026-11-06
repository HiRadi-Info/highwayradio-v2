# V2 検証結果（フェーズ1）

検証日: 2026-11-06 / 環境: Windows + PHP 8.5.2 (XAMPP) + MySQL (V1 DB 読み取り共用) + Node 26 + headless Edge 156
開発サーバー: http://127.0.0.1:8080 (php -S 127.0.0.1:8080 -t public scripts/dev-router.php)

## 自動テスト（すべて成功）

| テスト | コマンド | 結果 |
|---|---|---|
| PHP lint（backend/public/scripts/tests/tools） | php -l | 84ファイル エラー0 |
| ルーター単体テスト | php tests/run.php | 38/38 OK |
| ビューのサンプルレンダリング | php tests/views/render.php | 20ケース OK |
| ビューの重複 id チェック | php tests/views/check-ids.php | 20ファイル 重複0 |
| リポジトリ実DB検証 | php tests/pages/verify-repositories.php | 26/26 OK |
| HTTP スモーク | pwsh -File scripts/smoke.ps1 | 9ページ + assets OK |
| E2E（Turbo/先読み/View Transitions/マップ/検索/ダーク/モバイル） | node tools/verify/check.mjs | 43/43 OK |
| ルートキャッシュ整合性 | php backend/bin/route-cache.php --check | 最新 |
| ルーティング性能 | php backend/bin/bench-router.php | 旧方式比 8.45x（docs/PERFORMANCE.md） |

## E2E で確認した内容（tools/verify/check.mjs）
- 初期表示は SSR。meta view-transition / asset('app.js') / style.css が配信され data-turbo-ready=1。
- Turbo Drive 遷移: フルリロードなしで <body> のみ差し替え。window の JS 状態が維持されることを確認。
- 先読み: ナビリンクに hover しただけで /map への GET が発生（Turbo prefetch）。
- View Transitions: Turbo 遷移時に document.startViewTransition が1回呼ばれ、完了することをフックで確認。
- /map: Leaflet が地図を描画、局ポリライン125本・タイル表示、駅マーカーpopupに /detail リンク、状態フィルタでレイヤーが変化。
- /search: Turbo Frame があり、free 検索で frame 内だけが更新される（header が保持される）。都道府県タイル→/search?pref=12 の SSR 結果表示、frame id の重複なし。
- /docs, /docs/ハイウェイラジオとは, /detail/E14-市川, /notice, /terms, /privacy, /version, /link, /contact が 200。404 はレイアウト付き404、POST /map は 405 + Allow: GET。
- ダークモード: cookie isDark=true で dark.css（data-turbo-track=reload）が配信され背景色が変わる。
- モバイル幅 390px でハンバーガー表示。
- 参照アセット（JS/CSS/フォント）がすべて 200。JS のページエラーなし。
- ヘッドレス Edge は --dump-dom がこの環境では使えないため Playwright (playwright-core + 既存 Edge) で検証。

## 手動確認
- V1 とのスクリーンショット比較: docs/screenshots/（V1: v1-*.png / V2: v2/*.png）
- ダークテーマ・モバイルのスクリーンショットも docs/screenshots/v2/ に保存済み。
- PHP warning/notice: 検証中に HTTP リクエスト由来の新規ログは 0 件（storage/logs をローテートして確認）。

## 既知の残課題（フェーズ2）
- アカウント/ログイン/通知/投稿・編集・お気に入り・コメント投稿（表示のみ実装）
- AI チャット、conpane、API 全体、管理画面、サイトマップの完全版
- V1 の自動目次（tocFlag/generateTOC）は docs のみ。about-site/detail は未導入。
- prefTile のカメラ/画像/音声アイコン（契約データ拡張後に追加）
- 未実装ルートへのリンク（/analyze, /my, /api-docs, /config-site, /account/benefits, /app/*, /web/numbering, /discord, /logo/highway）は現状 404。UI 刷新時に整理予定。
- UI は V1 をそのまま移植（刷新は後フェーズ）。
