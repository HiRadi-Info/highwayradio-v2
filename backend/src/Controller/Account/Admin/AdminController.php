<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * 管理パネル トップ（V1 src/router/Account/Admin.php default）。
 */
final class AdminController
{
	#[Route('/account/admin', name: 'account.admin', methods: ['GET'])]
	public function index(Request $request): Response
	{
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		return View::render('pages/account/admin/index', [
			'title' => '管理パネル',
			'page_scripts' => [static_url('js/act.js')],
		]);
	}
}
