<?php
declare(strict_types=1);

namespace App\Controller\Api\Docs;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Repository\DocsRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\DocsRenderer;
use App\Support\DocsSanitizer;
use App\Support\Input;

/**
 * /api/docs（V1 src/router/Api/Docs.php 相当）。
 *
 * - GET  ?list=1       … 自分が owner の資料一覧（下書き含む）
 * - GET  ?id=UUID      … 編集用データ（owner のみ）
 * - POST ?type=preview … Markdown プレビュー
 * - POST ?action=save|publish|unpublish|delete
 *
 * 共同投稿者（coauthor）機能はスコープ外のため実装しない。
 */
final class DocsController
{
	private const BODY_MAX = 300000;
	private const HTML_MAX = 500000;
	private const TAG_MAX = 10;
	private const TAG_LEN = 30;
	private const IMAGE_MAX = 100;

	#[Route('/api/docs', name: 'api.docs', methods: ['GET'])]
	public function index(Request $request): Response
	{
		// V1 Api\\Guard::require() 相当。未ログイン・停止/BAN・TOTP未認証は 401。
		if (!Auth::check()) {
			return self::fail(401, -1);
		}
		$user = Auth::user();
		if ($user === null) {
			return self::fail(401, -1);
		}

		// 一覧（?list=1 の有無だけ見る。V1 の isset($_GET["list"]) 相当）
		if ($request->query('list') !== null) {
			$uid = (string) $user['id'];
			$rows = [];
			foreach (DocsRepository::all(true) as $doc) {
				if ((string) ($doc['owner'] ?? '') !== $uid) {
					continue;
				}
				$rows[] = self::summary($doc, $user);
			}
			return Response::json(['status' => true, 'data' => $rows]);
		}

		$doc = DocsRepository::findById($request->queryString('id'));
		if ($doc === null) {
			return self::fail(404, 2);
		}
		if (!self::canEdit($doc, $user)) {
			return self::fail(403, -1);
		}
		return Response::json(['status' => true, 'data' => self::forEditor($doc, $user)]);
	}

	#[Route('/api/docs', name: 'api.docs.post', methods: ['POST'])]
	public function post(Request $request): Response
	{
		// V1 Api\\Guard::require() 相当。未ログイン・停止/BAN・TOTP未認証は 401。
		if (!Auth::check()) {
			return self::fail(401, -1);
		}
		$user = Auth::user();
		if ($user === null) {
			return self::fail(401, -1);
		}

		$input = Input::jsonArray();
		if ($request->queryString('type') === 'preview') {
			return $this->preview($input, $user);
		}

		$action = $request->queryString('action');
		if ($action === '') {
			$action = Input::str($input['action'] ?? '');
		}
		return match ($action) {
			'save' => $this->save($input, $user),
			'publish' => $this->setStatus($input, $user, 'published'),
			'unpublish' => $this->setStatus($input, $user, 'draft'),
			'delete' => $this->delete($input, $user),
			default => self::fail(400, 1),
		};
	}

	/**
	 * Markdown を HTML 化する（role>=1）。
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $user
	 */
	private function preview(array $input, array $user): Response
	{
		if (self::role($user) < 1) {
			return self::fail(403, -1);
		}
		$context = ['id' => Input::str($input['id'] ?? '')];
		if ($context['id'] === '') {
			$context['id'] = 'preview';
		}
		return Response::json([
			'status' => true,
			'html' => DocsRenderer::render(self::text($input['markdown'] ?? ''), $context),
		]);
	}

	/**
	 * 保存（新規は下書き作成）。V1 Docs::save 相当。
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $user
	 */
	private function save(array $input, array $user): Response
	{
		if (self::role($user) < 1) {
			return self::fail(403, -1);
		}

		$id = Input::str($input['id'] ?? '');
		if ($id === '') {
			$doc = DocsRepository::newDoc($user);
		} else {
			$doc = DocsRepository::findById($id);
			if ($doc === null) {
				return self::fail(404, 2);
			}
			if (!self::canEdit($doc, $user)) {
				return self::fail(403, -1);
			}
			// 楽観ロック（V1 と同じく base_updated_at 不一致は 409/code 3）
			$baseAt = Input::str($input['base_updated_at'] ?? '');
			if ($baseAt !== '' && $baseAt !== (string) $doc['updatedAt']) {
				$bySame = (string) ($doc['updatedBy'] ?? '') === (string) $user['id'];
				return self::fail(409, 3, $bySame
					? '別の画面でこの資料が更新されています。最新の内容を確認してください。'
					: '他のユーザーがこの資料を更新しています。最新の内容を確認してください。');
			}
		}

		$rawTitle = array_key_exists('title', $input) ? $input['title'] : ($doc['title'] ?? '');
		$title = DocsRepository::normalizeTitle(self::text($rawTitle));
		$titleError = DocsRepository::titleError($title, $id !== '' ? $id : null);
		if ($titleError !== '') {
			return self::fail(400, 4, $titleError);
		}
		if ($id !== '' && $title !== (string) $doc['title']) {
			$doc['oldTitles'][] = (string) $doc['title'];
			$doc['oldTitles'] = array_values(array_unique(array_filter(
				$doc['oldTitles'],
				static fn (mixed $oldTitle): bool => is_scalar($oldTitle) && (string) $oldTitle !== '',
			)));
		}
		$doc['title'] = $title;
		$doc['tags'] = self::normalizeTags(array_key_exists('tags', $input) ? $input['tags'] : ($doc['tags'] ?? []));
		if (array_key_exists('html', $input)) {
			// TinyMCE（WYSIWYG）からの保存。保存時にサニタイズして html に持たせる。
			$html = mb_substr(self::text($input['html']), 0, self::HTML_MAX);
			$doc['html'] = DocsSanitizer::sanitize($html, (string) $doc['id']);
		} elseif (array_key_exists('markdown', $input)) {
			// 従来クライアント（Markdown テキストエリア）からの保存。html は空にして renderer に markdown を使わせる。
			$doc['markdown'] = mb_substr(self::text($input['markdown']), 0, self::BODY_MAX);
			$doc['html'] = '';
		}

		if (array_key_exists('images', $input)) {
			$images = [];
			foreach (is_array($input['images']) ? $input['images'] : [] as $image) {
				$name = self::text($image);
				if (preg_match('~^[A-Za-z0-9._\-]+\.avif$~', $name) === 1) {
					$images[] = $name;
				}
			}
			$doc['images'] = array_slice(array_values(array_unique($images)), 0, self::IMAGE_MAX);
		}
		if (array_key_exists('thumbnail', $input)) {
			$thumbnail = self::text($input['thumbnail']);
			$doc['thumbnail'] = in_array($thumbnail, $doc['images'], true) ? $thumbnail : '';
		}

		self::touch($doc, $user);
		if (!DocsRepository::saveDoc($doc)) {
			return self::fail(500, 99, '保存に失敗しました');
		}
		return Response::json(['status' => true, 'data' => self::forEditor($doc, $user)]);
	}

	/**
	 * 公開／下書きに戻す。V1 Docs::setStatus 相当。
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $user
	 */
	private function setStatus(array $input, array $user, string $status): Response
	{
		$doc = DocsRepository::findById(Input::str($input['id'] ?? ''));
		if ($doc === null) {
			return self::fail(404, 2);
		}
		if ($status === 'published') {
			if (!self::canEdit($doc, $user)) {
				return self::fail(403, -1);
			}
			if ((string) $doc['title'] === '') {
				return self::fail(400, 4, 'タイトルを入力してください');
			}
			$doc['status'] = 'published';
			if ((string) $doc['publishedAt'] === '') {
				$doc['publishedAt'] = date('Y-m-d H:i:s');
			}
		} else {
			if (!self::canModerate($doc, $user)) {
				return self::fail(403, -1);
			}
			$doc['status'] = 'draft';
		}
		self::touch($doc, $user);
		if (!DocsRepository::saveDoc($doc)) {
			return self::fail(500, 99, '保存に失敗しました');
		}
		return Response::json(['status' => true, 'data' => self::forEditor($doc, $user)]);
	}

	/**
	 * 論理削除（trash へ移動）。V1 Docs::delete 相当。
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $user
	 */
	private function delete(array $input, array $user): Response
	{
		$doc = DocsRepository::findById(Input::str($input['id'] ?? ''));
		if ($doc === null) {
			return self::fail(404, 2);
		}
		if (!self::canModerate($doc, $user)) {
			return self::fail(403, -1);
		}
		if (!DocsRepository::trash($doc)) {
			return self::fail(500, 99, '削除に失敗しました');
		}
		return Response::json(['status' => true, 'id' => (string) $doc['id']]);
	}

	/**
	 * エディタ向けの資料データ（V1 Docs::forEditor 相当）。Upload からも使う。
	 *
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 * @return array<string,mixed>
	 */
	public static function forEditor(array $doc, array $user): array
	{
		$coAuthors = [];
		foreach (is_array($doc['coAuthors'] ?? null) ? $doc['coAuthors'] : [] as $co) {
			if (!is_array($co)) {
				continue;
			}
			$coAuthors[] = [
				'user' => (string) ($co['user'] ?? ''),
				'name' => (string) ($co['name'] ?? ''),
				'userId' => (string) ($co['userId'] ?? ''),
				'status' => (string) ($co['status'] ?? 'pending'),
			];
		}

		return [
			'id' => (string) $doc['id'],
			'title' => (string) $doc['title'],
			'tags' => $doc['tags'],
			'markdown' => (string) $doc['markdown'],
			'html' => DocsRenderer::editorHtml($doc),
			'images' => $doc['images'],
			'thumbnail' => (string) $doc['thumbnail'],
			'status' => (string) $doc['status'],
			'owner' => (string) $doc['owner'],
			'ownerName' => (string) $doc['ownerName'],
			'coAuthors' => $coAuthors,
			'createdAt' => (string) $doc['createdAt'],
			'updatedAt' => (string) $doc['updatedAt'],
			'publishedAt' => (string) $doc['publishedAt'],
			'url' => self::docUrl($doc),
			'canEdit' => self::canEdit($doc, $user),
			'canModerate' => self::canModerate($doc, $user),
		];
	}

	/**
	 * 一覧用の summary（V1 Docs::summary 相当）。
	 *
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 * @return array<string,mixed>
	 */
	private static function summary(array $doc, array $user): array
	{
		return [
			'id' => (string) $doc['id'],
			'title' => (string) $doc['title'],
			'status' => (string) $doc['status'],
			'ownerName' => (string) $doc['ownerName'],
			'updatedAt' => (string) $doc['updatedAt'],
			'publishedAt' => (string) $doc['publishedAt'],
			'tags' => $doc['tags'],
			'images' => $doc['images'],
			'thumbnail' => (string) $doc['thumbnail'],
			'url' => self::docUrl($doc),
			'canEdit' => self::canEdit($doc, $user),
			'canModerate' => self::canModerate($doc, $user),
		];
	}

	/**
	 * タグを正規化する（最大10個・各30文字）。V1 Docs::normalizeTags 相当。
	 *
	 * @return list<string>
	 */
	private static function normalizeTags(mixed $tags): array
	{
		if (is_string($tags)) {
			$tags = preg_split('~[,、]~u', $tags) ?: [];
		}
		$out = [];
		foreach (is_array($tags) ? $tags : [] as $tag) {
			$tag = str_replace([',', '、'], '', trim(self::text($tag)));
			if ($tag === '') {
				continue;
			}
			$tag = mb_substr($tag, 0, self::TAG_LEN);
			if (!in_array($tag, $out, true)) {
				$out[] = $tag;
			}
			if (count($out) >= self::TAG_MAX) {
				break;
			}
		}
		return $out;
	}

	/**
	 * 更新日時・更新者をセットする。
	 *
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 */
	private static function touch(array &$doc, array $user): void
	{
		$doc['updatedAt'] = date('Y-m-d H:i:s');
		$doc['updatedBy'] = (string) $user['id'];
		$doc['updatedByName'] = (string) ($user['name'] ?? '');
	}

	/**
	 * @param array<string,mixed> $doc
	 */
	private static function docUrl(array $doc): string
	{
		return App::basePath() . '/docs/' . rawurlencode((string) $doc['title']);
	}

	/**
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 */
	private static function isOwner(array $doc, array $user): bool
	{
		$uid = (string) ($user['id'] ?? '');
		return $uid !== '' && $uid === (string) ($doc['owner'] ?? '');
	}

	/**
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 */
	public static function canEdit(array $doc, array $user): bool
	{
		return self::isOwner($doc, $user) && self::role($user) >= 1;
	}

	/**
	 * @param array<string,mixed> $doc
	 * @param array<string,mixed> $user
	 */
	private static function canModerate(array $doc, array $user): bool
	{
		return self::isOwner($doc, $user) || self::role($user) >= 3;
	}

	/**
	 * @param array<string,mixed> $user
	 */
	private static function role(array $user): int
	{
		return (int) ($user['role'] ?? 0);
	}

	/**
	 * スカラーを文字列化する（配列・オブジェクトは空文字）。
	 */
	private static function text(mixed $value): string
	{
		return is_scalar($value) ? (string) $value : '';
	}

	private static function fail(int $status, int $code, string $message = ''): Response
	{
		$out = ['status' => false, 'code' => $code];
		if ($message !== '') {
			$out['message'] = $message;
		}
		return Response::json($out, $status);
	}
}
