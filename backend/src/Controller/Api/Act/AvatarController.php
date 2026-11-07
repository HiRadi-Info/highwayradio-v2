<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\AccountFiles;
use App\Support\Auth;
use App\Support\Image;
use App\Support\Input;
use App\Support\Turnstile;

/**
 * /api/act/avatar（V1 Router\Api\Act\Avatar 相当。アバターの設定）。
 *
 * GET    : 現在の設定を返す
 * POST   : multipart（avatar ファイルあり）で画像をアップロード、または JSON で種類だけ切り替え
 * DELETE : アップロードした画像と設定を消して、既定（Gravatar の自動判定）に戻す
 *
 * 画像は data/account/{id}/avatar.avif に保存し、配信は /api/act/img が行う。
 */
final class AvatarController
{
	use ApiAuth;

	/** 受け付ける画像の最大サイズ（変換前） */
	private const MAX_SIZE = 5 * 1024 * 1024;
	/** 1日に変換できる回数（Turnstile があっても連打で CPU を使われないように） */
	private const DAILY_LIMIT = 30;
	private const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

	#[Route('/api/act/avatar', name: 'api.act.avatar', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -2], 401);
		}

		return Response::json(['status' => true, 'code' => 0, 'data' => self::state($user)]);
	}

	#[Route('/api/act/avatar', name: 'api.act.avatar.update', methods: ['POST'])]
	public function update(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -2], 401);
		}

		$isUpload = !empty($_FILES['avatar']['name']);
		$input = $isUpload ? $_POST : Input::jsonArray();
		$source = trim((string) ($input['source'] ?? ($isUpload ? 'upload' : '')));
		$token = trim((string) ($input['cf-turnstile-response'] ?? ''));

		if (!in_array($source, ['upload', 'gravatar'], true)) {
			return Response::json(['status' => false, 'code' => 1], 400);
		}
		$valid = Turnstile::verify($token);
		if ($valid[0] !== true) {
			return Response::json(['status' => false, 'code' => 7, 'error' => $valid[1]], 400);
		}

		$id = (string) $user['id'];
		if ($source === 'gravatar') {
			self::writeSource($id, 'gravatar');
			return Response::json(['status' => true, 'code' => 0, 'data' => self::state($user)]);
		}

		if ($isUpload) {
			return $this->store($user, $id);
		}

		// ファイル無しでアップロードを選ぶ = 以前アップロードした画像に戻す
		if (!is_file(AccountFiles::avatarFile($id))) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		self::writeSource($id, 'upload');

		return Response::json(['status' => true, 'code' => 0, 'data' => self::state($user)]);
	}

	#[Route('/api/act/avatar', name: 'api.act.avatar.delete', methods: ['DELETE'])]
	public function delete(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -2], 401);
		}

		$id = (string) $user['id'];
		foreach ([AccountFiles::avatarFile($id), AccountFiles::dir($id) . '/avatar_source'] as $path) {
			if (is_file($path)) {
				@unlink($path);
			}
		}

		return Response::json(['status' => true, 'code' => 0, 'data' => self::state($user)]);
	}

	/**
	 * 現在のアバター設定。
	 *
	 * @param array<string,mixed> $user
	 * @return array<string,mixed>
	 */
	private static function state(array $user): array
	{
		$id = (string) $user['id'];
		$hasUpload = is_file(AccountFiles::avatarFile($id));
		$source = AccountFiles::avatarSource($id);
		// アップロードを選んでいるのに画像が無い場合は Gravatar 扱いに戻す
		if ($source === 'upload' && !$hasUpload) {
			$source = 'gravatar';
		}

		return [
			'source' => $source,
			'has_upload' => $hasUpload,
			'version' => AccountFiles::avatarVersion($id),
			'img' => AccountFiles::avatarUrl($id, (string) $user['user_id']),
			'max_size' => self::MAX_SIZE,
		];
	}

	/**
	 * アップロードされた画像を検証して保存する。
	 *
	 * @param array<string,mixed> $user
	 */
	private function store(array $user, string $id): Response
	{
		$file = $_FILES['avatar'] ?? [];
		if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}
		if ((int) ($file['size'] ?? 0) > self::MAX_SIZE) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}
		$type = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) ($file['tmp_name'] ?? ''));
		if (!in_array($type, self::ALLOWED_TYPES, true)) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}
		if (!self::withinDailyLimit($id)) {
			return Response::json(['status' => false, 'code' => 5], 429);
		}

		$data = Image::avatarToAvif((string) ($file['tmp_name'] ?? ''));
		if ($data === false) {
			return Response::json(['status' => false, 'code' => 6], 400);
		}

		$dir = AccountFiles::dir($id);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return Response::json(['status' => false, 'code' => 99], 500);
		}
		if (file_put_contents(AccountFiles::avatarFile($id), $data, LOCK_EX) === false) {
			return Response::json(['status' => false, 'code' => 99], 500);
		}
		self::writeSource($id, 'upload');

		return Response::json(['status' => true, 'code' => 0, 'data' => self::state($user)]);
	}

	private static function writeSource(string $id, string $source): void
	{
		$dir = AccountFiles::dir($id);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}
		file_put_contents($dir . '/avatar_source', $source, LOCK_EX);
	}

	/**
	 * 1日の変換回数を数える（超えていたら false）。
	 */
	private static function withinDailyLimit(string $id): bool
	{
		$path = AccountFiles::dir($id) . '/avatar_upload.json';
		$today = date('Ymd');
		$data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
		$count = (is_array($data) && ($data['date'] ?? '') === $today) ? (int) ($data['count'] ?? 0) : 0;
		if ($count >= self::DAILY_LIMIT) {
			return false;
		}

		$dir = dirname($path);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}
		file_put_contents($path, json_encode(['date' => $today, 'count' => $count + 1]), LOCK_EX);
		return true;
	}
}
