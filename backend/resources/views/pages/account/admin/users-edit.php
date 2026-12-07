<?php
declare(strict_types=1);

/**
 * ユーザー編集（V1 src/router/Account/Admin.php users/edit）。
 *
 * @var string|null $error
 * @var array<string,mixed>|null $user
 * @var list<array{value:int,label:string,selected:bool}> $role_options
 * @var list<array{value:int,label:string,selected:bool}> $status_options
 * @var string $back_url
 */
?>
<?php if ($error !== null): ?>
<div class="alert2 error"><?= e($error) ?></div>
<?php else: ?>
<a href="<?= e($back_url) ?>" class="btn" data-back-btn="<?= e($back_url) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<div class="user-edit-info">
	<strong>ユーザーID:</strong> <?= e($user['user_id']) ?><br>
	<strong>名前:</strong> <?= e($user['name']) ?><br>
	<strong>メール:</strong> <?= e($user['email']) ?><br>
	<strong>ポイント:</strong> <?= (int) $user['point'] ?><br>
	<strong>作成日:</strong> <?= e($user['created_at']) ?><br>
	<strong>最終ログイン:</strong> <?= e($user['last_login']) ?><br>
	<strong>最終更新:</strong> <?= e($user['updated_at']) ?>
</div><br>
<form class="admin-user-edit-form">
	<input type="hidden" name="id" value="<?= e($user['id']) ?>">
	<div class="input-group">
		<label for="role">役職</label>
		<select id="role" name="role">
			<?php foreach ($role_options as $option): ?>
			<option value="<?= (int) $option['value'] ?>"<?= $option['selected'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="input-group">
		<label for="act-status">状態</label>
		<select id="act-status" name="status">
			<?php foreach ($status_options as $option): ?>
			<option value="<?= (int) $option['value'] ?>"<?= $option['selected'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="input-group" id="ban-group" style="display: <?= e($user['ban_group_style']) ?>">
		<label for="ban">BAN理由</label>
		<textarea id="ban" name="ban" maxlength="500" placeholder="BANの理由を入力..."><?= e($user['ban']) ?></textarea>
	</div>
	<div class="input-group">
		<label for="point_adj">ポイント調整（±）</label>
		<input type="number" class="input" id="point_adj" name="point_adj" value="0" placeholder="例: 100 または -50">
	</div>
	<button class="btn blue" type="submit"><?= ti_icon('check') ?> 保存</button>
</form>
<?php endif; ?>
