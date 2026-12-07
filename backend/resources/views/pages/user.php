<?php
declare(strict_types=1);

/**
 * ユーザープロフィール（docs/USER-PAGE-SPEC.md §7〜§9 / V1 src/router/User.php の刷新版）
 *
 * 2カラム: 左プロフィールカード + 右アクティビティ（現地調査タブ / 予備調査タブ）。
 * 並び替え・予備調査一覧は JS（public_html/js/dev/user.js）が API から取得する。
 *
 * @var array<string,mixed>|null $user
 *   name / user_id / avatar_url（または icon_url）/ description_html（または description）/
 *   point / point_text / location / role_text（または role_label）/ role_icon /
 *   hidden_point / hidden_role / hidden / hidden_profile / unavailable / warning /
 *   status / visibility / surveys_hidden / state /
 *   followers / following / is_self / is_following / can_follow / can_report / links
 * @var string $contribution_html 貢献度グラフ（信頼済みHTML）
 * @var int $contrib_total 過去1年の貢献件数
 * @var array{total?:int,survey?:int,check?:int,comment?:int} $contrib_summary 種別内訳
 * @var array<int,array<string,mixed>> $surveys 最近の現地調査（最大10件）
 * @var bool $surveys_hidden 現地調査の履歴が非公開か
 * @var bool $checks_hidden 予備調査の履歴が非公開か（未指定なら user.hidden_check）
 * @var string $sort 'date'|'posted'
 * @var string $order 'ASC'|'DESC'
 * @var string $activity_api_url /api/user/activity の URL
 * @var string $base
 */
$user = is_array($user ?? null) ? $user : null;
$state = (string) ($state ?? (is_array($user) ? ($user['state'] ?? '') : ''));
$contributionHtml = (string) ($contribution_html ?? '');
$contribTotal = (int) ($contrib_total ?? 0);
$contribSummary = is_array($contrib_summary ?? null) ? $contrib_summary : [];
$surveys = is_array($surveys ?? null) ? $surveys : [];
$surveysHidden = (bool) ($surveys_hidden ?? (is_array($user) ? ($user['surveys_hidden'] ?? ($user['hidden_survey'] ?? false)) : false));
$checksHidden = (bool) ($checks_hidden ?? (is_array($user) ? ($user['hidden_check'] ?? false) : false));
$base = (string) ($base ?? '');
$apiBase = rtrim($base, '/');
$sort = (string) ($sort ?? 'date');
if (!in_array($sort, ['date', 'posted'], true)) {
	$sort = 'date';
}
$order = strtoupper((string) ($order ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

$activityApiUrl = trim((string) ($activity_api_url ?? ''));
if ($activityApiUrl === '') {
	$activityApiUrl = $apiBase . '/api/user/activity';
}
$followApiUrl = $apiBase . '/api/user/follow';
$reportApiUrl = $apiBase . '/api/report/user';
$followsApiUrl = trim((string) (is_array($user) ? ($user['follows_api_url'] ?? '') : ''));
if ($followsApiUrl === '') {
	$followsApiUrl = $apiBase . '/api/user/follows';
}

// 並び替えセレクト（JS は value を 'sort:order' として解釈する）
$surveySortOptions = [
	'date:DESC' => '調査日（新しい順）',
	'date:ASC' => '調査日（古い順）',
	'posted:DESC' => '投稿日（新しい順）',
	'posted:ASC' => '投稿日（古い順）',
];
$surveySortValue = $sort . ':' . $order;
if (!isset($surveySortOptions[$surveySortValue])) {
	$surveySortValue = 'date:DESC';
}
$checkSortOptions = [
	'updated:DESC' => '更新日（新しい順）',
	'updated:ASC' => '更新日（古い順）',
	'count:DESC' => '編集回数（多い順）',
	'count:ASC' => '編集回数（少ない順）',
	'name:ASC' => '局名（昇順）',
	'name:DESC' => '局名（降順）',
];
$checkSortValue = 'updated:DESC';

$visibility = is_array($user) ? (int) ($user['visibility'] ?? 0) : 0;
$statusInt = is_array($user) ? (int) ($user['status'] ?? 0) : 0;

$isHidden = $user !== null && (!empty($user['hidden']) || !empty($user['hidden_profile']) || (($visibility & 14) === 14) || $state === 'hidden');
$isUnavailable = $user !== null && (!empty($user['unavailable']) || in_array($statusInt, [-2, -4, 1], true) || $state === 'unavailable');
$isWarning = $user !== null && !$isHidden && !$isUnavailable && (!empty($user['warning']) || $statusInt === -1 || $state === 'warning');
?>
<?php if ($user === null): ?>
<?php if ($state === 'hidden'): ?>
			<div class="alert2 info"><?= ti_icon('info-circle') ?> 指定されたユーザーは非公開です。</div>
<?php elseif ($state === 'unavailable'): ?>
			<div class="alert2 error">指定されたユーザーは、現在利用不可になっています。</div>
<?php else: ?>
			<div class="alert2 error">指定されたユーザーは見つかりません。</div>
<?php endif; ?>
<?php elseif ($isHidden): ?>
			<div class="alert2 info"><?= ti_icon('info-circle') ?> 指定されたユーザーは非公開です。</div>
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
	$roleIcon = (string) ($user['role_icon'] ?? 'user');
	$hiddenPoint = !empty($user['hidden_point']);
	$hiddenRole = !empty($user['hidden_role']);
	if ($pointText === '' && !$hiddenPoint && $point !== null && $point !== '') {
		$pointText = (int) $point . ' pt';
	}

	$profileMetaParts = [];
	if (!$hiddenPoint && $pointText !== '') {
		$profileMetaParts[] = ti_icon('coins') . ' ' . e($pointText);
	}
	if ($location !== '') {
		$profileMetaParts[] = ti_icon('map-pin') . ' ' . e($location);
	}
	if (!$hiddenRole && $roleLabel !== '') {
		$profileMetaParts[] = ti_icon($roleIcon) . ' ' . e($roleLabel);
	}
	$profileMeta = implode(' ・ ', $profileMetaParts);

	$followers = (int) ($user['followers'] ?? 0);
	$following = (int) ($user['following'] ?? 0);
	$hiddenFollow = !empty($user['hidden_follow']);
	$isSelf = !empty($user['is_self']);
	$isFollowing = !empty($user['is_following']);
	$canFollow = !empty($user['can_follow']) && !$isSelf;
	$canReport = !empty($user['can_report']) && !$isSelf;

	// プロフィールリンク（最大5件）。URL が空のものは表示しない。
	$profileLinks = [];
	$rawLinks = is_array($user['links'] ?? null) ? $user['links'] : [];
	foreach ($rawLinks as $rawLink) {
		if (!is_array($rawLink)) {
			continue;
		}
		$linkUrl = trim((string) ($rawLink['url'] ?? ''));
		if ($linkUrl === '') {
			continue;
		}
		$linkName = trim((string) ($rawLink['name'] ?? ''));
		if ($linkName === '') {
			$linkName = $linkUrl;
		}
		$linkHost = trim((string) ($rawLink['host'] ?? ''));
		if ($linkHost === '') {
			$parsedHost = parse_url($linkUrl, PHP_URL_HOST);
			$linkHost = is_string($parsedHost) ? $parsedHost : '';
		}
		$profileLinks[] = [
			'name' => $linkName,
			'url' => $linkUrl,
			'host' => $linkHost,
			'verified' => !empty($rawLink['verified']),
		];
		if (count($profileLinks) >= 5) {
			break;
		}
	}

	$contribTotalValue = (int) ($contribSummary['total'] ?? $contribTotal);
	$contribSurvey = (int) ($contribSummary['survey'] ?? 0);
	$contribCheck = (int) ($contribSummary['check'] ?? 0);
	$contribComment = (int) ($contribSummary['comment'] ?? 0);
	$followLabel = $isFollowing ? 'フォロー中' : 'フォロー';
?>
<?php if ($isWarning): ?>
			<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> このユーザーは、警告としてマークされています！</div>
<?php endif; ?>
			<div class="user-page">
				<aside class="user-profile-card">
					<div class="user-profile-head">
						<img class="user-icon" src="<?= e($iconUrl) ?>" alt="<?= e($userName) ?>">
						<div class="user-profile-info">
							<div class="user-profile-name-row">
								<h1 class="user-name"><?= e($userName) ?></h1>
<?php if ($canFollow): ?>
								<button type="button" class="btn user-follow-btn" data-follow-user="<?= e($userId) ?>" data-following="<?= $isFollowing ? '1' : '0' ?>" data-api-url="<?= e($followApiUrl) ?>" aria-pressed="<?= $isFollowing ? 'true' : 'false' ?>">
									<span class="user-follow-label"><?= e($followLabel) ?></span>
								</button>
<?php endif; ?>
							</div>
						</div>
					</div>
					<?php if ($profileMeta !== ''): ?>
						<p class="user-profile-meta"><?= raw_html($profileMeta) ?></p>
					<?php endif; ?>
					<p class="user-profile-id">
						<?php if ($userId !== ''): ?>
						<span class="user-id">@<?= e($userId) ?></span> ・
						<?php endif; ?>
<?php if ($hiddenFollow): ?>
						<span class="user-follow-stat">フォロワー 非公開</span> ・
						<span class="user-follow-stat">フォロー 非公開</span>
<?php else: ?>
						<button type="button" class="user-follow-stat-btn" data-follow-list="followers" data-api-url="<?= e($followsApiUrl) ?>" data-user-id="<?= e($userId) ?>">フォロワー <strong data-followers-count><?= e($followers) ?></strong></button> ・
						<button type="button" class="user-follow-stat-btn" data-follow-list="following" data-api-url="<?= e($followsApiUrl) ?>" data-user-id="<?= e($userId) ?>">フォロー <strong data-following-count><?= e($following) ?></strong></button>
<?php endif; ?>
					</p>
					<div class="user-profile-actions">
						<button type="button" class="btn" data-contribution-open><?= ti_icon('chart-column') ?> 貢献度</button>
<?php if ($canReport): ?>
						<button type="button" class="btn icon-only user-report-btn" data-report-user="<?= e($userId) ?>" data-report-name="<?= e($userName) ?>" data-api-url="<?= e($reportApiUrl) ?>" title="報告" aria-label="報告"><?= ti_icon('flag') ?></button>
<?php endif; ?>
					</div>
					<div class="user-profile-desc"><p><?= raw_html($descriptionHtml) ?></p></div>
<?php if ($profileLinks !== []): ?>
					<div class="user-links">
						<h2 class="user-links-title">リンク</h2>
						<ul class="user-link-list">
<?php foreach ($profileLinks as $profileLink): ?>
							<li>
								<a class="user-link" href="<?= e($profileLink['url']) ?>" target="_blank" rel="me noopener noreferrer">
									<img class="user-link-favicon" src="https://t2.gstatic.com/faviconV2?client=SOCIAL&amp;type=FAVICON&amp;fallback_opts=TYPE,SIZE,URL&amp;size=32&amp;url=<?= e(rawurlencode($profileLink['url'])) ?>" alt="" loading="lazy" width="16" height="16">
									<span class="user-link-name"><?= e($profileLink['name']) ?></span>
<?php if (!empty($profileLink['verified'])): ?>
									<span class="user-link-verified" title="本人確認済み" aria-label="本人確認済み"><?= ti_icon('circle-check') ?></span>
<?php endif; ?>
<?php if ($profileLink['host'] !== ''): ?>
									<span class="user-link-host"><?= e($profileLink['host']) ?></span>
<?php endif; ?>
								</a>
							</li>
<?php endforeach; ?>
						</ul>
					</div>
<?php endif; ?>
				</aside>

				<section class="user-main">
					<div class="user-tabs" role="tablist" aria-label="アクティビティ">
						<button type="button" class="user-tab is-active" data-user-tab="survey" role="tab" aria-selected="true"><?= ti_icon('camera') ?> 現地調査</button>
						<button type="button" class="user-tab" data-user-tab="check" role="tab" aria-selected="false"><?= ti_icon('edit') ?> 予備調査</button>
					</div>
					<div class="user-tab-panels">
						<section class="user-tab-panel" data-user-panel="survey" role="tabpanel">
<?php if (!$surveysHidden): ?>
							<div class="user-panel-toolbar">
								<label class="user-sort"><span>並び替え</span>
									<select class="input" data-user-sort data-api-url="<?= e($activityApiUrl) ?>" data-user-id="<?= e($userId) ?>" data-type="survey">
<?php foreach ($surveySortOptions as $sortValue => $sortLabel): ?>
										<option value="<?= e($sortValue) ?>"<?= $sortValue === $surveySortValue ? ' selected' : '' ?>><?= e($sortLabel) ?></option>
<?php endforeach; ?>
									</select>
								</label>
							</div>
<?php endif; ?>
							<div class="user-activity" data-user-activity>
<?= partial('components/user-activity-list', ['type' => 'survey', 'items' => $surveys, 'hidden' => $surveysHidden]) ?>
							</div>
						</section>
						<section class="user-tab-panel" data-user-panel="check" role="tabpanel" hidden>
<?php if (!$checksHidden): ?>
							<div class="user-panel-toolbar">
								<label class="user-sort"><span>並び替え</span>
									<select class="input" data-user-sort data-api-url="<?= e($activityApiUrl) ?>" data-user-id="<?= e($userId) ?>" data-type="check">
<?php foreach ($checkSortOptions as $sortValue => $sortLabel): ?>
										<option value="<?= e($sortValue) ?>"<?= $sortValue === $checkSortValue ? ' selected' : '' ?>><?= e($sortLabel) ?></option>
<?php endforeach; ?>
									</select>
								</label>
							</div>
							<div class="user-activity" data-user-activity data-lazy="1" data-api-url="<?= e($activityApiUrl) ?>" data-user-id="<?= e($userId) ?>" data-type="check">
								<div class="alert2 info"><?= ti_icon('loader') ?> 読み込んでいます...</div>
							</div>
<?php else: ?>
							<div class="user-activity" data-user-activity>
<?= partial('components/user-activity-list', ['type' => 'check', 'items' => [], 'hidden' => true]) ?>
							</div>
<?php endif; ?>
						</section>
					</div>
					<!-- 貢献度モーダル用の隠しソース（JS が innerHTML を modalControl に渡す） -->
					<div id="user-contribution-source" hidden>
						<div class="user-contribution-modal">
							<p>過去1年の貢献 <strong><?= e($contribTotalValue) ?></strong> 件</p>
							<div class="contrib-summary">
								<span class="badge contrib-badge contrib-survey"><?= ti_icon('camera') ?> 現地調査 <strong><?= e($contribSurvey) ?></strong></span>
								<span class="badge contrib-badge contrib-check"><?= ti_icon('edit') ?> 予備調査 <strong><?= e($contribCheck) ?></strong></span>
								<span class="badge contrib-badge contrib-comment"><?= ti_icon('message') ?> コメント <strong><?= e($contribComment) ?></strong></span>
							</div>
<?= raw_html($contributionHtml) ?>
						</div>
					</div>
				</section>
			</div>
<?php endif; ?>
