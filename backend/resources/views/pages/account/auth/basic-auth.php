<?php
declare(strict_types=1);

/**
 * Basic 認証成功後の空ページ（V1 Router\Account\BasicAuth の成功時と同じ挙動）。
 *
 * @var string $state
 */
?>
<?php if ($state !== 'redirect'): ?>
<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> Basic-認証でログインしています。</div>
<?php endif; ?>
