<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DetailRepository;
use App\Repository\NoticeRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Support\NoticePresenter;
use App\Support\StationPresenter;
use App\View\View;
use Throwable;

/**
 * トップページ（docs/CONTRACT.md §6.1）。
 */
final class HomeController
{
	#[Route('/', name: 'home', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$topic = null;
		try {
			$station = StationRepository::topicStation();
			if ($station !== null) {
				$stationId = (string) $station['id'];
				$stats = DetailRepository::statsForMaps([$stationId]);
				$topic = StationPresenter::tile($station, $stats[$stationId] ?? []);
			}
		} catch (Throwable $e) {
			error_log('Home topic error: ' . $e->getMessage());
		}

		$notices = [];
		try {
			$notices = NoticePresenter::items(NoticeRepository::latestPublic(3));
		} catch (Throwable $e) {
			error_log('Home notice error: ' . $e->getMessage());
		}

		return View::render('pages/home', [
			'title' => 'Top',
			'topic' => $topic,
			'notices' => $notices,
		]);
	}
}
