<?php
declare(strict_types=1);

/**
 * 二要素認証（TOTP）入力ページ本文（V1 Router\Account\Totp 相当）。
 */
?>
<form class="totp-form">
	<label for="code">6桁のコード</label>
	<input type="text" id="code" class="input" pattern="\d{6}" maxlength="6" inputmode="numeric" required autofocus>
	<button><i class="fa-solid fa-check"></i> 認証</button>
</form>
