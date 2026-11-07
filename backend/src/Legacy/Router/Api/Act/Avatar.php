<?php
declare(strict_types = 1);
namespace Router\Api\Act;

\Router\Api\LegacyVendor::ensure();

/**
 * /api/act/avatar … アバターの設定（アップロード / Gravatar）
 *
 * GET    : 現在の設定を返す
 * POST   : multipart（avatar ファイルあり）で画像をアップロード、または JSON で種類だけ切り替え
 * DELETE : アップロードした画像と設定を消して、既定（Gravatar の自動判定）に戻す
 *
 * 画像は data/account/{id}/avatar.avif に保存し、配信は /api/act/img が行う。
 * 種類は data/account/{id}/avatar_source（"upload" / "gravatar"）に保存する。
 * いずれも data/account は .htaccess で直アクセスを拒否しているため、必ず API 経由で配信する。
 */
class Avatar {
	/** 受け付ける画像の最大サイズ（変換前） */
	private const MAX_SIZE = 5 * 1024 * 1024;
	/** 1日に変換できる回数（Turnstile があっても連打で CPU を使われないように） */
	private const DAILY_LIMIT = 30;
	private const ALLOWED_TYPES = ["image/jpeg","image/png","image/webp","image/gif","image/avif"];

	public static function handle(string $base,...$params): void {
		\header("Content-Type: application/json");
		// 401 は未ログイン・TOTP 未認証のとき。accountCheck() は 302 を返すため API では Guard を使う
		\Router\Api\Guard::require();
		$user = \accountInfo(true);
		if(!\is_array($user)) {
			\http_response_code(401);
			\echoJson(["status" => false,"code" => -2]);
			exit;
		}

		switch($_SERVER["REQUEST_METHOD"] ?? "GET") {
			case "GET":
				\echoJson(["status" => true,"code" => 0,"data" => self::state($base,$user)]);
				break;
			case "POST":
				self::update($base,$user);
				break;
			case "DELETE":
				self::remove($base,$user);
				break;
			default:
				\http_response_code(405);
				\echoJson(["status" => false,"code" => 99]);
		}
		exit;
	}

	/** 現在のアバター設定 */
	private static function state(string $base,array $user): array {
		$id = (string)$user["id"];
		$hasUpload = \is_file(\avatarFilePath($id));
		$source = \avatarSource($id);
		// アップロードを選んでいるのに画像が無い場合は Gravatar 扱いに戻す
		if($source === "upload" && !$hasUpload) $source = "gravatar";

		return [
			"source" => $source,
			"has_upload" => $hasUpload,
			"version" => \avatarVersion($id),
			"img" => \avatarUrl($base,(string)$user["user_id"]),
			"max_size" => self::MAX_SIZE,
		];
	}

	/** アップロード・種類の切り替え */
	private static function update(string $base,array $user): void {
		$isUpload = !empty($_FILES["avatar"]["name"]);
		$input = $isUpload ? $_POST : (\json_decode((string)\file_get_contents("php://input"),true) ?? []);
		$source = \trim((string)($input["source"] ?? ($isUpload ? "upload" : "")));
		$token = \trim((string)($input["cf-turnstile-response"] ?? ""));

		if(!\in_array($source,["upload","gravatar"],true)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 1]);
			exit;
		}
		$valid = \Router\Api\Turnstile::validate($token);
		if($valid[0] !== true) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 7,"error" => $valid[1]]);
			exit;
		}

		$id = (string)$user["id"];
		if($source === "gravatar") {
			self::writeSource($id,"gravatar");
			\echoJson(["status" => true,"code" => 0,"data" => self::state($base,$user)]);
			exit;
		}

		if($isUpload) {
			self::store($base,$user,$id);
			exit;
		}

		// ファイル無しでアップロードを選ぶ = 以前アップロードした画像に戻す
		if(!\is_file(\avatarFilePath($id))) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		self::writeSource($id,"upload");
		\echoJson(["status" => true,"code" => 0,"data" => self::state($base,$user)]);
		exit;
	}

	/** アップロードされた画像を検証して保存する */
	private static function store(string $base,array $user,string $id): void {
		$file = $_FILES["avatar"];
		if((int)($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 2]);
			exit;
		}
		if((int)($file["size"] ?? 0) > self::MAX_SIZE) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 3]);
			exit;
		}
		$type = (string)(new \finfo(FILEINFO_MIME_TYPE))->file((string)$file["tmp_name"]);
		if(!\in_array($type,self::ALLOWED_TYPES,true)) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 4]);
			exit;
		}
		if(!self::withinDailyLimit($id)) {
			\http_response_code(429);
			\echoJson(["status" => false,"code" => 5]);
			exit;
		}

		$data = \convertAvatarToAvif((string)$file["tmp_name"]);
		if($data === false) {
			\http_response_code(400);
			\echoJson(["status" => false,"code" => 6]);
			exit;
		}

		$dir = \accountDataDir($id);
		if(!\is_dir($dir) && !\mkdir($dir,0755,true)) {
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 99]);
			exit;
		}
		if(\file_put_contents(\avatarFilePath($id),$data,LOCK_EX) === false) {
			\http_response_code(500);
			\echoJson(["status" => false,"code" => 99]);
			exit;
		}
		self::writeSource($id,"upload");

		\echoJson(["status" => true,"code" => 0,"data" => self::state($base,$user)]);
		exit;
	}

	/** アップロードした画像と設定を消す（既定の Gravatar 自動判定に戻す） */
	private static function remove(string $base,array $user): void {
		$id = (string)$user["id"];
		foreach([\avatarFilePath($id),\accountDataDir($id)."/avatar_source"] as $path) {
			if(\is_file($path)) @\unlink($path);
		}
		\echoJson(["status" => true,"code" => 0,"data" => self::state($base,$user)]);
		exit;
	}

	private static function writeSource(string $id,string $source): void {
		$dir = \accountDataDir($id);
		if(!\is_dir($dir)) \mkdir($dir,0755,true);
		\file_put_contents($dir."/avatar_source",$source,LOCK_EX);
	}

	/** 1日の変換回数を数える（超えていたら false） */
	private static function withinDailyLimit(string $id): bool {
		$path = \accountDataDir($id)."/avatar_upload.json";
		$today = \date("Ymd");
		$data = \is_file($path) ? \json_decode((string)\file_get_contents($path),true) : null;
		$count = (\is_array($data) && ($data["date"] ?? "") === $today) ? (int)($data["count"] ?? 0) : 0;
		if($count >= self::DAILY_LIMIT) return false;

		$dir = \dirname($path);
		if(!\is_dir($dir)) \mkdir($dir,0755,true);
		\file_put_contents($path,\json_encode(["date" => $today,"count" => $count + 1]),LOCK_EX);
		return true;
	}
}
