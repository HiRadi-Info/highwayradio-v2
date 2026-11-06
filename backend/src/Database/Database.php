<?php
declare(strict_types=1);

namespace App\Database;

use App\Config;
use PDO;

/**
 * V1 の MySQL を読み取り専用で共用する接続管理。
 * 接続は DB 名ごとに1回だけ生成する。
 */
final class Database
{
	/** @var array<string,PDO> */
	private static array $connections = [];

	public static function map(): PDO
	{
		return self::get('map');
	}

	public static function detail(): PDO
	{
		return self::get('detail');
	}

	public static function notice(): PDO
	{
		return self::get('notice');
	}

	public static function act(): PDO
	{
		return self::get('act');
	}

	public static function comment(): PDO
	{
		return self::get('comment');
	}

	public static function get(string $name): PDO
	{
		if (isset(self::$connections[$name])) {
			return self::$connections[$name];
		}

		/** @var array{host:string,port:int|string,user:string,password:string,charset:string,names:array<string,string>} $config */
		$config = (array) Config::get('database', []);
		$names = (array) ($config['names'] ?? []);
		$dbname = (string) ($names[$name] ?? $name);

		$dsn = sprintf(
			'mysql:host=%s;port=%d;dbname=%s;charset=%s',
			(string) ($config['host'] ?? '127.0.0.1'),
			(int) ($config['port'] ?? 3306),
			$dbname,
			(string) ($config['charset'] ?? 'utf8mb4'),
		);

		self::$connections[$name] = new PDO(
			$dsn,
			(string) ($config['user'] ?? ''),
			(string) ($config['password'] ?? ''),
			[
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_EMULATE_PREPARES => true,
			],
		);

		return self::$connections[$name];
	}

	/**
	 * テスト用に接続を破棄する。
	 */
	public static function reset(): void
	{
		self::$connections = [];
	}
}
