<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeRepository;
use App\Routing\Route;
use App\Support\Dates;
use App\Support\NoticePresenter;
use App\View\View;
use Throwable;

/**
 * お知らせ一覧（docs/CONTRACT.md §6.9）。
 */
final class NoticeController
{
	#[Route('/notice', name: 'notice', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$notices = [];
		try {
			foreach (NoticeRepository::allPublic() as $row) {
				$notices[] = [
					'id' => (string) $row['id'],
					'title' => (string) $row['title'],
					'type_label' => NoticePresenter::typeLabel((string) $row['type']),
					'date' => Dates::format($row['updated_at'] ?? null),
					'html' => NoticePresenter::bodyHtml((string) ($row['content'] ?? '')),
				];
			}
		} catch (Throwable $e) {
			error_log('Notice error: ' . $e->getMessage());
		}

		return View::render('pages/notice', [
			'title' => 'お知らせ',
			'notices' => $notices,
		]);
	}
}
