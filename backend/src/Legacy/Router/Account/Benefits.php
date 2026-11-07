<?php
declare(strict_types = 1);
namespace Router\Account;

/**
 * アカウントになるとできること（未ログインでも閲覧可能）
 */
class Benefits {
	public static function handle(string $base,...$params): array {
		$isLoggedIn = \is_array(\accountInfo());
		$cta = $isLoggedIn ? <<<HTML
		<a href="{$base}/account" class="btn blue">
			<i class="fa-solid fa-user-check"></i> マイページへ
		</a>
		HTML : <<<HTML
		<a href="{$base}/account/signup" class="btn blue">
			<i class="fa-solid fa-user-plus"></i> 新規登録する
		</a> 
		<a href="{$base}/account/login" class="btn yellow">
			<i class="fa-solid fa-right-to-bracket"></i> ログイン
		</a>
		HTML;

		$items = [
			["fa-solid fa-pen-to-square","放送局データの作成・編集（予備調査）",
				"局名・道路名・キロポスト・区間など、放送局の基本情報を登録・修正できます。新しい放送局を見つけたら、ぜひ「予備調査」から登録してください。",
				"<small>新規作成 <strong>+5pt</strong> / 編集 <strong>+3pt</strong></small>","icon-green"],
			["fa-solid fa-camera","現地調査の投稿（写真・音声・動画）",
				"実際に現地で撮影した標識の写真や音声、YouTubeリンク、メモを投稿できます。投稿は<strong>ご自身で撮ったもの</strong>のみ（Googleストリートビューや他サイトからの転載は禁止）。",
				"<small>新規作成 <strong>+6pt</strong> / 編集 <strong>+4pt</strong></small>","icon-blue"],
			["fa-solid fa-coins","ポイント制度と役職",
				"投稿やログインでポイントが貯まります（ログインボーナス <strong>+1pt</strong>）。50ptで<strong>情報提供者</strong>、250ptで<strong>データ検査者</strong>（データ確認・報告が可能）、500ptで<strong>モデレーター</strong>（お知らせ管理など）になれます。",
				"<small>※ 役職は一定ポイント以上で申請が必要です（お問い合わせから）。</small>","icon-orange"],
			["fa-solid fa-user","プロフィールと公開設定",
				"アバター・自己紹介を設定し、<strong>ユーザー検索やプロフィール</strong>に表示されます。「プロフィール公開設定」で投稿履歴やプロフィールの公開範囲を細かく調整できます（すべて非公開にすることも可能）。",
				"","icon-purple"],
			["fa-solid fa-comments","コメント・相互リンク・ユーザー報告",
				"放送局の詳細ページに<strong>コメント</strong>を投稿できます。自分の<strong>相互リンク</strong>を登録して公開することもできます。荒らしや不正を見つけたら「<strong>問題を報告</strong>」で運営に通知できます。",
				"","icon-teal"],
			["fa-solid fa-shield-halved","セキュリティ機能",
				"パスキー（指紋・顔認証）、二要素認証（TOTP）、Basic認証、不審なログイン検出のレベル設定など、アカウントを守る機能が使えます。",
				"<small>不審なログイン検出は既定で「地域」レベル（プライベートリレー環境でも誤検出しにくい設定）です。</small>","icon-green"],
			["fa-solid fa-bell","アカウント向けのお知らせ",
				"メンテナンス情報や運営からのお知らせを、ログイン中のヘッダーで確認できます。",
				"","icon-blue"],
			["fa-solid fa-satellite-dish","GPS計測（β）と通過実績",
				"放送マップアプリのGPS計測で記録した<strong>通過実績</strong>をアカウントに紐付けられます（設定で公開/非公開を選択）。",
				"<small>アカウント情報を公開すると、通過した放送局・時刻が記録されます（デフォルトOFF）。</small>","icon-orange"],
			["fa-solid fa-clock-rotate-left","ログイン履歴の確認",
				"自分のアカウントにログインしたIPアドレス・ブラウザ・OSの履歴を「セキュリティ」ページで確認できます。",
				"","icon-purple"],
			["fa-solid fa-door-open","いつでも退会できます",
				"アカウントが不要になった場合は「アカウント情報 > 退会」から退会できます。",
				"<small>※ 投稿したデータは匿名化されて残ることがあります。</small>","icon-red"],
		];

		$rows = "";
		foreach($items as $i => $item) {
			[$icon,$title,$body,$note,$color] = $item;
			$rev = ($i % 2 === 1) ? " rev" : "";
			$rows .= <<<HTML
			<div class="benefit-row{$rev}">
				<div class="benefit-icon {$color}"><i class="{$icon}"></i></div>
				<div class="benefit-body">
					<h3>{$title}</h3>
					<p>{$body}</p>
					{$note}
				</div>
			</div>
			HTML;
		}

		return ["アカウントになるとできること",false,<<<HTML
		<div class="benefits-page">
			<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> <strong>アカウントを作る</strong>と、データ投稿・ポイント・コメントなど、このサイトの機能がフルに使えるようになります。無料です。</div>
			<div class="benefits-cta" style="text-align:center; margin: 20px 0;">
				{$cta}
			</div>
			<div class="benefits-list">
				{$rows}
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
				<p style="margin-top:16px;"><a href="{$base}/account/signup" class="btn blue"><i class="fa-solid fa-user-plus"></i> 新規登録する</a> <a href="{$base}/account/help" class="btn light"><i class="fa-solid fa-circle-question"></i> ヘルプを見る</a></p>
			</div>
		</div>
		HTML];
	}
}
