<?php
/**
 * ルーター
 */

class Route {
	/** @var array<string,callable> サイトマップ生成・明示的ルート用 */
	public array $routes = [];
	private string $basePath;

	public function __construct(string $basePath = "") {
		$this->basePath = \rtrim($basePath,"/");
	}

	/**
	 * ルーターに追加（サイトマップ生成・明示的ルート用に残す）
	 */
	public function add(string $pattern,callable $handler): void {
		$this->routes[$pattern] = $handler;
	}

	public function dispatch(string $requestUri): array {
		$uri = \parse_url($requestUri,PHP_URL_PATH);

		if($this->basePath !== "" && \strpos($uri,$this->basePath) === 0) {
			$uri = \substr($uri,\strlen($this->basePath));
			if($uri === "") $uri = "/";
		}

		$originalUri = $uri;
		if($uri !== "/") {
			$uri = \rtrim($uri,"/");
			if($uri === "") $uri = "/";
		}

		$classResult = $this->dispatchByClass($uri);
		if($classResult !== null) {
			return $classResult + ["originalUri" => $originalUri];
		}

		foreach($this->routes as $pattern => $handler) {
			$regex = "#\A{$pattern}\z#";
			if(\preg_match($regex,$uri,$matches)) {
				\http_response_code(200);
				$params = \array_slice($matches,1);
				$result = $handler(...$params);

				return [
					"found" => true,
					"title" => $result[0] ?? "",
					"tocFlag" => $result[1] ?? false,
					"body" => $result[2] ?? "",
					"titleFlag" => $result[3] ?? true,
					"originalUri" => $originalUri,
				];
			}
		}

		return [
			"found" => false,
			"originalUri" => $originalUri,
		];
	}

	private function dispatchByClass(string $uri): ?array {
		$candidates = $this->resolveClassCandidates($uri);

		foreach($candidates as [$className,$params]) {
			try {
				if(!\class_exists($className)) continue;
				if(!\method_exists($className,"handle")) continue;

				\http_response_code(200);
				$result = $className::handle($this->basePath,...$params);

				return [
					"found" => true,
					"title" => $result[0] ?? "",
					"tocFlag" => $result[1] ?? false,
					"body" => $result[2] ?? "",
					"titleFlag" => $result[3] ?? true,
				];
			} catch(\App\Legacy\LegacyExit $e) {
				// レガシーコードの exit 代替。握りつぶさずにブリッジへ返す。
				throw $e;
			} catch(\Throwable $e) {
				\error_log("[Router] Class dispatch failed: {$className} - ".$e->getMessage());
				continue;
			}
		}

		return null;
	}

	private function resolveClassCandidates(string $uri): array {
		$candidates = [];
		if($uri === "/") {
			return [["Router\\Home",[]]];
		}
		$segments = \explode("/",\ltrim($uri,"/"));
		$parts = \array_map(fn($s) => $this->segmentToClass($s),$segments);
		$candidates[] = [
			"Router\\".\implode("\\",$parts),
			[],
		];
		for($i = \count($parts) - 1;$i >= 1;$i--) {
			$classParts = \array_slice($parts,0,$i);
			$paramParts = \array_slice($segments,$i);
			$candidates[] = [
				"Router\\".\implode("\\",$classParts),
				[\implode("/",$paramParts)],
			];
		}
		return $candidates;
	}

	/**
	 * URLセグメント → クラス名
	 * about-site → AboutSite
	 * basic-auth → BasicAuth
	 */
	private function segmentToClass(string $segment): string {
		return \implode("",\array_map(fn($p) => \ucfirst(\strtolower($p)),\explode("-",$segment)));
	}

	public function generateSitemap(): string {
		$urls = [];

		$classUrls = $this->scanClassRoutes();
		foreach($classUrls as $url) {
			if(\strpos($url,"/api") === 0) continue;
			if(\strpos($url,"/account/admin") === 0) continue;

			$urls[] = [
				"loc" => $this->basePath."/".\ltrim($url,"/"),
				"priority" => $this->getPriority($url),
				"changefreq" => $this->getChangeFreq($url),
			];
		}

		foreach($this->routes as $pattern => $handler) {
			$url = $pattern;
			$url = \preg_replace("#\?\(\.\*\)#","",$url);
			$url = \preg_replace("#\(\.\*\)#","",$url);
			$url = \preg_replace("#\(\[\^/\]\+\)#","",$url);
			$url = \preg_replace("#\(\.\+\)#","",$url);
			$url = \preg_replace("#\(\?:\.\+\)#","",$url);
			$url = \rtrim($url,"/");

			if(empty($url) || $url === "/") $url = "";
			if(\preg_match("#[\(\)\[\]\?\+\*]#",$pattern)) continue;
			if(\strpos($pattern,"/api") === 0) continue;
			if(\strpos($pattern,"/account/admin") === 0) continue;

			$urls[] = [
				"loc" => $this->basePath."/".\ltrim($url,"/"),
				"priority" => $this->getPriority($url),
				"changefreq" => $this->getChangeFreq($url),
			];
		}

		// 資料（/docs）の公開ページ
		if(\function_exists("docsSitemapUrls")) {
			try {
				foreach(\docsSitemapUrls() as $docsTitle) {
					$urls[] = [
						"loc" => $this->basePath."/docs/".\rawurlencode((string)$docsTitle),
						"priority" => "0.5",
						"changefreq" => "monthly",
					];
				}
			} catch(\Throwable $e) {
				\error_log("sitemap docs: ".$e->getMessage());
			}
		}

		$urls = \array_unique($urls,SORT_REGULAR);
		\usort($urls,fn($a,$b) => $a["loc"] <=> $b["loc"]);

		$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
		$xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

		foreach($urls as $url) {
			// Hostヘッダ反射対策: 既知ホストのみ許可
			$hosts = ["highwayradio.cloudfree.jp","localhost","127.0.0.1","192.168.1.73"];
			$host = \in_array(\strtolower($_SERVER["SERVER_NAME"] ?? ""),$hosts,true) ? \strtolower($_SERVER["SERVER_NAME"]) : "highwayradio.cloudfree.jp";
			$loc = \htmlspecialchars("https://".$host.$url["loc"],ENT_XML1,"UTF-8");
			$xml .= "  <url>\n";
			$xml .= "    <loc>{$loc}</loc>\n";
			$xml .= "    <changefreq>{$url["changefreq"]}</changefreq>\n";
			$xml .= "    <priority>{$url["priority"]}</priority>\n";
			$xml .= "  </url>\n";
		}

		$xml .= "</urlset>\n";
		return $xml;
	}

	/**
	 * src/router/ 配下のクラスファイルからURLパスを逆引き
	 * Router\Home → /
	 * Router\Account\Login → /account/login
	 * Router\Detail → /detail （パラメータ付きは除外）
	 */
	private function scanClassRoutes(): array {
		$urls = [];
		$baseDir = __DIR__."/router";
		if(!\is_dir($baseDir)) return $urls;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($baseDir,\FilesystemIterator::SKIP_DOTS)
		);
		foreach($iterator as $file) {
			if($file->getExtension() !== "php") continue;
			
			$relativePath = \str_replace([$baseDir."\\",$baseDir."/",".php"],["","",""],$file->getPathname());
			$parts = \explode("/",$relativePath);
			$className = "Router\\".\implode("\\",$parts);
			if(!\class_exists($className) || !\method_exists($className,"handle")) continue;

			$body = \substr($className,7);
			if($body === "") continue;

			$urlSegments = \explode("\\",$body);
			$urlSegments = \array_map(fn($s) => $this->classToSegment($s),$urlSegments);
			if(\count($urlSegments) === 1 && $urlSegments[0] === "home") {
				$urls[] = "/";
				continue;
			}
			$urls[] = "/".\implode("/",$urlSegments);
		}
		return $urls;
	}

	/**
	 * クラス名 → URLセグメント（segmentToClass の逆変換）
	 * AboutSite → about-site
	 * NotFound  → not-found
	 */
	private function classToSegment(string $class): string {
		return \strtolower(\preg_replace("/(?<!^)[A-Z]/","-$0",$class));
	}

	private function getPriority(string $url): string {
		if($url === "" || $url === "/") return "1.0";
		if(\strpos($url,"/map") === 0) return "0.9";
		if(\strpos($url,"/detail") === 0) return "0.8";
		if(\strpos($url,"/search") === 0) return "0.7";
		if(\strpos($url,"/about") === 0) return "0.6";
		if(\strpos($url,"/contact") === 0) return "0.5";
		if(\strpos($url,"/terms") === 0) return "0.3";
		if(\strpos($url,"/privacy") === 0) return "0.3";
		if(\strpos($url,"/account") === 0) return "0.4";
		return "0.5";
	}

	private function getChangeFreq(string $url): string {
		if($url === "" || $url === "/") return "daily";
		if(\strpos($url,"/map") === 0) return "daily";
		if(\strpos($url,"/detail") === 0) return "weekly";
		if(\strpos($url,"/about") === 0) return "monthly";
		return "weekly";
	}
}

class DB extends PDO {
	private static array $instances = [];

	public static function getInstance(string $dbname): self
	{
		$key = str_starts_with($dbname, "highwayradio_") ? substr($dbname, strlen("highwayradio_")) : $dbname;
		if (!isset(self::$instances[$key])) {
			self::$instances[$key] = new self($key);
		}
		return self::$instances[$key];
	}

	public function transaction(callable $callback)
	{
		$this->beginTransaction();
		try {
			$result = $callback($this);
			$this->commit();
			return $result;
		} catch (Throwable $e) {
			$this->rollBack();
			throw $e;
		}
	}

	private function __construct(string $key)
	{
		$config = (array) \App\Config::get("database", []);
		$names = (array) ($config["names"] ?? []);
		$dbname = (string) ($names[$key] ?? $key);
		$dsn = sprintf(
			"mysql:host=%s;port=%d;dbname=%s;charset=%s",
			(string) ($config["host"] ?? "127.0.0.1"),
			(int) ($config["port"] ?? 3306),
			$dbname,
			(string) ($config["charset"] ?? "utf8mb4"),
		);
		parent::__construct($dsn, (string) ($config["user"] ?? ""), (string) ($config["password"] ?? ""), [
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => true,
		]);
	}

	public function exec2(string $sql, array $params = []): PDOStatement
	{
		$stmt = $this->prepare($sql);
		if (empty($params)) {
			$stmt->execute();
			return $stmt;
		}
		$isAssoc = !\array_is_list($params);
		foreach ($params as $key => $value) {
			$type = $this->getParamType($value);
			if ($isAssoc) {
				$stmt->bindValue($key, $value, $type);
			} else {
				$stmt->bindValue($key + 1, $value, $type);
			}
		}
		$stmt->execute();
		return $stmt;
	}

	private function getParamType(mixed $value): int
	{
		return match (true) {
			\is_int($value) => PDO::PARAM_INT,
			\is_bool($value) => PDO::PARAM_BOOL,
			\is_null($value) => PDO::PARAM_NULL,
			\is_float($value) => PDO::PARAM_STR,
			\is_resource($value) => PDO::PARAM_LOB,
			default => PDO::PARAM_STR,
		};
	}
}
