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
 * コメント管理（V1 src/router/Account/Admin.php comment）。
 */
final class CommentController
{
	#[Route('/account/admin/comment', name: 'account.admin.comment', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$search = $request->queryString('search');
		$result = AdminRepository::listComments(
			$search,
			$request->queryString('sort', 'updated_at'),
			strtoupper($request->queryString('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
			max(1, $request->queryInt('page', 1)),
		);

		$rows = [];
		foreach ($result['items'] as $row) {
			$station = $result['stations'][(string) ($row['map_id'] ?? '')] ?? null;
			$stationName = $station !== null ? (string) $station['name'] : '不明な局';
			$roadCode = $station !== null ? (string) ($station['road_code'] ?? '') : '';
			$detailId = $roadCode !== '' ? $roadCode . '-' . $stationName : (string) ($row['map_id'] ?? '');
			$author = $result['users'][(string) ($row['user'] ?? '')] ?? null;

			$rows[] = [
				'id' => (string) $row['id'],
				'station_name' => $stationName,
				'station_url' => url('detail', ['id' => $detailId]),
				'user_id' => $author !== null ? (string) $author['id'] : '',
				'user_name' => $author !== null ? (string) $author['name'] : '不明なユーザー',
				'user_url' => $author !== null ? url('user', ['user_id' => (string) $author['id']]) : '',
				'name' => (string) ($row['name'] ?? ''),
				'content_preview' => mb_strimwidth((string) ($row['content'] ?? ''), 0, 50, '…'),
				'updated_at' => empty($row['updated_at']) ? '—' : (Dates::format((string) $row['updated_at'], 'Y/m/d H:i') ?: '—'),
			];
		}

		$query = ['sort' => $result['sort'], 'order' => $result['order']];
		if ($search !== '') {
			$query['search'] = $search;
		}

		return View::render('pages/account/admin/comment', [
			'title' => '管理パネル - コメント管理',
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
