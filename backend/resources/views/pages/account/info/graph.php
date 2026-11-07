<?php
declare(strict_types=1);

/**
 * アカウント - 貢献度（V1 src/router/Account/Info.php の graph() を移行）。
 *
 * @var int $total
 * @var int $survey
 * @var int $check
 * @var int $comment
 * @var string $contribution_html
 */
?>
		<h2 class="account-page-title"><i class="fa-solid fa-chart-column"></i> 貢献度</h2>
		<hr>
		<p>過去1年の貢献（<strong><?= (int) $total ?></strong> 件）</p>
		<div class="contrib-summary">
			<span class="badge status-0"><i class="fa-solid fa-camera"></i> 現地調査 <?= (int) $survey ?> 件</span>
			<span class="badge status-1"><i class="fa-solid fa-pen-to-square"></i> 予備調査 <?= (int) $check ?> 件</span>
			<span class="badge status-2"><i class="fa-solid fa-comments"></i> コメント <?= (int) $comment ?> 件</span>
		</div>
		<?= raw_html($contribution_html) ?>
		<small>
			※ 集計対象: 現地調査・予備調査の新規作成/編集、コメント投稿（お気に入りは含みません）。<br>
			※ 色は濃いほどその日の貢献が多いことを表します（0 / 1 / 2〜3 / 4〜6 / 7件以上）。
		</small>
