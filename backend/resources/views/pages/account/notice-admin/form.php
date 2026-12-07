<?php
declare(strict_types=1);

/**
 * お知らせ作成・編集（V1 src/router/Account/Notice/Admin.php add/edit）。
 *
 * @var string $form_title
 * @var array{id:string,title:string,type:string,content:string,for:string} $notice
 * @var list<array{value:string,label:string,selected:bool}> $type_options
 * @var list<array{value:string,label:string,selected:bool}> $for_options
 * @var string $back_url
 */
?>
<a href="<?= e($back_url) ?>" class="btn" data-back-btn="<?= e($back_url) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<form class="notice-form">
	<input type="hidden" name="id" value="<?= e($notice['id']) ?>">
	<div class="input-group">
		<label for="title">タイトル</label>
		<input type="text" class="input" id="noticeTitle" value="<?= e($notice['title']) ?>" required>
	</div>
	<div class="input-group">
		<label for="type">種類</label>
		<select id="noticeType">
			<?php foreach ($type_options as $option): ?>
			<option value="<?= e($option['value']) ?>"<?= $option['selected'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="input-group">
		<label for="noticeFor">対象</label>
		<select id="noticeFor">
			<?php foreach ($for_options as $option): ?>
			<option value="<?= e($option['value']) ?>"<?= $option['selected'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
			<?php endforeach; ?>
		</select>
		<small>「アカウント向け」はログイン後のお知らせ一覧に、「一般公開」はトップページ・/notice に表示されます。</small>
	</div>
	<div class="input-group">
		<label for="noticeContent">内容</label>
		<small>本文では HTML（太字・箇条書き・リンク・表など）が使えます。許可されていない要素・属性（script / iframe / style 等）は保存時に自動で除去されます。HTML を含めて 60,000 バイト（日本語で約2万字）まで。</small>
		<textarea id="noticeContent" rows="16"><?= e($notice['content']) ?></textarea>
	</div>
	<button class="btn blue" type="submit"><?= ti_icon('check') ?> 保存</button>
</form>
