<?php
declare(strict_types = 1);
namespace Router\Account;

class Verify {
	public static function handle(string $base,...$params): array {
		$token = $_GET["token"] ?? "";
		if(empty($token)) {
			\http_response_code(400);
			return ["アカウント - 認証",false,"無効なリンクです。"];
		}
		// トークン形式が Signup で発行した形式（hex32 + UUID）と一致しない場合は拒否
		// （パストラバーサルによる任意ファイル削除を防ぐ）
		if(!\preg_match("/^[0-9a-f]{32}[0-9a-f\\-]{36}$/",$token)) {
			\http_response_code(400);
			return ["アカウント - 認証",false,"無効なリンクです。"];
		}
		$userId = \substr($token,32);
		$tokenFile = \HWR_ROOT."/verify/{$token}";
		if(!\file_exists($tokenFile) || \time() - \filemtime($tokenFile) > 3600) {
			\http_response_code(400);
			if(\file_exists($tokenFile)) {
				\unlink($tokenFile);
			}
			return ["アカウント - 認証",false,"このリンクは有効期限が切れているか、存在しません。もう一度登録し直してください。"];
		}
		$pdo = \DB::getInstance("highwayradio_act");
		try {
			$pdo->beginTransaction();
			$stmt = $pdo->prepare("UPDATE users SET status = 0 WHERE id = ? AND status = 1");
			$stmt->execute([$userId]);
			if($stmt->rowCount() === 0) {
				$pdo->rollBack();
				\unlink($tokenFile);
				\http_response_code(400);
				return ["アカウント - 認証",false,"ユーザーが見つからないか、既に認証済みです。"];
			}
			$stmt = $pdo->prepare("INSERT INTO point (id, user, type, amount, point) VALUES (?, ?, 'register', 10, 10)");
			$stmt->execute([\uuidV7(),$userId]);
			$pdo->prepare("UPDATE users SET point = point + 10 WHERE id = ?")->execute([$userId]);
			$pdo->commit();
			\unlink($tokenFile);
			return ["アカウント - 認証",false,"認証が完了しました！ログインしてください。"];
		} catch(\Throwable $e) {
			$pdo->rollBack();
			\error_log($e->getMessage());
			\http_response_code(400);
			return ["アカウント - 認証",false,"内部エラーが発生しました。"];
		}
	}
}