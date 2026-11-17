<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AccountRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\NoticeState;
use App\View\View;

/**
 * アカウント - お知らせ（V1 src/router/Account/Notice.php 相当）。
 *
 * 一覧を開いたらアカウント向け（act / all）を既読にする。一覧の描画は /js + /api/notice が行う。
 */
final class NoticeController
{
	#[Route('/account/notice', name: 'account.notice', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user();
		if ($user === null) {
			return Response::redirect(Auth::loginUrl());
		}

		try {
			NoticeState::markMany((string) $user['id'], AccountRepository::accountNoticeIds());
		} catch (\Throwable $e) {
			error_log('Notice mark read error: ' . $e->getMessage());
		}

		return View::render('pages/account/notice', [
			'title' => 'アカウント - お知らせ',
			'show_title' => true,
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
