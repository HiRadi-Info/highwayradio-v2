<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Config;
use App\Data\UserRole;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\Support\AdminBadge;
use App\Support\Dates;
use App\View\View;

/**
 * ユーザー管理（V1 src/router/Account/Admin.php users / users/edit）。
 */
final class UsersController
{
	#[Route('/account/admin/users', name: 'account.admin.users', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$search = $request->queryString('search');
		$result = AdminRepository::listUsers(
			$search,
			$request->queryString('sort', 'id'),
			strtoupper($request->queryString('order', 'ASC')) === 'DESC' ? 'DESC' : 'ASC',
			max(1, $request->queryInt('page', 1)),
		);

		$rows = [];
		foreach ($result['items'] as $row) {
			$userId = (string) ($row['user_id'] ?? '');
			$role = UserRole::of((int) ($row['role'] ?? 0));
			$rows[] = [
				'id' => (string) $row['id'],
				'user_id' => $userId,
				'user_url' => url('user', ['user_id' => $userId]),
				'name' => (string) ($row['name'] ?? ''),
				'email' => (string) ($row['email'] ?? ''),
				'point' => (int) ($row['point'] ?? 0),
				'role_icon' => $role[1],
				'role_label' => $role[0],
				'status_html' => AdminPresenter::userStatusBadge((int) ($row['status'] ?? 0)),
				'last_login' => empty($row['last_login']) ? '—' : (Dates::format((string) $row['last_login'], 'Y/m/d H:i') ?: '—'),
				'created_at' => Dates::fromUuid((string) $row['id']) ?? '',
				'edit_url' => url('account.admin.users.edit', ['id' => (string) $row['id']]),
			];
		}

		$query = ['sort' => $result['sort'], 'order' => $result['order']];
		if ($search !== '') {
			$query['search'] = $search;
		}

		$response = View::render('pages/account/admin/users', [
			'title' => '管理パネル - ユーザー管理',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'search' => $search,
			'sort' => $result['sort'],
			'order' => $result['order'],
			'page' => $result['page'],
			'total_pages' => $result['total_pages'],
			'total' => $result['total'],
			'query_string' => http_build_query($query),
			'rows' => $rows,
		]);
		if ($admin !== null) {
			AdminBadge::markSeen((string) $admin['id'], AdminBadge::USERS);
		}
		return $response;
	}

	#[Route('/account/admin/users/edit', name: 'account.admin.users.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}
		if ($admin === null) {
			return Response::redirect(App::basePath() . '/account');
		}

		$id = $request->queryString('id');
		if ($id === '') {
			return $this->renderError('ユーザーIDが指定されていません。');
		}
		if ((string) $admin['id'] === $id) {
			return $this->renderError('自分自身のアカウントは編集することができません。');
		}

		$target = AdminRepository::findUser($id);
		if ($target === null) {
			return $this->renderError('指定されたユーザーが見つかりません。');
		}
		if ((int) $target['role'] >= (int) $admin['role']) {
			return $this->renderError('自分と同等以上の権限を持つユーザーは編集できません。');
		}

		$roles = [
			4 => '管理者',
			3 => 'モデレーター',
			2 => 'データ検査者',
			1 => '情報提供者',
			0 => '利用者',
		];
		if ((int) $admin['role'] === 3) {
			unset($roles[4]);
		}
		$roleOptions = [];
		foreach ($roles as $value => $label) {
			$roleOptions[] = [
				'value' => $value,
				'label' => $label,
				'selected' => (int) $target['role'] === $value,
			];
		}

		$statuses = [
			-2 => 'BAN',
			-1 => '警告',
			0 => '運用中',
			1 => '未認証',
			-4 => '一時停止（不審ログイン）',
		];
		$statusOptions = [];
		foreach ($statuses as $value => $label) {
			$statusOptions[] = [
				'value' => $value,
				'label' => $label,
				'selected' => (int) $target['status'] === $value,
			];
		}

		return View::render('pages/account/admin/users-edit', [
			'title' => '管理パネル - ユーザー編集',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => null,
			'user' => [
				'id' => (string) $target['id'],
				'user_id' => (string) ($target['user_id'] ?? ''),
				'name' => (string) ($target['name'] ?? ''),
				'email' => (string) ($target['email'] ?? ''),
				'point' => (int) ($target['point'] ?? 0),
				'role' => (int) ($target['role'] ?? 0),
				'status' => (int) ($target['status'] ?? 0),
				'ban' => (string) ($target['ban'] ?? ''),
				'created_at' => Dates::fromUuid((string) $target['id']) ?? '—',
				'last_login' => empty($target['last_login']) ? '—' : (Dates::format((string) $target['last_login'], 'Y/m/d H:i') ?: '—'),
				'updated_at' => empty($target['updated_at']) ? '—' : (Dates::format((string) $target['updated_at'], 'Y/m/d H:i') ?: '—'),
				'ban_group_style' => (int) $target['status'] === -2 ? 'block' : 'none',
			],
			'role_options' => $roleOptions,
			'status_options' => $statusOptions,
			'back_url' => url('account.admin.users'),
		]);
	}

	private function renderError(string $message): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		return View::render('pages/account/admin/users-edit', [
			'title' => '管理パネル - ユーザー編集',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => $message,
			'user' => null,
			'role_options' => [],
			'status_options' => [],
			'back_url' => url('account.admin.users'),
		]);
	}
}
