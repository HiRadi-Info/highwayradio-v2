<?php
declare(strict_types=1);

/**
 * 編集者アバター（V1 の .edit-avatars を移植）
 *
 * - 通常ユーザーは /user/{user_id} へのリンク
 * - 全部非公開（14）のユーザーはリンクなし（data-user のみ。クリックでユーザーカード）
 *
 * @var array<int,array{user_id?:string,name?:string,hidden?:bool,img_url?:string,user_url?:string}> $editors
 * @var bool $more 他にも編集者がいる場合 true
 */
$editors = is_array($editors ?? null) ? $editors : [];
$more = (bool) ($more ?? false);

$rows = [];
foreach ($editors as $editor) {
	if (!is_array($editor)) {
		continue;
	}
	$userId = (string) ($editor['user_id'] ?? '');
	if ($userId === '') {
		continue;
	}
	$rows[] = [
		'user_id' => $userId,
		'name' => (string) ($editor['name'] ?? ''),
		'hidden' => (bool) ($editor['hidden'] ?? false),
		'img_url' => (string) ($editor['img_url'] ?? ''),
		'user_url' => (string) ($editor['user_url'] ?? ''),
	];
}
?>
<?php if ($rows !== []): ?>
<span class="edit-avatars" aria-label="編集者">
<?php foreach ($rows as $editor): ?>
<?php if ($editor['hidden']): ?>
<span class="edit-avatar" data-user="<?= e($editor['user_id']) ?>"><img src="<?= e($editor['img_url']) ?>" class="user-icon-small" alt="<?= e($editor['name']) ?>" loading="lazy"></span>
<?php else: ?>
<a class="edit-avatar" href="<?= e($editor['user_url']) ?>" data-user="<?= e($editor['user_id']) ?>"><img src="<?= e($editor['img_url']) ?>" class="user-icon-small" alt="<?= e($editor['name']) ?>" loading="lazy"></a>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($more): ?><span class="edit-avatars-more" title="他にも編集者がいます">…</span><?php endif; ?>
</span>
<?php endif; ?>
