<?php
declare(strict_types=1);

/**
 * 相互リンク（V1 src/router/Link.php の HTML を移植）
 *
 * @var string $base
 * @var string $siteHost
 */
$pageSiteHost = (string) ($siteHost ?? 'highwayradio.cloudfree.jp');
?>
			<p>
				このサイトの管理人が、色々サイトを捜索・発見して自分勝手に追記していっているところです。<br>
				グループ分けを適当に行っていますので、誤記等の場合もございます。<br><br>
				もし、掲載に希望しない・問題がある点につきましては、ヘッダーの〈お問い合わせ〉からご連絡をお願いいたします。
			</p>
			<small>最終確認日: <time datetime="2026-10-12">2026年10月12日</time></small>
			<h2>道路</h2>
			<div class="tile-container">
				<a href="https://trafficrinsan.com/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>道路標識めぐりの旅</h3>
					<img src="<?= e(static_url('data/img/link/道路標識めぐりの旅.jpg')) ?>" alt="">
					<p>運営者: りん（人見知りん）</p>
					<p>異形矢印の標識や、それ以外にも多々あるものを全国を回って探しているサイト</p>
				</a>
				<a href="https://roadkawasaki.web.fc2.com/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>The Road Site KAWASAKI</h3>
					<img src="<?= e(static_url('data/img/link/The Road Site KAWASAKI.jpg')) ?>" alt="">
					<p>運営者: KAWASAKI</p>
					<p>全国の国道や都道府県道、高速関連、その他小ネタ集などを紹介・調査</p>
				</a>
				<a href="https://dododrive.sakura.ne.jp/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>蒼の街道　-stroll under the blue sky.-</h3>
					<img src="<?= e(static_url('data/img/link/蒼の街道.jpg')) ?>" alt="">
					<p>運営者: Pima</p>
					<p>国道や都道府県道、高速関連などをレポートし、その道を詳しく紹介</p>
				</a>
				<a href="https://taka-kousoku.blog.jp/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>Takaの高速道路SAPA巡り</h3>
					<img src="<?= e(static_url('data/img/link/Takaの高速道路SAPA巡り.png')) ?>" alt="">
					<p>運営者: Taka</p>
					<p>主に中部のSA/PAを巡って記事に記録</p>
					<div class="alert2 error"><i class="fa-solid fa-circle-xmark"></i> 最終更新から約4年が経過</div>
				</a>
				<a href="https://yuki-homepage.main.jp/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>ゆーきのホームページ</h3>
					<img src="<?= e(static_url('data/img/link/ゆーきのホームページ.gif')) ?>" alt="">
					<p>運営者: ゆーき</p>
					<p>日本各所の高速道路や他にも珍しいものが掲載</p>
					<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> 最終更新から約3年が経過</div>
				</a>
			</div>
			<h2>交通信号</h2>
			<div class="tile-container">
				<a href="https://amss.gasukaku.net/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>AMS Signal</h3>
					<img src="<?= e(static_url('data/img/link/AMS-Signal.jpg')) ?>" alt="">
					<p>運営者: gasukaku</p>
					<p>主に長野県の珍しい信号機を掲載しているサイトです。</p>
					<div class="alert2 info"><i class="fa-solid fa-circle-info"></i> 全体改修が行われました</div>
				</a>
				<a href="https://trafficsignal.trafficoitasites.com/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3><span style="color:cyan">T</span>raffic<span style="color:#FF9900">O</span>ita<span style="color:red">S</span>ite～大分県信号機サイト～</h3>
					<img src="<?= e(static_url('data/img/link/TOS7.png')) ?>" alt="">
					<p>運営者: chokoチョコ</p>
					<p>主に大分県の珍しい信号機や地図を掲載しているサイトです。今後の更新に期待できます。</p>
				</a>
				<a href="https://ginren.info/GTLibrary/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>GTLibrary - Ginren Traffic Library</h3>
					<img src="<?= e(static_url('data/img/link/GTLibrary.png')) ?>" alt="">
					<p>運営者: 銀河連邦</p>
					<p>全国制覇を目指して、信号機の検索システムがあるサイトです。交通機器に関するデータ分析もあります。</p>
				</a>
				<a href="https://wiki.signal-st.com/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>信号機Wiki</h3>
					<img src="<?= e(static_url('data/img/link/信号機Wiki.png')) ?>" alt="">
					<p>運営者: 羽井出, 銀河連邦</p>
					<p>Signal Streetにある、信号機に関するWiki。管理番号や警交仕規、レンズなど様々</p>
				</a>
			</div>
			<h2>その他</h2>
			<div class="tile-container">
				<a href="https://aorin.net/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>AORIN</h3>
					<img src="<?= e(static_url('data/img/link/AORIN.png')) ?>" alt="">
					<p>運営者: AORIN</p>
					<p>Minecraftのアドオン、MOD、ワールドなどをユーザー達が配布したりしているサイト</p>
				</a>
				<a href="https://ultimate.web.fc2.com/kurafuto_pref/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>蔵布都県</h3>
					<img src="<?= e(static_url('data/img/link/kurafuto.avif')) ?>" alt="">
					<p>運営者: Windows7_PC</p>
					<p>Minecraftで都市を建築している公式サイト</p>
				</a>
				<a href="https://kotosan-page.pages.dev/" class="tile" target="_blank" rel="noopener noreferrer">
					<h3>kotosan_dayoのホームページ</h3>
					<img src="<?= e(static_url('data/img/link/kotosan_dayoのホームページ.jpg')) ?>" alt="">
					<p>運営者: ことだよ！！</p>
					<p>ガジェットやゲームが好きな人。ペイントやカウンターなどのツールあり</p>
				</a>
			</div>
			<h2>当サイトのリンクについて</h2>
			<p>
				当サイトでは、<strong>原則リンクフリー</strong>となっております。<br>
				ただし、トップページ（https://<?= e($pageSiteHost) ?><?= e($base) ?>/）を指定することをお勧めします。
			</p>
			<p>
				名称は、「ハイウェイラジオ 情報まとめ」となっております。長すぎて掲載しきれない場合は、「ハイラジまとめ」をご使用いただくことをお勧めします。（scaleXでの縮めでも可、ただ認識できる程度で）<br>
				管理人（または運営者）は、「𛃤ー / yu-」です。ただ、最初の1文字目が変体仮名なので、環境によっては正しく表示されない（豆腐になる）場合があります。
			</p>
			<p>
				もしリンクしていただける方は、<strong>ヘッダーの〈お問い合わせ〉</strong>からご連絡していただけると幸いです。
			</p>
			<details>
				<summary>バナー</summary>
				<div>
					<img src="<?= e(static_url('data/img/Header.avif')) ?>" width="800" height="200">
					<ul>
						<li><strong>比率を保ったまま</strong>、拡大縮小が可能（画像編集ソフトやHTML等でも）</li>
						<li>TopページのURLを<strong>掲載すること</strong>を条件にSNSへ投稿可</li>
					</ul>
					<blockquote>
						URL: https://<?= e($pageSiteHost) ?><?= e($base) ?>/data/img/Header.avif<br>
						サイズ: 1600×400 (4:1)<br>
						容量: 34.46KB
					</blockquote>
				</div>
			</details>
