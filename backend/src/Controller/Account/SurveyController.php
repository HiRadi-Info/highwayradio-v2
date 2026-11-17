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
 * 現地調査ページ（V1 src/router/Account/Survey.php 相当）。
 *
 * /account/survey       … 地図（#survey-map）
 * /account/survey/add   … 新規登録フォーム（?map= 局ID）
 * /account/survey/edit  … 編集フォーム（?id= 調査ID）
 */
final class SurveyController
{
	#[Route('/account/survey', name: 'account.survey', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		return View::render('pages/account/survey/index', [
			'title' => '現地調査',
			'show_title' => true,
			'page_scripts' => self::scripts(),
		]);
	}

	#[Route('/account/survey/add', name: 'account.survey.add', methods: ['GET'])]
	public function add(Request $request): Response
	{
		return $this->form(false, $request->queryString('map'));
	}

	#[Route('/account/survey/edit', name: 'account.survey.edit', methods: ['GET'])]
	public function edit(Request $request): Response
	{
		return $this->form(true, $request->queryString('map'));
	}

	/**
	 * 追加・編集フォーム（V1 Survey.php の add/edit 分岐相当）。
	 */
	private function form(bool $isEdit, string $mapId): Response
	{
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}

		return View::render('pages/account/survey/form', [
			'title' => $isEdit ? '現地調査 編集' : '現地調査 作成',
			'show_title' => true,
			'is_edit' => $isEdit,
			'map_id' => $mapId,
			'form_class' => $isEdit ? 'survey-edit-form' : 'survey-add-form',
			'submit_icon' => $isEdit ? 'fa-pen' : 'fa-plus',
			'submit_text' => $isEdit ? '更新' : '登録',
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
}
