<?php
declare(strict_types=1);
/**
 * V1 src/router/App/Windows.php の本文を移行。
 *
 * @var string $base
 */
?>
		<div class="alert2 info">
			<i class="fa-solid fa-circle-info"></i>
			ハイウェイラジオ 情報まとめを、Windows のデスクトップアプリとしてお使いいただけます。
		</div>
		<h2>できること</h2>
		<div class="tile-container">
			<div class="tile">
				<h3><i class="fa-solid fa-keyboard"></i> グローバルホットキー</h3>
				<p><code>Ctrl + Shift + H</code> で、どのアプリを使っていても瞬時に呼び出せます。</p>
			</div>
			<div class="tile">
				<h3><i class="fa-solid fa-window-restore"></i> タスクトレイ常駐</h3>
				<p>×ボタンで閉じてもタスクトレイに常駐。必要なときだけサッと開けます。</p>
			</div>
			<div class="tile">
				<h3><i class="fa-solid fa-power-off"></i> Windows 起動時に自動起動</h3>
				<p>サイトの「設定」から ON にすると、サインイン時に自動で起動します。</p>
			</div>
			<div class="tile">
				<h3><i class="fa-solid fa-arrows-rotate"></i> アプリ内で更新</h3>
				<p>新しいバージョンが出たら、アプリ内から自動でダウンロード・置き換えできます。</p>
			</div>
			<div class="tile">
				<h3><i class="fa-solid fa-moon"></i> ダークモード対応</h3>
				<p>Windows の設定に合わせて、自動的にライト/ダークが切り替わります。</p>
			</div>
		</div>
		<h2>動作環境</h2>
		<table>
			<tbody>
				<tr><th>OS</th><td>Windows 10 (バージョン 1803 以降) / Windows 11</td></tr>
				<tr><th>その他</th><td>Microsoft Edge WebView2 Runtime<br><small>※ Windows 11 および更新済みの Windows 10 には標準搭載されています</small></td></tr>
			</tbody>
		</table>
		<h2>ダウンロード</h2>
		<p>
			<a href="<?= e($download_url) ?>" class="btn large" target="_blank" rel="noopener">
				<i class="fa-brands fa-windows"></i> <?= e($version) ?> をダウンロード
			</a>
		</p>
		<small>
			※ ダウンロード後、任意のフォルダに解凍して <code>1620kHz-Windows-App.exe</code> を実行してください。<br>
			※ 初回起動時に SmartScreen の警告が出る場合があります。「詳細情報」→「実行」で起動できます。
		</small>
		<h2>使い方</h2>
		<details>
			<summary>基本的な操作</summary>
			<div>
				<table>
					<thead>
						<tr><th>操作</th><th>動作</th></tr>
					</thead>
					<tbody>
						<tr><td><code>Ctrl + Shift + H</code></td><td>どこからでもアプリを最前面に呼び出し</td></tr>
						<tr><td><code>Alt + ←</code></td><td>前のページへ戻る</td></tr>
						<tr><td><code>Alt + →</code></td><td>次のページへ進む</td></tr>
						<tr><td><code>F5</code></td><td>再読み込み</td></tr>
						<tr><td>×ボタン</td><td>タスクトレイに格納（プロセスは終了しません）</td></tr>
					</tbody>
				</table>
				<p>
					完全に終了するには、タスクトレイのアイコンを右クリック → 「終了」を選んでください。
				</p>
			</div>
		</details>
		<details>
			<summary>アンインストール方法</summary>
			<div>
				<ol>
					<li>タスクトレイのアイコンを右クリック → 「終了」</li>
					<li>解凍したフォルダを削除</li>
					<li>以下のフォルダを削除（ユーザーデータ）
						<pre>%LOCALAPPDATA%\\1620kHz_Windows_App</pre>
					</li>
					<li>「設定」で自動起動を ON にしていた場合は、レジストリの登録も削除
						<pre>HKEY_CURRENT_USER\\Software\\Microsoft\\Windows\\CurrentVersion\\Run
						（値の名前: 1620kHz-Windows-App）</pre>
					</li>
				</ol>
			</div>
		</details>
		<details>
			<summary>Q&amp;A</summary>
			<div>
				<p>
					<strong>Q. 起動しない / 真っ白な画面になる</strong><br>
					A. Microsoft Edge WebView2 Runtime がインストールされているかご確認ください。
					通常は Windows 11 および更新済みの Windows 10 に標準搭載されていますが、
					古い環境では別途インストールが必要です。
					アプリ起動時に案内が表示された場合は、そちらからダウンロードページを開けます。
				</p>
				<p>
					<strong>Q. ショートカットキーが効かない</strong><br>
					A. 他のアプリと競合している可能性があります。サイトの「設定」→「ショートカットキー」から
					有効化し、それでも効かない場合は他アプリのホットキー設定をご確認ください。
				</p>
				<p>
					<strong>Q. セキュリティソフトに警告される</strong><br>
					A. コード署名を行っていないため、稀に誤検知される場合があります。
					本アプリは GitHub の公開リポジトリでソースコードを公開しています。
					<a href="https://github.com/sagashi0120/1620kHz_Windows_App" target="_blank" rel="noopener noreferrer">リポジトリはこちら</a>
				</p>
				<p>
					<strong>Q. ショートカットキーや自動起動の設定が元に戻ってしまう</strong><br>
					A. アプリ 0.4.0 以降では設定が保存され、次回起動時にも引き継がれます。
					それ以前のバージョンでは再起動すると設定が失われます。アプリ内の更新から最新版へ更新してください。
				</p>
			</div>
		</details>
		<h2>更新履歴</h2>
		<p>
			最新の更新情報は
			<a href="https://github.com/sagashi0120/1620kHz_Windows_App/releases" target="_blank" rel="noopener noreferrer">GitHub Releases</a>
			をご確認ください。
		</p>
		<hr>
		<small>
			※ 本アプリは個人が開発・運営している非公式アプリです。<br>
			※ 不具合報告・ご要望は
			<a href="https://github.com/sagashi0120/1620kHz_Windows_App/issues" target="_blank" rel="noopener noreferrer">Issues</a>
			または<a href="<?= e($base) ?>/contact">お問い合わせ</a>よりお願いいたします。
		</small>
