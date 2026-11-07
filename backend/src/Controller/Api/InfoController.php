<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Route;

/**
 * GET /api/info（V1 src/router/Api/Info.php 相当）。
 */
final class InfoController
{
	#[Route('/api/info', name: 'api.info', methods: ['GET'])]
	public function __invoke(Request $request): Response
	{
		$updatedAt = self::latestContentMtime(HWR_BACKEND . '/src');

		return Response::json([
			'title' => 'ハイウェイラジオ 情報まとめ',
			'description' => '日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。',
			'version' => (string) Config::get('app.version', ''),
			'feed' => null,
			'maintenance' => file_exists(content_path('internal/.maintenance')),
			'lock' => file_exists(content_path('internal/.lock')),
			'updated_at' => date('c', $updatedAt ?? time()),
			'admin' => [
				'name' => '𛃤ー / yu-',
				'twitter' => '@hotate_hokudo',
				'mastodon' => '@sagashi0120',
				'github' => 'sagashi0120',
				'discord' => 'sagashi0120',
			],
		]);
	}

	/**
	 * ディレクトリ配下（再帰）の最新 mtime（V1 getLatestContentMTime 相当）。
	 *
	 * @param list<string> $exclude
	 */
	private static function latestContentMtime(string $dir, array $exclude = ['vendor', '.git', 'node_modules']): ?int
	{
		if (!is_dir($dir)) {
			return null;
		}
		$latest = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
		);
		foreach ($iterator as $file) {
			if (!$file instanceof \SplFileInfo || !$file->isFile()) {
				continue;
			}
			$parts = explode(DIRECTORY_SEPARATOR, $file->getPathname());
			if (array_intersect($exclude, $parts) !== []) {
				continue;
			}
			$mtime = (int) $file->getMTime();
			if ($mtime > $latest) {
				$latest = $mtime;
			}
		}
		return $latest === 0 ? null : $latest;
	}
}
