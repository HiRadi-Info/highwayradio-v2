<?php
declare(strict_types=1);
/**
 * V1 src/router/Account/Benefits.php の本文を移行。
 *
 * @var string $base
 * @var string $cta
 * @var string $rows
 */
?>
		<div class="benefits-page">
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> <strong>アカウントを作る</strong>と、データ投稿・ポイント・コメントなど、このサイトの機能がフルに使えるようになります。無料です。</div>
			<div class="benefits-cta" style="text-align:center; margin: 20px 0;">
				<?= raw_html($cta) ?>
			</div>
			<div class="benefits-list">
				<?= raw_html($rows) ?>
			</div>
			<hr>
			<div style="text-align:center; margin: 20px 0;">
				<h2>アカウントなしでもできること</h2>
				<ul class="benefits-other">
					<li>放送局の検索（都道府県・キーワード・放送マップ）</li>
					<li>放送局の詳細・更新履歴の閲覧</li>
					<li>AIアシスタント「ハイラジまとめAI」の利用</li>
					<li>ハイウェイラジオの基礎知識（このサイトについて）</li>
				</ul>
				<p style="margin-top:16px;"><a href="<?= e($base) ?>/account/signup" class="btn blue"><i class="fa-solid fa-user-plus"></i> 新規登録する</a> <a href="<?= e($base) ?>/account/help" class="btn light"><i class="fa-solid fa-circle-question"></i> ヘルプを見る</a></p>
			</div>
		</div>
