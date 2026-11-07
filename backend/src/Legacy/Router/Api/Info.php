<?php
declare(strict_types = 1);
namespace Router\Api;

class Info {
	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		\echoJson([
			"title" => "ハイウェイラジオ 情報まとめ",
			"description" => "日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。",
			"version" => \defined("VERSION") ? \VERSION : (string) \App\Config::get("app.version", ""),
			"feed" => null,
			"maintenance" => \file_exists(\HWR_ROOT . "/data/internal/.maintenance"),
			"lock" => \file_exists(\HWR_ROOT . "/data/internal/.lock"),
			"updated_at" => \date("c",\getLatestContentMTime(\dirname(__DIR__,3))),
			"admin" => [
				"name" => "𛃤ー / yu-",
				"twitter" => "@hotate_hokudo",
				"mastodon" => "@sagashi0120",
				"github" => "sagashi0120",
				"discord" => "sagashi0120"
			]
		]);
		exit;
	}
}