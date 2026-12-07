<?php
declare(strict_types=1);

/**
 * ログイン中のユーザー向けトップページ（パスは / のまま）。
 *
 * 未ログイン向けは pages/home.php。HomeController がログイン状態で切り替える。
 *
 * @var list<array<string,mixed>> $recent_surveys 更新情報 > 現地調査
 * @var list<array<string,mixed>> $recent_stations 更新情報 > 放送局
 * @var list<array<string,mixed>> $popular_stations 人気局
 * @var list<array<string,mixed>> $notices ニュース（noticeItem）
 * @var array<string,mixed>|null $topic 今日のトピック（未ログイン版と同じ stationTile）
 * @var string $base
 */
$recentSurveys = is_array($recent_surveys ?? null) ? $recent_surveys : [];
$recentStations = is_array($recent_stations ?? null) ? $recent_stations : [];
$popularStations = is_array($popular_stations ?? null) ? $popular_stations : [];
$notices = is_array($notices ?? null) ? $notices : [];
$topic = is_array($topic ?? null) ? $topic : null;
?>
			<div class="member-top">
				<aside class="member-top-sidebar">
					<div class="member-top-actions">
						<a href="<?= e(url("account.survey")) ?>" class="btn blue block"><?= ti_icon("plus") ?> 新規調査</a>
						<a href="<?= e(url("account.check.add")) ?>" class="btn teal block"><?= ti_icon("plus") ?> データを作成</a>
					</div>
					<hr class="member-top-divider">
					<nav class="member-top-nav" aria-label="トップ内メニュー">
						<a href="#updates-survey" class="member-top-nav-item is-active" data-section="updates-survey">現地調査</a>
						<a href="#updates-station" class="member-top-nav-item" data-section="updates-station">放送局</a>
						<a href="#popular" class="member-top-nav-item" data-section="popular">人気</a>
						<?php if ($topic !== null): ?>
						<a href="#topic" class="member-top-nav-item" data-section="topic">今日のトピック</a>
						<?php endif; ?>
						<a href="#news" class="member-top-nav-item" data-section="notice">お知らせ</a>
						<a href="#info-board" class="member-top-nav-item" data-section="info-board">情報板</a>
						<a href="#other-links" class="member-top-nav-item" data-section="other-links">その他</a>
					</nav>
				</aside>
				<div class="member-top-main">
					<form class="member-top-search" action="<?= e(url("search")) ?>" method="get" role="search">
						<input type="hidden" name="mode" value="free">
						<input type="search" class="input" name="q" placeholder="局名・路線名・ナンバリングで検索" aria-label="局検索">
						<button type="submit" class="btn light"><?= ti_icon("search") ?> 検索</button>
					</form>
					<section class="member-section" id="updates">
						<h2>更新情報</h2>
						<section class="member-subsection" id="updates-survey">
							<h3>現地調査</h3>
							<?php if ($recentSurveys === []): ?>
							<p class="member-empty">まだ現地調査の更新はありません。</p>
							<?php else: ?>
							<div class="member-survey-scroll">
							<?php foreach ($recentSurveys as $survey): ?>
								<article class="member-survey-card">
									<a class="member-survey-photo" href="<?= e($survey["url"] ?? "") ?>">
										<img src="<?= e($survey["thumbnail_url"] ?? "") ?>" alt="" loading="lazy" decoding="async">
									</a>
									<div class="member-survey-body">
										<div class="member-survey-meta"><?= e($survey["road_name"] ?? "") ?> ・ <?= e($survey["date"] ?? "") ?></div>
										<a class="member-survey-station" href="<?= e($survey["url"] ?? "") ?>"><?= e($survey["station_name"] ?? "") ?>局</a>
										<div class="member-survey-footer">
											<span class="member-survey-user">
											<?= partial("components/edit-avatars", ["editors" => [is_array($survey["user"] ?? null) ? $survey["user"] : []]]) ?>
												<span class="member-survey-user-name"><?= e($survey["user"]["name"] ?? "") ?></span>
											</span>
											<span class="member-survey-counts">
												<span title="写真"><?= ti_icon("photo") ?> <?= (int)($survey["img_count"] ?? 0) ?></span>
												<span title="音声"><?= ti_icon("microphone") ?> <?= (int)($survey["audio_count"] ?? 0) ?></span>
											</span>
										</div>
									</div>
								</article>
							<?php endforeach; ?>
							</div>
							<?php endif; ?>
						</section>
						<section class="member-subsection" id="updates-station">
							<h3>放送局</h3>
							<?php if ($recentStations === []): ?>
							<p class="member-empty">まだ放送局の更新はありません。</p>
							<?php else: ?>
							<div class="member-feed">
								<?php foreach ($recentStations as $station): ?>
								<a class="member-feed-item member-station-row" href="<?= e($station["url"] ?? "") ?>">
									<?php if ((string)($station["numbering_url"] ?? "") !== ""): ?>
									<img class="member-feed-thumb numbering" src="<?= e($station["numbering_url"]) ?>" alt="" loading="lazy" decoding="async">
									<?php endif; ?>
									<div class="member-feed-body">
										<div class="member-feed-head">
											<span class="member-feed-title"><?= e($station["name"] ?? "") ?>局</span>
											<span class="badge status-<?= e($station["status"] ?? 0) ?>"><?= e($station["status_text"] ?? "") ?></span>
										</div>
										<div class="member-feed-meta">
											<span><?= e($station["road_name"] ?? "") ?></span>
										</div>
									</div>
									<div class="member-station-stats">
										<span title="更新日"><?= ti_icon("clock") ?> <?= e($station["updated_at"] ?? "") ?></span>
										<span title="お気に入り"><?= ti_icon("star") ?> <?= (int)($station["favorite_count"] ?? 0) ?></span>
										<span title="現地調査"><?= ti_icon("camera") ?> <?= (int)($station["survey_count"] ?? 0) ?></span>
										<span title="写真"><?= ti_icon("photo") ?> <?= (int)($station["img_count"] ?? 0) ?></span>
										<span title="音声"><?= ti_icon("microphone") ?> <?= (int)($station["audio_count"] ?? 0) ?></span>
									</div>
								</a>
								<?php endforeach; ?>
							</div>
							<?php endif; ?>
						</section>
					</section>
					<section class="member-section" id="popular">
						<h2>人気局</h2>
						<p class="member-section-desc">お気に入り数・現地調査数をもとにしたランキングです。</p>
						<?php if ($popularStations === []): ?>
						<p class="member-empty">人気局のデータはまだありません。</p>
						<?php else: ?>
						<div class="member-popular-grid">
							<?php foreach ($popularStations as $station): ?>
							<a class="member-popular-card" href="<?= e($station["url"] ?? "") ?>">
								<span class="member-popular-rank rank-<?= (int)($station["rank"] ?? 0) ?>"><?= (int)($station["rank"] ?? 0) ?></span>
								<span class="member-popular-name"><?= e($station["name"] ?? "") ?>局</span>
								<span class="badge status-<?= e($station["status"] ?? 0) ?>"><?= e($station["status_text"] ?? "") ?></span>
								<span class="member-popular-road"><?= e($station["road_name"] ?? "") ?></span>
								<span class="member-popular-stats">
									<span><?= ti_icon("star") ?> <?= (int)($station["favorite_count"] ?? 0) ?></span>
									<span><?= ti_icon("camera") ?> <?= (int)($station["survey_count"] ?? 0) ?></span>
									<span><?= ti_icon("photo") ?> <?= (int)($station["img_count"] ?? 0) ?></span>
									<span><?= ti_icon("microphone") ?> <?= (int)($station["audio_count"] ?? 0) ?></span>
								</span>
							</a>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>
					</section>
					<?php if ($topic !== null): ?>
					<div class="member-guest-block" id="topic">
						<h2>今日のトピック！</h2>
						<?= partial("components/station-tile", ["station" => $topic, "show_audio" => false]) ?>
					</div>
					<?php endif; ?>
					<section class="member-section" id="notice">
						<h2>お知らせ</h2>
						<?php if ($notices === []): ?>
						<p class="member-empty">お知らせはまだありません。</p>
						<?php else: ?>
						<div class="notice-list">
							<?php foreach ($notices as $notice): ?>
							<?= partial("components/notice-item", ["notice" => $notice]) ?>
							<?php endforeach; ?>
						</div>
						<p><a href="<?= e($base."/notice") ?>" class="btn brown"><?= ti_icon("list") ?> すべて見る</a></p>
						<?php endif; ?>
					</section>
					<div class="member-guest-block" id="info-board">
						<?= partial("components/home-info-board", ["info_board_titles" => $info_board_titles ?? []]) ?>
					</div>
					<div class="member-guest-block" id="other-links">
						<?= partial("components/home-other-links") ?>
					</div>
				</div>
			</div>
