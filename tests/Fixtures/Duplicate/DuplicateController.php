<?php
declare(strict_types=1);

namespace Tests\Fixtures\Duplicate;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

final class DuplicateController
{
	#[Route('/dup', name: 'dup.one')]
	public function one(Request $request): Response
	{
		return Response::html('one');
	}

	#[Route('/dup', name: 'dup.two')]
	public function two(Request $request): Response
	{
		return Response::html('two');
	}
}
