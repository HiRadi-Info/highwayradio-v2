<?php
declare(strict_types=1);

/**
 * 利用停止理由ページ本文（V1 Router\Account\Ban 相当）。
 *
 * @var string $base
 * @var string|null $ban_reason
 * @var bool $logged_in
 */
?>
<a href="<?= e($base . '/account/login') ?>" class="btn" data-back-btn="<?= e($base . '/account/login') ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<?php if ($ban_reason !== null): ?>
<div class="alert2 error">お使いのアカウントは利用停止となりました。理由は下記のとおりです。</div>
<blockquote><?= nl2br(e($ban_reason), false) ?></blockquote>
<p>もしこの利用停止に問題・間違いがある場合は、<a href="https://forms.gle/KsRmeepkTKnCDpqH6" target="_blank" rel="noopener noreferrer">異議申し立て</a>をお願いします。</p>
<?php elseif ($logged_in): ?>
<div class="alert2 info"><?= ti_icon('info-circle') ?> お使いのアカウントは問題ありません！<br>いつもご利用してくださりありがとうございます。</div>
<?php else: ?>
<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> アカウントにログインしていません。</div>
<?php endif; ?>
