<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/** WebAuthn の RP ID（ホスト名）。dev の localhost / 本番ドメインで一致させる。 */
function webauthnRpId(): string {
	$host = (string) ($_SERVER["HTTP_HOST"] ?? $_SERVER["SERVER_NAME"] ?? "localhost");
	$host = \trim(\explode(":", $host, 2)[0]);
	return \strtolower($host);
}

use lbuchs\WebAuthn\WebAuthn;

class Authn {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		
		$type = $_GET["type"] ?? "";
		$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
		$pdo = \DB::getInstance("highwayradio_act");
		$rpHost = \strtolower(\trim(\explode(":", (string) ($_SERVER["HTTP_HOST"] ?? $_SERVER["SERVER_NAME"] ?? "localhost"), 2)[0]));
		$webAuthn = new WebAuthn("HighwayRadio",$rpHost,null,true);
		
		switch($type) {
			case "createArgs": {
				$user = accountInfo();
				if(!$user) {
					\http_response_code(401);
					echoJson(["status" => false,"code" => -1]);
					exit;
				}
				
				$createArgs = $webAuthn->getCreateArgs($user["id"],$user["user_id"],$user["name"],30);
				$_SESSION["authn_challenge"] = $webAuthn->getChallenge()->getBinaryString();
				
				echoJson($createArgs);
				break;
			}
			case "getArgs": {
				$user = accountInfo();
				$ids = [];
				if($user) {
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("SELECT credential_id FROM authn WHERE user = ?");
					$stmt->execute([$user["id"]]);
					$ids = \array_column($stmt->fetchAll(),"credential_id");
					$ids = \array_map("base64url_decode",$ids);
				}

				$getArgs = $webAuthn->getGetArgs($ids);
				$_SESSION["authn_challenge"] = $webAuthn->getChallenge()->getBinaryString();
				
				echoJson($getArgs);
				break;
			}
			case "processCreate": {
				$user = accountInfo();
				if(!$user) {
					http_response_code(401);
					echoJson(["status" => false,"code" => -1]);
					exit;
				}
				
				$challenge = $_SESSION["authn_challenge"] ?? "";
				
				try {
					$clientData = $webAuthn->processCreate(\base64url_decode($_INPUT["clientDataJSON"]),\base64url_decode($_INPUT["attestationObject"]),$challenge);
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("INSERT INTO authn (id, name, user, public_key, credential_id, counter) VALUES (?, ?, ?, ?, ?, 0)");
					$uuid = uuidv7();
					// 名称は表示時にJS側でエスケープするため、DBには生値を保存する（edit との整合）
					$stmt->execute([$uuid,(string)($_INPUT["name"] ?? ""),$user["id"],$clientData->credentialPublicKey,\base64url_encode($clientData->credentialId)]);
					
					echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".date("Y/m/d H:i:s"));
					echoJson(["status" => false,"code" => 1,"err" => $code]);
				} finally {
					unset($_SESSION["authn_challenge"]);
				}
				break;
			}
			case "processGet": {
				$challenge = $_SESSION["authn_challenge"] ?? "";
				
				try {
					$credentialId = (string) ($_INPUT["id"] ?? "");
					if ($credentialId === "") {
						\http_response_code(400);
						echoJson(["status" => false,"code" => 2]);
						exit;
					}
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("SELECT * FROM authn WHERE credential_id = ?");
					$stmt->execute([$credentialId]);
					$credential = $stmt->fetch();
					if(!$credential) {
						\http_response_code(400);
						echoJson(["status" => false,"code" => 2]);
						exit;
					}
					
					$clientData = $webAuthn->processGet(\base64url_decode($_INPUT["clientDataJSON"]),\base64url_decode($_INPUT["authenticatorData"]),\base64url_decode($_INPUT["signature"]),$credential["public_key"],$challenge,$credential["counter"]);
					$counter = $webAuthn->getSignatureCounter();
					$stmt = $pdo->prepare("UPDATE authn SET counter = ?, last_used_at = NOW() WHERE id = ?");
					$stmt->execute([$counter,$credential["id"]]);

					$stmt = $pdo->prepare("SELECT id, status FROM users WHERE id = ?");
					$stmt->execute([$credential["user"]]);
					$loginUser = $stmt->fetch();
					if(!$loginUser || (int)$loginUser["status"] === -4) {
						\http_response_code(400);
						echoJson(["status" => false,"code" => 3]);
						exit;
					}

					// 不審ログイン検知（saveLoginIp より前に判定する）
					$suspicious = \isSuspiciousLogin($credential["user"]);
					if($suspicious) {
						\suspendSuspiciousLogin($credential["user"]);
						\saveLoginIp($credential["user"]);
						\http_response_code(400);
						echoJson(["status" => false,"code" => 3]);
						exit;
					}

					$_SESSION["act"] = $credential["user"];
					$_SESSION["totp_verified"] = true;
					\sudoClear();
					\session_regenerate_id(true);
					unset($_SESSION["ban"]);
					$pdo->prepare("UPDATE users SET login_attempts = 0, login_attempts_at = NULL, last_login = NOW(), updated_at = updated_at WHERE id = ?")->execute([$credential["user"]]);

					saveLoginIp($credential["user"]);
					echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".date("Y/m/d H:i:s"));
					echoJson(["status" => false,"code" => 1,"err" => $code]);
				} finally {
					unset($_SESSION["authn_challenge"]);
				}
				break;
			}
			case "list": {
				$user = accountInfo();
				if(!$user) {
					\http_response_code(401);
					echoJson(["status" => false,"code" => -1]);
					exit;
				}

				try {
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("SELECT id, name, counter, last_used_at FROM authn WHERE user = ?");
					$stmt->execute([$user["id"]]);
					$fetch = $stmt->fetchAll();

					echoJson(["status" => true,"code" => 0,"data" => $fetch]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".date("Y/m/d H:i:s"));
					echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			case "edit": {
				$user = accountInfo();
				if(!$user) {
					\http_response_code(401);
					echoJson(["status" => false,"code" => -1]);
					exit;
				}
				
				$id = $_INPUT["id"] ?? "";
				$name = trim($_INPUT["name"] ?? "");
				
				if(empty($id) || empty($name)) {
					echoJson(["status" => false,"code" => 1]);
					break;
				}
				
				$pdo = \DB::getInstance("highwayradio_act");
				$stmt = $pdo->prepare("SELECT id FROM authn WHERE id = ? AND user = ?");
				$stmt->execute([$id,$user["id"]]);
				if(!$stmt->fetch()) {
					echoJson(["status" => false,"code" => 2]);
					break;
				}
				
				$stmt = $pdo->prepare("UPDATE authn SET name = ? WHERE id = ?");
				$stmt->execute([$name, $id]);
				
				echoJson(["status" => true,"code" => 0]);
				break;
			}
			case "remove": {
				$user = accountInfo();
				if(!$user) {
					\http_response_code(401);
					echoJson(["status" => false,"code" => -1]);
					exit;
				}
				
				try {
					$pdo = \DB::getInstance("highwayradio_act");
					$stmt = $pdo->prepare("DELETE FROM authn WHERE user = ? AND id = ?");
					$stmt->execute([$user["id"],$_INPUT["id"]]);
					
					if($stmt->rowCount() === 0) {
						\http_response_code(404);
						echoJson(["status" => false,"code" => 2]);
						break;
					}
					
					echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\http_response_code(400);
					$err = $e->getMessage();
					$code = errCode($err);
					\error_log("Site error: {$err} [{$code}] - ".date("Y/m/d H:i:s"));
					echoJson(["status" => false,"code" => 1,"err" => $code]);
				}
				break;
			}
			default: {
				\http_response_code(400);
				echoJson(["status" => false,"code" => -1]);
			}
		}
		exit;
	}
}