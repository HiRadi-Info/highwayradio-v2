<?php
declare(strict_types=1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

class Img {
	public static function handle(string $base,...$params): void {
		$userId = $_GET["id"] ?? "";
		if(empty($userId)) {
			\http_response_code(400);
			exit;
		}

		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("SELECT id,user_id,name,email FROM users WHERE user_id = ?");
		$stmt->execute([$userId]);
		$user = $stmt->fetch();

		if(!$user) {
			\header("Content-Type: image/svg+xml");
			echo <<<XML
			<?xml version="1.0"?>
			<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="256px" height="256px" viewBox="0 0 256 256" version="1.1">
			</svg>
			XML;
			exit;
		}

		$visibility = \getProfileVisibility($user["id"]);
		if(($visibility & 14) === 14) {
			\header("Content-Type: image/svg+xml");
			echo <<<XML
			<?xml version="1.0"?>
			<svg xmlns="http://www.w3.org/2000/svg" width="256px" height="256px" viewBox="0 0 256 256">
			<rect fill="#e5e7eb" width="256" height="256"/>
			<text x="50%" y="50%" alignment-baseline="middle" text-anchor="middle" font-size="120" font-weight="bold" fill="#9ca3af" dominant-baseline="middle" dy=".1em" style="font-family: sans-serif;">?</text>
			</svg>
			XML;
			exit;
		}

		// アップロードされた画像があれば、それをそのまま返す（アップロード時に AVIF へ変換して保存している）
		$avatarFile = \avatarFilePath($user["id"]);
		if(\avatarSource($user["id"]) === "upload" && \is_file($avatarFile)) {
			$mtime = (int)\filemtime($avatarFile);
			$etag = '"'.\md5($mtime."-".(string)\filesize($avatarFile)).'"';
			\header("Cache-Control: public, max-age=600");
			\header("ETag: ".$etag);
			\header("Last-Modified: ".\gmdate("D, d M Y H:i:s",$mtime)." GMT");
			if(($_SERVER["HTTP_IF_NONE_MATCH"] ?? "") === $etag) {
				\http_response_code(304);
				exit;
			}
			\header("Content-Type: image/avif");
			\readfile($avatarFile);
			exit;
		}

		$gravatarUrl = "https://www.gravatar.com/avatar/".\md5(\strtolower(\trim($user["email"])))."?d=404&s=256";
		$existsFile = \HWR_ROOT . "/data/account/".$user["id"]."/gravatar";

		if(\file_exists($existsFile) && \time() - \filemtime($existsFile) < 86400) {
			\header("Location: ".$gravatarUrl);
			exit;
		}

		$headers = @\get_headers($gravatarUrl);
		if($headers && \strpos($headers[0],"200")) {
			$dir = \dirname($existsFile);
			if(!\is_dir($dir)) {
				\mkdir($dir,0755,true);
			}
			\touch($existsFile);
			\header("Location: ".$gravatarUrl);
			exit;
		}

		$color = \nameToColor($user);
		$name = \htmlspecialchars(\getDisplayName($user["name"]),ENT_XML1,"UTF-8");

		\header("Content-Type: image/svg+xml");
		echo <<<XML
		<?xml version="1.0"?>
		<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="256px" height="256px" viewBox="0 0 256 256" version="1.1">
		<rect fill="#{$color['background']}" width="256" height="256"/>
		<text x="50%" y="50%" style="color: #{$color['color']}; line-height: 1; font-family: -apple-system,BlinkMacSystemFont,'Segoe UI','Roboto','Oxygen','Ubuntu','Fira Sans','Droid Sans','Helvetica Neue',sans-serif;" alignment-baseline="middle" text-anchor="middle" font-size="100" font-weight="400" dy=".1em" dominant-baseline="middle" fill="#{$color['color']}">{$name}</text>
		</svg>
		XML;
		exit;
	}
}