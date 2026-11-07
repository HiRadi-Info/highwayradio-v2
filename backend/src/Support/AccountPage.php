<?php
declare(strict_types=1);

namespace App\Support;

use App\Http\Response;
use App\View\View;

/**
 * アカウントページ共通シェル（左サイドバー + 右パネル）。
 * V1 src/router/Account/Info.php の layout() 相当。
 *
 * 使い方:
 *   return AccountPage::render('pages/account/info/home', 'アカウント - ユーザー情報', 'home', [...]);
 */
final class AccountPage
{
	/**
	 * @param array<string,mixed> $data
	 */
	public static function render(string $template, string $title, string $active, array $data = []): Response
	{
		// V1 と同じく外部 user_id（例 test-account）を使う（内部 UUID は /user/{user_id} で引けない）
		$externalId = '';
		if (isset($data['user']) && is_array($data['user']) && isset($data['user']['user_id'])) {
			$externalId = (string) $data['user']['user_id'];
		} else {
			$current = Auth::user();
			$externalId = is_array($current) ? (string) ($current['user_id'] ?? '') : '';
		}
		$contentData = $data;
		$contentData['active'] = $active;
		$contentData['account_user_id'] = $externalId;
		$content = View::partial($template, $contentData);

		return View::render('pages/account/shell', [
			'title' => $title,
			// V1 のアカウントページは titleFlag=true で h1 を出していた（呼び出し側で false も指定可能）
			'show_title' => (bool) ($data['show_title'] ?? true),
			'active' => $active,
			'account_user_id' => $externalId,
			'account_content' => $content,
		] + $data);
	}
}