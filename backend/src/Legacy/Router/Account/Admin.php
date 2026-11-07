<?php
declare(strict_types = 1);
namespace Router\Account;

class Admin {
	public static function handle(string $base,...$params): array {
		\accountCheckForRedirect();
		$user = \accountInfo();
		if($user["role"] < 3) {
			\header("Location: {$base}/account");
			exit;
		}

		$mode = \implode("/",$params);
		switch($mode) {
			case "users": {
				$pdo = \DB::getInstance("highwayradio_act");

				$search = $_GET["search"] ?? "";
				$searchEsc = \htmlspecialchars($search,ENT_QUOTES,"UTF-8");
				$sort = $_GET["sort"] ?? "id";
				$order = $_GET["order"] ?? "ASC";
				$page = \max(1,(int)($_GET["page"] ?? 1));
				$perPage = 30;
				$allowedSort = [
					"id",
					"user_id",
					"name",
					"point",
					"role",
					"status",
					"last_login"
				];
				if(!\in_array($sort,$allowedSort)) $sort = "id";

				$order = ($order === "DESC") ? "DESC" : "ASC";
				$countSql = "SELECT COUNT(*) FROM users";
				$countParams = [];
				if($search) {
					$countSql .= " WHERE name LIKE ? OR user_id LIKE ? OR email LIKE ?";
					$countParams = ["%{$search}%","%{$search}%","%{$search}%"];
				}
				$stmt = $pdo->prepare($countSql);
				$stmt->execute($countParams);
				$total = $stmt->fetchColumn();

				$totalPages = \max(1,\ceil($total / $perPage));
				$page = \min($page,$totalPages);
				$offset = ($page - 1) * $perPage;
				$sql = "SELECT id, user_id, name, email, point, role, status, last_login FROM users";
				$params = [];
				if($search) {
					$sql .= " WHERE name LIKE ? OR user_id LIKE ? OR email LIKE ?";
					$params = ["%{$search}%","%{$search}%","%{$search}%"];
				}

				$sql .= " ORDER BY {$sort} {$order} LIMIT {$perPage} OFFSET {$offset}";
				$stmt = $pdo->prepare($sql);
				$stmt->execute($params);
				$users = $stmt->fetchAll();

				$paginationHtml = "<div class=\"pagination\">";
				$queryString = "sort={$sort}&order={$order}".($search ? "&search=".\urlencode($search) : "");
				if($page > 1) {
					$paginationHtml .= "<a href='?{$queryString}&page=".($page - 1)."' class='btn small'><i class='fa-solid fa-chevron-left'></i> 前へ</a>";
				}
				$paginationHtml .= "<span>{$page} / {$totalPages} ページ（全 {$total} 件）</span>";
				if($page < $totalPages) {
					$paginationHtml .= "<a href='?{$queryString}&page=".($page + 1)."' class='btn small'>次へ <i class='fa-solid fa-chevron-right'></i></a>";
				}
				$paginationHtml .= "</div>";
				$rowsHtml = "";

				foreach($users as $u) {
					$statusLabel = match((int)$u["status"]) {
						-3 => "<span class=\"badge user--3\">退会</span>",
						-2 => "<span class=\"badge user--2\">BAN</span>",
						-1 => "<span class=\"badge user--1\">警告</span>",
						0 => "<span class=\"badge user-0\">運用中</span>",
						1 => "<span class=\"badge user-1\">未認証</span>",
						-4 => "<span class=\"badge user--4\">一時停止</span>",
						default => "<span class=\"badge\">{$u["status"]}</span>"
					};

					$role = \accountRole((int)$u["role"]);
					$lastLogin = $u["last_login"] ? \date("Y/m/d H:i",\strtotime($u["last_login"])) : "—";
					$createdAt = \uuidToDateTime($u["id"]);
					$uidEsc = \htmlspecialchars($u["user_id"] ?? "",ENT_QUOTES,"UTF-8");
					$unameEsc = \htmlspecialchars($u["name"] ?? "",ENT_QUOTES,"UTF-8");
					$uemailEsc = \htmlspecialchars($u["email"] ?? "",ENT_QUOTES,"UTF-8");

					$rowsHtml .= <<<HTML
					<tr>
						<td data-click-alert="{$u['id']}">[表示]</td>
						<td>{$uidEsc}</td>
						<td><a href="{$base}/user/{$uidEsc}">{$unameEsc}</a></td>
						<td>{$uemailEsc}</td>
						<td>{$u["point"]}</td>
						<td><i class="fa-solid {$role[1]}"></i> {$role[0]}</td>
						<td>{$statusLabel}</td>
						<td>{$lastLogin}</td>
						<td>{$createdAt}</td>
						<td>
							<a href="{$base}/account/admin/users/edit?id={$u['id']}" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
						</td>
					</tr>
					HTML;
				}

				return ["管理パネル - ユーザー管理",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<form class="search-form" method="GET">
					<input type="hidden" name="sort" value="{$sort}">
					<input type="hidden" name="order" value="{$order}">
					<input type="text" name="search" class="input" placeholder="名前・ID・メールで検索..." value="{$searchEsc}">
					<button class="btn blue"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
				</form>
				{$paginationHtml}
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>ID</th>
								<th>ユーザーID</th>
								<th>名前</th>
								<th>メール</th>
								<th>ポイント</th>
								<th>役職</th>
								<th>状態</th>
								<th>最終ログイン</th>
								<th>作成日</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				{$paginationHtml}
				HTML];
			}
			case "users/edit": {
				$editId = $_GET["id"] ?? "";
				if(empty($editId)) {
					return ["管理パネル - ユーザー編集",false,<<<HTML
					<div class="alert2 error">ユーザーIDが指定されていません。</div>
					HTML];
				}
				if($user["id"] === $editId) {
					return ["管理パネル - ユーザー編集",false,<<<HTML
					<div class="alert2 error">自分自身のアカウントは編集することができません。</div>
					HTML];
				}

				$pdo = \DB::getInstance("highwayradio_act");
				$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
				$stmt->execute([$editId]);
				$editUser = $stmt->fetch();
				if(!$editUser) {
					return ["管理パネル - ユーザー編集",false,<<<HTML
					<div class="alert2 error">指定されたユーザーが見つかりません。</div>
					HTML];
				}
				if($editUser["role"] >= $user["role"]) {
					return ["管理パネル - ユーザー編集",false,<<<HTML
					<div class="alert2 error">自分と同等以上の権限を持つユーザーは編集できません。</div>
					HTML];
				}

				$statusOptions = "";
				$statuses = [
					-2 => "BAN",
					-1 => "警告",
					0 => "運用中",
					1 => "未認証",
					-4 => "一時停止（不審ログイン）"
				];
				foreach($statuses as $val => $label) {
					$selected = ($editUser["status"] == $val) ? "selected" : "";
					$statusOptions .= "<option value=\"{$val}\" {$selected}>{$label}</option>";
				}
				$roleOptions = "";
				$roles = [
					4 => "管理者",
					3 => "モデレーター",
					2 => "データ検査者",
					1 => "情報提供者",
					0 => "利用者"
				];
				if($user["role"] == 3) {
					unset($roles[4]);
				}
				foreach($roles as $val => $label) {
					$selected = ($editUser["role"] == $val) ? "selected" : "";
					$roleOptions .= "<option value=\"{$val}\" {$selected}>{$label}</option>";
				}

				$createdAt = \uuidToDateTime($editUser["id"]) ?? "—";
				$lastLogin = $editUser["last_login"] ? \date("Y/m/d H:i",\strtotime($editUser["last_login"])) : "—";
				$updatedAt = $editUser["updated_at"] ? \date("Y/m/d H:i",\strtotime($editUser["updated_at"])) : "—";
				$banReason = \htmlspecialchars($editUser["ban"] ?? "",ENT_QUOTES,"UTF-8");
				$banGroupStyle = ($editUser["status"] == -2) ? "block" : "none";

				$editUserIdEsc = \htmlspecialchars($editUser["user_id"] ?? "",ENT_QUOTES,"UTF-8");
				$editUserNameEsc = \htmlspecialchars($editUser["name"] ?? "",ENT_QUOTES,"UTF-8");
				$editUserEmailEsc = \htmlspecialchars($editUser["email"] ?? "",ENT_QUOTES,"UTF-8");

				return ["管理パネル - ユーザー編集",false,<<<HTML
				<a href="{$base}/account/admin/users" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div class="user-edit-info">
					<strong>ユーザーID:</strong> {$editUserIdEsc}<br>
					<strong>名前:</strong> {$editUserNameEsc}<br>
					<strong>メール:</strong> {$editUserEmailEsc}<br>
					<strong>ポイント:</strong> {$editUser["point"]}<br>
					<strong>作成日:</strong> {$createdAt}<br>
					<strong>最終ログイン:</strong> {$lastLogin}<br>
					<strong>最終更新:</strong> {$updatedAt}
				</div><br>
				<form class="admin-user-edit-form">
					<input type="hidden" name="id" value="{$editUser['id']}">
					<div class="input-group">
						<label for="role">役職</label>
						<select id="role" name="role">
							{$roleOptions}
						</select>
					</div>
					<div class="input-group">
						<label for="act-status">状態</label>
						<select id="act-status" name="status">
							{$statusOptions}
						</select>
					</div>
					<div class="input-group" id="ban-group" style="display: {$banGroupStyle}">
						<label for="ban">BAN理由</label>
						<textarea id="ban" name="ban" maxlength="500" placeholder="BANの理由を入力...">{$banReason}</textarea>
					</div>
					<div class="input-group">
						<label for="point_adj">ポイント調整（±）</label>
						<input type="number" class="input" id="point_adj" name="point_adj" value="0" placeholder="例: 100 または -50">
					</div>
					<button class="btn blue" type="submit"><i class="fa-solid fa-check"></i> 保存</button>
				</form>
				HTML];
			}
			case "check": {
				$pdo = \DB::getInstance("highwayradio_map");

				$search = $_GET["search"] ?? "";
				$searchEsc = \htmlspecialchars($search,ENT_QUOTES,"UTF-8");
				$sort = $_GET["sort"] ?? "id";
				$order = $_GET["order"] ?? "ASC";
				$statusFilter = $_GET["status"] ?? "";
				$page = \max(1,(int)($_GET["page"] ?? 1));
				$perPage = 30;
				$allowedSort = ["id","name","road_name","pref","status","data_status","updated_at"];
				if(!\in_array($sort,$allowedSort)) $sort = "id";

				$order = ($order === "DESC") ? "DESC" : "ASC";
				$countSql = "SELECT COUNT(*) FROM map";
				$countParams = [];
				$where = [];
				if($search) {
					$where[] = "(name LIKE ? OR road_name LIKE ? OR operator LIKE ?)";
					$countParams = ["%{$search}%","%{$search}%","%{$search}%"];
				}
				if($statusFilter !== "") {
					$where[] = "status = ?";
					$countParams[] = (int)$statusFilter;
				}
				if(!empty($where)) {
					$countSql .= " WHERE ".\implode(" AND ",$where);
				}

				$stmt = $pdo->prepare($countSql);
				$stmt->execute($countParams);
				$total = $stmt->fetchColumn();

				$totalPages = \max(1,\ceil($total / $perPage));
				$page = \min($page,$totalPages);
				$offset = ($page - 1) * $perPage;
				$sql = "SELECT id, name, operator, road_code, road_name, pref, status, data_status, updated_at FROM map";
				if(!empty($where)) {
					$sql .= " WHERE ".\implode(" AND ",$where);
				}
				$sql .= " ORDER BY {$sort} {$order} LIMIT {$perPage} OFFSET {$offset}";
				$stmt = $pdo->prepare($sql);
				$stmt->execute($countParams);
				$stations = $stmt->fetchAll();

				$paginationHtml = "<div class=\"pagination\">";
				$queryString = "sort={$sort}&order={$order}".($search ? "&search=".\urlencode($search) : "").($statusFilter !== "" ? "&status={$statusFilter}" : "");
				if($page > 1) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page - 1)."\" class=\"btn small\"><i class=\"fa-solid fa-chevron-left\"></i> 前へ</a>";
				}
				$paginationHtml .= "<span>{$page} / {$totalPages} ページ（全 {$total} 件）</span>";
				if($page < $totalPages) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page + 1)."\" class=\"btn small\">次へ <i class=\"fa-solid fa-chevron-right\"></i></a>";
				}
				$paginationHtml .= "</div>";
				$statusOptions = [
					"" => "すべて",
					"0" => "運用中",
					"1" => "準備中",
					"2" => "休止中",
					"-1" => "廃止",
					"3" => "統合",
					"-2" => "不明"
				];
				$statusSelect = "<select name=\"status\">";
				foreach($statusOptions as $val => $label) {
					$selected = ($statusFilter == $val) ? "selected" : "";
					$statusSelect .= "<option value=\"{$val}\" {$selected}>{$label}</option>";
				}
				$statusSelect .= "</select>";
				$rowsHtml = "";

				foreach($stations as $s) {
					$statusLabel = match((int)$s["status"]) {
						-2 => "<span class=\"badge status--2\">不明</span>",
						-1 => "<span class=\"badge status--1\">廃止</span>",
						0 => "<span class=\"badge status-0\">運用中</span>",
						1 => "<span class=\"badge status-1\">準備中</span>",
						2 => "<span class=\"badge status-2\">休止中</span>",
						3 => "<span class=\"badge status-3\">統合</span>",
						default => "<span class=\"badge\">".\htmlspecialchars((string)$s["status"],ENT_QUOTES,"UTF-8")."</span>"
					};
					$dataLabel = ((int)$s["data_status"] === -1) ? "<span class=\"badge data--1\">仮</span>" : "<span class=\"badge data-0\">本</span>";
					$updatedAt = $s["updated_at"] ? \date("Y/m/d",\strtotime($s["updated_at"])) : "—";
					$sNameEsc = \htmlspecialchars($s["name"] ?? "",ENT_QUOTES,"UTF-8");
					$sRoadEsc = \htmlspecialchars($s["road_name"] ?? "",ENT_QUOTES,"UTF-8");
					$sCodeEsc = \htmlspecialchars($s["road_code"] ?? "",ENT_QUOTES,"UTF-8");
					$sDetailId = ((string)($s["road_code"] ?? "") !== "") ? $s["road_code"]."-".\rawurlencode((string)$s["name"]) : (string)$s["id"];
					$sDetailUrl = \htmlspecialchars("{$base}/detail/{$sDetailId}",ENT_QUOTES,"UTF-8");

					$rowsHtml .= <<<HTML
					<tr>
						<td data-click-alert="{$s['id']}">[表示]</td>
						<td><a href="{$sDetailUrl}">{$sNameEsc}</a></td>
						<td><span class="auto-img"><img src="{$base}/api/web/numbering?number={$sCodeEsc}"> {$sRoadEsc}</span></td>
						<td>{$statusLabel}</td>
						<td>{$dataLabel}</td>
						<td>{$updatedAt}</td>
						<td>
							<a href="{$base}/account/check/edit?id={$s['id']}" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
							<button class="btn small red" data-check-delete="{$s['id']}" data-check-name="{$sNameEsc}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				if(empty($stations)) {
					$rowsHtml = "<tr><td colspan=\"7\">該当する放送局が見つかりません。</td></tr>";
				}

				return ["管理パネル - 放送局管理",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<form class="search-form" method="GET">
					<input type="hidden" name="sort" value="{$sort}">
					<input type="hidden" name="order" value="{$order}">
					<input type="text" name="search" class="input" placeholder="局名・道路名・管理会社で検索..." value="{$searchEsc}">
					{$statusSelect}
					<button class="btn blue"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
				</form>
				{$paginationHtml}
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>ID</th>
								<th>局名</th>
								<th>道路</th>
								<th>状態</th>
								<th>データ</th>
								<th>更新日</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				{$paginationHtml}
				HTML];
			}
			case "survey": {
				$pdo = \DB::getInstance("highwayradio_detail");
				$mapDb = \DB::getInstance("highwayradio_map");

				$search = $_GET["search"] ?? "";
				$searchEsc = \htmlspecialchars($search,ENT_QUOTES,"UTF-8");
				$sort = $_GET["sort"] ?? "date";
				$order = $_GET["order"] ?? "DESC";
				$page = \max(1,(int)($_GET["page"] ?? 1));
				$perPage = 30;
				$allowedSort = ["id","date","map","user"];
				if(!\in_array($sort,$allowedSort)) $sort = "date";

				$order = ($order === "DESC") ? "DESC" : "ASC";
				$countSql = "SELECT COUNT(*) FROM detail";
				$countParams = [];
				if($search) {
					$countSql .= " WHERE memo LIKE ?";
					$countParams = ["%{$search}%"];
				}
				$stmt = $pdo->prepare($countSql);
				$stmt->execute($countParams);
				$total = $stmt->fetchColumn();

				$totalPages = \max(1,\ceil($total / $perPage));
				$page = \min($page,$totalPages);
				$offset = ($page - 1) * $perPage;
				$sql = "SELECT id, map, user, date, img, memo FROM detail";
				$params = [];
				if($search) {
					$sql .= " WHERE memo LIKE ?";
					$params = ["%{$search}%"];
				}
				$sql .= " ORDER BY {$sort} {$order} LIMIT {$perPage} OFFSET {$offset}";
				$stmt = $pdo->prepare($sql);
				$stmt->execute($params);
				$surveys = $stmt->fetchAll();
				$mapIds = \array_unique(\array_column($surveys,"map"));
				$userIds = \array_unique(\array_column($surveys,"user"));
				$mapData = [];

				if(!empty($mapIds)) {
					$placeholders = \implode(",",\array_fill(0,\count($mapIds),"?"));
					$stmt = $mapDb->prepare("SELECT id, name, road_code FROM map WHERE id IN ($placeholders)");
					$stmt->execute(\array_values($mapIds));
					foreach($stmt->fetchAll() as $row) {
						$mapData[$row["id"]] = $row;
					}
				}

				$actDb = \DB::getInstance("highwayradio_act");
				$userData = [];
				if(!empty($userIds)) {
					$placeholders = \implode(",",\array_fill(0,\count($userIds),"?"));
					$stmt = $actDb->prepare("SELECT id, name, user_id FROM users WHERE id IN ($placeholders)");
					$stmt->execute(\array_values($userIds));
					foreach($stmt->fetchAll() as $row) {
						$userData[$row["id"]] = [
							"id" => $row["user_id"],
							"name" => $row["name"]
						];
					}
				}
				$paginationHtml = "<div class=\"pagination\">";
				$queryString = "sort={$sort}&order={$order}".($search ? "&search=".\urlencode($search) : "");
				if($page > 1) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page - 1)."\" class=\"btn small\"><i class=\"fa-solid fa-chevron-left\"></i> 前へ</a>";
				}
				$paginationHtml .= "<span>{$page} / {$totalPages} ページ（全 {$total} 件）</span>";
				if($page < $totalPages) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page + 1)."\" class=\"btn small\">次へ <i class=\"fa-solid fa-chevron-right\"></i></a>";
				}
				$paginationHtml .= "</div>";
				$rowsHtml = "";

				foreach($surveys as $s) {
					$station = $mapData[$s["map"]] ?? null;
					$stationName = \htmlspecialchars($station["name"] ?? "不明な局",ENT_QUOTES,"UTF-8");
					$sDetailId = ($station && (string)($station["road_code"] ?? "") !== "") ? $station["road_code"]."-".\rawurlencode((string)$station["name"]) : (string)$s["map"];
					$sDetailUrl = \htmlspecialchars("{$base}/detail/{$sDetailId}",ENT_QUOTES,"UTF-8");
					$userId = \htmlspecialchars($userData[$s["user"]]["id"] ?? "",ENT_QUOTES,"UTF-8");
					$userName = \htmlspecialchars($userData[$s["user"]]["name"] ?? "不明なユーザー",ENT_QUOTES,"UTF-8");
					$date = $s["date"] ? \date("Y/m/d",\strtotime($s["date"])) : "日付不明";
					$imgCount = \count(\json_decode($s["img"] ?? "[]",true) ?: []);
					$memo = \htmlspecialchars(\mb_strimwidth($s["memo"] ?? "",0,50,"…"));

					$rowsHtml .= <<<HTML
					<tr>
						<td data-click-alert="{$s['id']}">[表示]</td>
						<td><a href="{$sDetailUrl}">{$stationName}</a></td>
						<td><a href="{$base}/user/{$userId}">{$userName}</a></td>
						<td>{$date}</td>
						<td>{$imgCount}枚</td>
						<td>{$memo}</td>
						<td>
							<a href="{$base}/account/survey/edit?id={$s['id']}" class="btn small"><i class="fa-solid fa-pen"></i> 編集</a>
							<button class="btn small red" data-survey-delete="{$s['id']}" data-survey-date="{$date}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				if(empty($surveys)) {
					$rowsHtml = "<tr><td colspan=\"7\">該当する現地調査が見つかりません。</td></tr>";
				}

				return ["管理パネル - 現地調査管理",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<form class="search-form" method="GET">
					<input type="hidden" name="sort" value="{$sort}">
					<input type="hidden" name="order" value="{$order}">
					<input type="text" name="search" class="input" placeholder="メモで検索..." value="{$searchEsc}">
					<button class="btn blue"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
				</form>
				{$paginationHtml}
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>ID</th>
								<th>放送局</th>
								<th>ユーザー</th>
								<th>撮影日</th>
								<th>画像</th>
								<th>メモ</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				{$paginationHtml}
				HTML];
			}
			case "mode": {
				$maintenanceFile = \HWR_ROOT."/data/internal/.maintenance";
				$lockFile = \HWR_ROOT."/data/internal/.lock";
				$isMaintenance = \file_exists($maintenanceFile);
				$isLock = \file_exists($lockFile);
				$maintenanceLabel = $isMaintenance ? "🟢 メンテナンスモード中" : "🔴 メンテナンスモードOFF";
				$lockLabel = $isLock ? "🟢 サイトロック中" : "🔴 サイトロックOFF";
				$dataLabel1 = $isMaintenance ? "true" : "false";
				$dataLabel2 = $isLock ? "true" : "false";

				return ["管理パネル - モード切替",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div class="tile-container">
					<div class="tile">
						<h2>{$maintenanceLabel}</h2>
						<p>メンテナンス中は「現在メンテナンス中」と表示され、サイトが利用できなくなります。</p>
						<button class="btn blue" data-mode-toggle="maintenance" data-current="{$dataLabel1}">
							<i class="fa-solid fa-rotate"></i> 切替
						</button>
					</div>
					<div class="tile">
						<h2>{$lockLabel}</h2>
						<p>ロック中は「サイトロック中」と表示され、サイトが利用できなくなります。メンテナンスより強い制限です。</p>
						<button class="btn red" data-mode-toggle="lock" data-current="{$dataLabel2}">
							<i class="fa-solid fa-lock"></i> 切替
						</button>
					</div>
				</div>
				HTML];
			}
			case "comment": {
				$pdo = \DB::getInstance("highwayradio_comment");
				$mapDb = \DB::getInstance("highwayradio_map");

				$search = $_GET["search"] ?? "";
				$searchEsc = \htmlspecialchars($search,ENT_QUOTES,"UTF-8");
				$sort = $_GET["sort"] ?? "updated_at";
				$order = $_GET["order"] ?? "DESC";
				$page = \max(1,(int)($_GET["page"] ?? 1));
				$perPage = 30;
				$allowedSort = ["id","map_id","user","updated_at"];
				if(!\in_array($sort,$allowedSort)) $sort = "updated_at";

				$order = ($order === "DESC") ? "DESC" : "ASC";
				$countSql = "SELECT COUNT(*) FROM comment";
				$countParams = [];
				if($search) {
					$countSql .= " WHERE content LIKE ? OR name LIKE ?";
					$countParams = ["%{$search}%","%{$search}%"];
				}
				$stmt = $pdo->prepare($countSql);
				$stmt->execute($countParams);
				$total = $stmt->fetchColumn();

				$totalPages = \max(1,\ceil($total / $perPage));
				$page = \min($page,$totalPages);
				$offset = ($page - 1) * $perPage;
				$sql = "SELECT id, user, map_id, name, content, updated_at FROM comment";
				$params = [];
				if($search) {
					$sql .= " WHERE content LIKE ? OR name LIKE ?";
					$params = ["%{$search}%","%{$search}%"];
				}
				$sql .= " ORDER BY {$sort} {$order} LIMIT {$perPage} OFFSET {$offset}";
				$stmt = $pdo->prepare($sql);
				$stmt->execute($params);
				$comments = $stmt->fetchAll();

				$mapIds = \array_unique(\array_column($comments,"map_id"));
				$userIds = \array_unique(\array_column($comments,"user"));
				$mapData = [];
				if(!empty($mapIds)) {
					$placeholders = \implode(",",\array_fill(0,\count($mapIds),"?"));
					$stmt = $mapDb->prepare("SELECT id, name, road_code FROM map WHERE id IN ($placeholders)");
					$stmt->execute(\array_values($mapIds));
					foreach($stmt->fetchAll() as $row) {
						$mapData[$row["id"]] = $row;
					}
				}
				$actDb = \DB::getInstance("highwayradio_act");
				$userData = [];
				if(!empty($userIds)) {
					$placeholders = \implode(",",\array_fill(0,\count($userIds),"?"));
					$stmt = $actDb->prepare("SELECT id, name, user_id FROM users WHERE id IN ($placeholders)");
					$stmt->execute(\array_values($userIds));
					foreach($stmt->fetchAll() as $row) {
						$userData[$row["id"]] = [
							"id" => $row["user_id"],
							"name" => $row["name"]
						];
					}
				}
				$paginationHtml = "<div class=\"pagination\">";
				$queryString = "sort={$sort}&order={$order}".($search ? "&search=".\urlencode($search) : "");
				if($page > 1) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page - 1)."\" class=\"btn small\"><i class=\"fa-solid fa-chevron-left\"></i> 前へ</a>";
				}
				$paginationHtml .= "<span>{$page} / {$totalPages} ページ（全 {$total} 件）</span>";
				if($page < $totalPages) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page + 1)."\" class=\"btn small\">次へ <i class=\"fa-solid fa-chevron-right\"></i></a>";
				}
				$paginationHtml .= "</div>";
				$rowsHtml = "";

				foreach($comments as $c) {
					$station = $mapData[$c["map_id"]] ?? null;
					$stationName = \htmlspecialchars($station["name"] ?? "不明な局",ENT_QUOTES,"UTF-8");
					$cDetailId = ($station && (string)($station["road_code"] ?? "") !== "") ? $station["road_code"]."-".\rawurlencode((string)$station["name"]) : (string)$c["map_id"];
					$cDetailUrl = \htmlspecialchars("{$base}/detail/{$cDetailId}",ENT_QUOTES,"UTF-8");
					$userId = \htmlspecialchars($userData[$c["user"]]["id"] ?? "",ENT_QUOTES,"UTF-8");
					$userName = \htmlspecialchars($userData[$c["user"]]["name"] ?? "不明なユーザー",ENT_QUOTES,"UTF-8");
					$cName = \htmlspecialchars((string)($c["name"] ?? ""),ENT_QUOTES,"UTF-8");
					$date = $c["updated_at"] ? \date("Y/m/d H:i",\strtotime($c["updated_at"])) : "—";
					$contentPreview = \htmlspecialchars(\mb_strimwidth($c["content"] ?? "",0,50,"…"));
					$userLink = $userId ? "<a href=\"{$base}/user/{$userId}\">{$userName}</a>" : "<small>非公開ユーザー</small>";

					$rowsHtml .= <<<HTML
					<tr>
						<td data-click-alert="{$c['id']}">[表示]</td>
						<td><a href="{$cDetailUrl}">{$stationName}</a></td>
						<td>{$userLink}</td>
						<td>{$cName}</td>
						<td>{$contentPreview}</td>
						<td>{$date}</td>
						<td>
							<button class="btn small red" data-comment-delete="{$c['id']}" data-comment-name="{$cName}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				if(empty($comments)) {
					$rowsHtml = "<tr><td colspan=\"7\">該当するコメントが見つかりません。</td></tr>";
				}

				return ["管理パネル - コメント管理",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<form class="search-form" method="GET">
					<input type="hidden" name="sort" value="{$sort}">
					<input type="hidden" name="order" value="{$order}">
					<input type="text" name="search" class="input" placeholder="コメント内容・名前で検索..." value="{$searchEsc}">
					<button class="btn blue"><i class="fa-solid fa-magnifying-glass"></i> 検索</button>
				</form>
				{$paginationHtml}
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>ID</th>
								<th>放送局</th>
								<th>ユーザー</th>
								<th>コメント名</th>
								<th>内容</th>
								<th>投稿日</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				{$paginationHtml}
				HTML];
			}
			case "contact": {
				$dir = \HWR_ROOT."/data/internal/contact";
				$files = [];
				if(\is_dir($dir)) {
					$allFiles = \glob("{$dir}/*.txt");
					foreach($allFiles as $file) {
						$files[] = [
							"name" => \basename($file,".txt"),
							"time" => \filemtime($file)
						];
					}
				}

				$sort = $_GET["sort"] ?? "time";
				$order = $_GET["order"] ?? "DESC";
				$order = ($order === "ASC") ? "ASC" : "DESC";
				if($sort === "name") {
					\usort($files,function($a,$b) use($order) {
						return $order === "ASC" ? \strcasecmp($a["name"],$b["name"]) : \strcasecmp($b["name"],$a["name"]);
					});
				} else {
					\usort($files,function($a,$b) use($order) {
						return $order === "ASC" ? $a["time"] <=> $b["time"] : $b["time"] <=> $a["time"];
					});
				}

				$page = \max(1,(int)($_GET["page"] ?? 1));
				$perPage = 30;
				$total = \count($files);
				$totalPages = \max(1,\ceil($total / $perPage));
				$page = \min($page,$totalPages);
				$offset = ($page - 1) * $perPage;
				$files = \array_slice($files,$offset,$perPage);
				$paginationHtml = "<div class=\"pagination\">";
				$queryString = "sort={$sort}&order={$order}";
				if($page > 1) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page - 1)."\" class=\"btn small\"><i class=\"fa-solid fa-chevron-left\"></i> 前へ</a>";
				}
				$paginationHtml .= "<span>{$page} / {$totalPages} ページ（全 {$total} 件）</span>";
				if($page < $totalPages) {
					$paginationHtml .= "<a href=\"?{$queryString}&page=".($page + 1)."\" class=\"btn small\">次へ <i class=\"fa-solid fa-chevron-right\"></i></a>";
				}
				$paginationHtml .= "</div>";
				$rowsHtml = "";

				foreach($files as $file) {
					$safeName = \htmlspecialchars($file["name"],ENT_QUOTES,"UTF-8");
					$date = \date("Y/m/d H:i",$file["time"]);
					$encodedName = \urlencode($file["name"]);
					$content = \file_get_contents("{$dir}/{$file['name']}.txt");
					$contactDate = "—";
					$contactName = "—";
					$contactIP = "—";
					if(\preg_match("/^Date:\s*(.+)$/m",$content,$m)) {
						$contactDate = \htmlspecialchars(\trim($m[1]),ENT_QUOTES,"UTF-8");
					}
					if(\preg_match("/^Name:\s*(.+)$/m",$content,$m)) {
						$contactName = \htmlspecialchars(\trim($m[1]),ENT_QUOTES,"UTF-8");
					}
					if(\preg_match("/^IP:\s*(.+)$/m",$content,$m)) {
						$contactIP = \htmlspecialchars(\trim($m[1]),ENT_QUOTES,"UTF-8");
					}

					$rowsHtml .= <<<HTML
					<tr>
						<td><a href="{$base}/account/admin/contact/view?file={$encodedName}">{$safeName}</a></td>
						<td>{$contactName}</td>
						<td>{$contactDate}</td>
						<td>{$contactIP}</td>
						<td>{$date}</td>
						<td>
							<a href="{$base}/account/admin/contact/view?file={$encodedName}" class="btn small"><i class="fa-solid fa-eye"></i> 表示</a>
							<button class="btn small red" data-contact-delete="{$encodedName}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				if(empty($files)) {
					$rowsHtml = "<tr><td colspan=\"6\">問い合わせはまだありません。</td></tr>";
				}
				$nameArrow = ($sort === "name" && $order === "ASC") ? " ▲" : (($sort === "name") ? " ▼" : "");
				$dateArrow = ($sort === "time" && $order === "ASC") ? " ▲" : (($sort === "time") ? " ▼" : "");
				$toggleNameOrder = ($sort === "name" && $order === "ASC") ? "DESC" : "ASC";
				$toggleTimeOrder = ($sort === "time" && $order === "ASC") ? "DESC" : "ASC";

				return ["管理パネル - 問い合わせ一覧",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				{$paginationHtml}
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th><a href="?sort=name&order={$toggleNameOrder}">タイトル{$nameArrow}</a></th>
								<th>名前</th>
								<th>問い合わせ日時</th>
								<th>IP</th>
								<th><a href="?sort=time&order={$toggleTimeOrder}">保存日時{$dateArrow}</a></th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							{$rowsHtml}
						</tbody>
					</table>
				</div>
				{$paginationHtml}
				HTML];
			}
			case "contact/view": {
				$file = $_GET["file"] ?? "";
				if(empty($file)) {
					return ["管理パネル - 問い合わせ表示",false,<<<HTML
					<div class="alert2 error">ファイルが指定されていません。</div>
					HTML];
				}

				$safeFile = \basename($file);
				$path = \HWR_ROOT."/data/internal/contact/{$safeFile}.txt";
				if(!\file_exists($path)) {
					return ["管理パネル - 問い合わせ表示",false,<<<HTML
					<div class="alert2 error">指定された問い合わせが見つかりません。</div>
					HTML];
				}
				$rawContent = \file_get_contents($path);
				$content = \htmlspecialchars($rawContent,ENT_QUOTES,"UTF-8");
				$encodedFile = \urlencode($safeFile);
				$replyEmail = "";
				$replyName = "";
				$replyTitle = "";

				if(\preg_match("/^Email:\s*(.+)$/m",$rawContent,$m)) {
					$replyEmail = \trim($m[1]);
				}
				if(\preg_match("/^Name:\s*(.+)$/m",$rawContent,$m)) {
					$replyName = \trim($m[1]);
				}
				if(\preg_match("/^Title:\s*(.+)$/m",$rawContent,$m)) {
					$replyTitle = \trim($m[1]);
				}
				$replyEmailAttr = \htmlspecialchars($replyEmail,ENT_QUOTES,"UTF-8");
				$replyNameAttr = \htmlspecialchars($replyName,ENT_QUOTES,"UTF-8");
				$replyTitleAttr = \htmlspecialchars($replyTitle,ENT_QUOTES,"UTF-8");
				$adminName = $user["name"];
				$role = \accountRole($user["role"])[0];
				$replySection = "";

				if($replyEmail) {
					$replySection = <<<HTML
					<hr>
					<h3><i class="fa-solid fa-reply"></i> 返信</h3>
					<form class="contact-reply-form">
						<input type="hidden" name="file" value="{$encodedFile}">
						<div class="input-group">
							<label>送信先</label>
							<input type="text" class="input" value="{$replyNameAttr} <{$replyEmailAttr}>" readonly>
						</div>
						<div class="input-group">
							<label for="reply-subject">件名</label>
							<input type="text" id="reply-subject" name="subject" class="input" value="Re: {$replyTitleAttr}" maxlength="200">
						</div>
						<div class="input-group">
							<p>
								{$replyNameAttr} 様<br>
								送信者: {$adminName} ($role)<br><br>
								お問い合わせいただきありがとうございます。<br>
								以下、ご連絡いたします。<br><br>
								━━━━━━━━━━━━━━━━━━━━<br>
							</p>
							<textarea name="body" class="input" rows="8" placeholder="返信内容を入力..."></textarea>
							<p>
								━━━━━━━━━━━━━━━━━━━━<br><br>
								© 2026 ハイウェイラジオ 情報まとめ.
							</p>
						</div>
						<button type="submit" class="btn blue"><i class="fa-solid fa-paper-plane"></i> 送信</button>
					</form>
					HTML;
				} else {
					$replySection = <<<HTML
					<hr>
					<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> この問い合わせにはメールアドレスが含まれていないため、返信できません。</div>
					HTML;
				}

				return ["管理パネル - 問い合わせ表示",false,<<<HTML
				<a href="{$base}/account/admin/contact" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<button class="btn small red" data-contact-delete="{$encodedFile}" style="margin-left: 8px;"><i class="fa-solid fa-trash"></i> 削除</button>
				<hr>
				<h3><i class="fa-solid fa-file-lines"></i> 問い合わせ内容</h3>
				<pre>{$content}</pre>
				{$replySection}
				HTML];
			}
			case "sendReply": {
				\header("Content-Type: application/json");
				if($user["role"] < 3) {
					\echoJson(["status" => false,"code" => 403]);
					exit;
				}

				$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
				$file = $_INPUT["file"] ?? "";
				$subject = \trim($_INPUT["subject"] ?? "");
				$body = \trim($_INPUT["body"] ?? "");
				if(empty($file) || empty($subject) || empty($body)) {
					\echoJson(["status" => false,"code" => 1]);
					exit;
				}
				// JSON ボディ経由のため、urlencode された名前をデコードしてから basename する
				$safeFile = \basename(\urldecode($file));
				$path = \HWR_ROOT."/data/internal/contact/{$safeFile}.txt";
				if(!\file_exists($path)) {
					\echoJson(["status" => false,"code" => 2]);
					exit;
				}

				$rawContent = \file_get_contents($path);
				$replyEmail = "";
				$replyName = "";
				if(\preg_match("/^Email:\s*(.+)$/m",$rawContent,$m)) {
					$replyEmail = \trim($m[1]);
				}
				if(\preg_match("/^Name:\s*(.+)$/m",$rawContent,$m)) {
					$replyName = \trim($m[1]);
				}
				if(!$replyEmail || !\filter_var($replyEmail,FILTER_VALIDATE_EMAIL)) {
					\echoJson(["status" => false,"code" => 3]);
					exit;
				}

				$date = \date("Y-m-d H:i:s");
				$adminName = $user["name"];
				$role = \accountRole($user["role"])[0];
				$replyLog = <<<LOG
				\n\n[Reply]
				Date: {$date}
				By: {$adminName}
				Subject: {$subject}
				{$body}
				LOG;
				\file_put_contents($path,$replyLog,FILE_APPEND | LOCK_EX);

				$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
				try {
					$mail->isSMTP();

					$mail->Host = "smtp.gmail.com";
					$mail->SMTPAuth = true;
					$mail->Username = "sagashi0120@gmail.com";
					$mail->Password = MAIL_APP_PASSWORD;
					$mail->SMTPSecure = "tls";
					$mail->Port = 587;
					$mail->CharSet = "UTF-8";

					$mail->setFrom("sagashi0120@gmail.com","ハイウェイラジオ 情報まとめ");
					$mail->addAddress($replyEmail,$replyName);

					$mail->Subject = "【ハイウェイラジオ 情報まとめ】".$subject;
					$replyNameHtml = \htmlspecialchars($replyName,ENT_QUOTES,"UTF-8");
					$adminNameHtml = \htmlspecialchars($adminName,ENT_QUOTES,"UTF-8");
					$fullBody = <<<HTML
					{$replyNameHtml} 様
					送信者: {$adminNameHtml} ($role)
					お問い合わせいただきありがとうございます。
					以下、ご連絡いたします。

					━━━━━━━━━━━━━━━━━━━━

					{$body}

					━━━━━━━━━━━━━━━━━━━━

					© 2026 ハイウェイラジオ 情報まとめ.
					HTML;
					$mail->Body = $fullBody;
					$mail->send();
					
					\echoJson(["status" => true,"code" => 0]);
				} catch(\Throwable $e) {
					\error_log("[RouterApiAdmin] sendReply failed: {$replyEmail} - ".$mail->ErrorInfo);
					\echoJson(["status" => false,"code" => 500]);
				}
				exit;
			}
			case "deleteContact": {
				\header("Content-Type: application/json");
				$user = \accountInfo();
				if($user["role"] < 3) {
					\echoJson(["status" => false,"code" => 403]);
					exit;
				}

				$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
				$file = $_INPUT["file"] ?? "";
				if(empty($file)) {
					\echoJson(["status" => false,"code" => 1]);
					exit;
				}

				// JSON ボディ経由のため、一覧で urlencode された名前をデコードしてから basename する
				$safeFile = \basename(\urldecode($file));
				$path = \HWR_ROOT."/data/internal/contact/{$safeFile}.txt";
				if(!\file_exists($path)) {
					\echoJson(["status" => false,"code" => 2]);
					exit;
				}
				if(\unlink($path)) {
					\echoJson(["status" => true,"code" => 0]);
				} else {
					\error_log("[RouterApiAdmin] unlink failed: {$safeFile}.txt");
					\echoJson(["status" => false,"code" => 500]);
				}
				exit;
			}
			case "point": {
				$pdo = \DB::getInstance("highwayradio_act");
				$total = (int)$pdo->query("SELECT COUNT(*) FROM point")->fetchColumn();
				$cutoff = \date("Y-m-d H:i:s",\strtotime("-1 month"));
				$stmt = $pdo->prepare("SELECT COUNT(*) FROM point WHERE created_at < ?");
				$stmt->execute([$cutoff]);
				$oldCount = (int)$stmt->fetchColumn();
				$oldDate = \date("Y/m/d",\strtotime("-1 month"));

				$typeLabels = [
					"check_1" => "予備調査（作成）",
					"check_2" => "予備調査（編集）",
					"survey_1" => "現地調査（投稿）",
					"survey_2" => "現地調査（編集）",
					"data_issue" => "データ修正"
				];
				$statsHtml = "";
				$typeStats = $pdo->query("SELECT type, COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS sum_amount FROM point GROUP BY type ORDER BY cnt DESC")->fetchAll();
				if(empty($typeStats)) {
					$statsHtml = "<tr><td colspan=\"3\">ポイント履歴はまだありません。</td></tr>";
				}
				foreach($typeStats as $ts) {
					$label = $typeLabels[$ts["type"]] ?? $ts["type"];
					$statsHtml .= <<<HTML
					<tr>
						<td>{$label}</td>
						<td>{$ts["cnt"]}件</td>
						<td>{$ts["sum_amount"]}</td>
					</tr>
					HTML;
				}
				$cleanupBtn = $oldCount > 0
					? '<button class="btn red" id="point-cleanup" data-count="'.$oldCount.'"><i class="fa-solid fa-trash-can"></i> 1か月より前の履歴を削除</button>'
					: '<button class="btn red" id="point-cleanup" data-count="0" disabled><i class="fa-solid fa-trash-can"></i> 1か月より前の履歴を削除</button>';

				return ["管理パネル - ポイント履歴管理",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div class="detail-section">
					<h2><i class="fa-solid fa-coins"></i> ポイント履歴</h2>
					<p>
						全履歴: <strong>{$total}</strong> 件<br>
						{$oldDate} より前（1か月以上前）: <strong>{$oldCount}</strong> 件
					</p>
					<div class="alert2 warning"><i class="fa-solid fa-triangle-exclamation"></i> 1か月より前のポイント履歴を削除します。この操作は<strong>取り消せません</strong>。</div>
					{$cleanupBtn}
				</div>
				<div class="detail-section">
					<h2><i class="fa-solid fa-chart-simple"></i> 種類別集計</h2>
					<div class="table-container">
						<table>
							<thead>
								<tr>
									<th>種類</th>
									<th>件数</th>
									<th>合計ポイント</th>
								</tr>
							</thead>
							<tbody>
								{$statsHtml}
							</tbody>
						</table>
					</div>
				</div>
				HTML];
			}
			case "report/user": {
				$dir = \HWR_ROOT."/data/internal/report_user";
				$files = [];
				if(\is_dir($dir)) {
					$allFiles = \glob("{$dir}/*.txt") ?: [];
					\rsort($allFiles);
					foreach($allFiles as $file) {
						$content = \file_get_contents($file);
						$reportDate = "—";
						$reporter = "—";
						$target = "—";
						$reason = "—";
						$detail = "—";
						if(\preg_match("/^Date:\s*(.+)$/m",$content,$m)) $reportDate = \trim($m[1]);
						if(\preg_match("/^Reporter:\s*(.+)$/m",$content,$m)) $reporter = \trim($m[1]);
						if(\preg_match("/^Target:\s*(.+)$/m",$content,$m)) $target = \trim($m[1]);
						if(\preg_match("/^Reason:\s*(.+)$/m",$content,$m)) $reason = \trim($m[1]);
						if(\preg_match("/^Detail:\s*(.+)$/m",$content,$m)) $detail = \trim($m[1]);
						$files[] = [
							"name" => \basename($file,".txt"),
							"time" => \filemtime($file),
							"date" => $reportDate,
							"reporter" => $reporter,
							"target" => $target,
							"reason" => $reason,
							"detail" => $detail
						];
					}
				}
				$reasonLabels = [
					"spam" => "スパム・宣伝",
					"abuse" => "暴言・嫌がらせ",
					"impersonation" => "なりすまし",
					"illegal" => "違法行為",
					"other" => "その他"
				];
				$rowsHtml = "";
				foreach($files as $f) {
					$encodedName = \urlencode($f["name"]);
					$reporterLink = "<a href=\"{$base}/user/".\htmlspecialchars($f["reporter"],ENT_QUOTES,"UTF-8")."\">".\htmlspecialchars($f["reporter"],ENT_QUOTES,"UTF-8")."</a>";
					$targetLink = "<a href=\"{$base}/user/".\htmlspecialchars($f["target"],ENT_QUOTES,"UTF-8")."\">".\htmlspecialchars($f["target"],ENT_QUOTES,"UTF-8")."</a>";
					$reasonLabel = $reasonLabels[$f["reason"]] ?? \htmlspecialchars($f["reason"],ENT_QUOTES,"UTF-8");
					// 複数行の詳細は改行をスペースに潰して1行プレビューにする
					$detailPreview = \htmlspecialchars(\mb_strimwidth(\preg_replace("/\s+/"," ",$f["detail"]),0,60,"…"),ENT_QUOTES,"UTF-8");
					$rowsHtml .= <<<HTML
					<tr>
						<td>{$f["date"]}</td>
						<td>{$reporterLink}</td>
						<td>{$targetLink}</td>
						<td>{$reasonLabel}</td>
						<td>{$detailPreview}</td>
						<td>
							<a href="{$base}/account/admin/report/user/view?file={$encodedName}" class="btn small"><i class="fa-solid fa-eye"></i> 表示</a>
							<button class="btn small red" data-report-delete="{$encodedName}"><i class="fa-solid fa-trash"></i> 削除</button>
						</td>
					</tr>
					HTML;
				}
				if(empty($files)) {
					$rowsHtml = "<tr><td colspan=\"6\">ユーザー報告はまだありません。</td></tr>";
				}

				return ["管理パネル - ユーザー報告",false,<<<HTML
				<a href="{$base}/account/admin" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>報告日時</th>
								<th>報告者</th>
								<th>対象ユーザー</th>
								<th>理由</th>
								<th>詳細</th>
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
			case "report/user/view": {
				$file = $_GET["file"] ?? "";
				if(empty($file)) {
					return ["管理パネル - ユーザー報告 表示",false,<<<HTML
					<div class="alert2 error">ファイルが指定されていません。</div>
					HTML];
				}
				$safeFile = \basename($file, ".txt");
				$path = \HWR_ROOT."/data/internal/report_user/{$safeFile}.txt";
				if(!\file_exists($path)) {
					return ["管理パネル - ユーザー報告 表示",false,<<<HTML
					<div class="alert2 error">指定された報告が見つかりません。</div>
					HTML];
				}
				$rawContent = \file_get_contents($path);

				// フィールドをパース（Detail は複数行対応）
				$reportDate = "—";
				$reporter = "—";
				$reporterId = "—";
				$target = "—";
				$targetId = "—";
				$reason = "—";
				$detail = "";
				if(\preg_match("/^Date:\s*(.+)$/m",$rawContent,$m)) $reportDate = \trim($m[1]);
				if(\preg_match("/^Reporter:\s*(.+)$/m",$rawContent,$m)) $reporter = \trim($m[1]);
				if(\preg_match("/^ReporterID:\s*(.+)$/m",$rawContent,$m)) $reporterId = \trim($m[1]);
				if(\preg_match("/^Target:\s*(.+)$/m",$rawContent,$m)) $target = \trim($m[1]);
				if(\preg_match("/^TargetID:\s*(.+)$/m",$rawContent,$m)) $targetId = \trim($m[1]);
				if(\preg_match("/^Reason:\s*(.+)$/m",$rawContent,$m)) $reason = \trim($m[1]);
				if(\preg_match("/^Detail:\s*(.+)$/ms",$rawContent,$m)) $detail = \trim($m[1]);

				$reasonLabels = [
					"spam" => "スパム・宣伝",
					"abuse" => "暴言・嫌がらせ",
					"impersonation" => "なりすまし",
					"illegal" => "違法行為",
					"other" => "その他"
				];
				$reasonLabel = $reasonLabels[$reason] ?? \htmlspecialchars($reason,ENT_QUOTES,"UTF-8");
				$detailHtml = \nl2br(\htmlspecialchars($detail,ENT_QUOTES,"UTF-8"),false);
				$encodedFile = \urlencode($safeFile);
				$reporterEsc = \htmlspecialchars($reporter,ENT_QUOTES,"UTF-8");
				$targetEsc = \htmlspecialchars($target,ENT_QUOTES,"UTF-8");

				return ["管理パネル - ユーザー報告 表示",false,<<<HTML
				<a href="{$base}/account/admin/report/user" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<button class="btn small red" data-report-delete="{$encodedFile}" style="margin-left: 8px;"><i class="fa-solid fa-trash"></i> 削除</button>
				<hr>
				<div class="detail-section">
					<h2><i class="fa-solid fa-flag"></i> ユーザー報告</h2>
					<table>
						<tr><th>報告日時</th><td>{$reportDate}</td></tr>
						<tr><th>報告者</th><td><a href="{$base}/user/{$reporterEsc}">{$reporterEsc}</a> <small>({$reporterId})</small></td></tr>
						<tr><th>対象ユーザー</th><td><a href="{$base}/user/{$targetEsc}">{$targetEsc}</a> <small>({$targetId})</small></td></tr>
						<tr><th>理由</th><td>{$reasonLabel}</td></tr>
					</table>
					<h3>詳細</h3>
					<p>{$detailHtml}</p>
				</div>
				HTML];
			}
			case "reportUserDelete": {
				\header("Content-Type: application/json");
				if($user["role"] < 3) {
					\echoJson(["status" => false,"code" => 403]);
					exit;
				}
				$_INPUT = \json_decode(\file_get_contents("php://input"),true) ?? [];
				$file = $_INPUT["file"] ?? "";
				if(empty($file)) {
					\echoJson(["status" => false,"code" => 1]);
					exit;
				}
				// JSON ボディ経由のため、urlencode された名前をデコードしてから basename する（防御）
				$safeFile = \basename(\urldecode($file));
				$path = \HWR_ROOT."/data/internal/report_user/{$safeFile}.txt";
				if(!\file_exists($path)) {
					\echoJson(["status" => false,"code" => 2]);
					exit;
				}
				if(\unlink($path)) {
					\echoJson(["status" => true,"code" => 0]);
				} else {
					\error_log("[RouterApiAdmin] report unlink failed: {$safeFile}.txt");
					\echoJson(["status" => false,"code" => 500]);
				}
				exit;
			}
			default: {
				return ["管理パネル",false,<<<HTML
				<a href="{$base}/account" class="btn"><i class="fa-solid fa-arrow-left"></i> 戻る</a>
				<hr>
				<div class="tile-container">
					<a href="{$base}/account/admin/users" class="tile">
						<h2><i class="fa-solid fa-users"></i> ユーザー管理</h2>
						<p>ユーザー一覧・BAN・ロール変更</p>
					</a>
					<a href="{$base}/account/admin/check" class="tile">
						<h2><i class="fa-solid fa-map-location-dot"></i> 放送局管理</h2>
						<p>予備調査・現地調査の確認・削除</p>
					</a>
					<a href="{$base}/account/admin/survey" class="tile">
						<h2><i class="fa-solid fa-camera"></i> 現地調査管理</h2>
						<p>現地調査の一覧・削除</p>
					</a>
					<a href="{$base}/account/admin/comment" class="tile">
						<h2><i class="fa-solid fa-comments"></i> コメント管理</h2>
						<p>コメントの一覧・削除</p>
					</a>
					<a href="{$base}/account/admin/mode" class="tile">
						<h2><i class="fa-solid fa-wrench"></i> モード切替</h2>
						<p>このサイトのモード切替</p>
					</a>
					<a href="{$base}/account/admin/contact" class="tile">
						<h2><i class="fa-solid fa-envelope"></i> 問い合わせ一覧</h2>
						<p>お問い合わせフォームの内容確認</p>
					</a>
					<a href="{$base}/account/admin/point" class="tile">
						<h2><i class="fa-solid fa-coins"></i> ポイント履歴管理</h2>
						<p>ポイント履歴の集計・古いデータの削除</p>
					</a>
					<a href="{$base}/account/admin/report/user" class="tile">
						<h2><i class="fa-solid fa-flag"></i> ユーザー報告</h2>
						<p>ユーザーからの報告の確認・削除</p>
					</a>
				</div>
				HTML];
			}
		}
	}
}