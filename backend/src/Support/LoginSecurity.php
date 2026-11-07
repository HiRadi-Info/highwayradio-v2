<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use App\Repository\AuthRepository;
use OTPHP\TOTP;
use Throwable;

/**
 * ログインの安全まわり（V1 src/function.php の saveLoginIp / isSuspiciousLogin /
 * suspendSuspiciousLogin / lookupIpLocation / UA 解析 / verifyChallengeCredentials 相当）。
 *
 * データファイルは V1 と同じ data/account/{内部ID}/ 配下に置く（content_path）。
 */
final class LoginSecurity
{
	/** 不審ログイン検出レベル（既定は region） */
	public const LEVELS = ['strict', 'region', 'country', 'off'];
	public const DEFAULT_LEVEL = 'region';

	/**
	 * 現在のクライアント IP（Cloudflare 経由を考慮）。
	 */
	public static function getClientIp(): string
	{
		return (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown');
	}

	/**
	 * ログイン元 IP・端末情報を data/account/{id}/ip.csv に記録する（V1 と同じ列・最大50件）。
	 */
	public static function saveLoginIp(string $id): void
	{
		$ip = self::getClientIp();
		$ua = self::csvSafe(mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 250));
		$ipDir = content_path('account/' . $id);
		if (!is_dir($ipDir) && !mkdir($ipDir, 0755, true) && !is_dir($ipDir)) {
			return;
		}
		$ipFile = $ipDir . '/ip.csv';

		$rows = [];
		if (is_file($ipFile)) {
			$handle = @fopen($ipFile, 'r');
			if ($handle !== false) {
				// 先頭行（ヘッダー）は読み飛ばす
				fgetcsv($handle, null, ',', '"', '');
				while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
					// 旧フォーマット（UA列なし）との互換のため常に5列目を揃える
					$row[4] = $row[4] ?? 'unknown';
					$rows[] = $row;
				}
				fclose($handle);
			}
		}

		$found = false;
		foreach ($rows as &$row) {
			if (($row[0] ?? '') === $ip) {
				$row[2] = date('Y-m-d H:i:s');
				$row[3] = (int) ($row[3] ?? 0) + 1;
				$row[4] = $ua;
				$found = true;
				break;
			}
		}
		unset($row);
		if (!$found) {
			$rows[] = [$ip, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), 1, $ua];
		}
		if (count($rows) > 50) {
			$rows = array_slice($rows, -50);
		}

		$handle = @fopen($ipFile, 'w');
		if ($handle === false) {
			return;
		}
		fputcsv($handle, ['ip', 'first', 'last', 'count', 'user_agent'], ',', '"', '');
		foreach ($rows as $row) {
			fputcsv($handle, $row, ',', '"', '');
		}
		fclose($handle);
	}

	/**
	 * ログイン履歴（IP・UA）を新しい順に取得する。
	 *
	 * @return list<array{ip:string,first:string,last:string,count:int,user_agent:string,browser:array{0:string,1:string},os:array{0:string,1:string}}>
	 */
	public static function getLoginHistory(string $userId): array
	{
		$ipFile = content_path('account/' . $userId . '/ip.csv');
		if (!is_file($ipFile)) {
			return [];
		}
		$handle = @fopen($ipFile, 'r');
		if ($handle === false) {
			return [];
		}

		$rows = [];
		fgetcsv($handle, null, ',', '"', '');
		while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
			if (count($row) < 4) {
				continue;
			}
			$ua = (string) ($row[4] ?? 'unknown');
			$rows[] = [
				'ip' => (string) $row[0],
				'first' => (string) $row[1],
				'last' => (string) $row[2],
				'count' => (int) $row[3],
				'user_agent' => $ua,
				'browser' => self::parseUserAgentBrowser($ua),
				'os' => self::parseUserAgentOs($ua),
			];
		}
		fclose($handle);

		usort($rows, static fn (array $a, array $b): int => (int) strtotime($b['last']) <=> (int) strtotime($a['last']));
		return $rows;
	}

	/**
	 * User-Agent からブラウザ名と Font Awesome アイコンクラスを推定する。
	 *
	 * @return array{0:string,1:string}
	 */
	public static function parseUserAgentBrowser(string $ua): array
	{
		if ($ua === '' || $ua === 'unknown') {
			return ['不明', 'fa-solid fa-question'];
		}
		return match (true) {
			(bool) preg_match('/HighwayRadioApp\//i', $ua) => ['ハイウェイラジオ アプリ', 'fa-solid fa-desktop'],
			(bool) preg_match('/Edg\//i', $ua) => ['Microsoft Edge', 'fa-brands fa-edge'],
			(bool) preg_match('/OPR\/|Opera/i', $ua) => ['Opera', 'fa-brands fa-opera'],
			(bool) preg_match('/SamsungBrowser/i', $ua) => ['Samsung Internet', 'fa-solid fa-globe'],
			(bool) preg_match('/FxiOS|Firefox/i', $ua) => ['Firefox', 'fa-brands fa-firefox-browser'],
			(bool) preg_match('/CriOS|Chrome/i', $ua) => ['Chrome', 'fa-brands fa-chrome'],
			(bool) preg_match('/CFNetwork|Safari/i', $ua) => ['Safari', 'fa-brands fa-safari'],
			(bool) preg_match('/MSIE|Trident/i', $ua) => ['Internet Explorer', 'fa-brands fa-internet-explorer'],
			default => ['その他', 'fa-solid fa-globe'],
		};
	}

	/**
	 * User-Agent から OS 名と Font Awesome アイコンクラスを推定する。
	 *
	 * @return array{0:string,1:string}
	 */
	public static function parseUserAgentOs(string $ua): array
	{
		if ($ua === '' || $ua === 'unknown') {
			return ['不明', 'fa-solid fa-question'];
		}
		return match (true) {
			(bool) preg_match('/Windows/i', $ua) => ['Windows', 'fa-brands fa-windows'],
			(bool) preg_match('/iPhone|iPad|iPod/i', $ua) => ['iOS', 'fa-brands fa-apple'],
			(bool) preg_match('/Mac OS X|Macintosh/i', $ua) => ['macOS', 'fa-brands fa-apple'],
			(bool) preg_match('/Android/i', $ua) => ['Android', 'fa-brands fa-android'],
			(bool) preg_match('/Linux/i', $ua) => ['Linux', 'fa-brands fa-linux'],
			default => ['その他', 'fa-solid fa-desktop'],
		};
	}

	/**
	 * ログイン失敗時のロック秒数（V1 getLockoutTime 相当）。
	 */
	public static function lockoutSeconds(int $attempts): int
	{
		if ($attempts <= 0) {
			return 0;
		}
		return (int) min(60 * (2 ** ($attempts - 1)), 172800);
	}

	/**
	 * 不審ログイン判定。ログイン履歴があり、現在の IP が履歴に無い場合に不審とみなす。
	 *
	 * @return array{ip:string,browser:array{0:string,1:string},os:array{0:string,1:string}}|null
	 */
	public static function isSuspiciousLogin(string $id): ?array
	{
		$level = self::getSuspiciousLoginLevel($id);
		if ($level === 'off') {
			return null;
		}

		$history = self::getLoginHistory($id);
		if ($history === []) {
			return null;
		}
		$ip = self::getClientIp();
		foreach ($history as $row) {
			if ($row['ip'] === $ip) {
				return null;
			}
		}
		if ($level === 'strict') {
			return self::suspiciousLoginDetail($ip);
		}

		// region / country: 現在の IP の地理情報と履歴内 IP の地理情報を比較する
		$current = self::lookupIpLocation($ip);
		if ($current['country'] === '不明') {
			// 現在地が特定できない場合は厳格に判定する（安全側）
			return self::suspiciousLoginDetail($ip);
		}
		$locationCache = [];
		$locationOf = static function (string $historyIp) use (&$locationCache): array {
			if (isset($locationCache[$historyIp])) {
				return $locationCache[$historyIp];
			}
			$locationCache[$historyIp] = self::lookupIpLocation($historyIp);
			return $locationCache[$historyIp];
		};
		$match = false;
		foreach ($history as $row) {
			$location = $locationOf($row['ip']);
			if ($location['country'] === '不明' || $location['country'] !== $current['country']) {
				continue;
			}
			if ($level === 'country') {
				$match = true;
				break;
			}
			if ($location['region'] === $current['region']) {
				$match = true;
				break;
			}
			// 現在地の都道府県が特定できない場合は、国が一致していれば許容（安全側の緩和）
			if ($current['region'] === '不明') {
				$match = true;
				break;
			}
		}
		return $match ? null : self::suspiciousLoginDetail($ip);
	}

	/**
	 * 不審ログイン詳細（メール・画面表示用の情報）。
	 *
	 * @return array{ip:string,browser:array{0:string,1:string},os:array{0:string,1:string}}
	 */
	public static function suspiciousLoginDetail(string $ip): array
	{
		$ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 250);
		return [
			'ip' => $ip,
			'browser' => self::parseUserAgentBrowser($ua),
			'os' => self::parseUserAgentOs($ua),
		];
	}

	/**
	 * 不審ログイン検出レベルを取得する（旧 suspicious_login_off と互換）。
	 */
	public static function getSuspiciousLoginLevel(string $userId): string
	{
		$file = content_path('account/' . $userId . '/suspicious_login_level');
		if (is_file($file)) {
			$level = trim((string) @file_get_contents($file));
			if (in_array($level, self::LEVELS, true)) {
				return $level;
			}
		}
		if (is_file(content_path('account/' . $userId . '/suspicious_login_off'))) {
			return 'off';
		}
		return self::DEFAULT_LEVEL;
	}

	/**
	 * 不審ログイン検出レベルを保存する。
	 */
	public static function setSuspiciousLoginLevel(string $userId, string $level): bool
	{
		if (!in_array($level, self::LEVELS, true)) {
			return false;
		}
		$dir = content_path('account/' . $userId);
		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		$oldFile = $dir . '/suspicious_login_off';
		$ok = @file_put_contents($dir . '/suspicious_login_level', $level) !== false;
		if ($ok && is_file($oldFile)) {
			@unlink($oldFile);
		}
		return $ok;
	}

	/**
	 * IP アドレスから位置情報（国・都道府県・市区町村）を取得する。
	 * ipinfo.io（公開 API・トークン不要）を使用し、失敗時は「不明」を返す。
	 *
	 * @return array{country:string,region:string,city:string}
	 */
	public static function lookupIpLocation(string $ip): array
	{
		$none = ['country' => '不明', 'region' => '不明', 'city' => '不明'];
		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			return $none;
		}
		$localPrefixes = ['127.', '10.', '192.168.', '172.16.', '::1'];
		foreach ($localPrefixes as $prefix) {
			if (str_starts_with($ip, $prefix)) {
				return $none;
			}
		}
		// カスタム User-Agent を付けると Cloudflare のボット検知で HTML が返るため、ヘッダーは付けない
		$response = @file_get_contents(
			'https://ipinfo.io/' . $ip,
			false,
			stream_context_create(['http' => ['timeout' => 3]]),
		);
		if ($response === false) {
			return $none;
		}
		$json = json_decode($response, true);
		if (!is_array($json) || empty($json['country'])) {
			return $none;
		}
		return [
			'country' => self::countryToJa((string) ($json['country'] ?? '')),
			'region' => self::regionToJa((string) ($json['region'] ?? '')),
			'city' => (string) ($json['city'] ?? '不明'),
		];
	}

	/**
	 * 不審ログイン検知時の停止処理。status を -4（一時停止）にし、復旧・再設定トークンを発行して通知メールを送る。
	 */
	public static function suspendSuspiciousLogin(string $id): bool
	{
		$user = AuthRepository::findUserById($id);
		if ($user === null) {
			return false;
		}
		if ((int) $user['status'] === -4) {
			return false;
		}

		AuthRepository::updateStatus($id, -4);

		$recoverToken = SecurityToken::create($id, 'account_recover');
		$resetToken = SecurityToken::create($id, 'account_reset');
		if ($recoverToken === null || $resetToken === null) {
			error_log('Suspend: token creation failed for ' . $id);
			return false;
		}

		$host = (string) ($_SERVER['SERVER_NAME'] ?? '');
		$base = App::basePath();
		$recoverLink = 'https://' . $host . $base . '/account/recover?token=' . $recoverToken;
		$resetLink = 'https://' . $host . $base . '/account/reset-password?token=' . $resetToken;

		$ip = self::getClientIp();
		$geo = self::lookupIpLocation($ip);
		$ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 250);
		$browser = self::parseUserAgentBrowser($ua);
		$os = self::parseUserAgentOs($ua);

		$template = @file_get_contents(content_path('internal/mail_suspicious.html'));
		if (!is_string($template)) {
			$template = '<p>{body}</p>';
		}
		$body = str_replace(
			[
				'{datetime}', '{ip}', '{country}', '{region}', '{city}', '{device}', '{browser}',
				'{recoverLink}', '{resetLink}', '{body}', '{host}', '{base}', '{y}',
			],
			[
				date('Y/m/d H:i:s'),
				htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'),
				$geo['country'],
				$geo['region'],
				$geo['city'],
				$os[0],
				$browser[0] . ' / ' . $os[0],
				$recoverLink,
				$resetLink,
				'',
				$host,
				$base,
				date('Y'),
			],
			$template,
		);

		return Mail::send((string) $user['email'], '【ハイウェイラジオ 情報まとめ】不審なログインを検出しました', $body);
	}

	/**
	 * 再認証（パスワード＋TOTP）の検証。
	 *
	 * @param array<string,mixed> $user
	 * @return int 0=成功 / 1=パスワード誤り / 2=TOTPコード誤り / 4=コード未入力
	 */
	public static function verifyChallengeCredentials(array $user, string $password, string $code): int
	{
		if (!password_verify($password, (string) ($user['password'] ?? ''))) {
			return 1;
		}
		$secret = trim((string) ($user['totp_secret'] ?? ''));
		if ($secret !== '') {
			if ($code === '') {
				return 4;
			}
			try {
				$totp = TOTP::create($secret);
				if (!$totp->verify($code, null, 15)) {
					return 2;
				}
			} catch (Throwable $e) {
				error_log('challenge totp error: ' . $e->getMessage());
				return 2;
			}
		}
		return 0;
	}

	/**
	 * CSV インジェクション対策（V1 csvSafe 相当）。
	 */
	public static function csvSafe(string $value): string
	{
		if ($value === '') {
			return $value;
		}
		$first = $value[0];
		if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * ipinfo.io の国コードを日本語表記へ変換する。
	 */
	private static function countryToJa(string $code): string
	{
		if ($code === '') {
			return '不明';
		}
		$map = [
			'JP' => '日本', 'US' => 'アメリカ合衆国', 'CN' => '中国', 'KR' => '韓国',
			'TW' => '台湾', 'HK' => '香港', 'GB' => 'イギリス', 'FR' => 'フランス',
			'DE' => 'ドイツ', 'IT' => 'イタリア', 'ES' => 'スペイン', 'PT' => 'ポルトガル',
			'NL' => 'オランダ', 'BE' => 'ベルギー', 'CH' => 'スイス', 'AT' => 'オーストリア',
			'SE' => 'スウェーデン', 'NO' => 'ノルウェー', 'DK' => 'デンマーク', 'FI' => 'フィンランド',
			'PL' => 'ポーランド', 'RU' => 'ロシア', 'IN' => 'インド', 'ID' => 'インドネシア',
			'TH' => 'タイ', 'VN' => 'ベトナム', 'PH' => 'フィリピン', 'MY' => 'マレーシア',
			'SG' => 'シンガポール', 'AU' => 'オーストラリア', 'NZ' => 'ニュージーランド',
			'CA' => 'カナダ', 'MX' => 'メキシコ', 'BR' => 'ブラジル', 'AR' => 'アルゼンチン',
			'ZA' => '南アフリカ', 'AE' => 'アラブ首長国連邦', 'SA' => 'サウジアラビア',
			'TR' => 'トルコ', 'GR' => 'ギリシャ', 'IE' => 'アイルランド', 'CZ' => 'チェコ',
			'HU' => 'ハンガリー', 'UA' => 'ウクライナ', 'EG' => 'エジプト',
			'BD' => 'バングラデシュ', 'PK' => 'パキスタン', 'NG' => 'ナイジェリア',
			'MM' => 'ミャンマー', 'KH' => 'カンボジア', 'LA' => 'ラオス', 'NP' => 'ネパール',
			'LK' => 'スリランカ', 'MN' => 'モンゴル', 'KZ' => 'カザフスタン', 'IL' => 'イスラエル',
			'IR' => 'イラン', 'IQ' => 'イラク', 'RO' => 'ルーマニア', 'BG' => 'ブルガリア',
			'RS' => 'セルビア', 'HR' => 'クロアチア', 'SK' => 'スロバキア', 'SI' => 'スロベニア',
			'EE' => 'エストニア', 'LV' => 'ラトビア', 'LT' => 'リトアニア', 'CL' => 'チリ',
			'CO' => 'コロンビア', 'PE' => 'ペルー', 'VE' => 'ベネズエラ', 'KE' => 'ケニア',
			'MA' => 'モロッコ',
		];
		return $map[$code] ?? $code;
	}

	/**
	 * ipinfo.io の地域名（日本の都道府県の英語表記）を日本語へ変換する。
	 */
	private static function regionToJa(string $region): string
	{
		if ($region === '') {
			return '不明';
		}
		$map = [
			'Hokkaido' => '北海道', 'Aomori' => '青森県', 'Iwate' => '岩手県', 'Miyagi' => '宮城県',
			'Akita' => '秋田県', 'Yamagata' => '山形県', 'Fukushima' => '福島県', 'Ibaraki' => '茨城県',
			'Tochigi' => '栃木県', 'Gunma' => '群馬県', 'Saitama' => '埼玉県', 'Chiba' => '千葉県',
			'Tokyo' => '東京都', 'Kanagawa' => '神奈川県', 'Niigata' => '新潟県', 'Toyama' => '富山県',
			'Ishikawa' => '石川県', 'Fukui' => '福井県', 'Yamanashi' => '山梨県', 'Nagano' => '長野県',
			'Gifu' => '岐阜県', 'Shizuoka' => '静岡県', 'Aichi' => '愛知県', 'Mie' => '三重県',
			'Shiga' => '滋賀県', 'Kyoto' => '京都府', 'Osaka' => '大阪府', 'Hyogo' => '兵庫県',
			'Nara' => '奈良県', 'Wakayama' => '和歌山県', 'Tottori' => '鳥取県', 'Shimane' => '島根県',
			'Okayama' => '岡山県', 'Hiroshima' => '広島県', 'Yamaguchi' => '山口県', 'Tokushima' => '徳島県',
			'Kagawa' => '香川県', 'Ehime' => '愛媛県', 'Kochi' => '高知県', 'Fukuoka' => '福岡県',
			'Saga' => '佐賀県', 'Nagasaki' => '長崎県', 'Kumamoto' => '熊本県', 'Oita' => '大分県',
			'Miyazaki' => '宮崎県', 'Kagoshima' => '鹿児島県', 'Okinawa' => '沖縄県',
		];
		return $map[$region] ?? $region;
	}
}
