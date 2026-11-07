<?php
declare(strict_types=1);

/**
 * モード切替（V1 src/router/Account/Admin.php mode）。
 *
 * @var bool $maintenance
 * @var bool $lock
 */
$maintenanceLabel = $maintenance ? '🟢 メンテナンスモード中' : '🔴 メンテナンスモードOFF';
$lockLabel = $lock ? '🟢 サイトロック中' : '🔴 サイトロックOFF';
$maintenanceValue = $maintenance ? 'true' : 'false';
$lockValue = $lock ? 'true' : 'false';
?>
<a href="<?= e(url('account.admin')) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
<hr>
<div class="tile-container">
	<div class="tile">
		<h2><?= e($maintenanceLabel) ?></h2>
		<p>メンテナンス中は「現在メンテナンス中」と表示され、サイトが利用できなくなります。</p>
		<button class="btn blue" data-mode-toggle="maintenance" data-current="<?= e($maintenanceValue) ?>">
			<i class="fa-solid fa-rotate"></i> 切替
		</button>
	</div>
	<div class="tile">
		<h2><?= e($lockLabel) ?></h2>
		<p>ロック中は「サイトロック中」と表示され、サイトが利用できなくなります。メンテナンスより強い制限です。</p>
		<button class="btn red" data-mode-toggle="lock" data-current="<?= e($lockValue) ?>">
			<i class="fa-solid fa-lock"></i> 切替
		</button>
	</div>
</div>
