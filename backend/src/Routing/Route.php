<?php
declare(strict_types=1);

namespace App\Routing;

/**
 * コントローラメソッドに付ける属性ルート。
 *
 * 例:
 *   #[Route('/detail/{id}', name: 'detail', methods: ['GET'])]
 *   #[Route('/user/{id}', name: 'user', requirements: ['id' => '[0-9]+'])]
 *
 * パスは / 始まり。{name} は1セグメント全体としてのみ使える。
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Route
{
	/**
	 * @param list<string>          $methods
	 * @param array<string,string>  $requirements
	 */
	public function __construct(
		public readonly string $path,
		public readonly ?string $name = null,
		public readonly array $methods = ['GET'],
		public readonly array $requirements = [],
		public readonly int $priority = 0,
	) {
	}
}
