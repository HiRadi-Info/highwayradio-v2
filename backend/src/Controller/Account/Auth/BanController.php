<?php
declare(strict_types=1);

namespace App\Controller\Account\Auth;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\View\View;

/**
 * GET /account/ban（V1 Router\Account\Ban 相当。利用停止理由の表示）。
 */
final class BanController
{
	#[Route("/account/ban",name: "account.ban",methods: ["GET"])]
	public function __invoke(Request $request): Response
	{
		$ban = $_SESSION["ban"] ?? null;
		$banReason = is_string($ban) && $ban !== "" ? $ban : null;
		$jsPath = Config::isDevelop() ? "dev" : "minify";

		return View::render("pages/account/auth/ban",[
			"title" => "アカウント - 利用停止理由",
			"ban_reason" => $banReason,
			"logged_in" => isset($_SESSION["act"]),
			"page_scripts" => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
