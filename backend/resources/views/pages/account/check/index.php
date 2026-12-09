<?php
declare(strict_types=1);

/**
 * @var array $page_scripts
 */
?>
<a href="<?= e(url('account')) ?>" class="btn" data-back-btn="<?= e(url('account')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<a href="<?= e(url('account.check.add')) ?>" class="btn blue"><?= ti_icon('plus') ?> データを作成</a>
<div id="map" data-detail-url="<?= e(url('account.check.edit') . '?id={id}') ?>"></div>
