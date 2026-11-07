<?php
declare(strict_types=1);

/**
 * 管理パネル共通ページネーション（V1 Admin.php の $paginationHtml 相当）。
 *
 * @var string $query_string ページ番号以外のクエリ文字列
 * @var int $page
 * @var int $total_pages
 * @var int $total
 */
$paginationPrefix = $query_string !== '' ? $query_string . '&' : '';
?>
<div class="pagination">
	<?php if ($page > 1): ?>
	<a href="?<?= e($paginationPrefix) ?>page=<?= (int) ($page - 1) ?>" class="btn small"><i class="fa-solid fa-chevron-left"></i> 前へ</a>
	<?php endif; ?>
	<span><?= (int) $page ?> / <?= (int) $total_pages ?> ページ（全 <?= (int) $total ?> 件）</span>
	<?php if ($page < $total_pages): ?>
	<a href="?<?= e($paginationPrefix) ?>page=<?= (int) ($page + 1) ?>" class="btn small">次へ <i class="fa-solid fa-chevron-right"></i></a>
	<?php endif; ?>
</div>
