<?php
declare(strict_types=1);

/**
 * 検索結果（CONTRACT §6.4 resultsShape）
 *
 * Turbo Frame のコンテナ <turbo-frame id="search-results"> ごと出力する。
 * 呼び出し側（pages/search.php）は二重に frame で包まないこと。
 * /search/results は View::renderPartial('components/search-results', ...) で
 * このファイルの出力をそのまま返す（Turbo が frame を抽出して差し替える）。
 *
 * @var array<string,mixed>|null $results
 * @var bool $with_frame false のとき <turbo-frame> を含めず中身だけを出力する
 *                    （pages/search.php の pref ペインで使う）
 */
$results = is_array($results ?? null) ? $results : null;
$withFrame = (bool) ($with_frame ?? true);
?>
<?php if ($withFrame): ?>
<turbo-frame id="search-results">
<?php endif; ?>
<?php if ($results === null): ?>
	<p>検索キーワードを入力してください。</p>
<?php else: ?>
<?php
	$resultQ = (string) ($results['q'] ?? '');
	$resultPrefName = (string) ($results['pref_name'] ?? '');
	$resultTotal = (int) ($results['total'] ?? 0);
	$resultPage = (int) ($results['page'] ?? 1);
	$resultPerPage = (int) ($results['per_page'] ?? 20);
	$resultItems = is_array($results['items'] ?? null) ? $results['items'] : [];
	$pagination = is_array($results['pagination'] ?? null) ? $results['pagination'] : [];
	$prevUrl = (string) ($pagination['prev'] ?? '');
	$nextUrl = (string) ($pagination['next'] ?? '');
	$pageCount = (int) ($pagination['page_count'] ?? 0);
?>
	<h2>検索結果: <span id="searchQuery"><?= e($resultQ) ?></span></h2>
<?php if ($resultPrefName !== ''): ?>
	<p class="search-pref-label">都道府県: <strong><?= e($resultPrefName) ?></strong></p>
<?php endif; ?>
	<p id="searchCount"><?= e($resultTotal) ?>件見つかりました</p>
<?php if ($resultTotal === 0 || $resultItems === []): ?>
	<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> 該当する放送局が見つかりませんでした。</div>
	<div class="pagination"><span>0 / 0 ページ（全 0件）</span></div>
<?php else: ?>
	<div id="searchPagination" class="pagination">
<?php if ($prevUrl !== ''): ?>
		<a class="btn small" href="<?= e($prevUrl) ?>"><i class="fa-solid fa-angle-left"></i> 前へ</a>
<?php endif; ?>
		<span> <?= e($resultPage) ?> / <?= e($pageCount) ?> ページ（全 <?= e($resultTotal) ?>件） </span>
<?php if ($nextUrl !== ''): ?>
		<a class="btn small" href="<?= e($nextUrl) ?>">次へ <i class="fa-solid fa-angle-right"></i></a>
<?php endif; ?>
	</div>
	<div id="searchStationList" class="pref-station-list">
<?php foreach ($resultItems as $item): ?>
<?= partial('components/station-tile', ['station' => $item]) ?>
<?php endforeach; ?>
	</div>
	<div id="searchPaginationBottom" class="pagination">
<?php if ($prevUrl !== ''): ?>
		<a class="btn small" href="<?= e($prevUrl) ?>"><i class="fa-solid fa-angle-left"></i> 前へ</a>
<?php endif; ?>
		<span> <?= e($resultPage) ?> / <?= e($pageCount) ?> ページ（全 <?= e($resultTotal) ?>件） </span>
<?php if ($nextUrl !== ''): ?>
		<a class="btn small" href="<?= e($nextUrl) ?>">次へ <i class="fa-solid fa-angle-right"></i></a>
<?php endif; ?>
	</div>
<?php endif; ?>
<?php endif; ?>
<?php if ($withFrame): ?>
</turbo-frame>
<?php endif; ?>
