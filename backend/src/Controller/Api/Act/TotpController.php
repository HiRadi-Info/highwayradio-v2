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
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\GifWriter;
use Endroid\QrCode\Writer\PdfWriter;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WebPWriter;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Throwable;

/**
 * /api/act/totp（V1 Router\Api\Act\Totp 相当）。
 *
 * ?type=create|show|remove は GET、?type=verify は POST で呼ばれる（V1 はメソッドを問わない）。
 */
final class TotpController
{
	use ApiAuth;

	private const SVG_NO_QR = <<<'XML'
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

	#[Route('/api/act/totp', name: 'api.act.totp', methods: ['GET'])]
	#[Route('/api/act/totp', name: 'api.act.totp.verify', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$type = $request->queryString('type');

		// 秘密鍵の再生成（create）・削除（remove）はアカウントの二要素認証設定を
		// 変更する操作なので POST のみ許可する。GET（リンク・Turbo のプリフェッチ等）で
		// 実行されると他サイトからの CSRF で 2FA を無効化できてしまうため。
		$stateChanging = $type === 'create' || $type === 'remove';
		if ($stateChanging && $request->method() !== 'POST') {
			return Response::json(['status' => false, 'code' => 2, 'message' => 'POST required'], 405);
		}
		if ($stateChanging && self::isPrefetch($request)) {
			// プリフェッチは副作用のある操作を実行しない（無視して何もしない）
			return Response::json(['status' => false, 'code' => 2, 'message' => 'prefetch ignored'], 400);
		}

		// verify は TOTP 未認証（totp_verified === false）の状態から呼ばれるため、TOTP ゲートを外す
		$guard = $type === 'verify' ? self::guard(false) : self::guard(true);
		if ($guard !== null) {
			return $guard;
		}

		$user = Auth::user(true);
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();

		switch ($type) {
			case 'create':
				try {
					$totp = TOTP::create(Base32::encodeUpper(random_bytes(20)));
					AuthRepository::updateTotpSecret((string) $user['id'], $totp->getSecret());
					return Response::json(['status' => true, 'code' => 0]);
				} catch (Throwable $e) {
					return $this->error($e);
				}

			case 'show':
				return $this->show($request, $user);

			case 'verify':
				return $this->verify($user, $input);

			case 'remove':
				try {
					if (is_file(content_path('account/' . $user['id'] . '/basic_auth'))) {
						return Response::json(['status' => false, 'code' => 2]);
					}
					AuthRepository::updateTotpSecret((string) $user['id'], null);
					return Response::json(['status' => true, 'code' => 0]);
				} catch (Throwable $e) {
					return $this->error($e);
				}

			default:
				return Response::json(['status' => false, 'code' => -1], 400);
		}
	}

	/**
	 * @param array<string,mixed> $user
	 */
	private function show(Request $request, array $user): Response
	{
		$secret = trim((string) ($user['totp_secret'] ?? ''));
		if ($secret === '') {
			return Response::make(self::SVG_NO_QR, 200, ['Content-Type' => 'image/svg+xml']);
		}

		try {
			$imgType = $request->queryString('img');
			$mimeType = match ($imgType) {
				'png' => 'image/png',
				'gif' => 'image/gif',
				'webp' => 'image/webp',
				'pdf' => 'application/pdf',
				default => 'image/svg+xml',
			};
			$writer = match ($imgType) {
				'png' => new PngWriter(),
				'gif' => new GifWriter(),
				'webp' => new WebPWriter(),
				'pdf' => new PdfWriter(),
				default => new SvgWriter(),
			};
			$totp = TOTP::create($secret);
			$totp->setLabel((string) $user['user_id']);
			$totp->setIssuer('ハイウェイラジオ 情報まとめ');
			$qrCode = new Builder(
				writer: $writer,
				data: $totp->getProvisioningUri(),
				encoding: new Encoding('UTF-8'),
				errorCorrectionLevel: ErrorCorrectionLevel::Low,
				size: 512,
				margin: 10,
			);
			$string = $qrCode->build()->getString();
			return Response::make($string, 200, [
				'Content-Type' => $mimeType,
				'Content-Length' => (string) strlen($string),
			]);
		} catch (Throwable $e) {
			return $this->error($e);
		}
	}

	/**
	 * @param array<string,mixed> $user
	 * @param array<string,mixed> $input
	 */
	private function verify(array $user, array $input): Response
	{
		$secret = trim((string) ($user['totp_secret'] ?? ''));
		if ($secret === '') {
			return Response::json(['status' => false, 'code' => 2]);
		}

		// ブルートフォース対策: 5回失敗で5分ロック（セッション単位）
		$now = time();
		$lockedUntil = (int) ($_SESSION['totp_locked_until'] ?? 0);
		if ($lockedUntil > $now) {
			return Response::json(['status' => false, 'code' => 3, 'lockedUntil' => date('Y-m-d H:i:s', $lockedUntil)]);
		}

		$code = is_string($input['code'] ?? null) ? (string) $input['code'] : '';
		$totp = TOTP::create($secret);
		// サーバーとクライアントの時刻ずれを許容（±1ステップ = ±30秒）
		if ($code !== '' && $totp->verify($code, null, 1)) {
			$_SESSION['totp_verified'] = true;
			$_SESSION['totp_attempts'] = 0;
			unset($_SESSION['totp_locked_until']);
			return Response::json(['status' => true, 'code' => 0]);
		}

		$attempts = (int) ($_SESSION['totp_attempts'] ?? 0) + 1;
		if ($attempts >= 5) {
			$_SESSION['totp_attempts'] = 0;
			$_SESSION['totp_locked_until'] = $now + 300;
			return Response::json(['status' => false, 'code' => 3]);
		}
		$_SESSION['totp_attempts'] = $attempts;
		return Response::json(['status' => false, 'code' => 1]);
	}

	/**
	 * Turbo などのプリフェッチ要求かどうか（副作用のある処理を実行しないため）。
	 */
	private static function isPrefetch(Request $request): bool
	{
		$purpose = strtolower((string) ($request->header('X-Sec-Purpose') ?? $request->header('Sec-Purpose') ?? ''));
		return str_contains($purpose, 'prefetch');
	}

	private function error(Throwable $e): Response
	{
		$message = $e->getMessage();
		$code = ErrCode::of($message);
		error_log('Site error: ' . $message . ' [' . $code . '] - ' . date('Y/m/d H:i:s'));
		return Response::json(['status' => false, 'code' => 1, 'err' => $code], 400);
	}
}
