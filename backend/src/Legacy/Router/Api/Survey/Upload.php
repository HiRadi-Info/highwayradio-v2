<?php
declare(strict_types = 1);
namespace Router\Api\Survey;

\Router\Api\LegacyVendor::ensure();

class Upload {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		if(!\accountCheck()) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$mapId = $_POST["map_id"] ?? "";
		if(empty($mapId) || empty($_FILES["images"])) {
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
		$files = $_FILES["images"];
		// 多重アップロードのリソース枯渇対策（1リクエスト最大20枚）
		if(\count($files["name"]) > 20) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$allowedTypes = ["image/jpeg","image/png","image/webp","image/gif","image/avif"];
		$maxFileSize = 20 * 1024 * 1024;
		$tempFiles = [];
		$uploadedNames = [];
		for($i = 0; $i < \count($files["name"]); $i++) {
			$tmpPath = $files["tmp_name"][$i];
			$fileSize = $files["size"][$i];
			$fileError = $files["error"][$i];
			$finfo = new \finfo(FILEINFO_MIME_TYPE);
			$fileType = $finfo->file($tmpPath);
			if($fileError !== UPLOAD_ERR_OK) continue;
			if(!\in_array($fileType,$allowedTypes)) continue;
			if($fileSize > $maxFileSize) continue;
			$avifData = \convertToAvif($tmpPath,80);
			if(!$avifData) continue;
			$fileName = \bin2hex(\random_bytes(6)).".avif";
			$tempFiles[] = [
				"name" => $fileName,
				"data" => $avifData
			];
		}
		if(!empty($tempFiles)) {
			$postFields = [
				"apiKey" => VALID_KEY,
				"timestamp" => \microtime(true),
				"uuidDir" => $mapId
			];
			$tempPaths = [];
			foreach($tempFiles as $i => $file) {
				$tempPath = \tempnam(\sys_get_temp_dir(),"avif_");
				\file_put_contents($tempPath,$file["data"]);
				$tempPaths[] = $tempPath;
				$postFields["file[{$i}]"] = new \CURLFile($tempPath,"image/avif",$file["name"]);
			}
			$ch = \curl_init();
			\curl_setopt_array($ch,[
				CURLOPT_URL => "https://upload.highwayradio.f5.si/upload.php",
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $postFields,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 60,
				CURLOPT_USERAGENT => "Highway-Radio-Image-Uploader/1.0 (+https://highwayradio.cloudfree.jp/)"
			]);
			$response = \curl_exec($ch);
			if(\curl_errno($ch)) {
				\error_log("CURL Error: ".\curl_error($ch));
				$result = null;
			} else {
				$result = \json_decode($response,true);
			}
			foreach($tempPaths as $path) {
				@\unlink($path);
			}
			if($result && isset($result["status"]) && $result["status"] === true) {
				$allSuccess = true;
				foreach($result["return"] ?? [] as $ret) {
					if($ret["code"] !== 0) {
						$allSuccess = false;
						break;
					}
				}
				if($allSuccess) {
					$uploadedNames = \array_map(fn($f) => $f["name"],$tempFiles);
				}
			}
		}
		if(empty($uploadedNames)) {
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		\updateStatusCount("img",\count($uploadedNames));
		\echoJson([
			"status" => true,
			"code" => 0,
			"files" => $uploadedNames
		]);
		exit;
	}
}