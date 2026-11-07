<?php
declare(strict_types = 1);
namespace Router\Api\Survey;

\Router\Api\LegacyVendor::ensure();

class Audio {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$mapId = $_POST["map_id"] ?? "";
		if(empty($mapId) || empty($_FILES["audio"])) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		// パストラバーサル対策（外部アップロードサーバーへのディレクトリ指定をUUIDに限定）
		if(!\isValidMapId($mapId)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$file = $_FILES["audio"];
		if($file["error"] !== UPLOAD_ERR_OK) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		$maxFileSize = 10 * 1024 * 1024; // 10MB
		if($file["size"] > $maxFileSize) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}

		// 拡張子・MIME チェック（mp3 / m4a / ogg のみ）
		$ext = \strtolower(\pathinfo($file["name"],PATHINFO_EXTENSION));
		$allowedExt = ["mp3","m4a","ogg"];
		if(!\in_array($ext,$allowedExt,true)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}
		$finfo = new \finfo(FILEINFO_MIME_TYPE);
		$mime = $finfo->file($file["tmp_name"]);
		$allowedMimes = [
			"audio/mpeg",       // mp3
			"audio/mp4",        // m4a
			"audio/x-m4a",      // m4a
			"audio/ogg",        // ogg
			"application/ogg",  // ogg
			"video/mp4",        // m4a（一部環境）
		];
		if(!\in_array($mime,$allowedMimes,true)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 5]);
			exit;
		}

		// ファイル名をサーバー側で生成（画像と同じ方式）
		$fileName = \bin2hex(\random_bytes(6)).".".$ext;

		// 画像鯖（upload.highwayradio.f5.si）に転送
		$postFields = [
			"apiKey" => VALID_KEY,
			"timestamp" => \microtime(true),
			"uuidDir" => $mapId,
			"file[0]" => new \CURLFile($file["tmp_name"],$mime,$fileName)
		];
		$ch = \curl_init();
		\curl_setopt_array($ch,[
			CURLOPT_URL => "https://upload.highwayradio.f5.si/upload.php",
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $postFields,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 60,
			CURLOPT_USERAGENT => "Highway-Radio-Audio-Uploader/1.0 (+https://highwayradio.cloudfree.jp/)"
		]);
		$response = \curl_exec($ch);
		if(\curl_errno($ch)) {
			\error_log("Audio CURL Error: ".\curl_error($ch));
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 99]);
			exit;
		}
		$result = \json_decode($response,true);
		if(!$result || !isset($result["status"]) || $result["status"] !== true || ($result["return"][0]["code"] ?? -1) !== 0) {
			\error_log("Audio upload rejected: ".\substr($response,0,300));
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 99]);
			exit;
		}

		\updateStatusCount("audio",1);
		\echoJson(["status" => true,"code" => 0,"file" => $fileName]);
		exit;
	}
}
