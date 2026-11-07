<?php
declare(strict_types=1);

namespace App\Support;

use App\Config;
use Throwable;

/**
 * 現地調査のメディア（画像・音声）アップロード。
 * V1 src/router/Api/Survey/Upload.php / Audio.php / src/function.php の convertToAvif 相当を移植する。
 *
 * 画像は GD で AVIF に変換し、外部画像サーバー（img CDN）へ転送する。
 * 開発環境は VALID_KEY 未設定のため転送は安全に失敗する（V1 と同じ）。
 */
final class Media
{
	/** 画像1枚あたりの最大サイズ（20MB） */
	public const MAX_IMAGE_BYTES = 20971520;
	/** 音声1件あたりの最大サイズ（10MB） */
	public const MAX_AUDIO_BYTES = 10485760;
	/** 1リクエストで受け付ける画像の最大枚数 */
	public const MAX_IMAGE_COUNT = 20;

	private const UPLOAD_ENDPOINT = 'https://upload.highwayradio.f5.si/upload.php';
	private const IMAGE_USER_AGENT = 'Highway-Radio-Image-Uploader/1.0 (+https://highwayradio.cloudfree.jp/)';
	private const AUDIO_USER_AGENT = 'Highway-Radio-Audio-Uploader/1.0 (+https://highwayradio.cloudfree.jp/)';

	/** @var list<string> */
	private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];
	/** @var list<string> */
	private const AUDIO_EXTENSIONS = ['mp3', 'm4a', 'ogg'];
	/** @var list<string> */
	private const AUDIO_MIMES = [
		'audio/mpeg',      // mp3
		'audio/mp4',       // m4a
		'audio/x-m4a',     // m4a
		'audio/ogg',       // ogg
		'application/ogg', // ogg
		'video/mp4',       // m4a（一部環境）
	];

	/**
	 * @return list<string>
	 */
	public static function imageTypes(): array
	{
		return self::IMAGE_TYPES;
	}

	/**
	 * @return list<string>
	 */
	public static function audioExtensions(): array
	{
		return self::AUDIO_EXTENSIONS;
	}

	/**
	 * @return list<string>
	 */
	public static function audioMimes(): array
	{
		return self::AUDIO_MIMES;
	}

	/**
	 * $_FILES['images'] を AVIF 化して img CDN へ転送し、保存されたファイル名を返す。
	 * 失敗・1件も対象が無い場合は空配列（V1 Upload.php 相当）。
	 *
	 * @param array<string,mixed> $files $_FILES['images']
	 * @return list<string>
	 */
	public static function uploadImages(string $mapId, array $files): array
	{
		$names = $files['name'] ?? [];
		if (!is_array($names) || $names === []) {
			return [];
		}

		$tempFiles = [];
		$count = count($names);
		for ($i = 0; $i < $count; $i++) {
			$tmpPath = (string) ($files['tmp_name'][$i] ?? '');
			$fileSize = (int) ($files['size'][$i] ?? 0);
			$fileError = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
			if ($tmpPath === '' || $fileError !== UPLOAD_ERR_OK) {
				continue;
			}
			$fileType = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
			if (!in_array($fileType, self::IMAGE_TYPES, true)) {
				continue;
			}
			if ($fileSize > self::MAX_IMAGE_BYTES) {
				continue;
			}
			$avifData = Image::toAvif($tmpPath, 80);
			if (!is_string($avifData) || $avifData === '') {
				continue;
			}
			$tempFiles[] = [
				'name' => bin2hex(random_bytes(6)) . '.avif',
				'data' => $avifData,
			];
		}
		if ($tempFiles === []) {
			return [];
		}

		$postFields = self::basePostFields($mapId);
		$tempPaths = [];
		$attached = 0;
		foreach ($tempFiles as $i => $file) {
			$tempPath = tempnam(sys_get_temp_dir(), 'avif_');
			if ($tempPath === false) {
				continue;
			}
			file_put_contents($tempPath, $file['data']);
			$tempPaths[] = $tempPath;
			$postFields['file[' . $i . ']'] = new \CURLFile($tempPath, 'image/avif', $file['name']);
			$attached++;
		}
		if ($attached === 0) {
			foreach ($tempPaths as $path) {
				@unlink($path);
			}
			return [];
		}

		$result = self::send($postFields, self::IMAGE_USER_AGENT);
		foreach ($tempPaths as $path) {
			@unlink($path);
		}

		if ($result === null || ($result['status'] ?? null) !== true) {
			return [];
		}
		// 1件でも拒否されたら全滅扱い（V1 と同じ）
		foreach (($result['return'] ?? []) as $ret) {
			if (!is_array($ret) || ($ret['code'] ?? null) !== 0) {
				return [];
			}
		}

		return array_map(static fn (array $file): string => (string) $file['name'], $tempFiles);
	}

	/**
	 * $_FILES['audio'] を img CDN へ転送し、保存されたファイル名を返す。
	 * 失敗時は null（呼び出し側で V1 と同じ 500/code99 を返す）。
	 *
	 * @param array<string,mixed> $file $_FILES['audio']
	 */
	public static function uploadAudio(string $mapId, array $file, string $mime): ?string
	{
		$name = (string) ($file['name'] ?? '');
		$tmpPath = (string) ($file['tmp_name'] ?? '');
		if ($tmpPath === '') {
			return null;
		}
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($ext, self::AUDIO_EXTENSIONS, true)) {
			return null;
		}
		$fileName = bin2hex(random_bytes(6)) . '.' . $ext;

		$postFields = self::basePostFields($mapId);
		$postFields['file[0]'] = new \CURLFile($tmpPath, $mime, $fileName);
		$result = self::send($postFields, self::AUDIO_USER_AGENT);
		if ($result === null) {
			return null;
		}
		if (($result['status'] ?? null) !== true || (($result['return'][0]['code'] ?? -1) !== 0)) {
			error_log('Audio upload rejected: ' . substr((string) json_encode($result, JSON_UNESCAPED_UNICODE), 0, 300));
			return null;
		}
		return $fileName;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function basePostFields(string $mapId): array
	{
		return [
			'apiKey' => (string) Config::get('legacy.valid_key', ''),
			'timestamp' => microtime(true),
			'uuidDir' => $mapId,
		];
	}

	/**
	 * img CDN へ multipart POST する（V1 の curl 呼び出し相当）。
	 *
	 * @param array<string,mixed> $postFields
	 * @return array<string,mixed>|null
	 */
	private static function send(array $postFields, string $userAgent): ?array
	{
		try {
			$ch = curl_init();
			if ($ch === false) {
				return null;
			}
			curl_setopt_array($ch, [
				CURLOPT_URL => self::UPLOAD_ENDPOINT,
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $postFields,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 60,
				CURLOPT_USERAGENT => $userAgent,
			]);
			$response = curl_exec($ch);
			if (curl_errno($ch) !== 0) {
				error_log('CURL Error: ' . curl_error($ch));
				$result = null;
			} else {
				$result = json_decode((string) $response, true);
			}
			// PHP 8.0 以降 curl_close() は不要（PHP 8.5 で deprecated）
		} catch (Throwable $e) {
			error_log('Media upload error: ' . $e->getMessage());
			return null;
		}
		return is_array($result) ? $result : null;
	}
}
