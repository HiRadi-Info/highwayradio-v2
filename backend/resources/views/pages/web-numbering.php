<?php
declare(strict_types=1);

/**
 * ナンバリングジェネレーター（V1 src/router/Web/Numbering.php の HTML を移植）
 *
 * @var string $pref_options 都道府県の <option> HTML（信頼済み）
 * @var string $base
 */
$prefOptions = (string) ($pref_options ?? '');
?>
			<p>おにぎり（国道）、ヘキサ（都道府県道）、高速道路のナンバリングを生成することができます。</p>
			<div class="input-group">
				<label for="type">種類</label>
				<select id="type">
					<option>おにぎり（国道）</option>
					<option>ヘキサ（都道府県道）</option>
					<option>高速道路</option>
				</select>
			</div>
			<div class="input-group" id="pref-group" style="display:none;">
				<label for="pref">都道府県</label>
				<select id="pref">
					<option value="" selected disabled>都道府県を選択してください...</option>
<?= raw_html($prefOptions) ?>
				</select>
			</div>
			<div class="input-group">
				<label for="number">番号</label>
				<input class="input" type="text" id="number">
			</div>
			<button class="btn blue" id="generate-numbering">生成!</button>
			<hr>
			<img src="<?= e(img_url('no-image.avif')) ?>" id="preview" alt="プレビュー画像" aria-label="プレビュー画像" height="220">
