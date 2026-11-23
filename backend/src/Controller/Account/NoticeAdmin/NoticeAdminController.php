<?php
declare(strict_types=1);

namespace App\Controller\Account\NoticeAdmin;

use App\App;
use App\Config;
use App\Controller\Account\Admin\AdminAccess;
use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeAdminRepository;
use App\Routing\Route;
use App\Support\Dates;
use App\Support\NoticeHtml;
use App\View\View;

/**
 * お知らせ管理（V1 src/router/Account/Notice/Admin.php。role>=2）。
 */
final class NoticeAdminController
{
	/** TinyMCE 7 本体（CDN 固定）。head で通常読み込みする。 */
	private const TINYMCE_SCRIPT = "https://cdn.jsdelivr.net/npm/tinymce@7.9.3/tinymce.min.js";

	/** TinyMCE 7 日本語パック（CDN 固定）。TINYMCE_SCRIPT の後に読み込む。 */
	private const TINYMCE_JA_SCRIPT = "https://cdn.jsdelivr.net/npm/tinymce-i18n@26.11.2/langs7/ja.js";

	/** @var array<string,string> */
	private const TYPE_LABELS = [
		'notice' => 'お知らせ',
		'alert' => '警告',
		'issue' => '障害',
		'maintenance' => 'メンテナンス',
	];

	/** @var array<string,string> */
	private const FOR_LABELS = [
		'act' => 'アカウント向け',
		'normal' => '一般公開',
		'all' => '全員',
	];

	#[Route('/account/notice/admin', name: 'account.notice.admin', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $currentUser] = AdminAccess::page(2);
		if ($redirect !== null) {
			return $redirect;
		}

		$currentUserId = (string) ($currentUser['id'] ?? '');
		// 管理者（role>=3）は全件、それ以外は自分が作成したお知らせのみ削除できる
		$canDeleteAll = (int) ($currentUser['role'] ?? 0) >= 3;

		$rows = [];
		foreach (NoticeAdminRepository::listAll() as $notice) {
			$for = (string) ($notice['for'] ?? 'act');
			$owner = (string) ($notice['user'] ?? '');
			$rows[] = [
				'id' => (string) $notice['id'],
				'type_label' => self::TYPE_LABELS[(string) ($notice['type'] ?? '')] ?? '📢',
				'for_html' => match ($for) {
					'normal' => '<span class="badge status-0">一般公開</span>',
					'all' => '<span class="badge status-3">全員</span>',
					default => '<span class="badge data--1">アカウント</span>',
				},
				'title' => (string) ($notice['title'] ?? ''),
				'updated_at' => Dates::format((string) ($notice['updated_at'] ?? ''), 'Y/m/d H:i'),
				'edit_url' => url('account.notice.admin.edit', ['id' => (string) $notice['id']]),
				'can_delete' => $canDeleteAll || ($owner !== '' && $owner === $currentUserId),
			];
		}

		return View::render('pages/account/notice-admin/index', [
			'title' => 'お知らせ管理',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'rows' => $rows,
			'add_url' => url('account.notice.admin.add'),
		]);
	}

	#[Route('/account/notice/admin/add', name: 'account.notice.admin.add', methods: ['GET'])]
	public function add(Request $request): Response
	{
		[$redirect] = AdminAccess::page(2);
		if ($redirect !== null) {
			return $redirect;
		}
		return $this->renderForm(null, false);
	}

	#[Route('/account/notice/admin/edit', name: 'account.notice.admin.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		[$redirect] = AdminAccess::page(2);
		if ($redirect !== null) {
			return $redirect;
		}

		$id = $request->queryString('id');
		$notice = $id !== '' ? NoticeAdminRepository::find($id) : null;
		return $this->renderForm($notice, true);
	}

	/**
	 * 作成・編集フォーム（V1 Admin.php add/edit）。
	 *
	 * @param array<string,mixed>|null $notice
	 */
	private function renderForm(?array $notice, bool $isEdit): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$notice ??= ['id' => '', 'title' => '', 'type' => 'info', 'content' => '', 'for' => 'act'];
		$type = (string) ($notice['type'] ?? 'info');
		$for = (string) ($notice['for'] ?? 'act');

		$typeOptions = [];
		foreach (self::TYPE_LABELS as $value => $label) {
			$typeOptions[] = [
				'value' => $value,
				'label' => $label,
				'selected' => $type === $value,
			];
		}

		$forOptions = [];
		foreach (self::FOR_LABELS as $value => $label) {
			$forOptions[] = [
				'value' => $value,
				'label' => $label,
				'selected' => $for === $value,
			];
		}

		$formTitle = $isEdit ? 'お知らせ編集' : 'お知らせ作成';

		return View::render('pages/account/notice-admin/form', [
			'title' => 'お知らせ管理 - ' . $formTitle,
			'page_scripts' => [
				App::basePath()."/js/".$jsPath."/act.js",
				App::basePath()."/js/".$jsPath."/notice-admin.js",
			],
			// TinyMCE はフォーム画面のみ読み込む（一覧 index では不要）。
			'head_scripts' => [self::TINYMCE_SCRIPT, self::TINYMCE_JA_SCRIPT],
			'form_title' => $formTitle,
			'notice' => [
				'id' => (string) ($notice['id'] ?? ''),
				'title' => (string) ($notice['title'] ?? ''),
				'type' => $type,
				// 旧プレーンテキストは nl2br(e()) で HTML 化し、HTML はサニタイズしてエディタに渡す
				'content' => NoticeHtml::toHtml((string) ($notice['content'] ?? '')),
				'for' => $for,
			],
			'type_options' => $typeOptions,
			'for_options' => $forOptions,
			'back_url' => url('account.notice.admin'),
		]);
	}
}
