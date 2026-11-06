<?php
declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Data\PrefData;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\ApiDocs;
use App\Support\BenefitsHtml;
use App\View\View;

/**
 * 移行済みの静的ページ群。
 */
final class StaticPageController
{
	#[Route('/config-site', name: 'config-site', methods: ['GET'])]
	public function configSite(Request $request): Response
	{
		return View::render('pages/config-site', ['title' => 'サイトの仕様・仕組み']);
	}

	#[Route('/api-docs', name: 'api-docs', methods: ['GET'])]
	public function apiDocs(Request $request): Response
	{
		return View::render('pages/api-docs', [
			'title' => 'APIドキュメント',
			'api_html' => ApiDocs::html(),
		]);
	}

	#[Route('/account/benefits', name: 'account-benefits', methods: ['GET'])]
	public function accountBenefits(Request $request): Response
	{
		return View::render('pages/account-benefits', [
			'title' => 'アカウントの利点',
			'cta' => BenefitsHtml::cta(),
			'rows' => BenefitsHtml::rows(),
		]);
	}

	#[Route('/app/windows', name: 'app-windows', methods: ['GET'])]
	public function appWindows(Request $request): Response
	{
		$versionFile = content_path('internal/WindowsApps.ver');
		$version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : 'latest';
		if ($version === '') {
			$version = 'latest';
		}
		$downloadUrl = 'https://github.com/sagashi0120/1620kHz_Windows_App/releases/download/'
			. rawurlencode($version) . '/1620kHz-Windows-App.exe';
		return View::render('pages/app-windows', [
			'title' => 'Windows アプリ',
			'version' => $version,
			'download_url' => $downloadUrl,
		]);
	}

	#[Route('/discord', name: 'discord', methods: ['GET'])]
	public function discord(Request $request): Response
	{
		return View::render('pages/discord', [
			'title' => 'Discord',
			'theme' => App::isDark($request) ? 'dark' : 'light',
		]);
	}

	#[Route('/logo', name: 'logo', methods: ['GET'])]
	public function logo(Request $request): Response
	{
		return View::render('pages/logo', ['title' => 'ロゴ']);
	}

	#[Route('/logo/highway', name: 'logo-highway', methods: ['GET'])]
	public function logoHighway(Request $request): Response
	{
		return View::render('pages/logo-highway', ['title' => 'ロゴ - 各高速道路会社']);
	}

	#[Route('/beta', name: 'beta', methods: ['GET'])]
	public function beta(Request $request): Response
	{
		return View::render('pages/beta', ['title' => 'β機能']);
	}

	#[Route('/web/numbering', name: 'web-numbering', methods: ['GET'])]
	public function webNumbering(Request $request): Response
	{
		$options = '';
		foreach (PrefData::all() as $code => $name) {
			$options .= '<option value="' . e((string) $code) . '">' . e($name) . "</option>\n";
		}
		return View::render('pages/web-numbering', [
			'title' => 'ナンバリングジェネレーター',
			'pref_options' => $options,
		]);
	}
}
