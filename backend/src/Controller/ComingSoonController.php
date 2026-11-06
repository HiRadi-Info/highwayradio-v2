<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * フェーズ2以降で実装する機能の準備中ページ（HTTP 200 で表示する）。
 */
final class ComingSoonController
{
	#[Route('/analyze', name: 'analyze', methods: ['GET'])]
	public function analyze(Request $request): Response
	{
		return $this->render('分析');
	}

	#[Route('/my', name: 'my', methods: ['GET'])]
	public function my(Request $request): Response
	{
		return $this->render('自己紹介');
	}

	#[Route('/api-docs', name: 'api-docs', methods: ['GET'])]
	public function apiDocs(Request $request): Response
	{
		return $this->render('APIドキュメント');
	}

	#[Route('/config-site', name: 'config-site', methods: ['GET'])]
	public function configSite(Request $request): Response
	{
		return $this->render('サイトの仕様・仕組み');
	}

	#[Route('/account/benefits', name: 'account-benefits', methods: ['GET'])]
	public function accountBenefits(Request $request): Response
	{
		return $this->render('アカウントの利点');
	}

	#[Route('/app/windows', name: 'app-windows', methods: ['GET'])]
	public function appWindows(Request $request): Response
	{
		return $this->render('Windows アプリ');
	}

	#[Route('/web/numbering', name: 'web-numbering', methods: ['GET'])]
	public function webNumbering(Request $request): Response
	{
		return $this->render('ナンバリングジェネレーター');
	}

	#[Route('/discord', name: 'discord', methods: ['GET'])]
	public function discord(Request $request): Response
	{
		return $this->render('Discord');
	}

	#[Route('/app/ai', name: 'app-ai', methods: ['GET'])]
	public function appAi(Request $request): Response
	{
		return $this->render('AI');
	}

	#[Route('/logo/highway', name: 'logo-highway', methods: ['GET'])]
	public function logoHighway(Request $request): Response
	{
		return $this->render('ロゴライセンス情報');
	}

	#[Route('/user/{user_id}', name: 'user', methods: ['GET'])]
	public function user(Request $request, string $user_id): Response
	{
		return $this->render('ユーザー');
	}

	private function render(string $feature): Response
	{
		return View::render('pages/coming-soon', [
			'title' => $feature . '（準備中）',
			'feature' => $feature,
			'back_url' => url('home'),
		]);
	}
}
