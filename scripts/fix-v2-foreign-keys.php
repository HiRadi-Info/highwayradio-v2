<?php
declare(strict_types=1);

/**
 * V2 複製 DB の外部キー参照先を V1 から V2（*_v2）へ貼り替える。
 *
 * scripts/setup-phase2.ps1 が V1 のスキーマを複製した際、外部キーが V1 DB
 * （highwayradio_act / highwayradio_map など）を参照したままになることがある。
 * そのままだと V2 専用ユーザーでの書き込みが FK 違反になるため、同じ DB 群の
 * V2 側スキーマへ向け直す。冪等（貼り替え済みなら何もしない）。
 *
 * 使い方: php scripts/fix-v2-foreign-keys.php
 */

require dirname(__DIR__) . '/backend/src/bootstrap.php';

use App\Config;
use App\Database\Database;

$names = (array) Config::get('database.names', []);
$keys = array_keys($names);
$schemaOf = static function (string $key) use ($names): string {
	return (string) ($names[$key] ?? ('highwayradio_' . $key . '_v2'));
};

/**
 * V1 スキーマ名を V2 の複製スキーマ名へ変換する。
 */
$v2Schema = static function (string $schema) use ($names): string {
	foreach ($names as $key => $name) {
		if ($schema === (string) $name) {
			return (string) $name;
		}
		if ($schema === 'highwayradio_' . $key) {
			return (string) $name;
		}
	}
	return $schema;
};

$totalFixed = 0;
foreach ($keys as $key) {
	try {
		$pdo = Database::get((string) $key);
	} catch (\Throwable $e) {
		echo '[skip] ' . $key . ': ' . $e->getMessage() . PHP_EOL;
		continue;
	}
	$schema = $schemaOf((string) $key);

	$sql = 'SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.ORDINAL_POSITION,'
		. ' k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,'
		. ' r.UPDATE_RULE, r.DELETE_RULE'
		. ' FROM information_schema.KEY_COLUMN_USAGE k'
		. ' JOIN information_schema.REFERENTIAL_CONSTRAINTS r'
		. '   ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME'
		. ' WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL'
		. ' ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION';
	$stmt = $pdo->prepare($sql);
	$stmt->execute([$schema]);
	$rows = $stmt->fetchAll();

	$fks = [];
	foreach ($rows as $row) {
		$refSchema = (string) $row['REFERENCED_TABLE_SCHEMA'];
		if ($refSchema === $schema || str_ends_with($refSchema, '_v2')) {
			continue;
		}
		$id = (string) $row['TABLE_NAME'] . '.' . (string) $row['CONSTRAINT_NAME'];
		if (!isset($fks[$id])) {
			$fks[$id] = [
				'table' => (string) $row['TABLE_NAME'],
				'constraint' => (string) $row['CONSTRAINT_NAME'],
				'columns' => [],
				'refColumns' => [],
				'refTable' => (string) $row['REFERENCED_TABLE_NAME'],
				'refSchema' => $refSchema,
				'delete' => (string) $row['DELETE_RULE'],
				'update' => (string) $row['UPDATE_RULE'],
			];
		}
		$fks[$id]['columns'][] = (string) $row['COLUMN_NAME'];
		$fks[$id]['refColumns'][] = (string) $row['REFERENCED_COLUMN_NAME'];
	}

	foreach ($fks as $fk) {
		$targetSchema = $v2Schema((string) $fk['refSchema']);
		$columns = implode(', ', array_map(static fn (string $c): string => chr(96) . $c . chr(96), $fk['columns']));
		$refColumns = implode(', ', array_map(static fn (string $c): string => chr(96) . $c . chr(96), $fk['refColumns']));
		$onDelete = in_array($fk['delete'], ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true) ? $fk['delete'] : 'RESTRICT';
		$onUpdate = in_array($fk['update'], ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true) ? $fk['update'] : 'RESTRICT';
		$bt = chr(96);

		try {
			$pdo->exec('ALTER TABLE ' . $bt . $fk['table'] . $bt . ' DROP FOREIGN KEY ' . $bt . $fk['constraint'] . $bt);
			$pdo->exec(
				'ALTER TABLE ' . $bt . $fk['table'] . $bt . ' ADD CONSTRAINT ' . $bt . $fk['constraint'] . $bt
				. ' FOREIGN KEY (' . $columns . ')'
				. ' REFERENCES ' . $bt . $targetSchema . $bt . '.' . $bt . $fk['refTable'] . $bt . ' (' . $refColumns . ')'
				. ' ON DELETE ' . $onDelete . ' ON UPDATE ' . $onUpdate
			);
			$totalFixed++;
			echo '[fixed] ' . $schema . '.' . $fk['table'] . '.' . $fk['constraint']
				. ' -> ' . $targetSchema . '.' . $fk['refTable'] . PHP_EOL;
		} catch (\Throwable $e) {
			echo '[error] ' . $schema . '.' . $fk['table'] . '.' . $fk['constraint'] . ': ' . $e->getMessage() . PHP_EOL;
		}
	}
}

echo 'done. fixed=' . $totalFixed . PHP_EOL;
