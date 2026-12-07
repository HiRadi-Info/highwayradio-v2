<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\InfoPanelRepository;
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
		for ($index = 1; $index <= InfoPanelRepository::PANEL_COUNT; $index++) {
			$result['info-' . $index] = array_map(
				static function (array $entry): array {
					return [
						'desc1' => $entry['desc1'],
						'desc2' => $entry['desc2'],
						'icon' => $entry['icon'] !== '' ? 'data/img/info/' . $entry['icon'] . '.svg' : null,
						'foreground' => $entry['foreground'] !== '' ? 'data/img/C2-info-' . $entry['foreground'] . '.svg' : null,
						'center1' => $entry['center1'],
						'center2' => $entry['center2'],
					];
				},
				InfoPanelRepository::entries($index),
			);
		}

		return Response::json($result);
	}
}
