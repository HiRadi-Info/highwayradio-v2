<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\NoticeRepository;

/**
 * お知らせ行を noticeItem（docs/CONTRACT.md §6.0）へ変換する。
 */
final class NoticePresenter
{
	/** @var array<string,string> */
	private const TYPE_LABELS = [
		'notice' => 'お知らせ',
		'maintenance' => 'メンテナンス',
		'issue' => 'データ問題',
		'alert' => '緊急連絡',
	];

	/**
	 * @param list<array<string,mixed>> $rows
	 * @return list<array<string,mixed>>
	 */
	public static function items(array $rows): array
	{
		$items = [];
		foreach ($rows as $row) {
			$id = (string) ($row['id'] ?? '');
			$items[] = [
				'id' => $id,
				'title' => (string) ($row['title'] ?? ''),
				'type_label' => self::TYPE_LABELS[(string) ($row['type'] ?? '')] ?? 'お知らせ',
				'date' => Dates::format($row['updated_at'] ?? null),
				'url' => $id !== '' ? url('notice.show', ['id' => $id]) : url('notice'),
			];
		}
		return $items;
	}

	public static function typeLabel(string $type): string
	{
		return self::TYPE_LABELS[$type] ?? 'お知らせ';
	}

	/**
	 * お知らせ本文の表示用 HTML（信頼済み HTML）。
	 *
	 * 旧プレーンテキストは nl2br(e()) で互換表示し、TinyMCE の HTML はサニタイズして返す。
	 */
	public static function bodyHtml(string $content): string
	{
		return NoticeHtml::toHtml($content);
	}
}
