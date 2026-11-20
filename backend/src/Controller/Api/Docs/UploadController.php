<?php
declare(strict_types=1);

namespace App\Controller\Api\Docs;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Repository\SurveyRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Media;

/**
 * POST /api/docs/upload（V1 src/router/Api/Docs/Upload.php 相当）。
 *
 * 現地調査と同じく AVIF 化して外部アップロードサーバーへ送り、
 * 返ってきたファイル名を資料の images へ追記して保存する。
 */
final class UploadController
{
	#[Route('/api/docs/upload', name: 'api.docs.upload', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		// V1 Api\\Guard::require() 相当。未ログイン・停止/BAN・TOTP未認証は 401。
		if (!Auth::check()) {
			return self::fail(401, -1);
		}
		$user = Auth::user();
		if ($user === null) {
			return self::fail(401, -1);
		}
		if ((int) ($user['role'] ?? 0) < 1) {
			return self::fail(403, -1);
		}

		$docId = is_string($_POST['doc_id'] ?? null) ? trim((string) $_POST['doc_id']) : '';
		$doc = DocsRepository::findById($docId);
		$uid = (string) ($user['id'] ?? '');
		$isOwner = $uid !== '' && $doc !== null && $uid === (string) ($doc['owner'] ?? '');
		if ($doc === null || !$isOwner) {
			return self::fail(403, 1);
		}

		$files = $_FILES['images'] ?? null;
		if (!is_array($files) || !isset($files['name']) || !is_array($files['name']) || $files['name'] === []) {
			return self::fail(400, 2);
		}
		if (count($files['name']) > Media::MAX_IMAGE_COUNT) {
			return self::fail(400, 3);
		}

		$uploaded = Media::uploadImages($docId, $files);
		if ($uploaded === []) {
			// V1 は「変換できる画像が無い(4)」と「転送失敗(5)」を区別するが、
			// Media::uploadImages は両方とも空配列を返すため 4 に寄せる。
			return self::fail(400, 4);
		}

		$doc['images'] = array_slice(array_values(array_unique(array_merge($doc['images'], $uploaded))), 0, 100);
		$doc['updatedAt'] = date('Y-m-d H:i:s');
		$doc['updatedBy'] = $uid;
		$doc['updatedByName'] = (string) ($user['name'] ?? '');
		if (!DocsRepository::saveDoc($doc)) {
			return self::fail(500, 99, '保存に失敗しました');
		}

		// V1 Api/Docs/Upload.php と同じく画像登録件数を加算する。
		SurveyRepository::updateStatusCount('img', count($uploaded));

		return Response::json([
			'status' => true,
			'code' => 0,
			'files' => $uploaded,
			'images' => $doc['images'],
			'data' => DocsController::forEditor($doc, $user),
		]);
	}

	private static function fail(int $status, int $code, string $message = ''): Response
	{
		$out = ['status' => false, 'code' => $code];
		if ($message !== '') {
			$out['message'] = $message;
		}
		return Response::json($out, $status);
	}
}
