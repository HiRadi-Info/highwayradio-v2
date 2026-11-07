<?php
declare(strict_types = 1);
namespace Router\Account\Notice;

class Admin {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo();
		if($user["role"] < 2) {
			\header("Location: {$base}/account");
			exit;
		}
		$pdo = \DB::getInstance("highwayradio_notice");
		$mode = $params[0] ?? null;
		switch($mode) {
			case "add":
			case "edit": {
				$isEdit = ($mode === "edit");
				$title = $isEdit ? "お知らせ編集" : "お知らせ作成";
				$editId = $_GET["id"] ?? "";
				$notice = ["id" => "","title" => "","type" => "info","content" => "","for" => "act"];
				if($isEdit && $editId) {
					$stmt = $pdo->prepare("SELECT * FROM list WHERE id = ?");
					$stmt->execute([$editId]);
					$notice = $stmt->fetch() ?: $notice;
				}
				$typeOptions = "";
				$types = ["notice" => "お知らせ","alert" => "警告","issue" => "障害","maintenance" => "メンテナンス"];
				foreach($types as $val => $label) {
					$selected = ($notice["type"] === $val) ? "selected" : "";
					$typeOptions .= "<option value=\"{$val}\" {$selected}>{$label}</option>";
				}
				$forOptions = "";
				$fors = ["act" => "アカウント向け","normal" => "一般公開","all" => "全員"];
				$noticeFor = $notice["for"] ?? "act";
				foreach($fors as $val => $label) {
					$selected = ($noticeFor === $val) ? "selected" : "";
					$forOptions .= "<option value=\"{$val}\" {$selected}>{$label}</option>";
				}
				$titleAttr = \htmlspecialchars($notice["title"] ?? "",ENT_QUOTES,"UTF-8");
				$contentVal = \htmlspecialchars($notice["content"] ?? "",ENT_QUOTES,"UTF-8");
				return ["お知らせ管理 - {$title}",false,<<<HTML
				<a href="{$base}/account/notice/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<form class="notice-form">
					<input type="hidden" name="id" value="{$notice['id']}">
					<div class="input-group">
						<label for="title">タイトル</label>
						<input type="text" class="input" id="noticeTitle" value="{$titleAttr}" required>
					</div>
					<div class="input-group">
						<label for="type">種類</label>
						<select id="noticeType">{$typeOptions}</select>
					</div>
					<div class="input-group">
						<label for="noticeFor">対象</label>
						<select id="noticeFor">{$forOptions}</select>
						<small>「アカウント向け」はログイン後のお知らせ一覧に、「一般公開」はトップページ・/notice に表示されます。</small>
					</div>
					<div class="input-group">
						<label for="content">内容</label>
						<textarea id="noticeContent" maxlength="2000">{$contentVal}</textarea>
					</div>
					<button class="btn blue" type="submit"><i class="fa-solid fa-check"></i> 保存</button>
				</form>
				HTML];
			}
			default: {
				$stmt = $pdo->prepare("SELECT id, title, type, updated_at, `for` FROM list ORDER BY updated_at DESC LIMIT 50");
				$stmt->execute();
				$notices = $stmt->fetchAll();
				$rowsHtml = "";
				foreach($notices as $n) {
					$typeLabel = ["notice" => "お知らせ","alert" => "警告","issue" => "障害","maintenance" => "メンテナンス"][$n["type"]] ?? "📢";
					$forLabel = match($n["for"] ?? "act") {
						"normal" => '<span class="badge status-0">一般公開</span>',
						"all" => '<span class="badge status-3">全員</span>',
						default => '<span class="badge data--1">アカウント</span>',
					};
					$date = \date("Y/m/d H:i",\strtotime($n["updated_at"]));
					$titleTd = \htmlspecialchars($n["title"] ?? "",ENT_QUOTES,"UTF-8");
					$titleAttr = \htmlspecialchars($n["title"] ?? "",ENT_QUOTES,"UTF-8");
					$rowsHtml .= <<<HTML
					<tr>
						<td>{$typeLabel}</td>
						<td>{$forLabel}</td>
						<td>{$titleTd}</td>
						<td>{$date}</td>
						<td>
							<a href="{$base}/account/notice/admin/edit?id={$n['id']}" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
							<button class="btn small red" data-btn="delete-notice" data-id="{$n['id']}" data-title="{$titleAttr}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				return ["お知らせ管理",false,<<<HTML
				<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<a href="{$base}/account/notice/admin/add" class="btn blue"><i class="fa-solid fa-plus"></i> 新規作成</a>
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>種類</th>
								<th>対象</th>
								<th>タイトル</th>
								<th>更新日</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				HTML];
			}
		}
	}
}