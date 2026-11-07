<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

/**
 * モバイルPWA（/app/mobile/）へのリダイレクト。
 */
final class MobileAppController
{
	#[Route('/app/mobile', name: 'app.mobile', methods: ['GET'])]
	public function index(Request $request): Response
	{
		return Response::redirect(rtrim(\App\App::basePath(), '/') . '/app/mobile/', 301);
	}
}
