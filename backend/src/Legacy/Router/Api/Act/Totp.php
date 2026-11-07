<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

use OTPHP\TOTP as OTP;
use ParagonIE\ConstantTime\Base32;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\GifWriter;
use Endroid\QrCode\Writer\WebPWriter;
use Endroid\QrCode\Writer\PdfWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;

class Totp {
	public static function handle(string $base,...$params):void {
		$type = $_GET["type"] ?? "";
		// verify は TOTP 未認証（totp_verified === false）の状態から呼ばれるため、
		// accountCheck() の TOTP チェックによる 302 リダイレクトを回避する
		if($type === "verify") {
			if(!\accountCheck(false)) {
				\http_response_code(401);
				\header("Content-Type: application/json");
				\echoJson(["status" => false,"code" => -1]);
				exit;
			}
		} else {
			if(!\accountCheck()) {
				\http_response_code(401);
				\header("Content-Type: application/json");
				\echoJson(["status" => false,"code" => -1]);
				exit;
			}
		}
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$user = \accountInfo(true);
		if(!$user) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		switch($type) {
			case "create": {
				try {
					$pdo = \DB::getInstance("highwayradio_act");
					$totp = OTP::create(Base32::encodeUpper(\random_bytes(20)));
					$secret = $totp->getSecret();
					$pdo->prepare("UPDATE users SET totp_secret = ? WHERE id = ?")->execute([$secret,$user["id"]]);
					\echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = \errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
					\echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			case "show": {
				if(!$user["totp_secret"] || empty(\trim($user["totp_secret"]))) {
					\header("Content-Type: image/svg+xml");
					echo <<<XML
					<?xml version="1.0"?>
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240" width="512" height="512">
						<rect width="240" height="240" fill="#f3f4f6" rx="8"/>
						<rect x="20" y="20" width="200" height="200" fill="#e5e7eb" rx="4" stroke="#d1d5db" stroke-width="2" stroke-dasharray="8,4"/>
						<text x="120" y="110" text-anchor="middle" font-family="sans-serif" font-size="14" fill="#828791">QRコードが</text>
						<text x="120" y="130" text-anchor="middle" font-family="sans-serif" font-size="14" fill="#828791">ありません</text>
						<text x="120" y="160" text-anchor="middle" font-family="sans-serif" font-size="12" fill="#a5a9af">「作成」ボタンから</text>
						<text x="120" y="176" text-anchor="middle" font-family="sans-serif" font-size="12" fill="#a5a9af">設定してください</text>
					</svg>
					XML;
					break;
				}
				try {
					$imgType = $_GET["img"] ?? null;
					$mimeType = match($imgType) {
						"png" => "image/png",
						"gif" => "image/gif",
						"webp" => "image/webp",
						"pdf" => "application/pdf",
						default => "image/svg+xml"
					};
					$writer = match($imgType) {
						"png" => new PngWriter(),
						"gif" => new GifWriter(),
						"webp" => new WebPWriter(),
						"pdf" => new PdfWriter(),
						default => new SvgWriter()
					};
					$totp = OTP::create($user["totp_secret"]);
					$totp->setLabel($user["user_id"]);
					$totp->setIssuer("ハイウェイラジオ 情報まとめ");
					$qrcodeUrl = $totp->getProvisioningUri();
					$qrCode = new Builder(
						writer: $writer,
						data: $qrcodeUrl,
						encoding: new Encoding("UTF-8"),
						errorCorrectionLevel: ErrorCorrectionLevel::Low,
						size: 512,
						margin: 10
					);
					$result = $qrCode->build();
					$string = $result->getString();
					\header("Content-Type: {$mimeType}");
					\header("Content-Length: ".\strlen($string));
					echo $string;
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = \errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
					\echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			case "verify": {
				if(!$user["totp_secret"]) {
					\echoJson(["status" => false,"code" => 2]);
					break;
				}
				// ブルートフォース対策: 5回失敗で5分ロック（セッション単位）
				$now = \time();
				$lockedUntil = \intval($_SESSION["totp_locked_until"] ?? 0);
				if($lockedUntil > $now) {
					\echoJson(["status" => false,"code" => 3,"lockedUntil" => \date("Y-m-d H:i:s",$lockedUntil)]);
					break;
				}
				$totp = OTP::create($user["totp_secret"]);
				// サーバーとクライアントの時刻ずれを許容（±15秒 / 30秒周期の半分）
				// ※ クライアント時刻は信頼せず、サーバー時刻基準 + 前後ステップの照合で対応
				if(is_string($_INPUT["code"] ?? null) && $totp->verify($_INPUT["code"], null, 15)) {
					$_SESSION["totp_verified"] = true;
					$_SESSION["totp_attempts"] = 0;
					unset($_SESSION["totp_locked_until"]);
					\echoJson(["status" => true,"code" => 0]);
				} else {
					$attempts = \intval($_SESSION["totp_attempts"] ?? 0) + 1;
					if($attempts >= 5) {
						$_SESSION["totp_attempts"] = 0;
						$_SESSION["totp_locked_until"] = $now + 300;
						\echoJson(["status" => false,"code" => 3]);
					} else {
						$_SESSION["totp_attempts"] = $attempts;
						\echoJson(["status" => false,"code" => 1]);
					}
				}
				break;
			}
			case "remove": {
				try {
					if(\file_exists(\HWR_ROOT . "/data/account/".$user["id"]."/basic_auth")) {
						\echoJson(["status" => false,"code" => 2]);
						exit;
					}
					$pdo = \DB::getInstance("highwayradio_act");
					$pdo->prepare("UPDATE users SET totp_secret = NULL WHERE id = ?")->execute([$user["id"]]);
					\echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = \errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".\date("Y/m/d H:i:s"));
					\echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			default: {
				\http_response_code(400);
				\echoJson(["status" => false,"code" => -1]);
			}
		}
		exit;
	}
}