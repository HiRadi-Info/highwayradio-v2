<?php
declare(strict_types=1);

/**
 * コメント1件（V1 js/main.js の renderTile 相当）。
 *
 * @var array<string,mixed> $comment
 * @var bool $is_reply
 * @var bool $can_comment ログイン＋TOTP認証済みなら返信ボタンを出す
 */
$comment = is_array($comment ?? null) ? $comment : [];
$isReply = (bool) ($is_reply ?? false);
$canComment = (bool) ($can_comment ?? false);

$commentId = (string) ($comment['id'] ?? '');
$commentName = (string) ($comment['name'] ?? '');
$commentDate = (string) ($comment['date'] ?? '');
$contentHtml = (string) ($comment['content_html'] ?? '');
$userName = (string) ($comment['user_name'] ?? '');
$userUrl = (string) ($comment['user_url'] ?? '');
$avatarUrl = (string) ($comment['avatar_url'] ?? '');
$hidden = (bool) ($comment['hidden'] ?? false);
$canDelete = (bool) ($comment['can_delete'] ?? false);
?>
<div class="tile"<?= $commentId !== '' ? ' data-comment-id="' . e($commentId) . '"' : '' ?>>
	<?php if ($isReply): ?>
		<p class="text-gray comment-reply-label"><?= ti_icon('corner-up-left') ?> 返信</p>
	<?php endif; ?>
	<h3 data-toc-ignore><?= e($commentName) ?></h3>
	<p><?= raw_html($contentHtml) ?></p>
	<hr>
	<p class="text-gray">
		<?php if ($hidden || $userName === ''): ?>
			<small>非公開ユーザー</small>
		<?php elseif ($userUrl !== ''): ?>
			<a href="<?= e($userUrl) ?>" class="auto-img">
				<?php if ($avatarUrl !== ''): ?><img src="<?= e($avatarUrl) ?>" class="user-icon-small" alt="アバター" loading="lazy"><?php endif; ?>
				<?= e($userName) ?>
			</a>
		<?php else: ?>
			<?= e($userName) ?>
		<?php endif; ?>
		- <?= e($commentDate) ?>
		<?php if ($canComment && $commentId !== ''): ?>
			/ <button type="button" class="comment-reply-btn" data-reply-to="<?= e($commentId) ?>" data-reply-name="<?= e($commentName) ?>"><?= ti_icon('corner-up-left') ?> 返信</button>
		<?php endif; ?>
	</p>
	<?php if ($canDelete && $commentId !== ''): ?>
		<button type="button" class="btn small red" data-btn="delete-comment" data-id="<?= e($commentId) ?>"><?= ti_icon('trash') ?> 削除</button>
	<?php endif; ?>
</div>
