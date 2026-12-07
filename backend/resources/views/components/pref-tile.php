<?php
declare(strict_types=1);

/**
 * 都道府県タイル（CONTRACT §6.0 prefTile）
 *
 * @var array<string,mixed> $pref
 */
$pref = is_array($pref ?? null) ? $pref : [];
$prefName = (string) ($pref['name'] ?? '');
$prefUrl = (string) ($pref['url'] ?? '');
$stationCount = (int) ($pref['station_count'] ?? 0);
$surveyedCount = (int) ($pref['surveyed_count'] ?? 0);
$prefSurveyCount = (int) ($pref['survey_count'] ?? 0);
$prefImgCount = (int) ($pref['img_count'] ?? 0);
$prefAudioCount = (int) ($pref['audio_count'] ?? 0);
$rate = max(0, min(100, (int) ($pref['rate'] ?? 0)));
$heat = max(0, min(6, (int) ($pref['heat'] ?? 0)));
$message = (string) ($pref['message'] ?? '');
$messageType = (string) ($pref['message_type'] ?? 'neutral');
if (!in_array($messageType, ['good', 'warning', 'critical', 'special', 'neutral'], true)) {
	$messageType = 'neutral';
}
// 放送局が1局もない都道府県はリンクにせず、グレーアウト表示にする
$hasStations = $stationCount > 0;
?>
<?php if ($hasStations): ?>
					<a class="tile pref-heat" href="<?= e($prefUrl) ?>" data-pref="<?= e($pref['code'] ?? '') ?>">
<?php else: ?>
					<div class="tile pref-heat is-disabled" data-pref="<?= e($pref['code'] ?? '') ?>" aria-disabled="true" title="放送局がありません">
<?php endif; ?>
						<div class="pref-heat-fill heat-<?= e($heat) ?>" style="width:<?= e($rate) ?>%"></div>
						<div class="pref-head">
							<h3><?= e($prefName) ?></h3>
							<span class="pref-rate">調査率 <?= e($rate) ?>%</span>
						</div>
						<div class="pref-status type-<?= e($messageType) ?>"><?= e($message) ?></div>
						<div class="pref-stats">
							<span title="放送局数"><?= ti_icon('list') ?> <?= e($stationCount) ?></span>
							<span title="調査済み局数"><?= ti_icon('clipboard-check') ?> <?= e($surveyedCount) ?></span>
							<span title="現地調査数"><?= ti_icon('camera') ?> <?= e($prefSurveyCount) ?></span>
							<span title="写真数"><?= ti_icon('photo') ?> <?= e($prefImgCount) ?></span>
							<span title="音声数"><?= ti_icon('microphone') ?> <?= e($prefAudioCount) ?></span>
						</div>
<?php if ($hasStations): ?>
					</a>
<?php else: ?>
					</div>
<?php endif; ?>
