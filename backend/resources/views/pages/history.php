<?php
declare(strict_types=1);

/**
 * 更新履歴（V1 src/router/History.php のレイアウトを移植）
 *
 * V1 のタブ切替 JS は無いため、各エントリを .history-content.active として全件スタック表示する。
 *
 * @var string $detail_url 詳細画面URL（戻る / 詳細画面へ）
 * @var array<int,array<string,mixed>> $entries
 */
$detailUrl = (string) ($detail_url ?? '');
$entries = is_array($entries ?? null) ? $entries : [];
?>
			<a href="<?= e($detailUrl) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
			<a href="<?= e($detailUrl) ?>" class="btn light"><i class="fa-solid fa-circle-info"></i> 詳細画面へ</a>
			<hr>
<?php if ($entries === []): ?>
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> まだ更新履歴がありません。</div>
<?php else: ?>
			<div class="history-container" style="grid-template-columns:1fr;">
				<div class="history-panel">
<?php foreach ($entries as $entry): ?>
<?php
	$entryId = (string) ($entry['id'] ?? '');
	$entryType = (string) ($entry['type'] ?? '');
	$typeLabel = (string) ($entry['type_label'] ?? '');
	if ($typeLabel === '') {
		$typeLabel = $entryType === 'create' ? '作成' : '編集';
	}
	$isCreate = $entryType === 'create' || ($entryType === '' && str_contains($typeLabel, '作成'));
	$entryTime = (string) ($entry['time'] ?? '');
	$entryUser = (string) ($entry['user_name'] ?? '');
	if ($entryUser === '') {
		$entryUser = '非公開ユーザー';
	}
	$entryUserUrl = (string) ($entry['user_url'] ?? ($entry['url'] ?? ''));
	$entryUserAvatar = (string) ($entry['user_avatar_url'] ?? ($entry['avatar_url'] ?? ''));
	$changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];
?>
					<div class="history-content active"<?php if ($entryId !== ''): ?> id="history-<?= e($entryId) ?>"<?php endif; ?>>
						<div class="history-content-header">
<?php if ($isCreate): ?>
							<span class="badge data--1"><i class="fa-solid fa-plus"></i> <?= e($typeLabel) ?></span>
<?php else: ?>
							<span class="badge status-0"><i class="fa-solid fa-pen"></i> <?= e($typeLabel) ?></span>
<?php endif; ?>
							<span class="history-content-user"><?php if ($entryUserUrl !== ''): ?><a href="<?= e($entryUserUrl) ?>"><?php if ($entryUserAvatar !== ''): ?><img src="<?= e($entryUserAvatar) ?>" class="user-icon-small" alt=""> <?php endif; ?><?= e($entryUser) ?></a><?php else: ?><?= e($entryUser) ?><?php endif; ?></span>
							<time><?= e($entryTime) ?></time>
						</div>
						<hr>
<?php if ($changes === []): ?>
						<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> 変更内容はありません。</div>
<?php else: ?>
<?php foreach ($changes as $change): ?>
<?php
	$changeLabel = (string) ($change['label'] ?? '');
	$lineNote = (string) ($change['line_note'] ?? '');
	$lines = is_array($change['lines'] ?? null) ? $change['lines'] : [];
?>
						<div class="diff-field">
							<h4><?= e($changeLabel) ?></h4>
							<div class="diff-block">
<?php if ($lineNote !== ''): ?>
								<span class="diff-line info"><i class="fa-solid fa-route"></i> <?= e($lineNote) ?></span>
<?php endif; ?>
<?php foreach ($lines as $line): ?>
<?php
	$lineType = (string) ($line['type'] ?? 'same');
	if (!in_array($lineType, ['add', 'remove', 'same'], true)) {
		$lineType = 'same';
	}
	$lineSign = match ($lineType) {
		'add' => '+',
		'remove' => '-',
		default => ' ',
	};
?>
								<span class="diff-line <?= e($lineType) ?>"><?= e($lineSign . ' ' . (string) ($line['text'] ?? '')) ?></span>
<?php endforeach; ?>
							</div>
						</div>
<?php endforeach; ?>
<?php endif; ?>
					</div>
<?php endforeach; ?>
				</div>
			</div>
<?php endif; ?>
