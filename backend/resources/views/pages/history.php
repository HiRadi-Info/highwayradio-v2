<?php
declare(strict_types=1);

/**
 * 更新履歴（V1 src/router/History.php のレイアウトを移植）
 *
 * 左カラム .history-tabs（日時・ユーザーの縦タブ）と右カラム .history-panel（diff）の
 * 2カラム構成。タブ切替は frontend/src/main.js の initHistoryTabs()（V1 js/main.js 相当）。
 *
 * @var string $detail_url 詳細画面URL（戻る / 詳細画面へ）
 * @var array<int,array<string,mixed>> $entries
 */
$detailUrl = (string) ($detail_url ?? '');
$entries = is_array($entries ?? null) ? $entries : [];

// 表示に使う値をテンプレート側で正規化しておく（タブ・本文の2回ループで共用）。
$rows = [];
foreach ($entries as $entry) {
	$entryType = (string) ($entry['type'] ?? '');
	$typeLabel = (string) ($entry['type_label'] ?? '');
	if ($typeLabel === '') {
		$typeLabel = $entryType === 'create' ? '作成' : '編集';
	}
	$entryUser = (string) ($entry['user_name'] ?? '');
	if ($entryUser === '') {
		$entryUser = '非公開ユーザー';
	}
	$rows[] = [
		'id' => (string) ($entry['id'] ?? ''),
		'type' => $entryType,
		'type_label' => $typeLabel,
		'is_create' => $entryType === 'create' || ($entryType === '' && str_contains($typeLabel, '作成')),
		'time' => (string) ($entry['time'] ?? ''),
		'user_name' => $entryUser,
		'user_url' => (string) ($entry['user_url'] ?? ($entry['url'] ?? '')),
		'user_avatar_url' => (string) ($entry['user_avatar_url'] ?? ($entry['avatar_url'] ?? '')),
		'changes' => is_array($entry['changes'] ?? null) ? $entry['changes'] : [],
	];
}
?>
			<a href="<?= e($detailUrl) ?>" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
			<a href="<?= e($detailUrl) ?>" class="btn light"><i class="fa-solid fa-circle-info"></i> 詳細画面へ</a>
			<hr>
<?php if ($rows === []): ?>
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> まだ更新履歴がありません。</div>
<?php else: ?>
			<div class="history-container">
				<div class="history-tabs">
<?php foreach ($rows as $index => $row): ?>
					<button class="history-tab<?= $index === 0 ? ' active' : '' ?>"<?php if ($row['id'] !== ''): ?> data-id="<?= e($row['id']) ?>"<?php endif; ?> type="button">
						<time><?= e($row['time']) ?></time>
						<span class="history-tab-user"><?php if ($row['user_avatar_url'] !== ''): ?><img src="<?= e($row['user_avatar_url']) ?>" class="user-icon-small" alt=""> <?php endif; ?><?= e($row['user_name']) ?></span>
					</button>
<?php endforeach; ?>
				</div>
				<div class="history-panel">
<?php foreach ($rows as $index => $row): ?>
<?php
	$changes = $row['changes'];
?>
					<div class="history-content<?= $index === 0 ? ' active' : '' ?>"<?php if ($row['id'] !== ''): ?> id="history-<?= e($row['id']) ?>"<?php endif; ?>>
						<div class="history-content-header">
<?php if ($row['is_create']): ?>
							<span class="badge data--1"><i class="fa-solid fa-plus"></i> <?= e($row['type_label']) ?></span>
<?php else: ?>
							<span class="badge status-0"><i class="fa-solid fa-pen"></i> <?= e($row['type_label']) ?></span>
<?php endif; ?>
							<span class="history-content-user"><?php if ($row['user_url'] !== ''): ?><a href="<?= e($row['user_url']) ?>"><?php if ($row['user_avatar_url'] !== ''): ?><img src="<?= e($row['user_avatar_url']) ?>" class="user-icon-small" alt=""> <?php endif; ?><?= e($row['user_name']) ?></a><?php else: ?><?php if ($row['user_avatar_url'] !== ''): ?><img src="<?= e($row['user_avatar_url']) ?>" class="user-icon-small" alt=""> <?php endif; ?><?= e($row['user_name']) ?><?php endif; ?></span>
							<time><?= e($row['time']) ?></time>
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
