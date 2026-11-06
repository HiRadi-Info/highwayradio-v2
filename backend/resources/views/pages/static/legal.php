<?php
declare(strict_types=1);

/**
 * 利用規約 / プライバシーポリシー / 更新履歴（V1 Terms / Privacy / Version を移植）
 *
 * @var string $html Markdown を HTML 化した本文（信頼済みHTML）
 */
$html = (string) ($html ?? '');
?>
<?= raw_html($html) ?>
