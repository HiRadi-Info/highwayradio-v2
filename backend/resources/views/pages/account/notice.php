<?php
declare(strict_types=1);

/**
 * アカウント - お知らせ（V1 src/router/Account/Notice.php の本文を移行）。
 * 一覧は frontend/src/main.js が .notice-display に描画する。
 */
?>
		<a href="<?= e(url('account')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<hr>
		<div class="notice-display"></div>
