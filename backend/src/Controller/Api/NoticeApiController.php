<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeRepository;
use App\Routing\Route;
use App\Support\NoticeHtml;

/**
 * GET /api/notice（V1 src/router/Api/Notice.php 相当）。
 *
 * ?for=act|normal|all（不正値は act）, ?id=... で1件、無指定で一覧。
 */
final class NoticeApiController
{
	#[Route('/api/notice', name: 'api.notice', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$for = $request->queryString('for', 'act');
		if (!in_array($for, ['act', 'normal', 'all'], true)) {
			$for = 'act';
		}

		$id = $request->queryString('id');
		if ($id !== '') {
			$notice = NoticeRepository::apiFind($id, $for);
			if ($notice === null) {
				return Response::json(['status' => false], 404);
			}
			// 表示用のサニタイズ済み HTML（content は互換のためそのまま残す）
			$notice['html'] = NoticeHtml::toHtml((string) ($notice['content'] ?? ''));
			return Response::json(['status' => true, 'notice' => $notice]);
		}

		return Response::json(['status' => true, 'notice' => NoticeRepository::apiList($for)]);
	}
}
