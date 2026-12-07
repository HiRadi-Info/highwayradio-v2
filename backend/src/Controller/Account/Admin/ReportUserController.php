<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AdminRepository;
use App\Routing\Route;
use App\Support\AdminBadge;
use App\Support\Input;
use App\View\View;

/**
 * ユーザー報告の一覧・表示・削除（V1 src/router/Account/Admin.php report/user / report/user/view / reportUserDelete）。
 */
final class ReportUserController
{
	#[Route('/account/admin/report/user', name: 'account.admin.report-user', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$rows = [];
		foreach (AdminRepository::reportFiles() as $file) {
			$rows[] = [
				'name' => $file['name'],
				'encoded_name' => urlencode($file['name']),
				'view_url' => url('account.admin.report-user.view', ['file' => $file['name']]),
				'date' => $file['date'],
				'reporter' => $file['reporter'],
				'reporter_url' => url('user', ['user_id' => $file['reporter']]),
				'target' => $file['target'],
				'target_url' => url('user', ['user_id' => $file['target']]),
				'reason_label' => AdminPresenter::reportReasonLabel($file['reason']),
				'detail_preview' => mb_strimwidth((string) preg_replace('/\s+/', ' ', $file['detail']), 0, 60, '…'),
			];
		}

		$response = View::render('pages/account/admin/report-user', [
			'title' => '管理パネル - ユーザー報告',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'rows' => $rows,
		]);
		if ($admin !== null) {
			AdminBadge::markSeen((string) $admin['id'], AdminBadge::REPORT_USER);
		}
		return $response;
	}

	#[Route('/account/admin/report/user/view', name: 'account.admin.report-user.view', methods: ['GET'])]
	public function view(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$file = $request->queryString('file');
		if ($file === '') {
			return $this->renderState('ファイルが指定されていません。');
		}

		$report = AdminRepository::reportDetail($file);
		if ($report === null) {
			return $this->renderState('指定された報告が見つかりません。');
		}

		return View::render('pages/account/admin/report-user-view', [
			'title' => '管理パネル - ユーザー報告 表示',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => null,
			'encoded_name' => urlencode($report['name']),
			'report' => $report,
			'reason_label' => AdminPresenter::reportReasonLabel($report['reason']),
		]);
	}

	/**
	 * ユーザー報告の削除（V1 Admin.php reportUserDelete）。
	 */
	#[Route('/account/admin/reportUserDelete', name: 'account.admin.report-user-delete', methods: ['POST'])]
	public function delete(Request $request): Response
	{
		[$redirect] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$input = Input::jsonArray();
		$file = Input::str($input['file'] ?? null);
		if ($file === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		// JSON ボディ経由のため、urlencode された名前をデコードしてから basename する
		$safeFile = basename(urldecode($file));
		if (AdminRepository::reportDetail($safeFile) === null) {
			return Response::json(['status' => false, 'code' => 2]);
		}
		if (AdminRepository::deleteReport($safeFile)) {
			return Response::json(['status' => true, 'code' => 0]);
		}
		error_log('[AdminReport] unlink failed: ' . $safeFile . '.txt');
		return Response::json(['status' => false, 'code' => 500]);
	}

	private function renderState(string $message): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		return View::render('pages/account/admin/report-user-view', [
			'title' => '管理パネル - ユーザー報告 表示',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => $message,
			'encoded_name' => '',
			'report' => null,
			'reason_label' => '',
		]);
	}
}
