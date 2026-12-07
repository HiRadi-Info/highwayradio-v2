<?php
declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Http\Request;
use App\Http\Response;
use App\Repository\InfoPanelRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\InfoPanelConflictException;
use App\Support\Input;

/**
 * 情報板カスタマイズ API（管理パネル）。
 *
 * POST {"panels":{...},"titles":{...},"fingerprints":{...}} で
 * data/internal/info_panel_1〜4.csv と info_panel_config.json を保存する。
 */
final class InfoPanelController
{
	#[Route('/api/admin/info-panel', name: 'api.admin.info-panel', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 3) {
			return Response::json(['status' => false, 'code' => -2], 403);
		}

		$input = Input::jsonArray();
		if ($input === []) {
			return Response::json(['status' => false, 'code' => 'invalid', 'error' => '送信データが不正です。'], 400);
		}

		try {
			InfoPanelRepository::save(
				$input['panels'] ?? [],
				$input['titles'] ?? [],
				$input['fingerprints'] ?? [],
			);
		} catch (InfoPanelConflictException $e) {
			return Response::json([
				'status' => false,
				'code' => 'conflict',
				'error' => $e->getMessage(),
			], 409);
		} catch (\InvalidArgumentException $e) {
			return Response::json([
				'status' => false,
				'code' => 'invalid',
				'error' => $e->getMessage(),
			], 422);
		} catch (\Throwable $e) {
			error_log('Info panel save error: ' . $e->getMessage());
			return Response::json([
				'status' => false,
				'code' => 'error',
				'error' => '情報板の保存に失敗しました。',
			], 500);
		}

		return Response::json(['status' => true, 'code' => 0]);
	}
}
