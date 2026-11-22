<?php
declare(strict_types=1);

/**
 * お問い合わせ（V1 src/router/Contact.php のフォーム UI を移植）
 * 送信処理はフェーズ2。ここではフォームの見た目のみ提供する。
 *
 * @var string $base
 */
?>
			<p>このサイトの管理者へ問い合わせができます。以下のフォームに事項を入力してください。</p>
			<form class="contact-form">
				<div class="input-group">
					<label for="name">名前</label>
					<input type="text" class="input" id="name" autocomplete="name" required>
				</div>
				<div class="input-group">
					<label for="email">メールアドレス</label>
					<input type="email" class="input" id="email" autocomplete="email" required>
				</div>
				<div class="input-group">
					<label for="type">種類</label>
					<select id="type" required>
						<button type="button"><selectedcontent></selectedcontent></button>
						<option selected disabled value="">以下の項目から選択...</option>
						<option><?= ti_icon('news') ?> 情報提供</option>
						<option><?= ti_icon('alert-triangle') ?> 誤り報告</option>
						<option><?= ti_icon('question-mark') ?> 質問</option>
						<option><?= ti_icon('circle-plus') ?> 機能追加</option>
						<option><?= ti_icon('bug') ?> 問題・バグ</option>
						<option><?= ti_icon('copyright') ?> 著作権・転載など</option>
						<option><?= ti_icon('dots') ?> その他</option>
					</select>
				</div>
				<div class="input-group">
					<label for="title">件名</label>
					<input type="text" class="input" id="title" required>
				</div>
				<div class="input-group">
					<label for="content">本文</label>
					<textarea id="content" required></textarea>
				</div>
				<button class="send" type="button">送信</button>
			</form>
