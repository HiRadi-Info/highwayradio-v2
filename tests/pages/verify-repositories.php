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
use App\Repository\EditHistoryRepository;
use App\Repository\NoticeRepository;
use App\Data\StatusData;
use App\Data\UserRole;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Support\ApiDocs;
use App\Support\BenefitsHtml;
use App\Support\ContributionGraph;
use App\Support\Dates;
use App\Support\DocsRenderer;
use App\Support\EditHistory;
use App\Support\FacilityEstimator;
use App\Support\GeoLine;
use App\Support\Numbering;
use App\Support\UserAvatar;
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

// --- task-6: サイドバー用集計・履歴・詳細解決 ---
check('StationRepository::countAll', fn (): int => StationRepository::countAll());
check('StationRepository::latestUpdated', fn (): int => count(StationRepository::latestUpdated(5)));

check('StationRepository::findByDetailId(E14-市川)', function (): string {
	$row = StationRepository::findByDetailId('E14-市川');
	return $row === null ? 'null' : $row['name'];
});
check('StationRepository::findByDetailId(UUID)', function (): string {
	$row = StationRepository::findByDetailId('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	return $row === null ? 'null' : $row['name'];
});
check('StationRepository::findByDetailId(不明)', fn (): string => StationRepository::findByDetailId('XXXX-不明') === null ? 'null' : 'found');

check('StationRepository::findSummariesByIds', function (): string {
	$rows = StationRepository::findSummariesByIds(['019dfd72-89d7-7013-a6c3-63a72bf3da76', 'xxx']);
	return json_encode($rows, JSON_UNESCAPED_UNICODE);
});

check('DetailRepository counts', function (): string {
	return 'surveyed=' . DetailRepository::surveyedStationCount()
		. ' survey=' . DetailRepository::surveyCount()
		. ' img=' . DetailRepository::imageCount()
		. ' audio=' . DetailRepository::audioCount();
});
check('DetailRepository::latestSurveys', fn (): int => count(DetailRepository::latestSurveys(5)));
check('CommentRepository::latest', fn (): int => count(CommentRepository::latest(5)));

check('EditHistoryRepository::forMap(市川)', function (): string {
	$rows = EditHistoryRepository::forMap('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	return 'rows=' . count($rows) . ' type=' . ($rows[0]['type'] ?? '') . ' changes=' . count($rows[0]['changes'] ?? []);
});
check('EditHistoryRepository::forMap(履歴なし)', fn (): int => count(EditHistoryRepository::forMap('019e8391-cc0e-73f8-a46a-976f180edf17')));
check('EditHistoryRepository::forMap(edit.dbなし)', fn (): int => count(EditHistoryRepository::forMap('00000000-0000-0000-0000-000000000000')));
check('EditHistoryRepository::forMap(不正ID)', fn (): int => count(EditHistoryRepository::forMap('../map')));

check('EditHistory::formatValue', function (): string {
	return EditHistory::formatValue('status', 0) . ' / ' . EditHistory::formatValue('pref', 12)
		. ' / ' . EditHistory::formatValue('operator', 'e-nexco-4') . ' / ' . EditHistory::formatValue('name', null);
});
check('EditHistory::diffLines', function (): string {
	$lines = EditHistory::diffLines("aa\nbb", "aa\ncc");
	return json_encode(array_column($lines, 'type'));
});
check('EditHistory::compactDiffLines', function (): string {
	$lines = [];
	for ($i = 0; $i < 10; $i++) {
		$lines[] = ['type' => 'same', 'text' => 'line' . $i];
	}
	$lines[] = ['type' => 'add', 'text' => 'new'];
	return 'in=' . count($lines) . ' out=' . count(EditHistory::compactDiffLines($lines));
});
check('EditHistory::presentChanges', function (): string {
	$changes = EditHistory::presentChanges([
		['field' => 'description', 'old' => "a\nb", 'new' => "a\nc"],
		['field' => 'line_up', 'old' => null, 'new' => 'x', 'changed' => true],
	]);
	return json_encode($changes, JSON_UNESCAPED_UNICODE);
});
check('EditHistory::time', fn (): string => EditHistory::time('2026-08-15 23:10:00'));

// --- task-10: 詳細基本情報・検索フィルタ・ユーザー検索 ---
check('findById generation columns', function (): string {
	$row = StationRepository::findById('019dfd72-89d7-7013-a6c3-63a72bf3da76');
	if ($row === null) {
		return 'null';
	}
	foreach (['generation', 'generation2', 'generation_2', 'generation2_2', 'updated_at_map'] as $key) {
		if (!array_key_exists($key, $row)) {
			return 'missing:' . $key;
		}
	}
	return 'gen=' . $row['generation'] . '/' . $row['generation2'] . ' updated_at_map=' . $row['updated_at_map'];
});
check('StatusData::generationText', function (): string {
	return StatusData::generationText(1) . ' / ' . StatusData::generationText(88) . ' / '
		. StatusData::generationText(99) . ' / ' . StatusData::generationText(null) . ' / ' . StatusData::generationText('3');
});
check('search status filter', function (): string {
	$all = StationRepository::search('', null, 1);
	$status0 = StationRepository::search('', null, 1, 20, [0]);
	$status3 = StationRepository::search('', null, 1, 20, [3]);
	return 'all=' . $all['total'] . ' status0=' . $status0['total'] . ' status3=' . $status3['total'];
});
check('search operator filter', fn (): int => StationRepository::search('', null, 1, 20, [], ['e-nexco-4'])['total']);
check('search status+operator filter', fn (): int => StationRepository::search('', null, 1, 20, [0], ['e-nexco-4'])['total']);
check('search logic and/or', function (): string {
	return 'and=' . StationRepository::search('市川 千葉', null, 1, 20, [], [], 'and')['total']
		. ' or=' . StationRepository::search('市川 千葉', null, 1, 20, [], [], 'or')['total'];
});
check('UserRepository::search all', function (): string {
	$r = UserRepository::search('', 1);
	return 'total=' . $r['total'] . ' rows=' . count($r['rows']) . ' page=' . $r['page'] . ' page_count=' . $r['page_count'];
});
check('UserRepository::search(yu)', function (): string {
	$r = UserRepository::search('yu', 1);
	return 'total=' . $r['total'] . ' ids=' . json_encode(array_column($r['rows'], 'user_id'));
});
check('UserRepository::search(escape %)', fn (): int => UserRepository::search('%', 1)['total']);
check('UserRepository::search role/point', function (): string {
	$row = UserRepository::search('yu', 1)['rows'][0] ?? [];
	return 'role=' . ($row['role'] ?? 'missing') . ' point=' . ($row['point'] ?? 'missing');
});
check('UserRepository::search excludes all-private profile', fn (): int => UserRepository::search('なくいー', 1)['total']);

// --- task-14: アバター / 履歴ユーザー情報 ---
check('UserRepository::findByUserId(yu-)', function (): string {
	$user = UserRepository::findByUserId('yu-');
	return $user === null ? 'null' : $user['id'] . ' / ' . $user['user_id'] . ' / ' . $user['name'];
});
check('UserRepository::findByUserId(不明)', fn (): string => UserRepository::findByUserId('no-such-user') === null ? 'null' : 'found');
check('UserAvatar::displayName', function (): string {
	return UserAvatar::displayName('𛃤ー / yu-') . ' | ' . UserAvatar::displayName('なくいー') . ' | ' . UserAvatar::displayName('John Doe');
});
check('UserAvatar::colors deterministic', function (): string {
	$user = ['name' => 'テスト', 'user_id' => 'test-user', 'email' => 'test@example.com'];
	$a = UserAvatar::colors($user);
	$b = UserAvatar::colors($user);
	return $a['background'] . ' / ' . $a['color']
		. ' / same=' . ($a === $b ? 'yes' : 'no')
		. ' / hex=' . (preg_match('~^[0-9a-f]{6}$~', $a['background']) === 1 ? 'yes' : 'no');
});

// --- task-18: 残りページ（ユーザー/GPS/APIドキュメント/ナンバリング） ---
check('UserRepository::findProfileByUserId(yu-)', function (): string {
	$user = UserRepository::findProfileByUserId('yu-');
	if ($user === null) {
		return 'null';
	}
	return 'name=' . $user['name'] . ' point=' . $user['point'] . ' role=' . $user['role'] . ' status=' . $user['status'];
});
check('UserRepository::findProfileByUserId(不明)', fn (): string => UserRepository::findProfileByUserId('no-such-user') === null ? 'null' : 'found');

check('DetailRepository::surveysForUser(date DESC)', function (): string {
	$rows = DetailRepository::surveysForUser('019d5a57-5c60-7475-a265-9ca312b22d02', 'date', 'DESC', 10);
	return 'count=' . count($rows) . ' first=' . ($rows[0]['date'] ?? '');
});
check('DetailRepository::surveysForUser(posted ASC)', function (): string {
	$rows = DetailRepository::surveysForUser('019d5a57-5c60-7475-a265-9ca312b22d02', 'posted', 'ASC', 10);
	return 'count=' . count($rows) . ' first=' . ($rows[0]['date'] ?? '');
});
check('DetailRepository::gpsReport(なし)', fn (): string => DetailRepository::gpsReport('00000000-0000-0000-0000-000000000000') === null ? 'null' : 'found');

check('ApiDocs::html', function (): string {
	$html = ApiDocs::html();
	return 'len=' . strlen($html) . ' sections=' . substr_count($html, 'api-docs-section') . ' layout=' . (str_contains($html, 'api-docs') ? 'yes' : 'no');
});
check('Numbering::path(16)', function (): string {
	$path = Numbering::path(16);
	return 'len=' . strlen($path) . ' paths=' . substr_count($path, '<path');
});
check('Numbering::path(124,2)', fn (): int => strlen(Numbering::path(124, 2)));

check('ContributionGraph::forUser', function (): string {
	$contrib = ContributionGraph::forUser('019d5a57-5c60-7475-a265-9ca312b22d02');
	return 'total=' . $contrib['total'] . ' check=' . $contrib['check'] . ' comment=' . $contrib['comment'] . ' days=' . count($contrib['days']);
});
check('ContributionGraph::html', function (): string {
	$contrib = ContributionGraph::forUser('019d5a57-5c60-7475-a265-9ca312b22d02');
	$html = ContributionGraph::html($contrib);
	return 'len=' . strlen($html) . ' cells=' . substr_count($html, 'contrib-cell');
});
check('UserRole::of', function (): string {
	$role = UserRole::of(4);
	return $role[0] . ' / ' . $role[1] . ' / ' . UserRole::of(0)[0];
});
check('BenefitsHtml::rows', function (): string {
	$rows = BenefitsHtml::rows();
	return 'len=' . strlen($rows) . ' rows=' . substr_count($rows, 'benefit-row');
});
check('Dates::fromUuid', fn (): string => (string) Dates::fromUuid('019e0913-df13-74e8-ad0c-29703a6a9243'));

echo "\n--- OK: {$ok} / NG: {$ng} ---\n";
exit($ng === 0 ? 0 : 1);
