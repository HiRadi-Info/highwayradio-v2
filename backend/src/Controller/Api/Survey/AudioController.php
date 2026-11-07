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
 * POST /api/survey/audio（V1 src/router/Api/Survey/Audio.php 相当）。
 *
 * 音声（mp3 / m4a / ogg）を img CDN へ転送する。
 */
final class AudioController
{
	#[Route('/api/survey/audio', name: 'api.survey.audio', methods: ['POST', 'GET'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$mapId = is_string($_POST['map_id'] ?? null) ? trim((string) $_POST['map_id']) : '';
		$file = $_FILES['audio'] ?? null;
		if ($mapId === '' || !is_array($file)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		// パストラバーサル対策（外部アップロードサーバーへのディレクトリ指定をUUIDに限定）
		if (!Uuid::isValid($mapId)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if ((int) ($file['size'] ?? 0) > Media::MAX_AUDIO_BYTES) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		// 拡張子・MIME チェック（mp3 / m4a / ogg のみ）
		$name = (string) ($file['name'] ?? '');
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($ext, Media::audioExtensions(), true)) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}
		$tmpPath = (string) ($file['tmp_name'] ?? '');
		$mime = $tmpPath !== '' ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath) : '';
		if (!in_array($mime, Media::audioMimes(), true)) {
			return Response::json(['status' => false, 'code' => 5], 400);
		}

		// ファイル名をサーバー側で生成（画像と同じ方式）し、画像鯖へ転送
		$fileName = Media::uploadAudio($mapId, $file, $mime);
		if ($fileName === null) {
			return Response::json(['status' => false, 'code' => 99], 500);
		}

		SurveyRepository::updateStatusCount('audio', 1);
		return Response::json(['status' => true, 'code' => 0, 'file' => $fileName]);
	}
}
