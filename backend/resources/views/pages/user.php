<?php
declare(strict_types=1);

/**
 * ユーザープロフィール（V1 src/router/User.php の HTML 描画を移植）
 *
 * @var array<string,mixed>|null $user
 *   name / user_id / avatar_url（または icon_url）/ description_html（または description）/
 *   point / point_text / location / role_text（または role_label）/ role_icon /
 *   hidden_point / hidden_role / hidden / hidden_profile / unavailable / warning /
 *   status / visibility / state
 * @var string $contribution_html 貢献度グラフ（信頼済みHTML）
 * @var int $contrib_total 過去1年の貢献件数
 * @var array<int,array<string,mixed>> $surveys 最近の現地調査
 *   date / station_name（または name）/ url（または detail_url）/ road_code / road_name /
 *   posted_date（または posted_at）/ posted_title / memo
 * @var bool $surveys_hidden 現地調査の履歴が非公開か
 * @var string $sort 'date'|'posted'
 * @var string $order 'ASC'|'DESC'
 * @var string $state 'not_found'|'hidden'|'unavailable'|'warning'（任意）
 * @var string $base
 */
$user = is_array($user ?? null) ? $user : null;
$state = (string) ($state ?? (is_array($user) ? ($user['state'] ?? '') : ''));
$contributionHtml = (string) ($contribution_html ?? '');
$contribTotal = (int) ($contrib_total ?? 0);
$surveys = is_array($surveys ?? null) ? $surveys : [];
$surveysHidden = (bool) ($surveys_hidden ?? (is_array($user) ? ($user['surveys_hidden'] ?? false) : false));
$sort = (string) ($sort ?? 'date');
if (!in_array($sort, ['date', 'posted'], true)) {
	$sort = 'date';
}
$order = strtoupper((string) ($order ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

$visibility = is_array($user) ? (int) ($user['visibility'] ?? 0) : 0;
$statusInt = is_array($user) ? (int) ($user['status'] ?? 0) : 0;

$isHidden = $user !== null && (!empty($user['hidden']) || !empty($user['hidden_profile']) || (($visibility & 14) === 14) || $state === 'hidden');
$isUnavailable = $user !== null && (!empty($user['unavailable']) || in_array($statusInt, [-2, -4, 1], true) || $state === 'unavailable');
$isWarning = $user !== null && !$isHidden && !$isUnavailable && (!empty($user['warning']) || $statusInt === -1 || $state === 'warning');

$sortBarHtml = '';
if (!$surveysHidden && $surveys !== []) {
	$sortItems = '';
	foreach (['posted' => '投稿日', 'date' => '調査日'] as $sortKey => $sortLabel) {
		$isActive = $sort === $sortKey;
		$nextOrder = $isActive ? ($order === 'ASC' ? 'DESC' : 'ASC') : 'DESC';
		$icon = $isActive ? ($order === 'ASC' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
		$class = $isActive ? 'survey-sort-item active' : 'survey-sort-item';
		$nextLabel = $nextOrder === 'ASC' ? '昇順' : '降順';
		$sortItems .= '<a class="' . e($class) . '" href="?sort=' . e($sortKey) . '&order=' . e($nextOrder) . '" title="' . e($sortLabel . 'を' . $nextLabel . 'で並び替え') . '" aria-label="' . e($sortLabel . 'を' . $nextLabel . 'で並び替え') . '">' . e($sortLabel) . ' <i class="fa-solid ' . e($icon) . '" aria-hidden="true"></i></a>';
	}
	$sortBarHtml = '<div class="survey-sort-bar" role="group" aria-label="現地調査の並び替え">' . $sortItems . '</div>';
}
?>
<?php if ($user === null): ?>
<?php if ($state === 'hidden'): ?>
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> 指定されたユーザーは非公開です。</div>
<?php elseif ($state === 'unavailable'): ?>
			<div class="alert2 error">指定されたユーザーは、現在利用不可になっています。</div>
<?php else: ?>
			<div class="alert2 error">指定されたユーザーは見つかりません。</div>
<?php endif; ?>
<?php elseif ($isHidden): ?>
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> 指定されたユーザーは非公開です。</div>
<?php elseif ($isUnavailable): ?>
			<div class="alert2 error">指定されたユーザーは、現在利用不可になっています。</div>
<?php else: ?>
<?php
	$userName = (string) ($user['name'] ?? '');
	$userId = (string) ($user['user_id'] ?? '');
	$iconUrl = (string) ($user['avatar_url'] ?? ($user['icon_url'] ?? ''));
	if ($iconUrl === '' && $userId !== '') {
		$iconUrl = url('api.act.img', ['id' => $userId]);
	}

	$descriptionHtml = (string) ($user['description_html'] ?? '');
	if ($descriptionHtml === '') {
		$descriptionPlain = (string) ($user['description'] ?? '');
		$descriptionHtml = nl2br(e($descriptionPlain !== '' ? $descriptionPlain : '（説明なし）'));
	}

	$point = $user['point'] ?? null;
	$pointText = (string) ($user['point_text'] ?? '');
	$location = (string) ($user['location'] ?? '');
	$roleLabel = (string) ($user['role_text'] ?? ($user['role_label'] ?? ''));
	$roleIcon = (string) ($user['role_icon'] ?? 'fa-user');
	$hiddenPoint = !empty($user['hidden_point']);
	$hiddenRole = !empty($user['hidden_role']);
	if ($pointText === '' && !$hiddenPoint && $point !== null && $point !== '') {
		$pointText = (int) $point . ' pt';
	}

	$profileMetaParts = [];
	if (!$hiddenPoint && $pointText !== '') {
		$profileMetaParts[] = '<i class="fa-solid fa-coins"></i> ' . e($pointText);
	}
	if ($location !== '') {
		$profileMetaParts[] = '<i class="fa-solid fa-location-dot"></i> ' . e($location);
	}
	if (!$hiddenRole && $roleLabel !== '') {
		$profileMetaParts[] = '<i class="fa-solid ' . e($roleIcon) . '"></i> ' . e($roleLabel);
	}
	$profileMeta = implode(' ・ ', $profileMetaParts);
?>
<?php if ($isWarning): ?>
			<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> このユーザーは、警告としてマークされています！</div>
<?php endif; ?>
			<div class="user-header">
				<img class="user-icon" src="<?= e($iconUrl) ?>" alt="<?= e($userName) ?>">
				<div class="user-info">
					<h1 class="user-name"><?= e($userName) ?></h1>
					<p class="user-point"><?= raw_html($profileMeta) ?></p>
				</div>
			</div>
			<div class="user-description">
				<p><?= raw_html($descriptionHtml) ?></p>
			</div>
			<div class="user-contrib">
				<h2><i class="fa-solid fa-chart-column"></i> 貢献度 <small class="contrib-total">（過去1年: <strong><?= e($contribTotal) ?></strong> 件）</small></h2>
<?= raw_html($contributionHtml) ?>
			</div>
			<div class="user-surveys">
				<h2>最近の現地調査</h2>
<?php if ($surveysHidden): ?>
				<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> このユーザーは現地調査の履歴を非公開にしています。</div>
<?php elseif ($surveys === []): ?>
				<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> まだ現地調査の投稿はありません。</div>
<?php else: ?>
<?= raw_html($sortBarHtml) ?>
				<div class="tile-container">
<?php foreach ($surveys as $survey): ?>
<?php
	$surveyItem = is_array($survey) ? $survey : [];
	$surveyDate = (string) ($surveyItem['date'] ?? '');
	if ($surveyDate === '') {
		$surveyDate = '日付不明';
	}
	$surveyStation = (string) ($surveyItem['station_name'] ?? ($surveyItem['name'] ?? '不明な局'));
	$surveyUrl = (string) ($surveyItem['url'] ?? ($surveyItem['detail_url'] ?? ''));
	$surveyRoadCode = (string) ($surveyItem['road_code'] ?? '');
	$surveyRoadName = (string) ($surveyItem['road_name'] ?? '');
	$surveyPosted = (string) ($surveyItem['posted_date'] ?? ($surveyItem['posted_at'] ?? '不明'));
	$surveyPostedTitle = (string) ($surveyItem['posted_title'] ?? $surveyPosted);
	$surveyMemo = (string) ($surveyItem['memo'] ?? '');
	$surveyNumberingUrl = $surveyRoadCode !== '' ? url('api.web.numbering', ['number' => $surveyRoadCode]) : '';
?>
					<div class="tile">
						<h3><?php if ($surveyUrl !== ''): ?><a href="<?= e($surveyUrl) ?>"><?= e($surveyDate) ?> - <?= e($surveyStation) ?></a><?php else: ?><?= e($surveyDate) ?> - <?= e($surveyStation) ?><?php endif; ?></h3>
						<p class="auto-img"><?php if ($surveyNumberingUrl !== ''): ?><img src="<?= e($surveyNumberingUrl) ?>" class="img-radius-0" alt="ナンバリング"> <?php endif; ?><?= e($surveyRoadName) ?></p>
						<p class="survey-posted" title="<?= e($surveyPostedTitle) ?>"><i class="fa-solid fa-clock" aria-hidden="true"></i> 投稿日: <?= e($surveyPosted) ?></p>
						<hr>
						<p><?= e($surveyMemo) ?></p>
					</div>
<?php endforeach; ?>
				</div>
<?php endif; ?>
			</div>
<?php endif; ?>
