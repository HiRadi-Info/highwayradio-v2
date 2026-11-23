<?php
declare(strict_types=1);

namespace App\Controller\Api\Notice;

use App\Http\Request;
use App\Http\Response;
use App\Repository\NoticeAdminRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\NoticeHtml;

/**
 * お知らせ管理 API（V1 src/router/Api/Notice/Admin.php 相当。role>=2）。
 *
 * ?mode=save（JSON ボディ） / ?mode=remove（フォーム or JSON の id）。
 */
final class AdminController
{
	/** 本文のサーバー側上限（文字数。HTML を含む。DBへ入れる前にこの時点で弾く）。 */
	private const MAX_CONTENT_LENGTH = 100000;

	/**
	 * 本文のサーバー側上限（バイト数）。
	 * highwayradio_notice.list.content は V1 共通スキーマの TEXT（最大65,535バイト）なので、
	 * 非strictモードでの無言切断を避けるため余裕を持って60,000バイトで弾く。
	 */
	private const MAX_CONTENT_BYTES = 60000;

	/** @var list<string> */
	private const ALLOWED_TYPES = ['notice', 'alert', 'issue', 'maintenance', 'info', 'warning', 'error', 'success'];

	/** @var list<string> */
	private const ALLOWED_FOR = ['act', 'normal', 'all'];

	#[Route('/api/notice/admin', name: 'api.notice.admin', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		if (!Auth::check()) {
			return Response::json(['status' => false, 'code' => -1], 403);
		}
		$user = Auth::user();
		if ($user === null || (int) ($user['role'] ?? 0) < 2) {
			return Response::json(['status' => false, 'code' => -1], 403);
		}

		return match ($request->queryString('mode')) {
			'save' => $this->save((string) $user['id']),
			'remove' => $this->remove((string) $user['id'], (int) ($user['role'] ?? 0)),
			default => Response::json(['status' => false, 'code' => 99], 400),
		};
	}

	private function save(string $userId): Response
	{
		$input = Input::jsonArray();
		$id = Input::str($input['id'] ?? null);
		$title = Input::str($input['title'] ?? null);
		$type = Input::str($input['type'] ?? null);
		$content = Input::str($input['content'] ?? null);
		$for = Input::str($input['for'] ?? null);

		if (!in_array($for, self::ALLOWED_FOR, true)) {
			$for = 'act';
		}
		if (!in_array($type, self::ALLOWED_TYPES, true)) {
			$type = 'info';
		}
		if ($title === '' || $content === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		// サーバー側の文字数上限（100,000文字）
		if (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
			return Response::json(['status' => false, 'code' => 2], 400);
		}

		// 許可リスト方式でサニタイズしてから保存する（script / iframe / style / on* 等は除去）。
		// サニタイズ後に空になった場合（script だけ等）は保存しない。
		$content = NoticeHtml::sanitize($content);
		if (trim($content) === '') {
			return Response::json(['status' => false, 'code' => 1]);
		}

		// DB の content カラムは TEXT（最大65,535バイト）。超過分は DB 側で無言に
		// 切断され得るため、保存前にバイト数で弾く（日本語で約2万字が目安）。
		if (strlen($content) > self::MAX_CONTENT_BYTES) {
			return Response::json([
				'status' => false,
				'code' => 2,
				'message' => '本文が長すぎます。HTML を含めて 60,000 バイト以内にしてください。',
			], 400);
		}

		try {
			$savedId = NoticeAdminRepository::save($id, $title, $type, $content, $userId, $for);
		} catch (\Throwable $e) {
			error_log('Notice admin save error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}

		// PWA（Web Push）へバックグラウンド通知（V1 pushNoticeToSubscribers 相当・ベストエフォート）。
		// TinyMCE の HTML をそのまま送らず、ブロック要素を区切ってタグを除去したプレーンテキストにする。
		$plainContent = trim((string) preg_replace(
			'/[ \t]+/u',
			' ',
			strip_tags((string) preg_replace('~</(?:p|h[2-4]|li|tr|blockquote|pre)>~i', ' ', $content)),
		));
		self::pushToSubscribers([
			'id' => $savedId,
			'title' => $title,
			'type' => $type,
			'content' => $plainContent,
		]);

		return Response::json(['status' => true, 'code' => 0, 'id' => $savedId]);
	}

	/**
	 * Web Push 通知（V1 pushNoticeToSubscribers）。Push 未実装・失敗時も保存結果には影響させない。
	 *
	 * @param array<string,string> $payload
	 */
	private static function pushToSubscribers(array $payload): void
	{
		if (!class_exists(\App\Support\Push::class)) {
			return;
		}
		try {
			\App\Support\Push::noticeToSubscribers($payload);
		} catch (\Throwable $e) {
			error_log('pushNoticeToSubscribers: ' . $e->getMessage());
		}
	}

	/**
	 * お知らせ削除。管理者（role>=3）は全件、それ以外は自分の投稿のみ削除できる。
	 */
	private function remove(string $userId, int $role): Response
	{
		$id = $_POST['id'] ?? null;
		if (!is_string($id)) {
			$input = Input::jsonArray();
			$id = $input['id'] ?? null;
		}
		if (!is_string($id) || $id === '') {
			return Response::json(['status' => false]);
		}

		try {
			$notice = NoticeAdminRepository::find($id);
			if ($notice === null) {
				return Response::json(['status' => false, 'code' => 1], 404);
			}
			// 管理者（role>=3）以外は、自分が作成したお知らせのみ削除可能
			if ($role < 3 && (string) ($notice['user'] ?? '') !== $userId) {
				return Response::json([
					'status' => false,
					'code' => -2,
					'error' => '作成者のみ削除できます',
				], 403);
			}
			NoticeAdminRepository::remove($id);
		} catch (\Throwable $e) {
			error_log('Notice admin remove error: ' . $e->getMessage());
			return Response::json(['status' => false]);
		}
		return Response::json(['status' => true]);
	}
}
