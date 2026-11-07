<?php
declare(strict_types = 1);
namespace Router\Account\Info;

class LoginHistory {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo(true);
		$rows = \getLoginHistory((string)$user["id"]);

		if(empty($rows)) {
			$content = <<<HTML
			<h2 class="account-page-title"><i class="fa-solid fa-clock-rotate-left"></i> ログイン情報</h2>
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> まだログイン履歴がありません。</div>
			HTML;
			return \Router\Account\Info::layout($base,"アカウント - ログイン情報","login-history",$content);
		}

		$bodyRows = "";
		foreach($rows as $r) {
			$browserLabel = \htmlspecialchars($r["browser"][0],ENT_QUOTES,"UTF-8");
			$browserIcon = $r["browser"][1];
			$osLabel = \htmlspecialchars($r["os"][0],ENT_QUOTES,"UTF-8");
			$osIcon = $r["os"][1];
			$ipEsc = \htmlspecialchars($r["ip"],ENT_QUOTES,"UTF-8");
			$uaEsc = \htmlspecialchars($r["user_agent"],ENT_QUOTES,"UTF-8");
			$first = \date("Y/m/d H:i",\strtotime($r["first"]));
			$last = \date("Y/m/d H:i",\strtotime($r["last"]));
			$count = (int)$r["count"];
			$bodyRows .= <<<HTML
			<tr>
				<td>
					<i class="{$browserIcon}" title="{$browserLabel}"></i>
					<i class="{$osIcon}" title="{$osLabel}"></i>
					&nbsp;{$browserLabel} / {$osLabel}
					<br><small class="login-ua" title="{$uaEsc}">{$uaEsc}</small>
				</td>
				<td><code>{$ipEsc}</code></td>
				<td>{$first}</td>
				<td>{$last}</td>
				<td class="text-right">{$count}回</td>
			</tr>
			HTML;
		}

		$content = <<<HTML
		<h2 class="account-page-title"><i class="fa-solid fa-clock-rotate-left"></i> ログイン情報</h2>
		<p class="section-desc">このアカウントにログインした IP アドレスと端末情報（User-Agent）の履歴です。直近50件まで記録されます。</p>
		<div class="table-container">
			<table>
				<thead>
					<tr>
						<th>端末 / ブラウザ</th>
						<th>IPアドレス</th>
						<th>初回ログイン</th>
						<th>最終ログイン</th>
						<th class="text-right">回数</th>
					</tr>
				</thead>
				<tbody>{$bodyRows}</tbody>
			</table>
		</div>
		HTML;
		return \Router\Account\Info::layout($base,"アカウント - ログイン情報","login-history",$content);
	}
}
