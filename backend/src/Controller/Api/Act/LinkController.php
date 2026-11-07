<?php
declare(strict_types=1);

namespace App\Controller\Api\Act;

use App\Http\Request;
use App\Http\Response;
use App\Repository\AuthRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Input;
use App\Support\Uuid;
use Throwable;

/**
 * リンク共有 API（V1 Router\Api\Act\Link 相当）。
 * ?type=list|add|edit|remove|search で処理を切り替える（V1 は HTTP メソッドを問わない）。
 */
final class LinkController
{
	use ApiAuth;

	#[Route('/api/act/link', name: 'api.act.link', methods: ['GET'])]
	#[Route('/api/act/link', name: 'api.act.link.update', methods: ['POST'])]
	public function __invoke(Request $request): Response
	{
		$guard = self::guard(true);
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id();
		if ($userId === null) {
			return Response::json(['status' => false, 'code' => -1], 401);
		}

		$type = Input::str($request->query('type'));
		$name = htmlspecialchars(Input::str($_POST['name'] ?? null), ENT_HTML5, 'UTF-8');
		$url = Input::str($_POST['url'] ?? null);
		$id = Input::str($_POST['id'] ?? null);
		$open = (int) ($_POST['open'] ?? 0);

		try {
			switch ($type) {
				case 'list':
					return Response::json(['status' => true, 'data' => AuthRepository::listLinks($userId)]);

				case 'add':
					if ($name === '' || $url === '') {
						return Response::json(['status' => false, 'code' => 1]);
					}
					$url = $this->normalizeUrl($url);
					if ($url === null) {
						return Response::json(['status' => false, 'code' => 2]);
					}
					$newId = Uuid::v7();
					AuthRepository::addLink($newId, $userId, $name, $url, $open);
					return Response::json(['status' => true, 'id' => $newId]);

				case 'edit':
					if ($id === '' || $name === '' || $url === '') {
						return Response::json(['status' => false, 'code' => 3]);
					}
					$url = $this->normalizeUrl($url);
					if ($url === null) {
						return Response::json(['status' => false, 'code' => 2]);
					}
					AuthRepository::updateLink($id, $userId, $name, $url, $open);
					return Response::json(['status' => true]);

				case 'remove':
					if ($id === '') {
						return Response::json(['status' => false, 'code' => 4]);
					}
					AuthRepository::removeLink($id, $userId);
					return Response::json(['status' => true]);

				case 'search':
					$q = $request->queryString('q');
					if ($q === '') {
						return Response::json(['status' => false, 'code' => 1]);
					}
					return Response::json(['status' => true, 'data' => AuthRepository::searchLinks($q)]);

				default:
					return Response::json(['status' => false, 'code' => -1], 400);
			}
		} catch (Throwable $e) {
			error_log('link error: ' . $e->getMessage());
			return Response::json(['status' => false, 'code' => 99], 400);
		}
	}

	/**
	 * URL を正規化する（スキームが無ければ https:// を付け、不正なら null）。
	 */
	private function normalizeUrl(string $url): ?string
	{
		if (preg_match('#^https?://#', $url) !== 1) {
			$url = 'https://' . $url;
		}
		return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
	}
}
