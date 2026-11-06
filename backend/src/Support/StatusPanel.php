<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\CommentRepository;
use App\Repository\DetailRepository;
use App\Repository\StationRepository;
use Throwable;

/**
 * 右カラムの稼働状況パネル（SSR で実データを表示）。
 * V1 src/function.php の statusPanelHtml() と js/main.js の描画、
 * src/router/Api/Status.php・Api/Latest.php 相当を読み取り専用で実装する。
 */
final class StatusPanel
{
	public static function html(): string
	{
		try {
			return self::build();
		} catch (Throwable $e) {
			error_log('StatusPanel error: ' . $e->getMessage());
			return self::placeholderHtml();
		}
	}

	private static function build(): string
	{
		$summary = [
			'all' => StationRepository::countAll(),
			'check' => DetailRepository::surveyedStationCount(),
			'survey' => DetailRepository::surveyCount(),
			'img' => DetailRepository::imageCount(),
			'audio' => DetailRepository::audioCount(),
		];

		$html = "\t\t\t\t<h2>稼働状況</h2>\n"
			. "\t\t\t\t<small>推定値です。実際とずれている可能性があります。</small>\n"
			. "\t\t\t\t<div class=\"status-grid\">\n";
		foreach ([
			'all' => ['全局数', 'status-all'],
			'check' => ['調査済み局数', 'status-check'],
			'survey' => ['現地調査数', 'status-survey'],
			'img' => ['登録画像', 'status-img'],
			'audio' => ['登録音声', 'status-audio'],
		] as $key => [$label, $class]) {
			$html .= "\t\t\t\t\t<span>" . e($label) . "</span>\n"
				. "\t\t\t\t\t<strong class=\"" . $class . "\">" . e((string) $summary[$key]) . "</strong>\n";
		}
		$html .= "\t\t\t\t</div>\n";

		$html .= "\t\t\t\t<h2>現地調査更新</h2>\n"
			. "\t\t\t\t<div class=\"survey-latest\">" . self::surveyLatestHtml() . "</div>\n";
		$html .= "\t\t\t\t<h2>予備調査更新</h2>\n"
			. "\t\t\t\t<div class=\"check-latest\">" . self::checkLatestHtml() . "</div>\n";
		$html .= "\t\t\t\t<h2>コメント更新</h2>\n"
			. "\t\t\t\t<div class=\"comment-latest\">" . self::commentLatestHtml() . "</div>\n";

		return $html;
	}

	/**
	 * 現地調査更新（detail JOIN map 相当・最新5件）。
	 */
	private static function surveyLatestHtml(): string
	{
		$rows = DetailRepository::latestSurveys(5);
		if ($rows === []) {
			return '<small>まだ調査はありません。</small>';
		}
		$mapIds = [];
		foreach ($rows as $row) {
			$mapIds[] = (string) $row['map'];
		}
		$stations = StationRepository::findSummariesByIds($mapIds);

		$html = '';
		foreach ($rows as $row) {
			$mapId = (string) $row['map'];
			$station = $stations[$mapId] ?? null;
			if ($station === null) {
				continue;
			}
			$html .= self::latestTile(
				$station,
				[(string) ($row['date'] ?? '')],
				mb_strimwidth((string) ($row['memo'] ?? ''), 0, 40, '…'),
				false,
				'',
			);
		}
		return $html === '' ? '<small>まだ調査はありません。</small>' : $html;
	}

	/**
	 * 予備調査更新（map ORDER BY updated_at DESC LIMIT 5）。
	 */
	private static function checkLatestHtml(): string
	{
		$rows = StationRepository::latestUpdated(5);
		if ($rows === []) {
			return '<small>まだ更新はありません。</small>';
		}
		$html = '';
		foreach ($rows as $row) {
			$updated = (string) ($row['updated_at'] ?? '');
			$date = $updated !== '' ? explode(' ', $updated)[0] : '';
			$html .= self::latestTile(
				$row,
				[(string) ($row['road_name'] ?? ''), $date],
				null,
				false,
				'',
			);
		}
		return $html === '' ? '<small>まだ更新はありません。</small>' : $html;
	}

	/**
	 * コメント更新（comment ORDER BY updated_at DESC LIMIT 5）。
	 */
	private static function commentLatestHtml(): string
	{
		$rows = CommentRepository::latest(5);
		if ($rows === []) {
			return '<small>まだコメントはありません。</small>';
		}
		$mapIds = [];
		foreach ($rows as $row) {
			$mapIds[] = (string) $row['map_id'];
		}
		$stations = StationRepository::findSummariesByIds($mapIds);

		$html = '';
		foreach ($rows as $row) {
			$station = $stations[(string) $row['map_id']] ?? null;
			if ($station === null) {
				continue;
			}
			$updated = (string) ($row['updated_at'] ?? '');
			$date = $updated !== '' ? explode(' ', $updated)[0] : '';
			$comment = mb_substr((string) ($row['name'] ?? ''), 0, 20) . ': '
				. mb_strimwidth((string) ($row['content'] ?? ''), 0, 40, '…');
			$html .= self::latestTile($station, [$comment, $date], null, true, ' comment-latest-tile');
		}
		return $html === '' ? '<small>まだコメントはありません。</small>' : $html;
	}

	/**
	 * サイドバーの最新情報タイル（V1 js/main.js の生成HTMLに合わせる）。
	 *
	 * @param array<string,mixed> $station
	 * @param list<string>        $lines
	 */
	private static function latestTile(array $station, array $lines, ?string $body, bool $smallTitle, string $extraClass): string
	{
		$numberingUrl = StationPresenter::numberingUrl($station['road_code'] ?? null);
		$detailUrl = url('detail', ['id' => StationPresenter::detailId($station)]);
		$fontSize = $smallTitle ? '1rem' : '1.1rem';

		$html = '<a href="' . e($detailUrl) . '" class="tile latest-tile' . $extraClass . '">';
		if ($numberingUrl !== '') {
			$html .= '<img src="' . e($numberingUrl) . '" class="img-radius-0" alt="ナンバリング">';
		}
		$html .= '<div style="flex: 1; min-width: 0;">';
		$html .= '<div style="font-weight: bold; font-size: ' . $fontSize . '; margin-bottom: 4px;">' . e((string) ($station['name'] ?? '')) . '局</div>';
		$lineCount = count($lines);
		foreach ($lines as $index => $line) {
			if ($line === '') {
				continue;
			}
			$html .= '<small>' . e($line) . '</small>';
			if ($index < $lineCount - 1) {
				$html .= '<br>';
			}
		}
		if ($body !== null && $body !== '') {
			$html .= '<p style="margin-top: 6px;">' . e($body) . '</p>';
		}
		$html .= '</div></a>';

		return $html;
	}

	/**
	 * DB から取得できない場合のフォールバック（V1 と同じ "---" 表示）。
	 */
	private static function placeholderHtml(): string
	{
		return <<<'HTML'
				<h2>稼働状況</h2>
				<small>推定値です。実際とずれている可能性があります。</small>
				<div class="status-grid">
					<span>全局数</span>
					<strong class="status-all">---</strong>
					<span>調査済み局数</span>
					<strong class="status-check">---</strong>
					<span>現地調査数</span>
					<strong class="status-survey">---</strong>
					<span>登録画像</span>
					<strong class="status-img">---</strong>
					<span>登録音声</span>
					<strong class="status-audio">---</strong>
				</div>
				<h2>現地調査更新</h2>
				<div class="survey-latest"><small>まだ調査はありません。</small></div>
				<h2>予備調査更新</h2>
				<div class="check-latest"><small>まだ更新はありません。</small></div>
				<h2>コメント更新</h2>
				<div class="comment-latest"><small>まだコメントはありません。</small></div>
				HTML;
	}
}
