<?php
declare(strict_types = 1);
namespace Router;

class Unauthorized {
	public static function handle(string $base,...$params): array {
		\http_response_code(401);
		return [
			"401 Unauthorized",
			false,
			<<<HTML
			<p>認証が届いてないため、渋滞が発生しています。</p>
			<img src="{$base}/data/img/info/delay.svg" alt="" height="500">
			HTML
		];
	}
}