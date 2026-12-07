<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AccountMenuRepository;
use App\Routing\Route;
use App\Support\AccountMenuCatalog;
use App\Support\AdminBadge;
use App\Support\Auth;
use App\Support\Input;

/**
 * /api/act/account-menu
 *
 * GET … 追加できる項目のカタログ + 保存済みの並び順
 * PUT … 並び順の保存（{"items":["info","logout",...]}）
 *
 * ユーザーが変更できるのは項目の選択と並び順だけ。表示名・アイコン・リンク先は
 * AccountMenuCatalog の固定値を使う。TOTP 未認証でもログイン済みなら許可する。
 */
final class AccountMenuController
{
	use ApiAuth;

	#[Route('/api/act/account-menu', name: 'api.act.account-menu', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = self::guard(false);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user();
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		return Response::json(self::payload((string) $user['id'], (int) $user['role']));
	}

	#[Route('/api/act/account-menu', name: 'api.act.account-menu.update', methods: ['PUT'])]
	public function update(Request $request): Response
	{
		$guard = self::guard(false);
		if ($guard !== null) {
			return $guard;
		}
		$user = Auth::user();
		if ($user === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$input = Input::jsonArray();
		$rawItems = $input['items'] ?? null;
		if (!is_array($rawItems) || !array_is_list($rawItems)) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}

		$allowed = AccountMenuCatalog::idsForRole((int) $user['role']);
		$items = [];
		foreach ($rawItems as $raw) {
			$id = Input::str($raw);
			if ($id === '' || !in_array($id, $allowed, true) || in_array($id, $items, true)) {
				continue;
			}
			$items[] = $id;
		}
		// 空配列は「アカウントホームへだけ表示」として許可する。
		// 空でないのに有効な ID が1つも無い場合は、入力ミスとして拒否する。
		if ($items === [] && $rawItems !== []) {
			return Response::json(['status' => false, 'code' => 3], 400);
		}

		$userId = (string) $user['id'];
		if (!AccountMenuRepository::save($userId, $items)) {
			return Response::json(['status' => false, 'code' => 4], 400);
		}

		return Response::json(self::payload($userId, (int) $user['role']));
	}

	/**
	 * クライアントへ返すカタログ・並び順・既定値。
	 *
	 * @return array{status:bool,catalog:list<array{id:string,label:string,icon:string,href:string,action:string,badge:bool}>,items:list<string>,defaults:list<string>}
	 */
	private static function payload(string $userId, int $role): array
	{
		$adminBadge = $role >= 3 && AdminBadge::hasAny($userId);
		$catalog = [];
		foreach (AccountMenuCatalog::forRole($role) as $item) {
			$catalog[] = [
				'id' => $item['id'],
				'label' => $item['label'],
				'icon' => $item['icon'],
				'href' => $item['action'] === 'logout' ? '' : url($item['route']),
				'action' => $item['action'],
				'badge' => $item['id'] === 'admin' && $adminBadge,
			];
		}

		$allowed = array_map(
			static function (array $item): string {
				return $item['id'];
			},
			$catalog
		);
		$defaults = AccountMenuCatalog::defaultsForRole($role);
		$saved = AccountMenuRepository::items($userId);
		$items = [];
		if ($saved === null) {
			$items = $defaults;
		} else {
			foreach ($saved as $id) {
				if (in_array($id, $allowed, true) && !in_array($id, $items, true)) {
					$items[] = $id;
				}
			}
		}

		return [
			'status' => true,
			'catalog' => $catalog,
			'items' => $items,
			'defaults' => $defaults,
		];
	}
}
