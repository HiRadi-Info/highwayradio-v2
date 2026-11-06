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
		return View::render('pages/analyze', ['title' => '分析']);
	}

	#[Route('/analyze/deepseek-1', name: 'analyze-deepseek-1', methods: ['GET'])]
	public function deepseek1(Request $request): Response
	{
		return View::render('pages/analyze-deepseek-1', ['title' => 'DeepSeekによる分析 [1]']);
	}

	#[Route('/analyze/deepseek-2', name: 'analyze-deepseek-2', methods: ['GET'])]
	public function deepseek2(Request $request): Response
	{
		return View::render('pages/analyze-deepseek-2', ['title' => 'DeepSeekによる分析 [2]']);
	}
}
