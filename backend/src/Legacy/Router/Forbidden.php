<?php
declare(strict_types = 1);
namespace Router;

class Forbidden {
	public static function handle(string $base,...$params): array {
		\http_response_code(403);
		return [
			"403 Forbidden",
			false,
			<<<HTML
			<p>アクセスが外へ飛んでいきました。この区間は通行止のため進入できません。</p>
			<img src="{$base}/data/img/info/closed.svg" alt="" height="500">
			HTML
		];
	}
}