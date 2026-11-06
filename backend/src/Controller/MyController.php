<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * 自己紹介ページ（V1 src/router/My.php 相当）。
 */
final class MyController
{
	#[Route('/my', name: 'my', methods: ['GET'])]
	public function index(Request $request): Response
	{
		return View::render('pages/my', ['title' => '自己紹介']);
	}
}
