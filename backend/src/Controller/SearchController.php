<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\PrefData;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Support\PrefPresenter;
use App\Support\StationPresenter;
use App\Support\StatusPanel;
use App\View\View;
use Throwable;

/**
 * 検索（docs/CONTRACT.md §6.4 / §6.5）。
 * index は検索ページ全体、results は Turbo Frame 用の部分テンプレートを返す。
 */
final class SearchController
{
	private const PER_PAGE = 20;

	#[Route('/search', name: 'search', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$mode = self::normalizeMode($request->queryString('mode', 'pref'));
		$q = trim($request->queryString('q'));
		$pref = self::normalizePref($request->queryInt('pref', 0));
		$page = max(1, $request->queryInt('page', 1));

		$results = null;
		if ($q !== '' || $pref !== null) {
			$results = $this->buildResults($q, $pref, $page, $mode);
		}

		$prefs = [];
		try {
			$prefs = PrefPresenter::tiles();
		} catch (Throwable $e) {
			error_log('Search pref tiles error: ' . $e->getMessage());
		}

		return View::render('pages/search', [
			'title' => '検索',
			'status_panel_html' => StatusPanel::html(),
			'prefs' => $prefs,
			'q' => $q,
			'pref' => $pref,
			'mode' => $mode,
			'results' => $results,
		]);
	}

	#[Route('/search/results', name: 'search.results', methods: ['GET'])]
	public function results(Request $request): Response
	{
		$mode = self::normalizeMode($request->queryString('mode', 'pref'));
		$q = trim($request->queryString('q'));
		$pref = self::normalizePref($request->queryInt('pref', 0));
		$page = max(1, $request->queryInt('page', 1));

		return View::renderPartial('components/search-results', [
			'title' => '検索結果',
			'results' => $this->buildResults($q, $pref, $page, $mode),
		]);
	}

	private static function normalizeMode(string $mode): string
	{
		return $mode === 'free' ? 'free' : 'pref';
	}

	private static function normalizePref(int $pref): ?int
	{
		return ($pref >= 1 && $pref <= 47) ? $pref : null;
	}

	/**
	 * resultsShape（docs/CONTRACT.md §6.4）を組み立てる。
	 *
	 * @return array<string,mixed>
	 */
	private function buildResults(string $q, ?int $pref, int $page, string $mode): array
	{
		$search = StationRepository::search($q, $pref, $page, self::PER_PAGE);

		$ids = [];
		foreach ($search['rows'] as $row) {
			$ids[] = (string) $row['id'];
		}
		$stats = DetailRepository::statsForMaps($ids);

		$items = [];
		foreach ($search['rows'] as $row) {
			$items[] = StationPresenter::tile($row, $stats[(string) $row['id']] ?? []);
		}

		$pageCount = (int) $search['page_count'];
		$currentPage = (int) $search['page'];

		return [
			'q' => $q,
			'pref_name' => $pref !== null ? PrefData::name($pref) : null,
			'total' => (int) $search['total'],
			'page' => $currentPage,
			'per_page' => self::PER_PAGE,
			'items' => $items,
			'pagination' => [
				'prev' => $currentPage > 1 ? $this->pageUrl($q, $pref, $currentPage - 1, $mode) : null,
				'next' => $currentPage < $pageCount ? $this->pageUrl($q, $pref, $currentPage + 1, $mode) : null,
				'page_count' => $pageCount,
			],
		];
	}

	private function pageUrl(string $q, ?int $pref, int $page, string $mode): string
	{
		$params = [];
		if ($q !== '') {
			$params['q'] = $q;
		}
		if ($pref !== null) {
			$params['pref'] = $pref;
		}
		if ($page > 1) {
			$params['page'] = $page;
		}
		$params['mode'] = $mode;
		return url('search.results', $params);
	}
}
