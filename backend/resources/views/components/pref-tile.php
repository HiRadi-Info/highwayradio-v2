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
$rate = max(0, min(100, (int) ($pref['rate'] ?? 0)));
$heat = max(0, min(6, (int) ($pref['heat'] ?? 0)));
$message = (string) ($pref['message'] ?? '');
$messageType = (string) ($pref['message_type'] ?? 'neutral');
if (!in_array($messageType, ['good', 'warning', 'critical', 'special', 'neutral'], true)) {
	$messageType = 'neutral';
}
?>
					<a class="tile pref-heat" href="<?= e($prefUrl) ?>" data-pref="<?= e($pref['code'] ?? '') ?>">
						<div class="pref-heat-fill heat-<?= e($heat) ?>" style="width:<?= e($rate) ?>%"></div>
						<div class="pref-head">
							<h3><?= e($prefName) ?></h3>
							<span class="pref-rate">調査率 <?= e($rate) ?>%</span>
						</div>
						<div class="pref-status type-<?= e($messageType) ?>"><?= e($message) ?></div>
						<div class="pref-stats">
							<span title="放送局数"><i class="fa-solid fa-list-ul"></i> <?= e($stationCount) ?></span>
							<span title="調査済み局数"><i class="fa-solid fa-clipboard-check"></i> <?= e($surveyedCount) ?></span>
						</div>
					</a>
