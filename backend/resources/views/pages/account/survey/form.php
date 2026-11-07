<?php
declare(strict_types=1);

/**
 * 現地調査 追加・編集フォーム — V1 src/router/Account/Survey.php 相当。
 *
 * @var bool   $is_edit
 * @var string $map_id 放送局ID（生値・必ず e() する）
 * @var string $form_class
 * @var string $submit_icon
 * @var string $submit_text
 * @var array  $page_scripts
 */
$editInfo = $is_edit
	? '<span class="id-data">現地調査ID: <strong class="edit-id-display"></strong></span><br>'
	: '';
$removeBtn = $is_edit
	? '<button class="btn red" type="button" data-btn="survey-remove"><i class="fa-solid fa-trash"></i> 削除</button>'
	: '';
$selectedStationInfo = $map_id !== ''
	? '<span class="id-data">放送局ID: <strong>' . e($map_id) . '</strong></span>'
	: '';
?>
<a href="<?= e(url('account.survey')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<?= raw_html($editInfo) ?>
<?= raw_html($selectedStationInfo) ?>
<p>現地で撮影した<strong>写真・YouTube・メモ</strong>をアップロードします。</p>
<form class="<?= e($form_class) ?>">
	<input type="hidden" name="map_id" value="<?= e($map_id) ?>">
	<fieldset class="form-section full-width">
		<legend class="section-title"><i class="fa-solid fa-calendar-check"></i> 撮影情報</legend>
		<div class="section-grid">
			<div class="input-group">
				<label for="date">撮影日 <span class="text-red">*</span></label>
				<input type="date" class="input" id="date" required>
			</div>
		</div>
	</fieldset>
	<fieldset class="form-section full-width">
		<legend class="section-title"><i class="fa-solid fa-camera-retro"></i> メディア</legend>
		<div class="input-group">
			<label for="images">画像</label>
			<input type="file" class="input" id="images" accept="image/jpeg,image/png,image/webp,image/avif,image/gif" multiple>
			<div class="preview-container image-preview-grid"></div>
		</div>
		<div class="input-group">
			<label for="youtube">YouTubeリンク</label>
			<div class="input-with-btn">
				<input type="url" class="input" id="youtube" placeholder="https://www.youtube.com/watch?v=...">
				<button type="button" class="btn small add-yt-btn"><i class="fa-solid fa-plus"></i> 追加</button>
			</div>
			<div class="yt-list"></div>
		</div>
		<div class="input-group">
			<label for="audio">音声（mp3 / m4a / ogg・最大10MB・1件につき1ファイル）</label>
			<input type="file" class="input" id="audio" accept=".mp3,.m4a,.ogg,audio/mpeg,audio/mp4,audio/ogg">
			<div class="audio-list"></div>
		</div>
	</fieldset>
	<fieldset class="form-section full-width">
		<legend class="section-title"><i class="fa-solid fa-pen-to-square"></i> メモ</legend>
		<div class="input-group" style="margin-bottom: 0;">
			<textarea id="memo" maxlength="255" placeholder="標識の状態、放送内容、気づいたことなど..." style="min-height: 120px;"></textarea>
		</div>
	</fieldset>
	<button class="btn blue" type="submit"><i class="fa-solid <?= e($submit_icon) ?>"></i> <?= e($submit_text) ?></button>
	<?= raw_html($removeBtn) ?>
</form>
