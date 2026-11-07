<?php
/**
 * Inconect v1.0.0
 * (c) 2025-2026 yu-.
 */

define("INCONECT_REQUEST",0);
define("INCONECT_WARNING",1);
define("INCONECT_DANGER",2);

require_once __DIR__."/Uuid.php";

function get_scope_level(array $scopeConfig,string $scopeKey): int {
	$parts = explode(".",$scopeKey,2);
	if(count($parts) !== 2) {
		return INCONECT_REQUEST;
	}
	
	[$parent,$child] = $parts;
	
	foreach($scopeConfig as $scope) {
		if($scope["name"] === $parent && isset($scope["key"][$child])) {
			return $scope["key"][$child];
		}
	}
	
	return INCONECT_REQUEST;
}

class InConect {
	private ?string $authorizationUrl = null;
	private ?string $accessId = null;
	private ?string $state = null;
	private ?string $authorizationCode = null;
	private ?string $generateCode = null;
	private ?string $provider = null;
	private ?string $redirectCode = null;
	
	private array $providerConfig;
	private array $scopeConfig;
	private string $accessTokenDir;
	private string $authorizationDir;
	private string $authDataDir;
	private ?array $cachedAuthUrlData = null;
	
	public function __construct(array $options = []) {
		// config から設定読み込み
		$configPath = $options["config"] ?? null;
		
		if($configPath !== null && file_exists($configPath)) {
			$config = require $configPath;
		} else {
			$config = [];
		}
		
		$this->providerConfig = $config["provider"] ?? [];
		$this->scopeConfig = $config["scope"] ?? [];
		$this->accessTokenDir = ($config["accessTokenDir"] ?? null) ?: sys_get_temp_dir()."/inconect/access_tokens";
		$this->authorizationDir = ($config["authorizationDir"] ?? null) ?: sys_get_temp_dir()."/inconect/authorizations";
		$this->authDataDir = sys_get_temp_dir()."/inconect/auth_data";
		
		foreach([$this->accessTokenDir,$this->authorizationDir,$this->authDataDir] as $dir) {
			if(!is_dir($dir)) {
				mkdir($dir,0777,true);
			}
		}
		
		$this->authorizationUrl = $options["authorizationUrl"] ?? null;
		$this->accessId = $options["accessId"] ?? null;
		$this->state = $options["state"] ?? null;
		$this->authorizationCode = $options["authorizationCode"] ?? null;
		$this->generateCode = $options["generateCode"] ?? null;
		$this->provider = $options["provider"] ?? null;
		$this->redirectCode = $options["redirect_code"] ?? null;
	}
	
	public function execute(): array {
		if($this->authorizationUrl === true) {
			return $this->handleAuthorizationUrl();
		}
		
		if($this->accessId !== null && $this->generateCode === null) {
			return $this->handleConsentScreen();
		}
		
		if($this->generateCode === true && $this->accessId !== null) {
			return $this->handleGenerateCode();
		}
		
		if($this->authorizationCode !== null) {
			return $this->handleRedirectUrl();
		}
		
		return ["err" => "Invalid mode","code" => 1];
	}
	
	private function handleAuthorizationUrl(): array {
		if($this->cachedAuthUrlData !== null) {
			return $this->cachedAuthUrlData;
		}
		
		$accessId = Uuid::V7();
		$state = Uuid::V7();
		
		$accessToken = [
			"id" => $accessId,
			"provider" => null,
			"scope" => null,
			"expires_at" => date("Y-m-d H:i:s",strtotime("+1 hour")),
			"state" => $state,
		];
		
		file_put_contents(
			$this->accessTokenDir."/".$accessId.".json",
			json_encode($accessToken,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
		);
		
		$this->cachedAuthUrlData = [
			"access_id" => $accessId,
			"state" => $state,
			"err" => null,
			"code" => 0,
		];
		
		return $this->cachedAuthUrlData;
	}
	
	public function getAuthorizationUrl(string $baseUrl = ""): string {
		$data = $this->handleAuthorizationUrl();
		if($data["code"] !== 0) {
			return "";
		}
		return $baseUrl."?accessId=".$data["access_id"]."&state=".$data["state"];
	}
	
	public function getState(): string {
		$data = $this->handleAuthorizationUrl();
		return $data["state"];
	}
	
	private function handleConsentScreen(): array {
		$accessFile = $this->accessTokenDir."/".$this->accessId.".json";
		if(!file_exists($accessFile)) {
			return ["err" => "Invalid access ID","code" => 1];
		}
		
		$accessToken = json_decode(file_get_contents($accessFile),true);
		
		// state 検証
		if($this->state !== null && ($accessToken["state"] ?? null) !== $this->state) {
			return ["err" => "Invalid state","code" => 2];
		}
		
		$scopes = [];
		foreach($this->providerConfig as $provider) {
			foreach($provider["scope"] as $scopeKey) {
				$scopes[$scopeKey] = get_scope_level($this->scopeConfig,$scopeKey);
			}
		}
		
		return [
			"scope" => $scopes,
			"err" => null,
			"code" => 0,
		];
	}
	
	public function setScopeData(array $data): bool {
		if($this->accessId === null) {
			return false;
		}
		
		$authData = [
			"access_id" => $this->accessId,
			"data" => $data,
			"created_at" => date("Y-m-d H:i:s"),
		];
		
		file_put_contents(
			$this->authDataDir."/".$this->accessId.".json",
			json_encode($authData,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
		);
		
		// アクセストークンにもスコープを反映
		$accessFile = $this->accessTokenDir."/".$this->accessId.".json";
		if(file_exists($accessFile)) {
			$accessToken = json_decode(file_get_contents($accessFile),true);
			$accessToken["scope"] = array_keys($data);
			file_put_contents(
				$accessFile,
				json_encode($accessToken,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
			);
		}
		
		return true;
	}
	
	private function handleGenerateCode(): array {
		$accessFile = $this->accessTokenDir."/".$this->accessId.".json";
		if(!file_exists($accessFile)) {
			return ["err" => "Invalid access ID","code" => 1];
		}
		
		$accessToken = json_decode(file_get_contents($accessFile),true);
		
		// state 検証
		if($this->state !== null && ($accessToken["state"] ?? null) !== $this->state) {
			return ["err" => "Invalid state","code" => 2];
		}
		
		$authCodeId = Uuid::V7();
		$redirectCode = Uuid::V7();
		
		$authorizationCode = [
			"id" => $authCodeId,
			"access_id" => $this->accessId,
			"redirect_code" => $redirectCode,
			"state" => $accessToken["state"] ?? null,
			"expires_at" => date("Y-m-d H:i:s",strtotime("+10 minutes")),
		];
		
		// ファイル名を認証コードIDにして保存（O(1)で検索可能に）
		file_put_contents(
			$this->authorizationDir."/".$authCodeId.".json",
			json_encode($authorizationCode,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
		);
		
		// redirect_code の逆引きインデックスを更新
		$this->updateRedirectIndex($authCodeId,$redirectCode);
		
		return [
			"id" => $authCodeId,
			"redirect_code" => $redirectCode,
			"err" => null,
			"code" => 0,
		];
	}
	
	private function handleRedirectUrl(): array {
		// ファイル名 = 認証コードID なので直接読み込み
		$authFile = $this->authorizationDir."/".$this->authorizationCode.".json";
		
		if(!file_exists($authFile)) {
			return ["err" => "Invalid authorization code","code" => 1];
		}
		
		$authCode = json_decode(file_get_contents($authFile),true);
		
		if(strtotime($authCode["expires_at"]) < time()) {
			// 期限切れファイルとインデックスを削除
			unlink($authFile);
			$this->removeRedirectIndex($this->authorizationCode,$authCode["redirect_code"] ?? null);
			return ["err" => "Authorization code expired","code" => 2];
		}
		
		// state 検証
		if($this->state !== null && ($authCode["state"] ?? null) !== $this->state) {
			return ["err" => "Invalid state","code" => 3];
		}
		
		// provider が指定されていれば検証
		if($this->provider !== null) {
			$accessFile = $this->accessTokenDir."/".($authCode["access_id"] ?? "").".json";
			if(file_exists($accessFile)) {
				$accessToken = json_decode(file_get_contents($accessFile),true);
				if(($accessToken["provider"] ?? null) !== $this->provider && ($accessToken["provider"] ?? null) !== null) {
					return ["err" => "Provider mismatch","code" => 4];
				}
			}
		}
		
		$redirectUri = $this->providerConfig[0]["redirect_uri"] ?? "";
		
		return [
			"redirect_uri" => $redirectUri."?code=".$authCode["redirect_code"],
			"err" => null,
			"code" => 0,
		];
	}
	
	public function fetchProviderData(): array {
		if($this->authorizationCode === null) {
			return ["err" => "No authorization code provided","code" => 1];
		}
		
		// まずredirect_code インデックスを検索
		$authCode = $this->findByRedirectCode($this->authorizationCode);
		
		if($authCode === null) {
			return ["err" => "Invalid redirect code","code" => 2];
		}
		
		if(strtotime($authCode["expires_at"]) < time()) {
			return ["err" => "Authorization code expired","code" => 3];
		}
		
		$accessId = $authCode["access_id"];
		$authDataFile = $this->authDataDir."/".$accessId.".json";
		
		if(!file_exists($authDataFile)) {
			return ["err" => "No auth data found","code" => 4];
		}
		
		$authData = json_decode(file_get_contents($authDataFile),true);
		
		return [
			"scope" => $authData["data"],
			"err" => null,
			"code" => 0,
		];
	}
	
	private function getRedirectIndexPath(): string {
		return $this->authorizationDir."/index_redirect.json";
	}
	
	private function loadRedirectIndex(): array {
		$indexFile = $this->getRedirectIndexPath();
		if(file_exists($indexFile)) {
			return json_decode(file_get_contents($indexFile),true) ?: [];
		}
		return [];
	}
	
	private function saveRedirectIndex(array $index): void {
		file_put_contents(
			$this->getRedirectIndexPath(),
			json_encode($index,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
		);
	}
	
	private function updateRedirectIndex(string $authCodeId,string $redirectCode): void {
		$index = $this->loadRedirectIndex();
		
		// 有効期限切れのエントリをクリーンアップ
		foreach($index as $rc => $id) {
			$authFile = $this->authorizationDir."/".$id.".json";
			if(!file_exists($authFile)) {
				unset($index[$rc]);
			} else {
				$data = json_decode(file_get_contents($authFile),true);
				if(strtotime($data["expires_at"] ?? "2000-01-01") < time()) {
					unset($index[$rc]);
				}
			}
		}
		
		$index[$redirectCode] = $authCodeId;
		$this->saveRedirectIndex($index);
	}
	
	private function removeRedirectIndex(string $authCodeId,?string $redirectCode): void {
		$index = $this->loadRedirectIndex();
		
		if($redirectCode !== null && isset($index[$redirectCode])) {
			unset($index[$redirectCode]);
		} else {
			// redirect_code が不明な場合は値から検索
			$index = array_filter($index,function($id) use ($authCodeId) {
				return $id !== $authCodeId;
			});
		}
		
		$this->saveRedirectIndex($index);
	}
	
	private function findByRedirectCode(string $redirectCode): ?array {
		$index = $this->loadRedirectIndex();
		
		if(isset($index[$redirectCode])) {
			$authFile = $this->authorizationDir."/".$index[$redirectCode].".json";
			if(file_exists($authFile)) {
				$data = json_decode(file_get_contents($authFile),true);
				if(strtotime($data["expires_at"] ?? "2000-01-01") >= time()) {
					return $data;
				}
			}
			// ファイルが無いか期限切れならインデックスから削除
			unset($index[$redirectCode]);
			$this->saveRedirectIndex($index);
		}
		
		return null;
	}
}