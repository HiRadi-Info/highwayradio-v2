<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;

/**
 * map（放送局）テーブルの書き込み・調査系クエリ。
 * V1 src/router/Api/Check/*.php / src/router/Api/Survey/Map.php / Reception.php の SQL を移植する。
 *
 * 書き込み先は V1 と共通の DB（App\Database\Database::map()）。
 */
final class CheckRepository
{
	/**
	 * 局を新規登録する（V1 Check/Add.php 相当）。
	 *
	 * @param array<string,mixed> $values SQL プレースホルダ名 => 値
	 * @return string 新しい局ID（UUID v7）
	 */
	public static function create(array $values): string
	{
		$id = Uuid::v7();
		$sql = 'INSERT INTO map (
				id, name, description, generation, generation2, generation_2, generation2_2, operator, road_code, road_name, pref,
				line_up, line_down, kp1, kp2, ic1, ic2, cable, move_id,
				data_status, status, updated_at, started_at, closed_at, updated_at_map
			) VALUES (
				:id, :name, :description, :generation, :generation2, :generation_2, :generation2_2, :operator, :road_code, :road_name, :pref,
				ST_GeomFromText(:line_up), ST_GeomFromText(:line_down),
				:kp1, :kp2, :ic1, :ic2, :cable, :move_id,
				:data_status, :status, NOW(), :started_at, :closed_at, :updated_at_map
			)';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute(self::insertParams($id, $values));
		return $id;
	}

	/**
	 * 編集用に既存の局を取得する（V1 Check/Edit.php の SELECT 相当・ラインは WKT 文字列）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findForEdit(string $id): ?array
	{
		$sql = 'SELECT
				name, description, generation, generation2, generation_2, generation2_2,
				operator, road_code, road_name, pref,
				ST_AsText(line_up) AS line_up, ST_AsText(line_down) AS line_down,
				kp1, kp2, ic1, ic2, cable, move_id, data_status, status,
				started_at, closed_at, updated_at_map
			FROM map WHERE id = ?';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * 局を更新する（V1 Check/Edit.php の UPDATE 相当）。
	 *
	 * @param array<string,mixed> $values SQL プレースホルダ名 => 値
	 */
	public static function update(string $id, array $values): void
	{
		$sql = 'UPDATE map SET
				name = :name,
				description = :description,
				generation = :generation,
				generation2 = :generation2,
				generation_2 = :generation_2,
				generation2_2 = :generation2_2,
				operator = :operator,
				road_code = :road_code,
				road_name = :road_name,
				pref = :pref,
				line_up = ST_GeomFromText(:line_up),
				line_down = ST_GeomFromText(:line_down),
				kp1 = :kp1,
				kp2 = :kp2,
				ic1 = :ic1,
				ic2 = :ic2,
				cable = :cable,
				move_id = :move_id,
				data_status = :data_status,
				status = :status,
				updated_at = NOW(),
				started_at = :started_at,
				closed_at = :closed_at,
				updated_at_map = :updated_at_map
			WHERE id = :id';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute(self::insertParams($id, $values));
	}

	/**
	 * 局IDと名前を取得する（V1 Check/Remove.php 相当）。
	 *
	 * @return array{id:string,name:string}|null
	 */
	public static function findName(string $id): ?array
	{
		$stmt = Database::map()->prepare('SELECT id, name FROM map WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	public static function delete(string $id): void
	{
		$stmt = Database::map()->prepare('DELETE FROM map WHERE id = ?');
		$stmt->execute([$id]);
	}

	public static function exists(string $id): bool
	{
		$stmt = Database::map()->prepare('SELECT id FROM map WHERE id = ?');
		$stmt->execute([$id]);
		return $stmt->fetch() !== false;
	}

	/**
	 * 最初の現地調査が登録されたときに仮データ（data_status = -1）を本データへ変える
	 * （V1 Survey/Form.php surveyAdd 相当）。
	 */
	public static function applySurveyStatus(string $mapId): void
	{
		$stmt = Database::map()->prepare('UPDATE map SET data_status = 0, updated_at = NOW() WHERE id = ? AND data_status = -1');
		$stmt->execute([$mapId]);
	}

	/**
	 * 複数局の名前をまとめて取得する（受信報告履歴用）。
	 *
	 * @param list<string> $ids
	 * @return array<string,array{name:string,road_name:string}>
	 */
	public static function findNamesByIds(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::map()->prepare('SELECT id, name, road_name FROM map WHERE id IN (' . $placeholders . ')');
		$stmt->execute($ids);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['id']] = [
				'name' => (string) $row['name'],
				'road_name' => (string) ($row['road_name'] ?? ''),
			];
		}
		return $result;
	}

	/**
	 * 競合候補（同名・キロポスト近接）を返す（V1 Check/Conflict.php 相当）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function conflicts(string $name, string $roadCode, string $roadName, ?string $kp1, ?string $kp2): array
	{
		$pdo = Database::map();
		$conflicts = [];
		$seen = [];

		// 1. 同名チェック（同じ道路のみ・完全一致）
		//    ナンバリングが共通の道路（例: 新東名/新名神 とも E1A）を区別するため road_name も一致させる
		$stmt = $pdo->prepare('SELECT id, name, road_name, road_code, kp1, kp2, status FROM map WHERE name = ? AND road_code = ? AND road_name = ?');
		$stmt->execute([$name, $roadCode, $roadName]);
		foreach ($stmt->fetchAll() as $row) {
			$seen[(string) $row['id']] = true;
			$conflicts[] = self::buildConflict($row, ['same_name']);
		}

		// 2. キロポスト近接チェック（同じ道路・±5kp以内）
		$newKps = array_values(array_filter([
			self::parseKp($kp1),
			self::parseKp($kp2),
		], static fn (mixed $value): bool => $value !== null));
		if ($newKps !== []) {
			$stmt = $pdo->prepare('SELECT id, name, road_name, road_code, kp1, kp2, status FROM map WHERE road_code = ? AND road_name = ? AND (kp1 IS NOT NULL OR kp2 IS NOT NULL)');
			$stmt->execute([$roadCode, $roadName]);
			foreach ($stmt->fetchAll() as $row) {
				$rowId = (string) $row['id'];
				if (isset($seen[$rowId])) {
					continue;
				}
				$oldKps = array_values(array_filter([
					self::parseKp(isset($row['kp1']) ? (string) $row['kp1'] : null),
					self::parseKp(isset($row['kp2']) ? (string) $row['kp2'] : null),
				], static fn (mixed $value): bool => $value !== null));
				$isClose = false;
				foreach ($newKps as $newKp) {
					foreach ($oldKps as $oldKp) {
						if (abs($newKp - $oldKp) <= 5.0) {
							$isClose = true;
							break 2;
						}
					}
				}
				if ($isClose) {
					$seen[$rowId] = true;
					$conflicts[] = self::buildConflict($row, ['kp_close']);
				}
			}
		}

		return $conflicts;
	}

	/**
	 * キロポスト文字列を数値化する（V1 parseKp 相当）。
	 * "A123.4" や "123.4KP" のような形式に対応する。
	 */
	public static function parseKp(?string $raw): ?float
	{
		if ($raw === null || trim($raw) === '') {
			return null;
		}
		if (preg_match('/^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$/u', trim($raw), $match) === 1) {
			return (float) $match[2];
		}
		return null;
	}

	/**
	 * 指定地点から近い局を最大50件返す（V1 Survey/Map.php 相当・ライン中点からの距離順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function nearbyMapRows(?float $lat, ?float $lng): array
	{
		$sridFix = static fn (string $column): string => 'ST_GeomFromWKB(ST_AsWKB(' . $column . '),4326)';
		$pointExpr = "ST_PointFromText(CONCAT('POINT(',:lng,' ',:lat,')'),4326)";
		$midUp = self::midPointExpr('line_up', $sridFix);
		$midDown = self::midPointExpr('line_down', $sridFix);
		$sql = 'SELECT
				id,name,operator,road_code,road_name,pref,
				status,data_status,
				ST_AsGeoJSON(' . $sridFix('line_up') . ') AS line_up_geojson,
				ST_AsGeoJSON(' . $sridFix('line_down') . ') AS line_down_geojson,
				COALESCE(
					ST_Distance_Sphere(' . $midUp . ',' . $pointExpr . '),
					ST_Distance_Sphere(' . $midDown . ',' . $pointExpr . '),
					9999999
				) AS dist
			FROM map
			ORDER BY dist ASC
			LIMIT 50';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute([':lat' => $lat, ':lng' => $lng]);
		$rows = $stmt->fetchAll();
		return is_array($rows) ? $rows : [];
	}

	/**
	 * 受信報告用: 局のライン中点までの距離を返す（V1 Reception/Report.php 相当）。
	 *
	 * @return array{id:string,dist:float|string|null}|null
	 */
	public static function distanceRow(string $mapId, float $lat, float $lng): ?array
	{
		$sridFix = static fn (string $column): string => 'ST_GeomFromWKB(ST_AsWKB(' . $column . '),4326)';
		$pointExpr = "ST_PointFromText(CONCAT('POINT(',:lng,' ',:lat,')'),4326)";
		$midUp = self::midPointExpr('line_up', $sridFix);
		$midDown = self::midPointExpr('line_down', $sridFix);
		$sql = 'SELECT id,
				COALESCE(ST_Distance_Sphere(' . $midUp . ',' . $pointExpr . '),ST_Distance_Sphere(' . $midDown . ',' . $pointExpr . ')) AS dist
			FROM map WHERE id = :map_id';
		$stmt = Database::map()->prepare($sql);
		$stmt->execute([':lat' => $lat, ':lng' => $lng, ':map_id' => $mapId]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * ラインの始点・終点の中点を求める SQL 式（SRID 4326 固定）。
	 *
	 * @param callable(string):string $sridFix
	 */
	private static function midPointExpr(string $column, callable $sridFix): string
	{
		$fixed = $sridFix($column);
		$startX = 'ST_X(ST_StartPoint(' . $fixed . '))';
		$endX = 'ST_X(ST_EndPoint(' . $fixed . '))';
		$startY = 'ST_Y(ST_StartPoint(' . $fixed . '))';
		$endY = 'ST_Y(ST_EndPoint(' . $fixed . '))';
		return "ST_PointFromText(CONCAT('POINT(',(" . $startX . ' + ' . $endX . ') / 2,'
			. "' ',("
			. $startY . ' + ' . $endY
			. ") / 2,')'),4326)";
	}

	/**
	 * INSERT / UPDATE 共通のバインド値。
	 *
	 * @param array<string,mixed> $values
	 * @return array<string,mixed>
	 */
	private static function insertParams(string $id, array $values): array
	{
		return [
			':id' => $id,
			':name' => $values['name'] ?? '',
			':description' => $values['description'] ?? '',
			':generation' => $values['generation'] ?? null,
			':generation2' => $values['generation2'] ?? null,
			':generation_2' => $values['generation_2'] ?? null,
			':generation2_2' => $values['generation2_2'] ?? null,
			':operator' => $values['operator'] ?? '',
			':road_code' => $values['road_code'] ?? '',
			':road_name' => $values['road_name'] ?? '',
			':pref' => $values['pref'] ?? null,
			':line_up' => $values['line_up'] ?? null,
			':line_down' => $values['line_down'] ?? null,
			':kp1' => $values['kp1'] ?? null,
			':kp2' => $values['kp2'] ?? null,
			':ic1' => $values['ic1'] ?? null,
			':ic2' => $values['ic2'] ?? null,
			':cable' => $values['cable'] ?? null,
			':move_id' => $values['move_id'] ?? null,
			':data_status' => $values['data_status'] ?? null,
			':status' => $values['status'] ?? 0,
			':started_at' => $values['started_at'] ?? null,
			':closed_at' => $values['closed_at'] ?? null,
			':updated_at_map' => $values['updated_at_map'] ?? null,
		];
	}

	/**
	 * 競合候補の行を整形（status を数値化）。
	 *
	 * @param array<string,mixed> $row
	 * @param list<string>        $reasons
	 * @return array<string,mixed>
	 */
	private static function buildConflict(array $row, array $reasons): array
	{
		$row['reasons'] = $reasons;
		$row['status'] = (int) $row['status'];
		return $row;
	}
}
