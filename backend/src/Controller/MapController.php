<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\StatusPanel;
use App\View\View;

/**
 * 放送マップ（docs/CONTRACT.md §6.2）。
 */
final class MapController
{
	#[Route('/map', name: 'map', methods: ['GET'])]
	public function index(Request $request): Response
	{
		return View::render('pages/map', [
			'title' => '放送マップ',
			'status_panel_html' => StatusPanel::html(),
		]);
	}
}
