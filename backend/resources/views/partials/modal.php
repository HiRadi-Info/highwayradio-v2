<?php
declare(strict_types=1);

/**
 * @var string $base
 */
?>
		<input type="checkbox" id="modal-terms" class="modal-toggle">
		<div class="modal">
			<div class="modal-content">
				<div class="modal-header">
					<h2><img src="<?= e(img_url('loading.svg')) ?>" data-loading="modal-header" alt="読み込み中" aria-label="読み込み中"> <span class="modal-title"></span></h2>
					<label for="modal-terms" class="modal-close"><?= ti_icon('x') ?></label>
				</div>
				<div class="modal-body"></div>
			</div>
		</div>
