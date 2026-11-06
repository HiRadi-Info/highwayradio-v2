<?php
declare(strict_types=1);

namespace App\Support;

/**
 * 右カラムの稼働状況パネル。
 * V1 src/function.php の statusPanelHtml() をそのまま移植した信頼済み HTML。
 * 数値はフェーズ2で /api/status 相当を実装するまで "---" のまま。
 */
final class StatusPanel
{
	public static function html(): string
	{
		return <<<'HTML'
				<h2>稼働状況</h2>
				<small>推定値です。実際とずれている可能性があります。</small>
				<div class="status-grid">
					<span>全局数</span>
					<strong class="status-all">---</strong>
					<span>調査済み局数</span>
					<strong class="status-check">---</strong>
					<span>現地調査数</span>
					<strong class="status-survey">---</strong>
					<span>登録画像</span>
					<strong class="status-img">---</strong>
					<span>登録音声</span>
					<strong class="status-audio">---</strong>
				</div>
				<h2>現地調査更新</h2>
				<div class="survey-latest"></div>
				<h2>予備調査更新</h2>
				<div class="check-latest"></div>
				<h2>コメント更新</h2>
				<div class="comment-latest"></div>
			HTML;
	}
}
