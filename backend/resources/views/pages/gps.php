<?php
declare(strict_types=1);

/**
 * GPS記録詳細（V1 src/router/Gps.php の HTML 描画を移植）
 *
 * 公開ページのためアカウント情報は含めない。
 *
 * @var array<string,mixed> $record
 *   station_name / station_url(または detail_url) / road_code / road_name /
 *   heard(int) / heard_label / started_at / ended_at / point_count /
 *   distance_text / created_at / google_maps_url / points_json
 * @var string $base
 */
$record = is_array($record ?? null) ? $record : [];

$stationName = (string) ($record['station_name'] ?? ($record['map_name'] ?? '不明な局'));
$detailUrl = (string) ($record['station_url'] ?? ($record['detail_url'] ?? ''));
$roadCode = (string) ($record['road_code'] ?? '');
$roadName = (string) ($record['road_name'] ?? '高速道路');
$heard = isset($record['heard']) && $record['heard'] !== null ? (int) $record['heard'] : -1;
$startedAt = (string) ($record['started_at'] ?? '');
$endedAt = (string) ($record['ended_at'] ?? '');
$pointCount = (int) ($record['point_count'] ?? 0);
$distanceText = (string) ($record['distance_text'] ?? '距離データなし');
$createdAt = (string) ($record['created_at'] ?? '');
$googleMapsUrl = (string) ($record['google_maps_url'] ?? 'https://www.google.com/maps/');
$pointsJson = (string) ($record['points_json'] ?? '[]');

if ($startedAt === '') {
	$startedAt = '—';
}
if ($endedAt === '') {
	$endedAt = '—';
}
if ($createdAt === '') {
	$createdAt = '—';
}
if ($distanceText === '') {
	$distanceText = '距離データなし';
}

$heardBadge = $heard === 1
	? '<span class="badge status-0">放送していた</span>'
	: '<span class="badge status-2">放送していなかった</span>';
$backUrl = $base . '/map';
?>
			<p>
				<a href="<?= e($backUrl) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<a href="<?= e($googleMapsUrl) ?>" class="btn light" target="_blank" rel="noopener noreferrer">Google マップで開く <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
			</p>
			<hr>
			<div class="detail-grid">
				<div class="detail-section">
					<h2>基本情報</h2>
					<table>
						<tr><th>放送局</th><td><?php if ($detailUrl !== ''): ?><a href="<?= e($detailUrl) ?>"><?= e($stationName) ?>局</a><?php else: ?><?= e($stationName) ?>局<?php endif; ?></td></tr>
						<tr><th>道路名</th><td><?= e($roadCode) ?> <?= e($roadName) ?></td></tr>
						<tr><th>放送の状況</th><td><?= raw_html($heardBadge) ?></td></tr>
						<tr><th>計測開始</th><td><?= e($startedAt) ?></td></tr>
						<tr><th>計測終了</th><td><?= e($endedAt) ?></td></tr>
						<tr><th>測定点数</th><td><?= e($pointCount) ?>件</td></tr>
						<tr><th>移動距離</th><td><?= e($distanceText) ?></td></tr>
						<tr><th>記録日時</th><td><?= e($createdAt) ?></td></tr>
					</table>
				</div>
				<div class="detail-section full-width">
					<h2>地図</h2>
					<p class="detail-map-distance">移動距離: <?= e($distanceText) ?></p>
					<div id="gps-map" data-gps-points="<?= e($pointsJson) ?>"></div>
				</div>
			</div>
			<p><small><i class="fa-solid fa-circle-info"></i> このGPS記録にはアカウント情報は含まれません。GPS（β）はモバイルアプリから計測・送信されます。</small></p>
