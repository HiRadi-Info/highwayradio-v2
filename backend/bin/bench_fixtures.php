<?php
declare(strict_types=1);

/**
 * ベンチマーク用の旧方式（URL→クラス名規約）シミュレーション fixture。
 * V1 の Router と同じ「候補クラスを class_exists で順に試す」コストを測るためだけに使う。
 */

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
