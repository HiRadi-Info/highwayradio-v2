<?php
declare(strict_types=1);

namespace Tests\Fixtures\Advanced;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

final class AdvancedController
{
	#[Route('/articles/{category}/{slug}', name: 'test.advanced.article', requirements: ['category' => '[a-z-]+'])]
	public function article(Request $request, string $category, string $slug): Response
	{
		return Response::html('article:' . $category . ':' . $slug);
	}

	#[Route('/files/{name}/download', name: 'test.advanced.file')]
	public function file(Request $request, string $name): Response
	{
		return Response::html('file:' . $name);
	}

	#[Route('/profiles/{user}', name: 'test.advanced.profile')]
	public function profile(Request $request, string $user): Response
	{
		return Response::html('profile:' . $user);
	}

	#[Route('/items/{id}', name: 'test.advanced.item', methods: ['GET', 'POST'])]
	public function item(Request $request, string $id): Response
	{
		return Response::html('item:' . $id);
	}

	#[Route('/about', name: 'test.advanced.about')]
	public function about(Request $request): Response
	{
		return Response::html('about');
	}

	#[Route('/{slug}', name: 'test.advanced.catch', requirements: ['slug' => '[a-z-]+'])]
	public function catchAll(Request $request, string $slug): Response
	{
		return Response::html('catch:' . $slug);
	}
}
