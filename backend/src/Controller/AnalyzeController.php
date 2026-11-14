<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * 分析ページ（V1 src/router/Analyze.php 相当・静的な読み物）。
 */
final class AnalyzeController
{
	#[Route('/analyze', name: 'analyze', methods: ['GET'])]
	public function index(Request $request): Response
	{
		return View::render('pages/analyze/index', ['title' => '分析']);
	}
}
