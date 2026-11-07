<?php
declare(strict_types=1);

namespace App\Controller\Api\Survey;

use App\Http\Request;
use App\Http\Response;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Media;
use App\Support\Uuid;

/**
 * POST /api/survey/upload（V1 src/router/Api/Survey/Upload.php 相当）。
 *
 * 画像を AVIF 化して img CDN へ転送する（multipart・$_POST / $_FILES を V1 と同じく参照）。
 */
final class UploadController
{
	#[Route('/api/survey/upload', name: 'api.survey.upload', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$mapId = is_string($_POST['map_id'] ?? null) ? trim((string) $_POST['map_id']) : '';
		$files = $_FILES['images'] ?? null;
		if ($mapId === '' || !is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		// パストラバーサル対策（外部アップロードサーバーへのディレクトリ指定をUUIDに限定）
		if (!Uuid::isValid($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		// 多重アップロードのリソース枯渇対策（1リクエスト最大20枚）
		if (count($files['name']) > Media::MAX_IMAGE_COUNT) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}

		$uploadedNames = Media::uploadImages($mapId, $files);
		if ($uploadedNames === []) {
			return Response::json(['status' => false, 'code' => 2]);
		}

		SurveyRepository::updateStatusCount('img', count($uploadedNames));
		return Response::json([
			'status' => true,
			'code' => 0,
			'files' => $uploadedNames,
		]);
	}
}
