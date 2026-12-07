# V2 検証結果（フェーズ1）

検証日: 2026-11-06 / 環境: Windows + PHP 8.5.2 (XAMPP) + MySQL (V1 DB 読み取り共用) + Node 26 + headless Edge 156

※ 2026-11-08 以降、DB は V1 と共通化して *_v2 を廃止した。以下の「V2 複製 DB」に関する記述は当時の検証時点のもの。
開発サーバー: http://127.0.0.1:8080 (php -S 127.0.0.1:8080 -t public scripts/dev-router.php)

## 自動テスト（すべて成功）

| テスト | コマンド | 結果 |
|---|---|---|
| PHP lint（backend/public_html/scripts/tests/tools） | php -l | 84ファイル エラー0 |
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
---

## フェーズ1.5 追加検証（2026-11-06 / ユーザー指摘対応）

### 追加した機能
- /detail/{id}: V1同等の「地図」（Leaflet・上り/下りライン・距離表示）、右サイドバー「稼働状況/現地調査更新/予備調査更新/コメント更新」（DB集計のSSR）、「履歴」ボタン、更新履歴ページ /history/{id}（V1 data の SQLite edit.db を読み取り専用で参照し diff 表示）
- /map 局マーカーpopup にナンバリング画像
- 都道府県タイルに 現地調査数/写真数/音声数（camera/image/microphone）を追加
- V1に存在した未実装リンク用の「準備中」ページ10ルート（200）: /analyze, /my, /api-docs, /config-site, /account/benefits, /app/windows, /web/numbering, /discord, /app/ai, /logo/highway
- 資料ページ遷移のフルリロード解消（docs.css を常時読込に変更、data-turbo-track 廃止）
- 設定モーダルのバージョン表記: 「Ver 2.0.0-dev+--MAIN_JS」
- 404/500時のTurboエラーレンダリングによるCSSちらつき（一瞬モーダル）を解消（非2xxはフルロードへフォールバック、prefetch除外付き）

### 検証結果（最終）
| 検証 | 結果 |
|---|---|
| PHP lint（backend/public_html/scripts/tests/tools） | 91ファイル エラー0 |
| ルーター単体テスト | 38/38 OK |
| ビュー 24ケース / 重複id | OK / 0 |
| リポジトリ実DB検証（履歴・集計含む） | 44/44 OK |
| ルート数 | 静的25 / 動的末端3 / 名前付き28（/history と準備中10ルート追加） |
| HTTPスモーク | 12ページ + assets OK（履歴・準備中ページ含む） |
| E2E（Turbo/先読み/View Transitions/マップ/検索/詳細地図/履歴/準備中/設定バージョン/404フォールバック/ダーク/モバイル） | 62/62 OK |
| PHP warning/notice（HTTPリクエスト由来） | 0件（ログローテート後に確認） |

### 確認URL例
- http://127.0.0.1:8080/detail/E14-市川 （地図・サイドバー・履歴ボタン）
- http://127.0.0.1:8080/history/E14-市川 （更新履歴のdiff）
- http://127.0.0.1:8080/api-docs （準備中ページ・HTML 200）
- http://127.0.0.1:8080/search （都道府県タイルの5統計と資料のTurbo遷移）
---

## フェーズ1.6 追加検証（2026-11-06 / ユーザー指摘 第2弾）

### 追加・修正
- /detail 基本情報のV1同等化: 世代（上り/下り・標識/電光掲示板、88/89=路側情報板）、施設更新年（廃止/統合でラベル切替）を追加。最終更新日はテーブル行を廃止し、本データバッジ横に「アイコン + YYYY/MM/DD HH:II:SS」バッジで表示。
- 地図: /map と /detail の両方にベースマップ切替（OpenStreetMap / 地理院地図 / 地理院航空写真 / Google マップ / Google 航空写真）を追加。
- /map 局モーダル: 管制ロゴ（NEXCO東日本/中日本/西日本）を追加。
- 相互リンクの画像: dev-router が URL エンコードされた日本語ファイル名をデコードしていなかったため404。rawurldecode を追加し 12/12 表示OK。
- 検索:
  - 放送局/ユーザータブを機能化（type=station|user）。ユーザー検索結果をSSR（Turbo Frame）で表示し、/user/{user_id} は準備中ページ(200)。
  - 絞り込みボタンをV1同様のモーダル化（ステータス6種・管理会社20種・AND/OR）。適用で status[]/operator[]/logic を検索フォームに保持し Frame 再検索。
  - 検索結果の局・ユーザーリンクに data-turbo-frame="_top" を付与し、Frame内クリックで「Content missing」になる問題を解消。
- ページネーション/絞り込み保持（q,pref,page,mode,type,status,operator,logic）。

### 最終検証結果
| 検証 | 結果 |
|---|---|
| PHP lint | 91ファイル エラー0 |
| ルーター / ビュー / リポジトリ | 38/38、26/26、53/53 OK |
| HTTPスモーク | 12ページ + assets OK |
| E2E（追加項目含む全78チェック） | **78/78 OK** |
| ルート数 | 静的25 / 動的末端4 / 名前付き29（/history, /user, 準備中10ルート追加） |
| PHP warning/notice（HTTP由来） | 0件 |
| ルーティング性能 | 旧方式比 6.65x（未マッチURL 88x） |

### 追加スクリーンショット
- docs/screenshots/v2/v2-detail.png（世代行・更新バッジ・施設更新年・地図・サイドバー）
- docs/screenshots/v2/v2-link.png（相互リンク画像）
- docs/screenshots/v2/v2-search-filter.png（ユーザー検索タブ）
---

## フェーズ1.7 追加検証（2026-11-07 / /detail 現地調査の指摘対応）

### 修正
- 現地調査の日付タブが動かない: frontend に V1 同等のタブ切替（.survey-tab → #survey-{date} の active 切替、turbo:load 再バインド）を実装。
- ユーザーリンクがない: 現地調査・更新履歴のユーザーを /user/{user_id} へのリンク + アバター画像表示に。アバターAPI GET /api/act/img?id=...（V1 Api/Act/Img.php 準拠・外部通信なし。頭文字SVG/非公開「?」/アップロードAVIF配信）を新設。
- 画像URLがエンコードされて見れない: 現地調査の画像・音声URLに img_cdn_url を二重適用していたため https%3A%2F%2F... になっていた。絶対URLはそのまま、相対ファイル名のみ img_cdn_url で解決するよう修正。

### 最終検証結果
| 検証 | 結果 |
|---|---|
| PHP lint | 93ファイル エラー0 |
| ルーター / ビュー / リポジトリ | 38/38、26/26、57/57 OK |
| HTTPスモーク | 12ページ + assets OK |
| E2E（全85チェック） | **85/85 OK** |
| ルート数 | 静的26 / 動的末端4 / 名前付き30（/api/act/img 追加） |
| PHP warning/notice（HTTP由来） | 0件 |

- 現地調査: 日付タブ切替、ユーザーリンク（/user/yu-）、アバター画像（/api/act/img?id=yu- 200 image/svg+xml）、画像URL 3件が https://img.highwayradio.f5.si/{uuid}/... で非エンコード配信を確認。
- 更新履歴: ユーザーリンク+アバター表示。
---

## フェーズ1.8 追加検証（2026-11-07 / 周辺の局）

- /detail に「周辺の局」セクションを追加（V1同等）。
  - 計算: 全70局の上り/下りライン始点・終点の中点までの距離（haversine）を算出し、近い順に最大4件。現在表示中の局は除外。座標が無い局は対象外。
  - 表示: 局名 / ナンバリング画像 + 道路名 / 距離（例: 菅野局 東京外環自動車道 距離: 2.89 km）。0件時は「周辺に局はありません。」。
- E2E: 周辺の局 4件・リンク・距離表示・現在局の除外を確認（87/87 OK）。
- HTTPスモーク: 13ページ + assets OK（周辺の局マーカー追加）。
- PHP warning/notice: 0件。
---

## フェーズ1.9 追加検証（2026-11-07 / 地図移動データ）

- 設定メニュー: 「地図移動データの削除」ボタン、確認モーダル、削除後の localStorage クリアを確認。
- /map: 地図ドラッグ後に localStorage "saveLatLng"（{latlng:{lat,lng},z}）が保存されることを確認。
- 保存済みデータ（東京中心 z11）を入れて再読み込みすると z11 タイルで復元されることを確認（fitBounds 上書きなし）。
- URLハッシュ（#lat&lng&z）からの復元・ハッシュ無し時の既定表示も確認。
- E2E: **91/91 OK**、PHP warning/notice 0。
- スクリーンショット: docs/screenshots/v2/v2-settings.png（設定メニュー）

---

## フェーズ1.10 追加検証（2026-11-07 / 残りページのV2移行）

### 移行結果
- 静的ページ13本（/analyze系3, /my, /config-site, /api-docs, /account/benefits, /app/windows, /discord, /logo, /logo/highway, /beta, /web/numbering）をV1本文から移行。
- 動的ページ: /user/{user_id}（プロフィール・貢献度グラフ・現地調査ソート）、/gps/{id}（GPS記録詳細）。
- API: GET /api/web/numbering（AVIF/SVGを返却。R1/R16/r13-111のSVG描画を確認）。
- 準備中維持: /app/ai, /app/mobile, /account系（認証・外部AI・PWAはフェーズ2）。

### 最終検証結果
| 検証 | 結果 |
|---|---|
| PHP lint | 120ファイル エラー0 |
| ルーター / ビュー / リポジトリ | 38/38、35/35、70/70 OK |
| HTTPスモーク | 25ページ + assets OK |
| E2E（全106チェック、新規ページ16・ユーザー・APIドキュメント・ナンバリング・GPS404含む） | **106/106 OK** |
| ルート数 | 静的37 / 動的末端5 / 名前付き42 |
| PHP warning/notice | 0件 |

- ナンバリング: E1/C2（avif）、R16/r13-111（svg, naturalWidth=455/405）を確認。
- /api-docs: 22セクション、サイドバー切替・hash（#/api-map）動作。
- /user/yu-: h1二重なし、84pt・管理者・貢献度7件グラフ・現地調査2件・ソートバー。
- /user/nakui: 非公開メッセージ。

### スクリーンショット
- docs/screenshots/v2/v2-user.png（プロフィール）
- docs/screenshots/v2/v2-api-docs.png（APIドキュメント）
- docs/screenshots/v2/v2-web-numbering.png（ナンバリングジェネレーター）

---

## フェーズ2 検証（/account/* と /app/mobile のV2移行）

### 最終検証結果
| 検証 | 結果 |
|---|---|
| PHP lint（vendor除く backend/src, resources, scripts, tests, tools） | 190ファイル エラー0 |
| ルーター / ビュー / リポジトリ | 38/38、35/35、70/70 OK |
| HTTPスモーク | 27ページ + assets OK |
| E2E（既存機能 + アカウント・モバイル、全116チェック） | **116/116 OK** |
| アカウントE2E（実フォームログイン→/account→/account/info→ログアウト） | **23/23 OK** |
| モバイルPWA検証（Edge/モバイルビューポート、SW/オフライン含む） | **ALL OK（29項目）** |
| レガシーAPI HTTPテスト（login→session→info→logout等） | **21/21 OK** |
| ルート数 | 静的31 / 動的末端5 / 名前付き36 |
| PHP warning/notice（アプリ実行時） | 0件 |

- /account: 未ログイン時302→/account/login、保護ページ302、verify=400、basic-auth=401+WWW-Authenticate。
- ログイン（test-account）→ /account 200、/account/info 200、ログアウト→ログイン画面。
- 管理パネル role=4 検証: 管理11ページ 200（role=0へ復元済み）。
- /app/mobile/: manifest/SW/icons/app.js 200、/api/mobile/list 70局、version/notices/passes/push/status/info/detail 200、要認証401。
- /app/ai はV1廃止のため削除（ホームのタイルはPWAに置換）。
- V1 DB（highwayradio_act の yu- 等）は未変更。書き込みは highwayradio_*_v2 と V2/data のみ。

### スクリーンショット
- docs/screenshots/v2/v2-account-login.png（ログイン）
- docs/screenshots/v2/v2-account.png（ダッシュボード）
- docs/screenshots/v2/v2-account-info.png（ユーザー情報）

### 追加改善の検証（2026-11-07）
- アカウントメニュー: ゲスト表示（401→ログイン/新規登録）、ログイン後表示（アバター・名前・利用者・0pt・利用中、/account・/account/info・ログアウト）、ログアウト後ゲスト復帰。コンソールエラー0。
- Turnstile: /account/login・/account/signup でテストsitekeyウィジェット表示（成功表示・トークン生成 XXXX.DUMMY.TOKEN.XXXX）、実ログイン POST /api/act/login 200 → /account 遷移。
- Composer: backend/composer.json + composer.lock。PHPMailer / OTPHP / WebAuthn / QR の class_exists 確認。Legacy/Router/Api/Vendor 削除済み。
- パスキー: http://localhost:8080 で login → /account/info/security → パスキー作成（仮想認証器）→ createArgs/processCreate/list すべて200、「Windows Hello」が一覧に表示。127.0.0.1では案内メッセージ。
- アカウントE2E: 23/23、既存E2E: 116/116、モバイル: ALL OK（前回計測から変更なし）。

---

## フェーズ2 修正検証（2026-11-07 / アカウント・お知らせの指摘対応）

### 修正内容
- /api/notice を V1 から移植（一覧・詳細・for 切替）。/account/notice と Top お知らせカードが動作。
- /api/act/img に Gravatar 連携（24時間マーカーキャッシュ、302 リダイレクト、未登録は従来の頭文字 SVG）。
- frontend/src/main.js に未移植だった V1 機能を Turbo 対応で移植:
  - 通知一覧（#notificationList）・お気に入り一覧（#favTiles）
  - お知らせ一覧/詳細（.notice-display）・Top お知らせカードのモーダル
  - 現地調査の地図（#survey-map。/api/survey/map、局マーカーpopupに新規調査・編集の導線）
  - 予備調査の局ポップアップの「編集」ボタン（#map[data-detail-url] があるページのみ）

### 検証結果
| 検証 | 結果 |
|---|---|
| 受入スクリプト（tools/verify/verify-fixes.mjs：指摘7件 + 主要ページ回帰） | **38/38 OK** |
| 既存 E2E（tools/verify/check.mjs、Turbo/先読み/View Transitions/マップ/検索/詳細/アカウント/モバイル） | **116/116 OK** |
| アカウント E2E（tests/account/account-e2e.mjs） | **23/23 OK** |
| HTTP スモーク（scripts/smoke.ps1） | **27ページ + assets OK** |
| PHP lint（vendor/node_modules 除く） | **201ファイル エラー0** |
| ルーター単体テスト（php tests/run.php） | **38/38 OK** |
| ルートキャッシュ | 静的31 / 動的末端5 / 名前付き36 |
| PHP warning/notice（storage/logs） | 新規 0 件 |

### 確認内容
- /account/survey: #survey-map に Leaflet 地図・局マーカー50件。marker popup に「新規調査」（/account/survey/add?map=...）。
- /account/survey/add?map=...: 作成フォーム（撮影日・画像・YouTube・音声・メモ）。/account/survey/edit?id=...&map=...: 編集フォーム + 削除ボタン + 既存データ表示（/api/detail）。
- /account/check: 局ポップアップに「詳細を見る」+「編集」（/account/check/edit?id=...）。/account/check/add・edit はラインエディター地図 + 都道府県48 option が動作。
- /account/info/notifications: 「通知はまだありません。」/お気に入り: 「まだお気に入りはありません。」（「読み込み中...」が解消）。
- /account/notice: お知らせ2件を一覧表示 → 詳細 → 一覧へ戻る（Turbo 遷移でも動作）。
- Top お知らせカード 2件: クリックでモーダルにタイトル・種類・更新日時・本文を表示。
- アバター: /api/act/img?id=yu- → 302 https://www.gravatar.com/avatar/...、未登録（test-account）→ 200 image/svg+xml。
- Turbo 遷移（/account→各ページ、popup→編集、ブラウザ戻る）で地図・一覧が再初期化されることを確認。JS ページエラーなし。
- V1 ディレクトリ・V1 DB/data は未変更（書き込みは highwayradio_*_v2 と V2/data のみ）。

### 更新履歴のタブ修正（2026-11-07 / 追加指摘）

- /history/{id} の左タブ（.history-tabs）が消えて一覧表示になっていた問題を修正。
  - ビューを V1 と同じ 2 カラム（左タブ + 右 diff）に戻し、内容は最初の1件だけ表示。
  - main.js に initHistoryTabs() を追加（タブクリックで #history-{id} を切り替え、Turbo 遷移でも再バインド）。
- 検証: 左タブ 320px 表示 / 2カラム / 表示内容1件 / タブ切替 OK（デスクトップ・390px モバイル）。
- tools/verify/verify-fixes.mjs: **44/44 OK**（/history の4チェック追加）、既存 E2E: **116/116 OK**、HTTP スモーク 27ページ OK、PHP lint 201ファイル エラー0。

---

## フェーズ3 追加検証（2026-11-08 / Legacy 完全移行）

`backend/src/Legacy` と LegacyBridge フォールバックを撤去し、`/account/*` と `/api/*` を V2 実装へ移行した後の最終検証。

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint | php -l（backend/public_html/scripts/tests/tools、vendor除く） | 520ファイル エラー0 |
| ルーター単体テスト | php tests/run.php | 38 / 38 OK |
| リポジトリ実DB検証 | php tests/pages/verify-repositories.php | 70 / 70 OK |
| ルートキャッシュ | php backend/bin/route-cache.php | 静的131 / 動的末端9 / 名前付き147 / ソース90 |
| アカウントHTTPプローブ | pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080 | 48 ok / 0 ng（-Admin で 57 ok / 0 ng） |
| 管理画面HTTPプローブ | pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080 -Admin | 57 ok / 0 ng |
| API回帰（V1互換） | php tests/pages/verify-api.php http://127.0.0.1:8080 | 21 / 21 OK |
| HTTPスモーク | pwsh scripts/smoke.ps1 | 27ページ + assets OK |
| V2 E2E | node tools/verify/check.mjs | 116 / 116 OK |
| 修正回帰E2E | node tools/verify/verify-fixes.mjs | 44 / 44 OK |
| アカウントE2E | HWR_BASE=http://127.0.0.1:8080 node tests/account/account-e2e.mjs | 23 / 23 OK |
| モバイル/PWA | node tools/verify/verify-mobile.mjs | ALL OK（29項目） |

### 移行で確認した互換性
- /account/* 23ページ・/api/* 45本を移行。V1 と同一の URL・HTTPメソッド（documented）・status・JSONキー/code・主要DOMを各担当が比較。
- 未登録 API は V1 互換の JSON 404（`{"status":false,"code":404}`）。
- TOTP 未認証 API は 401 `{"status":false,"code":-1}` に統一（V1 の 302 箇所あり）。
- V2 複製 DB の外部キーを V1 DB から *_v2 へ貼り替え（scripts/fix-v2-foreign-keys.php）。GPS・お知らせ保存が V2 ユーザーで可能になった。
- データ整合: map=70 / detail=2 / notice=3 / status(all=70,check=1,survey=2) を V1 と比較確認。

---

## 追加検証（2026-11-23 / 画像・音声キャッシュとキャッシュ管理）

- `public_html/sw.js` を追加。局サムネイル・現地調査の画像/音声をランタイムキャッシュ（cache-first）。
  - 対象: 同一オリジンの画像・音声と、`img.highwayradio.f5.si` / `highwayradio.cloudfree.jp` の画像・音声。
  - 対象外: HTML、`/api/*`、`/app/mobile/*`（専用SWが担当）、地図タイルなど外部画像。最大300件・1ファイル50MB。
  - 音声は Range 付きリクエストでも全体を取得して保存する（206 Partial Content は Cache API に保存できないため）。
- 設定メニューに黄色の「キャッシュ管理」ボタンを「地図移動データの削除」の上に追加。
  - モーダルでキャッシュ一覧（件数・合計サイズ）を表示し、各ファイルのプレビュー（画像/音声）・個別削除、「すべて削除」（確認付き）・再読み込みができる。
  - 一覧・削除は Service Worker のメッセージ API（CACHE_LIST / CACHE_DELETE / CACHE_CLEAR）で行う。
- 検証（Edge / Playwright、127.0.0.1:8081）:
  - SW 登録（scope `/`）・画像キャッシュ保存・一覧表示・プレビュー・個別削除・全削除 = ALL OK。
  - 地図タイルがキャッシュされないこと、`/app/mobile/` は専用 SW が制御することを確認。
  - `php backend/bin/route-cache.php` 成功、`/` `/map` `/search` `/about-site` 200。
  - `node --check public_html/sw.js` OK、フロント `npm run build` OK。
- スクリーンショット: docs/screenshots/v2/v2-settings-cache.png、docs/screenshots/v2/v2-cache-manager.png


---

## 追加検証（2026-11-28 / ユーザープロフィール刷新）

`/user/{user_id}` を2カラム（左プロフィールカード / 右タブ+並び替え）に刷新し、フォロー機能・
プロフィールリンク（最大5件）・予備調査タブ・貢献度/報告モーダルを追加した。詳細仕様は
[docs/USER-PAGE-SPEC.md](USER-PAGE-SPEC.md)。

- 追加 API: `GET /api/user/activity`（現地調査/予備調査の一覧 HTML + 並び替え）、
  `POST /api/user/follow`（フォロー/解除）、`POST /api/report/user`（V1 のユーザー報告 API を移植）。
- 追加テーブル（act DB・遅延生成）: `user_follow`（フォロー関係）、`profile_link`（プロフィール専用リンク・最大5件）。
- 予備調査は各局の `data/detail/{mapId}/edit.db` から集計。全 edit.db の (path, mtime, size) 署名付きで
  `data/internal/check_history/{userId}.json` に集計値のみキャッシュする（局情報は毎回 map DB から解決）。
- プロフィール編集（`/account/info/edit`）にリンク最大5件の入力 UI を追加し、`POST /api/act/edit` の
  `links` 配列で全置換保存する（未送信の旧クライアントはリンクを変更しない）。

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint（変更/新規 33ファイル） | git status の .php を php -l | エラー0 |
| ルーター単体テスト | php tests/run.php | 38 / 38 OK |
| ルートキャッシュ | php backend/bin/route-cache.php | 静的140 / 動的末端10 / 名前付き159 / キャッシュ110.8KB |
| ビューレンダリング | php tests/views/render.php | 42ケース中 user 系は全合格（[home-member] 3件は既存の未コミット変更由来で今回対象外） |
| ユーザーページ HTTP 検証 | pwsh tests/pages/verify-user-page.ps1 -BaseUrl http://127.0.0.1:8080 | 59 / 59 OK |
| ユーザーページ E2E | cd tools/verify; node user-page.mjs | 39 / 39 OK（タブ/ソート/モーダル/フォロー/リンク/ダーク/モバイル/コンソールエラーなし） |

- HTTP 検証の内容: 未ログイン時のレイアウト・SSR 一覧・follow/report 非表示、API の 200/400 code1/403 code3/404 code2、
  ログイン後の follow→+1→unfollow→復元・自己フォロー code3、報告ファイル生成と削除・自己報告 code4、
  プロフィール編集のリンク2件保存→プロフィール表示→6件で code10→クリア。
- E2E の内容: 2カラム（320px + 1fr）、予備調査タブ切替で `/api/user/activity?type=check` 取得、
  並び替え変更でページ遷移せず API 更新、貢献度モーダル（グラフ全体表示）、報告モーダル（理由/詳細）、
  フォロー中の表示切替、プロフィール編集のリンク行、ダークモード、390px 1カラム・横スクロールなし。
- 後片付け: 検証で作成した user_follow / profile_link / report_user ファイル / test-account のプロフィールは元に戻した。
- スクリーンショット: docs/screenshots/v2/v2-user-profile-desktop.png（PC）、v2-user-profile-check-tab.png、
  v2-user-profile-contribution-modal.png、v2-user-profile-report-modal.png、v2-user-profile-following.png、
  v2-user-profile-links.png、v2-user-profile-edit-links.png、v2-user-profile-dark.png、v2-user-profile-mobile.png。


---

## 追加検証（2026-11-28 第2次 / 公開設定拡張・フォロー一覧・フォロー通知・通知ポップアップ）

- プロフィール公開設定に「予備調査の記録」（bit16）と「フォロー・フォロワー」（bit32）を追加。
  「プロフィール全体」保存時は flags=63（V1 互換の `&14` 判定は維持）。
- `GET /api/user/follows` を追加し、プロフィールのフォロワー数・フォロー数をクリックするとモーダルで一覧表示。
- 新規フォロー時に対象ユーザーへ type=follow の通知を作成（再フォローでは重複しない）。
- ヘッダーに通知ベルを常設し、アカウント/設定と同じポップオーバーで通知一覧・既読・通知設定リンクを表示。
  `/account/info/notifications` ページは廃止（404）、`/account/notifications` は `/account` へ 302。
- 検証結果:

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint | git status の変更/新規 .php | 44ファイル エラー0 |
| ルーター単体テスト | php tests/run.php | 38 / 38 OK |
| ルートキャッシュ | php backend/bin/route-cache.php | 静的140 / 動的末端10 / 名前付き159・最新 |
| リポジトリ実DB | php tests/pages/verify-repositories.php | 70 / 70 OK |
| API回帰 | php tests/pages/verify-api.php http://127.0.0.1:8080 | 21 / 21 OK |
| ユーザーページ HTTP | pwsh tests/pages/verify-user-page.ps1 -BaseUrl http://127.0.0.1:8080 | 91 / 91 OK |
| ユーザーページ E2E | cd tools/verify; node user-page.mjs | 42 / 42 OK（フォロワーモーダル含む） |
| 通知ポップオーバー E2E | node tools/verify/verify-fixes.mjs | 通知関連は OK。既存2項目（Top お知らせカード/アカウントメニュー旧モーダル前提）は今回対象外の既存失敗 |
| アカウント HTTP プローブ | pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080 | 51 ok / 0 ng |
| ビューレンダリング | php tests/views/render.php | 48ケース・home-member 3件のみ既存NG（ユーザー/公開設定/通知設定は合格） |

- 確認内容:
  - 公開設定 32 → ページ「フォロワー 非公開」・一覧ボタン非表示・follows API 403 code4。
  - 公開設定 16 → activity type=check のみ hidden、survey は通常。公開設定 4 → survey のみ hidden。
  - 公開設定 63 → ページ全体非公開・activity/follows API 403 code3（V1 互換）。
  - follow 通知: 新規フォローで1件、再フォローでは増えない（DB 件数で確認）。通知設定に follow（既定ON）。
  - フォロワー一覧モーダル: 件数クリック→API→一覧（合計件数・@ID・プロフィールリンク、非公開ユーザーは伏せ字）。
  - 通知ポップオーバー: ヘッダーベル常設（未ログインはログイン案内）、一覧・未読・すべて既読・通知設定リンク、未読バッジ。
  - 通知ページ廃止: /account/info/notifications=404、/account/notifications=302→/account、account サイドバー/ホームから通知リンク削除。
- 検証後の後片付け: テストで作成した follow 通知 / user_follow（test-account→yu-）/ 公開設定フラグを復元。既存データ（yu-→Windows7_PC のフォロー）は変更していない。
- スクリーンショット: docs/screenshots/v2/v2-notification-popover.png、v2-profile-visibility.png、v2-notification-settings.png、v2-user-profile-followers-modal.png。


### 追補（2026-11-28 / 通知ベルの表示条件変更）

- 仕様変更により、ヘッダーの通知ベルは**アカウントログイン中のみ常時表示**する（未ログインでは非表示）。
  data-logged-in はログイン中のみ "1" で出力。通知ポップオーバーの未ログイン案内は
  セッション切れ・TOTP 未認証時のフォールバックとして残す。
- 確認: 未ログインの GET / に `data-btn="notificationMenu"` が含まれないこと、test-account ログイン後の
  GET / には含まれることを HTTP で確認。`tests/account/probe-http.ps1` の未ログイン側チェックを
  「ベル非表示」に更新（ログイン後はベル表示のまま）。

---

## 追加検証（2026-11-28 第3次 / プロフィールリンクの rel="me" 本人確認・編集画面の削除ボタン修正）

- `/account/info/edit` のリンク削除ボタンが保存後に「変更」ボタンへ置き換わるバグを修正。
  保存処理が `form.querySelector("button")` で先頭の削除ボタンを取得していたのが原因で、
  送信ボタンに `data-edit-submit` を付与して対象を限定した。削除ボタンは `btn outline red icon-only`（赤 outline）に変更。
- プロフィールリンクの Mastodon 等の `rel="me"` 本人確認に対応:
  - 公開プロフィールのリンクに `rel="me noopener noreferrer"` を付与。
  - 保存時にリンク先を取得してプロフィール URL への rel="me" バックリンクを確認し、
    act DB の `profile_link_verify` にキャッシュ（TTL 24時間・通信エラーは1時間後に再試行・1保存あたり最大4秒）。
  - 本人確認済みリンクには公開プロフィール（`user-link-verified`）と編集画面（`data-link-verified`）に緑のチェックを表示。
  - SSRF 対策: http/https のみ・ポート80/443のみ・private/reserved IP 拒否（DNS 解決後 IP を CURLOPT_RESOLVE で固定）・
    リダイレクト最大3回・512KiB 上限・タイムアウト。`$allowPrivate` はテスト専用（本番コードからは渡さない）。
- 検証結果:

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint | 変更/新規 .php（ProfileLinkVerifier / views / Controller / Repository / テスト） | エラー0 |
| ルーター単体テスト | php tests/run.php | 38 / 38 OK |
| ルートキャッシュ | php backend/bin/route-cache.php | 静的140 / 動的末端10 / 名前付き159 |
| リポジトリ実DB | php tests/pages/verify-repositories.php | 70 / 70 OK |
| API回帰 | php tests/pages/verify-api.php http://127.0.0.1:8080 | 21 / 21 OK |
| rel="me" 検証ロジック | php tests/pages/verify-profile-link-verifier.php | 18 / 18 OK（backlink 判定・SSRF 拒否・ローカル HTTP 取得/302） |
| ユーザーページ HTTP | pwsh tests/pages/verify-user-page.ps1 -BaseUrl http://127.0.0.1:8080 | 98 / 98 OK |
| ユーザーページ E2E | cd tools/verify; node user-page.mjs | 50 / 50 OK |
| アカウント HTTP プローブ | pwsh tests/account/probe-http.ps1 -BaseUrl http://127.0.0.1:8080 | 51 ok / 0 ng |
| ビューレンダリング | php tests/views/render.php | 48ケース・home-member 3件のみ既存NG |
| フロントビルド | cd frontend; npm run build | 成功（style/dark/app） |
| JS minify | pwsh scripts/js-file-minify.ps1 | 11ファイル成功 |

- 確認内容:
  - 保存 API が `links:[{url,verified}]` を返し、example.com/example.org は verified=false になること。
  - 編集画面に赤 outline の削除ボタン・`data-edit-submit`・`data-link-verified` が出力されること。
  - 保存後にリンク行の削除ボタンが残り、「変更」へ置き換わらないこと（E2E 回帰）。
  - 公開プロフィールのリンクに `rel="me"` が付くこと。
  - 検証キャッシュ投入時に公開プロフィール・編集画面へ本人確認バッジが表示されること。
  - ローカル HTTP サーバーによる rel="me" バックリンク検出（200/302/404・相対 href）と SSRF 拒否。
- スクリーンショット: docs/screenshots/v2/v2-user-profile-edit-links.png（赤 outline 削除ボタン・リンク注記）を更新。
- 後片付け: test-account のプロフィールリンク・本人確認キャッシュ・公開設定・フォロー通知は検証前の状態に戻した。

---

## 追加機能（2026-11-29 / 管理パネル: 情報板カスタマイズ）

- 管理パネルに「情報板カスタマイズ」を追加（`/account/admin/info-panel`、role>=3）。
  - トップページ「情報板」4枚分の本文（1行目・2行目）を追加・編集・削除・上下移動できる。
  - アイコン（`data/img/info/*.svg`）、前景画像（C2-info-2 / C2-info-3）、1行目/2行目の中央寄せ、パネル見出しを編集できる。
  - パネル内のエントリ一覧は PC（900px以上）で2列（3件目以降は次の行）、スマホは1列。
    エントリ内の入力欄は 1400px 以上で2列（`frontend/src/styles/style.css` の `.info-panel-admin-rows` / `.info-panel-admin-row`）。
  - `[color=red]...[/color]` などの色タグは入力中プレビューで確認できる。
- 保存は `POST /api/admin/info-panel`。本文は V1 互換の `data/internal/info_panel_1〜4.csv` に、
  見出しは `data/internal/info_panel_config.json` に保存する（`/api/info-panel` のレスポンス形式は変更なし）。
- 保存時の競合検出: 画面表示時のファイルハッシュと保存時のハッシュを比較し、他の管理者が先に更新していた場合は
  HTTP 409（`code=conflict`）を返して上書きを防ぐ。行数上限30件・見出し40文字・各行200文字・
  アイコン/前景画像の値もサーバー側で検証する。
- 検証結果:

| 検証 | コマンド | 結果 |
|---|---|---|
| PHP lint | 変更/新規 .php | エラー0 |
| ルーター単体テスト | php tests/run.php | 38 / 38 OK |
| ルートキャッシュ | php backend/bin/route-cache.php --check | 最新（静的142 / 動的末端10 / 名前付き162） |
| 情報板リポジトリ | php tests/pages/verify-info-panel.php | 19 / 19 OK（CSV往復・JSON・競合・不正値） |
| ビューレンダリング | php tests/views/render.php | 新規2ケース OK。home-member 4件は既存NG（今回の変更外） |
| 管理画面 HTTP | 開発サーバー + test-account(role4) | 200・管理パネル導線あり |
| 保存 API | 同上 | 200（無変更保存）/ 409（競合）/ 422（不正値） |
| ブラウザ E2E | Playwright (Edge) | 13 / 13 OK（描画・追加・プレビュー・並べ替え・削除・保存・トップ反映・Turbo遷移・ダーク・モバイル） |
| レスポンシブ配置 | Playwright (1920/1400/1024/900/899/390) | エントリ2列（900px以上）/ 入力欄2列（1400px以上）/ 390px=1列 |
| フロントビルド | cd frontend; npm run build | 成功（style.css にグリッド規則を追加） |
| JS minify | pwsh scripts/js-file-minify.ps1 | 成功（info-panel-admin.js 追加） |

- スクリーンショット: `docs/screenshots/v2/v2-admin-info-panel.png`、`v2-admin-info-panel-entries.png`、`v2-admin-info-panel-mobile.png`。
- 後片付け: 検証用 test-account は削除。情報板 CSV は改行コード・末尾改行のみ正規化（内容は不変）。

## 2026-11-29 メンテナンス / サイトロック実装 + highwayradio.f5.si 本番反映

- V1 index.php と同じ判定を App::run() に追加（data/internal/.maintenance / .lock）。
  - 一般ユーザー: ロック = 503・本文なし / メンテナンス = 503 + Retry-After: 3600 + 案内文。
  - ログイン中の role >= 2 は通常表示（layout/app.php に注意書きを表示）。
  - /api/*・/sitemap.xml・/map.xml は V1 と同様に常に応答する。
- 本番: /home/highwayradio/highwayradio.f5.si（docroot = public_html）へ配置。
  .env は APP_ENV=production、DB は共用の highwayradio_hwr、DATA_DIR は同ディレクトリの data。
- 検証結果:

| 検証 | 結果 |
|---|---|
| PHP lint（App.php / layout/app.php） | エラー0 |
| 開発サーバー: メンテナンス | 一般 503 + Retry-After: 3600 + 案内文 / API・sitemap 200 |
| 開発サーバー: ロック | 一般 503・本文0 / API 200 |
| 開発サーバー: role4 セッション | メンテナンス・ロックとも 200 + 注意書き / 管理モード画面 200 |
| 切替 API | POST /api/admin/mode で lock / maintenance の ON/OFF とファイル生成・削除を確認 |
| ルーター単体テスト | php tests/run.php 38 / 38 OK |
| 本番（オリジン直） | メンテナンス 503 + Retry-After、ロック 503・本文0、API 200 |
| 本番（Cloudflare 経由） | メンテナンス 503 + Retry-After、ロック 503・本文0、通常 200 |

- 本番で発生した問題と対応:
  - 5xx 時にトップ / だけ旧 XSERVER 初期ページが 200 で返った。原因は Xアクセラレータ（静的キャッシュ）の
    stale 返却（proxy_cache_use_stale http_503）。Cloudflare の Purge や「サーバーキャッシュ設定」（別機能）では
    消えず、サーバーパネル → 高速化 → Xアクセラレータ を OFF にして解消した。
    OFF に伴い public_html/.htaccess はパネルが書き換える（Ngx_Cache_StaticMode が消え、
    末尾に SetEnvIf Request_URI ".*" Ngx_Cache_NoCacheMode が付く）。
  - Cloudflare Turnstile は highwayradio.f5.si をウィジェットに追加して error 110200 を解消
    （ログイン画面でウィジェット描画を確認）。
  - 追記: プロフィール編集・退会・パスワードリセット・本人確認（challenge）で Turnstile が表示されない不具合を修正。
    原因は layout/app.php が Turnstile API と account-auth.js を /account/login・/account/signup でしか
    読み込んでいなかったこと。本文に cf-turnstile を含むページでは account-auth.js を読み込むように変更した。
    （本番は Turnstile 必須のため、編集・退会・リセット・本人確認が失敗していた）
    検証: ローカル role4 セッションで edit / leave / reset-password / challenge の描画と hidden input 生成、
    本番 /account/reset-password で account-auth.js の読み込みと描画を確認。
  - 追記: 局ページ（/detail/{id}）で Turbo ナビゲーション後に音声が再生できない不具合を修正。
    原因: Turbo が新しい body を解析する段階で <audio src> の読み込みが始まり、live document へ
    挿入される前に Chromium の URL safety check で失敗する（error code 4 / クロスオリジン音声）。
    リロードで直るのは、その時点では要素が live document で読み込まれるため。
    対応: 現地調査の音声を preload="none" にして解析中の読み込みを止め、detail.js の turbo:load で
    失敗した audio/video の src を再設定するフォールバックを追加。
    検証: Playwright (Edge) で /map → Turbo 遷移 → 局ページの音声が readyState 4 で再生OK、
    コンソールの 400 も解消。フルロードもOK。

## 2026-11-30 ユーザー検索タイルのアバター・ポイント・ロール表示

- 現象: 検索のユーザータブで、どのユーザーもアバターが no-image.avif 固定で、ポイント/ロールが未表示。
- 原因: components/search-results.php がユーザータイルを仮実装で描画しており、画像を img_url('no-image.avif')
  に固定し、role/point を一切出力していなかった。SearchController の user 用 resultsShape も
  id/user_id/name/description/url しか組み立てていなかった。
- 修正:
  - UserRepository::search が role / point も取得（name / user_id / description の部分一致）。
    V1 と同じく status -3/-2/-4 とプロフィール全体非公開（visibility & 14 === 14）を除外。
  - SearchController::buildUserResults が avatar_url（/api/act/img）・point・role_label / role_icon・
    hidden_point / hidden_role（visibility bit 1/2）を返すように。
  - search-results.php が V1 と同じタイル（アバター + ロール + pt）を描画。非公開項目は「非公開」。
  - tests/views/render.php・tests/pages/verify-repositories.php・tests/pages/verify-http.ps1 を追従。
- 検証結果:

| 検証 | 結果 |
|---|---|
| PHP lint（3ファイル） | エラー0 |
| ルートキャッシュ | php backend/bin/route-cache.php 成功（静的142 / 動的末端10 / 名前付き162） |
| ビューレンダリング | php tests/views/render.php: ユーザー検索ケース OK（home-member 4件は既存NG） |
| HTTP（開発サーバー 8082） | /search/results?type=user でアバター/ロール/pt 表示・全非公開ユーザー除外を確認 |
| verify-http.ps1 | user search 関連 4項目 OK（全体の既存NG 11件はデータ差分由来） |

## 2026-11-30 利用規約・プライバシーポリシー・更新履歴のコンテンツ読み込みエラー

- 現象: 本番の /terms・/privacy・/version が「コンテンツを読み込めませんでした。」（更新履歴は本文なし）。
- 原因: StaticController は `data/public/website/{terms,privacy,update}.md` を読むが、本番の data/public には
  V1 時代の日本語ファイル名（利用規約.md / プライバシーポリシー.md / バージョン履歴.md）しか無く、
  `website/` ディレクトリが未配備だった。コードではなくデータ（gitignore 対象）の配備漏れ。
- 対応:
  - ローカルの `data/public/website/update.md` が 0 バイトだったため、`data/public/バージョン履歴.md` の内容で復元。
  - 本番へ `data/public/website/{terms,privacy,update}.md` を配置（md5 がローカルと一致することを確認）。
- 検証（本番 https://highwayradio.f5.si）:

| ページ | 結果 |
|---|---|
| /terms | 200・エラー文言なし・h2 17・「適応範囲」「改定日：2026/11/11」を含む |
| /privacy | 200・エラー文言なし・h2 11・「個人情報の収集方法」を含む |
| /version | 200・エラー文言なし・h2 48・「現在は」「1.13.4」「JEXCO」を含む |
