<?php
declare(strict_types=1);

/**
 * 検索（V1 src/router/Search/Index.php の HTML を移植）
 *
 * - 都道府県グリッドはサーバー側で初期描画する（CONTRACT §6.4 prefTile）
 * - キーワード検索は Turbo Frame (#search-results) で結果だけ差し替える
 *
 * @var array<int,array<string,mixed>> $prefs 47都道府県（CONTRACT §6.0 prefTile）
 * @var string $q
 * @var int|null $pref
 * @var string $mode 'pref'|'free'
 * @var array<string,mixed>|null $results CONTRACT §6.4 resultsShape（kind='station'|'user'、filters を含みうる）
 * @var string $status_panel_html 信頼済みHTML
 * @var string $base
 * @var string $searchType 'station'|'user'（任意。既定 station）
 * @var array{status?:array<int,string>,operator?:array<int,string>,logic?:string,mode?:string} $filters 現在の絞り込み（任意）
 */
$prefs = is_array($prefs ?? null) ? $prefs : [];
$q = (string) ($q ?? '');
$mode = ((string) ($mode ?? 'pref')) === 'free' ? 'free' : 'pref';
$prefCode = isset($pref) && $pref !== null && $pref !== '' ? (int) $pref : null;
$results = is_array($results ?? null) ? $results : null;
$statusPanelHtml = (string) ($status_panel_html ?? '');

// pages は 'searchType'（推奨）または 'type' で渡す。results['kind'] からも補完する。
$searchType = (string) ($searchType ?? ($type ?? 'station'));
if ($searchType !== 'user' && (($results['kind'] ?? '') === 'user')) {
	$searchType = 'user';
}
if ($searchType !== 'user') {
	$searchType = 'station';
}

// 現在の絞り込みは pages がトップレベル $filters か results['filters'] で渡す
$filters = is_array($filters ?? null) ? $filters : [];
if ($filters === [] && is_array($results['filters'] ?? null)) {
	$filters = $results['filters'];
}
$filterStatuses = is_array($filters['status'] ?? null) ? $filters['status'] : [];
$filterOperators = is_array($filters['operator'] ?? null) ? $filters['operator'] : [];
$filterLogic = (string) ($filters['logic'] ?? ($filters['mode'] ?? ''));
$filtersJson = '{}';
if ($filterStatuses !== [] || $filterOperators !== [] || $filterLogic === 'or') {
	$encodedFilters = json_encode($filters, JSON_UNESCAPED_UNICODE);
	$filtersJson = is_string($encodedFilters) ? $encodedFilters : '{}';
}

$prefResults = $prefCode !== null && $results !== null;
$prefPaneStyle = $mode === 'pref' ? '' : ' style="display:none;"';
$freePaneStyle = $mode === 'free' ? '' : ' style="display:none;"';
$prefTabActive = $mode === 'pref' ? ' active' : '';
$freeTabActive = $mode === 'free' ? ' active' : '';
$searchResultsUrl = url('search.results');
?>
			<div class="main-side-container">
				<div class="left"><div class="search-merged-container">
					<div class="search-mode-tabs" role="tablist">
						<button class="search-mode-tab<?= e($prefTabActive) ?>" data-search-pane="pref" type="button"><i class="fa-solid fa-map-location-dot"></i> 都道府県から探す</button>
						<button class="search-mode-tab<?= e($freeTabActive) ?>" data-search-pane="free" type="button"><i class="fa-solid fa-magnifying-glass"></i> 検索から探す</button>
					</div>

					<div class="search-pref-container" id="searchPanePref"<?= $prefPaneStyle ?>>
<?php if ($prefResults): ?>
						<p><a class="btn outline" href="<?= e(url('search')) ?>"><i class="fa-solid fa-arrow-left"></i> 戻る</a></p>
<?= partial('components/search-results', ['results' => $results, 'with_frame' => false]) ?>
<?php else: ?>
						<p>都道府県を選択すると、その地域のハイウェイラジオ放送局一覧を表示します。<br>
						<small>各タイルは左から<b>調査率</b>（現地調査が1件以上ある放送局の割合）の幅だけ半透明の色で塗られます。
						<button type="button" class="btn small light" data-btn="search-icon-help"><i class="fa-solid fa-circle-question"></i> 色・アイコンの説明</button></small></p>
						<div class="pref-grid tile-container" id="prefGrid">
<?php if ($prefs === []): ?>
							<p>都道府県の情報を読み込めませんでした。</p>
<?php else: ?>
<?php foreach ($prefs as $prefTile): ?>
<?= partial('components/pref-tile', ['pref' => $prefTile]) ?>
<?php endforeach; ?>
<?php endif; ?>
						</div>
						<div id="prefResult" style="display:none;">
							<button class="btn outline" id="prefBack"><i class="fa-solid fa-arrow-left"></i> 戻る</button>
							<h2 id="prefTitle"></h2>
							<div class="pref-station-list" id="prefStationList"></div>
						</div>
<?php endif; ?>
					</div>

					<div class="search-page-container" id="searchPaneFree"<?= $freePaneStyle ?>>
						<p>キーワードでハイウェイラジオ放送局を検索します。</p>
						<button class="btn light" data-btn="match_search">指定検索のやり方</button>
						<div class="search-mode-tabs" role="tablist">
							<button class="search-mode-tab active" data-mode="station" type="button"><i class="fa-solid fa-radio"></i> 放送局</button>
							<button class="search-mode-tab" data-mode="user" type="button"><i class="fa-solid fa-user"></i> ユーザー</button>
						</div>
						<form class="search-form" id="searchForm" action="<?= e($searchResultsUrl) ?>" method="get" data-turbo-frame="search-results" data-search-filters="<?= e($filtersJson) ?>">
							<input type="hidden" name="type" id="searchTypeInput" value="<?= e($searchType) ?>">
							<input type="text" class="input" id="searchInput" name="q" value="<?= e($q) ?>" placeholder="局名、路線名、ナンバリング、説明など..." aria-label="検索キーワード">
<?php if ($prefCode !== null): ?>
							<input type="hidden" name="pref" value="<?= e($prefCode) ?>">
<?php endif; ?>
<?php foreach ($filterStatuses as $filterStatus): ?>
							<input type="hidden" name="status[]" value="<?= e((string) $filterStatus) ?>">
<?php endforeach; ?>
<?php foreach ($filterOperators as $filterOperator): ?>
							<input type="hidden" name="operator[]" value="<?= e((string) $filterOperator) ?>">
<?php endforeach; ?>
<?php if ($filterLogic !== '' && $filtersJson !== '{}'): ?>
							<input type="hidden" name="logic" value="<?= e($filterLogic) ?>">
<?php endif; ?>
							<button type="button" class="btn outline light" id="filterBtn"><i class="fa-solid fa-filter"></i></button>
							<button class="btn blue" type="submit"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
						</form>
						<div id="filterOperator" style="display:none;">
							<button type="button"><selectedcontent></selectedcontent></button>
							<option value="">すべて</option>
							<optgroup label="NEXCO東日本">
								<option value="e-nexco-1"><img src="<?= e(static_url('data/img/E_NEXCO_2.avif')) ?>"> 北海道</option>
								<option value="e-nexco-2"><img src="<?= e(static_url('data/img/E_NEXCO_2.avif')) ?>"> 新潟</option>
								<option value="e-nexco-3"><img src="<?= e(static_url('data/img/E_NEXCO_2.avif')) ?>"> 仙台</option>
								<option value="e-nexco-4"><img src="<?= e(static_url('data/img/E_NEXCO_2.avif')) ?>"> 岩槻</option>
							</optgroup>
							<optgroup label="NEXCO中日本">
								<option value="c-nexco-1"><img src="<?= e(static_url('data/img/C_NEXCO_2.avif')) ?>"> 川崎</option>
								<option value="c-nexco-2"><img src="<?= e(static_url('data/img/C_NEXCO_2.avif')) ?>"> 八王子</option>
								<option value="c-nexco-3"><img src="<?= e(static_url('data/img/C_NEXCO_2.avif')) ?>"> 一宮</option>
								<option value="c-nexco-4"><img src="<?= e(static_url('data/img/C_NEXCO_2.avif')) ?>"> 金沢</option>
							</optgroup>
							<optgroup label="NEXCO西日本">
								<option value="w-nexco-1"><img src="<?= e(static_url('data/img/W_NEXCO_2.avif')) ?>"> 吹田</option>
								<option value="w-nexco-2"><img src="<?= e(static_url('data/img/W_NEXCO_2.avif')) ?>"> 四国</option>
								<option value="w-nexco-3"><img src="<?= e(static_url('data/img/W_NEXCO_2.avif')) ?>"> 中国</option>
								<option value="w-nexco-4"><img src="<?= e(static_url('data/img/W_NEXCO_2.avif')) ?>"> 九州</option>
							</optgroup>
							<optgroup label="その他">
								<option value="mlit">国土交通省</option>
								<option value="nagoya">名古屋高速</option>
								<option value="hanshin">阪神高速</option>
								<option value="pref">都道府県警察（廃止）</option>
								<option value="honshi">本四路側（廃止）</option>
								<option value="fukuoka">福岡高速（廃止）</option>
								<option value="other">その他</option>
								<option value="unknown">不明</option>
							</optgroup>
						</div>
<?= partial('components/search-results', ['results' => $prefResults ? null : $results]) ?>
					</div>
				</div></div>
				<div class="right">
<?= raw_html($statusPanelHtml) ?>
				</div>
			</div>
			<template id="prefTileTemplate">
				<a class="tile flex" href="">
					<img src="" class="thumbnail" alt="">
					<div class="info flex">
						<h3></h3>
						<div class="icon-info">
							<i class="fa-solid fa-camera"></i>
							<span>--</span>
						</div>
						<div class="icon-info">
							<i class="fa-solid fa-image"></i>
							<span>--</span>
						</div>
						<div class="icon-info">
							<i class="fa-solid fa-microphone"></i>
							<span>--</span>
						</div>
					</div>
					<div class="station-meta flex"></div>
				</a>
			</template>
			<template id="searchIconHelpTemplate">
				<h4><i class="fa-solid fa-palette"></i> タイルの塗り（調査率ヒートマップ）</h4>
				<p><small>各タイルは<strong>左から調査率(%)の幅だけ半透明の色で塗られ</strong>ます（タイルの元の色は変わりません）。<br>調査率＝現地調査が1件以上ある放送局数 ÷ 放送局数</small></p>
				<div class="legend-grid">
					<div class="legend-row"><span class="legend-swatch heat-0"></span> 0%</div>
					<div class="legend-row"><span class="legend-swatch heat-1"></span> 1〜20%</div>
					<div class="legend-row"><span class="legend-swatch heat-2"></span> 21〜40%</div>
					<div class="legend-row"><span class="legend-swatch heat-3"></span> 41〜60%</div>
					<div class="legend-row"><span class="legend-swatch heat-4"></span> 61〜80%</div>
					<div class="legend-row"><span class="legend-swatch heat-5"></span> 81〜99%</div>
					<div class="legend-row"><span class="legend-swatch heat-6"></span> 100%</div>
				</div>
				<hr>
				<h4><i class="fa-solid fa-table-list"></i> 各アイコンの意味</h4>
				<div class="legend-grid">
					<div class="legend-row"><i class="fa-solid fa-list-ul"></i> 放送局数</div>
					<div class="legend-row"><i class="fa-solid fa-clipboard-check"></i> 調査済み（現地調査が1件以上ある局数）</div>
					<div class="legend-row"><i class="fa-solid fa-camera"></i> 現地調査数（撮影日ごとの記録）</div>
					<div class="legend-row"><i class="fa-solid fa-image"></i> 写真数</div>
					<div class="legend-row"><i class="fa-solid fa-microphone"></i> 音声数（mp3・m4a・ogg）</div>
					<div class="legend-row"><i class="fa-solid fa-database"></i> 調査率（色）</div>
				</div>
				<hr>
				<h4><i class="fa-solid fa-message"></i> ステータスメッセージ</h4>
				<p><small>各都道府県の調査状況に応じたメッセージがタイルに表示されます。</small></p>
				<div class="legend-grid">
					<div class="legend-row"><span class="legend-type critical">未開拓地域です</span> 調査率 0%</div>
					<div class="legend-row"><span class="legend-type critical">情報提供をお待ちしています！</span> 調査率 10%未満</div>
					<div class="legend-row"><span class="legend-type special">この都道府県は制覇されました！</span> 調査率 100%</div>
					<div class="legend-row"><span class="legend-type good">制覇まであと少しです！</span> 調査率 80%以上</div>
					<div class="legend-row"><span class="legend-type warning">現地調査が不足しています</span> 調査1件あたりの調査記録が少ない</div>
					<div class="legend-row"><span class="legend-type warning">写真が少なすぎます</span> 現地調査あたりの写真が少ない</div>
					<div class="legend-row"><span class="legend-type warning">音声データが不足しています</span> 現地調査あたりの音声が少ない</div>
					<div class="legend-row"><span class="legend-type warning">情報が古い可能性があります</span> 最終更新から90日以上</div>
					<div class="legend-row"><span class="legend-type warning">長期間更新されていません</span> 最終更新から180日以上</div>
					<div class="legend-row"><span class="legend-type good">残りわずかです～</span> 未調査局が3局以下</div>
					<div class="legend-row"><span class="legend-type good">調査は順調に進んでいます</span> 調査率 50%以上</div>
				</div>
			</template>
