<?php
declare(strict_types=1);

/**
 * アカウント - 退会（V1 src/router/Account/Info.php の leave() を移行）。
 *
 * @var string $turnstile_sitekey
 */
?>
		<h2 class="account-page-title"><i class="fa-solid fa-user-minus"></i> 退会</h2>
		<div class="alert2 warning">
			<i class="fa-solid fa-triangle-exclamation"></i>
			<p>退会すると、以下のようになります。</p>
			<ul>
				<li>アカウントにログインできなくなります</li>
				<li>プロフィールは非表示になります</li>
				<li>投稿した現地調査・予備調査は<strong>匿名化されて残ります</strong></li>
			</ul>
			<p>この操作は取り消せません。</p>
		</div>
		<div class="cf-turnstile" data-sitekey="<?= e($turnstile_sitekey) ?>"></div>
		<button class="btn red" id="leaveConfirm">
			<i class="fa-solid fa-user-minus"></i> 退会する
		</button>
