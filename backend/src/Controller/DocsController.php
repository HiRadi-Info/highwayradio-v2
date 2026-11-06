<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Routing\Route;
use App\Routing\RouteNotFoundException;
use App\Support\Dates;
use App\Support\DocsRenderer;
use App\Support\Toc;
use App\View\View;

/**
 * 資料（docs/CONTRACT.md §6.6 / §6.7）。
 * データ源は content_path('internal/docs/*.json')。
 */
final class DocsController
{
	#[Route('/docs', name: 'docs', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$docs = DocsRepository::all(false);

		$cards = [];
		foreach ($docs as $doc) {
			$cards[] = $this->card($doc);
		}

		return View::render('pages/docs/index', [
			'title' => '資料',
			'docs' => $cards,
			'tags' => $this->tags($docs),
		]);
	}

	#[Route('/docs/{title}', name: 'docs.show', methods: ['GET'])]
	public function show(Request $request, string $title): Response
	{
		$doc = DocsRepository::findByTitle($title);
		if ($doc === null) {
			$old = DocsRepository::findByOldTitle($title);
			if ($old !== null && $old['status'] !== 'deleted') {
				return Response::redirect(url('docs.show', ['title' => (string) $old['title']]), 301);
			}
			throw new RouteNotFoundException('資料が見つかりません: ' . $title);
		}

		$html = DocsRenderer::render((string) $doc['markdown'], $doc);
		$tocHtml = Toc::build($html);

		$related = [];
		foreach (DocsRepository::all(false) as $other) {
			if ($other['id'] === $doc['id']) {
				continue;
			}
			$related[] = $this->card($other);
			if (count($related) >= 4) {
				break;
			}
		}

		$docId = (string) $doc['id'];
		$docTitle = (string) $doc['title'];

		return View::render('pages/docs/show', [
			'title' => $docTitle,
			'doc' => [
				'id' => $docId,
				'title' => $docTitle,
				'html' => $html,
				'toc_html' => $tocHtml,
				'tags' => $doc['tags'],
				'updated_at' => Dates::format((string) $doc['updatedAt']),
				'author_name' => (string) ($doc['ownerName'] !== '' ? $doc['ownerName'] : $doc['updatedByName']),
				'like_count' => DocsRepository::likeCount($docId),
				'thumbnail_url' => DocsRenderer::thumbnailUrl($doc) ?? '',
				'url' => url('docs.show', ['title' => $docTitle]),
			],
			'related' => $related,
		]);
	}

	/**
	 * docsCard（docs/CONTRACT.md §6.0）。
	 *
	 * @param array<string,mixed> $doc
	 * @return array<string,mixed>
	 */
	private function card(array $doc): array
	{
		$docId = (string) $doc['id'];
		$title = (string) $doc['title'];

		return [
			'id' => $docId,
			'title' => $title,
			'url' => url('docs.show', ['title' => $title]),
			'excerpt' => DocsRenderer::excerpt($doc),
			'thumbnail_url' => DocsRenderer::thumbnailUrl($doc) ?? '',
			'updated_at' => Dates::format((string) $doc['updatedAt']),
			'tags' => $doc['tags'],
			'author_name' => (string) $doc['ownerName'],
			'like_count' => DocsRepository::likeCount($docId),
		];
	}

	/**
	 * タグ一覧（多いい順）。
	 *
	 * @param list<array<string,mixed>> $docs
	 * @return list<string>
	 */
	private function tags(array $docs): array
	{
		$counts = [];
		foreach ($docs as $doc) {
			foreach ($doc['tags'] as $tag) {
				$tag = (string) $tag;
				if ($tag === '') {
					continue;
				}
				$counts[$tag] = ($counts[$tag] ?? 0) + 1;
			}
		}
		arsort($counts);
		return array_keys($counts);
	}
}
