<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Repository\ProfileLinkRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\ErrCode;
use App\Support\Input;
use App\Support\ProfileLinkVerifier;
use App\Support\Turnstile;
use Throwable;

/**
 * POST /api/act/edit（V1 Router\Api\Act\Edit 相当。プロフィール編集）。
 */
final class EditController
{
	use ApiAuth;

	#[Route('/api/act/edit', name: 'api.act.edit', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$id = Auth::id();
		if ($id === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$name = Input::str($input['name'] ?? null);
		$email = Input::str($input['email'] ?? null);
		// 自己紹介は DB のカラム長を超えると保存時に例外になるため、サーバー側でも上限を設ける
		// （V1 の UI 上限に合わせて 2000 文字で切り詰める）。
		$desc = is_string($input['desc'] ?? null) ? mb_substr(trim((string) $input['desc']), 0, 2000) : '';
		$location = Input::str($input['location'] ?? null);
		$pass0 = Input::str($input['pass0'] ?? null);
		$pass1 = Input::str($input['pass1'] ?? null);
		$pass2 = Input::str($input['pass2'] ?? null);
		$token = Input::str($input['cf-turnstile-response'] ?? null);

		if ($name === '' || $email === '') {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		if (mb_strlen($name) > 30) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if (strlen($email) > 60) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match("/[+#!$%&'*\/=?^\x60{|}~]/", $email) === 1) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}
		if (mb_strlen($location) > 50) {
			return Response::json(['status' => false, 'code' => 8], 400);
		}

		$valid = Turnstile::verify($token);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 7, 'error' => $valid[1]], 400);
		}

		// プロフィールリンク（最大5件）。キーが無い場合はリンクを変更しない（旧クライアント互換）。
		// 本体の更新より前に検証し、不正なら何も更新しない。
		$links = null;
		if (array_key_exists('links', $input)) {
			if (!is_array($input['links'])) {
				return Response::json(['status' => false, 'code' => 1], 400);
			}
			$normalized = ProfileLinkRepository::normalizeLinks($input['links']);
			if ($normalized['code'] === 10) {
				return Response::json(['status' => false, 'code' => 10, 'message' => 'links_too_many'], 400);
			}
			if ($normalized['code'] !== 0) {
				return Response::json(['status' => false, 'code' => 11], 400);
			}
			$links = $normalized['links'];
		}

		$changePassword = $pass0 !== '';
		if ($changePassword && $pass1 !== $pass2) {
			return Response::json(['status' => false, 'code' => 5], 400);
		}

		// メールアドレスの重複チェック（自分自身は除外）
		if (AuthRepository::emailExistsForOther($email, $id)) {
			return Response::json(['status' => false, 'code' => 9], 400);
		}

		$passwordHash = null;
		if ($changePassword) {
			$current = AuthRepository::findUserById($id);
			if ($current === null || !password_verify($pass0, (string) $current['password'])) {
				return Response::json(['status' => false, 'code' => 6], 400);
			}
			$passwordHash = password_hash($pass1, PASSWORD_ARGON2ID, [
				'memory_cost' => 65536,
				'time_cost' => 4,
				'threads' => 3,
			]);
		}

		try {
			AuthRepository::updateProfile($id, $name, $email, $desc, $location !== '' ? $location : null, $passwordHash);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			$code = ErrCode::of($message);
			error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
			return Response::json(['status' => false, 'code' => 99, 'err' => $code], 400);
		}

		// リンクは全置換（プロフィール本体の更新後に保存する）
		$linkVerify = null;
		if ($links !== null) {
			if (!ProfileLinkRepository::replaceForUser($id, $links)) {
				error_log('Site error: profile link update failed - ' . $id . ' - ' . date('Y/m/d H:i:s'));
				return Response::json(['status' => false, 'code' => 99], 400);
			}
			// プロフィールリンクの本人確認（rel="me"）を更新する。
			// 保存済みキャッシュが新しい URL は再取得しないため、通常の保存は待たされない。
			// 本人確認の失敗でプロフィール保存自体を失敗させない。
			$linkVerify = [];
			try {
				$user = Auth::user();
				$externalId = is_array($user) ? (string) ($user['user_id'] ?? '') : '';
				$statuses = $externalId !== ''
					? ProfileLinkVerifier::refresh($id, ProfileLinkVerifier::profileUrl($externalId), $links)
					: [];
				foreach ($links as $link) {
					$url = (string) $link['url'];
					$linkVerify[] = [
						'url' => $url,
						'verified' => $statuses[ProfileLinkVerifier::urlHash($url)] ?? false,
					];
				}
			} catch (Throwable $e) {
				error_log('ProfileLinkVerifier error: ' . $e->getMessage());
				$linkVerify = [];
			}
		}

		// パスワード変更後は再認証（sudo）をやり直させる
		Auth::sudoClear();
		$payload = ['status' => true, 'code' => 0];
		if ($linkVerify !== null) {
			$payload['links'] = $linkVerify;
		}
		return Response::json($payload);
	}
}
