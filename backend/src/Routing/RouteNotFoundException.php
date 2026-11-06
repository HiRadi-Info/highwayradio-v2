<?php
declare(strict_types=1);

namespace App\Routing;

/**
 * ルートが見つからない（404）。
 */
final class RouteNotFoundException extends \RuntimeException
{
	public function __construct(private readonly string $path = '')
	{
		parent::__construct('Route not found: ' . ($path !== '' ? $path : '(unknown)'));
	}

	public function path(): string
	{
		return $this->path;
	}
}
