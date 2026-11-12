<?php
declare(strict_types=1);

namespace App\Repository;

use App\Support\Input;
use App\Support\Uuid;

/**
 * アカウントメニューの表示設定（data/account/{id}/account_menu.json）。
 *
 * 保存するのはカタログ ID の配列（並び順）だけ。
 * 「アカウントホームへ」は常に固定表示のため保存しない。
 */
final class AccountMenuRepository
{
	public const VERSION = 2;

	/**
	 * 保存済みのメニュー ID 一覧。未保存なら null。
	 *
	 * version 1（オブジェクト配列）の設定は、カタログ ID へ移行する。
	 * 旧仕様のカスタム項目・非表示項目はここでは拾わず、呼び出し側で許可 ID に絞る。
	 *
	 * @return list<string>|null
	 */
	public static function items(string $userId): ?array
	{
		if (!Uuid::isValid($userId)) {
			return null;
		}
		$file = content_path('account/' . $userId . '/account_menu.json');
		if (!is_file($file)) {
			return null;
		}
		$data = json_decode((string) @file_get_contents($file), true);
		if (!is_array($data) || !is_array($data['items'] ?? null)) {
			return null;
		}

		$items = [];
		foreach ($data['items'] as $raw) {
			if (is_string($raw)) {
				$id = Input::str($raw);
			} elseif (is_array($raw) && empty($raw['hidden'])) {
				// version 1 の {id, label, icon, href, ...} 形式からの移行
				$id = Input::str($raw['id'] ?? null);
			} else {
				continue;
			}
			if ($id !== '' && !in_array($id, $items, true)) {
				$items[] = $id;
			}
		}
		return $items;
	}

	/**
	 * メニュー ID の並び順を保存する。
	 *
	 * @param array<mixed> $ids
	 */
	public static function save(string $userId, array $ids): bool
	{
		if (!Uuid::isValid($userId)) {
			return false;
		}
		$items = [];
		foreach ($ids as $raw) {
			$id = Input::str($raw);
			if ($id !== '' && !in_array($id, $items, true)) {
				$items[] = $id;
			}
		}

		$dir = content_path('account/' . $userId);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		$json = json_encode(
			['version' => self::VERSION, 'items' => $items],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ($json === false) {
			return false;
		}
		return @file_put_contents($dir . '/account_menu.json', $json, LOCK_EX) !== false;
	}
}
