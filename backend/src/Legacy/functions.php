<?php
declare(strict_types=1);
use PHPMailer\PHPMailer\PHPMailer;

\define("POINT_ARRAY",[
	"check_1" => 5,
	"check_2" => 3,
	"survey_1" => 6,
	"survey_2" => 4,
	"data_issue" => 3,
	"reception_report" => 1,
]);

/**
 * @param string $number ナンバリング
 * @return string 画像URL
 */
function numberingImg(string $number) {
	return BASE."/api/web/numbering?number=".\rawurlencode($number);
}

/**
 * @param string $dir ディレクトリ
 * @param array $exclude 除外フォルダ
 * @return ?int UNIX Time
 */
function getLatestContentMTime(string $dir,array $exclude = ["vendor",".git","node_modules"]): ?int {
	if(!\is_dir($dir)) return null;
	
	$latest = 0;
	$filter = new CallbackFilterIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS)),function($current,$key,$iterator) use($exclude) {
		$pathParts = \explode(DIRECTORY_SEPARATOR,$current->getPathname());
		return !\array_intersect($exclude,$pathParts) && $current->isFile();
	});
	
	foreach($filter as $file) {
		$mtime = $file->getMTime();
		if($mtime > $latest) $latest = $mtime;
	}
	
	return $latest === 0 ? null : $latest;
}

/**
 * @param string $file URL
 * @param string $type rel
 * @return string linkタグ HTML
 */
function addLinkTag(string $file,string $type,array $attrs = []): string {
	$attrString = "";
	foreach($attrs as $key => $value) {
		if(\is_int($key)) {
			$attrString .= " ".$value;
		} else {
			$attrString .= " ".$key."=\"".$value."\"";
		}
	}

	if(\preg_match("/^https?:\/\//",$file)) {
		return "<link rel=\"$type\" href=\"$file\"{$attrString}>\n";
	}
	
	$modified = \date("YmdHis",\filemtime($_SERVER["DOCUMENT_ROOT"].$file));
	return "<link rel=\"$type\" href=\"{$file}?r={$modified}\"{$attrString}>\n";
}

/**
 * @param string $file URL
 * @param string $type script type
 * @param array $attrs その他の属性
 * @return string scriptタグ HTML
 */
function addScriptTag(string $file,string $type = "",array $attrs = []): string {
	$attrString = "";
	foreach($attrs as $key => $value) {
		if(\is_int($key)) {
			$attrString .= " ".$value;
		} else {
			$attrString .= " ".$key."=\"".$value."\"";
		}
	}

	$type = $type ? "type=\"$type\"" : "";
	
	if(\preg_match("/^https?:\/\//",$file)) {
		return "<script {$type} src=\"{$file}\"{$attrString}></script>\n";
	}

	$modified = \date("YmdHis",\filemtime($_SERVER["DOCUMENT_ROOT"].$file));
	return "<script {$type} src=\"{$file}?r={$modified}\"{$attrString}></script>\n";
}

/**
 * @param string $date 日付
 * @param string $format フォーマット
 * @return string 差分
 */
function getDateSince(string $date,string $format = "%y-%m-%d"): string {
	return new DateTime($date)->diff(new DateTime())->format($format);
}

/**
 * @param string $body ルーターから返されたHTML
 * @return string 目次HTML
 * $bodyの内容も置き換えられる
 */
function generateTOC(string &$body): string {
	$toc = "<ul class=\"toc\">";
	$found = false;
	$currentLevel = 0;
	$levels = [
		"h2" => 0,
		"h3" => 1,
		"h4" => 2
	];
	
	$body = \preg_replace_callback(
		'#<(h[234])([^>]*)>(.*?)</\1>#s',
		function($m) use(&$toc,&$found,&$currentLevel,$levels) {
			$tag = $m[1];
			$attrs = $m[2];
			$text = \strip_tags($m[3]);
			$id = \preg_match('/id=["\']([^"\']+)["\']/',$attrs,$idm) ? $idm[1] : "toc-".\substr(\md5($text),0,6).\bin2hex(\random_bytes(2));
			
			$newLevel = $levels[$tag];
			if($newLevel > $currentLevel) {
				$indent = \str_repeat("\t",$newLevel - 1);
				$toc .= \str_repeat("\n{$indent}<ul>",$newLevel - $currentLevel);
			} elseif($newLevel < $currentLevel) {
				for($i = $currentLevel; $i > $newLevel; $i--) {
					$toc .= "\n".\str_repeat("\t",$i - 1)."</li>\n".\str_repeat("\t",$i - 1)."</ul>";
				}
				$toc .= "\n".\str_repeat("\t",$newLevel)."</li>";
			} else {
				if($found) $toc .= "</li>";
			}
			$currentLevel = $newLevel;
			$indent = \str_repeat("\t",$newLevel);
			$toc .= "\n{$indent}<li><a href=\"#{$id}\">{$text}</a>";
			$found = true;
			
			if(!\preg_match("/id=/",$attrs)) {
				$attrs .= " id=\"{$id}\"";
			}
			
			return "<{$tag}{$attrs}>{$m[3]}</{$tag}>";
		},
		$body
	);
	
	$toc .= \str_repeat("\n</li>\n</ul>",$currentLevel + 1);
	return $found ? <<<HTML
	<details style="max-width: 500px">
		<summary>目次</summary>
		{$toc}
	</details>
	HTML : "";
}

function echoJson(array|stdClass $json) {
	echo \json_encode($json,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

function base64url_encode($data): string {
	return \rtrim(\strtr(\base64_encode($data),"+/","-_"),"=");
}

function base64url_decode($data): string {
	return \base64_decode(\strtr($data,"-_","+/").\str_repeat("=",3 - (3 + \strlen($data)) % 4));
}

/**
 * JSON入力から文字列を取り出す（配列・オブジェクト・数値は空文字に正規化）
 * strict_types 下で配列が string 関数に渡ると TypeError(500) になるため
 * 各APIエンドポイントで json_decode 直後の値に適用する
 */
function inputStr(mixed $v,int $maxLen = 0): string {
	$s = \is_string($v) ? \trim($v) : "";
	if($maxLen > 0 && \mb_strlen($s) > $maxLen) $s = \mb_substr($s,0,$maxLen);
	return $s;
}

function getLockoutTime(int $attempts): int {
	if($attempts <= 0) return 0;
	return \min(60 * \pow(2,$attempts - 1),172800);
}

/**
 * @param string $email 送信先メールアドレス
 * @param string $title タイトル
 * @param string $body 内容
 */
function sendMail(string $email,string $title,string $body): bool {
	try {
		$mail = new PHPMailer(true);

		$mail->isSMTP();
		$mail->Host = "smtp.gmail.com";
		$mail->SMTPAuth = true;
		$mail->Username = "sagashi0120@gmail.com";
		$mail->Password = MAIL_APP_PASSWORD;
		$mail->SMTPSecure = "tls";
		$mail->Port = 587;
		$mail->CharSet = "UTF-8";
		$mail->XMailer = "HWR-MX1620-IV";
		$mail->Timeout = 30;

		$mail->isHTML(true);
		$mail->setFrom("sagashi0120@gmail.com","ハイウェイラジオ 情報まとめ");
		$mail->addAddress($email);
		$mail->Subject = $title;
		$mail->Body = $body;
		$mail->send();

		return true;
	} catch(Throwable $e) {
		\error_log("Mail send: {$e->getMessage()}");
		return false;
	}
}

/**
 * @param string $tmpPath 画像ファイルパス
 * @param int $quality クオリティ
 */
// #[\Deprecated]
function convertToWebP(string $tmpPath,int $quality = 80): string|false {
	try {
		$imagick = new Imagick($tmpPath);
		$isWebP = $imagick->getImageFormat() === "WEBP";
		
		if(!$isWebP) {
			$imagick->setImageBackgroundColor("transparent");
			$imagick = $imagick->mergeImageLayers(Imagick::LAYERMETHOD_MERGE);
		}
		$imagick->stripImage();
		
		if(!$isWebP) {
			$imagick->setImageFormat("webp");
			$imagick->setImageCompressionQuality($quality);
		}
		
		$data = $imagick->getImageBlob();
		$imagick->clear();
		return $data;
	} catch(Exception $e) {
		\error_log("Imagick Error: {$e->getMessage()}");
		return false;
	}
}

/**
 * @param string $tmpPath 画像ファイルパス
 * @param int $quality クオリティ
 */
function convertToAvif(string $tmpPath,int $quality = 85): string|false {
	try {
		$finfo = new \finfo(FILEINFO_MIME_TYPE);
		$mime = $finfo->file($tmpPath);
		if($mime === "image/avif") {
			return \file_get_contents($tmpPath);
		}
		$image = match($mime) {
			"image/webp" => \imagecreatefromwebp($tmpPath),
			"image/jpeg" => \imagecreatefromjpeg($tmpPath),
			"image/png" => \imagecreatefrompng($tmpPath),
			"image/gif" => \imagecreatefromgif($tmpPath),
			default => throw new \Exception("Unsupported format: {$mime}")
		};

		if($image === false) {
			throw new \Exception("Failed to load image");
		}

		\ob_start();
		\imageavif($image,null,$quality,10);
		$data = \ob_get_clean();

		if(empty($data)) {
			throw new \Exception("Failed to convert to AVIF");
		}
		return $data;
	} catch(\Throwable $e) {
		\error_log("GD Error: {$e->getMessage()}");
		return false;
	}
}

/**
 * アカウントのデータディレクトリ（data/account/{id}）
 */
function accountDataDir(string $accountId): string {
	return \HWR_ROOT."/data/account/".$accountId;
}

/** アップロードされたアバター（AVIF）の保存先 */
function avatarFilePath(string $accountId): string {
	return \accountDataDir($accountId)."/avatar.avif";
}

/**
 * アバターの種類を返す
 * upload … アップロードした画像 / gravatar … Gravatar（無ければ自動生成のアイコン）
 * 未設定は従来と同じ挙動になる gravatar。
 */
function avatarSource(string $accountId): string {
	$file = \accountDataDir($accountId)."/avatar_source";
	if(!\is_file($file)) return "gravatar";
	return \trim((string)\file_get_contents($file)) === "upload" ? "upload" : "gravatar";
}

/** アバターの更新時刻（画像URLのキャッシュ避けに使う。0は未設定） */
function avatarVersion(string $accountId): int {
	$dir = \accountDataDir($accountId);
	$times = [];
	foreach(["avatar.avif","avatar_source"] as $name) {
		$path = $dir."/".$name;
		if(\is_file($path)) $times[] = (int)\filemtime($path);
	}
	return $times === [] ? 0 : \max($times);
}

/** アバター画像のURL（版を付けるとブラウザーのキャッシュを避けられる） */
function avatarUrl(string $base,string $userId,int $version = 0): string {
	$url = $base."/api/act/img?id=".\rawurlencode($userId);
	return $version > 0 ? $url."&v=".$version : $url;
}

/**
 * アバター用に画像を正方形へ中央切り抜きして AVIF に変換する
 *
 * @param string $tmpPath 変換前の画像ファイル
 * @param int    $size    仕上がりの一辺（px）
 * @param int    $quality AVIF のクオリティ
 * @return string|false AVIF のバイト列（失敗時は false）
 */
function convertAvatarToAvif(string $tmpPath,int $size = 512,int $quality = 82): string|false {
	try {
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
		$image = match($mime) {
			"image/avif" => @\imagecreatefromavif($tmpPath),
			"image/webp" => @\imagecreatefromwebp($tmpPath),
			"image/jpeg" => @\imagecreatefromjpeg($tmpPath),
			"image/png" => @\imagecreatefrompng($tmpPath),
			"image/gif" => @\imagecreatefromgif($tmpPath),
			default => throw new \Exception("Unsupported format: {$mime}")
		};
		if($image === false) {
			throw new \Exception("Failed to load image: {$mime}");
		}

		// スマホの写真は EXIF の向きが付いていることがあるため、読み込み時に回しておく
		$image = \rotateByExifOrientation($image,$tmpPath,$mime);

		$width = \imagesx($image);
		$height = \imagesy($image);
		$side = \min($width,$height);
		$srcX = (int)\floor(($width - $side) / 2);
		$srcY = (int)\floor(($height - $side) / 2);

		$canvas = \imagecreatetruecolor($size,$size);
		// PNG などの透過を残す
		\imagealphablending($canvas,false);
		\imagesavealpha($canvas,true);
		\imagefilledrectangle($canvas,0,0,$size,$size,\imagecolorallocatealpha($canvas,0,0,0,127));
		\imagecopyresampled($canvas,$image,0,0,$srcX,$srcY,$size,$size,$side,$side);

		\ob_start();
		\imageavif($canvas,null,$quality,10);
		$data = \ob_get_clean();

		if(empty($data)) {
			throw new \Exception("Failed to convert to AVIF");
		}
		return $data;
	} catch(\Throwable $e) {
		\error_log("Avatar convert error: {$e->getMessage()}");
		return false;
	}
}

/** EXIF の向きに合わせて GD の画像を回転させる（JPEG のみ・向きが無ければそのまま） */
function rotateByExifOrientation($image,string $path,string $mime) {
	if($mime !== "image/jpeg" || !\function_exists("exif_read_data")) return $image;
	$exif = @\exif_read_data($path);
	$rotate = match((int)($exif["Orientation"] ?? 1)) {
		3 => 180,
		6 => -90,
		8 => 90,
		default => 0
	};
	if($rotate === 0) return $image;
	$rotated = @\imagerotate($image,$rotate,0);
	if($rotated === false) return $image;
	
	return $rotated;
}

/**
 * @param string $token ウィジェットの方から来たトークン
 * @return array<bool|string|null>
 */
function validateTurnstile(string $token): array {
	// V2 ローカル開発環境: Turnstile のシークレットが未設定なら素通しする（本番では必ず設定する）
	if(CLOUDFLARE_SECRET === "" && \App\Config::get("app.env","develop") !== "production") {
		return [true,null];
	}
	try {
		$data = \json_encode([
			"secret" => CLOUDFLARE_SECRET,
			"response" => $token,
			"remoteip" => $_SERVER["HTTP_CF_CONNECTING_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? null
		]);
		$ch = \curl_init("https://challenges.cloudflare.com/turnstile/v0/siteverify");
		\curl_setopt_array($ch,[
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $data,
			CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
		]);
		$res = \curl_exec($ch);
		$status = \curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
		$err = \curl_error($ch);
		
		if($res === false || $status !== 200) {
			\error_log("turnstile: http={$status} err={$err}");
			return [false,"turnstile: request failed"];
		}
		$json = json_decode($res,true);
		if(!\is_array($json)) {
			return [false,"turnstile: invalid response"];
		}
		if($json["success"] ?? false) {
			return [true,null];
		} else {
			return [false,\implode(", ",$json["error-codes"] ?? ["unknown"])];
		}
	} catch(Throwable $e) {
		\error_log("Cloudflare Error: {$e->getMessage()}");
		return [false,$e->getMessage()];
	}
}

function sanitize(string $val,int $maxLen,int $flags = ENT_QUOTES): string {
	$val = \trim($val);
	$val = \htmlspecialchars($val,$flags,"UTF-8");
	return \mb_substr($val,0,$maxLen);
}

function accountCheckForRedirect(bool $totpCheck = true): void {
	if(!accountCheck($totpCheck)) {
		$uri = $_SERVER["REQUEST_URI"];
		header("Location: ".BASE."/account/login#{$uri}");
		exit;
	}
}

function accountCheck(bool $totpCheck = true): bool {
	$user = accountInfo();
	if(!$user || \in_array((int)$user["status"],[-2,-4],true)) {
		unset($_SESSION["act"]);
		return false;
	}
	if($totpCheck && ($_SESSION["totp_verified"] ?? null) === false) {
		$uri = $_SERVER["REQUEST_URI"];
		header("Location: ".BASE."/account/totp#{$uri}");
		exit;
	}
	return true;
}

function accountInfo(bool $all = false,int $escape = ENT_QUOTES) {
	$userId = $_SESSION["act"] ?? null;
	if(!$userId) return false;

	$pdo = DB::getInstance("highwayradio_act");
	$stmt = $pdo->prepare("SELECT ".($all ? "*" : "id, user_id, name, point, role, status")." FROM users WHERE id = ?");
	$stmt->execute([$userId]);
	$user = $stmt->fetch();
	if(!$user) return false;

	// 週次のポイント達成通知（7日ごとに1回・ポイントが増えていたら）
	\maybeCreateWeeklyPointNotice((string)$user["id"]);

	$user["name"] = \htmlspecialchars($user["name"] ?? "",$escape,"UTF-8");
	return $user;
}

/**
 * アカウントロール
 * @param int $role
 * @return string[role,icon]
 */
function accountRole(int $role): array {
	return match($role) {
		4 => ["管理者","fa-crown"],
		3 => ["モデレーター","fa-shield-halved"],
		2 => ["データ検査者","fa-flask"],
		1 => ["情報提供者","fa-newspaper"],
		default => ["利用者","fa-user"]
	};
}

function errCode(string $err): int {
	return (int)\sprintf("%08d",(\crc32($err) & 0x7FFFFFFF) % 100000000);
}

function nameToColor(array $user): array {
	$input = $user["name"].$user["user_id"].$user["email"];
	$hash = \md5($input);
	$bgHex = \substr($hash,0,6);
	
	$r = \hexdec(\substr($bgHex,0,2));
	$g = \hexdec(\substr($bgHex,2,2));
	$b = \hexdec(\substr($bgHex,4,2));
	
	$luminance = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
	$textColor = ($luminance >= 128) ? "000000" : "ffffff";
	
	return [
		"background" => $bgHex,
		"color" => $textColor,
	];
}

function getDisplayName(string $name): string {
	$name = \str_replace(["/","-","_",".",","],"",$name);
	$name = \str_replace("　"," ",trim($name));

	$hasJapanese = \preg_match("/[\x{3000}-\x{9FFF}\x{F900}-\x{FAFF}]/u",$name);
	if($hasJapanese) {
		$name = \str_replace(" ","",$name);
		$result = \mb_substr($name,0,2,"UTF-8");
	} elseif(\strpos($name, " ") !== false) {
		$parts = \explode(" ",$name);
		$initials = "";
		foreach($parts as $part) {
			if($part !== "") {
				$initials .= \mb_substr($part,0,1,"UTF-8");
			}
		}
		$result = \mb_substr($initials,0,2,"UTF-8");
	} else {
		$result = \mb_substr($name,0,2,"UTF-8");
	}

	return \mb_strtoupper($result,"UTF-8");
}

function buildLineString($coords) {
	if(!\is_array($coords) || empty($coords) || \count($coords) < 2) return null;

	$points = [];
	foreach($coords as $c) {
		if(!\is_array($c) || !isset($c["lat"],$c["lng"])) return null;
		$lat = $c["lat"];
		$lng = $c["lng"];
		if(!\is_numeric($lat) || !\is_numeric($lng)) return null;
		$lat = (float)$lat;
		$lng = (float)$lng;
		// 緯度経度の範囲チェック（日本周辺の合理的な範囲に丸める）
		$lat = \max(-90.0,\min(90.0,$lat));
		$lng = \max(-180.0,\min(180.0,$lng));
		$points[] = \sprintf("%.7f %.7f",$lng,$lat);
	}

	return "LINESTRING(".\implode(",",$points).")";
}

/**
 * GeoJSON(LineString) の座標を丸める
 * json_encode の設定次第では 139.957470000000000709… のような長大な小数になるため、
 * ライン座標は常に 7 桁程度で返す。
 */
function roundGeoJsonCoords($geojson,int $digits = 7) {
	if(\is_object($geojson)) $geojson = (array)$geojson;
	if(!\is_array($geojson) || !\is_array($geojson["coordinates"] ?? null)) return $geojson;
	foreach($geojson["coordinates"] as $i => $point) {
		if(!\is_array($point)) continue;
		foreach($point as $j => $value) {
			if(\is_numeric($value)) $geojson["coordinates"][$i][$j] = \round((float)$value,$digits);
		}
	}
	return $geojson;
}

function uuidV1() {
	$unixTime = (int)\floor(\microtime(true) * 1000000);
	$uuidEpochDiff = 0x01B21DD213814000;
	$timestamp100ns = $unixTime * 10 + $uuidEpochDiff;

	$time_low = $timestamp100ns & 0xffffffff;
	$time_mid = ($timestamp100ns >> 32) & 0xffff;
	$time_hi_and_version = ($timestamp100ns >> 48) & 0x0fff;
	$time_hi_and_version |= (1 << 12);

	$clockSeq = \random_int(0,0x3fff);
	$clock_seq_hi_and_reserved = ($clockSeq >> 8) & 0xff;
	$clock_seq_low = $clockSeq & 0xff;
	$clock_seq_hi_and_reserved &= 0x3f;
	$clock_seq_hi_and_reserved |= 0x80;

	$node = \bin2hex(\random_bytes(6));

	return \sprintf(
		"%08x-%04x-%04x-%02x%02x-%012s",
		$time_low,
		$time_mid,
		$time_hi_and_version,
		$clock_seq_hi_and_reserved,
		$clock_seq_low,
		$node
	);
}

function uuidV3($namespace,$name) {
	if(empty($namespace) || empty($name)) {
		throw new InvalidArgumentException("v3 requires namespace and name");
	}
	$ns = \hex2bin(\str_replace(["-","{","}"],"",$namespace));
	$hash = \md5($ns.$name);
	
	return \sprintf(
		"%08s-%04s-%04x-%02x%02x-%012s",
		\substr($hash,0,8),
		\substr($hash,8,4),
		\hexdec(\substr($hash,12,4)) & 0x0fff | (3 << 12),
		\hexdec(\substr($hash,16,2)) & 0x3f | 0x80,
		\hexdec(\substr($hash,18,2)),
		\substr($hash,20,12)
	);
}

function uuidV4() {
	$data = \random_bytes(16);
	$data[6] = \chr(\ord($data[6]) & 0x0f | 0x40);
	$data[8] = \chr(\ord($data[8]) & 0x3f | 0x80);
	return \vsprintf("%s%s-%s-%s-%s-%s%s%s",\str_split(\bin2hex($data),4));
}

function uuidV5($namespace,$name) {
	if(empty($namespace) || empty($name)) {
		throw new InvalidArgumentException("v5 requires namespace and name");
	}
	$ns = \hex2bin(\str_replace(["-","{","}"],"",$namespace));
	$hash = \sha1($ns.$name);
	
	return \sprintf(
		"%08s-%04s-%04x-%02x%02x-%012s",
		\substr($hash,0,8),
		\substr($hash,8,4),
		\hexdec(\substr($hash,12,4)) & 0x0fff | (5 << 12),
		\hexdec(\substr($hash,16,2)) & 0x3f | 0x80,
		\hexdec(\substr($hash,18,2)),
		\substr($hash,20,12)
	);
}

function uuidV6() {
	$unixTime = (int)\floor(\microtime(true) * 1000000);
	$uuidEpochDiff = 0x01B21DD213814000;
	$timestamp100ns = $unixTime * 10 + $uuidEpochDiff;

	$time_high = ($timestamp100ns >> 28) & 0xffffffff;
	$time_mid = ($timestamp100ns >> 12) & 0xffff;
	$time_low = $timestamp100ns & 0xfff;
	$time_hi_and_version = $time_low | (6 << 12);

	$clockSeq = \random_int(0,0x3fff);
	$clock_seq_hi_and_reserved = ($clockSeq >> 8) & 0xff;
	$clock_seq_low = $clockSeq & 0xff;
	$clock_seq_hi_and_reserved &= 0x3f;
	$clock_seq_hi_and_reserved |= 0x80;

	$node = \bin2hex(\random_bytes(6));

	return \sprintf(
		"%08x-%04x-%04x-%02x%02x-%012s",
		$time_high,
		$time_mid,
		$time_hi_and_version,
		$clock_seq_hi_and_reserved,
		$clock_seq_low,
		$node
	);
}

function uuidV7(): string {
	$ts = (int)(\microtime(true) * 1000);
	$bytes = \random_bytes(16);

	$timeBytes = \substr(\pack("J",$ts),2);
	$bytes = $timeBytes.\substr($bytes,6);

	$bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x70);
	$bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

	$hex = \bin2hex($bytes);
	return \sprintf("%s-%s-%s-%s-%s",
		\substr($hex,0,8),
		\substr($hex,8,4),
		\substr($hex,12,4),
		\substr($hex,16,4),
		\substr($hex,20,12)
	);
}

function uuidToDateTime(string $uuid): ?string {
	if(\strlen($uuid) < 8) return null;
	
	$uuidHex = \substr(\str_replace("-","",$uuid),0,12);
	$timestampMs = \hexdec($uuidHex);
	$timestamp = (int)($timestampMs / 1000);
	
	return \date("Y/m/d H:i:s",$timestamp);
}

function getWeatherCache() {
	$cacheFile = __DIR__."/weather_cache.json";
	$regions = include __DIR__."/weather_regions.php";
	
	if(\file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
		return \json_decode(\file_get_contents($cacheFile),true);
	}
	
	$weatherData = [];
	foreach($regions as $name => $coords) {
		$url = "https://api.open-meteo.com/v1/forecast?latitude={$coords['lat']}&longitude={$coords['lon']}&daily=weathercode,temperature_2m_max,temperature_2m_min&timezone=Asia/Tokyo&forecast_days=1";
		$json = @\file_get_contents($url);
		if($json) {
			$data = \json_decode($json,true)["daily"];
			$weatherData[$name] = [
				"code" => $data["weathercode"][0],
				"max" => $data["temperature_2m_max"][0],
				"min" => $data["temperature_2m_min"][0],
			];
		}
		usleep(200000);
	}
	
	\file_put_contents($cacheFile,\json_encode($weatherData,JSON_UNESCAPED_UNICODE));
	return $weatherData;
}

function weatherText(int $code): string {
	return match(true) {
		$code === 0 => "快晴",
		$code === 1 => "晴れ",
		$code === 2 => "一部曇り",
		$code === 3 => "曇り",
		$code >= 45 && $code <= 57 => "キリ",
		$code === 61 => "小雨",
		$code === 63 => "雨",
		$code === 65 => "大雨",
		$code === 66 => "弱い着氷雨",
		$code === 67 => "強い着氷雨",
		$code === 71 => "小雪",
		$code === 73 => "雪",
		$code === 75 => "大雪",
		$code === 77 => "雪粒",
		$code === 80 || $code === 81 || $code === 82 => "にわか雨",
		$code === 85 || $code === 86 => "にわか雪",
		$code === 95 => "雷雨",
		$code === 96 || $code === 99 => "雹"
	};
}

function weatherIcon(int $code) {
	return match(true) {
		$code >= 61 && $code <= 67 => "rain",
		$code >= 71 && $code <= 77 => "snow",
		$code >= 80 && $code <= 82 => "rain",
		$code >= 85 && $code <= 86 => "snow",
		$code >= 95 && $code <= 99 => "rain",
		default => null
	};
}

function calculateDistance($lat1,$lng1,$lat2,$lng2) {
	$R = 6371000;
	$dLat = \deg2rad($lat2 - $lat1);
	$dLng = \deg2rad($lng2 - $lng1);
	$a = \sin($dLat / 2) * \sin($dLat / 2) + \cos(\deg2rad($lat1)) * \cos(\deg2rad($lat2)) * \sin($dLng / 2) * \sin($dLng / 2);
	$c = 2 * \atan2(\sqrt($a),\sqrt(1 - $a));
	return $R * $c;
}

function addPointByType(string $type): array {
	$amount = POINT_ARRAY[$type] ?? null;
	if($amount === null) return [false,"unknown_type: {$type}"];
	return addPoint($amount,$type);
}

function addPoint(int $amount, string $type): array {
	$userId = $_SESSION["act"] ?? null;
	if(!$userId) return [false, null];

	$pdo = DB::getInstance("highwayradio_act");
	
	return $pdo->transaction(function($db) use($userId,$amount,$type) {
		$stmt = $db->prepare("SELECT point, role FROM users WHERE id = ? FOR UPDATE");
		$stmt->execute([$userId]);
		$user = $stmt->fetch();
		
		if(!$user) return [false,"user_not_found"];
		
		$currentPoint = $user["point"];
		$newPoint = $currentPoint + $amount;
		
		$stmt = $db->prepare("UPDATE users SET point = ? WHERE id = ?");
		$stmt->execute([$newPoint,$userId]);
		
		if($newPoint >= 50 && $user["role"] < 1) {
			$stmt = $db->prepare("UPDATE users SET role = 1 WHERE id = ?");
			$stmt->execute([$userId]);
		}
		
		$stmt = $db->prepare("INSERT INTO point (id, user, type, amount, point, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
		$stmt->execute([uuidv7(),$userId,$type,$amount,$newPoint]);
		
		return [true,$newPoint];
	});
}

function updateProfileVisibility(string $userId,int $flags): bool {
	$dir = \HWR_ROOT."/data/account/{$userId}";
	if(!\is_dir($dir)) {
		\mkdir($dir,0755,true);
	}
	$file = "{$dir}/profile_visibility";
	return \file_put_contents($file,(string)$flags) !== false;
}

/**
 * ユーザーのプロフィール公開設定を取得（ビットフラグ）
 * @param string $userId ユーザーの内部ID (UUID)
 * @return int ビットフラグ (0=全公開, 1=ポイント非公開, 2=ロール非公開, 4=調査非公開, 7=ユーザー名・説明以外非公開, 14=全部非公開)
 */
function getProfileVisibility(string $userId): int {
	$file = \HWR_ROOT."/data/account/{$userId}/profile_visibility";
	if(!\file_exists($file)) {
		return 0;
	}
	return (int)\file_get_contents($file);
}

function isBrowserAccess(): bool {
	$headers = [
		"HTTP_ACCEPT" => false,
		"HTTP_UPGRADE_INSECURE_REQUESTS" => false,
		"HTTP_USER_AGENT" => false,
		"HTTP_SEC_FETCH_DEST" => false,
		"HTTP_HOST" => false,
	];
	
	foreach(array_keys($headers) as $key) {
		if(isset($_SERVER[$key])) {
			$headers[$key] = true;
		}
	}
	
	return $headers["HTTP_HOST"] && $headers["HTTP_USER_AGENT"] && $headers["HTTP_ACCEPT"] && ($headers["HTTP_UPGRADE_INSECURE_REQUESTS"] || $headers["HTTP_SEC_FETCH_DEST"]);
}

$prefList = [
	1 => "北海道",
	2 => "青森県",
	3 => "岩手県",
	4 => "宮城県",
	5 => "秋田県",
	6 => "山形県",
	7 => "福島県",
	8 => "茨城県",
	9 => "栃木県",
	10 => "群馬県",
	11 => "埼玉県",
	12 => "千葉県",
	13 => "東京都",
	14 => "神奈川県",
	15 => "新潟県",
	16 => "富山県",
	17 => "石川県",
	18 => "福井県",
	19 => "山梨県",
	20 => "長野県",
	21 => "岐阜県",
	22 => "静岡県",
	23 => "愛知県",
	24 => "三重県",
	25 => "滋賀県",
	26 => "京都府",
	27 => "大阪府",
	28 => "兵庫県",
	29 => "奈良県",
	30 => "和歌山県",
	31 => "鳥取県",
	32 => "島根県",
	33 => "岡山県",
	34 => "広島県",
	35 => "山口県",
	36 => "徳島県",
	37 => "香川県",
	38 => "愛媛県",
	39 => "高知県",
	40 => "福岡県",
	41 => "佐賀県",
	42 => "長崎県",
	43 => "熊本県",
	44 => "大分県",
	45 => "宮崎県",
	46 => "鹿児島県",
	47 => "沖縄県"
];

function getPrefName(int $code): string|null {
	global $prefList;
	return $prefList[$code] ?? null;
}

function operatorName(string $op): string {
	$operatorMap = [
		"e-nexco-1" => "北海道道路管制",
		"e-nexco-2" => "新潟道路管制",
		"e-nexco-3" => "仙台道路管制",
		"e-nexco-4" => "岩槻道路管制",
		"c-nexco-1" => "川崎道路管制",
		"c-nexco-2" => "八王子道路管制",
		"c-nexco-3" => "一宮道路管制",
		"c-nexco-4" => "金沢道路管制",
		"w-nexco-1" => "吹田道路管制",
		"w-nexco-2" => "四国管制",
		"w-nexco-3" => "中国管制",
		"w-nexco-4" => "九州管制",
		"mlit" => "国土交通省",
		"nagoya" => "名古屋高速",
		"hanshin" => "阪神高速",
		"pref" => "都道府県警察",
		"honshi" => "本四路側",
		"fukuoka" => "福岡高速",
		"other" => "その他",
		"unknown" => "不明"
	];
	return $operatorMap[$op] ?? $op;
}

function operatorHtml(string $op): string {
	$base = BASE;
	$operatorName = \htmlspecialchars(operatorName($op),ENT_QUOTES,"UTF-8");
	$operatorLogos = [
		"e-nexco-1" => "E_NEXCO_2.avif",
		"e-nexco-2" => "E_NEXCO_2.avif",
		"e-nexco-3" => "E_NEXCO_2.avif",
		"e-nexco-4" => "E_NEXCO_2.avif",
		"c-nexco-1" => "C_NEXCO_2.avif",
		"c-nexco-2" => "C_NEXCO_2.avif",
		"c-nexco-3" => "C_NEXCO_2.avif",
		"c-nexco-4" => "C_NEXCO_2.avif",
		"w-nexco-1" => "W_NEXCO_2.avif",
		"w-nexco-2" => "W_NEXCO_2.avif",
		"w-nexco-3" => "W_NEXCO_2.avif",
		"w-nexco-4" => "W_NEXCO_2.avif",
		"hanshin" => "hanshin.svg",
	];

	$operatorLogo = $operatorLogos[$op] ?? null;
	$operatorHtml = $operatorLogo ? <<<HTML
	<span data-btn="nexco-license" title="ロゴに関するライセンス情報" aria-label="ロゴに関するライセンス情報" class="auto-img">
		<img src="{$base}/data/img/{$operatorLogo}" aria-label="管理会社" class="img-radius-0">
	</span> {$operatorName}
	HTML : $operatorName;
	
	return $operatorHtml;
}

function getStationsByPref(int $prefId): array {
	$dbMap = DB::getInstance("highwayradio_map");
	$dbDetail = DB::getInstance("highwayradio_detail");
	
	$stations = $dbMap->exec2("SELECT 
			id,
			name,
			road_name,
			road_code,
			pref,
			status,
			operator
		FROM map
		WHERE pref = :pref
		ORDER BY road_code, name
	",["pref" => $prefId])->fetchAll();
	
	$result = [];
	foreach ($stations as $s) {
		$surveyCount = (int)$dbDetail->exec2("SELECT COUNT(*) FROM detail WHERE map = :map_id",["map_id" => $s["id"]])->fetchColumn();
		
		$imgCount = (int)$dbDetail->exec2("SELECT COALESCE(SUM(JSON_LENGTH(img, '$')), 0) 
			FROM detail 
			WHERE map = :map_id AND img IS NOT NULL
		",["map_id" => $s["id"]])->fetchColumn();

		$audioCount = (int)$dbDetail->exec2("SELECT COALESCE(SUM(JSON_LENGTH(audio, '$')), 0) 
			FROM detail 
			WHERE map = :map_id AND audio IS NOT NULL
		",["map_id" => $s["id"]])->fetchColumn();

		$firstImg = $dbDetail->exec2("SELECT img 
			FROM detail 
			WHERE map = :map_id 
			AND img IS NOT NULL 
			AND JSON_LENGTH(img, '$') > 0
			ORDER BY RAND()
			LIMIT 1
		",["map_id" => $s["id"]])->fetchColumn();
			
		$thumbnail = "";
		if($firstImg) {
			$imgs = \json_decode($firstImg,true);
			$thumbnail = $imgs[0] ?? "";
		}
		
		$result[] = [
			"id" => $s["id"],
			"name" => $s["name"],
			"road_name" => $s["road_name"],
			"road_code" => $s["road_code"],
			"status" => (int)$s["status"],
			"operator" => $s["operator"],
			"survey" => $surveyCount,
			"img" => $imgCount,
			"audio" => $audioCount,
			"thumbnail" => $thumbnail,
		];
	}
	
	return $result;
}

/**
 * 都道府県の調査状況からステータスメッセージを決定する
 * @param array $p {total, checked, survey, img, audio, last_update}
 * @return array{0:string,1:string} [メッセージ, 種別(good|warning|critical|special|neutral)]
 */
function prefSurveyStatus(array $p): array {
	$total   = (int)($p["total"]   ?? 0);
	$checked = (int)($p["checked"] ?? 0);
	$survey  = (int)($p["survey"]  ?? 0);
	$img     = (int)($p["img"]     ?? 0);
	$audio   = (int)($p["audio"]   ?? 0);

	if($total <= 0)      return ["放送局がありません","neutral"];
	if($checked > $total) return ["データ不整合があります","critical"]; // 追加

	$checked = \min($checked, $total);
	$unchecked = $total - $checked;
	$rate = (int)\floor($checked / $total * 100);

	if($checked === 0) return ["未開拓地域です","critical"];
	if($rate < 10)     return ["情報提供をお待ちしています！","critical"];
	if($unchecked === 0) return ["この都道府県は制覇されました！","special"];

	$last = $p["last_update"] ?? null;
	if($last !== null && $last !== "") {
		$ts = \strtotime((string)$last);
		if($ts !== false && $ts <= \time()) {
			$days = \intdiv(\time() - $ts, 86400);
			if($days >= 180) return ["長期間更新されていません","critical"];
			if($days >= 90)  return ["情報が古い可能性があります","warning"];
		}
	}

	if($checked > 0 && $survey / $checked < 0.5) return ["現地調査が不足しています","warning"];
	if($survey >= 5 && $img   / $survey  < 0.5)  return ["写真が少なすぎます","warning"];
	if($survey >= 5 && $audio / $survey  < 0.3)  return ["音声データが不足しています","warning"];

	if($rate >= 80)      return ["制覇まであと少しです！","good"];
	if($unchecked <= 3)  return ["残りわずかです～","good"];
	if($rate >= 50)      return ["調査は順調に進んでいます","good"];
	return ["調査は進行中です","neutral"];
}

/** 調査率(%)をヒートマップ用の色クラスに変換する */
function prefRateHeatClass(int $rate): string {
	if($rate <= 0) return "heat-0";
	if($rate <= 20) return "heat-1";
	if($rate <= 40) return "heat-2";
	if($rate <= 60) return "heat-3";
	if($rate <= 80) return "heat-4";
	if($rate <= 99) return "heat-5";
	return "heat-6";
}

function updateStatusCount(string $type,int $delta = 1): void {
	$file = \HWR_ROOT."/data/internal/status_{$type}";
	$fp = \fopen($file,"c+");
	if($fp === false) {
		\error_log("updateStatusCount: cannot open {$file}");
		return;
	}
	try {
		if(!\flock($fp,LOCK_EX)) {
			\error_log("updateStatusCount: cannot lock {$file}");
			return;
		}
		
		$content = "";
		while(!\feof($fp)) {
			$content .= \fread($fp,8192);
		}
		$current = $content !== "" ? (int)$content : 0;
		$new = $current + $delta;
		
		\rewind($fp);
		\ftruncate($fp,0);
		\fwrite($fp,(string)$new);
		\fflush($fp);
		
		\flock($fp,LOCK_UN);
	} finally {
		\fclose($fp);
	}
}

/**
 * 稼働状況パネル（全局数・調査済み局数・現地調査数・登録画像・登録音声）のHTMLを生成する
 * 値は main.js が /api/status のレスポンスで .status-* に書き込む
 */
function statusPanelHtml(): string {
	return <<<HTML
				<h2>稼働状況</h2>
				<small>推定値です。実際とずれている可能性があります。</small>
				<div class="status-grid">
					<span>全局数</span>
					<strong class="status-all">---</strong>
					<span>調査済み局数</span>
					<strong class="status-check">---</strong>
					<span>現地調査数</span>
					<strong class="status-survey">---</strong>
					<span>登録画像</span>
					<strong class="status-img">---</strong>
					<span>登録音声</span>
					<strong class="status-audio">---</strong>
				</div>
				<h2>現地調査更新</h2>
				<div class="survey-latest"></div>
				<h2>予備調査更新</h2>
				<div class="check-latest"></div>
				<h2>コメント更新</h2>
				<div class="comment-latest"></div>
	HTML;
}

function getTopicStation(string $base): ?array {
	$pdo = DB::getInstance("highwayradio_map");
	$dbDetail = DB::getInstance("highwayradio_detail");
	
	$stmt = $pdo->prepare("SELECT id, name, road_name, road_code, pref, status, operator, description
		FROM map
		ORDER BY RAND(:seed)
		LIMIT 1
	");
	$stmt->execute(["seed" => \intval(\date("Ymd"))]);
	$s = $stmt->fetch();
	if(!$s) return null;
	
	$surveyCount = (int)$dbDetail->exec2("SELECT COUNT(*) FROM detail WHERE map = ?",[$s["id"]])->fetchColumn();
	$imgCount = (int)$dbDetail->exec2("SELECT COALESCE(SUM(JSON_LENGTH(img, '$')), 0) FROM detail WHERE map = ? AND img IS NOT NULL",[$s["id"]])->fetchColumn();
	$firstImg = $dbDetail->exec2("SELECT img
		FROM detail
		WHERE map = ?
		AND img IS NOT NULL
		AND JSON_LENGTH(img, '$') > 0
		ORDER BY id
		LIMIT 1
	", [$s["id"]])->fetchColumn();

	$thumbnail = "";
	if(\is_string($firstImg) && $firstImg !== "") {
		$imgs = \json_decode($firstImg,true);
		$thumbnail = \is_array($imgs) ? ($imgs[0] ?? "") : "";
	}
	
	return [
		"id" => $s["id"],
		"name" => $s["name"],
		"road_name" => $s["road_name"],
		"road_code" => $s["road_code"],
		"status" => (int)$s["status"],
		"operator" => $s["operator"],
		"pref" => $s["pref"],
		"description" => $s["description"],
		"survey" => $surveyCount,
		"img" => $imgCount,
		"thumbnail" => $thumbnail,
	];
}

function searchStations(string $q,string $searchMode,array|string $status,array|string $operator,int $page): array {
	global $prefList;

	// 複数選択対応（文字列は単一として扱う）
	$statuses = \is_array($status) ? $status : ($status === "" ? [] : [$status]);
	$operators = \is_array($operator) ? $operator : ($operator === "" ? [] : [$operator]);

	$perPage = 20;
	$where = [];
	$params = [];
	$plainKeywords = [];

	if($q) {
		$searchColumns = ["name","road_name","road_code","operator","kp1","kp2","ic1","ic2","pref","generation","generation2","generation_2","generation2_2","description"];
		$columnAliases = [
			"pref" => "pref",
			"gen" => "generation",
			"gen2" => "generation2",
			"gen_2" => "generation_2",
			"gen2_2" => "generation2_2",
			"status" => "status",
			"op" => "operator",
			"road" => "road_name",
			"code" => "road_code",
			"kp" => "kp1",
			"kp1" => "kp1",
			"kp2" => "kp2",
			"ic" => "ic1",
			"ic1" => "ic1",
			"ic2" => "ic2",
		];
		
		$keywords = \preg_split("/\s+/",$q,-1,PREG_SPLIT_NO_EMPTY);
		$keywordGroups = [];
		
		foreach($keywords as $keyword) {
			if(\preg_match("/^([a-zA-Z0-9_]+):(.+)$/",$keyword,$m)) {
				$alias = \strtolower($m[1]);
				$value = $m[2];
				
				if(isset($columnAliases[$alias])) {
					$col = $columnAliases[$alias];
					
					if($col === "pref") {
						if(\is_numeric($value) && isset($prefList[(int)$value])) {
							$keywordGroups[] = "{$col} = ?";
							$params[] = (int)$value;
						} else {
							$matchedIds = [];
							foreach($prefList as $id => $name) {
								if(\mb_stripos($name,$value) !== false) {
									$matchedIds[] = $id;
								}
							}
							
							if(!empty($matchedIds)) {
								$placeholders = \implode(",",\array_fill(0,\count($matchedIds),"?"));
								$keywordGroups[] = "{$col} IN ({$placeholders})";
								foreach($matchedIds as $id) {
									$params[] = $id;
								}
							} else {
								$likes = [];
								foreach($searchColumns as $c) {
									$likes[] = "{$c} LIKE ?";
									$params[] = "%{$keyword}%";
								}
								$keywordGroups[] = "(".\implode(" OR ",$likes).")";
							}
						}
					} else {
						$keywordGroups[] = "{$col} LIKE ?";
						$params[] = "%{$value}%";
					}
				}
			} else {
				$plainKeywords[] = $keyword;
				$likes = [];
				foreach($searchColumns as $c) {
					$likes[] = "{$c} LIKE ?";
					$params[] = "%{$keyword}%";
				}
				$keywordGroups[] = "(".\implode(" OR ",$likes).")";
			}
		}
		
		if(!empty($keywordGroups)) {
			$separator = ($searchMode === "or") ? " OR " : " AND ";
			$where[] = "(".\implode($separator,$keywordGroups).")";
		}
	}
	if(!empty($statuses)) {
		$validStatuses = [];
		foreach($statuses as $st) {
			$stInt = (int)$st;
			if(\in_array($stInt,[-2,-1,0,1,2,3],true)) {
				$validStatuses[] = $stInt;
			}
		}
		if(!empty($validStatuses)) {
			$placeholders = \implode(",",\array_fill(0,\count($validStatuses),"?"));
			$where[] = "status IN ({$placeholders})";
			foreach($validStatuses as $stInt) {
				$params[] = $stInt;
			}
		}
	}
	if(!empty($operators)) {
		$opConditions = [];
		$hasOther = \in_array("other",$operators,true);
		foreach($operators as $op) {
			if($op === "" || $op === "other") continue;
			$opConditions[] = "operator LIKE ?";
			$params[] = $op."%";
		}
		if($hasOther) {
			$opConditions[] = "operator NOT IN ('e-nexco-1','e-nexco-2','e-nexco-3','e-nexco-4','c-nexco-1','c-nexco-2','c-nexco-3','c-nexco-4','w-nexco-1','w-nexco-2','w-nexco-3','w-nexco-4',
			'pref','mlit','nagoya','hanshin','honshi','fukuoka')";
		}
		if(!empty($opConditions)) {
			$where[] = "(".\implode(" OR ",$opConditions).")";
		}
	}
	
	$dbMap = DB::getInstance("highwayradio_map");
	$dbDetail = DB::getInstance("highwayradio_detail");
	
	$countSql = "SELECT COUNT(*) FROM map";
	if(!empty($where)) {
		$countSql .= " WHERE ".\implode(" AND ",$where);
	}
	$stmt = $dbMap->prepare($countSql);
	$stmt->execute($params);
	$total = (int)$stmt->fetchColumn();

	$totalPages = \max(1,\ceil($total / $perPage));
	$page = \min($page,$totalPages);
	$offset = ($page - 1) * $perPage;
	
	$orderBy = [];
	$orderParams = [];
	
	if(!empty($plainKeywords)) {
		$primaryKeyword = $plainKeywords[0];
		$orderBy[] = "
			CASE
				WHEN name = ? THEN 0
				WHEN name LIKE ? THEN 1
				WHEN name LIKE ? THEN 2
				ELSE 3
			END ASC
		";
		$orderParams[] = $primaryKeyword;
		$orderParams[] = $primaryKeyword."%";
		$orderParams[] = "%".$primaryKeyword."%";
	}
	
	$orderBy[] = "road_code";
	$orderBy[] = "name";
	$orderByClause = " ORDER BY ".\implode(",",$orderBy);
	
	$sql = "SELECT id, name, road_name, road_code, pref, status, operator FROM map";
	if(!empty($where)) {
		$sql .= " WHERE ".\implode(" AND ",$where);
	}
	$sql .= $orderByClause." LIMIT {$perPage} OFFSET {$offset}";
	$allParams = \array_merge($params,$orderParams);
	
	$stmt = $dbMap->prepare($sql);
	$stmt->execute($allParams);
	$stations = $stmt->fetchAll();
	
	$result = [];
	foreach($stations as $s) {
		$surveyCount = (int)$dbDetail->exec2("SELECT COUNT(*) FROM detail WHERE map = ?",[$s["id"]])->fetchColumn();
		$imgCount = (int)$dbDetail->exec2("SELECT COALESCE(SUM(JSON_LENGTH(img, '$')), 0) FROM detail WHERE map = ? AND img IS NOT NULL",[$s["id"]])->fetchColumn();
		$firstImg = $dbDetail->exec2("SELECT img
			FROM detail
			WHERE map = ?
			AND img IS NOT NULL
			AND JSON_LENGTH(img, '$') > 0
			ORDER BY id
			LIMIT 1
		", [$s["id"]])->fetchColumn();

		$thumbnail = "";
		if(\is_string($firstImg) && $firstImg !== "") {
			$imgs = \json_decode($firstImg,true);
			$thumbnail = \is_array($imgs) ? ($imgs[0] ?? "") : "";
		}
		
		$result[] = [
			"id" => $s["id"],
			"name" => $s["name"],
			"road_name" => $s["road_name"],
			"road_code" => $s["road_code"],
			"status" => (int)$s["status"],
			"operator" => $s["operator"],
			"survey" => $surveyCount,
			"img" => $imgCount,
			"thumbnail" => $thumbnail,
		];
	}
	
	return [
		"status" => true,
		"total" => $total,
		"page" => $page,
		"totalPages" => $totalPages,
		"perPage" => $perPage,
		"data" => $result
	];
}

function detailStation(string $id,string $type): array {
	try {
		$mapDb = DB::getInstance("highwayradio_map");
		
		switch($type) {
			case "map":
			case "all":
			default:
				$sql = "SELECT 
					id, name, description, generation, generation2, generation_2, generation2_2,
					operator, road_code, road_name, pref,
					ST_AsGeoJSON(line_up) AS line_up_geojson,
					ST_AsGeoJSON(line_down) AS line_down_geojson,
					kp1, kp2, ic1, ic2, cable, move_id,
					data_status, status, `like`,
					updated_at, updated_at_map, started_at, closed_at
				FROM map WHERE id = ?";
				
				$stmt = $mapDb->prepare($sql);
				$stmt->execute([$id]);
				$station = $stmt->fetch();
				
				if(!$station) {
					\http_response_code(404);
					return ["status" => false,"code" => 2];
				}
				
				$station["line_up_geojson"] = \roundGeoJsonCoords(\json_decode($station["line_up_geojson"] ?? "null"));
				$station["line_down_geojson"] = \roundGeoJsonCoords(\json_decode($station["line_down_geojson"] ?? "null"));
				
				if($type === "all") {
					$detailDb = DB::getInstance("highwayradio_detail");
					$stmt2 = $detailDb->prepare("SELECT id, user, date, ytbe, img, audio, memo FROM detail WHERE map = ? ORDER BY date DESC");
					$stmt2->execute([$id]);
					$station["details"] = \array_map(function($d) {
						$d["ytbe"] = \json_decode($d["ytbe"] ?? "[]",true);
						$d["img"] = \json_decode($d["img"] ?? "[]",true);
						$d["audio"] = \json_decode($d["audio"] ?? "[]",true);
						return $d;
					},$stmt2->fetchAll());
				}
				
				return ["status" => true,"data" => $station];
			case "detail":
				$detailDb = DB::getInstance("highwayradio_detail");
				$stmt = $detailDb->prepare("SELECT id, map, user, img, audio, date, ytbe, memo FROM detail WHERE id = ?");
				$stmt->execute([$id]);
				$detailData = $stmt->fetch();
				
				if(!$detailData) {
					\http_response_code(404);
					return ["status" => false,"code" => 2];
				}
				
				$detailData["ytbe"] = \json_decode($detailData["ytbe"] ?? "[]",true);
				$detailData["img"] = \json_decode($detailData["img"] ?? "[]",true);
				$detailData["audio"] = \json_decode($detailData["audio"] ?? "[]",true);
				
				return ["status" => true,"data" => $detailData];
		}
	} catch(Throwable $e) {
		\http_response_code(500);
		\error_log("Detail error: ".$e->getMessage());
		return ["status" => false,"code" => 99];
	}
}

function saveLoginIp(string $id): void {
	$ip = $_SERVER["HTTP_CF_CONNECTING_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? "unknown";
	$ua = \csvSafe(\mb_substr($_SERVER["HTTP_USER_AGENT"] ?? "unknown",0,250));
	$ipDir = \HWR_ROOT."/data/account/".$id;
	if(!\is_dir($ipDir)) {
		\mkdir($ipDir,0755,true);
	}
	$ipFile = $ipDir."/ip.csv";

	$rows = [];
	if(\file_exists($ipFile)) {
		$handle = \fopen($ipFile,"r");
		\fgetcsv($handle, null, ",", "\"", "" );
		while(($row = \fgetcsv($handle, null, ",", "\"", "" )) !== false) {
			// 旧フォーマット（UA列なし）との互換のため常に4番目にUAを揃える
			$row[4] = $row[4] ?? "unknown";
			$rows[] = $row;
		}
		\fclose($handle);
	}
	$found = false;
	foreach($rows as &$row) {
		if($row[0] === $ip) {
			$row[2] = \date("Y-m-d H:i:s");
			$row[3] = (int)$row[3] + 1;
			$row[4] = $ua;
			$found = true;
			break;
		}
	}
	unset($row);
	if(!$found) {
		$rows[] = [
			$ip,
			\date("Y-m-d H:i:s"),
			\date("Y-m-d H:i:s"),
			1,
			$ua
		];
	}
	if(\count($rows) > 50) {
		$rows = \array_slice($rows,-50);
	}
	$handle = \fopen($ipFile,"w");
	\fputcsv($handle,["ip","first","last","count","user_agent"], ",", "\"", "");
	foreach($rows as $row) {
		\fputcsv($handle,$row, ",", "\"", "");
	}
	\fclose($handle);
}

/**
 * ユーザーのログイン履歴（IP・UA）一覧を取得する
 * @return array<int,array{ip:string,first:string,last:string,count:int,user_agent:string,browser:array{0:string,1:string},os:array{0:string,1:string}}>
 */
function getLoginHistory(string $userId): array {
	$ipFile = \HWR_ROOT."/data/account/{$userId}/ip.csv";
	if(!\file_exists($ipFile)) return [];

	$rows = [];
	$handle = \fopen($ipFile,"r");
	\fgetcsv($handle, null, ",", "\"", "" );
	while(($row = \fgetcsv($handle, null, ",", "\"", "" )) !== false) {
		if(\count($row) < 4) continue;
		$ua = $row[4] ?? "unknown";
		$rows[] = [
			"ip" => $row[0],
			"first" => $row[1],
			"last" => $row[2],
			"count" => (int)$row[3],
			"user_agent" => $ua,
			"browser" => parseUserAgentBrowser($ua),
			"os" => parseUserAgentOs($ua),
		];
	}
	\fclose($handle);

	\usort($rows,fn($a,$b) => \strtotime($b["last"]) <=> \strtotime($a["last"]));
	return $rows;
}

/**
 * User-Agent文字列からブラウザ名とFont Awesomeアイコン（クラス全体）を推定する
 * @return array [label, iconClass]
 */
function parseUserAgentBrowser(string $ua): array {
	if($ua === "" || $ua === "unknown") return ["不明","fa-solid fa-question"];
	return match(true) {
		(bool)\preg_match("/HighwayRadioApp\//i",$ua) => ["ハイウェイラジオ アプリ","fa-solid fa-desktop"],
		(bool)\preg_match("/Edg\//i",$ua) => ["Microsoft Edge","fa-brands fa-edge"],
		(bool)\preg_match("/OPR\/|Opera/i",$ua) => ["Opera","fa-brands fa-opera"],
		(bool)\preg_match("/SamsungBrowser/i",$ua) => ["Samsung Internet","fa-solid fa-globe"],
		(bool)\preg_match("/FxiOS|Firefox/i",$ua) => ["Firefox","fa-brands fa-firefox-browser"],
		(bool)\preg_match("/CriOS|Chrome/i",$ua) => ["Chrome","fa-brands fa-chrome"],
		(bool)\preg_match("/CFNetwork|Safari/i",$ua) => ["Safari","fa-brands fa-safari"],
		(bool)\preg_match("/MSIE|Trident/i",$ua) => ["Internet Explorer","fa-brands fa-internet-explorer"],
		default => ["その他","fa-solid fa-globe"],
	};
}

/**
 * User-Agent文字列からOS名とFont Awesomeアイコン（クラス全体）を推定する
 * @return string[label,iconClass]
 */
function parseUserAgentOs(string $ua): array {
	if($ua === "" || $ua === "unknown") return ["不明","fa-solid fa-question"];
	return match(true) {
		(bool)\preg_match("/Windows/i",$ua) => ["Windows","fa-brands fa-windows"],
		(bool)\preg_match("/iPhone|iPad|iPod/i",$ua) => ["iOS","fa-brands fa-apple"],
		(bool)\preg_match("/Mac OS X|Macintosh/i",$ua) => ["macOS","fa-brands fa-apple"],
		(bool)\preg_match("/Android/i",$ua) => ["Android","fa-brands fa-android"],
		(bool)\preg_match("/Linux/i",$ua) => ["Linux","fa-brands fa-linux"],
		default => ["その他","fa-solid fa-desktop"],
	};
}

/**
 * 現在のクライアントIPアドレスを取得する（Cloudflare経由を考慮）
 */
function getClientIp(): string {
	return $_SERVER["HTTP_CF_CONNECTING_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? "unknown";
}

/**
 * CSVインジェクション対策: Excel等で数式として解釈される先頭文字を無害化する
 */
function csvSafe(string $val): string {
	if($val === "") return $val;
	$first = $val[0];
	if($first === "=" || $first === "+" || $first === "-" || $first === "@" || $first === "\t" || $first === "\r") {
		return "'".$val;
	}
	return $val;
}

/**
 * 不審ログイン判定
 * ログイン履歴が存在し（初回ログインは対象外）、かつ
 * 現在のIPが履歴に存在しない場合のみ「不審」とみなす。
 * 検出レベル（getSuspiciousLoginLevel）に応じて判定範囲を緩められる:
 *  - region  : 同じ都道府県からのログイン履歴があれば不審としない（既定・プライベートリレー推奨）
 *  - strict  : IPが履歴に一度もない場合のみ不審
 *  - country : 同じ国からのログイン履歴があれば不審としない
 *  - off     : 検出しない
 * @return ?array{ip:string,browser:array{0:string,1:string},os:array{0:string,1:string}}
 */
function isSuspiciousLogin(string $id): ?array {
	$level = getSuspiciousLoginLevel($id);
	if($level === "off") return null;

	$history = getLoginHistory($id);
	if(empty($history)) return null;
	$ip = getClientIp();
	foreach($history as $row) {
		if($row["ip"] === $ip) return null;
	}
	if($level === "strict") {
		return suspiciousLoginDetail($ip);
	}

	// region / country: 現在のIPの地理情報と、履歴内のIPの地理情報を比較する
	$cur = lookupIpLocation($ip);
	if($cur["country"] === "不明") {
		// 現在地が特定できない場合は厳格に判定する（安全側）
		return suspiciousLoginDetail($ip);
	}
	$locCache = [];
	$locOf = function(string $historyIp) use(&$locCache): array {
		if(isset($locCache[$historyIp])) return $locCache[$historyIp];
		$locCache[$historyIp] = lookupIpLocation($historyIp);
		return $locCache[$historyIp];
	};
	$match = false;
	foreach($history as $row) {
		$loc = $locOf($row["ip"]);
		if($loc["country"] === "不明" || $loc["country"] !== $cur["country"]) continue;
		if($level === "country") {
			$match = true;
			break;
		}
		// region: 同じ都道府県なら不審としない
		if($loc["region"] === $cur["region"]) {
			$match = true;
			break;
		}
		// 現在地の都道府県が特定できない場合は、国が一致していれば許容（安全側の緩和）
		if($cur["region"] === "不明") {
			$match = true;
			break;
		}
	}
	if($match) return null;
	return suspiciousLoginDetail($ip);
}

/** 不審ログイン詳細（メール・画面表示用の情報） */
function suspiciousLoginDetail(string $ip): array {
	$ua = \mb_substr($_SERVER["HTTP_USER_AGENT"] ?? "unknown",0,250);
	return [
		"ip" => $ip,
		"browser" => parseUserAgentBrowser($ua),
		"os" => parseUserAgentOs($ua),
	];
}

/**
 * 不審ログイン検出レベル
 * data/account/{userId}/suspicious_login_level に strict / region / country / off を保存
 * （旧: suspicious_login_off ファイルが存在する場合は off 扱い）
 */
function getSuspiciousLoginLevel(string $userId): string {
	$file = \HWR_ROOT."/data/account/{$userId}/suspicious_login_level";
	if(\file_exists($file)) {
		$level = \trim((string)\file_get_contents($file));
		if(\in_array($level,["strict","region","country","off"],true)) return $level;
	}
	// 旧無効化フラグとの互換
	if(\file_exists(\HWR_ROOT."/data/account/{$userId}/suspicious_login_off")) {
		return "off";
	}
	// 既定は「地域」（プライベートリレー等でも誤検出しにくい）
	return "region";
}

function setSuspiciousLoginLevel(string $userId,string $level): bool {
	if(!\in_array($level,["strict","region","country","off"],true)) return false;
	$dir = \HWR_ROOT."/data/account/{$userId}";
	if(!\is_dir($dir) && !\mkdir($dir,0755,true)) return false;
	// 旧フラグがある場合は削除（新方式で上書き）
	$oldFile = $dir."/suspicious_login_off";
	$ok = @\file_put_contents($dir."/suspicious_login_level",$level) !== false;
	if($ok && \file_exists($oldFile)) {
		@\unlink($oldFile);
	}
	return $ok;
}

/**
 * IPアドレスから位置情報（国・都道府県・市区町村）を取得する
 * ipinfo.io（公開API・トークン不要・HTTPS）を使用。失敗時は「不明」を返す。
 * @return array{country:string,region:string,city:string}
 */
function lookupIpLocation(string $ip): array {
	$none = ["country" => "不明","region" => "不明","city" => "不明"];
	if(!\filter_var($ip,FILTER_VALIDATE_IP)) return $none;
	if(\str_starts_with($ip,"127.") || \str_starts_with($ip,"10.") || \str_starts_with($ip,"192.168.") || \str_starts_with($ip,"172.16.") || \str_starts_with($ip,"::1")) {
		return $none;
	}
	$url = "https://ipinfo.io/{$ip}";
	// カスタムUser-Agentを付けるとCloudflareのボット検知でHTMLが返るため、ヘッダーは付けない
	$res = @\file_get_contents($url,false,stream_context_create([
		"http" => [
			"timeout" => 3
		]
	]));
	if($res === false) return $none;
	$json = \json_decode($res,true);
	if(!\is_array($json) || empty($json["country"])) return $none;
	return [
		"country" => ipLocationCountryToJa((string)($json["country"] ?? "")),
		"region" => ipLocationRegionToJa((string)($json["region"] ?? "")),
		"city" => (string)($json["city"] ?? "不明"),
	];
}

/**
 * ipinfo.io の国コード（ISO 3166-1 alpha-2）を日本語表記に変換する
 */
function ipLocationCountryToJa(string $code): string {
	if($code === "") return "不明";
	$map = [
		"JP" => "日本", "US" => "アメリカ合衆国", "CN" => "中国", "KR" => "韓国",
		"TW" => "台湾", "HK" => "香港", "GB" => "イギリス", "FR" => "フランス",
		"DE" => "ドイツ", "IT" => "イタリア", "ES" => "スペイン", "PT" => "ポルトガル",
		"NL" => "オランダ", "BE" => "ベルギー", "CH" => "スイス", "AT" => "オーストリア",
		"SE" => "スウェーデン", "NO" => "ノルウェー", "DK" => "デンマーク", "FI" => "フィンランド",
		"PL" => "ポーランド", "RU" => "ロシア", "IN" => "インド", "ID" => "インドネシア",
		"TH" => "タイ", "VN" => "ベトナム", "PH" => "フィリピン", "MY" => "マレーシア",
		"SG" => "シンガポール", "AU" => "オーストラリア", "NZ" => "ニュージーランド",
		"CA" => "カナダ", "MX" => "メキシコ", "BR" => "ブラジル", "AR" => "アルゼンチン",
		"ZA" => "南アフリカ", "AE" => "アラブ首長国連邦", "SA" => "サウジアラビア",
		"TR" => "トルコ", "GR" => "ギリシャ", "IE" => "アイルランド", "CZ" => "チェコ",
		"HU" => "ハンガリー", "UA" => "ウクライナ", "EG" => "エジプト",
		"BD" => "バングラデシュ",
		"PK" => "パキスタン",
		"NG" => "ナイジェリア",
		"MM" => "ミャンマー",
		"KH" => "カンボジア",
		"LA" => "ラオス",
		"NP" => "ネパール",
		"LK" => "スリランカ",
		"MN" => "モンゴル",
		"KZ" => "カザフスタン",
		"IL" => "イスラエル",
		"IR" => "イラン",
		"IQ" => "イラク",
		"RO" => "ルーマニア",
		"BG" => "ブルガリア",
		"RS" => "セルビア",
		"HR" => "クロアチア",
		"SK" => "スロバキア",
		"SI" => "スロベニア",
		"EE" => "エストニア",
		"LV" => "ラトビア",
		"LT" => "リトアニア",
		"CL" => "チリ",
		"CO" => "コロンビア",
		"PE" => "ペルー",
		"VE" => "ベネズエラ",
		"KE" => "ケニア",
		"MA" => "モロッコ",
	];
	return $map[$code] ?? $code;
}

/**
 * ipinfo.io の地域名（日本の都道府県の英語表記）を日本語に変換する
 */
function ipLocationRegionToJa(string $region): string {
	if($region === "") return "不明";
	$map = [
		"Hokkaido" => "北海道", "Aomori" => "青森県", "Iwate" => "岩手県", "Miyagi" => "宮城県",
		"Akita" => "秋田県", "Yamagata" => "山形県", "Fukushima" => "福島県", "Ibaraki" => "茨城県",
		"Tochigi" => "栃木県", "Gunma" => "群馬県", "Saitama" => "埼玉県", "Chiba" => "千葉県",
		"Tokyo" => "東京都", "Kanagawa" => "神奈川県", "Niigata" => "新潟県", "Toyama" => "富山県",
		"Ishikawa" => "石川県", "Fukui" => "福井県", "Yamanashi" => "山梨県", "Nagano" => "長野県",
		"Gifu" => "岐阜県", "Shizuoka" => "静岡県", "Aichi" => "愛知県", "Mie" => "三重県",
		"Shiga" => "滋賀県", "Kyoto" => "京都府", "Osaka" => "大阪府", "Hyogo" => "兵庫県",
		"Nara" => "奈良県", "Wakayama" => "和歌山県", "Tottori" => "鳥取県", "Shimane" => "島根県",
		"Okayama" => "岡山県", "Hiroshima" => "広島県", "Yamaguchi" => "山口県", "Tokushima" => "徳島県",
		"Kagawa" => "香川県", "Ehime" => "愛媛県", "Kochi" => "高知県", "Fukuoka" => "福岡県",
		"Saga" => "佐賀県", "Nagasaki" => "長崎県", "Kumamoto" => "熊本県", "Oita" => "大分県",
		"Miyazaki" => "宮崎県", "Kagoshima" => "鹿児島県", "Okinawa" => "沖縄県",
	];
	return $map[$region] ?? $region;
}

/**
 * セキュリティトークンをファイルベースで発行する（Verify と同じ方式）
 * ドキュメントルートの外（docrootの親ディレクトリ）に保存する
 * @param string $id ユーザーID (UUID)
 * @param string $dirName 保存ディレクトリ名（例: account_recover）
 * @return string|null トークン（失敗時 null）
 */
function createSecurityToken(string $id,string $dirName): string|null {
	$dir = \HWR_ROOT."/{$dirName}";
	if(!\is_dir($dir)) {
		if(!\mkdir($dir,0755,true)) return null;
	}
	$token = \bin2hex(\random_bytes(16)).$id;
	if(!\touch("{$dir}/{$token}")) return null;
	return $token;
}

/**
 * セキュリティトークンを検証する（24時間有効）
 * @return string|null ユーザーID（無効・期限切れは null）
 */
function validateSecurityToken(string $token,string $dirName): string|null {
	if(!\preg_match("/^[0-9a-f]{32}[0-9a-f\\-]{36}$/",$token)) return null;
	$file = \HWR_ROOT."/{$dirName}/{$token}";
	if(!\file_exists($file)) return null;
	if(\time() - \filemtime($file) > 86400) {
		\unlink($file);
		return null;
	}
	return \substr($token,32);
}

/**
 * セキュリティトークンを削除する
 */
function deleteSecurityToken(string $token,string $dirName): void {
	if(!\preg_match("/^[0-9a-f]{32}[0-9a-f\\-]{36}$/",$token)) return;
	$file = \HWR_ROOT."/{$dirName}/{$token}";
	if(\file_exists($file)) {
		@\unlink($file);
	}
}

/**
 * 不審ログイン検知時の停止処理
 * status を -4（一時停止）に変更し、復旧・パスワードリセット用トークンを発行して
 * 通知メールを送信する。既に -4 の場合は何もしない。
 */
function suspendSuspiciousLogin(string $id): bool {
	$pdo = \DB::getInstance("highwayradio_act");
	$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
	$stmt->execute([$id]);
	$user = $stmt->fetch();
	if(!$user) return false;
	if((int)$user["status"] === -4) return false;

	$stmt = $pdo->prepare("UPDATE users SET status = -4, updated_at = NOW() WHERE id = ?");
	$stmt->execute([$id]);

	$recoverToken = \createSecurityToken($id,"account_recover");
	$resetToken = \createSecurityToken($id,"account_reset");
	if(!$recoverToken || !$resetToken) {
		\error_log("Suspend: token creation failed for {$id}");
		return false;
	}

	$host = $_SERVER["SERVER_NAME"] ?? "";
	$base = \defined("BASE") ? BASE : "";
	$recoverLink = "https://{$host}{$base}/account/recover?token={$recoverToken}";
	$resetLink = "https://{$host}{$base}/account/reset-password?token={$resetToken}";

	$ip = getClientIp();
	$geo = lookupIpLocation($ip);
	$ua = \mb_substr($_SERVER["HTTP_USER_AGENT"] ?? "unknown",0,250);
	$browser = parseUserAgentBrowser($ua);
	$os = parseUserAgentOs($ua);

	$template = @\file_get_contents(\HWR_ROOT."/data/internal/mail_suspicious.html");
	if($template === false) $template = "<p>{body}</p>";

	$body = \str_replace(
		["{datetime}","{ip}","{country}","{region}","{city}","{device}","{browser}","{recoverLink}","{resetLink}","{body}","{host}","{base}","{y}"],
		[\date("Y/m/d H:i:s"),\htmlspecialchars($ip,ENT_QUOTES,"UTF-8"),$geo["country"],$geo["region"],$geo["city"],$os[0],$browser[0]." / ".$os[0],$recoverLink,$resetLink,"",$host,$base,\date("Y")],
		$template
	);
	return \sendMail($user["email"],"【ハイウェイラジオ 情報まとめ】不審なログインを検出しました",$body);
}

/**
 * パスワードリセット用メールを送信する（トークン発行含む）
 */
function sendPasswordResetMail(string $id): bool {
	$pdo = \DB::getInstance("highwayradio_act");
	$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
	$stmt->execute([$id]);
	$user = $stmt->fetch();
	if(!$user) return false;
	if((int)$user["status"] === -3 || (int)$user["status"] === -2) return false;

	$token = \createSecurityToken($id,"account_reset");
	if(!$token) return false;

	$host = $_SERVER["SERVER_NAME"] ?? "";
	$base = \defined("BASE") ? BASE : "";
	$link = "https://{$host}{$base}/account/reset-password?token={$token}";

	$template = @\file_get_contents(\HWR_ROOT."/data/internal/mail_reset.html");
	if($template === false) $template = "<p>{body}</p>";

	$body = \str_replace(
		["{resetLink}","{body}","{host}","{base}","{y}"],
		[$link,"",$host,$base,\date("Y")],
		$template
	);
	return \sendMail($user["email"],"【ハイウェイラジオ 情報まとめ】パスワードリセット",$body);
}

/**
 * キロポスト文字列を数値化する（"A123.4" や "123.4KP" のような形式に対応）
 * @return float|null 数値化できない場合は null
 */
function parseKp(?string $raw): ?float {
	if($raw === null || \trim($raw) === "") {
		return null;
	}
	if(\preg_match("/^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$/u",\trim($raw),$m)) {
		return \floatval($m[2]);
	}
	return null;
}

function estimateFacility(string $kpFromRaw,string $kpToRaw,string $roadCode): ?array {
	$file = \HWR_ROOT."/data/public/highway_ic/{$roadCode}.csv";
	if(!\file_exists($file)) return null;

	\preg_match("/^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$/u",$kpFromRaw,$fromMatch);
	\preg_match("/^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$/u",$kpToRaw,$toMatch);

	$kpFromNum = \floatval($fromMatch[2]);
	$kpFromSuffix = $fromMatch[1] ?? "";
	$kpToNum = \floatval($toMatch[2]);
	$kpToSuffix = $toMatch[1] ?? "";

	$facilities = [];
	$handle = \fopen($file,"r");
	\fgetcsv($handle, null, ",", "\"", "" );

	$lastKpNum = 0;
	$lastSuffix = "";
	while(($row = \fgetcsv($handle, null, ",", "\"", "" )) !== false) {
		if(\count($row) < 3) continue;
		
		$icCode = $row[0];
		$name = $row[1];
		$kpRaw = $row[2];

		if(\preg_match("/^\(.+\)$/",$icCode)) continue;

		$kpNum = null;
		$kpSuffix = "";
		if($kpRaw !== "" && $kpRaw !== "-" && !\preg_match("/^\(.+\)$/",$kpRaw)) {
			if(\preg_match("/^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$/u",$kpRaw,$matches)) {
				$kpSuffix = $matches[1] ?? "";
				$kpNum = \floatval($matches[2]);
			}
		}

		if($kpNum !== null) {
			$lastKpNum = $kpNum;
			$lastSuffix = $kpSuffix;
		} else {
			$kpNum = $lastKpNum;
			$kpSuffix = $lastSuffix;
		}

		$types = [];
		if(\str_contains($name,"IC") && !\str_contains($name,"SIC")) {
			$types[] = "IC";
		}
		if(\str_contains($name,"JCT")) {
			$types[] = "JCT";
		}
		if(\str_contains($name,"TB")) {
			$types[] = "料金所";
		}
		if(\str_contains($name,"SA") || \str_contains($name,"PA")) {
			$types[] = "PA/SA";
		}
		if(\str_contains($name,"SIC")) {
			$types[] = "スマートIC";
		}
		if(empty($types)) {
			$types[] = "IC";
		}
		$type = \implode("・",$types);

		$facilities[] = [
			"code" => $icCode,
			"name" => $name,
			"kp_num" => $kpNum,
			"kp_suffix" => $kpSuffix,
			"kp_raw" => $kpRaw,
			"type" => $type,
		];
	}
	\fclose($handle);

	if(empty($facilities)) return null;

	// サフィックスごとに昇順か降順か判定（異なるkp値で判断）
	$suffixDirection = [];
	foreach($facilities as $i => $f) {
		$s = $f["kp_suffix"];
		if(!isset($suffixDirection[$s]) && $i > 0) {
			$prev = $facilities[$i - 1];
			if($prev["kp_suffix"] === $s && $f["kp_num"] !== $prev["kp_num"]) {
				$suffixDirection[$s] = $f["kp_num"] > $prev["kp_num"] ? "asc" : "desc";
			}
		}
	}

	$fromDir = $suffixDirection[$kpFromSuffix] ?? "asc";
	$toDir = $suffixDirection[$kpToSuffix] ?? "asc";

	// 範囲内判定
	$isInRange = function($kpNum, $suffix) use($kpFromNum,$kpFromSuffix,$kpToNum,$kpToSuffix,$fromDir,$toDir) {
		if($suffix !== $kpFromSuffix && $suffix !== $kpToSuffix) return false;
		if($kpFromSuffix !== $kpToSuffix) return true;
		if($fromDir === "asc") {
			return $kpNum >= $kpFromNum && $kpNum <= $kpToNum;
		} else {
			return $kpNum <= $kpFromNum && $kpNum >= $kpToNum;
		}
	};

	// --- 範囲内判定のループ ---
	$result = [];
	$foundRange = false;
	$prevCandidate = null;
	$nextCandidate = null;

	foreach($facilities as $f) {
		if($isInRange($f["kp_num"], $f["kp_suffix"])) {
			if(!$foundRange) {
				// ★ 最初の範囲内施設の直前にある「kpFromNum 以下で最も近い施設」を探す
				$bestPrev = null;
				foreach($facilities as $p) {
					if($p["kp_suffix"] !== $kpFromSuffix) continue;
					if($fromDir === "asc") {
						if($p["kp_num"] <= $kpFromNum && ($bestPrev === null || $p["kp_num"] > $bestPrev["kp_num"])) {
							$bestPrev = $p;
						}
					} else {
						if($p["kp_num"] >= $kpFromNum && ($bestPrev === null || $p["kp_num"] < $bestPrev["kp_num"])) {
							$bestPrev = $p;
						}
					}
				}
				// その施設が最初の範囲内施設と異なっていれば prev として追加
				if($bestPrev && $bestPrev !== $f) {
					$result[] = $bestPrev;
				}
			}
			$result[] = $f;
			$foundRange = true;
		} elseif(!$foundRange) {
			// 範囲外では prevCandidate を更新（後で使わないので実質不要になるが安全のため残す）
			if($f["kp_suffix"] === $kpFromSuffix && $f["kp_num"] <= $kpFromNum) {
				$prevCandidate = $f;
			}
		} elseif($foundRange && $nextCandidate === null) {
			$nextCandidate = $f;
		}
	}

	if($nextCandidate) {
		$last = \end($result);
		$needNext = false;
		if($fromDir === "asc") {
			$needNext = $last["kp_num"] < $kpToNum;
		} else {
			$needNext = $last["kp_num"] > $kpToNum;
		}
		if($needNext) {
			$result[] = $nextCandidate;
		}
	}

	// 範囲内が1つもなかった場合のフォールバック
	if(empty($result)) {
		// kpFromNum に最も近い「直前」の施設
		$prev = null;
		foreach($facilities as $f) {
			if($f["kp_suffix"] !== $kpFromSuffix) continue;
			if($fromDir === "asc") {
				if($f["kp_num"] <= $kpFromNum && ($prev === null || $f["kp_num"] > $prev["kp_num"])) {
					$prev = $f;
				}
			} else {
				if($f["kp_num"] >= $kpFromNum && ($prev === null || $f["kp_num"] < $prev["kp_num"])) {
					$prev = $f;
				}
			}
		}
		if($prev) $result[] = $prev;

		// kpToNum に最も近い「直後」の施設
		$next = null;
		foreach($facilities as $f) {
			if($f["kp_suffix"] !== $kpToSuffix) continue;
			if($toDir === "asc") {
				if($f["kp_num"] >= $kpToNum && ($next === null || $f["kp_num"] < $next["kp_num"])) {
					$next = $f;
				}
			} else {
				if($f["kp_num"] <= $kpToNum && ($next === null || $f["kp_num"] > $next["kp_num"])) {
					$next = $f;
				}
			}
		}
		if($next) $result[] = $next;
	}
	if(empty($result)) return null;

	return $result;
}

function calculateLineDistance(?array $coords): ?float {
	if(!$coords || \count($coords) < 2) return null;
	
	$total = 0;
	$count = \count($coords);
	for($i = 1; $i < $count; $i++) {
		$total += haversineDistance(
			$coords[$i-1][1], $coords[$i-1][0], // lat, lng
			$coords[$i][1], $coords[$i][0]
		);
	}
	return \round($total, 1);
}

function haversineDistance(float $lat1,float $lng1,float $lat2,float $lng2): float {
	$earthRadius = 6371000;
	$dLat = \deg2rad($lat2 - $lat1);
	$dLng = \deg2rad($lng2 - $lng1);

	$a = \sin($dLat / 2) ** 2 + \cos(\deg2rad($lat1)) * \cos(\deg2rad($lat2)) * \sin($dLng / 2) ** 2;
	$c = 2 * \atan2(\sqrt($a),\sqrt(1 - $a));
	return $earthRadius * $c;
}

function formatDistance(?float $meters): ?string {
	if($meters === null) return null;
	if($meters >= 1000) {
		return \round($meters / 1000,2)." km";
	}
	return \round($meters,0)." m";
}

$numbers = [
	[
		"d" => "M682,1667.4Q502,1667.4 374,1573.9Q246,1480.4 177.5,1309.9Q109,1139.4 109,907.4Q109,674.4 180.5,504.9Q252,335.4 381,243.4Q510,151.4 684,151.4Q859,151.4 987.5,242.4Q1116,333.4 1186.5,502.9Q1257,672.4 1257,907.4Q1257,1139.4 1189.5,1309.9Q1122,1480.4 994,1573.9Q866,1667.4 682,1667.4Z M684,1499.4Q811,1499.4 892.5,1427.9Q974,1356.4 1013.5,1223.4Q1053,1090.4 1053,907.4Q1053,728.4 1012.5,595.9Q972,463.4 890,390.4Q808,317.4 684,317.4Q559,317.4 476,389.4Q393,461.4 352,593.9Q311,726.4 311,907.4Q311,1087.4 352,1220.4Q393,1353.4 476,1426.4Q559,1499.4 684,1499.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1366,
		"number" => 0
	],
	[
		"d" => "M426,1638.4L426,542.4Q362,596.4 269.5,619.4Q177,642.4 88,642.4L88,479.4Q180,476.4 262.5,446.4Q345,416.4 401.5,351.4Q458,286.4 471,180.4L625,180.4L625,1638.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 807,
		"number" => 1
	],
	[
		"d" => "M82,1638.4Q88,1504.4 128,1407.9Q168,1311.4 239.5,1235.9Q311,1160.4 411.5,1091.9Q512,1023.4 639,946.4Q730,893.4 794.5,846.4Q859,799.4 893.5,741.9Q928,684.4 928,600.4Q928,473.4 846.5,393.9Q765,314.4 625,314.4Q525,314.4 456.5,356.4Q388,398.4 353.5,476.9Q319,555.4 319,663.4L117,663.4Q117,500.4 183,385.9Q249,271.4 366.5,210.9Q484,150.4 641,150.4Q791,150.4 901.5,208.9Q1012,267.4 1072.5,367.9Q1133,468.4 1133,596.4Q1133,731.4 1079,816.4Q1025,901.4 935,961.9Q845,1022.4 735,1085.4Q596,1170.4 515,1227.9Q434,1285.4 391.5,1336.9Q349,1388.4 324,1456.4L1106,1456.4L1106,1638.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1225,
		"number" => 2
	],
	[
		"d" => "M641,1668.4Q475,1668.4 343.5,1608.9Q212,1549.4 135.5,1436.9Q59,1324.4 57,1165.4L250,1165.4Q253,1272.4 300,1348.9Q347,1425.4 432,1465.9Q517,1506.4 635,1506.4Q732,1506.4 807,1473.9Q882,1441.4 924.5,1376.4Q967,1311.4 967,1212.4Q967,1123.4 924,1062.9Q881,1002.4 798.5,971.4Q716,940.4 598,940.4L506,940.4L506,788.4L596,788.4Q705,788.4 778,759.4Q851,730.4 888.5,676.4Q926,622.4 926,547.4Q926,471.4 885,417.4Q844,363.4 775,333.9Q706,304.4 621,304.4Q519,304.4 446,344.9Q373,385.4 334.5,455.4Q296,525.4 295,614.4L104,614.4Q105,479.4 168,374.9Q231,270.4 347.5,210.4Q464,150.4 627,150.4Q764,150.4 875.5,198.4Q987,246.4 1052.5,335.4Q1118,424.4 1118,549.4Q1118,670.4 1051,743.4Q984,816.4 877,852.4L877,858.4Q1029,898.4 1099,992.9Q1169,1087.4 1169,1228.4Q1169,1334.4 1128.5,1416.4Q1088,1498.4 1016,1554.9Q944,1611.4 848,1639.9Q752,1668.4 641,1668.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1255,
		"number" => 3
	],
	[
		"d" => "M793,1638.4L793,1284.4L86,1284.4L86,1108.4L823,169.4L985,169.4L985,1130.4L1223,1130.4L1223,1284.4L985,1284.4L985,1638.4Z M246,1138.4Q246,1138.4 283,1136.4Q320,1134.4 370.5,1132.4Q421,1130.4 463,1130.4L793,1130.4L793,640.4Q793,601.4 795.5,550.9Q798,500.4 800.5,462.9Q803,425.4 803,425.4L799,425.4Q799,425.4 779.5,457.4Q760,489.4 730,533.9Q700,578.4 670,616.4L401,954.4Q373,990.4 336.5,1032.4Q300,1074.4 273,1104.4Q246,1134.4 246,1134.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1276,
		"number" => 4
	],
	[
		"d" => "M596,1668.4Q443,1668.4 327,1611.9Q211,1555.4 143,1459.9Q75,1364.4 66,1247.4L260,1247.4Q276,1320.4 316,1376.9Q356,1433.4 424,1465.9Q492,1498.4 592,1498.4Q694,1498.4 768.5,1455.9Q843,1413.4 883.5,1336.9Q924,1260.4 924,1157.4Q924,1051.4 881,976.4Q838,901.4 766.5,861.4Q695,821.4 608,821.4Q527,821.4 465.5,840.4Q404,859.4 360.5,890.4Q317,921.4 289,956.4L100,956.4L258,180.4L1036,180.4L1036,352.4L397,352.4L303,786.4L307,786.4Q369,723.4 451,689.4Q533,655.4 645,655.4Q768,655.4 877.5,714.9Q987,774.4 1055.5,887.4Q1124,1000.4 1124,1161.4Q1124,1317.4 1055,1430.9Q986,1544.4 867,1606.4Q748,1668.4 596,1668.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1208,
		"number" => 5
	],
	[
		"d" => "M684,1668.4Q561,1668.4 469,1631.4Q377,1594.4 310,1530.4Q198,1424.4 153.5,1271.9Q109,1119.4 109,901.4Q109,677.4 169.5,508.4Q230,339.4 356.5,244.9Q483,150.4 680,150.4Q827,150.4 925,206.4Q1023,262.4 1077.5,348.9Q1132,435.4 1145,525.4L950,525.4Q943,474.4 911.5,425.4Q880,376.4 823,344.4Q766,312.4 684,312.4Q549,312.4 465.5,381.4Q382,450.4 341.5,580.4Q301,710.4 295,893.4Q295,896.4 295,898.9Q295,901.4 295,903.4Q295,905.4 295,907.4L299,907.4Q347,827.4 406.5,776.4Q466,725.4 539,701.4Q612,677.4 700,677.4Q835,677.4 944.5,743.4Q1054,809.4 1119.5,920.9Q1185,1032.4 1186,1167.4Q1187,1304.4 1120,1418.4Q1053,1532.4 939,1600.4Q825,1668.4 684,1668.4Z M680,1510.4Q772,1510.4 844.5,1467.9Q917,1425.4 959,1349.4Q1001,1273.4 1001,1173.4Q1001,1073.4 958,997.9Q915,922.4 841,879.9Q767,837.4 674,837.4Q573,837.4 495.5,878.9Q418,920.4 375,995.4Q332,1070.4 332,1171.4Q332,1271.4 378,1347.9Q424,1424.4 503,1467.4Q582,1510.4 680,1510.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1282,
		"number" => 6
	],
	[
		"d" => "M272,1638.4Q284,1446.4 336.5,1259.4Q389,1072.4 474,902.4Q559,732.4 668,591.4Q777,450.4 901,350.4L901,346.4Q901,346.4 866,348.4Q831,350.4 770.5,352.4Q710,354.4 633,354.4L66,354.4L66,180.4L1092,180.4L1092,338.4Q981,436.4 876.5,571.4Q772,706.4 686.5,872.4Q601,1038.4 546.5,1231.4Q492,1424.4 481,1638.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1137,
		"number" => 7
	],
	[
		"d" => "M649,1667.4Q545,1667.4 444.5,1642.4Q344,1617.4 262.5,1563.9Q181,1510.4 132.5,1424.9Q84,1339.4 84,1218.4Q84,1064.4 174,972.4Q264,880.4 403,841.4L403,835.4Q285,800.4 221.5,720.4Q158,640.4 158,531.4Q158,416.4 222,330.9Q286,245.4 396,197.9Q506,150.4 643,150.4Q782,150.4 892,197.4Q1002,244.4 1066,329.4Q1130,414.4 1130,529.4Q1130,638.4 1066.5,718.4Q1003,798.4 887,835.4L887,841.4Q1027,876.4 1113.5,974.4Q1200,1072.4 1200,1218.4Q1200,1339.4 1154,1425.4Q1108,1511.4 1029.5,1564.4Q951,1617.4 852.5,1642.4Q754,1667.4 649,1667.4Z M649,1505.4Q759,1505.4 838.5,1470.4Q918,1435.4 961,1370.9Q1004,1306.4 1004,1216.4Q1004,1079.4 908,998.4Q812,917.4 643,917.4Q532,917.4 452,954.4Q372,991.4 329.5,1058.4Q287,1125.4 287,1216.4Q287,1307.4 330,1371.9Q373,1436.4 454.5,1470.9Q536,1505.4 649,1505.4Z M643,768.4Q780,768.4 859,706.4Q938,644.4 938,537.4Q938,431.4 859,370.9Q780,310.4 643,310.4Q552,310.4 486,337.9Q420,365.4 384,415.9Q348,466.4 348,537.4Q348,608.4 384,660.4Q420,712.4 486,740.4Q552,768.4 643,768.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1286,
		"number" => 8
	],
	[
		"d" => "M623,1668.4Q474,1668.4 363.5,1612.9Q253,1557.4 190,1468.4Q127,1379.4 119,1278.4L317,1278.4Q329,1340.4 365.5,1392.4Q402,1444.4 465.5,1475.4Q529,1506.4 621,1506.4Q722,1506.4 789.5,1465.4Q857,1424.4 897.5,1356.9Q938,1289.4 959,1209.9Q980,1130.4 986.5,1052.9Q993,975.4 993,914.4Q993,911.4 993,909.4Q993,907.4 993,904.4L1014,938.4L989,938.4Q941,1004.4 880.5,1049.9Q820,1095.4 746,1119.4Q672,1143.4 584,1143.4Q450,1143.4 340,1077.4Q230,1011.4 164.5,899.9Q99,788.4 98,652.4Q97,507.4 166.5,394.4Q236,281.4 354,215.9Q472,150.4 616,150.4Q736,150.4 828,186.9Q920,223.4 993,291.4Q1100,388.4 1140,536.9Q1180,685.4 1180,918.4Q1180,1174.4 1115.5,1340.4Q1051,1506.4 926.5,1587.4Q802,1668.4 623,1668.4Z M614,986.4Q718,986.4 796.5,943.9Q875,901.4 919,825.4Q963,749.4 963,648.4Q963,547.4 916.5,470.9Q870,394.4 790.5,351.4Q711,308.4 610,308.4Q517,308.4 443,350.9Q369,393.4 326,469.4Q283,545.4 283,646.4Q283,744.4 326.5,821.4Q370,898.4 445,942.4Q520,986.4 614,986.4Z",
		"unitsPerEm" => 2048,
		"advanceWidth" => 1282,
		"number" => 9
	]
];


function generateNumberPath($number,$type = 1) {
	global $numbers;

	$digits = str_split((string)$number);
	$paths = [];
	$totalWidth = 0;
	$scale = ($type === 1 ? 170 : 150) / 2048;
	$svgWidth = ($type === 1 ? 455 : 410);
	$transformH = $type === 1 ? 125 : 103;
	
	foreach($digits as $digit) {
		$targetData = null;
		foreach($numbers as $data) {
			if($data["number"] == (int)$digit) {
				$targetData = $data;
				break;
			}
		}
		if($targetData) {
			$totalWidth += $targetData["advanceWidth"] * $scale;
		}
	}
	$x = ($svgWidth - $totalWidth) / 2;
	
	foreach($digits as $digit) {
		$targetData = null;
		foreach($numbers as $data) {
			if($data["number"] == (int)$digit) {
				$targetData = $data;
				break;
			}
		}
		
		if(!$targetData) continue;
		
		$scaledD = preg_replace_callback(
			"/(-?\d+(?:\.\d+)?)/",
			function($matches) use($scale) {
				return round($matches[0] * $scale,2);
			},
			$targetData["d"]
		);
		
		$paths[] = sprintf(
			"<path d=\"%s\" transform=\"translate(%.2f,{$transformH})\" id=\"route-no\" style=\"fill:#ffffff;fill-opacity:1\"/>",
			$scaledD,
			$x
		);
		
		$x += $targetData["advanceWidth"] * $scale;
	}
	
	return implode("\n\t\t",$paths);
}

function isIE(): bool {
	$ua = $_SERVER["HTTP_USER_AGENT"] ?? "";
	return (bool) preg_match("/MSIE|Trident/i",$ua);
}

/**
 * お知らせ既読ファイルのディレクトリ
 * data/account/{userId}/notice/
 */
function noticeReadDir(string $userId): string {
	return \HWR_ROOT."/data/account/{$userId}/notice";
}

/**
 * お知らせを既読にする（0バイトファイルをtouch）
 */
function markNoticeRead(string $userId,string $noticeId): void {
	if(!\preg_match("/^[0-9a-zA-Z\-_]+$/",$noticeId)) return;
	$dir = noticeReadDir($userId);
	if(!\is_dir($dir)) {
		\mkdir($dir,0755,true);
	}
	$file = $dir."/".$noticeId;
	if(!\file_exists($file)) {
		@\touch($file);
	}
}

/**
 * 複数のお知らせを既読にする
 */
function markNoticesRead(string $userId,array $noticeIds): void {
	foreach($noticeIds as $id) {
		\markNoticeRead($userId,(string)$id);
	}
}

/**
 * 未読のお知らせ数を取得
 */
function getUnreadNoticeCount(string $userId): int {
	try {
		$pdo = \DB::getInstance("highwayradio_notice");
		$ids = \array_column($pdo->query("SELECT id FROM list WHERE `for` IN ('act','all')")->fetchAll(),"id");
		if(empty($ids)) return 0;
		$dir = noticeReadDir($userId);
		$read = [];
		if(\is_dir($dir)) {
			$read = \array_map("basename",\glob($dir."/*") ?: []);
		}
		return \count(\array_diff($ids,$read));
	} catch(\Throwable $e) {
		\error_log("getUnreadNoticeCount error: ".$e->getMessage());
		return 0;
	}
}

/**
 * 編集履歴DB（SQLite）のファイルパス
 * 形式: data/detail/{mapId}/edit.db
 */
function editDbPath(string $mapId): string {
	return \HWR_ROOT."/data/detail/{$mapId}/edit.db";
}

/**
 * map ID がUUID形式か検証（パストラバーサル対策）
 */
function isValidMapId(string $mapId): bool {
	return (bool)\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$mapId);
}

/**
 * 編集履歴DBを開く（なければ作成）
 */
function getEditDb(string $mapId): \PDO {
	$dir = \HWR_ROOT."/data/detail/{$mapId}";
	if(!\is_dir($dir)) {
		\mkdir($dir,0755,true);
		if(!\file_exists($dir."/.htaccess")) {
			\file_put_contents($dir."/.htaccess","Require all denied\n");
		}
	}
	$pdo = new \PDO("sqlite:".$dir."/edit.db");
	$pdo->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
	$pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE,\PDO::FETCH_ASSOC);
	$pdo->exec("CREATE TABLE IF NOT EXISTS edits (
		id INTEGER PRIMARY KEY AUTOINCREMENT,
		user TEXT NOT NULL,
		type TEXT NOT NULL,
		changes TEXT NOT NULL,
		created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
	)");
	return $pdo;
}

/**
 * 編集履歴で扱うフィールド定義（ラベル・表示変換）
 */
function editFieldMap(): array {
	$generationMap = [
		1 => "初代",
		2 => "第2世代",
		3 => "第3世代",
		4 => "第4世代",
		5 => "第5世代",
		88 => "路側情報板（縦）",
		89 => "路側情報板（横）",
		99 => "なし"
	];
	$cableMap = [
		0 => "中央分離帯",
		1 => "路肩",
		2 => "中央分離帯＋路肩",
		3 => "その他"
	];
	$statusMap = [
		-2 => "不明",
		-1 => "廃止",
		0 => "運用中",
		1 => "準備中",
		2 => "休止中",
		3 => "統合"
	];
	$dataStatusMap = [
		0 => "本データ",
		-1 => "仮データ"
	];
	return [
		"name" => ["label" => "局名"],
		"description" => ["label" => "説明","multiline" => true],
		"generation" => ["label" => "世代（標識）【上り線】","map" => $generationMap],
		"generation2" => ["label" => "世代（電光掲示板）【上り線】","map" => $generationMap],
		"generation_2" => ["label" => "世代（標識）【下り線】","map" => $generationMap],
		"generation2_2" => ["label" => "世代（電光掲示板）【下り線】","map" => $generationMap],
		"operator" => ["label" => "管理会社","func" => fn($v) => \operatorName((string)$v)],
		"road_code" => ["label" => "ナンバリング"],
		"road_name" => ["label" => "道路名"],
		"pref" => ["label" => "都道府県","func" => fn($v) => \getPrefName((int)$v) ?? (string)$v],
		"cable" => ["label" => "漏洩同軸ケーブル","map" => $cableMap],
		"status" => ["label" => "状態","map" => $statusMap],
		"move_id" => ["label" => "統合先ID"],
		"kp1" => ["label" => "始まりキロポスト"],
		"kp2" => ["label" => "終わりキロポスト"],
		"ic1" => ["label" => "始まり施設"],
		"ic2" => ["label" => "終わり施設"],
		"started_at" => ["label" => "放送開始年"],
		"closed_at" => ["label" => "放送終了年"],
		"updated_at_map" => ["label" => "施設更新年"],
		"data_status" => ["label" => "データ状態","map" => $dataStatusMap],
		"line_up" => ["label" => "上り線ライン","line" => true],
		"line_down" => ["label" => "下り線ライン","line" => true],
	];
}

/**
 * フィールド値を表示用文字列に変換
 */
function formatEditValue(string $field,mixed $value): string {
	if($value === null || $value === "") {
		return "（未設定）";
	}
	$def = editFieldMap()[$field] ?? null;
	if($def === null) {
		return (string)$value;
	}
	if(isset($def["map"])) {
		return (string)($def["map"][$value] ?? $value);
	}
	if(isset($def["func"])) {
		return (string)$def["func"]($value);
	}
	return (string)$value;
}

/**
 * 編集履歴を記録する
 * @param string $mapId 局ID
 * @param string $userId ユーザー内部ID
 * @param string $type 'create' | 'edit'
 * @param array $changes [["field"=>...,"old"=>...,"new"=>...], ...]
 */
function recordEditHistory(string $mapId,string $userId,string $type,array $changes): void {
	if(!\isValidMapId($mapId)) return;
	if(empty($changes)) return;
	try {
		$db = getEditDb($mapId);
		$stmt = $db->prepare("INSERT INTO edits (user,type,changes) VALUES (?,?,?)");
		$stmt->execute([
			$userId,
			$type,
			\json_encode($changes,\JSON_UNESCAPED_UNICODE)
		]);
	} catch(\Throwable $e) {
		\error_log("recordEditHistory error: ".$e->getMessage());
	}
}

/**
 * 編集履歴を新しい順に取得（ユーザー情報付き）
 */
function getEditHistory(string $mapId): array {
	if(!\isValidMapId($mapId)) return [];
	$db = getEditDb($mapId);
	$stmt = $db->query("SELECT id,user,type,changes,created_at FROM edits ORDER BY id DESC");
	$rows = $stmt->fetchAll();

	$userIds = \array_unique(\array_column($rows,"user"));
	$userData = [];
	if(!empty($userIds)) {
		$actDb = \DB::getInstance("highwayradio_act");
		$placeholders = \implode(",",\array_fill(0,\count($userIds),"?"));
		$stmtUser = $actDb->prepare("SELECT id,user_id,name FROM users WHERE id IN ($placeholders)");
		$stmtUser->execute(\array_values($userIds));
		foreach($stmtUser->fetchAll() as $u) {
			$userData[$u["id"]] = $u;
		}
	}
	foreach($rows as &$row) {
		$row["changes"] = \json_decode($row["changes"],true) ?? [];
		$u = $userData[$row["user"]] ?? null;
		$row["user_name"] = null;
		$row["user_user_id"] = $u["user_id"] ?? null;
		if($u) {
			$visibility = \getProfileVisibility($u["id"]);
			if(($visibility & 14) !== 14) {
				$row["user_name"] = $u["name"];
			}
		}
	}
	unset($row);
	return $rows;
}

/**
 * 編集者一覧を取得（新しい順、最大 $limit 人）
 * @return array{users: array, more: bool} users: [{user, count, last_edit, name, user_id, hidden}, ...]
 */
function getEditUsers(string $mapId,int $limit = 15): array {
	if(!\isValidMapId($mapId)) {
		return ["users" => [],"more" => false];
	}
	$db = getEditDb($mapId);
	$stmt = $db->prepare("SELECT user, COUNT(*) AS count, MAX(created_at) AS last_edit
		FROM edits GROUP BY user ORDER BY last_edit DESC LIMIT ".(int)($limit + 1));
	$stmt->execute();
	$rows = $stmt->fetchAll();
	$more = \count($rows) > $limit;
	$rows = \array_slice($rows,0,$limit);

	$userIds = \array_column($rows,"user");
	$userData = [];
	if(!empty($userIds)) {
		$actDb = \DB::getInstance("highwayradio_act");
		$placeholders = \implode(",",\array_fill(0,\count($userIds),"?"));
		$stmtUser = $actDb->prepare("SELECT id,user_id,name FROM users WHERE id IN ($placeholders)");
		$stmtUser->execute(\array_values($userIds));
		foreach($stmtUser->fetchAll() as $u) {
			$userData[$u["id"]] = $u;
		}
	}
	foreach($rows as &$row) {
		$u = $userData[$row["user"]] ?? null;
		$row["name"] = null;
		$row["user_id"] = $u["user_id"] ?? null;
		$row["hidden"] = true;
		if($u) {
			$visibility = \getProfileVisibility($u["id"]);
			if(($visibility & 14) !== 14) {
				$row["name"] = $u["name"];
				$row["hidden"] = false;
			}
		}
	}
	unset($row);
	return ["users" => $rows,"more" => $more];
}

/**
 * diff の same 行を文脈表示に圧縮する（前後 $context 行のみ表示）
 */
function compactDiffLines(array $lines,int $context = 2): array {
	$result = [];
	$n = \count($lines);
	$i = 0;
	while($i < $n) {
		$ln = $lines[$i];
		if($ln["type"] !== "same") {
			$result[] = $ln;
			$i++;
			continue;
		}
		$j = $i;
		while($j < $n && $lines[$j]["type"] === "same") {
			$j++;
		}
		$count = $j - $i;
		if($count <= $context * 2) {
			for($k = $i;$k < $j;$k++) {
				$result[] = $lines[$k];
			}
		} else {
			for($k = 0;$k < $context;$k++) {
				$result[] = $lines[$i + $k];
			}
			$result[] = ["type" => "same","text" => "…（".($count - $context * 2)." 行省略）"];
			for($k = $count - $context;$k < $count;$k++) {
				$result[] = $lines[$i + $k];
			}
		}
		$i = $j;
	}
	return $result;
}

/**
 * 行ベースのLCS diff
 * @return array [["type"=>"same"|"add"|"remove","text"=>string], ...]
 */
function diffLines(string $old,string $new): array {
	$a = $old === "" ? [] : \explode("\n",\str_replace("\r\n","\n",$old));
	$b = $new === "" ? [] : \explode("\n",\str_replace("\r\n","\n",$new));
	$n = \count($a);
	$m = \count($b);

	$dp = \array_fill(0,$n + 1,\array_fill(0,$m + 1,0));
	for($i = $n - 1;$i >= 0;$i--) {
		for($j = $m - 1;$j >= 0;$j--) {
			$dp[$i][$j] = ($a[$i] === $b[$j])
				? $dp[$i + 1][$j + 1] + 1
				: \max($dp[$i + 1][$j],$dp[$i][$j + 1]);
		}
	}

	$lines = [];
	$i = 0;
	$j = 0;
	while($i < $n && $j < $m) {
		if($a[$i] === $b[$j]) {
			$lines[] = ["type" => "same","text" => $a[$i]];
			$i++;
			$j++;
		} elseif($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
			$lines[] = ["type" => "remove","text" => $a[$i]];
			$i++;
		} else {
			$lines[] = ["type" => "add","text" => $b[$j]];
			$j++;
		}
	}
	while($i < $n) {
		$lines[] = ["type" => "remove","text" => $a[$i]];
		$i++;
	}
	while($j < $m) {
		$lines[] = ["type" => "add","text" => $b[$j]];
		$j++;
	}
	return $lines;
}

function favoriteDir(string $userId): string {
	return \HWR_ROOT."/data/account/{$userId}/favorite";
}

function isFavorite(string $userId,string $mapId): bool {
	if(!\isValidMapId($mapId)) return false;
	return \file_exists(favoriteDir($userId)."/".$mapId);
}

function setFavorite(string $userId,string $mapId,bool $on): bool {
	if(!\isValidMapId($mapId)) return false;
	$dir = favoriteDir($userId);
	if($on) {
		if(!\is_dir($dir) && !\mkdir($dir,0755,true)) return false;
		return @\touch($dir."/".$mapId);
	}
	$file = $dir."/".$mapId;
	if(\file_exists($file)) return @\unlink($file);
	return true;
}

function getUserFavorites(string $userId): array {
	$dir = favoriteDir($userId);
	if(!\is_dir($dir)) return [];
	$ids = \array_map("basename",\glob($dir."/*") ?: []);
	return \array_values(\array_filter($ids,fn($id) => \isValidMapId((string)$id)));
}

function getFavoriteCount(string $mapId): int {
	if(!\isValidMapId($mapId)) return 0;
	$dir = \HWR_ROOT."/data/account";
	if(!\is_dir($dir)) return 0;
	$count = 0;
	foreach(\glob($dir."/*/favorite/{$mapId}") ?: [] as $f) {
		if(\is_file($f)) $count++;
	}
	return $count;
}

/** comment テーブルに parent_id 列を追加する（MySQL 8 用の実行時マイグレーション） */
function ensureCommentParentColumn(): void {
	$pdo = \DB::getInstance("highwayradio_comment");
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
		WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comment' AND COLUMN_NAME = 'parent_id'");
	$stmt->execute();
	if((int)$stmt->fetchColumn() === 0) {
		$pdo->exec("ALTER TABLE comment ADD COLUMN parent_id CHAR(36) NULL AFTER user, ADD INDEX idx_comment_parent (parent_id)");
	}
}

/**
 * お気に入り通知の送信先になる「放送局の作成者」を編集履歴から探す
 */
function getStationCreator(string $mapId): ?string {
	$dbFile = \HWR_ROOT."/data/detail/{$mapId}/edit.db";
	if(!\is_file($dbFile)) return null;
	try {
		$pdo = new \PDO("sqlite:".$dbFile);
		$pdo->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
		$stmt = $pdo->prepare("SELECT user FROM edits WHERE type = 'create' ORDER BY id ASC LIMIT 1");
		$stmt->execute();
		$user = $stmt->fetchColumn();
		return $user ? (string)$user : null;
	} catch(\Throwable $e) {
		return null;
	}
}

/* ---------- 通知（highwayradio_act.notifications） ---------- */

function ensureNotificationsTable(): void {
	$pdo = \DB::getInstance("highwayradio_act");
	$pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
		id CHAR(36) NOT NULL PRIMARY KEY,
		user CHAR(36) NOT NULL,
		type VARCHAR(30) NOT NULL,
		title VARCHAR(120) NOT NULL,
		body VARCHAR(600) NOT NULL DEFAULT '',
		link VARCHAR(255) NOT NULL DEFAULT '',
		read_at DATETIME NULL,
		created_at DATETIME NOT NULL,
		INDEX idx_notif_user (user, read_at, created_at)
	) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci");
}

/** 通知設定の取得（data/account/{userId}/notification_settings.json） */
function getNotificationSettings(string $userId): array {
	$file = \HWR_ROOT."/data/account/{$userId}/notification_settings.json";
	$defaults = ["role_change" => 1,"comment_reply" => 1,"favorite" => 1,"point" => 1,"docs_invite" => 1];
	if(\file_exists($file)) {
		$data = \json_decode((string)\file_get_contents($file),true);
		if(\is_array($data)) {
			foreach($defaults as $k => $v) {
				if(isset($data[$k])) $defaults[$k] = !empty($data[$k]) ? 1 : 0;
			}
		}
	}
	return $defaults;
}

function setNotificationSetting(string $userId,string $type,bool $on): bool {
	if(!\in_array($type,["role_change","comment_reply","favorite","point","docs_invite"],true)) return false;
	$settings = getNotificationSettings($userId);
	$settings[$type] = $on ? 1 : 0;
	$dir = \HWR_ROOT."/data/account/{$userId}";
	if(!\is_dir($dir) && !\mkdir($dir,0755,true)) return false;
	return @\file_put_contents($dir."/notification_settings.json",\json_encode($settings,JSON_UNESCAPED_UNICODE)) !== false;
}

/** 通知を作成する（設定OFFの場合はスキップ） */
function createNotification(string $userId,string $type,string $title,string $body = "",string $link = ""): bool {
	if(!\is_valid_uuid($userId)) return false;
	if(empty(\getNotificationSettings($userId)[$type])) return false;
	try {
		ensureNotificationsTable();
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("INSERT INTO notifications (id, user, type, title, body, link, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
		$stmt->execute([\uuidV7(),$userId,$type,\mb_substr($title,0,120),\mb_substr($body,0,600),\mb_substr($link,0,255)]);
		return true;
	} catch(\Throwable $e) {
		\error_log("createNotification: ".$e->getMessage());
		return false;
	}
}

function is_valid_uuid(string $v): bool {
	return (bool)\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$v);
}

/** 未読通知数 */
function getUnreadNotificationCount(string $userId): int {
	try {
		ensureNotificationsTable();
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user = ? AND read_at IS NULL");
		$stmt->execute([$userId]);
		return (int)$stmt->fetchColumn();
	} catch(\Throwable $e) {
		return 0;
	}
}

/** 通知一覧（新しい順） */
function getNotifications(string $userId,int $limit = 50): array {
	try {
		ensureNotificationsTable();
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("SELECT id, type, title, body, link, read_at, created_at FROM notifications WHERE user = ? ORDER BY created_at DESC, id DESC LIMIT ".\max(1,\min((int)$limit,100)));
		$stmt->execute([$userId]);
		return $stmt->fetchAll();
	} catch(\Throwable $e) {
		return [];
	}
}

function markNotificationRead(string $userId,string $id): bool {
	if(!is_valid_uuid($id)) return false;
	try {
		ensureNotificationsTable();
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("UPDATE notifications SET read_at = NOW() WHERE id = ? AND user = ?");
		$stmt->execute([$id,$userId]);
		return true;
	} catch(\Throwable $e) {
		return false;
	}
}

function markAllNotificationsRead(string $userId): bool {
	try {
		ensureNotificationsTable();
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("UPDATE notifications SET read_at = NOW() WHERE user = ? AND read_at IS NULL");
		$stmt->execute([$userId]);
		return true;
	} catch(\Throwable $e) {
		return false;
	}
}

/**
 * 貢献の内訳集計（当日まで過去約1年分の日別件数）
 * 対象: 現地調査（新規/編集）・予備調査（新規/編集）・コメント投稿
 * @return array{total:int, survey:int, check:int, comment:int, days:array<string,int>}
 */
function getContributions(string $userId): array {
	$days = [];
	$total = 0;
	$survey = 0;
	$check = 0;
	$comment = 0;
	try {
		$actDb = \DB::getInstance("highwayradio_act");
		$stmt = $actDb->prepare("SELECT DATE(created_at) AS d, type, COUNT(*) AS c
			FROM point
			WHERE user = ? AND type IN ('survey_1','survey_2','check_1','check_2')
			AND created_at >= NOW() - INTERVAL 1 YEAR
			GROUP BY d, type");
		$stmt->execute([$userId]);
		foreach($stmt->fetchAll() as $row) {
			$d = (string)$row["d"];
			$c = (int)$row["c"];
			$days[$d] = ($days[$d] ?? 0) + $c;
			$total += $c;
			if(\str_starts_with((string)$row["type"],"survey_")) {
				$survey += $c;
			} else {
				$check += $c;
			}
		}
	} catch(\Throwable $e) {}

	try {
		$comDb = \DB::getInstance("highwayradio_comment");
		$stmt = $comDb->prepare("SELECT DATE(updated_at) AS d, COUNT(*) AS c FROM comment
			WHERE user = ? AND updated_at >= NOW() - INTERVAL 1 YEAR GROUP BY d");
		$stmt->execute([$userId]);
		foreach($stmt->fetchAll() as $row) {
			$d = (string)$row["d"];
			$c = (int)$row["c"];
			$days[$d] = ($days[$d] ?? 0) + $c;
			$total += $c;
			$comment += $c;
		}
	} catch(\Throwable $e) {}

	return ["total" => $total,"survey" => $survey,"check" => $check,"comment" => $comment,"days" => $days];
}

/** GitHub風の緑のグラフHTMLを生成する */
function contributionGraphHtml(array $contrib): string {
	$days = $contrib["days"];
	$end = new \DateTime("today");
	$start = (clone $end)->modify("-370 days");
	$start->modify("last sunday");
	$cells = [];
	$week = [];
	$d = clone $start;
	while($d <= $end) {
		$key = $d->format("Y-m-d");
		$c = $days[$key] ?? 0;
		$level = $c === 0 ? 0 : ($c === 1 ? 1 : ($c <= 3 ? 2 : ($c <= 6 ? 3 : 4)));
		$week[] = ["date" => $key,"level" => $level,"count" => $c];
		if((int)$d->format("w") === 6) {
			$cells[] = $week;
			$week = [];
		}
		$d->modify("+1 day");
	}
	if(!empty($week)) $cells[] = $week;

	$colors = ["#ebedf0","#9be9a8","#40c463","#30a14e","#216e39"];
	$monthCols = [];
	$prevMonth = "";
	foreach($cells as $i => $w) {
		if(empty($w)) continue;
		$m = \date("Y-m",\strtotime($w[0]["date"]));
		if($m !== $prevMonth) {
			$monthCols[$i] = (int)\date("n",\strtotime($w[0]["date"]));
			$prevMonth = $m;
		}
	}
	$monthLabels = "";
	foreach($monthCols as $i => $m) {
		$monthLabels .= '<span style="grid-column: '.($i + 1).'">'.\date("M",\mktime(0,0,0,$m,1)).'</span>';
	}

	$grid = "";
	$rowIdx = 0;
	for($row = 0;$row < 7;$row++) {
		$grid .= '<div class="contrib-row">';
		foreach($cells as $week) {
			$cell = $week[$row] ?? null;
			if($cell) {
				$tip = (new \DateTime($cell["date"]))->format("Y年n月j日").": ".$cell["count"]."件";
				$grid .= '<div class="contrib-cell'.($row === 0 ? " tip-left" : ($row === 6 ? " tip-right" : "")).'" style="background:'.$colors[$cell["level"]].'" data-tip="'.$tip.'"></div>';
			} else {
				$grid .= '<div class="contrib-cell empty"></div>';
			}
		}
		$grid .= '</div>';
	}

	return '
	<div class="contrib-graph">
		<div class="contrib-months">'.$monthLabels.'</div>
		<div class="contrib-body">
			<div class="contrib-weekdays"><span>月</span><span>水</span><span>金</span></div>
			<div class="contrib-grid">'.$grid.'</div>
		</div>
	</div>';
}

/**
 * 週次のポイント達成通知（7日ぶり以上で、その間にポイントが増えていたら1回だけ通知）
 * 呼び出し元: accountInfo()（ログイン中のページ表示時）
 */
function maybeCreateWeeklyPointNotice(string $userId): void {
	$file = \HWR_ROOT."/data/account/{$userId}/point_weekly_notice.json";
	$now = \time();
	$data = \file_exists($file) ? \json_decode((string)@\file_get_contents($file),true) : null;
	$lastAt = \is_array($data) ? (int)($data["t"] ?? 0) : 0;
	$lastPt = \is_array($data) ? (int)($data["pt"] ?? 0) : 0;
	if($now - $lastAt < 7 * 86400) return;

	try {
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("SELECT point FROM users WHERE id = ?");
		$stmt->execute([$userId]);
		$cur = (int)$stmt->fetchColumn();
		// 初回（ベースライン未記録）は通知せず、基準ポイントを保存するだけにする
		if($data === null) {
			@\file_put_contents($file,\json_encode(["t" => $now,"pt" => $cur]),LOCK_EX);
			return;
		}
		if($cur > $lastPt) {
			$gain = $cur - $lastPt;
			createNotification($userId,"point","ポイントを獲得しました！","この期間の貢献で +{$gain}pt 獲得しました（現在 {$cur}pt）。","/account/point");
		}
	} catch(\Throwable $e) {
		\error_log("maybeCreateWeeklyPointNotice: ".$e->getMessage());
	}
	@\file_put_contents($file,\json_encode(["t" => $now,"pt" => $cur ?? 0]),LOCK_EX);
}

const SUDO_TTL = 900;

/** sudo が有効かどうか（スコープ単位・既定15分） */
function sudoValid(string $scope,int $ttl = SUDO_TTL): bool {
	if(empty($_SESSION["act"])) return false;
	$at = (int)($_SESSION["sudo"][$scope] ?? 0);
	return $at > 0 && (\time() - $at) < $ttl;
}

/** sudo を付与する（保存のたびに呼ぶと有効時間が延長される） */
function sudoGrant(string $scope): void {
	if(!\is_array($_SESSION["sudo"] ?? null)) $_SESSION["sudo"] = [];
	$_SESSION["sudo"][$scope] = \time();
	$_SESSION["sudo_attempts"] = 0;
	unset($_SESSION["sudo_locked_until"]);
}

/** sudo を破棄する（ログイン・ログアウト・パスワード変更時など） */
function sudoClear(?string $scope = null): void {
	if($scope === null) {
		unset($_SESSION["sudo"]);
	} else {
		unset($_SESSION["sudo"][$scope]);
	}
	unset($_SESSION["sudo_attempts"],$_SESSION["sudo_locked_until"]);
}

/** sudo 後に戻すパスを取り出す（サイト内パスのみ許可） */
function sudoReturnPath(): string {
	$path = (string)($_SESSION["sudo_return"] ?? "");
	unset($_SESSION["sudo_return"]);
	if($path === "" || $path[0] !== "/" || \str_starts_with($path,"//") || \str_contains($path,"\\")) {
		return BASE."/account";
	}
	return $path;
}

/** ページ用: sudo が無ければ戻り先を保存して /account/challenge へ飛ばす */
function requireSudoForPage(string $scope,string $returnTo = ""): void {
	if(sudoValid($scope)) return;
	$_SESSION["sudo_return"] = $returnTo !== "" ? $returnTo : (string)($_SERVER["REQUEST_URI"] ?? "");
	\header("Location: ".BASE."/account/challenge");
	exit;
}

/** API用: sudo が無ければ JSON で code -10 を返して終了する */
function requireSudoForApi(string $scope): void {
	if(sudoValid($scope)) return;
	\http_response_code(403);
	\echoJson(["status" => false,"code" => -10,"challenge" => BASE."/account/challenge"]);
	exit;
}

/**
 * 再認証（パスワード＋TOTP）の検証
 * @return int 0=成功 / 1=パスワード誤り / 2=TOTPコード誤り / 4=コード未入力
 */
function verifyChallengeCredentials(array $user,string $password,string $code): int {
	if(!\password_verify($password,(string)($user["password"] ?? ""))) return 1;
	$secret = \trim((string)($user["totp_secret"] ?? ""));
	if($secret !== "") {
		if($code === "") return 4;
		try {
			$totp = \OTPHP\TOTP::create($secret);
			if(!$totp->verify($code,null,15)) return 2;
		} catch(\Throwable $e) {
			\error_log("challenge totp error: ".$e->getMessage());
			return 2;
		}
	}
	return 0;
}
