<?php
declare(strict_types=1);

/**
 * このサイトについて（V1 src/router/AboutSite.php の HTML を移植）
 *
 * @var string $base
 */
?>
			<p>
				<strong class="logo-text"></strong>は、日本全国の高速道路で放送されている「ハイウェイラジオ」の情報を、ユーザーの皆さんと一緒に収集して全国制覇を目標にしているサイトです。
			</p>
			<h2>できること</h2>
			<ul>
				<li><i class="fa-solid fa-file-pen"></i> <strong>予備調査</strong>：放送局の基本情報（場所・周波数など）を追加・編集</li>
				<li><i class="fa-solid fa-camera"></i> <strong>現地調査</strong>：実際の標識写真や放送内容を投稿</li>
				<li><i class="fa-solid fa-map"></i> <strong>放送マップ</strong>：全国の放送局を地図で一目で確認</li>
				<li><i class="fa-solid fa-money-bills"></i> <strong>ポイント</strong>：投稿でポイントが貯まります（現在は使い道なし）</li>
			</ul>
			<h2>なぜこのサイトを作ったのか</h2>
			<p>
				ハイウェイラジオは1983年から40年以上続く仕組みですが、<br>
				「どこで聞けるのか」「今何が放送されているのか」をまとめた場所は、ほとんどありませんでした。
			</p>
			<p>
				だったら自分たちで作ろう。<br>
				そう思って、このサイトを立ち上げました。
			</p>
			<h3>まだまだ発展途上です</h3>
			<p>
				このサイトは、まだまだ情報が不足しています。<br>
				でも、あなたの<strong>1枚の写真、1つの投稿</strong>が、この場所を育てます。
			</p>
			<p>
				高速道路を走ったら、ぜひハイウェイラジオ（1620kHz）に耳を傾けてみてください。<br>
				そして、聞こえたこと、見えたことを教えてください。
			</p>
			<h2>注意喚起</h2>
			<p>
				もちろんこのサイトは <strong class="text-red" style="font-size: 24px;">非公式</strong> です。<br>
				このサイトに掲示してある内容に関して高速道路各社に問い合わせることは<strong>絶対におやめください。</strong>
			</p>
			<h2>運営者について</h2>
			<p>
				このサイトは個人で運営しています。<br>
				ご意見・ご要望は、<a href="<?= e($base . '/contact') ?>">お問い合わせ</a>からお気軽にどうぞ。<br>
				Twitter: <a href="https://twitter.com/hotate_hokudo" target="_blank" rel="noopener noreferrer">@hotate_hokudo</a>
			</p>
