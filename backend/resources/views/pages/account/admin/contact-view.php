<?php
declare(strict_types=1);

/**
 * 問い合わせ表示（V1 src/router/Account/Admin.php contact/view）。
 *
 * @var string|null $error
 * @var string $encoded_name
 * @var string $content
 * @var array{email:string,name:string,title:string,admin_name:string,role_label:string}|null $reply
 */
?>
<?php if ($error !== null): ?>
<div class="alert2 error"><?= e($error) ?></div>
<?php else: ?>
<a href="<?= e(url('account.admin.contact')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<button class="btn small red" data-contact-delete="<?= e($encoded_name) ?>" style="margin-left: 8px;"><i class="fa-solid fa-trash"></i> 削除</button>
<hr>
<h3><i class="fa-solid fa-file-lines"></i> 問い合わせ内容</h3>
<pre><?= e($content) ?></pre>
<?php if ($reply !== null): ?>
<hr>
<h3><i class="fa-solid fa-reply"></i> 返信</h3>
<form class="contact-reply-form">
	<input type="hidden" name="file" value="<?= e($encoded_name) ?>">
	<div class="input-group">
		<label>送信先</label>
		<input type="text" class="input" value="<?= e($reply['name']) ?> &lt;<?= e($reply['email']) ?>&gt;" readonly>
	</div>
	<div class="input-group">
		<label for="reply-subject">件名</label>
		<input type="text" id="reply-subject" name="subject" class="input" value="Re: <?= e($reply['title']) ?>" maxlength="200">
	</div>
	<div class="input-group">
		<p>
			<?= e($reply['name']) ?> 様<br>
			送信者: <?= e($reply['admin_name']) ?> (<?= e($reply['role_label']) ?>)<br><br>
			お問い合わせいただきありがとうございます。<br>
			以下、ご連絡いたします。<br><br>
			━━━━━━━━━━━━━━━━━━━━<br>
		</p>
		<textarea name="body" class="input" rows="8" placeholder="返信内容を入力..."></textarea>
		<p>
			━━━━━━━━━━━━━━━━━━━━<br><br>
			© 2026 ハイウェイラジオ 情報まとめ.
		</p>
	</div>
	<button type="submit" class="btn blue"><i class="fa-solid fa-paper-plane"></i> 送信</button>
</form>
<?php else: ?>
<hr>
<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> この問い合わせにはメールアドレスが含まれていないため、返信できません。</div>
<?php endif; ?>
<?php endif; ?>
