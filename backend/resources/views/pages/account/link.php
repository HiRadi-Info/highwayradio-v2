<?php
declare(strict_types=1);

/**
 * リンク共有（V1 src/router/Account/Link.php の本文を移行）。
 */
?>
		<a href="<?= e(url('account')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<button class="btn blue" data-btn="add-link"><i class="fa-solid fa-plus"></i> 追加</button>
		<hr>
		<div class="link-area">
			<div class="link-header">
				<input class="input" type="search" data-search="link" placeholder="公開リンクを検索...">
			</div>
			<div class="link-container"></div>
		</div>
