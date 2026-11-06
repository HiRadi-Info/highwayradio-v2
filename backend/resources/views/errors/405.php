<?php
declare(strict_types=1);

/**
 * 405 Method Not Allowed
 *
 * @var string $base
 */
?>
			<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> このページでは、そのリクエスト方法（メソッド）は使用できません。</div>
			<p><a href="<?= e($base !== '' ? $base . '/' : '/') ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> トップページへ戻る</a></p>
