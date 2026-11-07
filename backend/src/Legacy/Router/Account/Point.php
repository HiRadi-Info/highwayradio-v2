<?php
declare(strict_types = 1);
namespace Router\Account;

class Point {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$userId = $_SESSION["act"];
		$pdo = \DB::getInstance("highwayradio_act");
		$stmt = $pdo->prepare("SELECT type, amount, point, created_at
			FROM point
			WHERE user = ?
			AND created_at > NOW() - INTERVAL 1 MONTH
			ORDER BY created_at DESC, point DESC
		");
		$stmt->execute([$userId]);
		$logs = $stmt->fetchAll();
		$stmt = $pdo->prepare("SELECT point FROM users WHERE id = ?");
		$stmt->execute([$userId]);
		$currentPoint = $stmt->fetchColumn();
		$typeLabels = [
			"register" => "初回登録",
			"check_1" => "予備調査 新規作成",
			"check_2" => "予備調査 編集",
			"survey_1" => "現地調査 新規作成",
			"survey_2" => "現地調査 編集",
			"data_issue" => "問題報告",
			"login" => "ログインボーナス",
		];
		$rowsHtml = "";
		foreach($logs as $log) {
			$typeLabel = $typeLabels[$log["type"]] ?? $log["type"];
			$amount = $log["amount"] > 0 ? "+{$log["amount"]}" : $log["amount"];
			$date = \date("Y/m/d H:i",\strtotime($log["created_at"]));
			$rowsHtml .= <<<HTML
			<tr>
				<td>{$date}</td>
				<td>{$typeLabel}</td>
				<td class="text-right"><strong>{$amount}</strong></td>
				<td class="text-right">{$log["point"]}</td>
			</tr>
			HTML;
		}
		if(empty($logs)) {
			$rowsHtml = <<<HTML
			<tr><td colspan="4">最近のポイント履歴はありません。</td></tr>
			HTML;
		}
		return ["アカウント - ポイント管理",false,<<<HTML
		<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
		<hr>
		<p>現在のポイント: <strong>{$currentPoint}</strong></p>
		<h2>履歴（直近1ヶ月）</h2>
		<button data-btn="print-points" class="btn dark">発行して印刷</button>
		<div class="table-container">
			<table>
				<thead>
					<tr>
						<th>日時</th>
						<th>種類</th>
						<th>増減</th>
						<th>残高</th>
					</tr>
				</thead>
				<tbody>
					{$rowsHtml}
				</tbody>
			</table>
		</div>
		<h2>ポイントの貯め方</h2>
		<ul>
			<li>予備調査の新規作成: +5pt</li>
			<li>予備調査の編集: +3pt</li>
			<li>現地調査の新規作成: +6pt</li>
			<li>現地調査の編集: +4pt</li>
			<li>データの問題報告: +3pt</li>
		</ul>
		HTML];
	}
}