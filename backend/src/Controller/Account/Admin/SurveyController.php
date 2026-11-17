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
 * 現地調査管理（V1 src/router/Account/Admin.php survey）。
 */
final class SurveyController
{
	#[Route('/account/admin/survey', name: 'account.admin.survey', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$search = $request->queryString('search');
		$result = AdminRepository::listSurveys(
			$search,
			$request->queryString('sort', 'date'),
			strtoupper($request->queryString('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
			max(1, $request->queryInt('page', 1)),
		);

		$rows = [];
		foreach ($result['items'] as $row) {
			$station = $result['stations'][(string) ($row['map'] ?? '')] ?? null;
			$stationName = $station !== null ? (string) $station['name'] : '不明な局';
			$roadCode = $station !== null ? (string) ($station['road_code'] ?? '') : '';
			$detailId = $roadCode !== '' ? $roadCode . '-' . $stationName : (string) ($row['map'] ?? '');
			$author = $result['users'][(string) ($row['user'] ?? '')] ?? null;
			$images = json_decode((string) ($row['img'] ?? '[]'), true);
			$images = is_array($images) ? $images : [];

			$rows[] = [
				'id' => (string) $row['id'],
				'station_name' => $stationName,
				'station_url' => url('detail', ['id' => $detailId]),
				'user_id' => $author !== null ? (string) $author['id'] : '',
				'user_name' => $author !== null ? (string) $author['name'] : '不明なユーザー',
				'user_url' => url('user', ['user_id' => $author !== null ? (string) $author['id'] : '']),
				'date' => empty($row['date']) ? '日付不明' : (Dates::format((string) $row['date'], 'Y/m/d') ?: '日付不明'),
				'img_count' => count($images),
				'memo' => mb_strimwidth((string) ($row['memo'] ?? ''), 0, 50, '…'),
			];
		}

		$query = ['sort' => $result['sort'], 'order' => $result['order']];
		if ($search !== '') {
			$query['search'] = $search;
		}

		return View::render('pages/account/admin/survey', [
			'title' => '管理パネル - 現地調査管理',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'search' => $search,
			'sort' => $result['sort'],
			'order' => $result['order'],
			'page' => $result['page'],
			'total_pages' => $result['total_pages'],
			'total' => $result['total'],
			'query_string' => http_build_query($query),
			'rows' => $rows,
		]);
	}
}
