<?php
declare(strict_types = 1);
namespace Router\Account;

class Ban {
	public static function handle(string $base,...$params): array {
		$banReason = !empty($_SESSION["ban"]) ? \nl2br(\htmlspecialchars($_SESSION["ban"])) : null;
		if(!empty($_SESSION["ban"])) {
			$html = <<<HTML
			<div class="alert2 error">お使いのアカウントは利用停止となりました。理由は下記のとおりです。</div>
			<blockquote>{$banReason}</blockquote>
			<p>もしこの利用停止に問題・間違いがある場合は、<a href="https://forms.gle/KsRmeepkTKnCDpqH6" target="_blank" rel="noopener noreferrer">異議申し立て</a>をお願いします。</p>
			HTML;
		} elseif(isset($_SESSION["act"])) {
			$html = <<<HTML
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> お使いのアカウントは問題ありません！<br>いつもご利用してくださりありがとうございます。</div>
			HTML;
		} else {
			$html = <<<HTML
			<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> アカウントにログインしていません。</div>
			HTML;
		}
		return ["アカウント - 利用停止理由",false,
			"<a href=\"{$base}/account/login\" class=\"btn\"><i class=\"fa-solid fa-arrow-left\"></i> 戻る</a>".$html
		];
	}
}