<?php
declare(strict_types=1);

/**
 * 500 Internal Server Error
 *
 * @var string $base
 */
?>
			<div class="alert2 error"><?= ti_icon('circle-x') ?> 重大なエラーが発生しました。管理者へお問い合わせください。</div>
			<p>時間をおいて再度アクセスしても解決しない場合は、<a href="<?= e($base . '/contact') ?>">お問い合わせ</a>からご連絡ください。</p>
			<p><a href="<?= e($base !== '' ? $base . '/' : '/') ?>" class="btn"><?= ti_icon('arrow-left') ?> トップページへ戻る</a></p>
