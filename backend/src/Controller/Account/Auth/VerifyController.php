<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\SecurityToken;
use App\View\View;
use Throwable;

/**
 * GET /account/verify（V1 Router\Account\Verify 相当。新規登録のメールアドレス認証）。
 */
final class VerifyController
{
	#[Route('/account/verify', name: 'account.verify', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$base = App::basePath();
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$scripts = [$base."/js/".$jsPath."/act.js"];
		$token = $request->queryString('token');

		if ($token === '') {
			return $this->render('無効なリンクです。', 400, $scripts);
		}
		// トークン形式が Signup で発行した形式（hex32 + UUID）と一致しない場合は拒否
		if (preg_match('/^[0-9a-f]{32}[0-9a-f\-]{36}$/', $token) !== 1) {
			return $this->render('無効なリンクです。', 400, $scripts);
		}

		$userId = SecurityToken::validateVerifyToken($token);
		if ($userId === null) {
			return $this->render('このリンクは有効期限が切れているか、存在しません。もう一度登録し直してください。', 400, $scripts);
		}

		try {
			$verified = AuthRepository::verifyEmail($userId);
		} catch (Throwable $e) {
			error_log('verify error: ' . $e->getMessage());
			return $this->render('内部エラーが発生しました。', 400, $scripts);
		}

		if (!$verified) {
			SecurityToken::deleteVerifyToken($token);
			return $this->render('ユーザーが見つからないか、既に認証済みです。', 400, $scripts);
		}

		SecurityToken::deleteVerifyToken($token);
		return $this->render('認証が完了しました！ログインしてください。', 200, $scripts);
	}

	/**
	 * @param list<string> $scripts
	 */
	private function render(string $message, int $status, array $scripts): Response
	{
		$response = View::render('pages/account/auth/verify', [
			'title' => 'アカウント - 認証',
			'message' => $message,
			'page_scripts' => $scripts,
		]);
		return $response->withStatus($status);
	}
}
