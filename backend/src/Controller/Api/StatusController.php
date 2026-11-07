<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

/**
 * GET /api/status（V1 src/router/Api/Status.php 相当）。
 * data/internal/status_* のカウンタを返す。
 */
final class StatusController
{
	#[Route('/api/status', name: 'api.status', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$read = static function (string $type): int {
			$file = content_path('internal/status_' . $type);
			return file_exists($file) ? (int) file_get_contents($file) : 0;
		};

		return Response::json([
			'all' => $read('all'),
			'check' => $read('check'),
			'img' => $read('img'),
			'survey' => $read('survey'),
			'audio' => $read('audio'),
		]);
	}
}
