<?php
declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use App\Support\Uuid;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * 管理パネル（/account/admin/*）のデータアクセス。
 *
 * V1 src/router/Account/Admin.php と V1 src/router/Api/Admin/* の SQL・ファイル操作を移植する。
 * DB は V2 複製 DB（highwayradio_*_v2）、ファイルは V2 の data ディレクトリのみを扱う。
 */
final class AdminRepository
{
	public const USERS_PER_PAGE = 30;

	/** ユーザー一覧の並び替え許可カラム */
	private const USER_SORTS = ['id', 'user_id', 'name', 'point', 'role', 'status', 'last_login'];

	/** 放送局一覧の並び替え許可カラム */
	private const STATION_SORTS = ['id', 'name', 'road_name', 'pref', 'status', 'data_status', 'updated_at'];

	/** 現地調査一覧の並び替え許可カラム */
	private const SURVEY_SORTS = ['id', 'date', 'map', 'user'];

	/** コメント一覧の並び替え許可カラム */
	private const COMMENT_SORTS = ['id', 'map_id', 'user', 'updated_at'];

	/* ------------------------------------------------------------------
	 * ユーザー管理
	 * ------------------------------------------------------------------ */

	/**
	 * ユーザー一覧（V1 Admin.php users）。
	 *
	 * @return array{total:int,page:int,total_pages:int,items:list<array<string,mixed>>}
	 */
	public static function listUsers(string $search, string $sort, string $order, int $page): array
	{
		$sort = in_array($sort, self::USER_SORTS, true) ? $sort : 'id';
		$order = $order === 'DESC' ? 'DESC' : 'ASC';

		$where = '';
		$params = [];
		if ($search !== '') {
			$where = ' WHERE name LIKE ? OR user_id LIKE ? OR email LIKE ?';
			$params = ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%'];
		}

		$pdo = Database::act();
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $where);
		$stmt->execute($params);
		$total = (int) $stmt->fetchColumn();

		$totalPages = max(1, (int) ceil($total / self::USERS_PER_PAGE));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * self::USERS_PER_PAGE;

		$sql = 'SELECT id, user_id, name, email, point, role, status, last_login FROM users'
			. $where . ' ORDER BY ' . $sort . ' ' . $order
			. ' LIMIT ' . self::USERS_PER_PAGE . ' OFFSET ' . $offset;
		$stmt = $pdo->prepare($sql);
		$stmt->execute($params);
		$items = $stmt->fetchAll();

		return [
			'total' => $total,
			'page' => $page,
			'total_pages' => $totalPages,
			'sort' => $sort,
			'order' => $order,
			'items' => is_array($items) ? $items : [],
		];
	}

	/**
	 * ユーザー1件（V1 Admin.php users/edit）。
	 *
	 * @return array<string,mixed>|null
	 */
	public static function findUser(string $id): ?array
	{
		if ($id === '') {
			return null;
		}
		$stmt = Database::act()->prepare('SELECT * FROM users WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch();
		return is_array($row) ? $row : null;
	}

	/**
	 * ユーザーのロール・状態・BAN理由・ポイント調整を保存する（V1 Api/Admin/User/Edit.php）。
	 *
	 * @return int 変更前のロール
	 * @throws Throwable DB エラー・ポイントが 0 未満になる場合
	 */
	public static function updateUser(string $id, int $role, int $status, string $ban, int $pointAdj): int
	{
		$pdo = Database::act();
		$pdo->beginTransaction();
		try {
			$stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
			$stmt->execute([$id]);
			$oldRole = (int) $stmt->fetchColumn();

			$stmt = $pdo->prepare('UPDATE users SET role = ?, status = ?, ban = ? WHERE id = ?');
			$stmt->execute([$role, $status, $status === -2 ? $ban : null, $id]);

			if ($pointAdj !== 0) {
				$stmt = $pdo->prepare('SELECT point FROM users WHERE id = ? FOR UPDATE');
				$stmt->execute([$id]);
				$currentPoint = (int) $stmt->fetchColumn();
				$newPoint = $currentPoint + $pointAdj;
				if ($newPoint < 0) {
					throw new \RuntimeException('ポイントが0未満になります');
				}
				$stmt = $pdo->prepare('UPDATE users SET point = ? WHERE id = ?');
				$stmt->execute([$newPoint, $id]);
				$stmt = $pdo->prepare(
					"INSERT INTO point (id, user, type, amount, point, created_at) VALUES (?, ?, 'admin_adjust', ?, ?, NOW())"
				);
				$stmt->execute([Uuid::v7(), $id, $pointAdj, $newPoint]);
			}

			$pdo->commit();
			return $oldRole;
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/* ------------------------------------------------------------------
	 * 放送局管理
	 * ------------------------------------------------------------------ */

	/**
	 * 放送局一覧（V1 Admin.php check）。
	 *
	 * @return array{total:int,page:int,total_pages:int,items:list<array<string,mixed>>}
	 */
	public static function listStations(string $search, string $sort, string $order, string $statusFilter, int $page): array
	{
		$sort = in_array($sort, self::STATION_SORTS, true) ? $sort : 'id';
		$order = $order === 'DESC' ? 'DESC' : 'ASC';

		$where = [];
		$params = [];
		if ($search !== '') {
			$where[] = '(name LIKE ? OR road_name LIKE ? OR operator LIKE ?)';
			$params[] = '%' . $search . '%';
			$params[] = '%' . $search . '%';
			$params[] = '%' . $search . '%';
		}
		if ($statusFilter !== '') {
			$where[] = 'status = ?';
			$params[] = (int) $statusFilter;
		}
		$whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

		$pdo = Database::map();
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM map' . $whereSql);
		$stmt->execute($params);
		$total = (int) $stmt->fetchColumn();

		$totalPages = max(1, (int) ceil($total / self::USERS_PER_PAGE));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * self::USERS_PER_PAGE;

		$sql = 'SELECT id, name, operator, road_code, road_name, pref, status, data_status, updated_at FROM map'
			. $whereSql . ' ORDER BY ' . $sort . ' ' . $order
			. ' LIMIT ' . self::USERS_PER_PAGE . ' OFFSET ' . $offset;
		$stmt = $pdo->prepare($sql);
		$stmt->execute($params);
		$items = $stmt->fetchAll();

		return [
			'total' => $total,
			'page' => $page,
			'total_pages' => $totalPages,
			'sort' => $sort,
			'order' => $order,
			'items' => is_array($items) ? $items : [],
		];
	}

	/* ------------------------------------------------------------------
	 * 現地調査管理
	 * ------------------------------------------------------------------ */

	/**
	 * 現地調査一覧（V1 Admin.php survey）。
	 *
	 * @return array{total:int,page:int,total_pages:int,items:list<array<string,mixed>>,stations:array<string,array<string,mixed>>,users:array<string,array{id:string,name:string}>}
	 */
	public static function listSurveys(string $search, string $sort, string $order, int $page): array
	{
		$sort = in_array($sort, self::SURVEY_SORTS, true) ? $sort : 'date';
		$order = $order === 'DESC' ? 'DESC' : 'ASC';

		$where = '';
		$params = [];
		if ($search !== '') {
			$where = ' WHERE memo LIKE ?';
			$params = ['%' . $search . '%'];
		}

		$pdo = Database::detail();
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM detail' . $where);
		$stmt->execute($params);
		$total = (int) $stmt->fetchColumn();

		$totalPages = max(1, (int) ceil($total / self::USERS_PER_PAGE));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * self::USERS_PER_PAGE;

		$sql = 'SELECT id, map, user, date, img, memo FROM detail'
			. $where . ' ORDER BY ' . $sort . ' ' . $order
			. ' LIMIT ' . self::USERS_PER_PAGE . ' OFFSET ' . $offset;
		$stmt = $pdo->prepare($sql);
		$stmt->execute($params);
		$items = $stmt->fetchAll();
		$items = is_array($items) ? $items : [];

		$mapIds = array_unique(array_column($items, 'map'));
		$userIds = array_unique(array_column($items, 'user'));

		return [
			'total' => $total,
			'page' => $page,
			'total_pages' => $totalPages,
			'sort' => $sort,
			'order' => $order,
			'items' => $items,
			'stations' => self::findStationSummaries($mapIds),
			'users' => self::findUserSummaries($userIds),
		];
	}

	/* ------------------------------------------------------------------
	 * コメント管理
	 * ------------------------------------------------------------------ */

	/**
	 * コメント一覧（V1 Admin.php comment）。
	 *
	 * @return array{total:int,page:int,total_pages:int,items:list<array<string,mixed>>,stations:array<string,array<string,mixed>>,users:array<string,array{id:string,name:string}>}
	 */
	public static function listComments(string $search, string $sort, string $order, int $page): array
	{
		$sort = in_array($sort, self::COMMENT_SORTS, true) ? $sort : 'updated_at';
		$order = $order === 'DESC' ? 'DESC' : 'ASC';

		$where = '';
		$params = [];
		if ($search !== '') {
			$where = ' WHERE content LIKE ? OR name LIKE ?';
			$params = ['%' . $search . '%', '%' . $search . '%'];
		}

		$pdo = Database::comment();
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM comment' . $where);
		$stmt->execute($params);
		$total = (int) $stmt->fetchColumn();

		$totalPages = max(1, (int) ceil($total / self::USERS_PER_PAGE));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * self::USERS_PER_PAGE;

		$sql = 'SELECT id, user, map_id, name, content, updated_at FROM comment'
			. $where . ' ORDER BY ' . $sort . ' ' . $order
			. ' LIMIT ' . self::USERS_PER_PAGE . ' OFFSET ' . $offset;
		$stmt = $pdo->prepare($sql);
		$stmt->execute($params);
		$items = $stmt->fetchAll();
		$items = is_array($items) ? $items : [];

		$mapIds = array_unique(array_column($items, 'map_id'));
		$userIds = array_unique(array_column($items, 'user'));

		return [
			'total' => $total,
			'page' => $page,
			'total_pages' => $totalPages,
			'sort' => $sort,
			'order' => $order,
			'items' => $items,
			'stations' => self::findStationSummaries($mapIds),
			'users' => self::findUserSummaries($userIds),
		];
	}

	/**
	 * map.id → {id, name, road_code}
	 *
	 * @param list<mixed> $ids
	 * @return array<string,array<string,mixed>>
	 */
	private static function findStationSummaries(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::map()->prepare('SELECT id, name, road_code FROM map WHERE id IN (' . $placeholders . ')');
		$stmt->execute($ids);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['id']] = $row;
		}
		return $result;
	}

	/**
	 * users.id（内部ID）→ {id: user_id, name}
	 *
	 * @param list<mixed> $ids
	 * @return array<string,array{id:string,name:string}>
	 */
	private static function findUserSummaries(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $id): bool => $id !== '')));
		if ($ids === []) {
			return [];
		}
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = Database::act()->prepare('SELECT id, name, user_id FROM users WHERE id IN (' . $placeholders . ')');
		$stmt->execute($ids);
		$result = [];
		foreach ($stmt->fetchAll() as $row) {
			$result[(string) $row['id']] = [
				'id' => (string) $row['user_id'],
				'name' => (string) $row['name'],
			];
		}
		return $result;
	}

	/* ------------------------------------------------------------------
	 * ポイント履歴管理
	 * ------------------------------------------------------------------ */

	/**
	 * ポイント履歴の集計（V1 Admin.php point / Api/Admin/Point.php）。
	 *
	 * @return array{total:int,old:int,old_date:string}
	 */
	public static function pointStats(): array
	{
		$pdo = Database::act();
		$total = (int) $pdo->query('SELECT COUNT(*) FROM point')->fetchColumn();
		$cutoff = date('Y-m-d H:i:s', strtotime('-1 month'));
		$stmt = $pdo->prepare('SELECT COUNT(*) FROM point WHERE created_at < ?');
		$stmt->execute([$cutoff]);
		$old = (int) $stmt->fetchColumn();

		return [
			'total' => $total,
			'old' => $old,
			'old_date' => date('Y/m/d', strtotime('-1 month')),
		];
	}

	/**
	 * 種類別集計（V1 Admin.php point）。
	 *
	 * @return list<array{type:string,cnt:int,sum_amount:int}>
	 */
	public static function pointTypeStats(): array
	{
		$rows = Database::act()
			->query('SELECT type, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS sum_amount FROM point GROUP BY type ORDER BY cnt DESC')
			->fetchAll();
		$result = [];
		foreach (is_array($rows) ? $rows : [] as $row) {
			$result[] = [
				'type' => (string) $row['type'],
				'cnt' => (int) $row['cnt'],
				'sum_amount' => (int) $row['sum_amount'],
			];
		}
		return $result;
	}

	/**
	 * 1か月より前のポイント履歴を削除する（V1 Api/Admin/Point.php cleanup）。
	 */
	public static function cleanupPoint(): int
	{
		$cutoff = date('Y-m-d H:i:s', strtotime('-1 month'));
		$stmt = Database::act()->prepare('DELETE FROM point WHERE created_at < ?');
		$stmt->execute([$cutoff]);
		return $stmt->rowCount();
	}

	/* ------------------------------------------------------------------
	 * モード切替
	 * ------------------------------------------------------------------ */

	/**
	 * メンテナンス/ロックの現在状態（V1 Admin.php mode）。
	 *
	 * @return array{maintenance:bool,lock:bool}
	 */
	public static function modeState(): array
	{
		return [
			'maintenance' => is_file(self::maintenanceFile()),
			'lock' => is_file(self::lockFile()),
		];
	}

	/**
	 * メンテナンス/ロックを切り替える（V1 Api/Admin/Mode.php）。
	 *
	 * @return array{maintenance:bool,lock:bool}
	 * @throws \InvalidArgumentException 不明なモード
	 */
	public static function setMode(string $mode, bool $value): array
	{
		$file = match ($mode) {
			'maintenance' => self::maintenanceFile(),
			'lock' => self::lockFile(),
			default => throw new \InvalidArgumentException('unknown mode: ' . $mode),
		};

		if ($value) {
			touch($file);
		} elseif (is_file($file)) {
			unlink($file);
		}

		return self::modeState();
	}

	private static function maintenanceFile(): string
	{
		return content_path('internal/.maintenance');
	}

	private static function lockFile(): string
	{
		return content_path('internal/.lock');
	}

	/* ------------------------------------------------------------------
	 * 問い合わせ一覧（data/internal/contact）
	 * ------------------------------------------------------------------ */

	/**
	 * 問い合わせファイル一覧（V1 Admin.php contact）。
	 *
	 * @return array{total:int,page:int,total_pages:int,items:list<array{name:string,time:int,date:string,contact_name:string,ip:string}>}
	 */
	public static function contactFiles(string $sort, string $order, int $page): array
	{
		$order = $order === 'ASC' ? 'ASC' : 'DESC';
		$dir = content_path('internal/contact');
		$files = [];
		if (is_dir($dir)) {
			foreach (glob($dir . '/*.txt') ?: [] as $file) {
				$content = (string) @file_get_contents($file);
				$files[] = [
					'name' => basename($file, '.txt'),
					'time' => (int) @filemtime($file),
					'date' => self::field($content, 'Date'),
					'contact_name' => self::field($content, 'Name'),
					'ip' => self::field($content, 'IP'),
				];
			}
		}

		if ($sort === 'name') {
			usort($files, static fn (array $a, array $b): int => $order === 'ASC'
				? strcasecmp($a['name'], $b['name'])
				: strcasecmp($b['name'], $a['name']));
		} else {
			usort($files, static fn (array $a, array $b): int => $order === 'ASC'
				? $a['time'] <=> $b['time']
				: $b['time'] <=> $a['time']);
		}

		$total = count($files);
		$totalPages = max(1, (int) ceil($total / self::USERS_PER_PAGE));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * self::USERS_PER_PAGE;

		return [
			'total' => $total,
			'page' => $page,
			'total_pages' => $totalPages,
			'sort' => $sort === 'name' ? 'name' : 'time',
			'order' => $order,
			'items' => array_slice($files, $offset, self::USERS_PER_PAGE),
		];
	}

	/**
	 * 問い合わせファイルの本文を返す（V1 Admin.php contact/view）。
	 * file は一覧が持つ拡張子なしの名前。
	 */
	public static function contactContent(string $file): ?string
	{
		if ($file === '') {
			return null;
		}
		$path = self::contactPath($file);
		if (!is_file($path)) {
			return null;
		}
		$content = @file_get_contents($path);
		return $content === false ? null : $content;
	}

	/**
	 * 問い合わせへの返信ログを追記する（V1 Admin.php sendReply）。
	 */
	public static function appendContactReply(string $file, string $log): bool
	{
		return @file_put_contents(self::contactPath($file), $log, FILE_APPEND | LOCK_EX) !== false;
	}

	/**
	 * 問い合わせファイルを削除する（V1 Admin.php deleteContact）。
	 */
	public static function deleteContact(string $file): bool
	{
		$path = self::contactPath($file);
		if (!is_file($path)) {
			return false;
		}
		return @unlink($path);
	}

	private static function contactPath(string $file): string
	{
		return content_path('internal/contact/' . basename($file) . '.txt');
	}

	/**
	 * 返信メールを送信する（V1 Admin.php sendReply の PHPMailer 部）。
	 *
	 * 開発環境（APP_ENV !== production）では実送信せず false を返す（安全側に倒す）。
	 */
	public static function sendContactReply(
		string $toEmail,
		string $toName,
		string $subject,
		string $body,
		string $adminName,
		string $roleLabel,
	): bool {
		if ((string) config('app.env', 'develop') !== 'production') {
			error_log('AdminRepository::sendContactReply skipped (non-production): ' . $toEmail);
			return false;
		}
		$password = (string) config('legacy.mail_app_password', '');
		if ($password === '') {
			error_log('AdminRepository::sendContactReply skipped (no MAIL_APP_PASSWORD)');
			return false;
		}

		try {
			$mail = new PHPMailer(true);
			$mail->isSMTP();
			$mail->Host = 'smtp.gmail.com';
			$mail->SMTPAuth = true;
			$mail->Username = 'sagashi0120@gmail.com';
			$mail->Password = $password;
			$mail->SMTPSecure = 'tls';
			$mail->Port = 587;
			$mail->CharSet = 'UTF-8';
			$mail->Timeout = 30;

			$mail->setFrom('sagashi0120@gmail.com', 'ハイウェイラジオ 情報まとめ');
			$mail->addAddress($toEmail, $toName);
			$mail->Subject = '【ハイウェイラジオ 情報まとめ】' . $subject;
			$fullBody = $toName . " 様\n"
				. '送信者: ' . $adminName . ' (' . $roleLabel . ")\n"
				. "お問い合わせいただきありがとうございます。\n"
				. "以下、ご連絡いたします。\n\n"
				. "━━━━━━━━━━━━━━━━━━━━\n\n"
				. $body . "\n\n"
				. "━━━━━━━━━━━━━━━━━━━━\n\n"
				. '© 2026 ハイウェイラジオ 情報まとめ.';
			$mail->Body = $fullBody;
			$mail->send();
			return true;
		} catch (Throwable $e) {
			error_log('AdminRepository::sendContactReply failed: ' . $toEmail . ' - ' . $e->getMessage());
			return false;
		}
	}

	/* ------------------------------------------------------------------
	 * ユーザー報告（data/internal/report_user）
	 * ------------------------------------------------------------------ */

	/**
	 * ユーザー報告ファイル一覧（V1 Admin.php report/user）。
	 *
	 * @return list<array{name:string,date:string,reporter:string,target:string,reason:string,detail:string}>
	 */
	public static function reportFiles(): array
	{
		$dir = content_path('internal/report_user');
		$files = [];
		if (!is_dir($dir)) {
			return [];
		}
		$all = glob($dir . '/*.txt') ?: [];
		rsort($all);
		foreach ($all as $file) {
			$content = (string) @file_get_contents($file);
			$files[] = [
				'name' => basename($file, '.txt'),
				'date' => self::field($content, 'Date', '—'),
				'reporter' => self::field($content, 'Reporter', '—'),
				'target' => self::field($content, 'Target', '—'),
				'reason' => self::field($content, 'Reason', '—'),
				'detail' => self::field($content, 'Detail', '—'),
			];
		}
		return $files;
	}

	/**
	 * ユーザー報告1件の詳細（V1 Admin.php report/user/view）。
	 *
	 * @return array{name:string,date:string,reporter:string,reporter_id:string,target:string,target_id:string,reason:string,detail:string}|null
	 */
	public static function reportDetail(string $file): ?array
	{
		$content = self::reportContent($file);
		if ($content === null) {
			return null;
		}

		return [
			'name' => basename($file, '.txt'),
			'date' => self::field($content, 'Date', '—'),
			'reporter' => self::field($content, 'Reporter', '—'),
			'reporter_id' => self::field($content, 'ReporterID', '—'),
			'target' => self::field($content, 'Target', '—'),
			'target_id' => self::field($content, 'TargetID', '—'),
			'reason' => self::field($content, 'Reason', '—'),
			'detail' => self::parseDetail($content),
		];
	}

	/**
	 * ユーザー報告ファイルを削除する（V1 Admin.php reportUserDelete）。
	 */
	public static function deleteReport(string $file): bool
	{
		$path = self::reportPath($file);
		if (!is_file($path)) {
			return false;
		}
		return @unlink($path);
	}

	private static function reportContent(string $file): ?string
	{
		if ($file === '') {
			return null;
		}
		$path = self::reportPath($file);
		if (!is_file($path)) {
			return null;
		}
		$content = @file_get_contents($path);
		return $content === false ? null : $content;
	}

	private static function reportPath(string $file): string
	{
		// V1 同様、.txt 拡張子付きで渡されても二重拡張子にならないよう除去する
		return content_path('internal/report_user/' . basename($file, '.txt') . '.txt');
	}

	/**
	 * "Field: value" 形式の1行フィールドを取り出す（V1 の preg_match 相当）。
	 */
	public static function field(string $content, string $field, string $default = '—'): string
	{
		if (preg_match('/^' . preg_quote($field, '/') . ':\s*(.+)$/m', $content, $matches) === 1) {
			return trim($matches[1]);
		}
		return $default;
	}

	/**
	 * Detail フィールド（複数行）を取り出す。
	 */
	private static function parseDetail(string $content): string
	{
		if (preg_match('/^Detail:\s*(.+)$/ms', $content, $matches) === 1) {
			return trim($matches[1]);
		}
		return '';
	}
}
