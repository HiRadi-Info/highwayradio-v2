<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\View\View;

/**
 * モード切替（V1 src/router/Account/Admin.php mode）。
 */
final class ModeController
{
	#[Route('/account/admin/mode', name: 'account.admin.mode', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$state = AdminRepository::modeState();

		return View::render('pages/account/admin/mode', [
			'title' => '管理パネル - モード切替',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'maintenance' => $state['maintenance'],
			'lock' => $state['lock'],
		]);
	}
}
