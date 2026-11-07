<?php
declare(strict_types=1);

/**
 * Basic 認証が必要なページの 401 本文（V1 Router\Unauthorized 相当）。
 *
 * @var string $base
 */
?>
<p>認証が届いてないため、渋滞が発生しています。</p>
<img src="<?= e($base . '/data/img/info/delay.svg') ?>" alt="" height="500">
