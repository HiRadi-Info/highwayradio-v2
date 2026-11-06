<?php
declare(strict_types=1);

/**
 * 資料一覧（V1 src/router/Docs.php の listPage を移植）
 *
 * @var array<int,array<string,mixed>> $docs docsCard[]（CONTRACT §6.0）
 * @var array<int,string> $tags
 * @var array<string,mixed> $query クエリ文字列（共有変数）
 * @var string $base
 */
$docs = is_array($docs ?? null) ? $docs : [];
$tags = is_array($tags ?? null) ? $tags : [];
$queryParams = is_array($query ?? null) ? $query : [];

$docsQ = trim((string) ($queryParams['q'] ?? ''));
$docsTag = trim((string) ($queryParams['tag'] ?? ''));
$docsSort = (string) ($queryParams['sort'] ?? 'updated');
if (!in_array($docsSort, ['updated', 'new', 'likes', 'title'], true)) {
	$docsSort = 'updated';
}

$docsListUrl = static function (array $overrides) use ($base, $docsQ, $docsTag, $docsSort): string {
	$params = ['q' => $docsQ, 'tag' => $docsTag, 'sort' => $docsSort];
	foreach ($overrides as $key => $value) {
		if ($value === null) {
			unset($params[$key]);
		} else {
			$params[$key] = (string) $value;
		}
	}
	$params = array_filter($params, static fn (string $value): bool => $value !== '' && $value !== 'updated');
	return $base . '/docs' . ($params !== [] ? '?' . http_build_query($params) : '');
};

$docsTotal = count($docs);
$docsRootUrl = $base . '/docs';
$sortDefs = ['updated' => '更新順', 'new' => '新着順', 'likes' => 'いいね順', 'title' => 'タイトル順'];
?>
			<div class="docs-index">
				<form class="docs-search" method="get" action="<?= e($docsRootUrl) ?>" role="search">
					<div class="docs-search-input">
						<i class="fa-solid fa-magnifying-glass"></i>
						<input type="search" name="q" value="<?= e($docsQ) ?>" placeholder="タイトル・本文・投稿者・タグで検索" aria-label="資料を検索">
<?php if ($docsTag !== ''): ?>
						<input type="hidden" name="tag" value="<?= e($docsTag) ?>">
<?php endif; ?>
<?php if ($docsSort !== 'updated'): ?>
						<input type="hidden" name="sort" value="<?= e($docsSort) ?>">
<?php endif; ?>
					</div>
					<button type="submit" class="btn blue">検索</button>
				</form>
				<div class="docs-sort">並び替え:
<?php foreach ($sortDefs as $sortKey => $sortLabel): ?>
					<a class="docs-sort-item<?= $sortKey === $docsSort ? ' is-active' : '' ?>" href="<?= e($docsListUrl(['sort' => $sortKey])) ?>"><?= e($sortLabel) ?></a>
<?php endforeach; ?>
				</div>
				<p class="docs-result"><?= $docsTotal > 0 ? e($docsTotal . '件') . ' の資料' : '0件' ?><?= $docsQ !== '' ? '（検索: ' . e($docsQ) . '）' : '' ?></p>
<?php if ($tags !== []): ?>
				<div class="docs-tags">
<?php foreach ($tags as $tagName): ?>
					<a class="docs-tag<?= $tagName === $docsTag ? ' is-active' : '' ?>" href="<?= e($docsListUrl(['tag' => $tagName])) ?>">#<?= e($tagName) ?></a>
<?php endforeach; ?>
				</div>
<?php endif; ?>
				<div class="docs-cards">
<?php if ($docs === []): ?>
					<p class="docs-empty"><i class="fa-solid fa-folder-open"></i> 資料が見つかりませんでした。</p>
<?php else: ?>
<?php foreach ($docs as $doc): ?>
<?= partial('components/docs-card', ['doc' => $doc]) ?>
<?php endforeach; ?>
<?php endif; ?>
				</div>
			</div>
