<?php
declare(strict_types=1);

/**
 * pages 担当のデータ層 検証スクリプト。
 * 実行: php tests/pages/verify-repositories.php
 */

require_once dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Repository\CommentRepository;
use App\Repository\DetailRepository;
use App\Repository\DocsRepository;
use App\Repository\NoticeRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Support\DocsRenderer;
use App\Support\FacilityEstimator;
use App\Support\GeoLine;
use App\Support\UserPrivacy;

$ok = 0;
$ng = 0;

function check(string $label, callable $fn): void
{
	global $ok, $ng;
	try {
		$result = $fn();
		$ok++;
		echo '[OK] ' . $label . ' => ' . (is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE)) . "\n";
	} catch (Throwable $e) {
		$ng++;
		echo '[NG] ' . $label . ' => ' . get_class($e) . ': ' . $e->getMessage() . "\n";
	}
}

check('topicStation', function (): string {
	$row = StationRepository::topicStation();
	return $row === null ? 'null' : ($row['name'] . ' / ' . $row['road_code']);
});

$station = StationRepository::findById('019dfd72-89d7-7013-a6c3-63a72bf3da76');
check('findById(市川)', fn (): string => $station === null ? 'null' : $station['name'] . ' like=' . $station['like_count'] . ' geo=' . (str_starts_with((string) $station['line_up_geojson'], '{"type"') ? 'ok' : 'bad'));

check('findByRoadCodeAndName(E14, 市川)', function (): string {
	$row = StationRepository::findByRoadCodeAndName('E14', '市川');
	return $row === null ? 'null' : $row['name'];
});

check('GeoLine::parse', function (): string {
	$row = StationRepository::findById('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	$line = GeoLine::parse($row['line_up_geojson'] ?? null);
	return 'points=' . count($line) . ' first=' . json_encode($line[0] ?? null);
});

check('allForMap count', fn (): int => count(StationRepository::allForMap()));
check('allForSitemap count', fn (): int => count(StationRepository::allForSitemap()));

check('search("")', function (): string {
	$r = StationRepository::search('', null, 1);
	return 'total=' . $r['total'] . ' page=' . $r['page'] . ' rows=' . count($r['rows']);
});
check('search("市川")', function (): string {
	$r = StationRepository::search('市川', null, 1);
	return 'total=' . $r['total'];
});
check('search(pref=12)', function (): string {
	$r = StationRepository::search('', 12, 1);
	return 'total=' . $r['total'] . ' name=' . ($r['rows'][0]['name'] ?? '');
});
check('search("pref:千葉")', function (): string {
	$r = StationRepository::search('pref:千葉', null, 1);
	return 'total=' . $r['total'];
});
check('search("code:E14")', function (): string {
	$r = StationRepository::search('code:E14', null, 1);
	return 'total=' . $r['total'];
});
check('search page2', function (): string {
	$r = StationRepository::search('', null, 2);
	return 'page=' . $r['page'] . ' rows=' . count($r['rows']);
});

check('prefStats', function (): string {
	$stats = StationRepository::prefStats();
	$twelve = $stats[12] ?? null;
	return 'prefs=' . count($stats) . ' pref12=' . json_encode($twelve, JSON_UNESCAPED_UNICODE);
});

check('statsForMaps', function (): string {
	$stats = DetailRepository::statsForMaps(['019dfd72-89d7-7013-a6c3-63a72bf3da76']);
	return json_encode($stats, JSON_UNESCAPED_UNICODE);
});

check('surveysForMap', function (): string {
	$rows = DetailRepository::surveysForMap('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	return 'count=' . count($rows) . ' first_date=' . ($rows[0]['date'] ?? '');
});

check('UserRepository::findByIds', function (): string {
	$users = UserRepository::findByIds(['019d5a57-5c60-7475-a265-9ca312b22d02', 'xxx']);
	return json_encode($users, JSON_UNESCAPED_UNICODE);
});

check('UserPrivacy (visibility=14)', function (): string {
	return UserPrivacy::displayName('019e7988-dd80-7f6d-a5fd-5dd638f38628', 'なくいー');
});
check('UserPrivacy (visibility=0)', function (): string {
	return UserPrivacy::displayName('019d5a57-5c60-7475-a265-9ca312b22d02', 'yu-');
});

check('NoticeRepository::latestPublic', function (): string {
	$rows = NoticeRepository::latestPublic(3);
	return 'count=' . count($rows) . ' first=' . ($rows[0]['title'] ?? '');
});
check('NoticeRepository::allPublic', fn (): int => count(NoticeRepository::allPublic()));

check('CommentRepository::forMap', function (): string {
	$rows = CommentRepository::forMap('019e8391-cc0e-73f8-a46a-976f180edf17');
	return 'count=' . count($rows) . ' first=' . ($rows[0]['name'] ?? '');
});

check('DocsRepository::all', function (): string {
	$docs = DocsRepository::all(false);
	return 'count=' . count($docs) . ' title=' . ($docs[0]['title'] ?? '');
});

check('DocsRepository::findByTitle', function (): string {
	$doc = DocsRepository::findByTitle('ハイウェイラジオとは');
	return $doc === null ? 'null' : $doc['id'];
});

check('DocsRenderer::render', function (): string {
	$doc = DocsRepository::findByTitle('ハイウェイラジオとは');
	if ($doc === null) {
		return 'doc null';
	}
	$html = DocsRenderer::render((string) $doc['markdown'], $doc);
	return 'len=' . strlen($html) . ' has_h2=' . (str_contains($html, '<h2') ? 'yes' : 'no') . ' has_radio_year=' . (str_contains($html, '年') ? 'yes' : 'no');
});

check('DocsRepository::likeCount', fn (): int => DocsRepository::likeCount('01a11ca0-c461-7278-b82d-c2a5ce4677f2'));

check('FacilityEstimator(市川)', function (): string {
	$row = StationRepository::findById('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	if ($row === null) {
		return 'null';
	}
	$facilities = FacilityEstimator::estimate((string) $row['kp1'], (string) $row['kp2'], (string) $row['road_name']);
	return 'count=' . count($facilities) . ' first=' . json_encode($facilities[0] ?? null, JSON_UNESCAPED_UNICODE);
});

echo "\n--- OK: {$ok} / NG: {$ng} ---\n";
exit($ng === 0 ? 0 : 1);
