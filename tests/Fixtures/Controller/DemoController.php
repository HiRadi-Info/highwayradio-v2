<?php
declare(strict_types=1);

namespace Tests\Fixtures\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

final class DemoController
{
	#[Route('/', name: 'test.home')]
	public function home(Request $request): Response
	{
		return Response::html('home');
	}

	#[Route('/map', name: 'test.map')]
	public function map(Request $request): Response
	{
		return Response::html('map');
	}

	#[Route('/detail/{id}', name: 'test.detail')]
	public function detail(Request $request, string $id): Response
	{
		return Response::html('detail:' . $id);
	}

	#[Route('/docs/{title}', name: 'test.docs')]
	public function docs(Request $request, string $title): Response
	{
		return Response::html('docs:' . $title);
	}

	#[Route('/post/{id}', name: 'test.post', methods: ['POST'])]
	public function post(Request $request, string $id): Response
	{
		return Response::html('post:' . $id);
	}

	#[Route('/user/{id}', name: 'test.user', requirements: ['id' => '[0-9]+'])]
	public function user(Request $request, string $id): Response
	{
		return Response::html('user:' . $id);
	}
}
