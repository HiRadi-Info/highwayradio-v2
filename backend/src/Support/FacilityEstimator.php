<?php
declare(strict_types=1);

namespace App\Support;

/**
 * キロポストの範囲から通過施設（IC/JCT/SA/PA 等）を推定する。
 * V1 src/function.php の estimateFacility() と Detail.php の roadFileMap を移植する。
 */
final class FacilityEstimator
{
	/** @var array<string,string> 道路名 => data/public/highway_ic 配下のCSV名（拡張子なし） */
	private const ROAD_FILES = [
		'名古屋第二環状自動車道' => 'C2',
		'東京外環自動車道' => 'C3-Tokyo',
		'東海環状自動車道' => 'C3-Nagoya',
		'首都圏中央連絡自動車道' => 'C4',
		'新湘南バイパス' => 'C4-E84-Shin',
		'東京湾アクアライン' => 'CA',
		'東名高速道路' => 'E1-Tomei',
		'名神高速道路' => 'E1-Meishin',
		'新東名高速道路' => 'E1A-Tomei',
		'伊勢湾岸自動車道' => 'E1A-Wangan',
		'新名神高速道路' => 'E1A-Meishin',
		'山陽自動車道' => 'E2',
		'中国自動車道' => 'E2A',
		'九州自動車道' => 'E3',
		'東北自動車道' => 'E4',
		'道央自動車道' => 'E5',
		'札樽自動車道' => 'E5A-Sasson',
		'常磐自動車道' => 'E6-Joban',
		'仙台東部道路' => 'E6-Toubu',
		'三陸自動車道' => 'E6-Sanriku',
		'北陸自動車道' => 'E8',
		'京都縦貫自動車道' => 'E9',
		'東九州自動車道' => 'E10',
		'高松自動車道' => 'E11-Takamatsu',
		'松山自動車道' => 'E11-Matsuyama',
		'京葉道路' => 'E14-Keiyo',
		'館山自動車道' => 'E14-Tateyama',
		'館山自動車道（木更津南支線）' => 'E14-Tateyama-2',
		'富津館山道路' => 'E14-Futtsu',
		'横浜横須賀道路' => 'E16',
		'関越自動車道' => 'E17',
		'上信越自動車道' => 'E18',
		'長野自動車道' => 'E19-Nagano',
		'中央自動車道' => 'E19-E20-Chuo',
		'東名阪自動車道' => 'E23-Meihan',
		'伊勢自動車道' => 'E23-Ise',
		'西名阪自動車道' => 'E25',
		'阪和自動車道' => 'E26-E42-Hanwa',
		'近畿自動車道' => 'E26-Kinki',
		'舞鶴若狭自動車道' => 'E27',
		'高知自動車道' => 'E32-Kochi',
		'徳島自動車道' => 'E32-Tokushima',
		'長崎自動車道' => 'E34-Nagasaki',
		'大分自動車道' => 'E34-Oita',
		'道東自動車道' => 'E38',
		'東海北陸自動車道' => 'E41',
		'紀勢自動車道' => 'E42-Kisei',
		'秋田自動車道' => 'E46-Akita',
		'釜石自動車道' => 'E46-Kamaishi',
		'山形自動車道' => 'E48',
		'磐越自動車道' => 'E49',
		'北関東自動車道' => 'E50',
		'東関東自動車道' => 'E51',
		'新東名高速道路（清水連絡路）' => 'E52-Tomei',
		'中部横断自動車道' => 'E52',
		'中央自動車道（富士吉田線）' => 'E68',
		'新東名高速道路（引佐連絡路）' => 'E69-Tomei',
		'米子自動車道' => 'E73',
		'浜田自動車道' => 'E74',
		'千葉東金道路' => 'E82',
		'第三京浜道路' => 'E83-Daisan',
		'横浜新道' => 'E83-Shindo',
		'小田原厚木道路' => 'E85',
		'京滋バイパス' => 'E88',
		'第二京阪道路' => 'E89',
		'第二神明道路' => 'E93',
		// 阪神高速
		'1号環状線' => 'hanshin/1',
		'3号神戸線' => 'hanshin/3',
		'4号湾岸線' => 'hanshin/4',
		'5号湾岸線' => 'hanshin/5',
		'11号池田線' => 'hanshin/11',
		'12号守口線' => 'hanshin/12',
		'13号東大阪線' => 'hanshin/13',
		'14号松原線' => 'hanshin/14',
		'15号堺線' => 'hanshin/15',
		'16号大阪港線' => 'hanshin/16',
		'31号神戸山手線' => 'hanshin/31',
	];

	/**
	 * 通過施設を推定する。
	 *
	 * @return list<array{code:string,name:string,description:string}>
	 */
	public static function estimate(?string $kpFromRaw, ?string $kpToRaw, ?string $roadName): array
	{
		$kpFromRaw = trim((string) $kpFromRaw);
		$kpToRaw = trim((string) $kpToRaw);
		$roadName = (string) $roadName;
		if ($kpFromRaw === '' || $kpToRaw === '' || $roadName === '') {
			return [];
		}

		$roadFile = self::ROAD_FILES[$roadName] ?? null;
		if ($roadFile === null) {
			return [];
		}
		$file = content_path('public/highway_ic/' . $roadFile . '.csv');
		if (!is_file($file)) {
			return [];
		}

		if (preg_match('~^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$~u', $kpFromRaw, $fromMatch) !== 1) {
			return [];
		}
		if (preg_match('~^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$~u', $kpToRaw, $toMatch) !== 1) {
			return [];
		}

		$kpFromNum = (float) $fromMatch[2];
		$kpFromSuffix = $fromMatch[1] ?? '';
		$kpToNum = (float) $toMatch[2];
		$kpToSuffix = $toMatch[1] ?? '';

		$handle = fopen($file, 'r');
		if ($handle === false) {
			return [];
		}
		fgetcsv($handle, null, ',', '"', '');

		$facilities = [];
		$lastKpNum = 0.0;
		$lastSuffix = '';
		while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
			if (!is_array($row) || count($row) < 3) {
				continue;
			}
			$icCode = (string) $row[0];
			$name = (string) $row[1];
			$kpRaw = (string) $row[2];

			if (preg_match('~^\(.+\)$~', $icCode) === 1) {
				continue;
			}

			$kpNum = null;
			$kpSuffix = '';
			if ($kpRaw !== '' && $kpRaw !== '-' && preg_match('~^\(.+\)$~', $kpRaw) !== 1) {
				if (preg_match('~^([A-Za-z]+)?(\d+(?:\.\d+)?)(.*)$~u', $kpRaw, $matches) === 1) {
					$kpSuffix = $matches[1] ?? '';
					$kpNum = (float) $matches[2];
				}
			}

			if ($kpNum !== null) {
				$lastKpNum = $kpNum;
				$lastSuffix = $kpSuffix;
			} else {
				$kpNum = $lastKpNum;
				$kpSuffix = $lastSuffix;
			}

			$types = [];
			if (str_contains($name, 'IC') && !str_contains($name, 'SIC')) {
				$types[] = 'IC';
			}
			if (str_contains($name, 'JCT')) {
				$types[] = 'JCT';
			}
			if (str_contains($name, 'TB')) {
				$types[] = '料金所';
			}
			if (str_contains($name, 'SA') || str_contains($name, 'PA')) {
				$types[] = 'PA/SA';
			}
			if (str_contains($name, 'SIC')) {
				$types[] = 'スマートIC';
			}
			if ($types === []) {
				$types[] = 'IC';
			}

			$facilities[] = [
				'code' => $icCode,
				'name' => $name,
				'kp_num' => $kpNum,
				'kp_suffix' => $kpSuffix,
				'kp_raw' => $kpRaw,
				'type' => implode('・', $types),
			];
		}
		fclose($handle);

		if ($facilities === []) {
			return [];
		}

		// サフィックスごとに昇順・降順を判定する（異なる kp 値で判断）
		$suffixDirection = [];
		foreach ($facilities as $i => $facility) {
			$suffix = $facility['kp_suffix'];
			if (!isset($suffixDirection[$suffix]) && $i > 0) {
				$prev = $facilities[$i - 1];
				if ($prev['kp_suffix'] === $suffix && $facility['kp_num'] !== $prev['kp_num']) {
					$suffixDirection[$suffix] = $facility['kp_num'] > $prev['kp_num'] ? 'asc' : 'desc';
				}
			}
		}

		$fromDir = $suffixDirection[$kpFromSuffix] ?? 'asc';
		$toDir = $suffixDirection[$kpToSuffix] ?? 'asc';

		$isInRange = static function (float $kpNum, string $suffix) use ($kpFromNum, $kpFromSuffix, $kpToNum, $kpToSuffix, $fromDir, $toDir): bool {
			if ($suffix !== $kpFromSuffix && $suffix !== $kpToSuffix) {
				return false;
			}
			if ($kpFromSuffix !== $kpToSuffix) {
				return true;
			}
			if ($fromDir === 'asc') {
				return $kpNum >= $kpFromNum && $kpNum <= $kpToNum;
			}
			return $kpNum <= $kpFromNum && $kpNum >= $kpToNum;
		};

		$result = [];
		$foundRange = false;
		$nextCandidate = null;

		foreach ($facilities as $facility) {
			if ($isInRange($facility['kp_num'], $facility['kp_suffix'])) {
				if (!$foundRange) {
					// 最初の範囲内施設の直前にある「kpFromNum 以下で最も近い施設」を探す
					$bestPrev = null;
					foreach ($facilities as $candidate) {
						if ($candidate['kp_suffix'] !== $kpFromSuffix) {
							continue;
						}
						if ($fromDir === 'asc') {
							if ($candidate['kp_num'] <= $kpFromNum && ($bestPrev === null || $candidate['kp_num'] > $bestPrev['kp_num'])) {
								$bestPrev = $candidate;
							}
						} elseif ($candidate['kp_num'] >= $kpFromNum && ($bestPrev === null || $candidate['kp_num'] < $bestPrev['kp_num'])) {
							$bestPrev = $candidate;
						}
					}
					if ($bestPrev !== null && $bestPrev !== $facility) {
						$result[] = $bestPrev;
					}
				}
				$result[] = $facility;
				$foundRange = true;
			} elseif ($foundRange && $nextCandidate === null) {
				$nextCandidate = $facility;
			}
		}

		if ($nextCandidate !== null && $result !== []) {
			$last = $result[count($result) - 1];
			$needNext = $fromDir === 'asc'
				? $last['kp_num'] < $kpToNum
				: $last['kp_num'] > $kpToNum;
			if ($needNext) {
				$result[] = $nextCandidate;
			}
		}

		// 範囲内が1つもなかった場合のフォールバック
		if ($result === []) {
			$prev = null;
			foreach ($facilities as $candidate) {
				if ($candidate['kp_suffix'] !== $kpFromSuffix) {
					continue;
				}
				if ($fromDir === 'asc') {
					if ($candidate['kp_num'] <= $kpFromNum && ($prev === null || $candidate['kp_num'] > $prev['kp_num'])) {
						$prev = $candidate;
					}
				} elseif ($candidate['kp_num'] >= $kpFromNum && ($prev === null || $candidate['kp_num'] < $prev['kp_num'])) {
					$prev = $candidate;
				}
			}
			if ($prev !== null) {
				$result[] = $prev;
			}

			$next = null;
			foreach ($facilities as $candidate) {
				if ($candidate['kp_suffix'] !== $kpToSuffix) {
					continue;
				}
				if ($toDir === 'asc') {
					if ($candidate['kp_num'] >= $kpToNum && ($next === null || $candidate['kp_num'] < $next['kp_num'])) {
						$next = $candidate;
					}
				} elseif ($candidate['kp_num'] <= $kpToNum && ($next === null || $candidate['kp_num'] > $next['kp_num'])) {
					$next = $candidate;
				}
			}
			if ($next !== null) {
				$result[] = $next;
			}
		}

		if ($result === []) {
			return [];
		}

		$out = [];
		foreach ($result as $facility) {
			$kpRaw = (string) $facility['kp_raw'];
			$out[] = [
				'code' => (string) $facility['code'],
				'name' => (string) $facility['name'],
				'description' => '種類: ' . (string) $facility['type']
					. ' / キロポスト: ' . ($kpRaw !== '' ? $kpRaw . ' kp' : '不明'),
			];
		}
		return $out;
	}
}
