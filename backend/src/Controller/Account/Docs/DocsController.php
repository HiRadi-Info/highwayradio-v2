<?php
declare(strict_types=1);

namespace App\Controller\Account\Docs;

use App\App;
use App\Config;
use App\Controller\Account\Admin\AdminAccess;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Routing\Route;
use App\Support\Dates;
use App\Support\DocsRenderer;
use App\View\View;

/**
 * 資料編集アカウントページ（role>=1）。
 *
 * - GET /account/docs       … 自分が owner の資料一覧（下書き含む）
 * - GET /account/docs/edit  … 編集フォーム（?id=UUID は owner のみ編集可）
 *
 * 共同投稿者（coauthor）機能はスコープ外。V1 の conpane 資料アプリを通常ページへ移植したもの。
 */
final class DocsController
{
	/** TinyMCE 7 本体（CDN 固定）。head で読み込む。 */
	private const TINYMCE_SCRIPT = "https://cdn.jsdelivr.net/npm/tinymce@7.9.3/tinymce.min.js";

	/** TinyMCE 7 日本語パック（CDN 固定）。TINYMCE_SCRIPT の後に読み込む。 */
	private const TINYMCE_JA_SCRIPT = "https://cdn.jsdelivr.net/npm/tinymce-i18n@26.11.2/langs7/ja.js";

	#[Route('/account/docs', name: 'account.docs', methods: ['GET'])]
	public function index(Request $request): Response
	{
		[$redirect, $user] = AdminAccess::page(1);
		if ($redirect !== null) {
			return $redirect;
		}
		$user ??= [];

		$uid = (string) ($user['id'] ?? '');
		$rows = [];
		foreach (DocsRepository::all(true) as $doc) {
			if ((string) ($doc['owner'] ?? '') !== $uid) {
				continue;
			}
			$id = (string) $doc['id'];
			$title = (string) $doc['title'];
			$status = (string) $doc['status'];
			$published = $status === 'published';
			$rows[] = [
				'id' => $id,
				'title' => $title !== '' ? $title : '(無題)',
				'is_published' => $published,
				'status_label' => match ($status) {
					'published' => '公開',
					'deleted' => '削除済み',
					default => '下書き',
				},
				'updated_at' => Dates::format((string) $doc['updatedAt'], 'Y/m/d H:i'),
				'tags' => $doc['tags'],
				'edit_url' => url('account.docs.edit', ['id' => $id]),
				'public_url' => $published && $title !== '' ? url('docs.show', ['title' => $title]) : '',
			];
		}

		return View::render('pages/account/docs/index', [
			'title' => '資料編集',
			'rows' => $rows,
			'add_url' => url('account.docs.edit'),
			'public_docs_url' => url('docs'),
			'page_scripts' => self::scripts(),
		]);
	}

	#[Route('/account/docs/edit', name: 'account.docs.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		[$redirect, $user] = AdminAccess::page(1);
		if ($redirect !== null) {
			return $redirect;
		}
		$user ??= [];

		$id = $request->queryString('id');
		$doc = null;
		if ($id !== '') {
			$doc = DocsRepository::findById($id);
			if ($doc === null) {
				return self::error(404);
			}
			// V1 docsCanEdit と同じく owner のみ編集可（role>=3 でも他人の資料は不可）
			if ((string) ($doc['owner'] ?? '') !== (string) ($user['id'] ?? '')) {
				return self::error(403);
			}
		}
		$isNew = $doc === null;
		$doc ??= DocsRepository::newDoc($user);

		$docId = (string) $doc['id'];
		// 新規フォームでは保存時に id を送らない（送ると「存在しない資料」の 404 になる）
		$formId = $isNew ? '' : $docId;
		$title = (string) $doc['title'];
		$status = (string) $doc['status'];
		$published = $status === 'published';

		$images = [];
		foreach ($doc['images'] as $name) {
			$name = (string) $name;
			$images[] = [
				'name' => $name,
				'url' => img_cdn_url($docId, $name),
				'is_thumbnail' => (string) $doc['thumbnail'] === $name,
			];
		}

		return View::render('pages/account/docs/edit', [
			'title' => $isNew ? '資料作成' : '資料編集',
			'doc' => [
				'id' => $formId,
				'title' => $title,
				'tags_text' => implode(', ', $doc['tags']),
				'html' => DocsRenderer::editorHtml($doc),
				'images' => $images,
				'thumbnail' => (string) $doc['thumbnail'],
				'status' => $status,
				'is_published' => $published,
				'updated_at' => $isNew ? '' : (string) $doc['updatedAt'],
				'updated_at_display' => $isNew ? '' : Dates::format((string) $doc['updatedAt'], 'Y/m/d H:i'),
				'public_url' => $published && $title !== '' ? url('docs.show', ['title' => $title]) : '',
			],
			'is_new' => $isNew,
			'img_cdn' => rtrim((string) Config::get('img_cdn', ''), '/'),
			'back_url' => url('account.docs'),
			'page_scripts' => self::scripts(),
			'head_scripts' => [self::TINYMCE_SCRIPT, self::TINYMCE_JA_SCRIPT],
		]);
	}

	/**
	 * エラーページ（App の errorResponse と同じ見た目）。
	 */
	private static function error(int $status): Response
	{
		$template = $status === 403 ? 'errors/403' : 'errors/404';
		$title = $status === 403 ? '403 Forbidden' : '404 Not Found';
		return View::render($template, [
			'title' => $title,
			'show_title' => true,
		])->withStatus($status);
	}

	/**
	 * @return list<string>
	 */
	private static function scripts(): array
	{
		$jsPath = Config::isDevelop() ? 'dev' : 'minify';
		return [App::basePath() . '/js/' . $jsPath . '/docs-editor.js'];
	}
}
