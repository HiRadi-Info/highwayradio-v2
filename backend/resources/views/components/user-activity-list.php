<?php
declare(strict_types=1);

/**
 * ユーザーのアクティビティ一覧（現地調査タイル / 予備調査の局行）
 *
 * SSR（pages/user.php）と GET /api/user/activity の両方から使う。
 * 呼び出し側でサニタイズ済みのデータを渡すこと。
 *
 * @var string $type 'survey'（現地調査）|'check'（予備調査）
 * @var list<array<string,mixed>> $items アクティビティ項目
 *   survey: date / station_name（または name）/ url（または detail_url）/ road_code /
 *           road_name / posted_date（または posted_at）/ posted_title / memo
 *   check:  map_id / name / road_code / road_name / url / numbering_url / edit_count / last_edit
 * @var bool $hidden 対象typeの履歴が非公開か
 */
$type = (string) ($type ?? 'survey');
if (!in_array($type, ['survey', 'check'], true)) {
	$type = 'survey';
}
$items = is_array($items ?? null) ? $items : [];
$hidden = (bool) ($hidden ?? false);
?>
<div class="user-activity-list">
<?php if ($hidden): ?>
	<div class="alert2 info"><?= ti_icon('info-circle') ?> <?= $type === 'check' ? 'このユーザーは予備調査の記録を非公開にしています。' : 'このユーザーは現地調査の記録を非公開にしています。' ?></div>
<?php elseif ($items === []): ?>
<?php if ($type === 'check'): ?>
	<div class="alert2 info"><?= ti_icon('info-circle') ?> まだ予備調査の記録はありません。</div>
<?php else: ?>
	<div class="alert2 info"><?= ti_icon('info-circle') ?> まだ現地調査の投稿はありません。</div>
<?php endif; ?>
<?php elseif ($type === 'check'): ?>
	<div class="user-check-list">
<?php foreach ($items as $item): ?>
<?php
	$checkItem = is_array($item) ? $item : [];
	$checkName = (string) ($checkItem['name'] ?? '不明な局');
	$checkUrl = (string) ($checkItem['url'] ?? '');
	$checkRoadCode = (string) ($checkItem['road_code'] ?? '');
	$checkRoadName = (string) ($checkItem['road_name'] ?? '');
	$checkNumberingUrl = (string) ($checkItem['numbering_url'] ?? '');
	if ($checkNumberingUrl === '' && $checkRoadCode !== '') {
		$checkNumberingUrl = url('api.web.numbering', ['number' => $checkRoadCode]);
	}
	$checkEditCount = (int) ($checkItem['edit_count'] ?? 0);
	$checkLastEdit = (string) ($checkItem['last_edit'] ?? '');
	$checkMainHtml = '<h3>' . e($checkName) . '</h3>';
	if ($checkRoadName !== '') {
		$checkMainHtml .= '<p class="auto-img">' . e($checkRoadName) . '</p>';
	}
	$checkMetaHtml = '<span class="user-check-count">編集回数 ' . e($checkEditCount) . '回</span>';
	if ($checkLastEdit !== '') {
		$checkMetaHtml .= '<span class="user-check-date">最終更新 ' . e($checkLastEdit) . '</span>';
	}
	$checkBodyHtml = '';
	if ($checkNumberingUrl !== '') {
		$checkBodyHtml .= '<img class="user-check-numbering img-radius-0" src="' . e($checkNumberingUrl) . '" alt="ナンバリング" loading="lazy">';
	}
	$checkBodyHtml .= '<div class="user-check-main">' . $checkMainHtml . '</div>';
	$checkBodyHtml .= '<div class="user-check-meta">' . $checkMetaHtml . '</div>';
?>
<?php if ($checkUrl !== ''): ?>
		<a class="user-check-item" href="<?= e($checkUrl) ?>"<?php if (($checkItem['map_id'] ?? '') !== ''): ?> data-map-id="<?= e((string) $checkItem['map_id']) ?>"<?php endif; ?>>
<?= raw_html($checkBodyHtml) ?>
		</a>
<?php else: ?>
		<div class="user-check-item">
<?= raw_html($checkBodyHtml) ?>
		</div>
<?php endif; ?>
<?php endforeach; ?>
	</div>
<?php else: ?>
	<div class="tile-container">
<?php foreach ($items as $item): ?>
<?php
	$surveyItem = is_array($item) ? $item : [];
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
			<p class="survey-posted" title="<?= e($surveyPostedTitle) ?>"><?= ti_icon('clock') ?> 投稿日: <?= e($surveyPosted) ?></p>
			<hr>
			<p><?= e($surveyMemo) ?></p>
		</div>
<?php endforeach; ?>
	</div>
<?php endif; ?>
</div>
