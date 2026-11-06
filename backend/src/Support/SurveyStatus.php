<?php
declare(strict_types=1);

namespace App\Support;

/**
 * 都道府県の調査状況メッセージ・ヒートマップ。
 * V1 src/function.php の prefSurveyStatus() / prefRateHeatClass() を移植する。
 */
final class SurveyStatus
{
	/**
	 * 調査状況からメッセージと種別を決める。
	 *
	 * @param array{total?:int,checked?:int,survey?:int,img?:int,audio?:int,last_update?:?string} $p
	 * @return array{0:string,1:string} [メッセージ, 種別(good|warning|critical|special|neutral)]
	 */
	public static function ofPref(array $p): array
	{
		$total = (int) ($p['total'] ?? 0);
		$checked = (int) ($p['checked'] ?? 0);
		$survey = (int) ($p['survey'] ?? 0);
		$img = (int) ($p['img'] ?? 0);
		$audio = (int) ($p['audio'] ?? 0);

		if ($total <= 0) {
			return ['放送局がありません', 'neutral'];
		}
		if ($checked > $total) {
			return ['データ不整合があります', 'critical'];
		}

		$checked = min($checked, $total);
		$unchecked = $total - $checked;
		$rate = (int) floor($checked / $total * 100);

		if ($checked === 0) {
			return ['未開拓地域です', 'critical'];
		}
		if ($rate < 10) {
			return ['情報提供をお待ちしています！', 'critical'];
		}
		if ($unchecked === 0) {
			return ['この都道府県は制覇されました！', 'special'];
		}

		$last = $p['last_update'] ?? null;
		if ($last !== null && $last !== '') {
			$ts = strtotime((string) $last);
			if ($ts !== false && $ts <= time()) {
				$days = intdiv(time() - $ts, 86400);
				if ($days >= 180) {
					return ['長期間更新されていません', 'critical'];
				}
				if ($days >= 90) {
					return ['情報が古い可能性があります', 'warning'];
				}
			}
		}

		if ($checked > 0 && $survey / $checked < 0.5) {
			return ['現地調査が不足しています', 'warning'];
		}
		if ($survey >= 5 && $img / $survey < 0.5) {
			return ['写真が少なすぎます', 'warning'];
		}
		if ($survey >= 5 && $audio / $survey < 0.3) {
			return ['音声データが不足しています', 'warning'];
		}

		if ($rate >= 80) {
			return ['制覇まであと少しです！', 'good'];
		}
		if ($unchecked <= 3) {
			return ['残りわずかです～', 'good'];
		}
		if ($rate >= 50) {
			return ['調査は順調に進んでいます', 'good'];
		}
		return ['調査は進行中です', 'neutral'];
	}

	/**
	 * 調査率(%)をヒートマップ用の段階(0〜6)へ変換する。
	 */
	public static function heat(int $rate): int
	{
		if ($rate <= 0) {
			return 0;
		}
		if ($rate <= 20) {
			return 1;
		}
		if ($rate <= 40) {
			return 2;
		}
		if ($rate <= 60) {
			return 3;
		}
		if ($rate <= 80) {
			return 4;
		}
		if ($rate <= 99) {
			return 5;
		}
		return 6;
	}
}
