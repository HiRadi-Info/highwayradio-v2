<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;

/**
 * detail（現地調査）テーブルの読み取り専用リポジトリ。
 */
final class DetailRepository
{
	/**
	 * 複数局の調査件数・画像数・音声数・サムネイルをまとめて取得する（N+1 防止）。
	 *
	 * @param list<string> $mapIds
	 * @return array<string,array{survey:int,img:int,audio:int,thumbnail:?string}>
	 */
	public static function statsForMaps(array $mapIds): array
	{
		$stats = [];
		$ids = [];
		foreach ($mapIds as $id) {
			$id = (string) $id;
			if ($id === '' || isset($stats[$id])) {
				continue;
			}
			$stats[$id] = ['survey' => 0, 'img' => 0, 'audio' => 0, 'thumbnail' => null];
			$ids[] = $id;
		}
		if ($ids === []) {
			return $stats;
		}

		$pdo = Database::detail();
		$placeholders = implode(',', array_fill(0, count($ids), '?'));

		$stmt = $pdo->prepare('SELECT map, COUNT(*) AS c FROM detail WHERE map IN (' . $placeholders . ') GROUP BY map');
		$stmt->execute($ids);
		foreach ($stmt->fetchAll() as $row) {
			$stats[(string) $row['map']]['survey'] = (int) $row['c'];
		}

		$imgSql = "SELECT map, COALESCE(SUM(JSON_LENGTH(img, '$')), 0) AS c FROM detail"
			. ' WHERE img IS NOT NULL AND map IN (' . $placeholders . ') GROUP BY map';
		$stmt = $pdo->prepare($imgSql);
		$stmt->execute($ids);
		foreach ($stmt->fetchAll() as $row) {
			$stats[(string) $row['map']]['img'] = (int) $row['c'];
		}

		$audioSql = "SELECT map, COALESCE(SUM(JSON_LENGTH(audio, '$')), 0) AS c FROM detail"
			. ' WHERE audio IS NOT NULL AND map IN (' . $placeholders . ') GROUP BY map';
		$stmt = $pdo->prepare($audioSql);
		$stmt->execute($ids);
		foreach ($stmt->fetchAll() as $row) {
			$stats[(string) $row['map']]['audio'] = (int) $row['c'];
		}

		$thumbSql = "SELECT map, img FROM detail WHERE img IS NOT NULL AND JSON_LENGTH(img, '$') > 0"
			. ' AND map IN (' . $placeholders . ') ORDER BY map, id';
		$stmt = $pdo->prepare($thumbSql);
		$stmt->execute($ids);
		$thumbnails = [];
		foreach ($stmt->fetchAll() as $row) {
			$mapId = (string) $row['map'];
			if (isset($thumbnails[$mapId])) {
				continue;
			}
			$images = json_decode((string) $row['img'], true);
			if (is_array($images) && isset($images[0]) && is_string($images[0])) {
				$thumbnails[$mapId] = $images[0];
			}
		}
		foreach ($thumbnails as $mapId => $file) {
			if (isset($stats[$mapId])) {
				$stats[$mapId]['thumbnail'] = $file;
			}
		}

		return $stats;
	}

	/**
	 * 1局の現地調査（日付降順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function surveysForMap(string $mapId): array
	{
		$stmt = Database::detail()->prepare(
			'SELECT id, user, date, img, audio, ytbe, memo FROM detail WHERE map = ? ORDER BY date DESC, id DESC'
		);
		$stmt->execute([$mapId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 複数局の調査有無（map ID => true）。
	 *
	 * @param list<string> $mapIds
	 * @return array<string,bool>
	 */
	public static function surveyedMapIds(array $mapIds): array
	{
		if ($mapIds === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($mapIds), '?'));
		$stmt = Database::detail()->prepare('SELECT DISTINCT map FROM detail WHERE map IN (' . $placeholders . ')');
		$stmt->execute($mapIds);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['map']] = true;
		}
		return $result;
	}
}
