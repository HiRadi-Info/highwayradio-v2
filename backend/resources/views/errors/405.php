<?php
declare(strict_types=1);

/**
 * 405 Method Not Allowed
 *
 * @var string $base
 */
?>
			<div class="alert2 error"><?= ti_icon('circle-x') ?> このページでは、そのリクエスト方法は使用できません。</div>
			<p><a href="<?= e($base !== '' ? $base . '/' : '/') ?>" class="btn"><?= ti_icon('arrow-left') ?> トップページへ戻る</a></p>
