<?php
declare(strict_types = 1);

/**
 * Web Push（RFC8030 / RFC8291 / RFC8292）実装
 * - VAPID鍵（P-256）の生成・永続化
 * - メッセージの aes128gcm 暗号化（ECDH + HMAC-SHA256 + HKDF + AES-128-GCM）
 * - push エンドポイントへの送信
 */

function pushKeysDir(): string {
	$dir = \HWR_ROOT . "/data/internal";
	if(!\is_dir($dir)) @\mkdir($dir,0755,true);
	return $dir;
}

/** openssl.cnf のパスを探す（EC鍵生成時に必要） */
function pushOpenSslConfig(): string {
	$env = \getenv("OPENSSL_CONF");
	if($env && \is_file($env)) return (string)$env;
	$cands = [
		"C:/xampp/php/extras/openssl/openssl.cnf",
		"C:/xampp/php/openssl.cnf",
		"C:/Program Files/OpenSSL-Win64/bin/openssl.cnf",
		"/etc/ssl/openssl.cnf",
		"/usr/local/etc/openssl/openssl.cnf",
		"/etc/openssl.cnf",
	];
	foreach($cands as $c) {
		if(\is_file($c)) return $c;
	}
	return "";
}

/** VAPID 鍵ペアを生成・保存して返す（data/internal/vapid.json） */
function getVapidKeys(): array {
	$file = pushKeysDir()."/vapid.json";
	if(\file_exists($file)) {
		$data = \json_decode((string)@\file_get_contents($file),true);
		if(\is_array($data) && !empty($data["private"]) && !empty($data["public"]) && !empty($data["public_raw"])) {
			return $data;
		}
	}
	$opts = [
		"private_key_type" => OPENSSL_KEYTYPE_EC,
		"curve_name" => "prime256v1",
	];
	$cfg = pushOpenSslConfig();
	if($cfg !== "") $opts["config"] = $cfg;
	$res = \openssl_pkey_new($opts);
	if($res === false) throw new \RuntimeException("openssl EC key generation failed");
	$details = \openssl_pkey_get_details($res);
	$ec = $details["ec"] ?? null;
	if(!$ec || empty($ec["x"]) || empty($ec["y"]) || empty($ec["d"])) {
		throw new \RuntimeException("EC key details missing");
	}
	$publicRaw = "\x04".$ec["x"].$ec["y"]; // 65バイト（uncompressed）
	$data = [
		"private" => \base64_encode($ec["d"]),
		"public" => pushBase64UrlEncode($publicRaw),
		"public_raw" => \base64_encode($publicRaw),
	];
	@\file_put_contents($file,\json_encode($data),LOCK_EX);
	return $data;
}

function pushBase64UrlEncode(string $bin): string {
	return \rtrim(\strtr(\base64_encode($bin),"+/","-_"),"=");
}

function pushBase64UrlDecode(string $s): string {
	return \base64_decode(\strtr($s,"-_","+/").\str_repeat("=", (4 - \strlen($s) % 4) % 4));
}

function pushHmacSha256(string $key,string $data): string {
	return \hash_hmac("sha256",$data,$key,true);
}

/** HKDF-SHA256 (RFC5869) */
function pushHkdf(string $ikm,string $salt,string $info,int $len): string {
	$prk = \hash_hmac("sha256",$ikm,$salt,true);
	$t = "";
	$out = "";
	for($i = 1; \strlen($out) < $len; $i++) {
		$t = \hash_hmac("sha256",$t.$info.\chr($i),$prk,true);
		$out .= $t;
	}
	return \substr($out,0,$len);
}

/** DER長のエンコード */
function pushDerLen(int $len): string {
	if($len < 0x80) return \chr($len);
	$bytes = "";
	while($len > 0) {
		$bytes = \chr($len & 0xFF).$bytes;
		$len >>= 8;
	}
	return \chr(0x80 | \strlen($bytes)).$bytes;
}

function pushDerSeq(string $body): string {
	return "\x30".pushDerLen(\strlen($body)).$body;
}

function pushDerOctets(string $body): string {
	return "\x04".pushDerLen(\strlen($body)).$body;
}

function pushDerInt(string $body): string {
	return "\x02".pushDerLen(\strlen($body)).$body;
}

function pushDerBitString(string $body): string {
	return "\x03".pushDerLen(\strlen($body) + 1)."\x00".$body;
}

/** SEC1 (d 32B / pub 65B) から PKCS#8 秘密鍵 PEM を作る */
function pushRawPrivateKeyPem(string $d,string $publicRaw): string {
	// ECPrivateKey (SEC1 / RFC5915) — opensslが生成する形式と同じ構造にする
	// [0] namedCurve は EXPLICIT: OID の TLV ごと [0] で包む (a0 0a 06 08 ...)
	$paramTag = "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
	$pubBits = pushDerBitString($publicRaw); // [1] publicKey (EXPLICIT: BIT STRINGのTLVごと)
	$pubTag = "\xa1".pushDerLen(\strlen($pubBits)).$pubBits;
	$ecPriv = pushDerSeq(
		pushDerInt("\x01")
		.pushDerOctets($d)
		.$paramTag
		.$pubTag
	);
	// PrivateKeyInfo (RFC5208)
	$algId = "\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
	$p8 = pushDerSeq(pushDerInt("\x00").$algId.pushDerOctets($ecPriv));
	$pem = "-----BEGIN PRIVATE KEY-----\n".\chunk_split(\base64_encode($p8),64,"\n")."-----END PRIVATE KEY-----\n";
	return $pem;
}

/** 公開鍵 raw (65B) から SPKI PEM を作る */
function pushRawPublicKeyPem(string $publicRaw): string {
	$algId = "\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
	$spki = pushDerSeq($algId.pushDerBitString($publicRaw));
	$pem = "-----BEGIN PUBLIC KEY-----\n".\chunk_split(\base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
	return $pem;
}

/** ECDH: 自分の秘密raw と相手の公開raw(65B) から共有秘密を導出 */
function pushEcdhShared(string $privateRaw,string $peerPublicRaw): string {
	if(\strlen($peerPublicRaw) !== 65 || $peerPublicRaw[0] !== "\x04") return "";
	// openssl_pkey_derive が動く環境（主に本番Linux）ではそちらを使う
	if(\function_exists("openssl_pkey_derive")) {
		try {
			$privPem = pushRawPrivateKeyPem($privateRaw,$peerPublicRaw);
			$priv = \openssl_pkey_get_private($privPem);
			$pubPem = pushRawPublicKeyPem($peerPublicRaw);
			$pub = \openssl_pkey_get_public($pubPem);
			if($priv && $pub) {
				$shared = \openssl_pkey_derive($pub,$priv,64);
				if($shared !== false && \strlen($shared) === 32) return $shared;
			}
		} catch(\Throwable $e) {}
	}
	if(!\function_exists("gmp_init")) return "";
	// --- 純PHP実装（P-256 / gmp） ---
	$p = gmp_init("FFFFFFFF00000001000000000000000000000000FFFFFFFFFFFFFFFFFFFFFFFF",16);
	$a = gmp_sub($p,3);
	$b = gmp_init("5AC635D8AA3A93E7B3EBBD55769886BC651D06B0CC53B0F63BCE3C3E27D2604B",16);
	$n = gmp_init("FFFFFFFF00000000FFFFFFFFFFFFFFFFBCE6FAADA7179E84F3B9CAC2FC632551",16);
	$px = gmp_import(substr($peerPublicRaw,1,32),1,GMP_MSW_FIRST | GMP_BIG_ENDIAN);
	$py = gmp_import(substr($peerPublicRaw,33,32),1,GMP_MSW_FIRST | GMP_BIG_ENDIAN);
	$d = gmp_import($privateRaw,1,GMP_MSW_FIRST | GMP_BIG_ENDIAN);
	// 点が曲線上にあるか確認（y^2 = x^3 + ax + b）
	$lhs = gmp_mod(gmp_sub(gmp_mul($py,$py),gmp_add(gmp_add(gmp_mul($px,gmp_mul($px,$px)),gmp_mul($a,$px)),$b)),$p);
	if(gmp_cmp($lhs,0) !== 0) return "";
	$d = gmp_mod($d,$n);
	if(gmp_cmp($d,0) === 0) return "";
	// Montgomery ladder（LSB先行: Q=i番目の位置の 2^i・P を持っておく）
	$rx = gmp_init(0); $ry = gmp_init(0); // R = 無限遠点
	$qx = $px; $qy = $py; // Q = P (2^0)
	for($i = 0;$i <= 255;$i++) {
		if(gmp_testbit($d,$i)) {
			[$rx,$ry] = pushEcAdd([$rx,$ry],[$qx,$qy],$a,$p);
		}
		$dq = pushEcDouble([$qx,$qy],$a,$p);
		$qx = $dq[0]; $qy = $dq[1];
	}
	if(gmp_cmp($rx,0) === 0) return "";
	$shared = gmp_export($rx,1,GMP_MSW_FIRST | GMP_BIG_ENDIAN);
	return str_pad($shared,32,"\x00",STR_PAD_LEFT);
}

/** 楕円加算（affine座標） */
function pushEcAdd(array $p1,array $p2,$a,$p): array {
	[$x1,$y1] = $p1; [$x2,$y2] = $p2;
	if(gmp_cmp($x1,0) === 0 && gmp_cmp($y1,0) === 0) return [$x2,$y2];
	if(gmp_cmp($x2,0) === 0 && gmp_cmp($y2,0) === 0) return [$x1,$y1];
	if(gmp_cmp($x1,$x2) === 0) {
		if(gmp_cmp(gmp_add($y1,$y2),$p) === 0) {
			return [gmp_init(0),gmp_init(0)];
		}
		return pushEcDouble([$x1,$y1],$a,$p);
	}
	$s = gmp_mod(gmp_mul(gmp_sub($y2,$y1),gmp_invert(gmp_sub($x2,$x1),$p)),$p);
	$x3 = gmp_mod(gmp_sub(gmp_sub(gmp_mul($s,$s),$x1),$x2),$p);
	$y3 = gmp_mod(gmp_sub(gmp_mul($s,gmp_sub($x1,$x3)),$y1),$p);
	return [$x3,$y3];
}

/** 楕円2倍（affine座標） */
function pushEcDouble(array $pt,$a,$p): array {
	[$x1,$y1] = $pt;
	if(gmp_cmp($y1,0) === 0) return [gmp_init(0),gmp_init(0)];
	$s = gmp_mod(gmp_mul(gmp_add(gmp_mul(3,gmp_mul($x1,$x1)),$a),gmp_invert(gmp_mul(2,$y1),$p)),$p);
	$x3 = gmp_mod(gmp_sub(gmp_mul($s,$s),gmp_mul(2,$x1)),$p);
	$y3 = gmp_mod(gmp_sub(gmp_mul($s,gmp_sub($x1,$x3)),$y1),$p);
	return [$x3,$y3];
}

/** WebPush メッセージを aes128gcm で暗号化する（RFC8291） */
function pushEncrypt(string $payload,string $p256dhRaw,string $authSecret): array {
	$vapid = getVapidKeys();
	$serverPubRaw = (string)\base64_decode($vapid["public_raw"]);
	$serverPrivRaw = (string)\base64_decode($vapid["private"]);

	$salt = \random_bytes(16);
	$ecdh = pushEcdhShared($serverPrivRaw,$p256dhRaw);
	if($ecdh === "") throw new \RuntimeException("ECDH failed");
	// IKM = HMAC(HMAC(auth_secret, ecdh), "WebPush: info\0" || ua_pub || as_pub)
	$ikm = pushHmacSha256(
		pushHmacSha256($authSecret,$ecdh),
		"WebPush: info\0".$p256dhRaw.$serverPubRaw
	);
	$cek = pushHkdf($ikm,$salt,"Content-Encoding: aes128gcm\0",16);
	$nonce = pushHkdf($ikm,$salt,"Content-Encoding: nonce\0",12);

	// レコード本文: payload + 0x02 + パディング（4096バイトレコードに揃える）
	$record = $payload."\x02";
	if(strlen($record) > 4080) throw new \RuntimeException("payload too large");
	$cipher = \openssl_encrypt($record,"aes-128-gcm",$cek,OPENSSL_RAW_DATA,$nonce,$tag);
	if($cipher === false) throw new \RuntimeException("encrypt failed");

	// ヘッダー: salt(16) + rs(4, big-endian 4096) + idlen(1=65) + サーバー公開鍵(65)
	$header = $salt . \pack("N",4096) . "\x41" . $serverPubRaw;

	return [
		"body" => $header.$cipher.$tag,
		"public" => $vapid["public"],
	];
}

/** VAPID JWT (ES256) を作成する。$endpoint を渡すと aud をプッシュサービスの origin にする */
function pushVapidJwt(string $publicKey,string $endpoint = ""): string {
	$vapid = getVapidKeys();
	$privateRaw = (string)\base64_decode($vapid["private"]);
	$publicRaw = (string)\base64_decode($vapid["public_raw"]);
	$priv = \openssl_pkey_get_private(pushRawPrivateKeyPem($privateRaw,$publicRaw));
	if($priv === false) throw new \RuntimeException("vapid private key load failed");

	// aud: エンドポイントURLの origin（例: https://fcm.googleapis.com）。不明なら既定値
	$aud = "https://fcm.googleapis.com";
	if($endpoint !== "") {
		$ep = \parse_url($endpoint);
		if(!empty($ep["scheme"]) && !empty($ep["host"])) {
			$aud = $ep["scheme"]."://".$ep["host"];
		}
	}

	$header = pushBase64UrlEncode(\json_encode(["typ" => "JWT","alg" => "ES256"]));
	$claims = pushBase64UrlEncode(\json_encode([
		"aud" => $aud,
		"exp" => \time() + 3600,
		"sub" => "mailto:admin@highwayradio.cloudfree.jp",
	]));
	$signingInput = $header.".".$claims;
	if(!\openssl_sign($signingInput,$sig,$priv,OPENSSL_ALGO_SHA256)) {
		throw new \RuntimeException("vapid sign failed");
	}
	$raw = pushDerToRaw($sig);
	return $signingInput.".".pushBase64UrlEncode($raw);
}

/** ECDSA DER署名を raw r||s (64B) に変換する */
function pushDerToRaw(string $der): string {
	if(\strlen($der) < 8 || $der[0] !== "\x30") return $der;
	$i = 1;
	$i += (\ord($der[1]) & 0x80) ? 1 + (\ord($der[1]) & 0x7F) : 1;
	$parts = [];
	while($i < \strlen($der) && \count($parts) < 2) {
		if($der[$i] !== "\x02") { $i++; continue; }
		$blen = \ord($der[$i + 1]);
		$b = \substr($der,$i + 2,$blen);
		$i += 2 + $blen;
		if(\strlen($b) > 32) $b = \substr($b,-32);
		$parts[] = \str_pad($b,32,"\x00",STR_PAD_LEFT);
	}
	if(\count($parts) < 2) return $der;
	return $parts[0].$parts[1];
}

/**
 * サブスクリプションへプッシュ送信する
 * @return int HTTPステータスコード（0 = 接続失敗・例外。410/404 = エンドポイント無効）
 */
function pushSend(string $endpoint,string $p256dh,string $auth,string $payload): int {
	try {
		$enc = pushEncrypt($payload,pushBase64UrlDecode($p256dh),pushBase64UrlDecode($auth));
		$jwt = pushVapidJwt($enc["public"],$endpoint);
		$ch = \curl_init();
		\curl_setopt_array($ch,[
			CURLOPT_URL => $endpoint,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $enc["body"],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_HTTPHEADER => [
				"Content-Type: application/octet-stream",
				"Content-Encoding: aes128gcm",
				"TTL: 86400",
				"Urgency: normal",
				"Authorization: vapid t=".$jwt.", k=".$enc["public"],
			],
		]);
		$response = \curl_exec($ch);
		$status = (int)\curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
		return $response !== false ? $status : 0;
	} catch(\Throwable $e) {
		\error_log("pushSend: ".$e->getMessage());
		return 0;
	}
}

/* ============================================================
 * サブスクリプション管理（data/internal/push_subs/{userId}.json）
 * PWA はテーブルを使わない（JSONファイル方式・アカウントごと）
 * ============================================================ */

function pushSubDir(): string {
	$dir = \HWR_ROOT . "/data/internal/push_subs";
	if(!\is_dir($dir)) @\mkdir($dir,0755,true);
	return $dir;
}

/** 有効なサブスクリプションなら正規化して返す（無効なら null） */
function pushNormalizeSubscription(array $sub): ?array {
	$endpoint = \trim((string)($sub["endpoint"] ?? ""));
	$p256dh = \trim((string)($sub["p256dh"] ?? ""));
	$auth = \trim((string)($sub["auth"] ?? ""));
	if($endpoint === "" || \strlen($endpoint) > 1024) return null;
	// 実ブラウザのエンドポイントはHTTPSのみ。ローカル検証用に loopback/プライベートホストは HTTP も許可
	if(!\preg_match("#^https://#i",$endpoint)) {
		if(!\preg_match("#^http://(127\.0\.0\.1|localhost|192\.168\.1\.73)(:\d+)?/#i",$endpoint)) return null;
	}
	$pub = pushBase64UrlDecode($p256dh);
	$key = pushBase64UrlDecode($auth);
	if(\strlen($pub) !== 65 || $pub[0] !== "\x04") return null;
	if(\strlen($key) !== 16) return null;
	// 正規化（base64urlで保存し直す＝改竄・重複の揺れを吸収）
	return [
		"endpoint" => $endpoint,
		"p256dh" => pushBase64UrlEncode($pub),
		"auth" => pushBase64UrlEncode($key),
		"created_at" => \date("Y-m-d H:i:s"),
	];
}

function pushGetSubscriptions(string $userId): array {
	if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$userId)) return [];
	$file = pushSubDir()."/".$userId.".json";
	if(!\is_file($file)) return [];
	$data = \json_decode((string)@\file_get_contents($file),true);
	if(!\is_array($data)) return [];
	return \array_values(\array_filter($data,fn($s) => \is_array($s) && !empty($s["endpoint"])));
}

/** サブスクリプションを追加（endpoint重複は置き換え・1ユーザー最大20件） */
function pushAddSubscription(string $userId,array $sub): bool {
	if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$userId)) return false;
	$norm = pushNormalizeSubscription($sub);
	if($norm === null) return false;
	$file = pushSubDir()."/".$userId.".json";
	$subs = pushGetSubscriptions($userId);
	$subs = \array_values(\array_filter($subs,fn($s) => ($s["endpoint"] ?? "") !== $norm["endpoint"]));
	$subs[] = $norm;
	$subs = \array_slice($subs,-20); // 最新20件のみ保持
	return \file_put_contents($file,\json_encode($subs,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX) !== false;
}

/** サブスクリプションを削除（endpoint一致） */
function pushRemoveSubscription(string $userId,string $endpoint): bool {
	if(!\preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i",$userId)) return false;
	$file = pushSubDir()."/".$userId.".json";
	$subs = pushGetSubscriptions($userId);
	$new = \array_values(\array_filter($subs,fn($s) => ($s["endpoint"] ?? "") !== $endpoint));
	if(\count($new) === \count($subs)) return true;
	return \file_put_contents($file,\json_encode($new,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX) !== false;
}

/** VAPID公開鍵（base64url）を返す */
function pushPublicKey(): string {
	return getVapidKeys()["public"];
}

/**
 * 全サブスクライバーへお知らせプッシュを送る（ベストエフォート・失敗はログのみ）
 * $notice: {id,title,type,content}
 */
function pushNoticeToSubscribers(array $notice): void {
	$dir = pushSubDir();
	if(!\is_dir($dir)) return;
	$payload = \json_encode([
		"id" => (string)($notice["id"] ?? ""),
		"title" => \mb_substr((string)($notice["title"] ?? ""),0,80),
		"type" => (string)($notice["type"] ?? "info"),
		"body" => \mb_substr(\trim((string)($notice["content"] ?? "")),0,180),
	],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
	$sent = 0;
	foreach(\glob($dir."/*.json") ?: [] as $file) {
		$subs = \json_decode((string)@\file_get_contents($file),true);
		if(!\is_array($subs)) continue;
		$changed = false;
		foreach($subs as $i => $sub) {
			if(!\is_array($sub) || empty($sub["endpoint"])) continue;
			$status = pushSend((string)$sub["endpoint"],(string)$sub["p256dh"],(string)$sub["auth"],$payload);
			if($status >= 200 && $status < 300) {
				$sent++;
			} elseif($status === 410 || $status === 404) {
				// エンドポイント無効（410 Gone 等）→ サブスクリプションを清掃
				\error_log("pushNoticeToSubscribers: drop dead endpoint=".\substr((string)$sub["endpoint"],0,60)." status=".$status);
				unset($subs[$i]);
				$changed = true;
			} else {
				// 一時エラー（接続失敗・5xx 等）は次回再送に委ねる
				\error_log("pushNoticeToSubscribers: failed endpoint=".\substr((string)$sub["endpoint"],0,60)." status=".$status);
			}
		}
		if($changed) {
			@\file_put_contents($file,\json_encode(\array_values($subs),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
		}
	}
	\error_log("pushNoticeToSubscribers: notice=".$notice["id"]." sent=".$sent);
}
