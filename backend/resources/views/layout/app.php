<?php
declare(strict_types=1);

use App\Config;

/**
 * レイアウト（V1 index.php の head / header / footer / modal / back-to-top を移植）
 *
 * @var string $content View::render() がセットするページ本文
 * @var string $title ページタイトル
 * @var array{description?:string,og_image?:?string,noindex?:bool} $meta メタ情報（任意）
 * @var bool $show_title ページ h1 を出力するか（既定 true）
 * @var string $base
 * @var bool $isDark
 * @var string $version
 * @var string $siteName
 * @var string $siteHost
 * @var string $requestPath
 * @var list<string> $head_scripts head で読み込む外部スクリプトの URL（任意。ページ固有の CDN スクリプト用）
 * @var array{maintenance?:bool,lock?:bool} $siteMode メンテナンス / サイトロックの状態
 * @var bool $siteModeBypass モード中でも表示できるユーザーか
 */

$pageTitle = (string)($title ?? "");
$meta = is_array($meta ?? null) ? $meta : [];
$pageSiteName = (string)($siteName ?? "ハイウェイラジオ 情報まとめ");
$pageSiteHost = (string)($siteHost ?? "highwayradio.cloudfree.jp");
$showTitle = (bool)($show_title ?? true);
$siteModeState = is_array($siteMode ?? null) ? $siteMode : [];
$siteModeBypassUser = (bool)($siteModeBypass ?? false);

$description = (string)($meta["description"] ?? "日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。");
$ogImage = (string)($meta["og_image"] ?? "");
if($ogImage === "") {
	$ogImage = "https://".$pageSiteHost."/data/img/meta-image.avif";
} elseif(!preg_match("#^https?://#i",$ogImage)) {
	$ogImage = "https://".$pageSiteHost."/".ltrim($ogImage,"/");
}
$pageUri = (string)($_SERVER["REQUEST_URI"] ?? "/");
$ogUrl = "https://".$pageSiteHost.$pageUri;
$headTitle = $pageTitle !== "" ? $pageSiteName." | ".$pageTitle : $pageSiteName;
$isDevelop = Config::isDevelop();

// ページ固有の head スクリプト（CDN の TinyMCE 等）。未指定ページには何も出力しない。
$headScriptList = [];
if(!empty($head_scripts) && is_array($head_scripts)) {
	foreach ($head_scripts as $headScript) {
		if(is_string($headScript) && $headScript !== "") {
			$headScriptList[] = $headScript;
		}
	}
}
?>
<!--
@copyright 𛃤ー / yu-.
@version <?= e($version)."\n" ?>
@environment <?= ($isDevelop ? "develop" : "production")."\n" ?>
@uri <?= e($pageUri)."\n" ?>
-->
<!DOCTYPE html>
<html lang="ja">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width,initial-scale=1.0">
		<meta name="site-base" content="<?= e($base) ?>">
		<meta name="site-version" content="<?= e($version) ?>">
		<meta name="site-is-develop" content="<?= $isDevelop ? "1" : "0" ?>">
		<meta name="view-transition" content="same-origin">
		<link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
		<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
		<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
		<link rel="canonical" href="<?= e($ogUrl) ?>">
		<meta name="description" content="<?= e($description) ?>">
		<?php if (!empty($meta["noindex"])): ?>
			<meta name="robots" content="noindex">
		<?php endif; ?>
		<meta name="twitter:card" content="summary_large_image">
		<meta name="twitter:site" content="@hotate_hokudo">
		<meta property="og:url" content="<?= e($ogUrl) ?>">
		<meta property="og:title" content="<?= e($headTitle) ?>">
		<meta property="og:description" content="<?= e($description) ?>">
		<meta property="og:image" content="<?= e($ogImage) ?>">
		<meta property="og:type" content="website">
		<meta property="og:site_name" content="<?= e($pageSiteName) ?>">
		<title><?= e($headTitle) ?></title>
		<link rel="icon" href="<?= e(static_url("favicon.ico")) ?>">
		<link rel="apple-touch-icon" href="<?= e(static_url("favicon.ico")) ?>">
		<link rel="stylesheet" href="<?= e(asset("style.css")) ?>">
		<link rel="stylesheet" href="<?= e(asset("docs.css")) ?>">
		<?php if ($isDark): ?>
			<link rel="stylesheet" href="<?= e(asset("dark.css")) ?>" id="dark-mode-css" data-turbo-track="reload">
		<?php endif; ?>
		<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope&amp;family=IBM+Plex+Sans+JP&amp;family=Noto+Serif+Hentaigana&amp;family=DotGothic16&amp;display=swap" media="print" onload="this.media='all'">
		<noscript>
			<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope&amp;family=IBM+Plex+Sans+JP&amp;family=Noto+Serif+Hentaigana&amp;family=DotGothic16&amp;display=swap">
			<style>.page-fade{display:none!important;}</style>
		</noscript>
		<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.css" media="print" onload="this.media='all'">
		<link rel="manifest" href="<?= e(static_url("manifest.webmanifest")) ?>">
		<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.js" defer></script>
		<?php foreach ($headScriptList as $headScript): ?>
		<script src="<?= e($headScript) ?>"></script>
		<?php endforeach; ?>
		<script type="module" src="<?= e(asset("app.js")) ?>"></script>
		<?php if (in_array(($requestPath ?? ""), ["/account/login", "/account/signup"], true)): ?>
			<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
		<?php endif; ?>
	</head>
	<body>
		<?= partial("partials/icons") ?>
		<noscript class="alert error" style="transform: translateX(-50%) translateY(0); opacity: 1;">当サイトでは[JavaScript]を使用しています。ブラウザの設定から[JavaScript]をONにしてください。</noscript>
		<div class="page">
			<?= partial("partials/header") ?>
			<main>
				<?php if ($siteModeBypassUser && !empty($siteModeState["lock"])): ?>
				<div class="alert2 warning"><?= ti_icon('lock') ?> サイトロック中です。一般ユーザーはアクセスできません。</div>
				<?php elseif ($siteModeBypassUser && !empty($siteModeState["maintenance"])): ?>
				<div class="alert2 info"><?= ti_icon('tool') ?> メンテナンスモード中です。一般ユーザーはアクセスできません。</div>
				<?php endif; ?>
				<?php if ($showTitle && $pageTitle !== ""): ?>
				<h1><?= e($pageTitle) ?></h1>
				<?php endif; ?>
				<?= $content ?>
			</main>
			<?= partial("partials/footer") ?>
		</div>
		<?= partial("partials/modal") ?>
		<?php
		$pageScriptList = [];
		if(!empty($page_scripts) && is_array($page_scripts)) {
			$pageScriptList = array_merge($pageScriptList,$page_scripts);
		}
		if(!empty($legacy_scripts) && is_array($legacy_scripts)) {
			$pageScriptList = array_merge($pageScriptList,$legacy_scripts);
		}

		$jsPath = $isDevelop ? "dev" : "minify";

		$pageScriptList[] = $base."/js/".$jsPath."/user-card.js";
		$requestPathForScripts = (string)($requestPath ?? "");
		// プロフィールページ（/user/{user_id}）専用: タブ・並び替え・フォロー・貢献度/報告モーダル
		if(preg_match("~^/user(?:/|$)~",$requestPathForScripts) === 1) {
			$pageScriptList[] = $base."/js/".$jsPath."/user.js";
		}
		if(preg_match("~^/account(?:/|$)~",$requestPathForScripts) === 1) {
			$pageScriptList[] = $base."/js/".$jsPath."/act.js";
			if(preg_match("~^/account/(?:login|signup)(?:/|$)~",$requestPathForScripts) === 1) {
				$pageScriptList[] = $base."/js/".$jsPath."/account-auth.js";
			}
			if(preg_match("~^/account/(?:survey|check)(?:/|$)~",$requestPathForScripts) === 1) {
				$pageScriptList[] = $base."/js/".$jsPath."/line-editor.js";
			}
		}
		// .cf-turnstile を含むページは、ウィジェット描画用の account-auth.js を必ず読み込む
		// （未読込の場合は同スクリプトが Turnstile API を explicit モードで注入する）。
		if(str_contains($content, 'cf-turnstile')) {
			$pageScriptList[] = $base."/js/".$jsPath."/account-auth.js";
		}
		$pageScriptList = array_values(array_unique($pageScriptList));
		$pageScriptList = array_map(static function(string $pageScript) use($base): string {
			if($base !== "" ? !str_starts_with($pageScript,$base."/") : !str_starts_with($pageScript, "/")) {
				return $pageScript;
			}
			$relative = $base !== "" ? substr($pageScript,strlen($base) + 1) : ltrim($pageScript,"/");
			$file = public_path($relative);
			if(is_file($file)) {
				$mtime = filemtime($file);
				if($mtime !== false) {
					return $pageScript.(str_contains($pageScript, "?") ? "&" : "?")."r=".$mtime;
				}
			}
			return $pageScript;
		},$pageScriptList);
		?>
		<?php if ($pageScriptList !== []): ?>
		<?php foreach ($pageScriptList as $pageScript): ?>
			<script src="<?= e((string) $pageScript) ?>" defer></script>
		<?php endforeach; ?>
		<?php endif; ?>
		<button id="back-to-top" class="back-to-top fade-target" aria-label="トップへ戻る"><?= ti_icon('chevron-up') ?></button>
	</body>
</html>
