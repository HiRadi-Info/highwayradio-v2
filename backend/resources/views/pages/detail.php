<?php
declare(strict_types=1);

use App\Support\Toc;

/**
 * 放送局詳細（V1 src/router/Detail.php を移植・読み取り専用）
 *
 * フェーズ1では読み取り専用のため、編集 / お気に入り / 現地調査追加 / コメント投稿の UI は出さない。
 * 地図（#detail-map）は frontend-ui の JS が V1 js/map.js と同じく
 * data-detail-up / data-detail-down の GeoJSON LineString を読んで描画する。
 *
 * @var array<string,mixed> $station CONTRACT §6.8
 * @var string $google_maps_url
 * @var array<int,array<string,mixed>> $facilities
 * @var array<int,array<string,mixed>> $surveys
 * @var array<int,array<string,mixed>> $comments
 * @var string $base
 * @var string $status_panel_html 任意（pages が渡す場合のみ。無ければ右カラムを出さない）
 * @var array{line_up?:mixed,line_down?:mixed,lat?:mixed,lng?:mixed}|null $map 地図データ（任意）
 * @var string $distance_text 距離表示（信頼済みHTML。<strong> 等を含む。任意）
 * @var string $history_url 履歴ページURL（任意。空なら履歴ボタンを出さない）
 * @var array<int,array<string,mixed>> $edit_users 編集者アバター（任意）
 * @var bool $edit_users_more 他にも編集者がいる場合 true
 * @var string|null $edit_url 編集ページURL（任意。null なら編集ボタンを出さない）
 * @var bool $is_logged_in ログイン済みならコメントフォームを出す
 * @var bool $can_comment ログイン＋TOTP認証済みなら返信ボタンを出す
 * @var bool $is_favorite お気に入り登録済み
 * @var int $favorite_count お気に入り数
 * @var string $login_url ログインページURL
 * @var string $comment_endpoint コメント投稿APIのURL
 */
$station = is_array($station ?? null) ? $station : [];
$facilities = is_array($facilities ?? null) ? $facilities : [];
$surveys = is_array($surveys ?? null) ? $surveys : [];
$comments = is_array($comments ?? null) ? $comments : [];
$nearby = is_array($nearby ?? null) ? $nearby : [];
$googleMapsUrl = (string) ($google_maps_url ?? '');
$statusPanelHtml = (string) ($status_panel_html ?? '');

$stationId = (string) ($station['id'] ?? '');
$canComment = (bool) ($can_comment ?? false);
$stationName = (string) ($station['name'] ?? '');
$roadName = (string) ($station['road_name'] ?? '');
$numberingUrl = (string) ($station['numbering_url'] ?? '');
$operatorHtml = (string) ($station['operator_html'] ?? '');
$statusInt = (int) ($station['status'] ?? 0);
$statusText = (string) ($station['status_text'] ?? '不明');
$dataStatusInt = (int) ($station['data_status'] ?? 0);
$dataStatusText = (string) ($station['data_status_text'] ?? '');
$descriptionHtml = (string) ($station['description_html'] ?? '');
$kp1 = (string) ($station['kp1'] ?? '');
$kp2 = (string) ($station['kp2'] ?? '');
$ic1 = (string) ($station['ic1'] ?? '');
$ic2 = (string) ($station['ic2'] ?? '');
$cableText = (string) ($station['cable_text'] ?? '');
$prefName = (string) ($station['pref_name'] ?? '');
$updatedAt = (string) ($station['updated_at'] ?? '');
$startedAt = (string) ($station['started_at'] ?? '');
$closedAt = (string) ($station['closed_at'] ?? '');

// V1 と同じく未設定時の表示を補う
if ($updatedAt === '') {
	$updatedAt = '—';
}
if ($startedAt === '') {
	$startedAt = '不明';
}
if ($closedAt === '') {
	$closedAt = '—';
}

$moveTo = is_array($station['move_to'] ?? null) ? $station['move_to'] : null;
$generationRows = is_array($station['generation_rows'] ?? null) ? $station['generation_rows'] : [];
$updatedName = (string) ($station['updated_name'] ?? '更新');
$updatedAtMap = (string) ($station['updated_at_map'] ?? '');

$mapData = is_array($map ?? null) ? $map : null;
$distanceText = (string) ($distance_text ?? '');
if ($distanceText === '' && $mapData !== null) {
	// pages は $map['distance_text']（信頼済みHTML）で渡す場合がある
	$distanceText = (string) ($mapData['distance_text'] ?? '');
}
$historyUrl = (string) ($history_url ?? '');
$editUsers = is_array($edit_users ?? null) ? $edit_users : [];
$editUsersMore = (bool) ($edit_users_more ?? false);
$editUrl = $edit_url ?? null;
$isLoggedIn = (bool) ($is_logged_in ?? false);
$isFavorite = (bool) ($is_favorite ?? false);
$favoriteCount = (int) ($favorite_count ?? 0);
$loginUrl = (string) ($login_url ?? ($base . '/account/login'));
$commentEndpoint = (string) ($comment_endpoint ?? ($base . '/api/comment'));

/**
 * ライン座標を GeoJSON LineString に正規化する。
 * pages 側は [[lng,lat],...] の配列でも GeoJSON でも渡せる。
 *
 * @return array{type:string,coordinates:list<array{0:float,1:float}>}|null
 */
$toGeoJsonLine = static function (mixed $line): ?array {
	if (!is_array($line) || $line === []) {
		return null;
	}
	if (isset($line['type'], $line['coordinates']) && is_array($line['coordinates'])) {
		return ['type' => 'LineString', 'coordinates' => array_values($line['coordinates'])];
	}
	$coordinates = [];
	foreach ($line as $point) {
		if (is_array($point) && count($point) >= 2) {
			$coordinates[] = [(float) $point[0], (float) $point[1]];
		}
	}
	return $coordinates === [] ? null : ['type' => 'LineString', 'coordinates' => $coordinates];
};

$lineUpGeoJson = $mapData !== null ? $toGeoJsonLine($mapData['line_up'] ?? null) : null;
$lineDownGeoJson = $mapData !== null ? $toGeoJsonLine($mapData['line_down'] ?? null) : null;
$mapLat = $mapData !== null ? (string) ($mapData['lat'] ?? '') : '';
$mapLng = $mapData !== null ? (string) ($mapData['lng'] ?? '') : '';
$hasMap = $mapData !== null;

$mapUrl = $base . '/map';
$hasSidePanel = $statusPanelHtml !== '';

/**
 * 現地調査の画像・音声 URL を解決する。
 * pages は完全な URL（https://img.highwayradio.f5.si/...）を渡すことがあるため、
 * 絶対 URL は再エンコードせずそのまま使う。
 */
$resolveSurveyMediaUrl = static function (string $file) use ($stationId): string {
	$file = trim($file);
	if ($file === '') {
		return '';
	}
	if (preg_match('#^https?://#i', $file) === 1) {
		return $file;
	}
	return img_cdn_url($stationId, $file);
};

// 目次は描画後の HTML から生成する（V1 の generateTOC と同じ位置に出す）
ob_start();
?>
<div class="detail-page<?= $hasSidePanel ? ' main-side-container' : '' ?>">
	<div class="left">
		<a href="<?= e($mapUrl) ?>" class="btn" data-back-btn="<?= e($mapUrl) ?>"><?= ti_icon('arrow-left') ?> 戻る</a>
		<?php if ($googleMapsUrl !== ''): ?>
			<a href="<?= e($googleMapsUrl) ?>" class="btn light" target="_blank" rel="noopener noreferrer">Google マップで開く <?= ti_icon('external-link') ?></a>
		<?php endif; ?>
		<?php if ($historyUrl !== ''): ?>
			<a href="<?= e($historyUrl) ?>" class="btn light"><?= ti_icon('history') ?> 履歴</a>
		<?php endif; ?>
		<?php if($editUrl !== null): ?>
			<a href="<?= e($editUrl) ?>" class="btn blue"><?= ti_icon('pencil') ?> 編集</a>
		<?php endif; ?>
		<button type="button" id="detailFavBtn" class="favorite-btn<?= $isFavorite ? ' is-fav' : '' ?>"
			data-map-id="<?= e($stationId) ?>"
			data-fav="<?= $isFavorite ? '1' : '0' ?>"
			data-login="<?= $isLoggedIn ? '1' : '0' ?>"
			data-login-url="<?= e($loginUrl) ?>"
			data-endpoint="<?= e($base . '/api/act/favorite') ?>"
			aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
			aria-label="お気に入り（<?= e((string) $favoriteCount) ?>件）"
			title="お気に入り">
			<span class="favorite-star" aria-hidden="true"><?= $isFavorite ? '★' : '☆' ?></span>
			<span class="favorite-count"><?= e((string) $favoriteCount) ?></span>
		</button>
		<?= partial('components/edit-avatars', ['editors' => $editUsers, 'more' => $editUsersMore]) ?>
		<hr>
		<div class="detail-grid">
			<div class="detail-section<?= $hasMap ? '' : ' full-width' ?>">
				<h2>基本情報</h2>
				<?php if ($moveTo !== null): ?>
					<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> この局は統合されています。統合先: <a href="<?= e($moveTo['url'] ?? '') ?>"><?= e($moveTo['name'] ?? '') ?></a></div>
				<?php endif; ?>
				<span class="badge status-<?= e($statusInt) ?>"><?= e($statusText) ?></span>
				<?php if ($dataStatusText !== ''): ?>
					<span class="badge data-<?= e($dataStatusInt) ?>"><?= e($dataStatusText) ?></span>
				<?php endif; ?>
				<span class="badge station-updated-badge"><?= ti_icon('clock') ?> <?= e($updatedAt) ?></span>
				<table>
					<tr>
						<th>管理会社</th>
						<td><?= raw_html($operatorHtml) ?></td>
					</tr>
					<tr>
						<th>道路名</th>
						<td><?php if ($numberingUrl !== ''): ?><img src="<?= e($numberingUrl) ?>" class="img-radius-0" alt="ナンバリング"> <?php endif; ?><?= e($roadName) ?></td>
					</tr>
					<tr>
						<th>都道府県</th>
						<td><?= e($prefName) ?></td>
					</tr>
					<?php foreach ($generationRows as $generationRow): ?>
						<?php if (!is_array($generationRow)): ?>
							<?php continue; ?>
						<?php endif; ?>
						<tr>
							<th><?= e($generationRow['label'] ?? '') ?></th>
							<td><?= e($generationRow['value'] ?? '') ?></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th>漏洩同軸ケーブル</th>
						<td><?= e($cableText) ?></td>
					</tr>
					<tr>
						<th>キロポスト</th>
						<td><?= e($kp1) ?>kp ～ <?= e($kp2) ?>kp</td>
					</tr>
					<tr>
						<th>施設</th>
						<td><?= e($ic1) === '' ? '—' : e($ic1) ?> ～ <?= e($ic2) === '' ? '—' : e($ic2) ?></td>
					</tr>
					<tr>
						<th>放送開始年</th>
						<td><?= e($startedAt) ?></td>
					</tr>
					<tr>
						<th>放送終了年</th>
						<td><?= e($closedAt) ?></td>
					</tr>
					<tr>
						<th>施設<?= e($updatedName) ?>年</th>
						<td><?= e($updatedAtMap !== '' ? $updatedAtMap : '—') ?></td>
					</tr>
				</table>
				<h2>説明</h2>
				<p><?= raw_html($descriptionHtml) ?></p>
				<h2>通過施設 <span class="badge data--1">β</span></h2>
				<?php if ($facilities === []): ?>
					<div class="alert2 info"><?= ti_icon('info-circle') ?> 表示するものがありません。施設情報がこの道路にはないか、範囲外の可能性があります。</div>
				<?php else: ?>
					<div class="tile-container facilities">
						<?php foreach ($facilities as $facility): ?>
							<div class="tile">
								<h3><span class="ic-number"><?= e($facility['code'] ?? '') ?></span> <?= e($facility['name'] ?? '') ?></h3>
								<p><?= e($facility['description'] ?? '') ?></p>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<?php if ($hasMap): ?>
				<div class="detail-section">
					<h2>地図</h2>
					<p class="detail-map-distance"><?= $distanceText !== '' ? raw_html($distanceText) : '距離データなし' ?></p>
					<?php if ($lineUpGeoJson !== null || $lineDownGeoJson !== null): ?>
						<div id="detail-map" data-detail-up="<?= e(json_encode($lineUpGeoJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>" data-detail-down="<?= e(json_encode($lineDownGeoJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>" data-lat="<?= e($mapLat) ?>" data-lng="<?= e($mapLng) ?>"></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ($surveys !== []): ?>
			<div class="detail-section full-width">
				<h2>現地調査</h2>
				<?php $surveyIndex = 0; ?>
					<div class="survey-tabs">
						<?php foreach ($surveys as $survey): ?>
							<?php $surveyActive = $surveyIndex === 0 ? ' active' : ''; $surveyDateKey = (string) ($survey['date'] ?? 'unknown'); ?>
							<span class="survey-tab<?= $surveyActive ?>" data-date="<?= e($surveyDateKey) ?>"><?= e($survey['date_label'] ?? $surveyDateKey) ?></span>
							<?php $surveyIndex++; ?>
						<?php endforeach; ?>
					</div>
					<?php $surveyIndex = 0; ?>
					<?php foreach ($surveys as $survey): ?>
						<?php
						$surveyActive = $surveyIndex === 0 ? ' active' : '';
						$surveyDateKey = (string) ($survey['date'] ?? 'unknown');
						$surveyDateLabel = (string) ($survey['date_label'] ?? $surveyDateKey);
						$surveyItems = is_array($survey['items'] ?? null) ? $survey['items'] : [];
						?>
						<div class="survey-content<?= $surveyActive ?>" id="survey-<?= e($surveyDateKey) ?>">
							<div class="tile-container">
								<?php foreach ($surveyItems as $surveyItem): ?>
									<div>
										<h3 class="survey-date-hidden" data-toc-ignore><?= e($surveyDateLabel) ?></h3>
										<?php
										$surveyUser = is_array($surveyItem['user'] ?? null) ? $surveyItem['user'] : [];
										$surveyUserName = (string) ($surveyUser['name'] ?? '');
										$surveyUserAvatar = (string) ($surveyUser['avatar_url'] ?? '');
										$surveyUserUrl = (string) ($surveyUser['url'] ?? ($surveyUser['user_url'] ?? ''));
										$surveyUserId = (string) ($surveyUser['user_id'] ?? '');
										$surveyImages = is_array($surveyItem['images'] ?? null) ? $surveyItem['images'] : [];
										$surveyAudio = is_array($surveyItem['audio'] ?? null) ? $surveyItem['audio'] : [];
										$surveyYoutubeIds = is_array($surveyItem['youtube_ids'] ?? null) ? $surveyItem['youtube_ids'] : [];
										$surveyMemo = (string) ($surveyItem['memo'] ?? '');
										?>
										<?php if ($surveyUserName !== '' || $surveyUserAvatar !== ''): ?>
											<blockquote>
												<?php if ($surveyUserUrl !== ''): ?>
													<a href="<?= e($surveyUserUrl) ?>"<?= $surveyUserId !== '' ? ' data-user="' . e($surveyUserId) . '"' : '' ?>><?php if ($surveyUserAvatar !== ''): ?><img src="<?= e($surveyUserAvatar) ?>" class="user-icon-small" alt="<?= e($surveyUserName) ?>" loading="lazy"><?php endif; ?> <?= e($surveyUserName) ?></a>
												<?php else: ?>
													<span class="auto-img"<?= $surveyUserId !== '' ? ' data-user="' . e($surveyUserId) . '"' : '' ?>><?php if ($surveyUserAvatar !== ''): ?><img src="<?= e($surveyUserAvatar) ?>" class="user-icon-small" alt="<?= e($surveyUserName) ?>" loading="lazy"><?php endif; ?> <?= e($surveyUserName) ?></span>
												<?php endif; ?>
												さんによる現地調査です。
											</blockquote>
										<?php endif; ?>
										<h4 data-toc-ignore>画像</h4>
										<?php foreach ($surveyImages as $imageIndex => $imageFile): ?>
											<?php $imageSrc = $resolveSurveyMediaUrl((string) $imageFile); ?>
											<?php if ($imageSrc === ''): ?>
												<?php continue; ?>
											<?php endif; ?>
											<img src="<?= e($imageSrc) ?>" height="300" data-img="click-large" data-desc="<?= e((string) ($imageIndex + 1)) ?>枚目の現地画像 (<?= e($surveyDateLabel) ?>)" alt="<?= e((string) ($imageIndex + 1)) ?>枚目の現地画像 (<?= e($surveyDateLabel) ?>)" loading="lazy">
										<?php endforeach; ?>
										<h4 data-toc-ignore>音声</h4>
										<?php foreach ($surveyAudio as $audioFile): ?>
											<?php $audioSrc = $resolveSurveyMediaUrl((string) $audioFile); ?>
											<?php if ($audioSrc === ''): ?>
												<?php continue; ?>
											<?php endif; ?>
											<audio controls preload="none" src="<?= e($audioSrc) ?>" class="survey-audio"></audio>
										<?php endforeach; ?>
										<h4 data-toc-ignore>メモ</h4>
										<p><?= nl2br(e($surveyMemo)) ?></p>
										<h4 data-toc-ignore>YouTube</h4>
										<?php foreach ($surveyYoutubeIds as $youtubeId): ?>
											<iframe src="https://www.youtube-nocookie.com/embed/<?= e((string) $youtubeId) ?>" class="iframe-youtube" title="YouTube" loading="lazy"></iframe>
										<?php endforeach; ?>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
						<?php $surveyIndex++; ?>
					<?php endforeach; ?>
			</div>
			<?php endif; ?>
			<div class="detail-section full-width">
				<h2>周辺の局</h2>
				<?php if ($nearby === []): ?>
					<div class="alert2 info"><?= ti_icon('info-circle') ?> 周辺に局はありません。</div>
				<?php else: ?>
					<div class="tile-container">
						<?php foreach ($nearby as $nearbyStation): ?>
							<a href="<?= e((string) ($nearbyStation['url'] ?? '')) ?>" class="tile">
								<h3 data-toc-ignore><?= e((string) ($nearbyStation['name'] ?? '')) ?>局</h3>
								<p>
									<?php if ((string) ($nearbyStation['numbering_url'] ?? '') !== ''): ?>
										<span class="auto-img"><img src="<?= e((string) $nearbyStation['numbering_url']) ?>" class="img-radius-0" alt="ナンバリング"> <?= e((string) ($nearbyStation['road_name'] ?? '')) ?></span><br>
									<?php endif; ?>
									距離: <?= e((string) ($nearbyStation['distance_text'] ?? '—')) ?>
								</p>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<div class="detail-section full-width">
				<h2>コメント</h2>
				<?php if ($isLoggedIn): ?>
					<form class="comment-form" data-map-id="<?= e($stationId) ?>" data-endpoint="<?= e($commentEndpoint) ?>">
						<input type="text" class="input" name="comment-name" placeholder="コメント名（空欄で「名無し」）" maxlength="100">
						<textarea class="input" name="comment-content" placeholder="コメントを入力..." maxlength="2500" required></textarea>
						<button class="btn blue" type="submit"><?= ti_icon('send') ?> 投稿</button>
					</form>
				<?php else: ?>
					<div class="alert2 warning"><?= ti_icon('alert-triangle') ?> コメントを投稿するには、<a href="<?= e($loginUrl) ?>">アカウントにログイン</a>してください。</div>
					<div class="space-6px"></div>
				<?php endif; ?>
				<?php if ($comments === []): ?>
					<div class="alert2 info"><?= ti_icon('info-circle') ?> まだコメントはありません。</div>
				<?php else: ?>
					<?php
					// 返信は1段まで。返信への返信は、そのルートコメント配下の返信としてまとめる。
					$commentsById = [];
					foreach ($comments as $commentRow) {
						$commentRowId = (string) ($commentRow['id'] ?? '');
						if ($commentRowId !== '') {
							$commentsById[$commentRowId] = $commentRow;
						}
					}
					$commentReplies = [];
					$commentRoots = [];
					foreach ($comments as $commentRow) {
						$commentRowId = (string) ($commentRow['id'] ?? '');
						$parentId = (string) ($commentRow['parent_id'] ?? '');
						if ($commentRowId === '' || $parentId === '' || !isset($commentsById[$parentId])) {
							// 親が削除された返信も、単独コメントとして表示する
							$commentRoots[] = $commentRow;
							continue;
						}
						$rootId = $parentId;
						$guard = 0;
						while (isset($commentsById[$rootId]) && (string) ($commentsById[$rootId]['parent_id'] ?? '') !== '' && $guard < 32) {
							$rootId = (string) ($commentsById[$rootId]['parent_id']);
							$guard++;
						}
						if (!isset($commentsById[$rootId])) {
							$rootId = $commentRowId;
						}
						$commentReplies[$rootId][] = $commentRow;
					}
					?>
					<div class="comment-list">
						<?php foreach ($commentRoots as $commentRow): ?>
							<?= partial('partials/comment-tile', ['comment' => $commentRow, 'is_reply' => false, 'can_comment' => $canComment]) ?>
							<?php $rootId = (string) ($commentRow['id'] ?? ''); ?>
							<?php if ($rootId !== '' && !empty($commentReplies[$rootId])): ?>
								<div class="comment-reply">
									<?php foreach ($commentReplies[$rootId] as $replyRow): ?>
										<?= partial('partials/comment-tile', ['comment' => $replyRow, 'is_reply' => true, 'can_comment' => $canComment]) ?>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php if ($hasSidePanel): ?>
		<div class="right">
			<?= raw_html($statusPanelHtml) ?>
		</div>
	<?php endif; ?>
</div>
<?php
$detailBody = (string) ob_get_clean();
$tocHtml = Toc::build($detailBody);
if ($tocHtml !== '') {
	$tocHtml = '<div class="detail-toc">' . $tocHtml . '</div>';
}
echo $tocHtml . $detailBody;
?>