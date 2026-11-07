<?php
declare(strict_types = 1);
namespace Router\Api;

class Status {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		$dir = \HWR_ROOT."/data/internal";
		$read = fn(string $type) => \file_exists("{$dir}/status_{$type}") ? (int)\file_get_contents("{$dir}/status_{$type}") : 0;
		\echoJson([
			"all" => $read("all"),
			"check" => $read("check"),
			"img" => $read("img"),
			"survey" => $read("survey"),
			"audio" => $read("audio"),
		]);
		exit;
	}
}