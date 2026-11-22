<?php
declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Repository\StationRepository;
use App\Routing\Route;
use App\Support\Dates;

/**
 * /sitemap.xml（V1 src/router.php の RouterMapXml 相当）。
 */
final class SitemapController
{
	#[Route("/sitemap.xml",name: "sitemap",methods: ["GET"])]
	public function index(Request $request): Response
	{
		$basePath = App::basePath();
		// Host ヘッダをそのまま使うとサイトマップに任意のドメインを埋め込めるため、
		// 許可済みホスト以外は既定のホストへフォールバックする（Host ヘッダインジェクション対策）。
		$host = strtolower(trim((string)($request->header("host") ?? "")));
		if($host === "") {
			$host = strtolower(trim((string)$request->server("HTTP_HOST","")));
		}
		$host = (string)preg_replace('/:\d+$/', '', $host);
		if(!App::isAllowedHost($host)) {
			$host = App::siteHost();
		}
		$origin = "https://".$host.$basePath;
		$today = date("Y-m-d");

		$urls = [];
		$urlMaps = [
			"/" => "1.0",
			"/map" => "0.9",
			"/search" => "0.8",
			"/docs" => "0.8",
			"/analyze" => "0.8",
			"/terms" => "0.7",
			"/privacy" => "0.7",
			"/link" => "0.6",
			"/api-docs" => "0.6",
			"/contact" => "0.5",
			"/about-site" => "0.5",
			"/account/benefits" => "0.5",
			"/version" => "0.5",
			"/my" => "0.5",
			"/config-site" => "0.5"
		];
		foreach($urlMaps as $path => $priority) {
			$urls[] = [
				"loc" => $origin.$path,
				"lastmod" => $today,
				"changefreq" => "weekly",
				"priority" => $priority
			];
		}

		foreach(StationRepository::allForSitemap() as $station) {
			$roadCode = (string)($station["road_code"] ?? "");
			$name = (string)($station["name"] ?? "");
			$detailId = $roadCode !== "" ? $roadCode."-".rawurlencode($name) : (string)$station["id"];
			$lastmod = Dates::format($station["updated_at"] ?? null,"Y-m-d");
			$urls[] = [
				"loc" => $origin."/detail/".$detailId,
				"lastmod" => $lastmod !== "" ? $lastmod : $today,
				"changefreq" => "weekly",
				"priority" => "0.8",
			];
		}

		foreach(DocsRepository::all(false) as $doc) {
			$urls[] = [
				"loc" => $origin."/docs/".rawurlencode((string)$doc["title"]),
				"lastmod" => Dates::format((string)$doc["updatedAt"],"Y-m-d") !== "" ? Dates::format((string)$doc["updatedAt"],"Y-m-d") : $today,
				"changefreq" => "weekly",
				"priority" => "0.7",
			];
		}

		$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
		foreach($urls as $url) {
			$xml .= "  <url>\n";
			$xml .= "    <loc>".self::xml((string)$url["loc"])."</loc>\n";
			$xml .= "    <lastmod>".self::xml((string)$url["lastmod"])."</lastmod>\n";
			$xml .= "    <changefreq>".$url["changefreq"]."</changefreq>\n";
			$xml .= "    <priority>".$url["priority"]."</priority>\n";
			$xml .= "  </url>\n";
		}
		$xml .= "</urlset>\n";

		return Response::make($xml,200,["Content-Type" => "application/xml; charset=UTF-8"]);
	}

	private static function xml(string $value): string
	{
		return htmlspecialchars($value, ENT_QUOTES | ENT_XML1,"UTF-8");
	}
}
