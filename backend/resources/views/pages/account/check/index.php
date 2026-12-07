<?php
declare(strict_types=1);

/**
 * 予備調査（地図）— V1 src/router/Account/Check.php の default 分岐相当。
 *
 * @var array $page_scripts layout が <script defer> を出力する
 */
?>
<a href="<?= e(url('account')) ?>" class="btn" data-back-btn="<?= e(url('account')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<a href="<?= e(url('account.check.add')) ?>" class="btn blue"><?= ti_icon('plus') ?> データを作成</a>
<div id="map" data-detail-url="<?= e(url('account.check.edit') . '?id={id}') ?>"></div>
