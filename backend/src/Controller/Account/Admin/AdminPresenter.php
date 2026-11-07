<?php
declare(strict_types=1);

namespace App\Controller\Account\Admin;

use App\Data\UserRole;

/**
 * 管理画面の表示用ラベル（V1 のテンプレート内 match / 配列を集約）。
 * ここが返す HTML は固定文字列のみ（ユーザー入力は含まない）。
 */
final class AdminPresenter
{
	/** @var array<string,string> ポイント種別ラベル（V1 Admin.php point） */
	private const POINT_TYPE_LABELS = [
		'check_1' => '予備調査（作成）',
		'check_2' => '予備調査（編集）',
		'survey_1' => '現地調査（投稿）',
		'survey_2' => '現地調査（編集）',
		'data_issue' => 'データ修正',
	];

	/** @var array<string,string> ユーザー報告の理由ラベル（V1 Admin.php report/user） */
	private const REPORT_REASON_LABELS = [
		'spam' => 'スパム・宣伝',
		'abuse' => '暴言・嫌がらせ',
		'impersonation' => 'なりすまし',
		'illegal' => '違法行為',
		'other' => 'その他',
	];

	public static function userStatusBadge(int $status): string
	{
		return match ($status) {
			-3 => '<span class="badge user--3">退会</span>',
			-2 => '<span class="badge user--2">BAN</span>',
			-1 => '<span class="badge user--1">警告</span>',
			0 => '<span class="badge user-0">運用中</span>',
			1 => '<span class="badge user-1">未認証</span>',
			-4 => '<span class="badge user--4">一時停止</span>',
			default => '<span class="badge">' . e($status) . '</span>',
		};
	}

	public static function stationStatusBadge(int $status): string
	{
		return match ($status) {
			-2 => '<span class="badge status--2">不明</span>',
			-1 => '<span class="badge status--1">廃止</span>',
			0 => '<span class="badge status-0">運用中</span>',
			1 => '<span class="badge status-1">準備中</span>',
			2 => '<span class="badge status-2">休止中</span>',
			3 => '<span class="badge status-3">統合</span>',
			default => '<span class="badge">' . e($status) . '</span>',
		};
	}

	public static function dataStatusBadge(int $status): string
	{
		return $status === -1
			? '<span class="badge data--1">仮</span>'
			: '<span class="badge data-0">本</span>';
	}

	public static function roleLabel(int $role): string
	{
		return UserRole::of($role)[0];
	}

	public static function roleIcon(int $role): string
	{
		return UserRole::of($role)[1];
	}

	public static function pointTypeLabel(string $type): string
	{
		return self::POINT_TYPE_LABELS[$type] ?? $type;
	}

	public static function reportReasonLabel(string $reason): string
	{
		return self::REPORT_REASON_LABELS[$reason] ?? $reason;
	}
}
