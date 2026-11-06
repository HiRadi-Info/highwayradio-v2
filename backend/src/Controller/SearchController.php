<?php
declare(strict_types=1);

namespace App\Controller;

use App\Data\PrefData;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use App\Routing\Route;
use App\Support\PrefPresenter;
use App\Support\StationPresenter;
use App\Support\StatusPanel;
use App\View\View;
use Throwable;

/**
 * 検索（docs/CONTRACT.md §6.4 / §6.5）。
 * index は検索ページ全体、results は Turbo Frame 用の部分テンプレートを返す。
 *
 * - type=station|user … 放送局検索 / ユーザー検索
 * - status / operator … 絞り込み（配列 or カンマ区切り）
 * - logic=and|or … 複数キーワードの結合方法（mode は pref/free のペイン切替に使う）
 */
final class SearchController
{
	private const PER_PAGE = 20;
	private const VALID_STATUSES = [-2, -1, 0, 1, 2, 3];

	#[Route('/search', name: 'search', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$mode = self::normalizeMode($request->queryString('mode', 'pref'));
		$type = self::normalizeType($request->queryString('type', 'station'));
		$q = trim($request->queryString('q'));
		$pref = self::normalizePref($request->queryInt('pref', 0));
		$page = max(1, $request->queryInt('page', 1));
		$logic = self::normalizeLogic($request->queryString('logic', 'and'));
		$statuses = self::intList(self::rawList($request, 'status'));
		$operators = self::operatorList(self::rawList($request, 'operator'));

		$results = null;
		if ($type === 'user') {
			if ($q !== '') {
				$results = $this->buildUserResults($q, $page, $mode);
			}
		} elseif ($q !== '' || $pref !== null || $statuses !== [] || $operators !== []) {
			$results = $this->buildStationResults($q, $pref, $page, $mode, $statuses, $operators, $logic);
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
			'type' => $type,
			'searchType' => $type,
			'filters' => [
				'status' => $statuses,
				'operator' => $operators,
				'logic' => $logic,
			],
			'results' => $results,
		]);
	}

	#[Route('/search/results', name: 'search.results', methods: ['GET'])]
	public function results(Request $request): Response
	{
		$mode = self::normalizeMode($request->queryString('mode', 'pref'));
		$type = self::normalizeType($request->queryString('type', 'station'));
		$q = trim($request->queryString('q'));
		$pref = self::normalizePref($request->queryInt('pref', 0));
		$page = max(1, $request->queryInt('page', 1));
		$logic = self::normalizeLogic($request->queryString('logic', 'and'));
		$statuses = self::intList(self::rawList($request, 'status'));
		$operators = self::operatorList(self::rawList($request, 'operator'));

		$results = $type === 'user'
			? $this->buildUserResults($q, $page, $mode)
			: $this->buildStationResults($q, $pref, $page, $mode, $statuses, $operators, $logic);

		return View::renderPartial('components/search-results', [
			'title' => '検索結果',
			'results' => $results,
		]);
	}

	private static function normalizeMode(string $mode): string
	{
		return $mode === 'free' ? 'free' : 'pref';
	}

	private static function normalizeType(string $type): string
	{
		return $type === 'user' ? 'user' : 'station';
	}

	private static function normalizeLogic(string $logic): string
	{
		return strtolower($logic) === 'or' ? 'or' : 'and';
	}

	private static function normalizePref(int $pref): ?int
	{
		return ($pref >= 1 && $pref <= 47) ? $pref : null;
	}

	/**
	 * status[] / status=0,-1 / status=0 を list<string> に正規化する。
	 *
	 * @return list<string>
	 */
	private static function rawList(Request $request, string $key): array
	{
		$value = $request->query($key, null);
		if ($value === null || $value === '') {
			return [];
		}
		$items = is_array($value) ? $value : explode(',', (string) $value);
		$out = [];
		foreach ($items as $item) {
			if (!is_scalar($item)) {
				continue;
			}
			$item = trim((string) $item);
			if ($item !== '') {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * @param list<string> $values
	 * @return list<int>
	 */
	private static function intList(array $values): array
	{
		$out = [];
		foreach ($values as $value) {
			if (!is_numeric($value)) {
				continue;
			}
			$int = (int) $value;
			if (!in_array($int, self::VALID_STATUSES, true)) {
				continue;
			}
			$out[] = $int;
		}
		return array_values(array_unique($out));
	}

	/**
	 * @param list<string> $values
	 * @return list<string>
	 */
	private static function operatorList(array $values): array
	{
		$out = [];
		foreach ($values as $value) {
			if (preg_match('~^[a-z0-9-]+$~i', $value) === 1) {
				$out[] = $value;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * 放送局の resultsShape を組み立てる。
	 *
	 * @param list<int>    $statuses
	 * @param list<string> $operators
	 * @return array<string,mixed>
	 */
	private function buildStationResults(
		string $q,
		?int $pref,
		int $page,
		string $mode,
		array $statuses,
		array $operators,
		string $logic,
	): array {
		$search = StationRepository::search($q, $pref, $page, self::PER_PAGE, $statuses, $operators, $logic);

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
			'kind' => 'station',
			'q' => $q,
			'pref_name' => $pref !== null ? PrefData::name($pref) : null,
			'total' => (int) $search['total'],
			'page' => $currentPage,
			'per_page' => self::PER_PAGE,
			'items' => $items,
			'filters' => [
				'status' => $statuses,
				'operator' => $operators,
				'logic' => $logic,
			],
			'pagination' => [
				'prev' => $currentPage > 1
					? $this->pageUrl($q, $pref, $currentPage - 1, $mode, 'station', $statuses, $operators, $logic)
					: null,
				'next' => $currentPage < $pageCount
					? $this->pageUrl($q, $pref, $currentPage + 1, $mode, 'station', $statuses, $operators, $logic)
					: null,
				'page_count' => $pageCount,
			],
		];
	}

	/**
	 * ユーザー検索の resultsShape を組み立てる。
	 *
	 * @return array<string,mixed>
	 */
	private function buildUserResults(string $q, int $page, string $mode): array
	{
		$search = UserRepository::search($q, $page, self::PER_PAGE);

		$items = [];
		foreach ($search['rows'] as $row) {
			$userId = (string) ($row['user_id'] ?? '');
			$items[] = [
				'id' => (string) ($row['id'] ?? ''),
				'user_id' => $userId,
				'name' => (string) ($row['name'] ?? ''),
				'description' => (string) ($row['description'] ?? ''),
				'url' => url('user', ['user_id' => $userId]),
			];
		}

		$pageCount = (int) $search['page_count'];
		$currentPage = (int) $search['page'];

		return [
			'kind' => 'user',
			'q' => $q,
			'total' => (int) $search['total'],
			'page' => $currentPage,
			'per_page' => self::PER_PAGE,
			'items' => $items,
			'pagination' => [
				'prev' => $currentPage > 1
					? $this->pageUrl($q, null, $currentPage - 1, $mode, 'user')
					: null,
				'next' => $currentPage < $pageCount
					? $this->pageUrl($q, null, $currentPage + 1, $mode, 'user')
					: null,
				'page_count' => $pageCount,
			],
		];
	}

	/**
	 * 検索結果のページ URL（絞り込み条件を維持する）。
	 *
	 * @param list<int>    $statuses
	 * @param list<string> $operators
	 */
	private function pageUrl(
		string $q,
		?int $pref,
		int $page,
		string $mode,
		string $type = 'station',
		array $statuses = [],
		array $operators = [],
		string $logic = 'and',
	): string {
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
		$params['type'] = $type;
		if ($statuses !== []) {
			$params['status'] = implode(',', $statuses);
		}
		if ($operators !== []) {
			$params['operator'] = implode(',', $operators);
		}
		$params['logic'] = $logic;
		return url('search.results', $params);
	}
}
