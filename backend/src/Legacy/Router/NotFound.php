<?php
declare(strict_types = 1);
namespace Router;

class NotFound {
	public static function handle(string $base,...$params): array {
		\http_response_code(404);
		return [
			"404 Not Found",
			false,
			<<<HTML
			<p>ページをどこ探しても見つかりません。放送外のため、受信することができないページだったかもしれません...。</p>
			<img src="{$base}/data/img/info/break.svg" alt="" height="500" class="img-black">
			HTML
		];
	}
}