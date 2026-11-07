<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;
use App\Support\LoginSecurity;
use App\Support\Uuid;
use lbuchs\WebAuthn\WebAuthn;
use Throwable;

/**
 * パスキー（WebAuthn）API（V1 Router\Api\Act\Authn 相当）。
 * ?type=createArgs|getArgs|processCreate|processGet|list|edit|remove で処理を切り替える。
 *
 * V1 と同じくログイン（セッション act）のみ確認し、TOTP 未認証でも動作する。
 */
final class AuthnController
{
	use ApiAuth;

	#[Route('/api/act/authn', name: 'api.act.authn', methods: ['GET'])]
	#[Route('/api/act/authn', name: 'api.act.authn.update', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$type = $request->queryString('type');
		$input = Input::jsonArray();
		$user = Auth::user();

		try {
			switch ($type) {
				case 'createArgs':
					if ($user === null) {
						return Response::json(['status' => false, 'code' => -1], 401);
					}
					$webAuthn = $this->webAuthn();
					$createArgs = $webAuthn->getCreateArgs((string) $user['id'], (string) $user['user_id'], (string) $user['name'], 30);
					$_SESSION['authn_challenge'] = $webAuthn->getChallenge()->getBinaryString();
					return Response::json($createArgs);

				case 'getArgs':
					$ids = [];
					if ($user !== null) {
						$ids = array_map(
							static fn (string $id): string => self::base64UrlDecode($id),
							AuthRepository::listCredentialIds((string) $user['id']),
						);
					}
					$webAuthn = $this->webAuthn();
					$getArgs = $webAuthn->getGetArgs($ids);
					$_SESSION['authn_challenge'] = $webAuthn->getChallenge()->getBinaryString();
					return Response::json($getArgs);

				case 'processCreate':
					if ($user === null) {
						return Response::json(['status' => false, 'code' => -1], 401);
					}
					return $this->processCreate($user, $input);

				case 'processGet':
					return $this->processGet($input);

				case 'list':
					if ($user === null) {
						return Response::json(['status' => false, 'code' => -1], 401);
					}
					return Response::json([
						'status' => true,
						'code' => 0,
						'data' => AuthRepository::listAuthn((string) $user['id']),
					]);

				case 'edit':
					if ($user === null) {
						return Response::json(['status' => false, 'code' => -1], 401);
					}
					$id = (string) ($input['id'] ?? '');
					$name = trim((string) ($input['name'] ?? ''));
					if ($id === '' || $name === '') {
						return Response::json(['status' => false, 'code' => 1]);
					}
					if (!AuthRepository::renameAuthn($id, (string) $user['id'], $name)) {
						return Response::json(['status' => false, 'code' => 2]);
					}
					return Response::json(['status' => true, 'code' => 0]);

				case 'remove':
					if ($user === null) {
						return Response::json(['status' => false, 'code' => -1], 401);
					}
					$count = AuthRepository::deleteAuthn((string) ($input['id'] ?? ''), (string) $user['id']);
					if ($count === 0) {
						return Response::json(['status' => false, 'code' => 2], 404);
					}
					return Response::json(['status' => true, 'code' => 0]);

				default:
					return Response::json(['status' => false, 'code' => -1], 400);
			}
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}
	}

	/**
	 * @param array<string,mixed> $user
	 * @param array<string,mixed> $input
	 */
	private function processCreate(array $user, array $input): Response
	{
		$challenge = (string) ($_SESSION['authn_challenge'] ?? '');
		try {
			$webAuthn = $this->webAuthn();
			$clientData = $webAuthn->processCreate(
				self::base64UrlDecode((string) ($input['clientDataJSON'] ?? '')),
				self::base64UrlDecode((string) ($input['attestationObject'] ?? '')),
				$challenge,
			);
			$uuid = Uuid::v7();
			// 名称は表示時に JS 側でエスケープするため、DB には生値を保存する（V1 と同じ）
			AuthRepository::insertAuthn(
				$uuid,
				(string) ($input['name'] ?? ''),
				(string) $user['id'],
				(string) $clientData->credentialPublicKey,
				self::base64UrlEncode((string) $clientData->credentialId),
			);
			return Response::json(['status' => true, 'code' => 0]);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		} finally {
			unset($_SESSION['authn_challenge']);
		}
	}

	/**
	 * @param array<string,mixed> $input
	 */
	private function processGet(array $input): Response
	{
		$challenge = (string) ($_SESSION['authn_challenge'] ?? '');
		try {
			$credentialId = (string) ($input['id'] ?? '');
			if ($credentialId === '') {
				return Response::json(['status' => false, 'code' => 2], 400);
			}
			$credential = AuthRepository::findAuthnByCredentialId($credentialId);
			if ($credential === null) {
				return Response::json(['status' => false, 'code' => 2], 400);
			}

			$webAuthn = $this->webAuthn();
			$webAuthn->processGet(
				self::base64UrlDecode((string) ($input['clientDataJSON'] ?? '')),
				self::base64UrlDecode((string) ($input['authenticatorData'] ?? '')),
				self::base64UrlDecode((string) ($input['signature'] ?? '')),
				(string) $credential['public_key'],
				$challenge,
				(int) $credential['counter'],
			);
			AuthRepository::updateAuthnCounter((string) $credential['id'], (int) $webAuthn->getSignatureCounter());

			$loginUser = AuthRepository::findUserById((string) $credential['user']);
			if ($loginUser === null || (int) $loginUser['status'] === -4) {
				return Response::json(['status' => false, 'code' => 3], 400);
			}

			// 不審ログイン検知（saveLoginIp より前に判定する）
			if (LoginSecurity::isSuspiciousLogin((string) $credential['user']) !== null) {
				LoginSecurity::suspendSuspiciousLogin((string) $credential['user']);
				LoginSecurity::saveLoginIp((string) $credential['user']);
				return Response::json(['status' => false, 'code' => 3], 400);
			}

			$_SESSION['act'] = $credential['user'];
			$_SESSION['totp_verified'] = true;
			Auth::sudoClear();
			session_regenerate_id(true);
			unset($_SESSION['ban']);
			AuthRepository::recordLogin((string) $credential['user']);
			LoginSecurity::saveLoginIp((string) $credential['user']);

			return Response::json(['status' => true, 'code' => 0]);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		} finally {
			unset($_SESSION['authn_challenge']);
		}
	}

	/**
	 * WebAuthn の RP ID（HTTP_HOST のホスト名。IP では WebAuthn 仕様上使えない）。
	 */
	private function webAuthn(): WebAuthn
	{
		$host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
		$rpId = strtolower(trim(explode(':', $host, 2)[0]));
		return new WebAuthn('HighwayRadio', $rpId, null, true);
	}
}
