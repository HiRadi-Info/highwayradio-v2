<?php
declare(strict_types = 1);
namespace Router\Account;

class Recover {
	public static function handle(string $base,...$params): array {
		$token = $_GET["token"] ?? "";
		if(empty($token)) {
			\http_response_code(400);
			return ["アカウント - 復旧",false,<<<HTML
			<div class="auth-wrap">
				<div class="auth-card">
					<div class="auth-card-head">
						<i class="fa-solid fa-user-shield"></i>
						<h2>アカウント復旧</h2>
					</div>
					<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> リンクが不正です。</div>
				</div>
			</div>
			HTML];
		}

		$userId = \validateSecurityToken($token,"account_recover");
		if(!$userId) {
			\http_response_code(400);
			return ["アカウント - 復旧",false,<<<HTML
			<div class="auth-wrap">
				<div class="auth-card">
					<div class="auth-card-head">
						<i class="fa-solid fa-user-shield"></i>
						<h2>アカウント復旧</h2>
					</div>
					<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> このリンクは無効か、有効期限が切れています（24時間で無効になります）。</div>
				</div>
			</div>
			HTML];
		}

		$pdo = \DB::getInstance("highwayradio_act");
		try {
			$stmt = $pdo->prepare("UPDATE users SET status = 0, updated_at = NOW() WHERE id = ? AND status = -4");
			$stmt->execute([$userId]);
			$rowCount = $stmt->rowCount();
		} catch(\Throwable $e) {
			\error_log("Recover error: ".$e->getMessage());
			\http_response_code(500);
			return ["アカウント - 復旧",false,<<<HTML
			<div class="auth-wrap">
				<div class="auth-card">
					<div class="auth-card-head">
						<i class="fa-solid fa-user-shield"></i>
						<h2>アカウント復旧</h2>
					</div>
					<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> 内部エラーが発生しました。時間をおいて再度お試しください。</div>
				</div>
			</div>
			HTML];
		}

		\deleteSecurityToken($token,"account_recover");

		if($rowCount === 0) {
			return ["アカウント - 復旧",false,<<<HTML
			<div class="auth-wrap">
				<div class="auth-card">
					<div class="auth-card-head">
						<i class="fa-solid fa-user-shield"></i>
						<h2>アカウント復旧</h2>
					</div>
					<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> アカウントは既に復旧済みか、一時停止状態ではありません。そのままご利用ください。</div>
					<a href="{$base}/account/login" class="btn blue" style="margin-top:12px"><i class="fa-solid fa-arrow-right-to-bracket"></i> ログインへ</a>
				</div>
			</div>
			HTML];
		}

		return ["アカウント - 復旧",false,<<<HTML
		<div class="auth-wrap">
			<div class="auth-card">
				<div class="auth-card-head">
					<i class="fa-solid fa-user-shield"></i>
					<h2>アカウント復旧</h2>
				</div>
				<div class="alert2 success"><i class="fa-solid fa-circle-check"></i> アカウントを復旧しました！<br>引き続きご利用いただけます。</div>
				<a href="{$base}/account/login" class="btn blue" style="margin-top:12px"><i class="fa-solid fa-arrow-right-to-bracket"></i> ログインへ</a>
			</div>
		</div>
		HTML];
	}
}
