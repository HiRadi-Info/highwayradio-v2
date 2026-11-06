<?php
declare(strict_types=1);

namespace App\Support;

use App\Database\Database;
use DateTime;
use Throwable;

/**
 * ユーザーの貢献度（過去1年）と GitHub 風グラフ。
 * V1 src/function.php の getContributions() / contributionGraphHtml() を移植する。
 */
final class ContributionGraph
{
	/**
	 * 過去1年の貢献度を集計する。
	 *
	 * @return array{total:int,survey:int,check:int,comment:int,days:array<string,int>}
	 */
	public static function forUser(string $userId): array
	{
		$days = [];
		$total = 0;
		$survey = 0;
		$check = 0;
		$comment = 0;

		try {
			$sql = "SELECT DATE(created_at) AS d, type, COUNT(*) AS c FROM point"
				. " WHERE user = ? AND type IN ('survey_1','survey_2','check_1','check_2')"
				. ' AND created_at >= NOW() - INTERVAL 1 YEAR GROUP BY d, type';
			$stmt = Database::act()->prepare($sql);
			$stmt->execute([$userId]);
			foreach ($stmt->fetchAll() as $row) {
				$date = (string) $row['d'];
				$count = (int) $row['c'];
				$days[$date] = ($days[$date] ?? 0) + $count;
				$total += $count;
				if (str_starts_with((string) $row['type'], 'survey_')) {
					$survey += $count;
				} else {
					$check += $count;
				}
			}
		} catch (Throwable $e) {
			error_log('ContributionGraph point error: ' . $e->getMessage());
		}

		try {
			$sql = 'SELECT DATE(updated_at) AS d, COUNT(*) AS c FROM comment'
				. ' WHERE user = ? AND updated_at >= NOW() - INTERVAL 1 YEAR GROUP BY d';
			$stmt = Database::comment()->prepare($sql);
			$stmt->execute([$userId]);
			foreach ($stmt->fetchAll() as $row) {
				$date = (string) $row['d'];
				$count = (int) $row['c'];
				$days[$date] = ($days[$date] ?? 0) + $count;
				$total += $count;
				$comment += $count;
			}
		} catch (Throwable $e) {
			error_log('ContributionGraph comment error: ' . $e->getMessage());
		}

		return ['total' => $total, 'survey' => $survey, 'check' => $check, 'comment' => $comment, 'days' => $days];
	}

	/**
	 * GitHub 風の緑のグラフ HTML を生成する（信頼済み HTML）。
	 *
	 * @param array{total?:int,survey?:int,check?:int,comment?:int,days?:array<string,int>} $contrib
	 */
	public static function html(array $contrib): string
	{
		$days = is_array($contrib['days'] ?? null) ? $contrib['days'] : [];
		$end = new DateTime('today');
		$start = (clone $end)->modify('-370 days');
		$start->modify('last sunday');

		$cells = [];
		$week = [];
		$current = clone $start;
		while ($current <= $end) {
			$key = $current->format('Y-m-d');
			$count = $days[$key] ?? 0;
			$level = $count === 0 ? 0 : ($count === 1 ? 1 : ($count <= 3 ? 2 : ($count <= 6 ? 3 : 4)));
			$week[] = ['date' => $key, 'level' => $level, 'count' => $count];
			if ((int) $current->format('w') === 6) {
				$cells[] = $week;
				$week = [];
			}
			$current->modify('+1 day');
		}
		if ($week !== []) {
			$cells[] = $week;
		}

		$colors = ['#ebedf0', '#9be9a8', '#40c463', '#30a14e', '#216e39'];

		$monthColumns = [];
		$previousMonth = '';
		foreach ($cells as $index => $weekCells) {
			if ($weekCells === []) {
				continue;
			}
			$month = date('Y-m', strtotime($weekCells[0]['date']));
			if ($month !== $previousMonth) {
				$monthColumns[$index] = (int) date('n', strtotime($weekCells[0]['date']));
				$previousMonth = $month;
			}
		}
		$monthLabels = '';
		foreach ($monthColumns as $index => $month) {
			$monthLabels .= '<span style="grid-column: ' . ($index + 1) . '">' . date('M', mktime(0, 0, 0, $month, 1)) . '</span>';
		}

		$grid = '';
		for ($row = 0; $row < 7; $row++) {
			$grid .= '<div class="contrib-row">';
			foreach ($cells as $weekCells) {
				$cell = $weekCells[$row] ?? null;
				if ($cell !== null) {
					$tip = (new DateTime($cell['date']))->format('Y年n月j日') . ': ' . $cell['count'] . '件';
					$class = 'contrib-cell' . ($row === 0 ? ' tip-left' : ($row === 6 ? ' tip-right' : ''));
					$grid .= '<div class="' . $class . '" style="background:' . $colors[$cell['level']] . '" data-tip="' . e($tip) . '"></div>';
				} else {
					$grid .= '<div class="contrib-cell empty"></div>';
				}
			}
			$grid .= '</div>';
		}

		return '<div class="contrib-graph">'
			. '<div class="contrib-months">' . $monthLabels . '</div>'
			. '<div class="contrib-body">'
			. '<div class="contrib-weekdays"><span>月</span><span>水</span><span>金</span></div>'
			. '<div class="contrib-grid">' . $grid . '</div>'
			. '</div></div>';
	}
}
