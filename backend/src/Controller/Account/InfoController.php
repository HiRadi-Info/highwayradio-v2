<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\AccountPage;
use App\Support\Auth;
use App\Support\ContributionGraph;
use App\Support\Dates;

/**
 * アカウント - ユーザー情報（V1 src/router/Account/Info.php の home/edit/graph/notifications/favorites/leave 相当）。
 *
 * security / login-history は認証担当が移行するため、ここでは扱わない。
 */
final class InfoController
{
	#[Route('/account/info', name: 'account.info', methods: ['GET'])]
	public function home(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		return AccountPage::render('pages/account/info/home', 'アカウント - ユーザー情報', 'home', [
			'user' => $user,
			'role' => UserRole::of((int) $user['role']),
			'last_login' => Dates::format((string) ($user['last_login'] ?? ''), 'Y/m/d H:i:s'),
			'updated_at' => Dates::format((string) ($user['updated_at'] ?? ''), 'Y/m/d H:i:s'),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	#[Route('/account/info/edit', name: 'account.info.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		return AccountPage::render('pages/account/info/edit', 'アカウント - プロフィール編集', 'edit', [
			'user' => $user,
			'turnstile_sitekey' => $this->turnstileSitekey(),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	#[Route('/account/info/graph', name: 'account.info.graph', methods: ['GET'])]
	public function graph(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		$contrib = ContributionGraph::forUser((string) $user['id']);

		return AccountPage::render('pages/account/info/graph', 'アカウント - 貢献度', 'graph', [
			'total' => (int) $contrib['total'],
			'survey' => (int) $contrib['survey'],
			'check' => (int) $contrib['check'],
			'comment' => (int) $contrib['comment'],
			'contribution_html' => ContributionGraph::html($contrib),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	#[Route('/account/info/notifications', name: 'account.info.notifications', methods: ['GET'])]
	public function notifications(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		return AccountPage::render('pages/account/info/notifications', 'アカウント - 通知', 'notifications', [
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	#[Route('/account/info/favorites', name: 'account.info.favorites', methods: ['GET'])]
	public function favorites(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		return AccountPage::render('pages/account/info/favorites', 'アカウント - お気に入り', 'favorites', [
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	#[Route('/account/info/leave', name: 'account.info.leave', methods: ['GET'])]
	public function leave(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$user = $this->requireUser();
		if ($user instanceof Response) {
			return $user;
		}

		return AccountPage::render('pages/account/info/leave', 'アカウント - 退会', 'leave', [
			'turnstile_sitekey' => $this->turnstileSitekey(),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}

	/**
	 * V1 accountCheckForRedirect() 相当。ログイン中ユーザーの全カラムを返す。
	 *
	 * @return array<string,mixed>|Response
	 */
	private function requireUser(): array|Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user(true);
		if ($user === null) {
			return Response::redirect(Auth::loginUrl());
		}
		return $user;
	}

	/**
	 * Turnstile の sitekey（V1 と同じく config から解決する）。
	 */
	private function turnstileSitekey(): string
	{
		return (string) config('legacy.turnstile_sitekey', '');
	}
}
