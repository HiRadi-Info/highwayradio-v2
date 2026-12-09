<?php
declare(strict_types=1);
?>
<form class="totp-form">
	<label for="code">6桁のコード</label>
	<input type="text" id="code" class="input" pattern="\d{6}" maxlength="6" inputmode="numeric" required autofocus>
	<button><?= ti_icon('check') ?> 認証</button>
</form>
