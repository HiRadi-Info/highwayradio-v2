<?php
declare(strict_types=1);

/**
 * 検索結果（CONTRACT §6.4 resultsShape）
 *
 * Turbo Frame のコンテナ <turbo-frame id="search-results"> ごと出力する。
 * 呼び出し側（pages/search.php）は二重に frame で包まないこと。
 * /search/results は View::renderPartial('components/search-results', ...) で
 * このファイルの出力をそのまま返す（Turbo が frame を抽出して差し替える）。
 *
 * @var array<string,mixed>|null $results
 * @var bool $with_frame false のとき <turbo-frame> を含めず中身だけを出力する
 *                    （pages/search.php の pref ペインで使う）
 *
 * $results['kind'] が 'user' のときはユーザー検索結果として描画する。
 */
$results = is_array($results ?? null) ? $results : null;
$withFrame = (bool) ($with_frame ?? true);
?>
<?php if ($withFrame): ?>
<turbo-frame id="search-results">
<?php endif; ?>
<?php if ($results === null): ?>
	<p>検索キーワードを入力してください。</p>
<?php else: ?>
<?php
	$resultQ = (string) ($results['q'] ?? '');
	$resultPrefName = (string) ($results['pref_name'] ?? '');
	$resultTotal = (int) ($results['total'] ?? 0);
	$resultPage = (int) ($results['page'] ?? 1);
	$resultPerPage = (int) ($results['per_page'] ?? 20);
	$resultItems = is_array($results['items'] ?? null) ? $results['items'] : [];
	$pagination = is_array($results['pagination'] ?? null) ? $results['pagination'] : [];
	$prevUrl = (string) ($pagination['prev'] ?? '');
	$nextUrl = (string) ($pagination['next'] ?? '');
	$pageCount = (int) ($pagination['page_count'] ?? 0);

	$resultKind = (string) ($results['kind'] ?? 'station');
	if ($resultKind !== 'user') {
		$resultKind = 'station';
	}
	$resultFilters = is_array($results['filters'] ?? null) ? $results['filters'] : [];
	$hasFilter = !empty($resultFilters['status']) || !empty($resultFilters['operator']);
?>
	<h2>検索結果: <span id="searchQuery"><?= e($resultQ) ?></span></h2>
<?php if ($resultPrefName !== ''): ?>
	<p class="search-pref-label">都道府県: <strong><?= e($resultPrefName) ?></strong></p>
<?php endif; ?>
	<p id="searchCount"><?= e($resultTotal) ?>件見つかりました<?php if ($hasFilter): ?> <span class="badge">絞り込み中</span><?php endif; ?></p>
<?php if ($resultTotal === 0 || $resultItems === []): ?>
	<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> <?= $resultKind === 'user' ? '該当するユーザーが見つかりませんでした。' : '該当する放送局が見つかりませんでした。' ?></div>
	<div class="pagination"><span>0 / 0 ページ（全 0件）</span></div>
<?php else: ?>
	<div id="searchPagination" class="pagination">
<?php if ($prevUrl !== ''): ?>
		<a class="btn small" href="<?= e($prevUrl) ?>"><?= ti_icon('chevron-left') ?> 前へ</a>
<?php endif; ?>
		<span> <?= e($resultPage) ?> / <?= e($pageCount) ?> ページ（全 <?= e($resultTotal) ?>件） </span>
<?php if ($nextUrl !== ''): ?>
		<a class="btn small" href="<?= e($nextUrl) ?>">次へ <?= ti_icon('chevron-right') ?></a>
<?php endif; ?>
	</div>
	<div id="searchStationList" class="pref-station-list">
<?php if ($resultKind === 'user'): ?>
<?php foreach ($resultItems as $item): ?>
<?php
	$userItem = is_array($item) ? $item : [];
	$userName = (string) ($userItem['name'] ?? '');
	$userId = (string) ($userItem['user_id'] ?? ($userItem['id'] ?? ''));
	$userUrl = (string) ($userItem['url'] ?? '');
	$userDescription = (string) ($userItem['description'] ?? '');
	if ($userDescription === '') {
		$userDescription = '（説明なし）';
	} elseif (mb_strlen($userDescription) > 60) {
		$userDescription = mb_substr($userDescription, 0, 60) . '…';
	}

	// アバターは V1 と同じ /api/act/img（未設定なら頭文字 SVG を返す）
	$userAvatar = (string) ($userItem['avatar_url'] ?? '');
	if ($userAvatar === '' && $userId !== '') {
		$userAvatar = url('api.act.img', ['id' => $userId]);
	}
	if ($userAvatar === '') {
		$userAvatar = img_url('no-image.avif');
	}

	$hiddenPoint = !empty($userItem['hidden_point']);
	$hiddenRole = !empty($userItem['hidden_role']);
	$point = $userItem['point'] ?? null;
	$pointText = $hiddenPoint ? '非公開' : (($point !== null && $point !== '') ? (int) $point . ' pt' : '');
	$roleLabel = $hiddenRole ? '非公開' : (string) ($userItem['role_label'] ?? '');
	$roleIcon = $hiddenRole ? 'eye-off' : (string) ($userItem['role_icon'] ?? 'user');
?>
				<a class="tile flex user-search-tile" href="<?= e($userUrl) ?>" data-turbo-frame="_top">
					<img src="<?= e($userAvatar) ?>" class="thumbnail user-search-avatar" alt="<?= e($userName) ?>のアバター" loading="lazy">
					<div class="info flex">
						<h3><?= e($userName) ?></h3>
<?php if ($roleLabel !== ''): ?>
						<div class="icon-info">
							<?= ti_icon($roleIcon) ?>
							<span><?= e($roleLabel) ?></span>
						</div>
<?php endif; ?>
<?php if ($pointText !== ''): ?>
						<div class="icon-info">
							<?= ti_icon('coins') ?>
							<span><?= e($pointText) ?></span>
						</div>
<?php endif; ?>
					</div>
					<div class="station-meta flex">
						<p class="user-search-desc"><?= e($userDescription) ?></p>
						<small class="badge user-0">@<?= e($userId) ?></small>
					</div>
				</a>
<?php endforeach; ?>
<?php else: ?>
<?php foreach ($resultItems as $item): ?>
<?= partial('components/station-tile', ['station' => $item, 'turbo_frame' => '_top']) ?>
<?php endforeach; ?>
<?php endif; ?>
	</div>
	<div id="searchPaginationBottom" class="pagination">
<?php if ($prevUrl !== ''): ?>
		<a class="btn small" href="<?= e($prevUrl) ?>"><?= ti_icon('chevron-left') ?> 前へ</a>
<?php endif; ?>
		<span> <?= e($resultPage) ?> / <?= e($pageCount) ?> ページ（全 <?= e($resultTotal) ?>件） </span>
<?php if ($nextUrl !== ''): ?>
		<a class="btn small" href="<?= e($nextUrl) ?>">次へ <?= ti_icon('chevron-right') ?></a>
<?php endif; ?>
	</div>
<?php endif; ?>
<?php endif; ?>
<?php if ($withFrame): ?>
</turbo-frame>
<?php endif; ?>
