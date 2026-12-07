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
 * 問い合わせ一覧・表示・返信・削除（V1 src/router/Account/Admin.php contact / contact-view / sendReply / deleteContact）。
 */
final class ContactController
{
	#[Route('/account/admin/contact', name: 'account.admin.contact', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}

		$result = AdminRepository::contactFiles(
			$request->queryString('sort', 'time'),
			strtoupper($request->queryString('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
			max(1, $request->queryInt('page', 1)),
		);

		$rows = [];
		foreach ($result['items'] as $row) {
			$rows[] = [
				'name' => $row['name'],
				'encoded_name' => urlencode($row['name']),
				'view_url' => url('account.admin.contact.view', ['file' => $row['name']]),
				'contact_name' => $row['contact_name'],
				'contact_date' => $row['date'],
				'ip' => $row['ip'],
				'saved_at' => date('Y/m/d H:i', $row['time']),
			];
		}

		$nameArrow = $result['sort'] === 'name' ? ($result['order'] === 'ASC' ? ' ▲' : ' ▼') : '';
		$dateArrow = $result['sort'] === 'time' ? ($result['order'] === 'ASC' ? ' ▲' : ' ▼') : '';
		$toggleNameOrder = ($result['sort'] === 'name' && $result['order'] === 'ASC') ? 'DESC' : 'ASC';
		$toggleTimeOrder = ($result['sort'] === 'time' && $result['order'] === 'ASC') ? 'DESC' : 'ASC';

		$response = View::render('pages/account/admin/contact', [
			'title' => '管理パネル - 問い合わせ一覧',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'sort' => $result['sort'],
			'order' => $result['order'],
			'page' => $result['page'],
			'total_pages' => $result['total_pages'],
			'total' => $result['total'],
			'query_string' => http_build_query(['sort' => $result['sort'], 'order' => $result['order']]),
			'rows' => $rows,
			'name_arrow' => $nameArrow,
			'date_arrow' => $dateArrow,
			'toggle_name_order' => $toggleNameOrder,
			'toggle_time_order' => $toggleTimeOrder,
		]);
		if ($admin !== null) {
			AdminBadge::markSeen((string) $admin['id'], AdminBadge::CONTACT);
		}
		return $response;
	}

	#[Route('/account/admin/contact/view', name: 'account.admin.contact.view', methods: ['GET'])]
	public function view(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}
		if ($admin === null) {
			return Response::redirect(App::basePath() . '/account');
		}

		$file = $request->queryString('file');
		if ($file === '') {
			return $this->renderState('ファイルが指定されていません。');
		}

		$content = AdminRepository::contactContent($file);
		if ($content === null) {
			return $this->renderState('指定された問い合わせが見つかりません。');
		}

		$email = AdminRepository::field($content, 'Email', '');
		$name = AdminRepository::field($content, 'Name', '');
		$noticeTitle = AdminRepository::field($content, 'Title', '');

		return View::render('pages/account/admin/contact-view', [
			'title' => '管理パネル - 問い合わせ表示',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => null,
			'encoded_name' => urlencode(basename($file)),
			'content' => $content,
			'reply' => $email !== '' ? [
				'email' => $email,
				'name' => $name,
				'title' => $noticeTitle,
				'admin_name' => (string) ($admin['name'] ?? ''),
				'role_label' => AdminPresenter::roleLabel((int) ($admin['role'] ?? 0)),
			] : null,
		]);
	}

	/**
	 * 問い合わせへの返信（V1 Admin.php sendReply）。V1 と同じ JSON を返す。
	 */
	#[Route('/account/admin/sendReply', name: 'account.admin.send-reply', methods: ['POST'])]
	public function sendReply(Request $request): Response
	{
		[$redirect, $admin] = AdminAccess::page();
		if ($redirect !== null) {
			return $redirect;
		}
		if ($admin === null) {
			return Response::json(['status' => false, 'code' => 403]);
		}

		$input = Input::jsonArray();
		$file = Input::str($input['file'] ?? null);
		$subject = Input::str($input['subject'] ?? null);
		$body = Input::str($input['body'] ?? null);
		if ($file === '' || $subject === '' || $body === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		// JSON ボディ経由のため、urlencode された名前をデコードしてから basename する（V1 と同じ）
		$safeFile = basename(urldecode($file));
		$rawContent = AdminRepository::contactContent($safeFile);
		if ($rawContent === null) {
			return Response::json(['status' => false, 'code' => 2]);
		}

		$replyEmail = AdminRepository::field($rawContent, 'Email', '');
		$replyName = AdminRepository::field($rawContent, 'Name', '');
		if ($replyEmail === '' || filter_var($replyEmail, FILTER_VALIDATE_EMAIL) === false) {
			return Response::json(['status' => false, 'code' => 3]);
		}

		$adminName = (string) ($admin['name'] ?? '');
		$roleLabel = AdminPresenter::roleLabel((int) ($admin['role'] ?? 0));
		$replyLog = "\n\n[Reply]\nDate: " . date('Y-m-d H:i:s')
			. "\nBy: " . $adminName
			. "\nSubject: " . $subject
			. "\n" . $body;
		if (AdminRepository::appendContactReply($safeFile, $replyLog)) {
			// 自分の返信で自分に新着バッジが出ないよう、返信した管理者の既読時刻を更新する
			AdminBadge::markSeen((string) ($admin['id'] ?? ''), AdminBadge::CONTACT);
		}

		$sent = AdminRepository::sendContactReply($replyEmail, $replyName, $subject, $body, $adminName, $roleLabel);
		if (!$sent) {
			// V1 は送信失敗時も HTTP 200 で code 500 の JSON を返す
			return Response::json(['status' => false, 'code' => 500]);
		}
		return Response::json(['status' => true, 'code' => 0]);
	}

	/**
	 * 問い合わせ削除（V1 Admin.php deleteContact）。
	 */
	#[Route('/account/admin/deleteContact', name: 'account.admin.delete-contact', methods: ['POST'])]
	public function deleteContact(Request $request): Response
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

		$safeFile = basename(urldecode($file));
		if (AdminRepository::contactContent($safeFile) === null) {
			return Response::json(['status' => false, 'code' => 2]);
		}
		if (AdminRepository::deleteContact($safeFile)) {
			return Response::json(['status' => true, 'code' => 0]);
		}
		error_log('[AdminContact] unlink failed: ' . $safeFile . '.txt');
		return Response::json(['status' => false, 'code' => 500]);
	}

	private function renderState(string $message): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		return View::render('pages/account/admin/contact-view', [
			'title' => '管理パネル - 問い合わせ表示',
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
			'error' => $message,
			'encoded_name' => '',
			'content' => '',
			'reply' => null,
		]);
	}
}
