<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

/**
 * GET /api/info-panel（V1 src/router/Api/InfoPanel.php 相当）。
 * data/internal/info_panel_1〜4.csv を読み、トップページの情報板4枚分の JSON を返す。
 */
final class InfoPanelController
{
	#[Route('/api/info-panel', name: 'api.info-panel', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$result = [];
		for ($i = 1; $i <= 4; $i++) {
			$result['info-' . $i] = self::entries($i);
		}

		return Response::json($result);
	}

	/**
	 * CSV 1ファイル分（1行 = 1エントリ）を読み取る。
	 *
	 * @return list<array{desc1:string,desc2:string,icon:?string,foreground:?string,center1:bool,center2:bool}>
	 */
	private static function entries(int $index): array
	{
		$file = content_path('internal/info_panel_' . $index . '.csv');
		if (!is_file($file)) {
			return [];
		}
		$handle = fopen($file, 'r');
		if ($handle === false) {
			return [];
		}

		$entries = [];
		while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
			if (count($row) < 2 || (empty($row[0]) && empty($row[1]))) {
				continue;
			}
			$entry = [
				'desc1' => (string) ($row[0] ?? ''),
				'desc2' => (string) ($row[1] ?? ''),
				'icon' => null,
				'foreground' => null,
				'center1' => false,
				'center2' => false,
			];
			$icon = (string) ($row[2] ?? '');
			if ($icon !== '') {
				$entry['icon'] = 'data/img/info/' . $icon . '.svg';
			}
			$foreground = (string) ($row[3] ?? '');
			if ($foreground === '2' || $foreground === '3') {
				$entry['foreground'] = 'data/img/C2-info-' . $foreground . '.svg';
			}
			if (($row[4] ?? '') === 'center') {
				$entry['center1'] = true;
			}
			if (($row[5] ?? '') === 'center') {
				$entry['center2'] = true;
			}
			$entries[] = $entry;
		}
		fclose($handle);

		return $entries;
	}
}
