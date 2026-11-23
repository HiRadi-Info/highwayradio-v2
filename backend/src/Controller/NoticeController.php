<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\Auth;
use App\Support\Dates;
use App\Support\NoticePresenter;
use App\Support\Uuid;
use App\View\View;
use Throwable;

/**
 * お知らせ（docs/CONTRACT.md §6.9）。
 *
 * - /notice          … 一般公開のお知らせ一覧（各お知らせは /notice/{id} へリンク）
 * - /notice/{id}     … お知らせ詳細（モーダルではなく専用ページ）
 */
final class NoticeController
{
	#[Route('/notice', name: 'notice', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$notices = [];
		try {
			$notices = NoticePresenter::items(NoticeRepository::allPublic());
		} catch (Throwable $e) {
			error_log('Notice error: ' . $e->getMessage());
		}

		return View::render('pages/notice', [
			'title' => 'お知らせ',
			'notices' => $notices,
		]);
	}

	#[Route('/notice/{id}', name: 'notice.show', methods: ['GET'])]
	public function show(Request $request, string $id): Response
	{
		$id = trim($id);
		if (!Uuid::isValid($id)) {
			throw new RouteNotFoundException('お知らせが見つかりません: ' . $id);
		}

		$notice = null;
		try {
			$notice = NoticeRepository::findAnyById($id);
		} catch (Throwable $e) {
			error_log('Notice show error: ' . $e->getMessage());
		}
		if ($notice === null) {
			throw new RouteNotFoundException('お知らせが見つかりません: ' . $id);
		}

		$for = (string) ($notice['for'] ?? 'act');
		if (!in_array($for, ['act', 'normal', 'all'], true)) {
			$for = 'act';
		}
		// アカウント向けのお知らせはログイン必須（一般公開・全員は誰でも閲覧可）
		if ($for === 'act' && !Auth::check()) {
			return Response::redirect(Auth::loginUrl());
		}

		return View::render('pages/notice-show', [
			'title' => (string) ($notice['title'] ?? 'お知らせ'),
			'notice' => [
				'id' => $id,
				'title' => (string) ($notice['title'] ?? ''),
				'type_label' => NoticePresenter::typeLabel((string) ($notice['type'] ?? '')),
				'for_label' => match ($for) {
					'normal' => '一般公開',
					'all' => '全員',
					default => 'アカウント向け',
				},
				'date' => Dates::format($notice['updated_at'] ?? null, 'Y/m/d H:i'),
				'html' => NoticePresenter::bodyHtml((string) ($notice['content'] ?? '')),
			],
			'back_url' => $for === 'act' ? url('account.notice') : url('notice'),
			'back_label' => $for === 'act' ? 'アカウントのお知らせへ戻る' : 'お知らせ一覧へ戻る',
		]);
	}
}
