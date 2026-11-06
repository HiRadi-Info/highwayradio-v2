<?php
declare(strict_types=1);
/**
 * V1 src/router/ConfigSite.php の本文を移行。
 *
 * @var string $base
 */
?>
			<div style="max-width: 900px; margin: 0 auto;">
				<h2>構成図</h2>
				<img src="/data/img/config-site.svg" width="100%" data-img="click-large" data-desc="画像1">
				<div class="tile">
					<h3><i class="fa-solid fa-upload"></i> アップロード</h3>
					<p>
						ブラウザからファイルを選択すると、通信はHTTPS / TLS 1.3で暗号化された状態でシンフリーサーバーに送信され、内部通信で自宅サーバーに送信されます。<br>
						この暗号化により、第三者が内容を傍受することはできません。
					</p>
				</div>
				<div class="tile">
					<h3><i class="fa-solid fa-file-circle-check"></i> ファイル検証</h3>
					<p>
						送られてきたファイルは、自宅サーバーにて内容を確認し安全性を検証しています。もし、拡張子に対し中身が違った場合はそのファイルは拒否されます。
					</p>
				</div>
				<div class="tile">
					<h3><i class="fa-solid fa-database"></i> データベース</h3>
					<p>
						局の情報、地図データ、現地調査のメモなどをデータベースに保存します。<br>
						データベースにはファイルを保存しません。
					</p>
				</div>
				<div class="tile">
					<h3><i class="fa-solid fa-shield-halved"></i> ファイル保管</h3>
					<p>
						ファイルは自宅サーバーのSSDに保存します。画像はAVIF形式で保存しているため、容量や転送データも小さく抑えられます。<br>
						※ 音声ファイルの最適化はまだありません。今後追加する予定です。
					</p>
				</div>
				<h2>ご質問・不安について</h2>
				<details>
					<summary>アップロードされたファイルはどこに保存されますか？</summary>
					<p>運営者が管理している自宅サーバーにて保存されています。AWS、GCP、その他外部クラウドには保存されていません。</p>
				</details>
				<details>
					<summary>投稿した現地調査の画像・音声は使用されることはありますか？</summary>
					<p>あなたが投稿した現地調査に対し、運営者がある用途で使用するなどの連絡がない限り、使用されることはありません。</p>
				</details>
				<details>
					<summary>自宅サーバーとのことですが、セキュリティ対策はどのように行っていますか？</summary>
					<p>自宅サーバーはCloudflare + Raspberry Piで運営を行っています。CloudflareでDDoS攻撃、Precursor、ウェブ資産検出、スキーマ検証をONにし、Raspberry PiでFail2banを行っています。</p>
				</details>
				<details>
					<summary>自宅サーバーということは、停電やネットワーク障害でサービスが停止する可能性がありますか？</summary>
					<p>はい、当サーバーではUPSを導入していないため、停電や障害によりアップロードができなくなる可能性があります。ただし、障害率に関してはシンフリーサーバーのほうが圧倒的に高く、XServer運営ですので自分で管理などは行えません。ステータスページやDiscordのbotチャンネルなどで確認をお願いします。</p>
				</details>
				<details>
					<summary>データのバックアップは取っていますか？障害時の復旧はどうなりますか？</summary>
					<p>月2回にデータのバックアップを行っています。障害時、一時的なアクセス不可ならバックアップは必要ありませんが、データが消失してしまうほどの場合、事前にとっておいたバックアップデータを使用し復旧を行います。</p>
				</details>
				<details>
					<summary>データを削除したい場合、完全に削除されますか？</summary>
					<p>はい、削除されます。バックアップにも残すことはありません。もし、誤って削除してしまった場合は、ヘッダーにある〈お問い合わせ〉からご連絡をお願いします。</p>
				</details>
				<details>
					<summary>予備調査・現地調査はどこに保存されますか？</summary>
					<ul>
						<li><strong>予備調査</strong>：シンフリーサーバーのDB</li>
						<li><strong>現地調査</strong>：〃</li>
						<li><strong>画像・音声</strong>：自宅サーバーのSSD</li>
					</ul>
				</details>
				<h2>データの保存先・通信先一覧</h2>
				<small>※：運営者が使用する旨を連絡しない限りなし</small>
				<div class="table-container">
					<table>
						<thead>
							<th>種類</th>
							<th>保存先</th>
							<th>通信先</th>
						</thead>
						<tbody>
							<tr>
								<th>アップロードファイル（画像・音声）</th>
								<th class="text-cyan">自宅サーバー（Raspberry Pi）</th>
								<td>※</td>
							</tr>
							<tr>
								<th>予備調査</th>
								<th class="text-cyan">シンフリーサーバー DB</th>
								<td>なし</td>
							</tr>
							<tr>
								<th>現地調査（メモ・YouTubeリンク）</th>
								<th class="text-cyan">シンフリーサーバー DB</th>
								<td>なし</td>
							</tr>
							<tr>
								<th>アカウント情報</th>
								<th class="text-cyan">シンフリーサーバー DB（Argon2idでハッシュ化）</th>
								<td>なし</td>
							</tr>
							<tr>
								<th>2要素認証</th>
								<th class="text-cyan">シンフリーサーバー DB（シークレットキーのみ）</th>
								<td>なし</td>
							</tr>
							<tr>
								<th>パスキー認証</th>
								<th class="text-cyan">シンフリーサーバー DB（公開鍵、資格情報IDのみ）</th>
								<td>なし</td>
							</tr>
							<tr>
								<th>アクセス解析</th>
								<th class="text-cyan">―</th>
								<td>―</td>
							</tr>
							<tr>
								<th>広告配信</th>
								<th class="text-cyan">―</th>
								<td>―</td>
							</tr>
						</tbody>
					</table>
				</div>
				<h2>その他</h2>
				<p>それ以外に関する情報は、ヘッダーにある〈お問い合わせ〉からご連絡お願いします。</p>
			</div>
