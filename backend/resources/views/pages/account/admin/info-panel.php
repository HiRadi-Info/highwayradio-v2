<?php
declare(strict_types=1);

/**
 * 管理パネル - 情報板カスタマイズ。
 *
 * 行の描画は act.js が担当する（template を複製し、下の JSON から初期値を入れる）。
 *
 * @var array<int,list<array{desc1:string,desc2:string,icon:string,foreground:string,center1:bool,center2:bool}>> $panels
 * @var array<int,string> $titles
 * @var list<string> $icons
 * @var string $panel_data_json
 * @var string $fingerprints_json
 * @var bool $saved
 * @var string $base
 * @var string $page_url
 * @var string $save_url
 * @var string $top_url
 */
$panels = is_array($panels ?? null) ? $panels : [];
$titles = is_array($titles ?? null) ? $titles : [];
$icons = is_array($icons ?? null) ? $icons : [];
$saved = !empty($saved);
$previewStyle = "min-height:1.8em;margin-top:6px;padding:5px 10px;border-radius:6px;background:#000000;color:#fff;font-family:'DotGothic16',sans-serif;font-size:17px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;";
?>
<a href="<?= e(url('account.admin')) ?>" class="btn" data-back-btn="<?= e(url('account.admin')) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
<hr>
<?php if ($saved): ?>
<div class="alert2 success"><?= ti_icon('circle-check') ?> 情報板を保存しました。トップページに反映されています。</div>
<?php endif; ?>
<div class="alert2 info">
	<strong><?= ti_icon('news') ?> 情報板カスタマイズ</strong><br>
	トップページの「情報板」4枚分の内容と見出しを編集できます。保存するとトップページにすぐ反映されます。<br>
	文字には <code>[color=red]赤[/color]</code>、<code>[color=orange]オレンジ[/color]</code>、<code>[color=white]白[/color]</code> などの色タグが使えます。行の順番は ↑ / ↓ で入れ替えられます。
</div>
<form class="info-panel-admin-form" data-info-panel-admin
	data-save-url="<?= e($save_url) ?>"
	data-page-url="<?= e($page_url) ?>"
	data-fingerprints="<?= e($fingerprints_json) ?>">
	<script type="application/json" data-info-panel-data><?= raw_html($panel_data_json) ?></script>
	<div style="display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin:16px 0;">
		<p style="margin:0;">各パネルを編集してから保存してください。</p>
		<div style="display:flex;gap:8px;flex-wrap:wrap;">
			<a class="btn light" href="<?= e($top_url) ?>" target="_blank" rel="noopener"><?= ti_icon('external-link') ?> トップで確認</a>
			<button class="btn blue" type="submit" data-info-save><?= ti_icon('device-floppy') ?> 保存</button>
		</div>
	</div>

	<div style="display:grid;gap:16px;">
<?php for ($index = 1; $index <= 4; $index++): ?>
		<section class="tile" data-info-panel="<?= $index ?>">
			<h2 style="margin-top:0;"><?= ti_icon('news') ?> パネル<?= $index ?></h2>
			<div class="input-group">
				<label class="input-label" for="info-panel-title-<?= $index ?>">見出し</label>
				<input type="text" class="input" id="info-panel-title-<?= $index ?>" data-info-title maxlength="<?= \App\Repository\InfoPanelRepository::MAX_TITLE_LENGTH ?>" value="<?= e($titles[$index] ?? '') ?>" placeholder="空にすると既定の見出しに戻ります">
			</div>
			<div data-info-rows class="info-panel-admin-rows"></div>
			<p data-info-empty style="color:#888;margin:8px 0;">まだエントリがありません。「行を追加」から作成してください。</p>
			<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:8px;">
				<button type="button" class="btn light" data-info-add><?= ti_icon('plus') ?> 行を追加</button>
				<small style="color:#888;">最大 <?= \App\Repository\InfoPanelRepository::MAX_ENTRIES ?> 件。空行は保存されません。</small>
			</div>
		</section>
<?php endfor; ?>
	</div>

	<div style="display:flex;gap:8px;align-items:center;justify-content:flex-end;margin:16px 0;">
		<button class="btn blue" type="submit" data-info-save><?= ti_icon('device-floppy') ?> 保存</button>
	</div>
</form>

<template data-info-row-template>
	<div class="sub-section info-panel-admin-row" data-info-row>
		<div class="span-all" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
			<strong data-info-row-number>1</strong>
			<div style="display:flex;gap:4px;">
				<button type="button" class="btn light icon-only" data-info-up title="上へ移動" aria-label="上へ移動"><?= ti_icon('chevron-up') ?></button>
				<button type="button" class="btn light icon-only" data-info-down title="下へ移動" aria-label="下へ移動"><?= ti_icon('chevron-down') ?></button>
				<button type="button" class="btn outline red icon-only" data-info-remove title="この行を削除" aria-label="この行を削除"><?= ti_icon('trash') ?></button>
			</div>
		</div>
		<div class="input-group">
			<label class="input-label">1行目（上段）</label>
			<input type="text" class="input" data-info-desc1 maxlength="<?= \App\Repository\InfoPanelRepository::MAX_DESC_LENGTH ?>" placeholder="例: [color=white]現地調査[/color]" aria-label="1行目（上段）" autocomplete="off">
			<div data-info-preview1 style="<?= e($previewStyle) ?>"></div>
		</div>
		<div class="input-group">
			<label class="input-label">2行目（下段）</label>
			<input type="text" class="input" data-info-desc2 maxlength="<?= \App\Repository\InfoPanelRepository::MAX_DESC_LENGTH ?>" placeholder="例: [color=yellow]荒らし発見[/color]" aria-label="2行目（下段）" autocomplete="off">
			<div data-info-preview2 style="<?= e($previewStyle) ?>"></div>
		</div>
		<div class="input-group">
			<label class="input-label">アイコン</label>
			<div style="display:flex;align-items:center;gap:8px;">
				<img data-info-icon-preview alt="" style="width:36px;height:48px;object-fit:contain;image-rendering:pixelated;display:none;">
				<select class="input" data-info-icon aria-label="アイコン">
					<option value="">なし</option>
<?php foreach ($icons as $icon): ?>
					<option value="<?= e($icon) ?>"><?= e($icon) ?></option>
<?php endforeach; ?>
				</select>
			</div>
		</div>
		<div class="input-group">
			<label class="input-label">前景画像（点滅する色付き画像）</label>
			<select class="input" data-info-foreground aria-label="前景画像">
				<option value="">なし</option>
				<option value="2">2（オレンジ系）</option>
				<option value="3">3（赤系）</option>
			</select>
		</div>
		<div class="span-all" style="display:flex;gap:16px;flex-wrap:wrap;">
			<label><input type="checkbox" data-info-center1> 1行目を中央寄せ</label>
			<label><input type="checkbox" data-info-center2> 2行目を中央寄せ</label>
		</div>
	</div>
</template>
