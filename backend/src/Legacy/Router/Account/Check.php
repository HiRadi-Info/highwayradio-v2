<?php
declare(strict_types = 1);
namespace Router\Account;

class Check {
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
				$formClass = $isEdit ? "check-edit-form" : "check-add-form";
				$editInfo = $isEdit ? <<<HTML
				<p class="id-data"><strong class="edit-id-display"></strong></p>
				HTML : "";

				$roadList = [];
				$csvFile = \HWR_ROOT."/data/public/road_list.csv";
				if(\file_exists($csvFile)) {
					$handle = \fopen($csvFile,"r");
					while(($row = \fgetcsv($handle, null, ",", "\"", "" )) !== false) {
						if(\count($row) >= 2) {
							$code = \trim($row[0]);
							$name = \trim($row[1]);
							$roadList[] = ["code" => $code,"name" => $name];
						}
					}
					\fclose($handle);
				}
				$roadOptions = "<option value=\"\" selected disabled>選択してください...</option>";
				$roadOptions .= "<option value=\"__other__\">その他（直接入力）</option>";
				foreach($roadList as $road) {
					$code = $road["code"];
					$name = $road["name"];
					$roadOptions .= "
					<option value=\"{$code}\" data-name=\"{$name}\"><img src=\"{$base}/api/web/numbering?number={$code}\" loading=\"lazy\"> {$name}</option>";
				}
				
				return ["予備調査 {$title}",false,<<<HTML
				<a href="{$base}/account/check" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				{$editInfo}
				<p>
					最低限、<strong>局名・管理会社・道路名・都道府県</strong>を入力すると「仮データ」として登録されます。<br>
					ラインエディターを操作する際、<strong>上り線と下り線を間違えないよう</strong>十分に気を付けてください。
				</p>
				<form class="{$formClass}">
					<div class="line-editors-container full-width">
						<div class="line-editor-block">
							<div id="map-editor" class="line-editor-map"></div>
							<input type="hidden" id="line_up" name="line_up">
							<input type="hidden" id="line_down" name="line_down">
						</div>
					</div>
					<fieldset class="form-section full-width">
						<legend class="section-title"><i class="fa-solid fa-circle-info"></i> 基本情報</legend>
						<div class="section-grid">
							<div class="input-group">
								<label for="name">局名 <span class="text-red">*</span></label>
								<input type="text" class="input" id="name" maxlength="15" required>
							</div>
							<div class="input-group">
								<label for="operator">管理会社 <span class="text-red">*</span></label>
								<select id="operator" required>
									<button type="button"><selectedcontent></selectedcontent></button>
									<option selected disabled value="">選択してください...</option>
									<optgroup label="NEXCO東日本">
										<option value="e-nexco-1"><img src="/data/img/E_NEXCO_2.avif" loading="lazy"> 北海道</option>
										<option value="e-nexco-2"><img src="/data/img/E_NEXCO_2.avif" loading="lazy"> 新潟</option>
										<option value="e-nexco-3"><img src="/data/img/E_NEXCO_2.avif" loading="lazy"> 仙台</option>
										<option value="e-nexco-4"><img src="/data/img/E_NEXCO_2.avif" loading="lazy"> 岩槻</option>
									</optgroup>
									<optgroup label="NEXCO中日本">
										<option value="c-nexco-1"><img src="/data/img/C_NEXCO_2.avif" loading="lazy"> 川崎</option>
										<option value="c-nexco-2"><img src="/data/img/C_NEXCO_2.avif" loading="lazy"> 八王子</option>
										<option value="c-nexco-3"><img src="/data/img/C_NEXCO_2.avif" loading="lazy"> 一宮</option>
										<option value="c-nexco-4"><img src="/data/img/C_NEXCO_2.avif" loading="lazy"> 金沢</option>
									</optgroup>
									<optgroup label="NEXCO西日本">
										<option value="w-nexco-1"><img src="/data/img/W_NEXCO_2.avif" loading="lazy"> 吹田</option>
										<option value="w-nexco-2"><img src="/data/img/W_NEXCO_2.avif" loading="lazy"> 四国</option>
										<option value="w-nexco-3"><img src="/data/img/W_NEXCO_2.avif" loading="lazy"> 中国</option>
										<option value="w-nexco-4"><img src="/data/img/W_NEXCO_2.avif" loading="lazy"> 九州</option>
									</optgroup>
									<optgroup label="その他">
										<option value="mlit">国土交通省</option>
										<option value="nagoya">名古屋高速</option>
										<option value="hanshin">阪神高速</option>
										<option value="pref">都道府県警察（廃止）</option>
										<option value="honshi">本四路側（廃止）</option>
										<option value="fukuoka">福岡高速（廃止）</option>
										<option value="other">その他</option>
										<option value="unknown">不明</option>
									</optgroup>
								</select>
							</div>
							<div class="input-group">
								<label for="road_select">所属道路 <span class="text-red">*</span></label>
								<select id="road_select" class="input">
									<button type="button"><selectedcontent></selectedcontent></button>
									{$roadOptions}
								</select>
							</div>
							<div class="input-group">
								<label for="pref">都道府県 <span class="text-red">*</span></label>
								<select id="pref" required>
									<option selected disabled value="">選択してください...</option>
								</select>
							</div>
							<div class="input-group" id="road_custom_group" style="display:none;">
								<label for="road_code">ナンバリング <span class="text-red">*</span> <span data-click-numbering><i class="fa-solid fa-circle-question"></i></span></label>
								<input type="text" class="input" id="road_code" maxlength="15" placeholder="例: E1">
							</div>
							<div class="input-group" id="road_custom_group_name" style="display:none;">
								<label for="road_name">道路名 <span class="text-red">*</span></label>
								<input type="text" class="input" id="road_name" maxlength="15" placeholder="例: 東名高速道路">
							</div>

							<div class="input-group">
								<label for="status">状態</label>
								<select id="status">
									<option selected value="0">運用中</option>
									<option value="1">準備中</option>
									<option value="2">休止中</option>
									<option value="-1">廃止</option>
									<option value="3">統合</option>
									<option value="-2">不明</option>
								</select>
							</div>
							<div class="input-group">
								<label for="cable">漏洩同軸ケーブル設置位置</label>
								<select id="cable">
									<option selected value="">不明</option>
									<option value="0">中央分離帯</option>
									<option value="1">路肩</option>
									<option value="2">中央分離帯＋路肩</option>
									<option value="3">その他</option>
								</select>
							</div>
						</div>
						<div class="input-group" style="margin-top: 15px; margin-bottom: 0;">
							<label for="description">説明</label>
							<textarea id="description" maxlength="1000" placeholder="標識の特徴や放送内容のメモなど..."></textarea>
						</div>
					</fieldset>
					<fieldset class="form-section full-width">
						<legend class="section-title"><i class="fa-solid fa-microchip"></i> 世代・設備情報</legend>
						<div class="generation-split">
							<div class="sub-section sub-section-up">
								<h4 class="sub-title">⬆ 上り線</h4>
								<div class="input-group">
									<label for="generation">世代（標識）</label>
									<select id="generation">
										<option selected value="">非分類・不明</option>
										<option value="1">初代</option>
										<option value="2">第2世代</option>
										<option value="3">第3世代</option>
										<option value="4">第4世代</option>
										<option value="5">第5世代</option>
										<option value="99">なし</option>
									</select>
								</div>
								<div class="input-group" style="margin-bottom: 0;">
									<label for="generation2">世代（電光掲示板）</label>
									<select id="generation2">
										<option selected value="">非分類・不明</option>
										<option value="1">初代</option>
										<option value="2">第2世代</option>
										<option value="3">第3世代</option>
										<option value="4">第4世代</option>
										<option value="5">第5世代</option>
										<option value="88">路側情報板（縦）</option>
										<option value="89">路側情報板（横）</option>
										<option value="99">なし</option>
									</select>
								</div>
							</div>
							<div class="sub-section sub-section-down">
								<h4 class="sub-title">⬇ 下り線</h4>
								<div class="input-group">
									<label for="generation_2">世代（標識）</label>
									<select id="generation_2">
										<option selected value="">非分類・不明</option>
										<option value="1">初代</option>
										<option value="2">第2世代</option>
										<option value="3">第3世代</option>
										<option value="4">第4世代</option>
										<option value="5">第5世代</option>
										<option value="99">なし</option>
									</select>
								</div>
								<div class="input-group" style="margin-bottom: 0;">
									<label for="generation2_2">世代（電光掲示板）</label>
									<select id="generation2_2">
										<option selected value="">非分類・不明</option>
										<option value="1">初代</option>
										<option value="2">第2世代</option>
										<option value="3">第3世代</option>
										<option value="4">第4世代</option>
										<option value="5">第5世代</option>
										<option value="88">路側情報板（縦）</option>
										<option value="89">路側情報板（横）</option>
										<option value="99">なし</option>
									</select>
								</div>
							</div>
						</div>
					</fieldset>
					<fieldset class="form-section full-width">
						<legend class="section-title"><i class="fa-solid fa-road"></i> 区間・年代情報</legend>
						<div class="section-grid">
							<div class="input-group">
								<label for="kp1">始まりキロポスト</label>
								<input type="text" class="input" id="kp1" placeholder="例: 123.4">
							</div>
							<div class="input-group">
								<label for="kp2">終わりキロポスト</label>
								<input type="text" class="input" id="kp2" placeholder="例: 126.5">
							</div>
							<div class="input-group">
								<label for="ic1">始まり施設</label>
								<input type="text" class="input" id="ic1" maxlength="25" placeholder="例: 横浜町田IC">
							</div>
							<div class="input-group">
								<label for="ic2">終わり施設</label>
								<input type="text" class="input" id="ic2" maxlength="25" placeholder="例: 厚木IC">
							</div>
							<div class="input-group">
								<label for="started_at">放送開始年</label>
								<input type="text" inputmode="numeric" maxlength="4" class="input" id="started_at">
							</div>
							<div class="input-group">
								<label for="closed_at">放送終了年</label>
								<input type="text" inputmode="numeric" maxlength="4" class="input" id="closed_at">
							</div>
							<div class="input-group">
								<label for="updated_at_map">場所更新年</label>
								<input type="text" inputmode="numeric" maxlength="4" class="input" id="updated_at_map">
							</div>
							<div class="input-group" id="move-group" style="display:none">
								<label for="move_id">統合先ID</label>
								<input type="text" class="input" id="move_id" maxlength="36" placeholder="統合先の局ID">
							</div>
						</div>
					</fieldset>

					<button class="btn blue" type="submit"><i class="fa-solid {$submitIcon}"></i> {$submitText}</button>
				</form>
				HTML];
			}
			default: {
				return ["予備調査",false,<<<HTML
				<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<a href="{$base}/account/check/add" class="btn blue"><i class="fa-solid fa-plus"></i> データを作成</a>
				<div id="map" data-detail-url="{$base}/account/check/edit?id={id}"></div>
				HTML];
			}
		}
	}
}