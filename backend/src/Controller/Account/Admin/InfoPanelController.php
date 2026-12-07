<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\InfoPanelRepository;
use App\Routing\Route;
use App\View\View;

/**
 * 情報板カスタマイズ（管理パネル）。
 *
 * トップページの「情報板」4枚分の本文（CSV）と見出し（JSON）を編集する。
 */
final class InfoPanelController
{
	#[Route('/account/admin/info-panel', name: 'account.admin.info-panel', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? 'dev' : 'minify';
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$panels = [];
		for ($index = 1; $index <= InfoPanelRepository::PANEL_COUNT; $index++) {
			$panels[$index] = InfoPanelRepository::entries($index);
		}

		$panelData = [];
		foreach ($panels as $index => $entries) {
			$panelData[(string) $index] = $entries;
		}
		$panelJson = json_encode(
			$panelData,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
		);

		$fingerprints = InfoPanelRepository::fingerprints();
		$fingerprintJson = json_encode(
			$fingerprints,
			JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
		);

		return View::render('pages/account/admin/info-panel', [
			'title' => '管理パネル - 情報板カスタマイズ',
			'page_scripts' => [
				App::basePath() . '/js/' . $jsPath . '/act.js',
				App::basePath() . '/js/' . $jsPath . '/info-panel-admin.js',
			],
			'panels' => $panels,
			'titles' => InfoPanelRepository::titles(),
			'icons' => self::iconNames($panels),
			'panel_data_json' => is_string($panelJson) ? $panelJson : '{}',
			'fingerprints_json' => is_string($fingerprintJson) ? $fingerprintJson : '{}',
			'saved' => (string) $request->query('saved', '') === '1',
			'page_url' => url('account.admin.info-panel'),
			'save_url' => url('api.admin.info-panel'),
			'top_url' => url('home') . '#info-board',
		]);
	}

	/**
	 * 選択肢に出すアイコン名（data/img/info/*.svg）。
	 *
	 * 既存 CSV に残っているがファイル名一覧に無い値も、編集できるように候補へ含める。
	 *
	 * @param array<int,list<array{icon:string}>> $panels
	 * @return list<string>
	 */
	private static function iconNames(array $panels): array
	{
		$names = [];
		$files = glob(public_path('data/img/info/*.svg'));
		foreach ($files !== false ? $files : [] as $file) {
			$names[] = basename($file, '.svg');
		}
		foreach ($panels as $entries) {
			foreach ($entries as $entry) {
				$icon = trim((string) ($entry['icon'] ?? ''));
				if ($icon !== '') {
					$names[] = $icon;
				}
			}
		}
		$names = array_values(array_unique($names));
		sort($names, SORT_NATURAL | SORT_FLAG_CASE);
		return $names;
	}
}
