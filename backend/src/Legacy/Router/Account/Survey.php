<?php
declare(strict_types = 1);
namespace Router\Account;

class Survey {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$mode = $params[0] ?? null;
		switch($mode) {
			case "add":
			case "edit": {
				$isEdit = ($mode === "edit");
				$title = $isEdit ? "編集" : "作成";
				$submitIcon = $isEdit ? "fa-pen" : "fa-plus";
				$submitText = $isEdit ? "更新" : "登録";
				$formClass = $isEdit ? "survey-edit-form" : "survey-add-form";
				$mapId = \htmlspecialchars($_GET["map"] ?? "",ENT_QUOTES,"UTF-8");
				$selectedStationInfo = "";
				if($mapId) {
					$selectedStationInfo = <<<HTML
					<span class="id-data">放送局ID: <strong>{$mapId}</strong></span>
					HTML;
				}
				$editInfo = $isEdit ? <<<HTML
				<span class="id-data">現地調査ID: <strong class="edit-id-display"></strong></span><br>
				HTML : "";
				$removeBtn = $isEdit ? <<<HTML
				<button class="btn red" type="button" data-btn="survey-remove"><i class="fa-solid fa-trash"></i> 削除</button>
				HTML : "";

				return ["現地調査 {$title}",false,<<<HTML
				<a href="{$base}/account/survey" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				{$editInfo}
				{$selectedStationInfo}
				<p>現地で撮影した<strong>写真・YouTube・メモ</strong>をアップロードします。</p>
				<form class="{$formClass}">
					<input type="hidden" name="map_id" value="{$mapId}">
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
					<button class="btn blue" type="submit"><i class="fa-solid {$submitIcon}"></i> {$submitText}</button>
					{$removeBtn}
				</form>
				HTML];
			}
			default: {
				return ["現地調査",false,<<<HTML
				<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div id="survey-map" style="height:500px;border-radius:16px;"></div>
				HTML];
			}
		}
	}
}