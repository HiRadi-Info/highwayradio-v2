<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\StationRepository;
use App\Repository\EditHistoryRepository;
use PDO;
use Throwable;

/**
 * 予備調査（局の編集履歴 edit.db）から1ユーザーの編集回数・最終編集日を集計する。
 *
 * データ源: data/detail/{mapId}/edit.db（SQLite, edits テーブル）。
 * 70 局ぶんの edit.db を毎回開くと遅いため、
 *   全 edit.db の (mapId, mtime, size) から署名を作り、
 *   data/internal/check_history/{userId}.json に集計値だけをキャッシュする。
 * 署名が一致すれば stat だけで済ませ、不一致なら全走査して再生成する。
 * 局名などの局情報はキャッシュせず、毎回 StationRepository で解決する。
 */
final class CheckHistory
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

	/**
	 * 指定ユーザーの予備調査一覧（上位 $limit 件）。
	 *
	 * @return list<array{map_id:string,name:string,road_code:string,road_name:string,url:string,numbering_url:string,edit_count:int,last_edit:string}>
	 */
	public static function forUser(string $internalUserId, string $sort = 'updated', string $order = 'DESC', int $limit = 10): array
	{
		// ファイル名に使う前に UUID を検証する（パストラバーサル防止）
		if (preg_match(self::UUID_PATTERN, $internalUserId) !== 1) {
			return [];
		}
		if (!in_array($sort, UserActivityPresenter::CHECK_SORTS, true)) {
			$sort = 'updated';
		}
		$order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
		$limit = max(1, min(50, $limit));

		$dbFiles = self::editDbFiles();
		$signature = self::signature($dbFiles);
		$stations = self::loadCache($internalUserId, $signature);
		if ($stations === null) {
			$scanned = self::scan($dbFiles, $internalUserId);
			$stations = $scanned['stations'];
			// 走査に失敗した場合はキャッシュを書かず、次回に再試行する
			if (!$scanned['failed']) {
				self::saveCache($internalUserId, $signature, $stations);
			}
		}

		if ($stations === []) {
			return [];
		}

		// 局名などの表示情報は毎回 DB から解決する（キャッシュには集計値のみ）
		$summaries = StationRepository::findSummariesByIds(array_keys($stations));

		$entries = [];
		foreach ($stations as $mapId => $info) {
			$entries[] = [
				'map_id' => (string) $mapId,
				'count' => (int) $info['count'],
				'last' => (string) $info['last'],
				'name' => isset($summaries[$mapId]) ? (string) $summaries[$mapId]['name'] : '不明な局',
			];
		}

		$direction = $order === 'ASC' ? 1 : -1;
		usort($entries, static function (array $a, array $b) use ($sort, $direction): int {
			$primary = match ($sort) {
				'count' => $a['count'] <=> $b['count'],
				'name' => strcmp($a['name'], $b['name']),
				default => strcmp($a['last'], $b['last']),
			};
			if ($primary !== 0) {
				return $primary * $direction;
			}
			// 同値は最終編集日時の降順で安定化する
			$byLast = strcmp($b['last'], $a['last']);
			return $byLast !== 0 ? $byLast : strcmp($a['map_id'], $b['map_id']);
		});

		$items = [];
		foreach (array_slice($entries, 0, $limit) as $entry) {
			$mapId = $entry['map_id'];
			$station = $summaries[$mapId] ?? null;
			$detailId = $station !== null ? StationPresenter::detailId($station) : $mapId;
			$items[] = [
				'map_id' => $mapId,
				'name' => $station !== null ? (string) $station['name'] : '不明な局',
				'road_code' => $station !== null ? (string) $station['road_code'] : '',
				'road_name' => $station !== null ? (string) $station['road_name'] : '高速道路',
				'url' => url('detail', ['id' => $detailId]),
				'numbering_url' => $station !== null ? StationPresenter::numberingUrl($station['road_code']) : '',
				'edit_count' => (int) $entry['count'],
				'last_edit' => Dates::format($entry['last'], 'Y/m/d H:i'),
			];
		}

		return $items;
	}

	/**
	 * data/detail/{mapId}/edit.db の一覧（mapId 順に安定化）。
	 *
	 * @return list<string>
	 */
	private static function editDbFiles(): array
	{
		$files = glob(content_path('detail/*/edit.db')) ?: [];
		sort($files);
		return $files;
	}

	/**
	 * 全 edit.db の (mapId, mtime, size) から署名を作る。
	 *
	 * @param list<string> $dbFiles
	 */
	private static function signature(array $dbFiles): string
	{
		$parts = [];
		foreach ($dbFiles as $file) {
			$mapId = basename(dirname($file));
			if (preg_match(self::UUID_PATTERN, $mapId) !== 1) {
				continue;
			}
			$stat = @stat($file);
			if ($stat === false) {
				continue;
			}
			$parts[] = $mapId . '|' . (int) $stat['mtime'] . '|' . (int) $stat['size'];
		}
		return hash('sha256', implode("\n", $parts));
	}

	/**
	 * キャッシュ（JSON）を読む。署名不一致・破損時は null（再生成）。
	 *
	 * @return array<string,array{count:int,last:string}>|null
	 */
	private static function loadCache(string $userId, string $signature): ?array
	{
		$file = self::cacheFile($userId);
		if (!is_file($file)) {
			return null;
		}
		$data = json_decode((string) @file_get_contents($file), true);
		if (!is_array($data) || ($data['signature'] ?? null) !== $signature) {
			return null;
		}
		if (!is_array($data['stations'] ?? null)) {
			return null;
		}

		$stations = [];
		foreach ($data['stations'] as $mapId => $info) {
			$mapId = (string) $mapId;
			if (preg_match(self::UUID_PATTERN, $mapId) !== 1 || !is_array($info)) {
				continue;
			}
			$count = (int) ($info['count'] ?? 0);
			if ($count <= 0) {
				continue;
			}
			$stations[$mapId] = ['count' => $count, 'last' => (string) ($info['last'] ?? '')];
		}
		return $stations;
	}

	/**
	 * 全 edit.db を走査して集計する。
	 *
	 * @param list<string> $dbFiles
	 * @return array{stations:array<string,array{count:int,last:string}>,failed:bool}
	 */
	private static function scan(array $dbFiles, string $userId): array
	{
		$stations = [];
		$failed = false;
		foreach ($dbFiles as $file) {
			$mapId = basename(dirname($file));
			if (preg_match(self::UUID_PATTERN, $mapId) !== 1 || !is_file($file)) {
				continue;
			}
			try {
				$pdo = new PDO('sqlite:' . $file, null, null, self::readOnlyOptions());
				$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
				$stmt = $pdo->prepare('SELECT COUNT(*) AS c, MAX(created_at) AS m FROM edits WHERE user = ?');
				$stmt->execute([$userId]);
				$row = $stmt->fetch();
				if (is_array($row) && (int) ($row['c'] ?? 0) > 0) {
					$stations[$mapId] = [
						'count' => (int) $row['c'],
						'last' => (string) ($row['m'] ?? ''),
					];
				}
			} catch (Throwable $e) {
				$failed = true;
				error_log('CheckHistory scan error (' . $mapId . '): ' . $e->getMessage());
			}
		}
		return ['stations' => $stations, 'failed' => $failed];
	}

	/**
	 * 集計結果をキャッシュに書く（失敗は無視してそのまま返す）。
	 *
	 * @param array<string,array{count:int,last:string}> $stations
	 */
	private static function saveCache(string $userId, string $signature, array $stations): void
	{
		$dir = content_path('internal/check_history');
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			return;
		}
		$payload = json_encode(
			['signature' => $signature, 'stations' => $stations],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ($payload === false) {
			return;
		}
		@file_put_contents(self::cacheFile($userId), $payload, LOCK_EX);
	}

	private static function cacheFile(string $userId): string
	{
		return content_path('internal/check_history/' . $userId . '.json');
	}

	/**
	 * SQLite を読み取り専用で開くための PDO オプション（EditHistoryRepository と同じ方針）。
	 *
	 * @return array<int,int>
	 */
	private static function readOnlyOptions(): array
	{
		if (PHP_VERSION_ID >= 80400 && class_exists('Pdo\\Sqlite')) {
			return [\Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY];
		}
		return [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY];
	}
}
