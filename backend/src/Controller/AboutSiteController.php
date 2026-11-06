<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * このサイトについて（静的ページ）。
 */
final class AboutSiteController
{
	#[Route('/about-site', name: 'about-site', methods: ['GET'])]
	public function index(Request $request): Response
	{
		return View::render('pages/about-site', [
			'title' => 'このサイトについて',
		]);
	}
}
