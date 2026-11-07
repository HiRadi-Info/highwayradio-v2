<?php
declare(strict_types=1);

/**
 * Legacy /api/act/* の回帰テスト（HTTP）。
 * 使い方: php tests/pages/verify-legacy-api.php [baseUrl]
 * 事前条件: 検証サーバー稼働 + highwayradio_act_v2 に test-account ユーザーが存在。
 */

$base = rtrim((string) ($argv[1] ?? 'http://127.0.0.1:8082'), '/');
$jar = tempnam(sys_get_temp_dir(), 'hwr_cookie_');
$ok = 0;
$ng = 0;

/**
 * @return array{status:int,type:string,body:string,json:mixed,error:string}
 */
function request(string $method, string $url, ?array $body, string $jar): array
{
	$headers = ['Accept: application/json'];
	$options = [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_COOKIEJAR => $jar,
		CURLOPT_COOKIEFILE => $jar,
		CURLOPT_TIMEOUT => 20,
	];
	if ($body !== null) {
		$options[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_UNICODE);
		$headers[] = 'Content-Type: application/json';
	}
	$options[CURLOPT_HTTPHEADER] = $headers;

	$ch = curl_init($url);
	curl_setopt_array($ch, $options);
	$response = curl_exec($ch);
	$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
	$type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
	$error = curl_error($ch);
	curl_close($ch);
	$bodyString = is_string($response) ? $response : '';

	return [
		'status' => $status,
		'type' => $type,
		'body' => $bodyString,
		'json' => json_decode($bodyString, true),
		'error' => $error,
	];
}

function check(string $label, bool $condition, string $detail = ''): void
{
	global $ok, $ng;
	if ($condition) {
		$ok++;
		echo '[OK] ' . $label . ($detail !== '' ? ' => ' . $detail : '') . "\n";
	} else {
		$ng++;
		echo '[NG] ' . $label . ($detail !== '' ? ' => ' . $detail : '') . "\n";
	}
}

// 1) 未ログインの info は 401
$info0 = request('GET', $base . '/api/act/info', null, $jar);
check('GET /api/act/info (未ログイン=401)', $info0['status'] === 401 && is_array($info0['json']) && ($info0['json']['status'] ?? null) === false, 'status=' . $info0['status']);

// 2) 保護 API は未ログインで 401 JSON
$notif0 = request('GET', $base . '/api/act/notification', null, $jar);
check('GET /api/act/notification (未ログイン=401)', $notif0['status'] === 401 && is_array($notif0['json']) && ($notif0['json']['code'] ?? null) === -1, 'status=' . $notif0['status']);

// 3) 誤パスワードは 400 code=2
$badLogin = request('POST', $base . '/api/act/login', ['user' => 'test-account', 'password' => 'wrong-pass'], $jar);
check('POST /api/act/login (誤パスワード=400 code2)', $badLogin['status'] === 400 && ($badLogin['json']['code'] ?? null) === 2, 'status=' . $badLogin['status'] . ' code=' . (string) ($badLogin['json']['code'] ?? '?'));

// 4) ログイン成功（JSON + Set-Cookie）
$login = request('POST', $base . '/api/act/login', ['user' => 'test-account', 'password' => 'testpass123'], $jar);
check('POST /api/act/login (成功)', $login['status'] === 200 && ($login['json']['status'] ?? null) === true && ($login['json']['totp'] ?? null) === false, 'status=' . $login['status'] . ' body=' . $login['body']);
check('login Content-Type', str_contains($login['type'], 'application/json'), $login['type']);
check('login session cookie', is_file($jar) && trim((string) file_get_contents($jar)) !== '', 'cookie file=' . (is_file($jar) ? 'yes' : 'no'));

// 5) セッション付き info
$info = request('GET', $base . '/api/act/info', null, $jar);
check('GET /api/act/info (ログイン後=200)', $info['status'] === 200 && ($info['json']['status'] ?? null) === true, 'status=' . $info['status'] . ' body=' . $info['body']);
check('info user_id=test-account', (string) ($info['json']['data']['user_id'] ?? '') === 'test-account');
check('info email', (string) ($info['json']['data']['email'] ?? '') === 'test@example.com');
check('info totp_pending=false', ($info['json']['totp_pending'] ?? null) === false);

// 6) ログイン後の保護 API（通知一覧）
$notif = request('GET', $base . '/api/act/notification', null, $jar);
check('GET /api/act/notification (ログイン後=200)', $notif['status'] === 200 && ($notif['json']['status'] ?? null) === true, 'status=' . $notif['status'] . ' body=' . substr($notif['body'], 0, 200));

// 7) お気に入り一覧（JSON配列）
$favorite = request('GET', $base . '/api/act/favorite?list=1', null, $jar);
check('GET /api/act/favorite?list=1', $favorite['status'] === 200 && ($favorite['json']['status'] ?? null) === true && is_array($favorite['json']['data'] ?? null), 'status=' . $favorite['status']);

// 8) ログイン後の読み取り系 API（Check / Survey / サイト情報 / 局詳細）
$conflict = request('POST', $base . '/api/check/conflict', ['name' => 'テスト局', 'road_code' => 'E99', 'road_name' => 'テスト道路', 'kp1' => '1.0', 'kp2' => '2.0'], $jar);
check('POST /api/check/conflict', $conflict['status'] === 200 && ($conflict['json']['status'] ?? null) === true && is_array($conflict['json']['conflicts'] ?? null), 'status=' . $conflict['status'] . ' body=' . substr($conflict['body'], 0, 160));

$checkAdd = request('POST', $base . '/api/check/add', [], $jar);
check('POST /api/check/add (空=400 code1)', $checkAdd['status'] === 400 && ($checkAdd['json']['code'] ?? null) === 1, 'status=' . $checkAdd['status']);

$surveyMap = request('GET', $base . '/api/survey/map?lat=35.7&lng=139.9', null, $jar);
check('GET /api/survey/map', $surveyMap['status'] === 200 && ($surveyMap['json']['status'] ?? null) === true && is_array($surveyMap['json']['data'] ?? null), 'status=' . $surveyMap['status'] . ' body=' . substr($surveyMap['body'], 0, 160));

$audio = request('GET', $base . '/api/survey/audio', null, $jar);
check('GET /api/survey/audio (空=400 code1)', $audio['status'] === 400 && ($audio['json']['code'] ?? null) === 1, 'status=' . $audio['status']);

$siteInfo = request('GET', $base . '/api/info', null, $jar);
check('GET /api/info', $siteInfo['status'] === 200 && ($siteInfo['json']['title'] ?? '') !== '', 'status=' . $siteInfo['status']);

$detailApi = request('GET', $base . '/api/detail?id=019dfd72-89d7-7013-a6c3-63a72bf3da76', null, $jar);
check('GET /api/detail', $detailApi['status'] === 200 && ($detailApi['json']['status'] ?? null) === true, 'status=' . $detailApi['status']);

// 9) ログアウト → 以後 info は 401
$logout = request('POST', $base . '/api/act/logout', null, $jar);
check('POST /api/act/logout', $logout['status'] === 200 && ($logout['json']['status'] ?? null) === true, 'status=' . $logout['status'] . ' body=' . $logout['body']);
$infoAfter = request('GET', $base . '/api/act/info', null, $jar);
check('GET /api/act/info (ログアウト後=401)', $infoAfter['status'] === 401, 'status=' . $infoAfter['status']);

// 10) アバター API（V2 実装が優先）
$avatar = request('GET', $base . '/api/act/img?id=test-account', null, $jar);
check('/api/act/img 200', $avatar['status'] === 200 && str_contains($avatar['type'], 'image/svg+xml'), 'status=' . $avatar['status'] . ' type=' . $avatar['type']);

@unlink($jar);
echo "\n--- legacy API OK: {$ok} / NG: {$ng} ---\n";
exit($ng === 0 ? 0 : 1);
