<?php
declare(strict_types=1);

namespace BenchFixtures {
	class Home { public static function handle(): void {} }
	class Map { public static function handle(): void {} }
	class Search { public static function handle(): void {} }
	class Detail { public static function handle(): void {} }
	class Api404 { public static function handle(): void {} }
}

namespace BenchFixtures\Docs {
	class Index { public static function handle(): void {} }
}

namespace BenchFixtures\Api\Map {
	class Stations { public static function handle(): void {} }
}
