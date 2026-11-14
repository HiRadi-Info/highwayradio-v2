<?php
/**
 * 画像の余白（背景色）を自動トリミングするスクリプト
 *
 * 使い方:
 *   php trim_whitespace.php input.png output.png
 *   php trim_whitespace.php input.avif output.png
 *
 * 対応形式: PNG, JPEG, WebP, AVIF（PHP 8.1+ & libavif付きGDが必要）, GIF
 *
 * 仕組み:
 *   1. 画像の四隅の色を見て「背景色」を自動判定
 *   2. 各行・各列を端から走査し、背景色と異なるピクセルが
 *      最初に現れる位置を探す（上下左右）
 *   3. その範囲だけを切り出す
 */

function loadImage(string $path)
{
	$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

	switch ($ext) {
		case 'png':
			$img = imagecreatefrompng($path);
			break;
		case 'jpg':
		case 'jpeg':
			$img = imagecreatefromjpeg($path);
			break;
		case 'webp':
			$img = imagecreatefromwebp($path);
			break;
		case 'gif':
			$img = imagecreatefromgif($path);
			break;
		case 'avif':
			if (!function_exists('imagecreatefromavif')) {
				throw new RuntimeException(
					'このPHP/GD環境はAVIF非対応です。PHP 8.1以降 かつ libavif付きでビルドされたGDが必要です。' .
					' 代わりに事前にPNG/JPEGへ変換してから読み込んでください。'
				);
			}
			$img = imagecreatefromavif($path);
			break;
		default:
			throw new RuntimeException("未対応の拡張子です: .$ext");
	}

	if ($img === false) {
		throw new RuntimeException("画像を読み込めませんでした: $path");
	}

	// 透過情報を保持
	imagesavealpha($img, true);
	imagealphablending($img, false);

	return $img;
}

function saveImage($img, string $path): void
{
	$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

	switch ($ext) {
		case 'png':
			imagesavealpha($img, true);
			imagepng($img, $path);
			break;
		case 'jpg':
		case 'jpeg':
			imagejpeg($img, $path, 92);
			break;
		case 'webp':
			imagewebp($img, $path, 92);
			break;
		case 'gif':
			imagegif($img, $path);
			break;
		case 'avif':
			if (!function_exists('imageavif')) {
				throw new RuntimeException('この環境はAVIF書き出しに非対応です。');
			}
			imageavif($img, $path, 80);
			break;
		default:
			throw new RuntimeException("未対応の拡張子です: .$ext");
	}
}

/**
 * ピクセルが「背景色とみなせるか」を判定
 * 完全一致だけでなく、多少のノイズ（圧縮誤差など）も許容する
 */
function isBackgroundPixel($img, int $x, int $y, array $bg, int $tolerance): bool
{
	$rgba = imagecolorat($img, $x, $y);
	$a = ($rgba >> 24) & 0x7F; // GDのアルファは 0(不透明)〜127(透明)
	$r = ($rgba >> 16) & 0xFF;
	$g = ($rgba >> 8) & 0xFF;
	$b = $rgba & 0xFF;

	// 完全に透明なピクセルは背景とみなす
	if ($a >= 120) {
		return true;
	}

	$dr = abs($r - $bg['r']);
	$dg = abs($g - $bg['g']);
	$db = abs($b - $bg['b']);
	$da = abs($a - $bg['a']);

	return ($dr <= $tolerance && $dg <= $tolerance && $db <= $tolerance && $da <= $tolerance);
}

/**
 * 四隅の色から背景色を推定（最頻値を採用）
 */
function detectBackgroundColor($img, int $width, int $height): array
{
	$corners = [
		[0, 0],
		[$width - 1, 0],
		[0, $height - 1],
		[$width - 1, $height - 1],
	];

	$counts = [];
	foreach ($corners as [$x, $y]) {
		$rgba = imagecolorat($img, $x, $y);
		$a = ($rgba >> 24) & 0x7F;
		$r = ($rgba >> 16) & 0xFF;
		$g = ($rgba >> 8) & 0xFF;
		$b = $rgba & 0xFF;
		$key = "$r,$g,$b,$a";
		$counts[$key] = ($counts[$key] ?? 0) + 1;
	}

	arsort($counts);
	$bestKey = array_key_first($counts);
	[$r, $g, $b, $a] = array_map('intval', explode(',', $bestKey));

	return ['r' => $r, 'g' => $g, 'b' => $b, 'a' => $a];
}

/**
 * 余白を検出してトリミング後の座標(bbox)を返す
 * 見つからない場合はnull
 */
function findContentBBox($img, int $width, int $height, array $bg, int $tolerance): ?array
{
	$top = null;
	$bottom = null;
	$left = null;
	$right = null;

	// 上端から探索
	for ($y = 0; $y < $height; $y++) {
		for ($x = 0; $x < $width; $x++) {
			if (!isBackgroundPixel($img, $x, $y, $bg, $tolerance)) {
				$top = $y;
				break 2;
			}
		}
	}

	if ($top === null) {
		return null; // 全ピクセルが背景 = コンテンツなし
	}

	// 下端から探索
	for ($y = $height - 1; $y >= 0; $y--) {
		for ($x = 0; $x < $width; $x++) {
			if (!isBackgroundPixel($img, $x, $y, $bg, $tolerance)) {
				$bottom = $y;
				break 2;
			}
		}
	}

	// 左端から探索
	for ($x = 0; $x < $width; $x++) {
		for ($y = 0; $y < $height; $y++) {
			if (!isBackgroundPixel($img, $x, $y, $bg, $tolerance)) {
				$left = $x;
				break 2;
			}
		}
	}

	// 右端から探索
	for ($x = $width - 1; $x >= 0; $x--) {
		for ($y = 0; $y < $height; $y++) {
			if (!isBackgroundPixel($img, $x, $y, $bg, $tolerance)) {
				$right = $x;
				break 2;
			}
		}
	}

	return [
		'x' => $left,
		'y' => $top,
		'width' => $right - $left + 1,
		'height' => $bottom - $top + 1,
	];
}

function trimWhitespace(string $inputPath, string $outputPath, int $tolerance = 10, int $padding = 0): void
{
	$img = loadImage($inputPath);
	$width = imagesx($img);
	$height = imagesy($img);

	$bg = detectBackgroundColor($img, $width, $height);
	$bbox = findContentBBox($img, $width, $height, $bg, $tolerance);

	if ($bbox === null) {
		throw new RuntimeException('コンテンツを検出できませんでした（画像全体が背景色の可能性）。');
	}

	// パディングを付与（画像の範囲を超えないようクランプ）
	$x = max(0, $bbox['x'] - $padding);
	$y = max(0, $bbox['y'] - $padding);
	$w = min($width - $x, $bbox['width'] + $padding * 2);
	$h = min($height - $y, $bbox['height'] + $padding * 2);

	$cropped = imagecreatetruecolor($w, $h);
	imagesavealpha($cropped, true);
	imagealphablending($cropped, false);
	$transparent = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
	imagefill($cropped, 0, 0, $transparent);
	imagealphablending($cropped, true);

	imagecopy($cropped, $img, 0, 0, $x, $y, $w, $h);

	saveImage($cropped, $outputPath);

	imagedestroy($img);
	imagedestroy($cropped);

	echo "元サイズ: {$width}x{$height} → トリミング後: {$w}x{$h}" . PHP_EOL;
	echo "検出範囲: x={$x}, y={$y}, width={$w}, height={$h}" . PHP_EOL;
	echo "保存先: $outputPath" . PHP_EOL;
}

// ─── CLI実行部分 ───────────────────────────────
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($argv[0])) {
	if ($argc < 3) {
		echo "使い方: php trim_whitespace.php <入力ファイル> <出力ファイル> [許容誤差=10] [パディング=0]" . PHP_EOL;
		exit(1);
	}

	$input = $argv[1];
	$output = $argv[2];
	$tolerance = isset($argv[3]) ? (int)$argv[3] : 10;
	$padding = isset($argv[4]) ? (int)$argv[4] : 0;

	try {
		trimWhitespace($input, $output, $tolerance, $padding);
	} catch (Throwable $e) {
		echo 'エラー: ' . $e->getMessage() . PHP_EOL;
		exit(1);
	}
}