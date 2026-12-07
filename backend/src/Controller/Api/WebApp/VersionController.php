<?php
declare(strict_types=1);

namespace App\Controller\Api\WebApp;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

final class VersionController {
	#[Route("/api/web-app/version",name: "api.webapp.version",methods: ["GET"])]
	public function __invoke(Request $request): Response {
		$versionFile = content_path("internal/WindowsApps.ver");
		$version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : null;

		return Response::json(["status" => true,"data" => $version],200);
	}
}