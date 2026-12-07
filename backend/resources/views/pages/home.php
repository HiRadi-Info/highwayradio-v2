<?php
declare(strict_types=1);

/**
 * トップページ（未ログイン向け。V1 src/router/Home.php の HTML を移植）
 *
 * ログイン中は HomeController が pages/home-member.php を描画する（パスは同じ /）。
 *
 * @var array<string,mixed>|null $topic 今日のトピック（CONTRACT §6.0 stationTile）
 * @var array<int,array<string,mixed>> $notices 最新3件（CONTRACT §6.0 noticeItem）
 * @var string $base
 */
$topic = is_array($topic ?? null) ? $topic : null;
$notices = is_array($notices ?? null) ? $notices : [];
?>
			<blockquote><strong class="logo-text"></strong>は、日本全国の高速道路で放送されている「ハイウェイラジオ」の情報を、ユーザーの皆さんと一緒に収集して全国制覇を目標にしているサイトです。</blockquote>
<?php if ($topic !== null): ?>
			<h2>今日のトピック！</h2>
<?= partial('components/station-tile', ['station' => $topic, 'show_audio' => false]) ?>
<?php endif; ?>
<?php if ($notices !== []): ?>
			<h2><?= ti_icon('speakerphone') ?> お知らせ</h2>
			<div class="notice-list">
<?php foreach ($notices as $notice): ?>
<?= partial('components/notice-item', ['notice' => $notice]) ?>
<?php endforeach; ?>
			</div>
			<p><a href="<?= e($base . '/notice') ?>" class="btn light"><?= ti_icon('list') ?> すべて見る</a></p>
<?php endif; ?>
			<h2>お願い</h2>
			<div class="alert2 info">
				<h3><?= ti_icon('info-circle') ?> 情報提供のお願い</h3>
				<p>
					現在、全国の放送局の情報を収集しています。<br>
					アカウント登録して、近くの局の情報を追加していただけると幸いです！
				</p>
			</div>
			<a href="<?= e($base . '/account/benefits') ?>" class="tile">
				<h3>アカウントになるとできること</h3>
				<p>「ハイウェイラジオ 情報まとめ」のアカウントサービスに関する説明、概要。</p>
			</a>
<?= partial('components/home-other-links') ?>
<?= partial('components/home-info-board', ['info_board_titles' => $info_board_titles ?? []]) ?>
