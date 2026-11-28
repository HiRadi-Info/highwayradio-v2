<?php
declare(strict_types=1);

namespace App\Support;

/**
 * APIドキュメント（V1 src/router/ApiDocs.php を移植）。
 * 生成した HTML を pages/api-docs.php で raw_html 表示する。
 */
final class ApiDocs
{
	/**
	 * 各APIのドキュメント定義（JSON）
	 *
	 * key      : 一意のID（URLハッシュ #/key で使用）
	 * method   : GET / POST
	 * path     : エンドポイントパス
	 * name     : 表示名
	 * group    : サイドバーでのグループ名
	 * desc     : 説明（プレーンテキスト）
	 * params   : [name, type, required, desc] の配列
	 * request  : リクエスト例（プレーンテキスト、無い場合は ""）
	 * response : レスポンス例（プレーンテキスト）
	 * auth     : none / session / admin
	 * notes    : 補足（プレーンテキスト、無い場合は ""）
	 */
	private const APIS_JSON = <<<'JSON'
	[
		{
			"key": "api-status",
			"method": "GET",
			"path": "/api/status",
			"name": "サイト統計",
			"group": "データ",
			"desc": "現地調査・確認・画像・音声の登録件数を、data/internal/ 配下のカウントファイルから読み取って返す統計エンドポイント。値は整数にキャストされ、登録のたびに更新StatusCount系関数で加算される。",
			"params": [],
			"request": "GET /api/status",
			"response": "{\n  \"all\": 1234,\n  \"check\": 800,\n  \"img\": 4500,\n  \"survey\": 900\n}",
			"auth": "none",
			"notes": "パラメータ不要の公開API。値はサンプル。"
		},
		{
			"key": "api-latest",
			"method": "GET",
			"path": "/api/latest",
			"name": "最新情報一覧",
			"group": "データ",
			"desc": "最新の現地調査5件（detail テーブルを updated_at 降順）と、最新のマップ更新5件（map テーブルを updated_at 降順）を返す。調査の station はマップ名を LEFT JOIN で取得し、存在しない場合は「不明な局」になる。memo は40文字で切り詰められ「…」が付く。",
			"params": [],
			"request": "GET /api/latest",
			"response": "{\n  \"status\": true,\n  \"survey\": [\n    {\"id\": \"0190abc123\", \"map_id\": 42, \"date\": \"2025-01-10\", \"station\": \"大井松田PA（サンプル）\", \"road_code\": \"E84\", \"memo\": \"本線路肩にて確認…\"}\n  ],\n  \"check\": [\n    {\"id\": 42, \"name\": \"大井松田PA（サンプル）\", \"road_code\": \"E84\", \"road_name\": \"東名高速道路\", \"updated_at\": \"2025-01-10 12:00:00\"}\n  ]\n}",
			"auth": "none",
			"notes": "各リスト最大5件。memo は mb_strimwidth で40字に切り詰め。"
		},
		{
			"key": "api-map",
			"method": "GET",
			"path": "/api/map",
			"name": "放送マップ検索",
			"group": "マップ",
			"desc": "指定座標（緯度・経度）を基準に、近い順に放送局（ハイウェイラジオ局）を最大 limit 件返す。上下線ラインの中央点からの ST_Distance_Sphere で距離を計算し、dist に丸めて返す。road_name・exclude・status・operator による絞り込みが可能。各局に GeoJSON ラインと、detail テーブルに調査があるか（has_detail）を含む。",
			"params": [
				{"name": "lat", "type": "float", "required": true, "desc": "基準点の緯度。例: 35.466"},
				{"name": "lng", "type": "float", "required": true, "desc": "基準点の経度。例: 139.622"},
				{"name": "road_name", "type": "string", "required": false, "desc": "道路名で完全一致絞り込み。例: 東名高速道路"},
				{"name": "limit", "type": "int", "required": false, "desc": "取得件数。デフォルト5、最大60"},
				{"name": "exclude", "type": "string", "required": false, "desc": "除外する局IDをカンマ区切りで指定。例: exclude=10,23"},
				{"name": "status", "type": "string", "required": false, "desc": "放送状態（-2〜3の整数）をカンマ区切りで複数指定。例: status=0,-1"},
				{"name": "operator", "type": "string", "required": false, "desc": "事業者をカンマ区切りで複数指定。例: operator=e-nexco-1,c-nexco-2。other で上記以外を指定可能"}
			],
			"request": "GET /api/map?lat=35.466&lng=139.622&limit=10&status=0,-1",
			"response": "{\n  \"data\": [\n    {\n      \"id\": 42,\n      \"name\": \"大井松田PA（サンプル）\",\n      \"operator\": \"e-nexco-1\",\n      \"road_code\": \"E84\",\n      \"road_name\": \"東名高速道路\",\n      \"pref\": 14,\n      \"move_id\": null,\n      \"status\": 0,\n      \"data_status\": -1,\n      \"kp1\": \"123.4\",\n      \"kp2\": \"125.0\",\n      \"line_up_geojson\": {\"type\": \"LineString\", \"coordinates\": [[139.6, 35.4]]},\n      \"line_down_geojson\": {},\n      \"has_detail\": true,\n      \"dist\": 123.45\n    }\n  ],\n  \"status\": true\n}",
			"auth": "none",
			"notes": "lat/lng が不正なら HTTP 400 で {\"status\":false,\"code\":2}。SQL エラー時は HTTP 400 で {\"status\":false,\"code\":1,\"err\":\"...\"}。status は -2,-1,0,1,2,3 のみ有効で、それ以外は無視される。operator の other は主要事業者以外を NOT IN で抽出。"
		},
		{
			"key": "api-map-area",
			"method": "GET",
			"path": "/api/map/area",
			"name": "エリア別範囲",
			"group": "マップ",
			"desc": "放送マップに塗り分け表示するための、管理会社ごとのエリア（テリトリー）を GeoJSON（MultiPolygon）で返す。対象は NEXCO東日本・NEXCO中日本・NEXCO西日本・阪神高速・名古屋高速・本四路側・福岡高速の7社のみで、それ以外の管理会社は含まない。各社のエリアは、その会社の局（放送範囲のライン）をすべて内包する面で、局から padding（30000m）以内をその会社のエリアとし、外側に余白を付ける。局に囲まれた内側（穴になる部分）は塗りつぶし、局がある範囲を全体としてひとつの面にする。判定は 4000m 間隔のグリッド上で最寄りの局の会社を求め、その輪郭をたどって多角形にするため、エリアどうしの境界は必ず「隣り合う会社の最寄り局どうしの中間」（＝管理会社が変わるところの境目の真ん中）になる。円の凹凸が残らないよう、輪郭は padding の40%を許容誤差として直線的に簡略化する。結果は data/internal/map_area.json にキャッシュし、map テーブルの件数と最終更新が変わったときだけ再計算する。",
			"params": [],
			"request": "GET /api/map/area",
			"response": "{\n  \"status\": true,\n  \"padding\": 30000,\n  \"unit\": \"m\",\n  \"step\": 4000,\n  \"data\": [\n    {\n      \"id\": \"e-nexco\",\n      \"name\": \"NEXCO東日本\",\n      \"color\": \"#2e8b3d\",\n      \"operators\": [\"e-nexco-1\", \"e-nexco-2\", \"e-nexco-3\", \"e-nexco-4\"],\n      \"stations\": 123,\n      \"geojson\": {\"type\": \"MultiPolygon\", \"coordinates\": [[[[139.0, 35.0], [139.1, 35.0], [139.1, 35.1], [139.0, 35.0]]]]}\n    }\n  ]\n}",
			"auth": "none",
			"notes": "パラメータ不要の公開API。色は 緑=#2e8b3d（東日本）/ 橙=#f07f13（中日本）/ 深い青=#12357f（西日本）/ 鮮やかな青=#1f8fff（阪神高速）/ 黄緑=#a6ce39（名古屋高速）/ 紫=#8b3fd6（本四路側）/ 青緑=#12a89d（福岡高速）。外周が反時計回り・穴が時計回り（今回は穴が出ないよう内側を埋める）で、SVGのnonzero塗りで描画する。座標は小数5桁に丸める。DBエラー時は HTTP 400 で {\"status\":false,\"code\":1,\"err\":\"...\"}。"
		},
		{
			"key": "api-detail",
			"method": "GET",
			"path": "/api/detail",
			"name": "局・調査詳細",
			"group": "マップ",
			"desc": "局IDを指定して詳細情報を返す。type=all（デフォルト）は局情報に加えて detail テーブルの調査履歴（details）を含み、type=map は局情報のみ、type=detail は調査レコード（detail）単体を返す。ytbe・img・audio は JSON 文字列として保存されているものが配列にデコードされる。",
			"params": [
				{"name": "id", "type": "string", "required": true, "desc": "局ID（type=detail の場合は調査レコードID）。例: 42"},
				{"name": "type", "type": "string", "required": false, "desc": "all（デフォルト）/ map / detail のいずれか"}
			],
			"request": "GET /api/detail?id=42&type=all",
			"response": "{\n  \"status\": true,\n  \"data\": {\n    \"id\": 42,\n    \"name\": \"大井松田PA（サンプル）\",\n    \"description\": \"...\",\n    \"generation\": 1,\n    \"operator\": \"e-nexco-1\",\n    \"road_code\": \"E84\",\n    \"road_name\": \"東名高速道路\",\n    \"pref\": 14,\n    \"line_up_geojson\": {\"type\": \"LineString\"},\n    \"line_down_geojson\": null,\n    \"kp1\": \"123.4\",\n    \"kp2\": \"125.0\",\n    \"ic1\": \"大井松田IC\",\n    \"ic2\": \"秦野中井IC\",\n    \"cable\": \"\",\n    \"move_id\": null,\n    \"data_status\": -1,\n    \"status\": 0,\n    \"like\": 0,\n    \"updated_at\": \"2025-01-10 12:00:00\",\n    \"updated_at_map\": \"2025-01-10\",\n    \"started_at\": null,\n    \"closed_at\": null,\n    \"details\": [\n      {\"id\": \"0190abc123\", \"user\": \"u_001\", \"date\": \"2025-01-10\", \"ytbe\": [], \"img\": [\"img1.jpg\"], \"audio\": [], \"memo\": \"確認済み\"}\n    ]\n  }\n}",
			"auth": "none",
			"notes": "id 未指定は HTTP 400 {\"status\":false,\"code\":1}。該当なしは HTTP 404 {\"status\":false,\"code\":2}。例外時は HTTP 500 {\"status\":false,\"code\":99}。type=detail では data が {id,map,user,img,audio,date,ytbe,memo} になる。"
		},
		{
			"key": "api-info",
			"method": "GET",
			"path": "/api/info",
			"name": "サイト情報",
			"group": "データ",
			"desc": "サイトのタイトル・説明・バージョン・メンテナンス/ロック状態・管理者情報などを返す。maintenance と lock は data/internal/ 配下のファイル有無で判定される。updated_at はコンテンツの最終更新時刻（ISO8601形式）。feed は常に null。",
			"params": [],
			"request": "GET /api/info",
			"response": "{\n  \"title\": \"ハイウェイラジオ 情報まとめ\",\n  \"description\": \"日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。\",\n  \"version\": \"1.2.3\",\n  \"feed\": null,\n  \"maintenance\": false,\n  \"lock\": false,\n  \"updated_at\": \"2025-01-10T12:00:00+09:00\",\n  \"admin\": {\n    \"name\": \"𛃤ー / yu-\",\n    \"twitter\": \"@hotate_hokudo\",\n    \"mastodon\": \"@sagashi0120\",\n    \"github\": \"sagashi0120\",\n    \"discord\": \"sagashi0120\"\n  }\n}",
			"auth": "none",
			"notes": "version は定数 VERSION の値。maintenance/lock はファイル存在フラグ。"
		},
		{
			"key": "api-info-panel",
			"method": "GET",
			"path": "/api/info-panel",
			"name": "情報パネル",
			"group": "お知らせ",
			"desc": "トップページ等に表示する情報パネルを、data/internal/info_panel_1〜4.csv から読み込んで返す。各CSV行が1エントリで、desc1/desc2 と任意のアイコン（svgファイル名）、前景画像、中央寄せフラグを持つ。天気情報のマージ処理は現在コメントアウトされている。",
			"params": [],
			"request": "GET /api/info-panel",
			"response": "{\n  \"info-1\": [\n    {\"desc1\": \"お知らせ\", \"desc2\": \"システムメンテナンスのお知らせ（サンプル）\", \"icon\": null, \"foreground\": null, \"center1\": false, \"center2\": false}\n  ],\n  \"info-2\": [],\n  \"info-3\": [],\n  \"info-4\": []\n}",
			"auth": "none",
			"notes": "キーは info-1〜info-4 の4つ。CSVは最低2列必要で、両方空の行はスキップ。icon は data/img/info/{name}.svg、foreground は data/img/C2-info-2.svg 等のパスになる。"
		},
		{
			"key": "api-search",
			"method": "GET",
			"path": "/api/search",
			"name": "局検索",
			"group": "検索",
			"desc": "キーワード・状態・事業者で放送局を検索し、1ページ20件で返す。q は空白区切りで複数キーワードに対応し、mode=or で OR 結合になる。キーワードに「pref:」「gen:」「op:」「road:」等のプレフィックスを付けると対応カラムを LIKE 検索できる。完全一致・前方一致の順に並ぶ優先順位付けあり。",
			"params": [
				{"name": "q", "type": "string", "required": false, "desc": "検索キーワード。空白区切りで複数指定可。例: q=東名 pref:14"},
				{"name": "mode", "type": "string", "required": false, "desc": "and（デフォルト）/ or。複数キーワードの結合方法"},
				{"name": "status", "type": "string", "required": false, "desc": "状態をカンマ区切りで複数指定（-2〜3）。例: status=0,3"},
				{"name": "operator", "type": "string", "required": false, "desc": "事業者をカンマ区切りで複数指定。例: operator=e-nexco-1,c-nexco-2"},
				{"name": "page", "type": "int", "required": false, "desc": "ページ番号。デフォルト1、最小1"}
			],
			"request": "GET /api/search?q=東名&status=0,3&page=1",
			"response": "{\n  \"status\": true,\n  \"total\": 32,\n  \"page\": 1,\n  \"totalPages\": 2,\n  \"perPage\": 20,\n  \"data\": [\n    {\"id\": 42, \"name\": \"大井松田PA（サンプル）\", \"road_name\": \"東名高速道路\", \"road_code\": \"E84\", \"status\": 0, \"operator\": \"e-nexco-1\", \"survey\": 3, \"img\": 5, \"thumbnail\": \"img1.jpg\"}\n  ]\n}",
			"auth": "none",
			"notes": "プレフィックス対応: pref/gen/gen2/status/op/road/code/kp/kp1/kp2/ic/ic1/ic2。pref は数値または都道府県名（部分一致）で解決。サムネイルは調査画像の先頭1枚。"
		},
		{
			"key": "api-search-pref",
			"method": "GET",
			"path": "/api/search/pref",
			"name": "都道府県別局一覧",
			"group": "検索",
			"desc": "都道府県ID（1〜47）を指定して、その都道府県内の放送局一覧を road_code, name 順で返す。各局に調査件数・画像枚数・サムネイル（ランダムな調査画像の先頭1枚）を含む。",
			"params": [
				{"name": "id", "type": "int", "required": true, "desc": "都道府県ID（1〜47）。例: 14（神奈川県）"}
			],
			"request": "GET /api/search/pref?id=14",
			"response": "{\n  \"status\": true,\n  \"total\": 12,\n  \"data\": [\n    {\"id\": 42, \"name\": \"大井松田PA（サンプル）\", \"road_name\": \"東名高速道路\", \"road_code\": \"E84\", \"status\": 0, \"operator\": \"e-nexco-1\", \"survey\": 3, \"img\": 5, \"thumbnail\": \"img1.jpg\"}\n  ]\n}",
			"auth": "none",
			"notes": "id が 1〜47 の範囲外の場合は HTTP 200 のまま {\"status\":false,\"code\":1} を返す（ステータスコード変更なし）。"
		},
		{
			"key": "api-search-pref-list",
			"method": "GET",
			"path": "/api/search/pref-list",
			"name": "都道府県別集計一覧",
			"group": "検索",
			"desc": "全都道府県について、局数（total）、調査済み局数（checked）、画像総数（img）、音声総数（audio）、調査件数（survey）、調査率（rate）、未調査局数（unchecked）、最終更新日時（last_update）、ステータスメッセージ（status / status_type）、ヒートマップ色クラス（heat）を集計して返す。局が1件もない都道府県は結果から除外される。",
			"params": [],
			"request": "GET /api/search/pref-list",
			"response": "{\n  \"status\": true,\n  \"data\": [\n    {\"id\": 14, \"name\": \"神奈川県\", \"total\": 12, \"checked\": 8, \"img\": 45, \"audio\": 6, \"survey\": 20, \"unchecked\": 4, \"rate\": 67, \"heat\": \"heat-4\", \"last_update\": \"2026-08-01 12:00:00\", \"status\": \"調査は順調に進んでいます\", \"status_type\": \"good\"}\n  ]\n}",
			"auth": "none",
			"notes": "img / audio は detail テーブルの JSON_LENGTH の合計。checked は DISTINCT map 数。rate = checked / total の四捨五入%。"
		},
		{
			"key": "api-search-user",
			"method": "GET",
			"path": "/api/search/user",
			"name": "ユーザー検索",
			"group": "検索",
			"desc": "登録ユーザーを名前・ユーザーID・自己紹介文の部分一致で検索し、ポイント順（同点は名前順）で1ページ20件返す。退会・BAN（status -3/-2）と、プロフィール全体非公開（visibility 14）のユーザーは除外される。",
			"params": [
				{"name": "q", "type": "string", "required": false, "desc": "検索キーワード。name / user_id / description を LIKE 検索"},
				{"name": "page", "type": "int", "required": false, "desc": "ページ番号。デフォルト1、最小1"}
			],
			"request": "GET /api/search/user?q=yu-&page=1",
			"response": "{\n  \"status\": true,\n  \"total\": 3,\n  \"page\": 1,\n  \"totalPages\": 1,\n  \"perPage\": 20,\n  \"data\": [\n    {\"id\": 1, \"user_id\": \"sagashi0120\", \"name\": \"yu-\", \"role\": 3, \"point\": 1200, \"description\": \"管理人です\", \"hidden_point\": false, \"hidden_role\": false}\n  ]\n}",
			"auth": "none",
			"notes": "hidden_point / hidden_role はプロフィール可視性フラグ（ビット1/2）から算出。"
		},
		{
			"key": "api-notice",
			"method": "GET",
			"path": "/api/notice",
			"name": "お知らせ一覧・詳細",
			"group": "お知らせ",
			"desc": "お知らせの一覧または詳細を返す。id 未指定なら一覧（id, title, type, updated_at, user, for のみ）を updated_at 降順で、id 指定なら本文 content を含む詳細を返す。content は改行が <br> に変換される。for パラメータで表示対象（アカウント向け/一般向け/全員）を絞り込める。",
			"params": [
				{"name": "id", "type": "string", "required": false, "desc": "お知らせID（UUID）。指定時は詳細を返す"},
				{"name": "for", "type": "string", "required": false, "desc": "act（デフォルト）/ normal / all。act は for=act または all を表示"}
			],
			"request": "GET /api/notice?for=normal",
			"response": "{\n  \"status\": true,\n  \"notice\": [\n    {\"id\": \"0190abc123\", \"title\": \"メンテナンスのお知らせ（サンプル）\", \"type\": \"info\", \"updated_at\": \"2025-01-10 12:00:00\", \"user\": \"u_001\", \"for\": \"all\"}\n  ]\n}",
			"auth": "none",
			"notes": "id 指定で該当なしは HTTP 404 {\"status\":false}。詳細レスポンスの notice には全カラム + nl2br 済み content が含まれる。for=all は絞り込みなし（1=1）。"
		},
		{
			"key": "api-comment",
			"method": "GET",
			"path": "/api/comment",
			"name": "コメント",
			"group": "コメント",
			"desc": "局に対するコメントの取得・投稿・削除を行う。GET は map_id を指定してコメント一覧を新しい順に返し、投稿ユーザーの表示名はプロフィール可視性（visibility 14 で全非公開）に応じて null になる。POST は JSON で投稿し、DELETE は自身のコメントを削除する（admin フラグで管理者が他人のコメントも削除可）。",
			"params": [
				{"name": "map_id", "type": "string", "required": true, "desc": "GET 時必須・POST 時必須。局ID（map テーブルの id）"},
				{"name": "name", "type": "string", "required": false, "desc": "POST 時。表示名。空なら「名無し」になる"},
				{"name": "content", "type": "string", "required": true, "desc": "POST 時必須。コメント本文（2500文字以内）"},
				{"name": "id", "type": "string", "required": true, "desc": "DELETE 時必須。削除するコメントID"},
				{"name": "admin", "type": "bool", "required": false, "desc": "DELETE 時。true で管理者（role >= 3）が任意のコメントを削除"}
			],
			"request": "GET /api/comment?map_id=42",
			"response": "{\n  \"status\": true,\n  \"data\": [\n    {\"id\": \"0190abc123\", \"name\": \"yu-\", \"content\": \"確認しました<br>\", \"updated_at\": \"2025-01-10 12:00:00\", \"user\": 1, \"user_name\": \"yu-\", \"user_id\": \"sagashi0120\"}\n  ]\n}",
			"auth": "none",
			"notes": "POST/DELETE はセッション必須で、未認証は HTTP 401 {\"status\":false,\"code\":-1}。POST で map_id/content 空は HTTP 400 {\"status\":false,\"code\":1}、content 2500文字超は {\"status\":false,\"code\":2}。GET の content は nl2br + htmlspecialchars 済み。DELETE 成功は {\"status\":true}。admin 削除で role < 3 は HTTP 403。"
		},
		{
			"key": "api-contact",
			"method": "POST",
			"path": "/api/contact",
			"name": "お問い合わせ送信",
			"group": "お問い合わせ",
			"desc": "お問い合わせ内容を JSON で受け取り、data/internal/contact/ 配下にテキストファイルとして保存する。Cloudflare Turnstile の検証（cf-turnstile-response）が必須で、IP ごとに60秒間5回までのレート制限がある。メールアドレスは形式検証される。",
			"params": [
				{"name": "cf-turnstile-response", "type": "string", "required": true, "desc": "Cloudflare Turnstile のトークン"},
				{"name": "title", "type": "string", "required": true, "desc": "件名（100文字以内）。ファイル名にも使われる"},
				{"name": "name", "type": "string", "required": true, "desc": "氏名（100文字以内）"},
				{"name": "email", "type": "string", "required": true, "desc": "メールアドレス（200文字以内、形式検証あり）"},
				{"name": "type", "type": "string", "required": true, "desc": "問い合わせ種別（50文字以内）"},
				{"name": "content", "type": "string", "required": true, "desc": "本文（2000文字以内）"}
			],
			"request": "POST /api/contact  (JSON body: {\"title\":\"質問\",\"name\":\"山田太郎\",\"email\":\"taro@example.com\",\"type\":\"bug\",\"content\":\"本文\",\"cf-turnstile-response\":\"...\"})",
			"response": "{\n  \"status\": true,\n  \"code\": 0\n}",
			"auth": "none",
			"notes": "レート制限超過は {\"status\":false,\"code\":429}（HTTP 429 ではなくボディの code）。Turnstile 失敗・メール形式不正は {\"status\":false,\"code\":3}。必須フィールド欠落は {\"status\":false,\"code\":2,\"message\":\"Missing field: ...\"}。ボディ空は code 1、保存失敗は code 500。IP は Cloudflare 経由（REMOTE_ADDR が Cloudflare の IP レンジ）のときだけ CF-Connecting-IP を採用する。"
		},
		{
			"key": "api-web-numbering",
			"method": "GET",
			"path": "/api/web/numbering",
			"name": "路線番号標識画像",
			"group": "画像",
			"desc": "路線番号（ナンバリング）に応じた道路標識風の画像（AVIF または SVG）を返す。number の形式に応じて阪神高速（[番号]）、高速道路ナンバリング（C/E 系）、一般国道風プレート（R###-####）、都道府県道（R###）などを生成・配信する。既存ファイルが無い場合は SVG テンプレートから動的に生成する。",
			"params": [
				{"name": "number", "type": "string", "required": true, "desc": "路線番号。例: [1]（阪神高速）、E1、C2、R16-1234、R16。無指定・未知形式は 404"}
			],
			"request": "GET /api/web/numbering?number=E1",
			"response": "画像バイナリ（Content-Type: image/avif または image/svg+xml）。例: 高速道路ナンバリング「E1」の AVIF 画像",
			"auth": "none",
			"notes": "JSON ではなく画像を返す。Cache-Control: public,max-age=86400。number が空または該当なしは 404。R###-#### 形式は data/img/pref/{prefCode}.svg テンプレートの {number} を置換。"
		},
		{
			"key": "api-report-user",
			"method": "POST",
			"path": "/api/report/user",
			"name": "ユーザー報告",
			"group": "報告",
			"desc": "不適切なユーザーを管理者に報告する。対象ユーザーID・理由・詳細を data/internal/report_user/ 配下にテキストファイルとして保存する（お問い合わせと同じ方式）。理由は spam/abuse/impersonation/illegal/other のいずれかで、不正な値は other に丸められる。",
			"params": [
				{"name": "target", "type": "string", "required": true, "desc": "報告対象のユーザーID（user_id、例: bad_user(サンプル)）"},
				{"name": "reason", "type": "string", "required": false, "desc": "報告理由: spam / abuse / impersonation / illegal / other（不正値は other）"},
				{"name": "detail", "type": "string", "required": true, "desc": "報告の詳細（1000文字以内）"}
			],
			"request": "POST /api/report/user  body: {\"target\":\"bad_user\",\"reason\":\"abuse\",\"detail\":\"暴言が見られます(サンプル)\"}",
			"response": "成功: {\"status\":true,\"code\":0} ／ 失敗: {\"status\":false,\"code\":1}（target/detail 不足）、{\"status\":false,\"code\":2}（detail>1000文字）、{\"status\":false,\"code\":3}（404 対象なし）、{\"status\":false,\"code\":4}（自己報告）",
			"auth": "session",
			"notes": "TOTP 未認証でも可（accountCheck(false)）。報告は YYYYmmdd-HHMMSS_乱数.txt として保存され、ファイル書き込み失敗は 500 で code 99。"
		},
		{
			"key": "api-reception",
			"method": "GET",
			"path": "/api/reception",
			"name": "受信報告一覧（ヒートマップ用）",
			"group": "受信",
			"desc": "指定局に対する受信可否報告（聞こえた/聞こえなかった）の座標一覧を返す。/app/mobile/ のヒートマップ描画専用。投稿者を特定できる情報（ユーザーID等）は一切含まない。",
			"params": [
				{"name": "map_id", "type": "string", "required": true, "desc": "局ID（map テーブルの id）"},
				{"name": "limit", "type": "int", "required": false, "desc": "取得件数。デフォルト500、最大1000（created_at 降順）"}
			],
			"request": "GET /api/reception?map_id=42",
			"response": "{\n  \"status\": true,\n  \"data\": [\n    {\"heard\": 1, \"lat\": 35.466, \"lng\": 139.622, \"created_at\": \"2026-08-20 12:00:00\"}\n  ]\n}",
			"auth": "none",
			"notes": "map_id 未指定は HTTP 400 code 1。該当局なしは HTTP 404 code 2。"
		},
		{
			"key": "api-reception-report",
			"method": "POST",
			"path": "/api/reception/report",
			"name": "受信可否を報告",
			"group": "受信",
			"desc": "現在地でその局が「聞こえた/聞こえなかった」を1件報告する。報告地点が対象局のライン（line_up/line_down）から著しく離れている場合は拒否する。同一ユーザー×同一局には5分間のクールダウンがあり、成功時は reception_report ポイントが加算される。",
			"params": [
				{"name": "map_id", "type": "string", "required": true, "desc": "対象局ID"},
				{"name": "heard", "type": "int", "required": true, "desc": "1: 聞こえた / 0: 聞こえなかった"},
				{"name": "lat", "type": "float", "required": true, "desc": "報告地点の緯度"},
				{"name": "lng", "type": "float", "required": true, "desc": "報告地点の経度"},
				{"name": "accuracy", "type": "int", "required": false, "desc": "GPSの精度(m)。任意"}
			],
			"request": "POST /api/reception/report  body: {\"map_id\":\"42\",\"heard\":1,\"lat\":35.466,\"lng\":139.622,\"accuracy\":15}",
			"response": "成功: {\"status\":true,\"code\":0,\"id\":\"...\",\"point_awarded\":true} ／ 失敗: code 1(必須項目不足) / 2(座標範囲外) / 3(404 局なし) / 4(局から遠すぎる) / 5(429 クールダウン中) / 6(429 1日上限)",
			"auth": "session",
			"notes": "TOTP 未認証でも可（accountCheck(false)）。/app/mobile/ 専用の新規エンドポイント。"
		},
		{
			"key": "api-reception-history",
			"method": "GET",
			"path": "/api/reception/history",
			"name": "自分の受信報告履歴",
			"group": "受信",
			"desc": "ログイン中ユーザー自身が過去に投稿した受信可否報告の一覧を、局名付きで新しい順に返す。",
			"params": [
				{"name": "page", "type": "int", "required": false, "desc": "ページ番号。デフォルト1、最小1（1ページ20件）"}
			],
			"request": "GET /api/reception/history?page=1",
			"response": "{\n  \"status\": true,\n  \"data\": [\n    {\"id\": \"...\", \"map_id\": \"42\", \"station\": \"大井松田PA（サンプル）\", \"road_name\": \"東名高速道路\", \"heard\": 1, \"lat\": 35.466, \"lng\": 139.622, \"created_at\": \"2026-08-20 12:00:00\"}\n  ],\n  \"page\": 1\n}",
			"auth": "session",
			"notes": "未ログインは 401。"
		},
		{
			"key": "api-act-challenge",
			"method": "POST",
			"path": "/api/act/challenge",
			"name": "本人確認（再認証）",
			"group": "アカウント",
			"desc": "重要操作の前に本人確認（sudo）を行う。パスワード＋TOTPコード（TOTP設定時は必須）で検証し、成功すると15分間 sudo が有効になる。パスキー登録者は ?type=getArgs → ?type=processGet でパスキー認証もできる。失敗5回で5分ロック（セッション単位）。",
			"params": [
				{"name": "type", "type": "string", "required": false, "desc": "省略時はパスワード認証。getArgs / processGet でパスキー認証"},
				{"name": "password", "type": "string", "required": true, "desc": "ログインパスワード（type省略時）"},
				{"name": "code", "type": "string", "required": false, "desc": "TOTPの6桁コード。totp_secret 設定時は必須"},
				{"name": "cf-turnstile-response", "type": "string", "required": true, "desc": "Cloudflare Turnstile のトークン"}
			],
			"request": "POST /api/act/challenge  body: {\"password\":\"...\",\"code\":\"123456\",\"cf-turnstile-response\":\"...\"} ／ POST /api/act/challenge?type=processGet  body: {\"id\":\"...\",\"clientDataJSON\":\"...\",\"authenticatorData\":\"...\",\"signature\":\"...\"}",
			"response": "成功: {\"status\":true,\"code\":0,\"redirect\":\"/account\"} ／ 失敗: code 1(パスワード誤り) / 2(TOTP・パスキー誤り) / 3(ロック中) / 4(コード未入力) / 5(Turnstile失敗) / -1(未ログイン)",
			"auth": "session",
			"notes": "TOTP未認証（ログイン直後）でも呼べる accountCheck(false)。戻り先はサーバー側セッションに保存され、URLパラメータは受け取らない（オープンリダイレクト対策）。"
		},
		{
			"key": "api-user",
			"method": "GET",
			"path": "/api/user",
			"name": "ユーザーカード（編集者アバターのポップアップ）",
			"group": "アカウント",
			"desc": "編集者アバターをクリックしたときに表示するユーザーカード用の情報を返す。表示名・ポイント・ロール・直近3か月（91日）の貢献度を含む。プロフィール公開設定に従い、非公開の項目は null になる（1=ポイント非公開 / 2=ロール非公開 / 14=全部非公開）。全部非公開（14）の場合は name・point・roleLabel・contrib・profileUrl をすべて返さない（ユーザーページと同じ扱い）。",
			"params": [
				{"name": "id", "type": "string", "required": true, "desc": "ユーザーID（例: yu-）。UUIDでも可"}
			],
			"request": "GET /api/user?id=yu-",
			"response": "成功: {\"status\":true,\"data\":{\"id\":\"019d5a57-…\",\"userId\":\"yu-\",\"name\":\"𛃤ー / yu-\",\"hidden\":false,\"img\":\"/api/act/img?id=yu-\",\"point\":84,\"roleLabel\":\"管理者\",\"roleIcon\":\"crown\",\"contrib\":{\"total\":6,\"days\":[{\"date\":\"2026-07-11\",\"count\":0}]},\"profileUrl\":\"/user/yu-\"}} ／ 失敗: code 1(id未指定) / 2(ユーザーが見つからない) / 99(サーバーエラー)",
			"auth": "none",
			"notes": "編集者アバター（.edit-avatar）のクリックで js/user-card.js が呼ぶ。全部非公開（14）のときは data.hidden が true になり、name・point・roleLabel・contrib・profileUrl はすべて null（カードには「非公開ユーザー」とだけ表示）。一部非公開（1=ポイント / 2=ロール / 4=調査）の場合はその項目だけ null で、貢献度は集計値のみ返す。"
		},
		{
			"key": "api-user-activity",
			"method": "GET",
			"path": "/api/user/activity",
			"name": "ユーザーアクティビティ",
			"group": "アカウント",
			"desc": "プロフィールページの「現地調査」「予備調査」タブと並び替えで使う。一覧 HTML（components/user-activity-list の partial 結果。信頼済み HTML）を返し、クライアントはそのまま innerHTML に挿入する。現地調査は detail テーブルの投稿、予備調査は各局の編集履歴（data/detail/{mapId}/edit.db）の集計から最大10件を返す。公開設定は type ごとに判定し、現地調査は bit 4、予備調査は bit 16 が立っていると非公開メッセージのみを返す。",
			"params": [
				{"name": "user_id", "type": "string", "required": true, "desc": "対象ユーザーの外部ID。例: yu-"},
				{"name": "type", "type": "string", "required": false, "desc": "survey（現地調査・デフォルト）/ check（予備調査）"},
				{"name": "sort", "type": "string", "required": false, "desc": "survey: date（調査日・デフォルト）/ posted（投稿日）。check: updated（最終編集・デフォルト）/ count（編集回数）/ name（局名）"},
				{"name": "order", "type": "string", "required": false, "desc": "ASC / DESC（デフォルト DESC）"}
			],
			"request": "GET /api/user/activity?user_id=yu-&type=check&sort=updated&order=DESC",
			"response": "{\n  \"status\": true,\n  \"data\": {\n    \"html\": \"<div class=\"user-activity-list\">...</div>\",\n    \"type\": \"check\",\n    \"sort\": \"updated\",\n    \"order\": \"DESC\",\n    \"count\": 3\n  }\n}",
			"auth": "none",
			"notes": "認証不要。user_id/type/sort/order 不正は HTTP 400 {\"status\":false,\"code\":1}、ユーザーなし・利用不可は HTTP 404 {\"status\":false,\"code\":2}、全非公開（visibility 14）は HTTP 403 {\"status\":false,\"code\":3}。公開設定は type ごとに判定し、現地調査は bit 4、予備調査は bit 16 が立っていると該当 type のみ非公開メッセージを返す（count 0）。Cache-Control: private, no-store。"
		},
		{
			"key": "api-user-follow",
			"method": "POST",
			"path": "/api/user/follow",
			"name": "フォロー / フォロー解除",
			"group": "アカウント",
			"desc": "プロフィールのフォローボタン用。対象ユーザーをフォロー、またはフォロー解除する。二重フォロー・未フォロー状態からの解除はエラーにせず成功扱い（INSERT IGNORE / DELETE）。user_follow テーブルは初回アクセス時に遅延生成する。新規にフォローが成立したときだけ、対象ユーザーへ type=follow の通知を作成する。",
			"params": [
				{"name": "target", "type": "string", "required": true, "desc": "対象ユーザーの外部ID。例: yu-"},
				{"name": "action", "type": "string", "required": true, "desc": "follow / unfollow"}
			],
			"request": "POST /api/user/follow  body: {\"target\":\"yu-\",\"action\":\"follow\"}",
			"response": "{\n  \"status\": true,\n  \"following\": true,\n  \"followers\": 12\n}",
			"auth": "session",
			"notes": "TOTP 未認証でも可（Auth::check(false)）。未ログインは HTTP 401 {\"status\":false,\"code\":-1}。target/action 不正は HTTP 400 code 1、自分自身は HTTP 400 code 3、対象なし・非公開は HTTP 404 code 2、DB エラーは HTTP 500 code 99。following は操作後のフォロー状態（bool）、followers は対象ユーザーのフォロワー数。新規フォロー成立時のみ対象ユーザーへ type=follow の通知（title「{フォローした人の表示名}」さんにフォローされました / body「プロフィールを確認できます。」/ link /user/{フォローした人の外部ID}）を作成する。通知作成に失敗してもレスポンスは変わらず、二重フォロー・unfollow では通知しない。"
		},
		{
			"key": "api-user-follows",
			"method": "GET",
			"path": "/api/user/follows",
			"name": "フォロー・フォロワー一覧",
			"group": "アカウント",
			"desc": "プロフィールのフォロワー数・フォロー数をクリックしたときのモーダル用一覧。対象ユーザーのフォロワー（type=followers）またはフォロー中（type=following）を新しいフォロー順に最大100件返す。退会・BAN・未認証ユーザーは一覧から除外し、全非公開（visibility 14）ユーザーは name / profile_url を null・hidden:true で返す（avatar_url は /api/act/img が「?」画像を返す）。",
			"params": [
				{"name": "user_id", "type": "string", "required": true, "desc": "対象ユーザーの外部ID。例: yu-"},
				{"name": "type", "type": "string", "required": false, "desc": "followers（フォロワー・デフォルト）/ following（フォロー中）"}
			],
			"request": "GET /api/user/follows?user_id=yu-&type=followers",
			"response": "{\n  \"status\": true,\n  \"data\": {\n    \"type\": \"followers\",\n    \"total\": 12,\n    \"users\": [\n      {\"user_id\": \"test-account\", \"name\": \"テストアカウント\", \"avatar_url\": \"/api/act/img?id=test-account\", \"profile_url\": \"/user/test-account\", \"hidden\": false},\n      {\"user_id\": \"nakui\", \"name\": null, \"avatar_url\": \"/api/act/img?id=nakui\", \"profile_url\": null, \"hidden\": true}\n    ]\n  }\n}",
			"auth": "none",
			"notes": "認証不要（プロフィールと同じ公開範囲）。user_id/type 不正は HTTP 400 {\"status\":false,\"code\":1}、対象なし・利用不可は HTTP 404 {\"status\":false,\"code\":2}、対象が全非公開（visibility 14）は HTTP 403 {\"status\":false,\"code\":3}、公開設定 bit 32（フォロー・フォロワー非公開）は HTTP 403 {\"status\":false,\"code\":4}。Cache-Control: private, no-store。"
		}
	]
	JSON;

	private static function apis(): array {
		static $apis = null;
		if($apis === null) {
			$apis = \json_decode(self::APIS_JSON,true);
		}
		return $apis;
	}

	/** @var array<string,string> グループ表示順 */
	private static array $groupOrder = [
		"マップ" => 0,"検索" => 1,"データ" => 2,"お知らせ" => 3,"コメント" => 4,
		"お問い合わせ" => 5,"AI" => 6,"画像" => 7,"現地調査" => 8,"予備調査" => 9,
		"アカウント" => 10,"管理" => 11,"報告" => 12,"受信" => 13,"その他" => 14,
	];

	private static function e(mixed $v): string {
		return \htmlspecialchars((string)$v,ENT_QUOTES,"UTF-8");
	}

	public static function html(): string {
		$apis = self::apis();

		$groups = [];
		foreach($apis as $api) {
			$groups[$api["group"]][] = $api;
		}
		\uksort($groups,function($a,$b) {
			return (self::$groupOrder[$a] ?? 99) <=> (self::$groupOrder[$b] ?? 99);
		});

		$sidebar = "";
		$sections = "";
		foreach($groups as $group => $list) {
			$sidebar .= "<h3 class=\"api-docs-group\">".self::e($group)."</h3>";
			foreach($list as $api) {
				$method = \strtolower($api["method"]);
				$sidebar .= "
				<a href=\"#/{$api["key"]}\" class=\"api-docs-link\" data-api=\"{$api["key"]}\">
					<span class=\"api-method {$method}\">{$api["method"]}</span>
					<span class=\"api-docs-path\"><code>".self::e($api["path"])."</code><small>".self::e($api["name"])."</small></span>
				</a>";
				$sections .= self::renderApi($api);
			}
		}

		$iconCode = ti_icon('code');
		return <<<HTML
		<div class="api-docs-layout">
			<aside class="api-docs-sidebar">
				<h2 class="api-docs-sidebar-title">{$iconCode} API一覧</h2>
				<nav class="api-docs-nav">
					<a href="#/" class="api-docs-link active" data-api="overview">
						<span class="api-method overview">概要</span>
						<span class="api-docs-path"><code>APIとは</code><small>全体の説明</small></span>
					</a>
					{$sidebar}
				</nav>
			</aside>
			<section class="api-docs-content">
				<article class="api-docs-section" data-api="overview">
					<h2>概要</h2>
					<p>本サイト「ハイウェイラジオ 情報まとめ」が提供する公開APIの説明ページです。<strong>左のサイドバーから各APIを選択</strong>すると、右側に説明が表示されます（初期表示はこの概要です）。URLのハッシュに <code>#/api-map</code> のように付けると、そのAPIの説明を直接表示できます。</p>
					<h3>基本仕様</h3>
					<ul>
						<li>レスポンスは <code>application/json</code>（ナンバリング画像等の画像系を除く）</li>
						<li>成功時は <code>status: true</code> と、用途に応じた <code>data</code> などのフィールドが返ります</li>
						<li>失敗時は <code>status: false</code> と <code>code</code>（エラーコード）が返ります。詳細を含む場合は <code>err</code> も返ります</li>
						<li>GET はクエリパラメータ、POST は <code>application/json</code> のJSONボディ（またはフォーム）で受け取ります</li>
						<li>一部のAPIは レート制限（HTTP 429 / 403）があります</li>
						<li>本APIは非公式であり、予告なく仕様が変更される可能性があります</li>
					</ul>
					<h3>エラーコードの慣例</h3>
					<p><code>code</code> の値はAPIごとに定義されています。負の値は認証・権限関連、正の値は入力エラー・処理エラーであることが多くなっています。詳細は各APIのページを参照してください。</p>
					<h3>サンプルについて</h3>
					<p>このページに記載しているサンプル値はすべて架空のものです。実際の値を確認するには、各APIを実際に呼び出してみてください。</p>
				</article>
				{$sections}
			</section>
		</div>
		HTML;
	}

	private static function renderApi(array $api): string {
		$method = \strtolower($api["method"]);
		$auth = $api["auth"] ?? "none";
		$authLabel = match($auth) {
			"session" => "要ログイン",
			"admin" => "要管理者",
			default => "認証不要",
		};

		$paramsHtml = "";
		if(!empty($api["params"])) {
			$rows = "";
			foreach($api["params"] as $p) {
				$rows .= "
				<tr>
					<td><code>".self::e($p["name"])."</code></td>
					<td>".self::e($p["type"])."</td>
					<td>".($p["required"] ? "必須" : "任意")."</td>
					<td>".self::e($p["desc"])."</td>
				</tr>";
			}
			$paramsHtml = "
			<h3>パラメータ</h3>
			<div class=\"api-docs-table-wrap\">
				<table class=\"api-param-table\">
					<thead><tr><th>名前</th><th>型</th><th>必須</th><th>説明</th></tr></thead>
					<tbody>{$rows}</tbody>
				</table>
			</div>";
		}

		$requestHtml = ($api["request"] ?? "") !== "" ? "
		<h3>リクエスト例</h3>
		<pre class=\"api-code\"><code>".self::e($api["request"])."</code></pre>" : "";
		$responseHtml = ($api["response"] ?? "") !== "" ? "
		<h3>レスポンス例</h3>
		<pre class=\"api-code\"><code>".self::e($api["response"])."</code></pre>" : "";
		$notesHtml = ($api["notes"] ?? "") !== "" ? "
		<h3>補足</h3>
		<p>".self::e($api["notes"])."</p>" : "";

		return "
		<article class=\"api-docs-section\" data-api=\"{$api["key"]}\">
			<div class=\"api-docs-head\">
				<h2>".self::e($api["name"])."</h2>
				<span class=\"api-method {$method}\">{$api["method"]}</span>
				<code>".self::e($api["path"])."</code>
				<span class=\"api-docs-auth auth-{$auth}\">{$authLabel}</span>
			</div>
			<p class=\"api-docs-desc\">".self::e($api["desc"])."</p>
			{$paramsHtml}
			{$requestHtml}
			{$responseHtml}
			{$notesHtml}
		</article>";
	}
}