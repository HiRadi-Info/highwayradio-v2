<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Routing\Route;
use App\View\View;
use Parsedown;

/**
 * 静的なページ群（docs/CONTRACT.md §6.10）。
 * terms / privacy / version は Markdown、link / contact はビュー側の静的マークアップ。
 */
final class StaticController
{
	#[Route("/terms",name: "terms",methods: ["GET"])]
	public function terms(Request $request): Response
	{
		return $this->legal("利用規約","public/website/terms.md");
	}

	#[Route("/privacy",name: "privacy",methods: ["GET"])]
	public function privacy(Request $request): Response
	{
		return $this->legal("プライバシーポリシー","public/website/privacy.md");
	}

	#[Route("/version",name: "version",methods: ["GET"])]
	public function version(Request $request): Response
	{
		$intro = "<p>現在は、<strong>".e((string) config("app.version",""))."</strong>です。設定からでも確認可能です。</p>";
		return View::render("pages/static/legal",[
			"title" => "更新履歴",
			"html" => $intro.$this->markdown("public/website/update.md"),
		]);
	}

	#[Route("/link",name: "link",methods: ["GET"])]
	public function link(Request $request): Response
	{
		return View::render("pages/static/link",[
			"title" => "相互リンク",
		]);
	}

	#[Route("/contact",name: "contact",methods: ["GET"])]
	public function contact(Request $request): Response
	{
		return View::render("pages/static/contact",[
			"title" => "お問い合わせ",
		]);
	}

	/**
	 * /about は資料（ハイウェイラジオとは）へ 301。無ければ /about-site へ。
	 */
	#[Route("/about",name: "about",methods: ["GET"])]
	public function about(Request $request): Response
	{
		$doc = DocsRepository::findByTitle("ハイウェイラジオとは");
		if ($doc !== null) {
			return Response::redirect(url("docs.show",["title" => (string) $doc["title"]]),301);
		}
		return Response::redirect(url("about-site"),301);
	}

	#[Route("/info/build",name: "build",methods: ["GET"])]
	public function build(Request $request) {
		return View::render("pages/info/build",[
			"title" => "Build info"
		]);
	}

	private function legal(string $title,string $relativePath): Response
	{
		return View::render("pages/static/legal",[
			"title" => $title,
			"html" => $this->markdown($relativePath),
		]);
	}

	private function markdown(string $relativePath): string
	{
		$file = content_path($relativePath);
		if (!is_file($file)) {
			return "<p>コンテンツを読み込めませんでした。</p>";
		}
		$parsedown = new Parsedown();
		$parsedown->setBreaksEnabled(true);
		return $parsedown->text((string) file_get_contents($file));
	}
}
