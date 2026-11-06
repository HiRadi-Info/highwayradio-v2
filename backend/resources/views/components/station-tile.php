<?php
declare(strict_types=1);

/**
 * 放送局タイル（CONTRACT §6.0 stationTile）
 *
 * @var array<string,mixed> $station
 * @var bool $show_audio 音声数のアイコンを出すか（トップのトピックは V1 通り false）
 * @var string $turbo_frame 空でなければ data-turbo-frame を付ける（Turbo Frame 内から _top へ遷移させる等）
 */
$station = is_array($station ?? null) ? $station : (is_array($tile ?? null) ? $tile : []);
$showAudio = (bool) ($show_audio ?? true);
$turboFrame = (string) ($turbo_frame ?? '');

$tileId = (string) ($station['id'] ?? '');
$tileName = (string) ($station['name'] ?? '');
$tileUrl = (string) ($station['url'] ?? '');
$thumbnailUrl = (string) ($station['thumbnail_url'] ?? '');
if ($thumbnailUrl === '') {
	$thumbnailUrl = static_url('data/img/no-image.avif');
}
$numberingUrl = (string) ($station['numbering_url'] ?? '');
$roadName = (string) ($station['road_name'] ?? '');
$operatorHtml = (string) ($station['operator_html'] ?? '');
$status = (int) ($station['status'] ?? 0);
$statusText = (string) ($station['status_text'] ?? '不明');
$surveyCount = (int) ($station['survey_count'] ?? 0);
$imgCount = (int) ($station['img_count'] ?? 0);
$audioCount = (int) ($station['audio_count'] ?? 0);
?>
			<a class="tile flex" href="<?= e($tileUrl) ?>"<?php if ($tileId !== ''): ?> data-map-id="<?= e($tileId) ?>"<?php endif; ?><?php if ($turboFrame !== ''): ?> data-turbo-frame="<?= e($turboFrame) ?>"<?php endif; ?>>
				<img src="<?= e($thumbnailUrl) ?>" class="thumbnail" alt="サムネイル" loading="lazy" decoding="async">
				<div class="info flex">
					<h3><?= e($tileName) ?>局</h3>
					<div class="icon-info">
						<i class="fa-solid fa-camera"></i>
						<span><?= e($surveyCount) ?></span>
					</div>
					<div class="icon-info">
						<i class="fa-solid fa-image"></i>
						<span><?= e($imgCount) ?></span>
					</div>
					<?php if ($showAudio): ?>
					<div class="icon-info">
						<i class="fa-solid fa-microphone"></i>
						<span><?= e($audioCount) ?></span>
					</div>
					<?php endif; ?>
				</div>
				<div class="station-meta flex">
					<p class="auto-img"><?php if ($numberingUrl !== ''): ?><img src="<?= e($numberingUrl) ?>" alt="ナンバリング" class="img-radius-0"> <?php endif; ?><?= e($roadName) ?></p>
					<span class="auto-img"><?= raw_html($operatorHtml) ?></span>
					<small class="badge status-<?= e($status) ?>"><?= e($statusText) ?></small>
				</div>
			</a>
