<?php
declare(strict_types=1);

namespace App\Support;

/**
 * アカウントメニューに追加できる項目のカタログ。
 *
 * 表示名・アイコン・リンク先はここで固定する。ユーザーが保存できるのは
 * 「どの項目を、どの順番で表示するか」だけにする。
 */
final class AccountMenuCatalog
{
	/**
	 * ユーザーに提示する順序（select の並び順）。
	 *
	 * @var array<string,array{id:string,label:string,icon:string,route:string,action:string,min_role:int}>
	 */
	private const ITEMS = [
		'survey' => [
			'id' => 'survey',
			'label' => '現地調査',
			'icon' => 'upload',
			'route' => 'account.survey',
			'action' => '',
			'min_role' => 0,
		],
		'check' => [
			'id' => 'check',
			'label' => '予備調査',
			'icon' => 'list-check',
			'route' => 'account.check',
			'action' => '',
			'min_role' => 0,
		],
		'docs' => [
			'id' => 'docs',
			'label' => '資料編集',
			'icon' => 'file-text',
			'route' => 'account.docs',
			'action' => '',
			'min_role' => 1,
		],
		'info' => [
			'id' => 'info',
			'label' => 'ユーザー情報',
			'icon' => 'id-badge',
			'route' => 'account.info',
			'action' => '',
			'min_role' => 0,
		],
		'point' => [
			'id' => 'point',
			'label' => 'ポイント管理',
			'icon' => 'coins',
			'route' => 'account.point',
			'action' => '',
			'min_role' => 0,
		],
		'admin' => [
			'id' => 'admin',
			'label' => '管理パネル',
			'icon' => 'tools',
			'route' => 'account.admin',
			'action' => '',
			'min_role' => 3,
		],
		'notice-admin' => [
			'id' => 'notice-admin',
			'label' => 'お知らせ管理',
			'icon' => 'send',
			'route' => 'account.notice.admin',
			'action' => '',
			'min_role' => 2,
		],
		'notice' => [
			'id' => 'notice',
			'label' => 'お知らせ',
			'icon' => 'info-circle',
			'route' => 'account.notice',
			'action' => '',
			'min_role' => 0,
		],
		'help' => [
			'id' => 'help',
			'label' => 'ヘルプ',
			'icon' => 'question-mark',
			'route' => 'account.help',
			'action' => '',
			'min_role' => 0,
		],
		'logout' => [
			'id' => 'logout',
			'label' => 'ログアウト',
			'icon' => 'logout',
			'route' => '',
			'action' => 'logout',
			'min_role' => 0,
		],
		'favorites' => [
			'id' => 'favorites',
			'label' => 'お気に入り',
			'icon' => 'star',
			'route' => 'account.info.favorites',
			'action' => '',
			'min_role' => 0,
		],
		'contribution' => [
			'id' => 'contribution',
			'label' => '貢献度',
			'icon' => 'chart-column',
			'route' => 'account.info.graph',
			'action' => '',
			'min_role' => 0,
		],
		'notifications' => [
			'id' => 'notifications',
			'label' => '通知',
			'icon' => 'bell',
			'route' => 'account.info.notifications',
			'action' => '',
			'min_role' => 0,
		],
		'security' => [
			'id' => 'security',
			'label' => 'セキュリティ',
			'icon' => 'shield-half',
			'route' => 'account.info.security',
			'action' => '',
			'min_role' => 0,
		],
	];

	/**
	 * 指定ロールで追加できる項目の一覧。
	 *
	 * @return list<array{id:string,label:string,icon:string,route:string,action:string,min_role:int}>
	 */
	public static function forRole(int $role): array
	{
		return array_values(array_filter(
			self::ITEMS,
			static function (array $item) use ($role): bool {
				return $item['min_role'] <= $role;
			}
		));
	}

	/**
	 * 指定ロールで追加できる項目 ID の一覧。
	 *
	 * @return list<string>
	 */
	public static function idsForRole(int $role): array
	{
		return array_map(
			static function (array $item): string {
				return $item['id'];
			},
			self::forRole($role)
		);
	}

	/**
	 * 保存設定が無いユーザーの既定メニュー（現在のアカウントメニュー相当）。
	 *
	 * @return list<string>
	 */
	public static function defaultsForRole(int $role): array
	{
		$ids = ['info'];
		if ($role >= 3) {
			$ids[] = 'admin';
		}
		if ($role >= 2) {
			$ids[] = 'notice-admin';
		}
		$ids[] = 'logout';
		return $ids;
	}
}
