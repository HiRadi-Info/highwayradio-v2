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
 * GET /account/recover（V1 Router\Account\Recover 相当。不審ログインで一時停止したアカウントの復旧）。
 */
final class RecoverController
{
	#[Route('/account/recover', name: 'account.recover', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$base = App::basePath();
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$scripts = [$base."/js/".$jsPath."/act.js"];
		$token = $request->queryString('token');

		if ($token === '') {
			return $this->render('invalid', 400, $scripts);
		}

		$userId = SecurityToken::validate($token, 'account_recover');
		if ($userId === null) {
			return $this->render('expired', 400, $scripts);
		}

		try {
			$rowCount = AuthRepository::updateStatusIf($userId, -4, 0);
		} catch (Throwable $e) {
			error_log('Recover error: ' . $e->getMessage());
			return $this->render('error', 500, $scripts);
		}

		SecurityToken::delete($token, 'account_recover');

		if ($rowCount === 0) {
			return $this->render('already', 200, $scripts);
		}

		return $this->render('success', 200, $scripts);
	}

	/**
	 * @param list<string> $scripts
	 */
	private function render(string $state, int $status, array $scripts): Response
	{
		$response = View::render('pages/account/auth/recover', [
			'title' => 'アカウント - 復旧',
			'state' => $state,
			'page_scripts' => $scripts,
		]);
		return $response->withStatus($status);
	}
}
