<?php
declare(strict_types=1);

namespace App\Support;

use Throwable;

/**
 * 画像変換（V1 src/function.php の convertToAvif / convertAvatarToAvif 相当）。
 */
final class Image
{
	/**
	 * 画像を AVIF に変換する（現地調査アップロード用。既に AVIF ならそのまま返す）。
	 */
	public static function toAvif(string $tmpPath, int $quality = 85): string|false
	{
		try {
			$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
			if ($mime === 'image/avif') {
				$data = @file_get_contents($tmpPath);
				return $data === false ? false : $data;
			}
			$source = self::load($tmpPath, (string) $mime);
			if ($source === false) {
				return false;
			}

			ob_start();
			imageavif($source, null, $quality, 10);
			$data = ob_get_clean();

			if (empty($data)) {
				throw new \RuntimeException('Failed to convert to AVIF');
			}
			return $data;
		} catch (Throwable $e) {
			error_log('Image::toAvif: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * アバター用に中央正方形へリサイズして AVIF にする（V1 convertAvatarToAvif 相当）。
	 */
	public static function avatarToAvif(string $tmpPath, int $size = 512, int $quality = 82): string|false
	{
		try {
			$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
			$image = self::load($tmpPath, (string) $mime);
			if ($image === false) {
				return false;
			}
			$image = self::rotateByExif($image, $tmpPath, (string) $mime);

			$width = imagesx($image);
			$height = imagesy($image);
			$side = min($width, $height);
			$srcX = (int) floor(($width - $side) / 2);
			$srcY = (int) floor(($height - $side) / 2);

			$canvas = imagecreatetruecolor($size, $size);
			// PNG などの透過を残す
			imagealphablending($canvas, false);
			imagesavealpha($canvas, true);
			imagefilledrectangle($canvas, 0, 0, $size, $size, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
			imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

			ob_start();
			imageavif($canvas, null, $quality, 10);
			$data = ob_get_clean();

			if (empty($data)) {
				throw new \RuntimeException('Failed to convert to AVIF');
			}
			return $data;
		} catch (Throwable $e) {
			error_log('Image::avatarToAvif: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * @return \GdImage|false
	 */
	private static function load(string $path, string $mime): mixed
	{
		$image = match ($mime) {
			'image/avif' => @imagecreatefromavif($path),
			'image/webp' => @imagecreatefromwebp($path),
			'image/jpeg' => @imagecreatefromjpeg($path),
			'image/png' => @imagecreatefrompng($path),
			'image/gif' => @imagecreatefromgif($path),
			default => throw new \RuntimeException('Unsupported format: ' . $mime),
		};
		if ($image === false) {
			throw new \RuntimeException('Failed to load image: ' . $mime);
		}
		return $image;
	}

	/**
	 * スマホ写真の EXIF 向きを反映する。
	 *
	 * @param \GdImage $image
	 * @return \GdImage
	 */
	private static function rotateByExif(mixed $image, string $path, string $mime): mixed
	{
		if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
			return $image;
		}
		$exif = @exif_read_data($path);
		$rotate = match ((int) ($exif['Orientation'] ?? 1)) {
			3 => 180,
			6 => -90,
			8 => 90,
			default => 0,
		};
		if ($rotate === 0) {
			return $image;
		}
		$rotated = @imagerotate($image, $rotate, 0);
		return $rotated === false ? $image : $rotated;
	}
}
