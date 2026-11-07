<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;

/**
 * 旧URL /account/favorites（V1 src/router/Account/Favorites.php 相当）。
 * /account/info/favorites へ 302 リダイレクトする。
 */
final class FavoritesController
{
	#[Route('/account/favorites', name: 'account.favorites', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		return Response::redirect(url('account.info.favorites'), 302);
	}
}
