<?php
declare(strict_types=1);

/**
 * モーダル（V1 index.php の #modal-terms を移植。frontend-ui の JS が操作する）
 *
 * @var string $base
 */
?>
		<input type="checkbox" id="modal-terms" class="modal-toggle">
		<div class="modal">
			<div class="modal-content">
				<div class="modal-header">
					<h2><img src="<?= e(img_url('loading.svg')) ?>" data-loading="modal-header" alt="読み込み中" aria-label="読み込み中"> <span class="modal-title"></span></h2>
					<label for="modal-terms" class="modal-close"><i class="fa-solid fa-xmark"></i></label>
				</div>
				<div class="modal-body"></div>
			</div>
		</div>
