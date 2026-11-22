<?php
declare(strict_types=1);

/**
 * Tabler Icons のインライン SVG スプライト。
 *
 * 実体は scripts/build-tabler-sprite.mjs が生成する public_html/data/img/tabler-sprite.svg。
 * 各アイコンは <use href="#ti-xxx"> で参照するため、ページの <body> 先頭で一度だけ出力する。
 */
$spriteFile = public_path('data/img/tabler-sprite.svg');
if (is_file($spriteFile)) {
	readfile($spriteFile);
}
