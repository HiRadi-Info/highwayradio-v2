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
 * ポイント履歴管理（V1 src/router/Account/Admin.php point）。
 */
final class PointController
{
	#[Route('/account/admin/point', name: 'account.admin.point', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$stats = AdminRepository::pointStats();
		$rows = [];
		foreach (AdminRepository::pointTypeStats() as $row) {
			$rows[] = [
				'label' => AdminPresenter::pointTypeLabel($row['type']),
				'cnt' => $row['cnt'],
				'sum' => $row['sum_amount'],
			];
		}

		return View::render('pages/account/admin/point', [
			'title' => '管理パネル - ポイント履歴管理',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'total' => $stats['total'],
			'old' => $stats['old'],
			'old_date' => $stats['old_date'],
			'cleanup_enabled' => $stats['old'] > 0,
			'rows' => $rows,
		]);
	}
}
