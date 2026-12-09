<?php
declare(strict_types=1);

$spriteFile = public_path('data/img/tabler-sprite.svg');
if (is_file($spriteFile)) {
	readfile($spriteFile);
}
