<?php
declare(strict_types=1);

namespace App\Controller\Account;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\AccountRepository;
use App\Routing\Route;
use App\Support\Auth;
use App\Support\Dates;
use App\View\View;

/**
 * ポイント管理（V1 src/router/Account/Point.php 相当）。
 */
final class PointController
{
	/** @var array<string,string> 表示用のポイント種別ラベル（V1 と同じ） */
	private const TYPE_LABELS = [
		'register' => '初回登録',
		'check_1' => '予備調査 新規作成',
		'check_2' => '予備調査 編集',
		'survey_1' => '現地調査 新規作成',
		'survey_2' => '現地調査 編集',
		'data_issue' => '問題報告',
		'login' => 'ログインボーナス',
	];

	#[Route('/account/point', name: 'account.point', methods: ['GET'])]
	public function index(Request $request): Response
	{
		$jsPath = Config::isDevelop() ? "dev" : "minify";
		$guard = Auth::guard();
		if ($guard !== null) {
			return $guard;
		}
		$userId = Auth::id() ?? '';

		$logs = [];
		foreach (AccountRepository::pointHistory($userId) as $log) {
			$type = (string) $log['type'];
			$amount = (int) $log['amount'];
			$logs[] = [
				'date' => Dates::format((string) $log['created_at'], 'Y/m/d H:i'),
				'type' => self::TYPE_LABELS[$type] ?? $type,
				'amount' => $amount > 0 ? '+' . $amount : (string) $amount,
				'point' => (int) $log['point'],
			];
		}

		return View::render('pages/account/point', [
			'title' => 'アカウント - ポイント管理',
			'show_title' => true,
			'logs' => $logs,
			'current_point' => AccountRepository::currentPoint($userId),
			'page_scripts' => [App::basePath()."/js/".$jsPath."/act.js"],
		]);
	}
}
