<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\UserAvatar;
use App\Support\UserPrivacy;

/**
 * アバター画像（V1 src/router/Api/Act/Img.php 相当・読み取り専用）。
 * - アップロードされた avatar.avif があれば image/avif で返す
 * - 非公開ユーザーは「?」の SVG
 * - Gravatar 登録済みなら gravatar.com へ 302 リダイレクト（V1 準拠・24時間キャッシュ）
 * - それ以外は名前の頭文字＋決定的な背景色の SVG
 */
final class AvatarController
{
	private const SVG_CONTENT_TYPE = 'image/svg+xml; charset=UTF-8';

	#[Route('/api/act/img', name: 'api.act.img', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$userId = trim($request->queryString('id'));
		if ($userId === '') {
			return Response::make('', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
		}

		$user = UserRepository::findByUserId($userId);
		if ($user === null) {
			return Response::make(self::emptySvg(), 200, self::svgHeaders());
		}

		$internalId = (string) $user['id'];
		if (UserPrivacy::isHidden($internalId)) {
			return Response::make(self::hiddenSvg(), 200, self::svgHeaders());
		}

		$avatarFile = content_path('account/' . $internalId . '/avatar.avif');
		$sourceFile = content_path('account/' . $internalId . '/avatar_source');
		$source = is_file($sourceFile) ? trim((string) @file_get_contents($sourceFile)) : 'gravatar';
		if ($source === 'upload' && is_file($avatarFile)) {
			return self::avatarFileResponse($request, $avatarFile);
		}

		// Gravatar に登録があればそちらへリダイレクトする（V1 src/router/Api/Act/Img.php 58-75行相当）。
		$gravatarUrl = self::gravatarUrl((string) ($user['email'] ?? ''));
		if ($gravatarUrl !== null && self::hasGravatar($internalId, $gravatarUrl)) {
			return Response::make('', 302, ['Location' => $gravatarUrl]);
		}

		$name = UserAvatar::displayName((string) ($user['name'] ?? ''));
		$colors = UserAvatar::colors($user);
		return Response::make(
			self::initialSvg($name, $colors['background'], $colors['color']),
			200,
			self::svgHeaders(),
		);
	}

	private static function avatarFileResponse(Request $request, string $avatarFile): Response
	{
		$mtime = (int) filemtime($avatarFile);
		$size = (int) filesize($avatarFile);
		$etag = '"' . md5($mtime . '-' . $size) . '"';
		$headers = [
			'Content-Type' => 'image/avif',
			'Cache-Control' => 'public, max-age=600',
			'ETag' => $etag,
			'Last-Modified' => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
		];
		if ($request->header('if-none-match') === $etag) {
			return Response::make('', 304, $headers);
		}
		$body = (string) @file_get_contents($avatarFile);
		return Response::make($body, 200, $headers);
	}

	/**
	 * @return array<string,string>
	 */
	private static function svgHeaders(): array
	{
		return [
			'Content-Type' => self::SVG_CONTENT_TYPE,
			'Cache-Control' => 'public, max-age=600',
		];
	}

	/**
	 * Gravatar の URL を組み立てる（メールアドレスが空なら null）。
	 */
	private static function gravatarUrl(string $email): ?string
	{
		$email = trim($email);
		if ($email === '') {
			return null;
		}
		return 'https://www.gravatar.com/avatar/' . md5(strtolower($email)) . '?d=404&s=256';
	}

	/**
	 * Gravatar に登録があるかを判定する。
	 * - data/account/{内部id}/gravatar が24時間以内に更新されていれば登録ありとみなす（V1 と同じキャッシュ）
	 * - 無ければ短いタイムアウト（3秒）付きで HEAD リクエストし、200 ならマーカーを作成する
	 * - 通信失敗・404 は gravatar_none マーカーを24時間キャッシュし、頭文字 SVG にフォールバックする
	 */
	private static function hasGravatar(string $internalId, string $gravatarUrl): bool
	{
		$marker = content_path('account/' . $internalId . '/gravatar');
		if (is_file($marker)) {
			$mtime = (int) @filemtime($marker);
			if ($mtime > 0 && (time() - $mtime) < 86400) {
				return true;
			}
		}

		// 「Gravatar 未登録」も24時間キャッシュする。
		// キャッシュしないと、未登録ユーザーの画像を要求されるたびに未認証リクエストが
		// 外部へ HEAD を出し続け、応答が最大3秒ブロックされて DoS の足がかりになる。
		$negative = content_path('account/' . $internalId . '/gravatar_none');
		if (is_file($negative)) {
			$mtime = (int) @filemtime($negative);
			if ($mtime > 0 && (time() - $mtime) < 86400) {
				return false;
			}
		}

		// 外部通信でページ表示を長時間ブロックしないよう短いタイムアウトを付ける。
		$context = stream_context_create([
			'http' => [
				'method' => 'HEAD',
				'timeout' => 3,
				'ignore_errors' => true,
				'follow_location' => 0,
			],
		]);
		$headers = @get_headers($gravatarUrl, false, $context);
		$dir = dirname($marker);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		if (!is_array($headers) || !isset($headers[0]) || !str_contains((string) $headers[0], '200')) {
			// 未登録・通信失敗の結果もキャッシュして、毎リクエストの外部通信を避ける
			@touch($negative);
			return false;
		}

		@touch($marker);
		return true;
	}

	private static function emptySvg(): string
	{
		return '<?xml version="1.0"?>' . "\n"
			. '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="256px" height="256px" viewBox="0 0 256 256" version="1.1">' . "\n"
			. '</svg>' . "\n";
	}

	private static function hiddenSvg(): string
	{
		return '<?xml version="1.0"?>' . "\n"
			. '<svg xmlns="http://www.w3.org/2000/svg" width="256px" height="256px" viewBox="0 0 256 256">' . "\n"
			. '<rect fill="#e5e7eb" width="256" height="256"/>' . "\n"
			. '<text x="50%" y="50%" alignment-baseline="middle" text-anchor="middle" font-size="120" font-weight="bold" fill="#9ca3af" dominant-baseline="middle" dy=".1em" style="font-family: sans-serif;">?</text>' . "\n"
			. '</svg>' . "\n";
	}

	private static function initialSvg(string $name, string $background, string $color): string
	{
		$safeName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
		return '<?xml version="1.0"?>' . "\n"
			. '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="256px" height="256px" viewBox="0 0 256 256" version="1.1">' . "\n"
			. '<rect fill="#' . e($background) . '" width="256" height="256"/>' . "\n"
			. '<text x="50%" y="50%" style="color: #' . e($color) . '; line-height: 1; font-family: sans-serif;" alignment-baseline="middle" text-anchor="middle" font-size="100" font-weight="400" dy=".1em" dominant-baseline="middle" fill="#' . e($color) . '">' . $safeName . '</text>' . "\n"
			. '</svg>' . "\n";
	}
}
