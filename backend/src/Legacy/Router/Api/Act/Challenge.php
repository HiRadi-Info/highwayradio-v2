<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

use lbuchs\WebAuthn\WebAuthn;

/**
 * 本人確認（sudo）用の再認証API
 * - POST /api/act/challenge                パスワード（＋TOTP）で認証
 * - GET  /api/act/challenge?type=getArgs   パスキー認証の開始（Turnstile必須）
 * - POST /api/act/challenge?type=processGet パスキー認証の検証
 */
class Challenge {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 再認証そのものなので TOTP ゲート（accountCheckの302）は通さない
		if(!\accountCheck(false)) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$user = \accountInfo(true);
		if(!$user) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -1]);
			exit;
		}
		$type = $_GET["type"] ?? "password";
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$now = \time();
		$lockedUntil = (int)($_SESSION["sudo_locked_until"] ?? 0);
		if($lockedUntil > $now) {
			\echoJson(["status" => false,"code" => 3,"lockedUntil" => \date("Y-m-d H:i:s",$lockedUntil)]);
			exit;
		}

		switch($type) {
			case "password": {
				$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);
				if(!\Router\Api\Turnstile::validate($token)[0]) {
					\echoJson(["status" => false,"code" => 5]);
					break;
				}
				$password = (string)($_INPUT["password"] ?? "");
				$code = (string)\preg_replace('/\D/','',(string)($_INPUT["code"] ?? ""));
				if($password === "") {
					\echoJson(["status" => false,"code" => 1]);
					break;
				}
				$result = \verifyChallengeCredentials($user,$password,$code);
				if($result === 0) {
					self::grantSudo($user);
					\echoJson(["status" => true,"code" => 0,"redirect" => \sudoReturnPath()]);
					break;
				}
				self::countFailure();
				\echoJson(["status" => false,"code" => $result]);
				break;
			}
			case "getArgs": {
				// パスキーを出す前に Turnstile を検証する
				$token = \inputStr($_INPUT["cf-turnstile-response"] ?? null);
				if($token === "") $token = \inputStr($_GET["cf-turnstile-response"] ?? null);
				if(!\Router\Api\Turnstile::validate($token)[0]) {
					\echoJson(["status" => false,"code" => 5]);
					break;
				}
				try {
					$webAuthn = new WebAuthn("HighwayRadio",$_SERVER["SERVER_NAME"],null,true);
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("SELECT credential_id FROM authn WHERE user = ?");
					$stmt->execute([$user["id"]]);
					$ids = \array_map("base64url_decode",\array_column($stmt->fetchAll(),"credential_id"));
					if(empty($ids)) {
						\echoJson(["status" => false,"code" => 2]);
						break;
					}
					$getArgs = $webAuthn->getGetArgs($ids);
					$_SESSION["authn_challenge"] = $webAuthn->getChallenge()->getBinaryString();
					// getGetArgs() は stdClass を返すため、配列と結合して status を付ける
					\echoJson(\array_merge(["status" => true,"code" => 0],(array)$getArgs));
				} catch(\Throwable $e) {
					\http_response_code(400);
					$code = \errCode($e->getMessage());
					\error_log("Challenge getArgs error: ".$e->getMessage()." [{$code}]");
					\echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			case "processGet": {
				$challenge = $_SESSION["authn_challenge"] ?? "";
				if($challenge === "") {
					\echoJson(["status" => false,"code" => 2]);
					break;
				}
				try {
					$webAuthn = new WebAuthn("HighwayRadio",$_SERVER["SERVER_NAME"],null,true);
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("SELECT * FROM authn WHERE credential_id = ?");
					$stmt->execute([(string)($_INPUT["id"] ?? "")]);
					$credential = $stmt->fetch();
					// ログイン中の本人のパスキーのみ許可する
					if(!$credential || (string)$credential["user"] !== (string)$user["id"]) {
						self::countFailure();
						\echoJson(["status" => false,"code" => 2]);
						break;
					}
					$webAuthn->processGet(
						\base64url_decode($_INPUT["clientDataJSON"]),
						\base64url_decode($_INPUT["authenticatorData"]),
						\base64url_decode($_INPUT["signature"]),
						$credential["public_key"],
						$challenge,
						$credential["counter"]
					);
					$counter = $webAuthn->getSignatureCounter();
					$pdo->prepare("UPDATE authn SET counter = ?, last_used_at = NOW() WHERE id = ?")->execute([$counter,$credential["id"]]);
					self::grantSudo($user);
					\echoJson(["status" => true,"code" => 0,"redirect" => \sudoReturnPath()]);
				} catch(\Throwable $e) {
					self::countFailure();
					\http_response_code(400);
					$code = \errCode($e->getMessage());
					\error_log("Challenge processGet error: ".$e->getMessage()." [{$code}]");
					\echoJson(["status" => false,"code" => 1,"err" => $code]);
				} finally {
					unset($_SESSION["authn_challenge"]);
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

	/** 認証成功: sudo を発行する */
	private static function grantSudo(array $user): void {
		\sudoGrant("about_edit");
		// 本人確認済みなのでログイン時の二要素ゲートも満たしたことにする
		$_SESSION["totp_verified"] = true;
		\session_regenerate_id(true);
		$ip = $_SERVER["HTTP_CF_CONNECTING_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? "unknown";
		\error_log("challenge success: user={$user["id"]} ip={$ip}");
	}

	/** 失敗回数を数えて、規定回数でロックする */
	private static function countFailure(): void {
		$attempts = (int)($_SESSION["sudo_attempts"] ?? 0) + 1;
		if($attempts >= 5) {
			$_SESSION["sudo_attempts"] = 0;
			$_SESSION["sudo_locked_until"] = \time() + 300;
		} else {
			$_SESSION["sudo_attempts"] = $attempts;
		}
	}
}
