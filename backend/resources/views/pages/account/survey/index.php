<?php
declare(strict_types=1);

/**
 * 現地調査（地図）— V1 src/router/Account/Survey.php の default 分岐相当。
 *
 * @var array $page_scripts layout が <script defer> を出力する
 */
?>
<a href="<?= e(url('account')) ?>" class="btn" data-back-btn="<?= e(url('account')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<div id="survey-map" style="height:500px;border-radius:16px;"></div>
