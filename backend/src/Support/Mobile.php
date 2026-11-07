<?php
declare(strict_types=1);

namespace App\Support;

/**
 * モバイルアプリ（/app/mobile）向けの共通ロジック。
 * V1 src/router/Api/Mobile.php からデータファイルまわりを移植したもの。
 *
 * - 通過実績（data/internal/app_community/<date>/<map>.csv）
 * - 通過実績のクールダウン（data/internal/app_community/_meta/）
 * - お知らせの既読セット（data/account/{id}/notice/）
 *
 * DB アクセスは App\Repository\MobileRepository が担当する。
 */
final class Mobile
{
	/** モバイルアプリの最新バージョン（リリース時に app.js / sw.js と揃えて上げる） */
	public const APP_VERSION = '0.3.3';

	public const GPS_MAX_POINTS = 5000;
	public const GPS_MAX_DISTANCE_M = 20000;
	public const GPS_LIST_LIMIT = 100;

	/** 通過実績のクールダウン（秒） */
	public const PASS_COOLDOWN = 600;
	public const PASS_KEEP_DAYS = 7;
	public const PASS_LIST_LIMIT = 200;

	/**
	 * 現在のクライアント IP（Cloudflare 経由を考慮）。
	 */
	public static function clientIp(): string
	{
		$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
		return is_string($ip) && $ip !== '' ? $ip : 'unknown';
	}

	/**
	 * お知らせの既読セット（ユーザーID => true。未ログイン・未読は空）。
	 *
	 * @return array<string,bool>
	 */
	public static function noticeReadSet(string $userId): array
	{
		$dir = NoticeState::dir($userId);
		if (!is_dir($dir)) {
			return [];
		}
		$set = [];
		foreach (glob($dir . '/*') ?: [] as $file) {
			$set[basename($file)] = true;
		}
		return $set;
	}

	/* ------------------------------------------------------------------
	 * 通過実績（CSV）
	 * ------------------------------------------------------------------ */

	/**
	 * 通過実績を CSV に追記する。
	 *
	 * @return int 0 = 成功 / 5 = ディレクトリ作成失敗 / 6 = オープン失敗 / 7 = ロック失敗
	 */
	public static function appendPass(string $mapId, string $act, int $tsUnix): int
	{
		$date = date('Y-m-d', $tsUnix);
		$dir = content_path('internal/app_community/' . $date);
		$file = $dir . '/' . $mapId . '.csv';
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return 5;
		}
		$timezone = new \DateTimeZone('Asia/Tokyo');
		$datetime = (new \DateTimeImmutable('@' . $tsUnix))->setTimezone($timezone);
		$line = $datetime->format('Y-m-d\TH:i:sP') . ',' . $act . "\n";
		$fp = fopen($file, 'a');
		if ($fp === false) {
			return 6;
		}
		try {
			if (!flock($fp, LOCK_EX)) {
				return 7;
			}
			fwrite($fp, $line);
			fflush($fp);
			flock($fp, LOCK_UN);
		} finally {
			fclose($fp);
		}
		return 0;
	}

	/**
	 * 最近の通過実績（当日から $days 日分・新しい順・最大200件）。
	 *
	 * @return list<array{time:string,act:string}>
	 */
	public static function passRows(string $mapId, int $days): array
	{
		$base = content_path('internal/app_community');
		$timezone = new \DateTimeZone('Asia/Tokyo');
		$rows = [];
		for ($i = 0; $i < $days; $i++) {
			$date = (new \DateTimeImmutable('now', $timezone))->modify('-' . $i . ' day')->format('Y-m-d');
			$file = $base . '/' . $date . '/' . $mapId . '.csv';
			if (!is_file($file)) {
				continue;
			}
			$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
			foreach ($lines as $line) {
				$parts = explode(',', $line, 2);
				$rows[] = [
					'time' => $parts[0] ?? '',
					'act' => trim($parts[1] ?? ''),
				];
			}
		}
		usort($rows, static fn (array $a, array $b): int => strcmp($b['time'], $a['time']));
		return array_slice($rows, 0, self::PASS_LIST_LIMIT);
	}

	/**
	 * 通過実績のクールダウン（同一アカウント / 同一IP × 局で10分）。
	 * 送信可能なら記録を更新して true を返す。
	 */
	public static function passCooldown(string $mapId, string $act): bool
	{
		if ($act !== '') {
			$key = md5('act|' . $act . '|' . $mapId);
		} else {
			$key = md5(self::clientIp() . '|' . $mapId);
		}
		$metaDir = content_path('internal/app_community/_meta');
		if (!is_dir($metaDir) && !mkdir($metaDir, 0755, true) && !is_dir($metaDir)) {
			return false;
		}
		$file = $metaDir . '/' . $key;
		$fp = fopen($file, 'c+');
		if ($fp === false) {
			return false;
		}
		try {
			if (!flock($fp, LOCK_EX)) {
				return false;
			}
			$last = (int) trim((string) stream_get_contents($fp));
			$now = time();
			if ($last !== 0 && $now - $last < self::PASS_COOLDOWN) {
				return false;
			}
			rewind($fp);
			ftruncate($fp, 0);
			fwrite($fp, (string) $now);
			fflush($fp);
			flock($fp, LOCK_UN);
			return true;
		} finally {
			fclose($fp);
		}
	}
}
