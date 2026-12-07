<?php
declare(strict_types=1);

namespace App\Repository;

use App\Support\InfoPanelConflictException;

/**
 * トップページ「情報板」のデータアクセス。
 *
 * 本文は V1 と共通の CSV 形式（data/internal/info_panel_1〜4.csv）を維持し、
 * パネル見出しだけ data/internal/info_panel_config.json に保存する。
 * 本文を CSV のままにしておくことで、V1 側の /api/info-panel とも互換性を保つ。
 */
final class InfoPanelRepository
{
	public const PANEL_COUNT = 4;
	public const MAX_ENTRIES = 30;
	public const MAX_TITLE_LENGTH = 40;
	public const MAX_DESC_LENGTH = 200;

	/** @var array<int,string> */
	private const DEFAULT_TITLES = [
		1 => '更新情報（自動）',
		2 => 'ニュース・障害情報',
		3 => '注意事項',
		4 => 'その他',
	];

	private const CONFIG_PATH = 'internal/info_panel_config.json';

	/**
	 * 見出し未設定時の既定値。
	 *
	 * @return array<int,string>
	 */
	public static function defaultTitles(): array
	{
		return self::DEFAULT_TITLES;
	}

	/**
	 * 保存済みのパネル見出し（未設定・破損時は既定値）。
	 *
	 * @return array<int,string>
	 */
	public static function titles(): array
	{
		$titles = self::DEFAULT_TITLES;
		$file = self::configPath();
		if (!is_file($file)) {
			return $titles;
		}
		$decoded = json_decode((string) @file_get_contents($file), true);
		if (!is_array($decoded)) {
			return $titles;
		}
		$rawTitles = $decoded['titles'] ?? null;
		if (!is_array($rawTitles)) {
			return $titles;
		}
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$value = $rawTitles[(string) $index] ?? $rawTitles[$index] ?? null;
			if (!is_string($value)) {
				continue;
			}
			$value = self::cleanText($value);
			if ($value !== '') {
				$titles[$index] = mb_substr($value, 0, self::MAX_TITLE_LENGTH);
			}
		}
		return $titles;
	}

	/**
	 * CSV 1ファイル分（1行 = 1エントリ）を読み取る。
	 *
	 * @return list<array{desc1:string,desc2:string,icon:string,foreground:string,center1:bool,center2:bool}>
	 */
	public static function entries(int $index): array
	{
		if ($index < 1 || $index > self::PANEL_COUNT) {
			return [];
		}
		$file = self::csvPath($index);
		if (!is_file($file)) {
			return [];
		}
		$handle = @fopen($file, 'rb');
		if ($handle === false) {
			return [];
		}

		$entries = [];
		try {
			while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
				if (!is_array($row) || count($row) < 2) {
					continue;
				}
				$desc1 = (string) ($row[0] ?? '');
				$desc2 = (string) ($row[1] ?? '');
				if ($desc1 === '' && $desc2 === '') {
					continue;
				}
				$foreground = (string) ($row[3] ?? '');
				$entries[] = [
					'desc1' => $desc1,
					'desc2' => $desc2,
					'icon' => (string) ($row[2] ?? ''),
					'foreground' => in_array($foreground, ['2', '3'], true) ? $foreground : '',
					'center1' => ($row[4] ?? '') === 'center',
					'center2' => ($row[5] ?? '') === 'center',
				];
			}
		} finally {
			fclose($handle);
		}
		return $entries;
	}

	/**
	 * 保存前の状態を表すフィンガープリント（競合検出用）。
	 *
	 * @return array{config:string,panels:array<int,string>}
	 */
	public static function fingerprints(): array
	{
		$panels = [];
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$panels[$index] = self::fingerprint(self::csvPath($index));
		}
		return [
			'config' => self::fingerprint(self::configPath()),
			'panels' => $panels,
		];
	}

	/**
	 * 見出しと4パネル分のエントリを保存する。
	 *
	 * @param mixed $panelsInput       {"1":[{desc1,desc2,icon,foreground,center1,center2},...],...}
	 * @param mixed $titlesInput       {"1":"見出し",...}
	 * @param mixed $fingerprintsInput 画面表示時の fingerprints()
	 *
	 * @throws InfoPanelConflictException 他の管理者が先に保存した場合
	 * @throws \InvalidArgumentException  入力値が不正な場合
	 */
	public static function save(mixed $panelsInput, mixed $titlesInput, mixed $fingerprintsInput): void
	{
		$current = self::fingerprints();
		$expected = is_array($fingerprintsInput) ? $fingerprintsInput : [];
		if (self::stringValue($expected['config'] ?? '') !== $current['config']) {
			throw new InfoPanelConflictException('他の管理者が情報板を更新しました。ページを再読み込みしてください。');
		}
		$expectedPanels = is_array($expected['panels'] ?? null) ? $expected['panels'] : [];
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$expectedHash = self::stringValue($expectedPanels[$index] ?? $expectedPanels[(string) $index] ?? '');
			if ($expectedHash !== $current['panels'][$index]) {
				throw new InfoPanelConflictException('他の管理者が情報板を更新しました。ページを再読み込みしてください。');
			}
		}

		$titles = self::validateTitles($titlesInput);
		$panelsSource = is_array($panelsInput) ? $panelsInput : [];
		$panels = [];
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$rawPanel = $panelsSource[$index] ?? $panelsSource[(string) $index] ?? null;
			if (!is_array($rawPanel)) {
				throw new \InvalidArgumentException('パネル' . $index . 'のデータが不正です。');
			}
			$panels[$index] = self::validateEntries($rawPanel, $index);
		}

		// 変更のあったファイルだけを書き換える（無変更の保存でフィンガープリントを変えない）。
		$writes = [];
		$configFile = self::configPath();
		$titlesForJson = [];
		foreach ($titles as $index => $title) {
			$titlesForJson[(string) $index] = $title;
		}
		$configContents = self::jsonContents(['titles' => $titlesForJson]);
		if (self::readFile($configFile) !== $configContents) {
			$writes[$configFile] = $configContents;
		}
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$file = self::csvPath($index);
			$contents = self::csvContents($panels[$index]);
			if (self::readFile($file) !== $contents) {
				$writes[$file] = $contents;
			}
		}

		self::writeAll($writes);
	}

	/**
	 * 見出しの検証・正規化。空なら既定値にする。
	 *
	 * @return array<int,string>
	 */
	private static function validateTitles(mixed $input): array
	{
		$source = is_array($input) ? $input : [];
		$titles = [];
		for ($index = 1; $index <= self::PANEL_COUNT; $index++) {
			$title = self::cleanText(self::stringValue($source[$index] ?? $source[(string) $index] ?? ''));
			if ($title === '') {
				$title = self::DEFAULT_TITLES[$index];
			}
			if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
				throw new \InvalidArgumentException(
					'パネル' . $index . 'の見出しは' . self::MAX_TITLE_LENGTH . '文字以内にしてください。'
				);
			}
			$titles[$index] = $title;
		}
		return $titles;
	}

	/**
	 * 1パネル分のエントリ検証・正規化。
	 *
	 * @param array<mixed> $rows
	 * @return list<array{desc1:string,desc2:string,icon:string,foreground:string,center1:bool,center2:bool}>
	 */
	private static function validateEntries(array $rows, int $panelIndex): array
	{
		if (count($rows) > self::MAX_ENTRIES) {
			throw new \InvalidArgumentException(
				'パネル' . $panelIndex . 'のエントリは' . self::MAX_ENTRIES . '件以内にしてください。'
			);
		}

		$result = [];
		$number = 0;
		foreach (array_values($rows) as $row) {
			if (!is_array($row)) {
				throw new \InvalidArgumentException('パネル' . $panelIndex . 'のエントリ形式が不正です。');
			}
			$number++;
			$desc1 = self::cleanText(self::stringValue($row['desc1'] ?? ''));
			$desc2 = self::cleanText(self::stringValue($row['desc2'] ?? ''));
			if ($desc1 === '' && $desc2 === '') {
				continue;
			}
			if (mb_strlen($desc1) > self::MAX_DESC_LENGTH) {
				throw new \InvalidArgumentException(
					'パネル' . $panelIndex . 'の' . $number . '行目の1行目は' . self::MAX_DESC_LENGTH . '文字以内にしてください。'
				);
			}
			if (mb_strlen($desc2) > self::MAX_DESC_LENGTH) {
				throw new \InvalidArgumentException(
					'パネル' . $panelIndex . 'の' . $number . '行目の2行目は' . self::MAX_DESC_LENGTH . '文字以内にしてください。'
				);
			}

			$icon = trim(self::stringValue($row['icon'] ?? ''));
			if ($icon !== '') {
				if (preg_match('/\A[a-z0-9_-]+\z/i', $icon) !== 1) {
					throw new \InvalidArgumentException('パネル' . $panelIndex . 'の' . $number . '行目のアイコン名が不正です。');
				}
				if (!is_file(public_path('data/img/info/' . $icon . '.svg'))) {
					throw new \InvalidArgumentException('パネル' . $panelIndex . 'の' . $number . '行目のアイコンが見つかりません: ' . $icon);
				}
			}

			$foreground = self::stringValue($row['foreground'] ?? '');
			if (!in_array($foreground, ['', '2', '3'], true)) {
				throw new \InvalidArgumentException('パネル' . $panelIndex . 'の' . $number . '行目の前景画像が不正です。');
			}

			$result[] = [
				'desc1' => $desc1,
				'desc2' => $desc2,
				'icon' => $icon,
				'foreground' => $foreground,
				'center1' => self::truthy($row['center1'] ?? false),
				'center2' => self::truthy($row['center2'] ?? false),
			];
		}
		return $result;
	}

	/**
	 * CSV の内容を組み立てる（fgetcsv と対になる fputcsv を使用）。
	 *
	 * @param list<array{desc1:string,desc2:string,icon:string,foreground:string,center1:bool,center2:bool}> $entries
	 */
	private static function csvContents(array $entries): string
	{
		$handle = fopen('php://temp', 'r+');
		if ($handle === false) {
			throw new \RuntimeException('CSVの生成に失敗しました。');
		}
		foreach ($entries as $entry) {
			fputcsv($handle, [
				$entry['desc1'],
				$entry['desc2'],
				$entry['icon'],
				$entry['foreground'],
				$entry['center1'] ? 'center' : '',
				$entry['center2'] ? 'center' : '',
			], ',', '"', '');
		}
		rewind($handle);
		$contents = (string) stream_get_contents($handle);
		fclose($handle);
		return $contents;
	}

	/**
	 * @param array<string,mixed> $data
	 */
	private static function jsonContents(array $data): string
	{
		$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
		if (!is_string($json)) {
			throw new \RuntimeException('設定JSONの生成に失敗しました。');
		}
		return $json . "\n";
	}

	/**
	 * 複数ファイルを一時ファイル経由で置き換える。
	 *
	 * @param array<string,string> $writes 実パス => 内容
	 */
	private static function writeAll(array $writes): void
	{
		if ($writes === []) {
			return;
		}

		/** @var array<string,string> $tempFiles */
		$tempFiles = [];
		try {
			foreach ($writes as $file => $contents) {
				$dir = dirname($file);
				if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
					throw new \RuntimeException('保存先ディレクトリを作成できません。');
				}
				$temp = @tempnam($dir, '.info-panel-');
				if ($temp === false) {
					throw new \RuntimeException('一時ファイルを作成できません。');
				}
				$tempFiles[$file] = $temp;
				if (@file_put_contents($temp, $contents, LOCK_EX) === false) {
					throw new \RuntimeException('ファイルに書き込めません: ' . basename($file));
				}
				@chmod($temp, 0644);
			}
			foreach ($tempFiles as $file => $temp) {
				if (!@rename($temp, $file)) {
					throw new \RuntimeException('ファイルを置き換えられません: ' . basename($file));
				}
				unset($tempFiles[$file]);
			}
		} finally {
			foreach ($tempFiles as $temp) {
				if (is_string($temp) && is_file($temp)) {
					@unlink($temp);
				}
			}
		}
	}

	private static function csvPath(int $index): string
	{
		return content_path('internal/info_panel_' . $index . '.csv');
	}

	private static function configPath(): string
	{
		return content_path(self::CONFIG_PATH);
	}

	private static function fingerprint(string $file): string
	{
		if (!is_file($file)) {
			return '';
		}
		$hash = @hash_file('sha256', $file);
		return is_string($hash) ? $hash : '';
	}

	private static function readFile(string $file): ?string
	{
		if (!is_file($file)) {
			return null;
		}
		$contents = @file_get_contents($file);
		return is_string($contents) ? $contents : null;
	}

	private static function stringValue(mixed $value): string
	{
		return is_string($value) ? $value : '';
	}

	private static function cleanText(string $value): string
	{
		$value = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $value);
		$value = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
		return trim($value);
	}

	private static function truthy(mixed $value): bool
	{
		return $value === true || $value === 1 || $value === '1';
	}
}
