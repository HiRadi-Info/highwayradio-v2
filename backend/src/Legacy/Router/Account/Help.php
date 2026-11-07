<?php
declare(strict_types = 1);
namespace Router\Account;

class Help {
	public static function handle(string $base,...$params): array {
		// ヘルプは未ログインでも閲覧可能
		$isLoggedIn = \accountCheck();
		$backLink = $isLoggedIn ? "{$base}/account" : $base;
		return ["アカウント - ヘルプ",false,<<<HTML
		<a href="{$backLink}" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a><br>
		<p>そのほかのことについては、お問い合わせより連絡をお願いします。</p>
		<details>
			<summary>現地調査と予備調査の違いは何ですか？</summary>
			<ul>
				<li><strong>現地調査</strong>: 実際に現地へ行き、標識の写真・音声や動画などを収録したもの</li>
				<li><strong>予備調査</strong>: その放送局の基本情報、メモ、位置情報など</li>
			</ul>
			<p>また、周辺の局やランキングなどに予備調査は使われるため、ぜひご協力ください！</p>
		</details>
		<details>
			<summary>現地調査のアップロード方法</summary>
			<ol>
				<li>「現地調査」メニューをクリック</li>
				<li>検索またはマップから放送局を選択</li>
				<li>写真やYouTube リンクをアップロード / 入力</li>
				<li>撮影日時やメモを入力して送信</li>
			</ol>
		</details>
		<details>
			<summary>画像アップロードはどの拡張子に対応していますか？</summary>
			<ul>
				<li>PNG</li>
				<li>JPEG</li>
				<li>WEBP</li>
				<li>AVIF</li>
				<li>GIF</li>
			</ul>
			<p>なお、アップロードした画像は<strong>AVIF</strong>に変換されます。<br>
			また、アップロードする画像は<strong><span class="text-orange">ご自身で撮ったもの</span></strong>のみアップロードしてください。Google ストリートビューや他サイトなどから持ってきたものは<span class="text-red">禁止</span>です。<br>
			違反する画像や著作権を侵害する画像は、予告なく削除される場合があります。</p>
			<small>※ 著作権侵害によるお問い合わせがあった場合、アップロードした本人の責任となります。</small>
		</details>
		<details>
			<summary>予備調査の編集方法</summary>
			<ol>
				<li>「予備調査」メニューをクリック</li>
				<li>検索またはマップから放送局を選択 or 「新規作成」ボタンをクリック</li>
				<li>情報を入力・修正して登録</li>
			</ol>
		</details>
		<details>
			<summary>統合や廃止になった場合どうすればいいですか？</summary>
			<p>「廃止」や「統合」にチェックをつけてください。<br>
			また、統合された場合はその統合先も入力する必要があります。</p>
		</details>
		<details>
			<summary>標識の世代が分からないときは？</summary>
			<p>世代項目を「非分類 / 不明」にしてください。<br>
			適当に世代つけるのはおやめください。</p>
		</details>
		<details>
			<summary>管理管制が分からないときは？</summary>
			<p>管理管制項目を「不明」にしてください。</p>
		</details>
		<details>
			<summary>上り線 または 下り線がない場合は？</summary>
			<p>上り線 または 下り線のピンを刺さないで登録してください。<br>また、上り線 または 下り線が廃止された場合もピンを削除して登録してください。</p>
		</details>
		<details>
			<summary>最低限の基本情報だけ入力することはできますか？</summary>
			<p>はい、できます。局名・管理会社・道路名・都道府県を入力し登録することで、「仮データ」扱いとなります。</p>
		</details>
		<details>
			<summary>放送開始日がどうしてもわからない</summary>
			<p>編集メモに「開始日がわからない」などの記載をしていただくようお願いします。一応「仮データ」扱いにはなりません。</p>
		</details>
		<details>
			<summary>「役に立った」をつけても意味はないですか？</summary>
			<p>いいえ、意味はあります。例えば、「役に立った」ランキングなどに利用されることがあります。</p>
		</details>
		<details>
			<summary>ポイントは何に利用できますか？</summary>
			<p>ポイントをためると、以下のようなことができます。</p>
			<ul>
				<li><strong>情報提供者 (50～)</strong>: 今のところ印だけです。</li>
				<li><strong>データ検査者* (250～)</strong>: データに誤りがないか確認し、お知らせに報告することができる。</li>
				<li><strong>モデレーター* (500～)</strong>: ユーザー操作や様々なお知らせを報告することができる。</li>
			</ul>
			<p>
				※ *は、一度申請をする必要があります。ヘッダーにある「お問い合わせ」からお願いします。
				<!-- よくわからないまま作ったんで... -->
			</p>
		</details>
		<details>
			<summary>ポイントの利用明細は削除できますか？</summary>
			<p>いいえ、できません。<br>
			管理者側が1ヶ月経ったものを削除します。ご了承ください。</p>
		</details>
		<details>
			<summary>放送マップで検索できることは？</summary>
			<ul>
				<li>局名</li>
				<li>路線</li>
				<li>都道府県</li>
				<li>管理管制</li>
				<li>緯度経度</li>
				<li>放送開始日・終了日</li>
				<li>状態</li>
				<li>データ状態</li>
				<li>ID</li>
			</ul>
		</details>
		<details>
			<summary>荒らされている場合は？</summary>
			<p>「お問い合わせ」をするか、「問題を報告」ボタンにてお願いします。<br>
			データ検査者・モデレーター・管理者の人たちに届きます。<br>
			荒らす行為は<strong class="text-red">許されない</strong>ことです。もし見かけたり、おかしいなと思った場合は<strong>通報・連絡</strong>をお願いいたします。</p>
		</details>
		<details id="password-lock">
			<summary>パスワードロックされた場合は？</summary>
			<p>パスワードを連続で間違えると、一時的にログインがロックされます。ロック時間は以下の通りで、時間の経過とともに自動的に解除されます。</p>
			<table>
				<thead>
					<tr>
						<th>ログイン失敗回数</th>
						<th>ロック時間</th>
						<th>上限48h適用後</th>
					</tr>
				</thead>
				<tbody>
					<tr><td>1〜4回目</td><td colspan="2">ロックなし</td></tr>
					<tr><td>5回目</td><td colspan="2">即解除（初回ロック）</td></tr>
					<tr><td>6回目</td><td>60秒</td><td>1分</td></tr>
					<tr><td>7回目</td><td>120秒</td><td>2分</td></tr>
					<tr><td>8回目</td><td>240秒</td><td>4分</td></tr>
					<tr><td>9回目</td><td>480秒</td><td>8分</td></tr>
					<tr><td>10回目</td><td>960秒</td><td>16分</td></tr>
					<tr><td>11回目</td><td>1920秒</td><td>32分</td></tr>
					<tr><td>12回目</td><td>3840秒</td><td>1時間</td></tr>
					<tr><td>13回目</td><td>7680秒</td><td>2.1時間</td></tr>
					<tr><td>14回目</td><td>15360秒</td><td>4.3時間</td></tr>
					<tr><td>15回目</td><td>30720秒</td><td>8.5時間</td></tr>
					<tr><td>16回目</td><td>61440秒</td><td>17.1時間</td></tr>
					<tr><td>17回目以降</td><td>—</td><td>2日（上限）</td></tr>
				</tbody>
			</table>
		</details>
		<details>
			<summary>サイト制作にAIを使用しましたか？</summary>
			<p>はい、一部に<strong>AI</strong>を使用しました。<br><br>ヘッダーにある画像、Aboutの内容などはAIを一切使用していません。</p>
			<h3>使用AIの履歴</h3>
			<table>
				<thead>
					<tr>
					<th>バージョン</th>
					<th>モデル</th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td>テスト段階</td>
						<td>Claude Sonnet 4.6, DeepSeek V4 Pro Preview</td>
					</tr>
					<tr>
						<td>1.0～1.6</td>
						<td>DeepSeek V4 Pro Preview</td>
					</tr>
					<tr>
						<td>1.7</td>
						<td>Qwen 3.8 Max</td>
					</tr>
					<tr>
						<td>1.8～1.9</td>
						<td>DeepSeek V4 Flash 0731</td>
					</tr>
					<tr>
						<td>1.10～</td>
						<td>DeepSeek V4 Flash Vision Exp</td>
					</tr>
				</tbody>
			</table>
		</details>
		<hr>
		<details>
			<summary>クレジット</summary>
			<div class="credit-user">
				<img src="{$base}/data/img/yu-.avif" width="125" class="radius-50">
				<p><span class="user">𛃤ー / yu-</span><br>計画 / 制作者 / 画像</p>
			</div>
		</details>
		<!-- <details>
			<summary></summary>
			<p></p>
		</details> -->
		HTML];
	}
}