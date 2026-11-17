<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\Support\Dates;
use App\View\View;

/**
 * 放送局管理（V1 src/router/Account/Admin.php check）。
 */
final class CheckController
{
	/** @var array<string,string> */
	private const STATUS_OPTIONS = [
		'' => 'すべて',
		'0' => '運用中',
		'1' => '準備中',
		'2' => '休止中',
		'-1' => '廃止',
		'3' => '統合',
		'-2' => '不明',
	];

	#[Route('/account/admin/check', name: 'account.admin.check', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$search = $request->queryString('search');
		$statusFilter = $request->queryString('status');
		$result = AdminRepository::listStations(
			$search,
			$request->queryString('sort', 'id'),
			strtoupper($request->queryString('order', 'ASC')) === 'DESC' ? 'DESC' : 'ASC',
			$statusFilter,
			max(1, $request->queryInt('page', 1)),
		);

		$statusOptions = [];
		foreach (self::STATUS_OPTIONS as $value => $label) {
			$statusOptions[] = [
				'value' => $value,
				'label' => $label,
				'selected' => $value === $statusFilter,
			];
		}

		$rows = [];
		foreach ($result['items'] as $row) {
			$name = (string) ($row['name'] ?? '');
			$roadCode = (string) ($row['road_code'] ?? '');
			$detailId = $roadCode !== '' ? $roadCode . '-' . $name : (string) $row['id'];
			$rows[] = [
				'id' => (string) $row['id'],
				'name' => $name,
				'detail_url' => url('detail', ['id' => $detailId]),
				'numbering_url' => url('api.web.numbering', ['number' => $roadCode]),
				'road_code' => $roadCode,
				'road_name' => (string) ($row['road_name'] ?? ''),
				'status_html' => AdminPresenter::stationStatusBadge((int) ($row['status'] ?? 0)),
				'data_html' => AdminPresenter::dataStatusBadge((int) ($row['data_status'] ?? 0)),
				'updated_at' => empty($row['updated_at']) ? '—' : (Dates::format((string) $row['updated_at'], 'Y/m/d') ?: '—'),
			];
		}

		$query = ['sort' => $result['sort'], 'order' => $result['order']];
		if ($search !== '') {
			$query['search'] = $search;
		}
		if ($statusFilter !== '') {
			$query['status'] = $statusFilter;
		}

		return View::render('pages/account/admin/check', [
			'title' => '管理パネル - 放送局管理',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'search' => $search,
			'sort' => $result['sort'],
			'order' => $result['order'],
			'status_filter' => $statusFilter,
			'status_options' => $statusOptions,
			'page' => $result['page'],
			'total_pages' => $result['total_pages'],
			'total' => $result['total'],
			'query_string' => http_build_query($query),
			'rows' => $rows,
		]);
	}
}
