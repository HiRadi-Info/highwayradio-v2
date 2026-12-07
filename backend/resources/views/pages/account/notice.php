<?php
declare(strict_types=1);

/**
 * アカウント - お知らせ（V1 src/router/Account/Notice.php の本文を移行）。
 * 一覧は frontend/src/main.js が .notice-display に描画する。
 */
?>
		<a href="<?= e(url('account')) ?>" class="btn" data-back-btn="<?= e(url('account')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
		<hr>
		<div class="notice-display" aria-live="polite"></div>
