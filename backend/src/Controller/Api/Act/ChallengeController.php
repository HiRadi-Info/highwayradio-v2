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
use App\Support\Turnstile;
use lbuchs\WebAuthn\WebAuthn;
use Throwable;

/**
 * 本人確認（sudo）用の再認証 API（V1 Router\Api\Act\Challenge 相当）。
 * - POST /api/act/challenge                パスワード（＋TOTP）で認証
 * - GET  /api/act/challenge?type=getArgs   パスキー認証の開始（Turnstile 必須）
 * - POST /api/act/challenge?type=processGet パスキー認証の検証
 */
final class ChallengeController
{
	use ApiAuth;

	#[Route('/api/act/challenge', name: 'api.act.challenge', methods: ['GET'])]
	#[Route('/api/act/challenge', name: 'api.act.challenge.verify', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		// 再認証そのものなので TOTP ゲートは通さない
		$guard = self::guard(false);
		if ($guard !== null) {
			return $guard;
		}

		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$type = $request->queryString('type', 'password');
		$input = Input::jsonArray();
		$now = time();
		$lockedUntil = (int) ($_SESSION['sudo_locked_until'] ?? 0);
		if ($lockedUntil > $now) {
			return Response::json(['status' => false, 'code' => 3, 'lockedUntil' => date('Y-m-d H:i:s', $lockedUntil)]);
		}

		switch ($type) {
			case 'password':
				return $this->password($request, $user, $input);

			case 'getArgs':
				return $this->getArgs($request, $user);

			case 'processGet':
				return $this->processGet($input, $user);

			default:
				return Response::json(['status' => false, 'code' => -1], 400);
		}
	}

	/**
	 * @param array<string,mixed> $user
	 * @param array<string,mixed> $input
	 */
	private function password(Request $request, array $user, array $input): Response
	{
		$token = Input::str($input['cf-turnstile-response'] ?? null);
		if (Turnstile::verify($token)[0] !== true) {
			return Response::json(['status' => false, 'code' => 5]);
		}

		$password = is_string($input['password'] ?? null) ? (string) $input['password'] : '';
		$code = (string) preg_replace('/\D/', '', (string) ($input['code'] ?? ''));
		if ($password === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		$result = LoginSecurity::verifyChallengeCredentials($user, $password, $code);
		if ($result === 0) {
			$this->grantSudo($user);
			return Response::json(['status' => true, 'code' => 0, 'redirect' => Auth::sudoReturnPath()]);
		}
		$this->countFailure();
		return Response::json(['status' => false, 'code' => $result]);
	}

	/**
	 * @param array<string,mixed> $user
	 */
	private function getArgs(Request $request, array $user): Response
	{
		// パスキーを出す前に Turnstile を検証する
		$token = Input::str(Input::jsonArray()['cf-turnstile-response'] ?? null);
		if ($token === '') {
			$token = Input::str($request->query('cf-turnstile-response'));
		}
		if (Turnstile::verify($token)[0] !== true) {
			return Response::json(['status' => false, 'code' => 5]);
		}

		try {
			$webAuthn = new WebAuthn('HighwayRadio', $this->rpId(), null, true);
			$ids = array_map(
				static fn (string $id): string => self::base64UrlDecode($id),
				AuthRepository::listCredentialIds((string) $user['id']),
			);
			if ($ids === []) {
				return Response::json(['status' => false, 'code' => 2]);
			}
			$getArgs = $webAuthn->getGetArgs($ids);
			$_SESSION['authn_challenge'] = $webAuthn->getChallenge()->getBinaryString();
			return Response::json(array_merge(['status' => true, 'code' => 0], (array) $getArgs));
		} catch (Throwable $e) {
			$code = ErrCode::of($e->getMessage());
			error_log('Challenge getArgs error: ' . $e->getMessage() . ' [' . $code . ']');
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		}
	}

	/**
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $user
	 */
	private function processGet(array $input, array $user): Response
	{
		$challenge = (string) ($_SESSION['authn_challenge'] ?? '');
		if ($challenge === '') {
			return Response::json(['status' => false, 'code' => 2]);
		}

		try {
			$webAuthn = new WebAuthn('HighwayRadio', $this->rpId(), null, true);
			$credential = AuthRepository::findAuthnByCredentialId((string) ($input['id'] ?? ''));
			// ログイン中の本人のパスキーのみ許可する
			if ($credential === null || (string) $credential['user'] !== (string) $user['id']) {
				$this->countFailure();
				return Response::json(['status' => false, 'code' => 2]);
			}
			$webAuthn->processGet(
				self::base64UrlDecode((string) ($input['clientDataJSON'] ?? '')),
				self::base64UrlDecode((string) ($input['authenticatorData'] ?? '')),
				self::base64UrlDecode((string) ($input['signature'] ?? '')),
				(string) $credential['public_key'],
				$challenge,
				(int) $credential['counter'],
			);
			AuthRepository::updateAuthnCounter((string) $credential['id'], (int) $webAuthn->getSignatureCounter());
			$this->grantSudo($user);
			return Response::json(['status' => true, 'code' => 0, 'redirect' => Auth::sudoReturnPath()]);
		} catch (Throwable $e) {
			$this->countFailure();
			$code = ErrCode::of($e->getMessage());
			error_log('Challenge processGet error: ' . $e->getMessage() . ' [' . $code . ']');
			return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
		} finally {
			unset($_SESSION['authn_challenge']);
		}
	}

	/**
	 * 認証成功: sudo を発行する。
	 *
	 * @param array<string,mixed> $user
	 */
	private function grantSudo(array $user): void
	{
		Auth::sudoGrant('about_edit');
		// 本人確認済みなのでログイン時の二要素ゲートも満たしたことにする
		$_SESSION['totp_verified'] = true;
		session_regenerate_id(true);
		$ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown');
		error_log('challenge success: user=' . $user['id'] . ' ip=' . $ip);
	}

	/** 失敗回数を数えて、規定回数でロックする。 */
	private function countFailure(): void
	{
		$attempts = (int) ($_SESSION['sudo_attempts'] ?? 0) + 1;
		if ($attempts >= 5) {
			$_SESSION['sudo_attempts'] = 0;
			$_SESSION['sudo_locked_until'] = time() + 300;
			return;
		}
		$_SESSION['sudo_attempts'] = $attempts;
	}

	/** WebAuthn の RP ID（HTTP_HOST のホスト名。IP では WebAuthn 仕様上使えない）。 */
	private function rpId(): string
	{
		$host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
		return strtolower(trim(explode(':', $host, 2)[0]));
	}
}
