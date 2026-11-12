<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;

/**
 * detail（現地調査）テーブル・受信報告テーブルの書き込みと、data/internal のカウンタ更新。
 * V1 src/router/Api/Survey/Form.php / Reception/*.php / src/function.php の updateStatusCount を移植する。
 *
 * 書き込み先は V1 と共通の DB（App\Database\Database::detail()）と V2 data。
 */
final class SurveyRepository
{
	private const RECEPTION_PER_PAGE = 20;

	/**
	 * 局の現地調査件数。
	 */
	public static function countForMap(string $mapId): int
	{
		$stmt = Database::detail()->prepare('SELECT COUNT(*) FROM detail WHERE map = ?');
		$stmt->execute([$mapId]);
		return (int) $stmt->fetchColumn();
	}

	/**
	 * 局を削除するときに紐づく現地調査を全削除する（V1 Check/Remove.php 相当）。
	 */
	public static function deleteForMap(string $mapId): void
	{
		$stmt = Database::detail()->prepare('DELETE FROM detail WHERE map = ?');
		$stmt->execute([$mapId]);
	}

	/**
	 * 現地調査を登録する（V1 Survey/Form.php surveyAdd 相当）。
	 *
	 * @param array{map:string,user:string,img:list<string>,audio:list<string>,date:string,ytbe:list<string>,memo:string} $row
	 * @return string 新しい現地調査ID（UUID v7）
	 */
	public static function insert(array $row): string
	{
		$id = Uuid::v7();
		$stmt = Database::detail()->prepare(
			'INSERT INTO detail (id, map, user, img, audio, date, ytbe, memo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
		);
		$stmt->execute([
			$id,
			$row['map'],
			$row['user'],
			json_encode($row['img']),
			json_encode($row['audio']),
			$row['date'],
			json_encode($row['ytbe']),
			$row['memo'],
		]);
		return $id;
	}

	/**
	 * 編集用に現地調査1件を取得する（本人のもののみ）。
	 *
	 * @return array{id:string,map:string,updated_at:?string,ytbe:?string}|null
	 */
	public static function findForEdit(string $id, string $userId): ?array
	{
		$stmt = Database::detail()->prepare('SELECT id, map, updated_at, ytbe FROM detail WHERE id = ? AND user = ?');
		$stmt->execute([$id, $userId]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 削除対象の現地調査を取得する（モデレーター以上は他人のものも可）。
	 *
	 * @return array{id:string,map:string,img:?string}|null
	 */
	public static function findForRemove(string $id, string $userId, bool $anyUser): ?array
	{
		if ($anyUser) {
			$stmt = Database::detail()->prepare('SELECT id, map, img FROM detail WHERE id = ?');
			$stmt->execute([$id]);
		} else {
			$stmt = Database::detail()->prepare('SELECT id, map, img FROM detail WHERE id = ? AND user = ?');
			$stmt->execute([$id, $userId]);
		}
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 現地調査を更新する（V1 surveyEdit 相当）。
	 *
	 * @param array{date:string,ytbe:string,memo:string,img?:list<string>,audio?:list<string>} $fields
	 */
	public static function update(string $id, string $userId, array $fields, bool $withMedia): void
	{
		if ($withMedia) {
			$stmt = Database::detail()->prepare(
				'UPDATE detail SET date = ?, ytbe = ?, memo = ?, img = ?, audio = ?, updated_at = NOW() WHERE id = ? AND user = ?'
			);
			$stmt->execute([
				$fields['date'],
				$fields['ytbe'],
				$fields['memo'],
				json_encode($fields['img'] ?? []),
				json_encode($fields['audio'] ?? []),
				$id,
				$userId,
			]);
			return;
		}
		$stmt = Database::detail()->prepare(
			'UPDATE detail SET date = ?, ytbe = ?, memo = ?, updated_at = NOW() WHERE id = ? AND user = ?'
		);
		$stmt->execute([$fields['date'], $fields['ytbe'], $fields['memo'], $id, $userId]);
	}

	/**
	 * 現地調査を削除する（V1 surveyRemove 相当）。
	 */
	public static function delete(string $id, string $userId, bool $anyUser): void
	{
		if ($anyUser) {
			$stmt = Database::detail()->prepare('DELETE FROM detail WHERE id = ?');
			$stmt->execute([$id]);
			return;
		}
		$stmt = Database::detail()->prepare('DELETE FROM detail WHERE id = ? AND user = ?');
		$stmt->execute([$id, $userId]);
	}

	/**
	 * 複数局に対する自分の現地調査をまとめて取得する（V1 Survey/Map.php 相当）。
	 *
	 * @param list<string> $mapIds
	 * @return array<string,list<array{id:string,date:?string,img_count:int,memo:?string}>>
	 */
	public static function userSurveysForMaps(array $mapIds, string $userId): array
	{
		if ($mapIds === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($mapIds), '?'));
		$params = array_values($mapIds);
		$params[] = $userId;
		$sql = 'SELECT map,id,date,img,memo
			FROM detail
			WHERE map IN(' . $placeholders . ') AND user = ?
			ORDER BY map,date DESC';
		$stmt = Database::detail()->prepare($sql);
		$stmt->execute($params);

		$userSurveys = [];
		foreach ($stmt->fetchAll() as $row) {
			$imgData = json_decode((string) ($row['img'] ?? '[]'), true);
			$userSurveys[(string) $row['map']][] = [
				'id' => (string) $row['id'],
				'date' => $row['date'],
				'img_count' => is_array($imgData) ? count($imgData) : 0,
				'memo' => $row['memo'],
			];
		}
		return $userSurveys;
	}

	/* ------------------------------------------------------------------
	 * 受信報告（reception_report）
	 * ------------------------------------------------------------------ */

	/**
	 * 局の受信報告地点（user は含めない）。
	 *
	 * @return list<array{heard:int,lat:float,lng:float,created_at:string}>
	 */
	public static function receptionPoints(string $mapId, int $limit): array
	{
		$limit = min(max(1, $limit), 1000);
		$sql = 'SELECT heard, lat, lng, created_at FROM reception_report WHERE map = ? ORDER BY created_at DESC LIMIT ' . $limit;
		$stmt = Database::detail()->prepare($sql);
		$stmt->execute([$mapId]);
		$points = [];
		foreach ($stmt->fetchAll() as $row) {
			$points[] = [
				'heard' => (int) $row['heard'],
				'lat' => (float) $row['lat'],
				'lng' => (float) $row['lng'],
				'created_at' => $row['created_at'],
			];
		}
		return $points;
	}

	/**
	 * 自分の受信報告履歴（ページ単位・新しい順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function receptionHistory(string $userId, int $page): array
	{
		$page = max(1, $page);
		$offset = self::RECEPTION_PER_PAGE * ($page - 1);
		$sql = 'SELECT id, map, heard, lat, lng, created_at
			FROM reception_report WHERE user = ? ORDER BY created_at DESC LIMIT ' . self::RECEPTION_PER_PAGE . ' OFFSET ' . $offset;
		$stmt = Database::detail()->prepare($sql);
		$stmt->execute([$userId]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 同一ユーザー×同一局の最終報告日時。
	 */
	public static function receptionLastCreatedAt(string $userId, string $mapId): ?string
	{
		$stmt = Database::detail()->prepare(
			'SELECT created_at FROM reception_report WHERE user = ? AND map = ? ORDER BY created_at DESC LIMIT 1'
		);
		$stmt->execute([$userId, $mapId]);
		$value = $stmt->fetchColumn();
		return is_string($value) ? $value : null;
	}

	/**
	 * 当日の報告件数（1日あたり上限の判定用）。
	 */
	public static function receptionTodayCount(string $userId): int
	{
		$stmt = Database::detail()->prepare('SELECT COUNT(*) FROM reception_report WHERE user = ? AND created_at >= CURDATE()');
		$stmt->execute([$userId]);
		return (int) $stmt->fetchColumn();
	}

	/**
	 * 受信報告を1件登録する。
	 */
	public static function receptionInsert(
		string $id,
		string $mapId,
		string $userId,
		int $heard,
		mixed $lat,
		mixed $lng,
		?int $accuracy,
		?string $userAgent,
	): void {
		$stmt = Database::detail()->prepare(
			'INSERT INTO reception_report (id, map, user, heard, lat, lng, accuracy, user_agent, created_at)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
		);
		$stmt->execute([$id, $mapId, $userId, $heard, $lat, $lng, $accuracy, $userAgent]);
	}

	/* ------------------------------------------------------------------
	 * data/internal/status_* カウンタ（V1 updateStatusCount 相当）
	 * ------------------------------------------------------------------ */

	/**
	 * 稼働状況カウンタ（V2 data/internal/status_{type}）を加算する。
	 */
	public static function updateStatusCount(string $type, int $delta = 1): void
	{
		$file = content_path('internal/status_' . $type);
		$fp = fopen($file, 'c+');
		if ($fp === false) {
			error_log('updateStatusCount: cannot open ' . $file);
			return;
		}
		try {
			if (!flock($fp, LOCK_EX)) {
				error_log('updateStatusCount: cannot lock ' . $file);
				return;
			}

			$content = '';
			while (!feof($fp)) {
				$content .= fread($fp, 8192);
			}
			$current = $content !== '' ? (int) $content : 0;
			$new = $current + $delta;

			rewind($fp);
			ftruncate($fp, 0);
			fwrite($fp, (string) $new);
			fflush($fp);

			flock($fp, LOCK_UN);
		} finally {
			fclose($fp);
		}
	}
}
