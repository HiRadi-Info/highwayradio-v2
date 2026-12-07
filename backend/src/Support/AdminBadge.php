<?php
declare(strict_types=1);

namespace App\Support;

use App\Database\Database;
use Throwable;

/**
 * 管理パネルの新着バッジ（前回閲覧以降の更新）を管理する。
 *
 * - data/internal/admin/{section}: 各一覧の最終更新時刻を示す空ファイル
 * - data/account/{uuid}/admin/{section}: その管理者が最後に一覧を見た時刻を示す空ファイル
 *
 * 既存データから最終更新時刻を求めて内部マーカーへ反映するため、
 * 起動時から存在するユーザー・問い合わせ・報告も「未閲覧」として扱える。
 * 内部マーカーが実データより新しい場合はマーカーを優先する（手動 touch 可）。
 */
final class AdminBadge
{
	public const USERS = 'users';
	public const CONTACT = 'contact';
	public const REPORT_USER = 'report_user';

	/** @var list<string> */
	public const SECTIONS = [self::USERS, self::CONTACT, self::REPORT_USER];

	/** @var array<string,int> 同一リクエスト内の再計算を避ける */
	private static array $latestCache = [];

	/**
	 * セクションごとの未閲覧有無。
	 *
	 * @return array<string,bool>
	 */
	public static function unseen(string $userId): array
	{
		self::ensureMarkers($userId);
		$result = [];
		foreach (self::SECTIONS as $section) {
			$result[$section] = self::latest($section) > self::seenAt($userId, $section);
		}
		return $result;
	}

	/**
	 * いずれかのセクションに未閲覧の更新があるか。
	 */
	public static function hasAny(string $userId): bool
	{
		return in_array(true, self::unseen($userId), true);
	}

	/**
	 * 一覧を見たことを記録する（空ファイルを作成/更新）。
	 */
	public static function markSeen(string $userId, string $section): void
	{
		if (!Uuid::isValid($userId) || !in_array($section, self::SECTIONS, true)) {
			return;
		}
		self::ensureMarkers($userId);
		@touch(content_path('account/' . $userId . '/admin/' . $section));
	}

	/**
	 * 3セクション分の既読マーカーを用意する（未閲覧は mtime=0）。
	 */
	private static function ensureMarkers(string $userId): void
	{
		if (!Uuid::isValid($userId)) {
			return;
		}
		$dir = content_path('account/' . $userId . '/admin');
		if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
			return;
		}
		foreach (self::SECTIONS as $section) {
			$file = $dir . '/' . $section;
			if (!is_file($file)) {
				@touch($file, 0);
			}
		}
	}

	/**
	 * セクションの最終更新時刻（Unix time）。内部マーカーも同期する。
	 */
	public static function latest(string $section): int
	{
		if (!in_array($section, self::SECTIONS, true)) {
			return 0;
		}
		if (isset(self::$latestCache[$section])) {
			return self::$latestCache[$section];
		}

		$actual = self::computeLatest($section);
		$marker = content_path('internal/admin/' . $section);
		$markerTime = is_file($marker) ? (int) @filemtime($marker) : null;

		if ($actual > 0 && ($markerTime === null || $markerTime < $actual)) {
			// 実データが内部マーカーより新しい場合はマーカーを進める
			self::touchAt($marker, $actual);
			$markerTime = $actual;
		} elseif ($actual <= 0) {
			// データが無いセクションは空ファイルを未更新=0 にしておく
			if ($markerTime === null || $markerTime > 0) {
				self::touchAt($marker, 0);
			}
			$markerTime = 0;
		}

		// データが無いセクションは未閲覧扱いにしない。
		// データがある場合は内部マーカー（手動 touch を含む）を最終更新時刻として扱う。
		$latest = $actual > 0 ? max($actual, $markerTime ?? 0) : 0;
		self::$latestCache[$section] = $latest;
		return $latest;
	}

	/**
	 * その管理者がセクションを最後に見た時刻（Unix time）。未閲覧は 0。
	 */
	public static function seenAt(string $userId, string $section): int
	{
		if (!Uuid::isValid($userId) || !in_array($section, self::SECTIONS, true)) {
			return 0;
		}
		$file = content_path('account/' . $userId . '/admin/' . $section);
		return is_file($file) ? (int) @filemtime($file) : 0;
	}

	private static function computeLatest(string $section): int
	{
		try {
			return match ($section) {
				self::USERS => self::latestUsers(),
				self::CONTACT => self::latestFileMtime('internal/contact'),
				self::REPORT_USER => self::latestFileMtime('internal/report_user'),
				default => 0,
			};
		} catch (Throwable $e) {
			error_log('AdminBadge latest error (' . $section . '): ' . $e->getMessage());
			return 0;
		}
	}

	private static function latestUsers(): int
	{
		$value = Database::act()->query('SELECT MAX(updated_at) FROM users')->fetchColumn();
		if (!is_string($value) || $value === '') {
			return 0;
		}
		$timestamp = strtotime($value);
		return $timestamp === false ? 0 : $timestamp;
	}

	private static function latestFileMtime(string $relativeDir): int
	{
		$latest = 0;
		foreach (glob(content_path($relativeDir) . '/*.txt') ?: [] as $file) {
			$mtime = @filemtime($file);
			if ($mtime !== false && $mtime > $latest) {
				$latest = $mtime;
			}
		}
		return $latest;
	}

	private static function touchAt(string $file, int $timestamp): void
	{
		$dir = dirname($file);
		if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
			return;
		}
		@touch($file, $timestamp);
	}
}
