<?php
declare(strict_types=1);

namespace App\Support;

use App\App;
use App\Config;
use App\Repository\AuthRepository;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * メール送信（V1 src/function.php の sendMail / sendPasswordResetMail 相当）。
 *
 * 開発・SMTP 認証情報未設定では送信せず false を返す（V1 の制約を維持）。
 * 呼び出し側は V1 と同じく code 98/99 などの安全な失敗として扱う。
 */
final class Mail
{
	private const FROM_ADDRESS = 'sagashi0120@gmail.com';
	private const FROM_NAME = 'ハイウェイラジオ 情報まとめ';

	/**
	 * メールを送信する（失敗時は false）。
	 */
	public static function send(string $email, string $title, string $body): bool
	{
		$password = (string) Config::get('legacy.mail_app_password', '');
		if (Config::env() !== 'production' || $password === '') {
			error_log('Mail::send skipped (env=' . Config::env() . '): to=' . $email . ' subject=' . $title);
			return false;
		}

		try {
			$mail = new PHPMailer(true);

			$mail->isSMTP();
			$mail->Host = 'smtp.gmail.com';
			$mail->SMTPAuth = true;
			$mail->Username = 'sagashi0120@gmail.com';
			$mail->Password = $password;
			$mail->SMTPSecure = 'tls';
			$mail->Port = 587;
			$mail->CharSet = 'UTF-8';
			$mail->XMailer = 'HWR-MX1620-IV';
			$mail->Timeout = 30;

			$mail->isHTML(true);
			$mail->setFrom(self::FROM_ADDRESS, self::FROM_NAME);
			$mail->addAddress($email);
			$mail->Subject = $title;
			$mail->Body = $body;
			$mail->send();

			return true;
		} catch (Throwable $e) {
			error_log('Mail send: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * パスワードリセット用メールを送信する（トークン発行を含む）。
	 */
	public static function sendPasswordResetMail(string $id): bool
	{
		$user = AuthRepository::findUserById($id);
		if ($user === null) {
			return false;
		}
		$status = (int) ($user['status'] ?? 0);
		if ($status === -3 || $status === -2) {
			return false;
		}

		$token = SecurityToken::create($id, 'account_reset');
		if ($token === null) {
			return false;
		}

		// Host ヘッダ偽装でリンク先を差し替えられないよう、許可ホストのみ採用する
		$host = App::requestHost();
		$base = App::basePath();
		$link = 'https://' . $host . $base . '/account/reset-password?token=' . $token;

		$template = @file_get_contents(content_path('internal/mail_reset.html'));
		if (!is_string($template)) {
			$template = '<p>{body}</p>';
		}
		$body = str_replace(
			['{resetLink}', '{body}', '{host}', '{base}', '{y}'],
			[$link, '', $host, $base, date('Y')],
			$template,
		);

		return self::send((string) $user['email'], '【ハイウェイラジオ 情報まとめ】パスワードリセット', $body);
	}
}
