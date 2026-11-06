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
	#[Route('/app/ai', name: 'app-ai', methods: ['GET'])]
	public function appAi(Request $request): Response
	{
		return $this->render('AI');
	}

	#[Route('/app/mobile', name: 'app-mobile', methods: ['GET'])]
	public function appMobile(Request $request): Response
	{
		return $this->render('モバイルアプリ');
	}

	#[Route('/account', name: 'account', methods: ['GET'])]
	public function account(Request $request): Response
	{
		return $this->render('マイページ');
	}

	#[Route('/account/login', name: 'account-login', methods: ['GET'])]
	public function login(Request $request): Response
	{
		return $this->render('ログイン');
	}

	#[Route('/account/signup', name: 'account-signup', methods: ['GET'])]
	public function signup(Request $request): Response
	{
		return $this->render('新規登録');
	}

	#[Route('/account/help', name: 'account-help', methods: ['GET'])]
	public function help(Request $request): Response
	{
		return $this->render('ヘルプ');
	}

	#[Route('/account/recover', name: 'account-recover', methods: ['GET'])]
	public function recover(Request $request): Response
	{
		return $this->render('パスワード再設定');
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
