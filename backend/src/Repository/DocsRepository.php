<?php
declare(strict_types=1);

namespace App\Repository;

/**
 * 資料（data/internal/docs/*.json）の読み取り専用リポジトリ。
 * V1 src/docs.php の読み取り系（docsAll / docsNormalizeDoc / docsFindByTitle 等）を移植する。
 */
final class DocsRepository
{
	private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

	public static function dir(): string
	{
		return content_path('internal/docs');
	}

	public static function validId(string $id): bool
	{
		return preg_match(self::UUID_PATTERN, $id) === 1;
	}

	/**
	 * 資料JSONを正規化する（V1 docsNormalizeDoc）。
	 *
	 * @param array<string,mixed> $doc
	 * @return array<string,mixed>
	 */
	public static function normalizeDoc(array $doc): array
	{
		$toStr = static fn (mixed $v): string => is_scalar($v) ? (string) $v : '';
		$toList = static function (mixed $v) use ($toStr): array {
			return array_values(array_filter(array_map($toStr, is_array($v) ? $v : []), static fn (string $s): bool => $s !== ''));
		};

		$doc['schema'] = (int) ($doc['schema'] ?? 1);
		$doc['id'] = $toStr($doc['id'] ?? '');
		$doc['title'] = $toStr($doc['title'] ?? '');
		$doc['tags'] = $toList($doc['tags'] ?? []);
		$doc['owner'] = $toStr($doc['owner'] ?? '');
		$doc['ownerName'] = $toStr($doc['ownerName'] ?? '');
		$doc['ownerUserId'] = $toStr($doc['ownerUserId'] ?? '');
		$doc['coAuthors'] = array_values(array_filter(is_array($doc['coAuthors'] ?? null) ? $doc['coAuthors'] : [], 'is_array'));
		$doc['markdown'] = $toStr($doc['markdown'] ?? '');
		$doc['images'] = $toList($doc['images'] ?? []);
		$doc['thumbnail'] = $toStr($doc['thumbnail'] ?? '');
		$status = $toStr($doc['status'] ?? 'draft');
		$doc['status'] = in_array($status, ['draft', 'published', 'deleted'], true) ? $status : 'draft';
		$doc['createdAt'] = $toStr($doc['createdAt'] ?? '');
		$doc['updatedAt'] = $toStr($doc['updatedAt'] ?? '');
		$doc['updatedBy'] = $toStr($doc['updatedBy'] ?? '');
		$doc['updatedByName'] = $toStr($doc['updatedByName'] ?? '');
		$doc['publishedAt'] = $toStr($doc['publishedAt'] ?? '');
		$doc['oldTitles'] = $toList($doc['oldTitles'] ?? []);

		return $doc;
	}

	/**
	 * 全資料（既定は公開分のみ・更新日時の降順）。
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function all(bool $includeHidden = false): array
	{
		$dir = self::dir();
		if (!is_dir($dir)) {
			return [];
		}

		$docs = [];
		foreach (glob($dir . '/*.json') ?: [] as $file) {
			$data = json_decode((string) @file_get_contents($file), true);
			if (!is_array($data)) {
				continue;
			}
			$doc = self::normalizeDoc($data);
			if (!self::validId($doc['id'])) {
				continue;
			}
			if (!$includeHidden && $doc['status'] !== 'published') {
				continue;
			}
			$docs[] = $doc;
		}

		usort($docs, static fn (array $a, array $b): int => strcmp((string) $b['updatedAt'], (string) $a['updatedAt']));
		return $docs;
	}

	/**
	 * タイトルから探す（大文字小文字は同一視）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findByTitle(string $title, bool $includeHidden = false): ?array
	{
		$key = self::normalizedTitleKey($title);
		if ($key === '') {
			return null;
		}
		foreach (self::all($includeHidden) as $doc) {
			if (self::normalizedTitleKey((string) $doc['title']) === $key) {
				return $doc;
			}
		}
		return null;
	}

	/**
	 * 旧タイトルから探す（リネーム後の301リダイレクト用）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findByOldTitle(string $title): ?array
	{
		$key = self::normalizedTitleKey($title);
		if ($key === '') {
			return null;
		}
		foreach (self::all(true) as $doc) {
			if ($doc['status'] === 'deleted') {
				continue;
			}
			foreach ($doc['oldTitles'] as $oldTitle) {
				if (self::normalizedTitleKey((string) $oldTitle) === $key) {
					return $doc;
				}
			}
		}
		return null;
	}

	/**
	 * V1 docsNormalizeTitle 相当。
	 */
	public static function normalizeTitle(string $title): string
	{
		$title = str_replace(["\r", "\n", "\t"], ' ', $title);
		$title = preg_replace('~[\x00-\x1F\x7F]~u', '', $title) ?? '';
		$title = preg_replace('~[ \x{3000}]+~u', ' ', $title) ?? '';
		return trim($title);
	}

	private static function normalizedTitleKey(string $title): string
	{
		return mb_strtolower(self::normalizeTitle($title));
	}

	/**
	 * いいね数（data/account/{userId}/doclike/{docId} の空ファイル数）。
	 */
	public static function likeCount(string $docId): int
	{
		if (!self::validId($docId)) {
			return 0;
		}
		$dir = content_path('account');
		if (!is_dir($dir)) {
			return 0;
		}
		$count = 0;
		foreach (glob($dir . '/*/doclike/' . $docId) ?: [] as $file) {
			if (is_file($file)) {
				$count++;
			}
		}
		return $count;
	}
}
