<?php
declare(strict_types=1);

/**
 * @var string $api_html
 */
$apiHtml = (string) ($api_html ?? '');
?>
<?= raw_html($apiHtml) ?>
