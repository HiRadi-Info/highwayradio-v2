<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;
use App\Support\Auth;
use App\View\View;

/**
 * 予備調査ページ（V1 src/router/Account/Check.php 相当）。
 *
 * /account/check          … 地図（#map）
 * /account/check/add      … 新規登録フォーム
 * /account/check/edit     … 編集フォーム（?id= は JS が /api/detail から取得）
 */
final class CheckController
{
	#[Route('/account/check', name: 'account.check', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		return View::render('pages/account/check/index', [
			'title' => '予備調査',
			'show_title' => true,
			'page_scripts' => self::scripts(),
		]);
	}

	#[Route('/account/check/add', name: 'account.check.add', methods: ['GET'])]
	public function add(Request $request): Response
	{
		return $this->form(false);
	}

	#[Route('/account/check/edit', name: 'account.check.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		return $this->form(true);
	}

	/**
	 * 追加・編集フォーム（V1 Check.php の add/edit 分岐相当）。
	 */
	private function form(bool $isEdit): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		return View::render('pages/account/check/form', [
			'title' => $isEdit ? '予備調査 編集' : '予備調査 作成',
			'show_title' => true,
			'is_edit' => $isEdit,
			'form_class' => $isEdit ? 'check-edit-form' : 'check-add-form',
			'submit_icon' => $isEdit ? 'fa-pen' : 'fa-plus',
			'submit_text' => $isEdit ? '更新' : '登録',
			'road_options' => self::roadOptions(),
			'page_scripts' => self::scripts(),
		]);
	}

	/**
	 * @return list<string>
	 */
	private static function scripts(): array
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		return [App::basePath()."/js/".$jsPath."/act.js", App::basePath()."/js/".$jsPath."/line-editor.js"];
	}

	/**
	 * 所属道路セレクトの選択肢（V1 data/public/road_list.csv を読む）。
	 */
	private static function roadOptions(): string
	{
		$roadList = [];
		$csvFile = content_path('public/road_list.csv');
		if (is_file($csvFile)) {
			$handle = fopen($csvFile, 'r');
			if ($handle !== false) {
				while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
					if (count($row) >= 2) {
						$roadList[] = [
							'code' => trim((string) $row[0]),
							'name' => trim((string) $row[1]),
						];
					}
				}
				fclose($handle);
			}
		}

		$options = '<option value="" selected disabled>選択してください...</option>';
		$options .= '<option value="__other__">その他（直接入力）</option>';
		foreach ($roadList as $road) {
			$code = $road['code'];
			$name = $road['name'];
			$numberingUrl = url('api.web.numbering', ['number' => $code]);
			$options .= "\n\t\t\t\t\t<option value=\"" . e($code) . "\" data-name=\"" . e($name) . "\"><img src=\"" . e($numberingUrl) . "\" loading=\"lazy\"> " . e($name) . '</option>';
		}
		return $options;
	}
}
