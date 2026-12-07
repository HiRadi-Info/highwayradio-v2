<?php
declare(strict_types=1);

/**
 * ProfileLinkVerifier（rel="me" 本人確認）の検証スクリプト。
 * 実行: php tests/pages/verify-profile-link-verifier.php
 *
 * 外部ネットワークに依存しないよう、ローカルに PHP ビルトインサーバーを立てて
 * 取得・リダイレクト・backlink 判定までを確認する（allowPrivate=true はテスト専用）。
 */

require_once dirname(__DIR__, 2) . '/backend/src/bootstrap.php';

use App\Support\ProfileLinkVerifier;

$ok = 0;
$ng = 0;

function check(string $label, callable $fn): void
{
	global $ok, $ng;
	try {
		$result = $fn();
		$ok++;
		echo '[OK] ' . $label . ' => ' . (is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE)) . "\n";
	} catch (Throwable $e) {
		$ng++;
		echo '[NG] ' . $label . ' => ' . get_class($e) . ': ' . $e->getMessage() . "\n";
	}
}

function assertTrue(bool $condition, string $message = 'assertion failed'): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

const PROFILE_URL = 'https://highwayradio.cloudfree.jp/user/yu-';

echo "=== backlink 判定（HTML） ===\n";

check('rel="me" + 完全一致 URL', function (): string {
	$html = '<a rel="me" href="' . PROFILE_URL . '">Mastodon</a>';
	assertTrue(ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'true';
});

check('rel="nofollow me"（複数トークン）', function (): string {
	$html = '<a href="' . PROFILE_URL . '" rel="nofollow me">Mastodon</a>';
	assertTrue(ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'true';
});

check('大文字の REL/ME・シングルクォート', function (): string {
	$html = "<A REL='ME' HREF='" . PROFILE_URL . "'>x</A>";
	assertTrue(ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'true';
});

check('http/https・末尾スラッシュの差を許容', function (): string {
	$html = '<a rel="me" href="http://highwayradio.cloudfree.jp/user/yu-/">x</a>';
	assertTrue(ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'true';
});

check('相対 href をページ URL 基準で解決', function (): string {
	$html = '<a rel="me" href="/user/yu-">x</a>';
	assertTrue(ProfileLinkVerifier::hasBacklink($html, PROFILE_URL, 'https://highwayradio.cloudfree.jp/about'));
	return 'true';
});

check('rel=me だが別 URL は false', function (): string {
	$html = '<a rel="me" href="https://highwayradio.cloudfree.jp/user/other">x</a>';
	assertTrue(!ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'false';
});

check('rel=me が無いリンクは false', function (): string {
	$html = '<a href="' . PROFILE_URL . '">x</a>';
	assertTrue(!ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'false';
});

check('hidden 属性内の文字列に騙されない（href 無し）', function (): string {
	$html = '<a rel="me">' . PROFILE_URL . '</a>';
	assertTrue(!ProfileLinkVerifier::hasBacklink($html, PROFILE_URL));
	return 'false';
});

echo "\n=== SSRF 対策（isSafeUrl） ===\n";

$unsafe = [
	'http://127.0.0.1/',
	'http://localhost/',
	'http://[::1]/',
	'http://[::ffff:7f00:1]/',
	'http://[2002:7f00:1::]/',
	'http://[64:ff9b::7f00:1]/',
	'http://10.0.0.1/',
	'http://192.168.1.1/',
	'http://100.64.0.1/',
	'http://169.254.169.254/latest/meta-data/',
	'http://0.0.0.0/',
	'file:///etc/passwd',
	'ftp://example.com/',
	'http://example.com:8080/',
	'http://user:pass@1.1.1.1/',
];
$unsafeOk = true;
foreach ($unsafe as $url) {
	if (ProfileLinkVerifier::isSafeUrl($url)) {
		$unsafeOk = false;
		echo '  許可してはいけない URL: ' . $url . "\n";
	}
}
check('private/reserved IP・非 http(s)・非標準ポートを拒否', function () use ($unsafeOk): string {
	assertTrue($unsafeOk);
	return 'all rejected';
});

check('公開 IP は許可', function (): string {
	assertTrue(ProfileLinkVerifier::isSafeUrl('https://1.1.1.1/'));
	assertTrue(ProfileLinkVerifier::isSafeUrl('http://8.8.8.8/'));
	return 'true';
});

check('公開 HTTP は本人確認に使わない（MITM 対策）', function (): string {
	assertTrue(ProfileLinkVerifier::verifyUrl('http://8.8.8.8/', PROFILE_URL, 1.0, false) === false);
	return 'false';
});

check('allowPrivate=true（テスト用）は localhost を許可', function (): string {
	assertTrue(ProfileLinkVerifier::isSafeUrl('http://127.0.0.1:8080/', true));
	return 'true';
});

echo "\n=== ローカル HTTP サーバーでの取得・リダイレクト ===\n";

$port = 0;
$proc = null;
$pipes = [];
$tmp = sys_get_temp_dir() . '/hwr-verifier-' . bin2hex(random_bytes(4));
for ($attempt = 0; $attempt < 5 && $proc === null; $attempt++) {
	$candidate = random_int(18000, 19999);
	@mkdir($tmp, 0777, true);
	file_put_contents($tmp . '/backlink.html', '<html><body><a rel="me" href="http://127.0.0.1:' . $candidate . '/user/test-account">me</a></body></html>');
	file_put_contents($tmp . '/norel.html', '<html><body><a href="http://127.0.0.1:' . $candidate . '/user/test-account">me</a></body></html>');
	file_put_contents($tmp . '/redirect.php', '<?php header("Location: /backlink.html", true, 302);');
	$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
	$candidateProc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $candidate, '-t', $tmp], $descriptors, $candidatePipes);
	if (!is_resource($candidateProc)) {
		continue;
	}
	$ready = false;
	for ($i = 0; $i < 50; $i++) {
		$fp = @fsockopen('127.0.0.1', $candidate, $errno, $errstr, 0.1);
		if (is_resource($fp)) {
			fclose($fp);
			$ready = true;
			break;
		}
		usleep(100000);
	}
	if ($ready) {
		$port = $candidate;
		$proc = $candidateProc;
		$pipes = $candidatePipes;
	} else {
		proc_terminate($candidateProc);
		proc_close($candidateProc);
	}
}

try {
	check('ローカルサーバーが起動できた', function () use ($port): string {
		assertTrue($port > 0, 'no port');
		return 'port=' . $port;
	});
	if ($port > 0) {
		$base = 'http://127.0.0.1:' . $port;
		$profile = $base . '/user/test-account';

		check('backlink があるページは verified=true', function () use ($base, $profile): string {
			$result = ProfileLinkVerifier::verifyUrl($base . '/backlink.html', $profile, 3.0, true);
			assertTrue($result === true, 'result=' . var_export($result, true));
			return 'true';
		});

		check('backlink が無いページは verified=false', function () use ($base, $profile): string {
			$result = ProfileLinkVerifier::verifyUrl($base . '/norel.html', $profile, 3.0, true);
			assertTrue($result === false, 'result=' . var_export($result, true));
			return 'false';
		});

		check('302 リダイレクトを追って判定', function () use ($base, $profile): string {
			$result = ProfileLinkVerifier::verifyUrl($base . '/redirect.php', $profile, 3.0, true);
			assertTrue($result === true, 'result=' . var_export($result, true));
			return 'true';
		});

		check('存在しないパスは 404 => false', function () use ($base, $profile): string {
			$result = ProfileLinkVerifier::verifyUrl($base . '/not-found.html', $profile, 3.0, true);
			assertTrue($result === false, 'result=' . var_export($result, true));
			return 'false';
		});
	}
} finally {
	if (is_resource($proc)) {
		proc_terminate($proc);
		foreach ($pipes as $pipe) {
			if (is_resource($pipe)) {
				@fclose($pipe);
			}
		}
		proc_close($proc);
	}
	foreach (glob($tmp . '/*') ?: [] as $file) {
		@unlink($file);
	}
	@rmdir($tmp);
}

echo "\n=== キャッシュテーブル ===\n";

check('profile_link_verify テーブルを用意できる', function (): string {
	assertTrue(ProfileLinkVerifier::isReady(), 'not ready');
	return 'ready';
});

check('未保存ユーザーの statusForUser は空', function (): string {
	$status = ProfileLinkVerifier::statusForUser('019d0000-0000-7000-8000-000000000001', [
		['url' => 'https://example.com/'],
	]);
	assertTrue($status === []);
	return '[]';
});

echo "\nRESULT: OK={$ok} NG={$ng}\n";
if ($ng > 0) {
	exit(1);
}
exit(0);
