<?php
declare(strict_types=1);

namespace App\Support;

use App\Config;
use Throwable;

/**
 * Cloudflare Turnstile のサーバー側検証（V1 src/function.php の validateTurnstile 相当）。
 */
final class Turnstile
{
	/**
	 * @return array{0:bool,1:?string} [成功, エラー内容]
	 */
	public static function verify(string $token): array
	{
		$secret = (string) Config::get('legacy.turnstile_secret', '');
		// ローカル開発: シークレット未設定・Cloudflare 公式テストキーなら素通し（本番では必ず実キーを設定する）
		if (Config::env() !== 'production' && ($secret === '' || preg_match('/^[123]x0+/', $secret) === 1)) {
			return [true, null];
		}

		try {
			$payload = json_encode([
				'secret' => $secret,
				'response' => $token,
				'remoteip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null,
			]);
			$ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
			curl_setopt_array($ch, [
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $payload,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_TIMEOUT => 10,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			]);
			$res = curl_exec($ch);
			$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			$error = curl_error($ch);

			if ($res === false || $status !== 200) {
				error_log("turnstile: http={$status} err={$error}");
				return [false, 'turnstile: request failed'];
			}
			$json = json_decode((string) $res, true);
			if (!is_array($json)) {
				return [false, 'turnstile: invalid response'];
			}
			if ($json['success'] ?? false) {
				return [true, null];
			}
			return [false, implode(', ', $json['error-codes'] ?? ['unknown'])];
		} catch (Throwable $e) {
			error_log('Cloudflare Error: ' . $e->getMessage());
			return [false, $e->getMessage()];
		}
	}
}
