<?php
declare(strict_types=1);

namespace App\Support;

use App\Data\OperatorData;
use App\Data\PrefData;
use App\Data\StatusData;

/**
 * 編集履歴の表示変換。
 * V1 src/function.php の editFieldMap() / formatEditValue() / diffLines() / compactDiffLines() を移植する。
 */
final class EditHistory
{
	/** @var array<int,string> */
	private const GENERATIONS = [
		1 => '初代',
		2 => '第2世代',
		3 => '第3世代',
		4 => '第4世代',
		5 => '第5世代',
		88 => '路側情報板（縦）',
		89 => '路側情報板（横）',
		99 => 'なし',
	];

	/**
	 * フィールド定義（V1 editFieldMap 相当）。
	 *
	 * @return array<string,array{label:string,map?:array<int|string,string>,func?:callable,line?:bool}>
	 */
	public static function fieldMap(): array
	{
		return [
			'name' => ['label' => '局名'],
			'description' => ['label' => '説明'],
			'generation' => ['label' => '世代（標識）【上り線】', 'map' => self::GENERATIONS],
			'generation2' => ['label' => '世代（電光掲示板）【上り線】', 'map' => self::GENERATIONS],
			'generation_2' => ['label' => '世代（標識）【下り線】', 'map' => self::GENERATIONS],
			'generation2_2' => ['label' => '世代（電光掲示板）【下り線】', 'map' => self::GENERATIONS],
			'operator' => ['label' => '管理会社', 'func' => static fn (mixed $v): string => OperatorData::name((string) $v)],
			'road_code' => ['label' => 'ナンバリング'],
			'road_name' => ['label' => '道路名'],
			'pref' => ['label' => '都道府県', 'func' => static fn (mixed $v): string => PrefData::name((int) $v) ?? (string) $v],
			'cable' => ['label' => '漏洩同軸ケーブル', 'map' => StatusData::CABLE],
			'status' => ['label' => '状態', 'map' => StatusData::STATION_STATUS],
			'move_id' => ['label' => '統合先ID'],
			'kp1' => ['label' => '始まりキロポスト'],
			'kp2' => ['label' => '終わりキロポスト'],
			'ic1' => ['label' => '始まり施設'],
			'ic2' => ['label' => '終わり施設'],
			'started_at' => ['label' => '放送開始年'],
			'closed_at' => ['label' => '放送終了年'],
			'updated_at_map' => ['label' => '施設更新年'],
			'data_status' => ['label' => 'データ状態', 'map' => StatusData::DATA_STATUS],
			'line_up' => ['label' => '上り線ライン', 'line' => true],
			'line_down' => ['label' => '下り線ライン', 'line' => true],
		];
	}

	/**
	 * フィールド値を表示用文字列へ変換する（V1 formatEditValue 相当）。
	 */
	public static function formatValue(string $field, mixed $value): string
	{
		if ($value === null || $value === '') {
			return '（未設定）';
		}
		$definition = self::fieldMap()[$field] ?? null;
		if ($definition === null) {
			return (string) $value;
		}
		if (isset($definition['map'])) {
			return (string) ($definition['map'][$value] ?? $value);
		}
		if (isset($definition['func'])) {
			return (string) $definition['func']($value);
		}
		return (string) $value;
	}

	public static function typeLabel(string $type): string
	{
		return $type === 'create' ? '作成' : '編集';
	}

	/**
	 * created_at を表示用（Y/m/d H:i）に変換する。
	 */
	public static function time(string $createdAt): string
	{
		$timestamp = strtotime($createdAt);
		return $timestamp === false ? $createdAt : date('Y/m/d H:i', $timestamp);
	}

	/**
	 * 行ベースの LCS diff（V1 diffLines 相当）。
	 *
	 * @return list<array{type:string,text:string}>
	 */
	public static function diffLines(string $old, string $new): array
	{
		$a = $old === '' ? [] : explode("\n", str_replace("\r\n", "\n", $old));
		$b = $new === '' ? [] : explode("\n", str_replace("\r\n", "\n", $new));
		$n = count($a);
		$m = count($b);

		$dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
		for ($i = $n - 1; $i >= 0; $i--) {
			for ($j = $m - 1; $j >= 0; $j--) {
				$dp[$i][$j] = $a[$i] === $b[$j]
					? $dp[$i + 1][$j + 1] + 1
					: max($dp[$i + 1][$j], $dp[$i][$j + 1]);
			}
		}

		$lines = [];
		$i = 0;
		$j = 0;
		while ($i < $n && $j < $m) {
			if ($a[$i] === $b[$j]) {
				$lines[] = ['type' => 'same', 'text' => $a[$i]];
				$i++;
				$j++;
			} elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
				$lines[] = ['type' => 'remove', 'text' => $a[$i]];
				$i++;
			} else {
				$lines[] = ['type' => 'add', 'text' => $b[$j]];
				$j++;
			}
		}
		while ($i < $n) {
			$lines[] = ['type' => 'remove', 'text' => $a[$i]];
			$i++;
		}
		while ($j < $m) {
			$lines[] = ['type' => 'add', 'text' => $b[$j]];
			$j++;
		}
		return $lines;
	}

	/**
	 * same 行を文脈表示に圧縮する（V1 compactDiffLines 相当）。
	 *
	 * @param list<array{type:string,text:string}> $lines
	 * @return list<array{type:string,text:string}>
	 */
	public static function compactDiffLines(array $lines, int $context = 2): array
	{
		$result = [];
		$count = count($lines);
		$i = 0;
		while ($i < $count) {
			$line = $lines[$i];
			if ($line['type'] !== 'same') {
				$result[] = $line;
				$i++;
				continue;
			}
			$j = $i;
			while ($j < $count && $lines[$j]['type'] === 'same') {
				$j++;
			}
			$sameCount = $j - $i;
			if ($sameCount <= $context * 2) {
				for ($k = $i; $k < $j; $k++) {
					$result[] = $lines[$k];
				}
			} else {
				for ($k = 0; $k < $context; $k++) {
					$result[] = $lines[$i + $k];
				}
				$result[] = ['type' => 'same', 'text' => '…（' . ($sameCount - $context * 2) . ' 行省略）'];
				for ($k = $sameCount - $context; $k < $sameCount; $k++) {
					$result[] = $lines[$i + $k];
				}
			}
			$i = $j;
		}
		return $result;
	}

	/**
	 * changes をビュー契約（label / lines / line_note）へ変換する。
	 *
	 * @param list<array<string,mixed>> $changes
	 * @return list<array{label:string,lines:list<array{type:string,text:string}>,line_note:?string}>
	 */
	public static function presentChanges(array $changes): array
	{
		$presented = [];
		foreach ($changes as $change) {
			$field = (string) ($change['field'] ?? '');
			if ($field === '') {
				continue;
			}
			$definition = self::fieldMap()[$field] ?? null;
			$label = (string) ($definition['label'] ?? $field);

			if (!empty($definition['line'])) {
				$oldLine = $change['old'] ?? null;
				$newLine = $change['new'] ?? null;
				if ($oldLine === null && $newLine === null && empty($change['changed'])) {
					continue;
				}
				if (!empty($change['changed'])) {
					$lineNote = 'ラインが変更されました（内容は省略）';
				} elseif ($newLine !== null) {
					$lineNote = 'ラインが設定されました（内容は省略）';
				} else {
					$lineNote = 'ラインが削除されました';
				}
				$presented[] = ['label' => $label, 'lines' => [], 'line_note' => $lineNote];
				continue;
			}

			$oldText = self::formatValue($field, $change['old'] ?? null);
			$newText = self::formatValue($field, $change['new'] ?? null);
			$presented[] = [
				'label' => $label,
				'lines' => self::compactDiffLines(self::diffLines($oldText, $newText)),
				'line_note' => null,
			];
		}
		return $presented;
	}
}
