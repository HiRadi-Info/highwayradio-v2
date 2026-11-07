<?php
$provider = [
	[
		"name" => "hoge oauth", // 名称 (*)
		"description" => "hogehoge", // 説明 (*)
		"redirect_uri" => "http://localhost/callback", // リダイレクトURL (*)
		"scope" => [ // 必要情報 (*)
			"user.name",
			"user.email",
			"service.name"
		]
	]
];

$scope = [
	[
		"name" => "user", // 親名 (*)
		"description" => "ユーザー", // 説明
		"key" => [ // 子名 (*)
			"name" => INCONECT_REQUEST, // INCONECT_REQUEST,0 可
			"email" => INCONECT_WARNING, // 注意
			"password" => INCONECT_DANGER // 危険
		],
	],
	[
		"name" => "service",
		"description" => null, // nullでもなくても可
		"key" => [
			"name" => INCONECT_REQUEST
		]
	]
];

$accessTokenDir = null;
$authorizationDir = null;