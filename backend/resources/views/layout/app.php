<?php
declare(strict_types=1);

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
 */

$pageTitle = (string) ($title ?? '');
$meta = is_array($meta ?? null) ? $meta : [];
$pageSiteName = (string) ($siteName ?? 'ハイウェイラジオ 情報まとめ');
$pageSiteHost = (string) ($siteHost ?? 'highwayradio.cloudfree.jp');
$showTitle = (bool) ($show_title ?? true);

$description = (string) ($meta['description'] ?? '日本全国の高速道路で放送されている「ハイウェイラジオ」の情報をまとめているサイトです。');
$ogImage = (string) ($meta['og_image'] ?? '');
if ($ogImage === '') {
	$ogImage = 'https://' . $pageSiteHost . '/data/img/meta-image.avif';
} elseif (!preg_match('#^https?://#i', $ogImage)) {
	$ogImage = 'https://' . $pageSiteHost . '/' . ltrim($ogImage, '/');
}
$ogUrl = 'https://' . $pageSiteHost . (string) ($_SERVER['REQUEST_URI'] ?? '/');
$headTitle = $pageTitle !== '' ? $pageSiteName . ' | ' . $pageTitle : $pageSiteName;
?>
<!DOCTYPE html>
<html lang="ja">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width,initial-scale=1.0">
		<meta name="site-base" content="<?= e($base) ?>">
		<meta name="site-version" content="<?= e($version) ?>">
		<meta name="view-transition" content="same-origin">
		<link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
		<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
		<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
		<meta name="description" content="<?= e($description) ?>">
		<?php if (!empty($meta['noindex'])): ?>
		<meta name="robots" content="noindex">
		<?php endif; ?>
		<meta name="twitter:card" content="summary_large_image">
		<meta name="site-base" content="<?= e($base) ?>">
		<meta name="twitter:site" content="@hotate_hokudo">
		<meta name="og:url" content="<?= e($ogUrl) ?>">
		<meta name="og:title" content="<?= e($headTitle) ?>">
		<meta name="og:description" content="<?= e($description) ?>">
		<meta name="og:image" content="<?= e($ogImage) ?>">
		<title><?= e($headTitle) ?></title>
		<link rel="icon" href="<?= e(static_url('favicon.ico')) ?>">
		<link rel="apple-touch-icon" href="<?= e(static_url('favicon.ico')) ?>">
		<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
		<?php if ($isDark): ?>
		<link rel="stylesheet" href="<?= e(asset('dark.css')) ?>" id="dark-mode-css" data-turbo-track="reload">
		<?php endif; ?>
		<link rel="stylesheet" href="<?= e(asset('docs.css')) ?>">
		<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono&amp;family=IBM+Plex+Sans+JP&amp;family=Noto+Serif+Hentaigana&amp;family=DotGothic16&amp;display=swap" media="print" onload="this.media='all'">
		<noscript>
			<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono&amp;family=IBM+Plex+Sans+JP&amp;family=Noto+Serif+Hentaigana&amp;family=DotGothic16&amp;display=swap">
			<style>.page-fade{display:none!important;}</style>
		</noscript>
		<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free/css/all.min.css" media="print" onload="this.media='all'">
		<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.css" media="print" onload="this.media='all'">
		<link rel="manifest" href="<?= e(static_url('manifest.webmanifest')) ?>">
		<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.js" defer></script>
		<script type="module" src="<?= e(asset('app.js')) ?>"></script>
<?php if (in_array(($requestPath ?? ""), ["/account/login", "/account/signup"], true)): ?>
		<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
<?php endif; ?>
	</head>
	<body>
		<noscript class="alert error" style="transform: translateX(-50%) translateY(0); opacity: 1;">当サイトでは[JavaScript]を使用しています。ブラウザの設定から[JavaScript]をONにしてください。</noscript>
		<div class="page">
			<?= partial('partials/header') ?>
			<main>
				<?php if ($showTitle && $pageTitle !== ''): ?>
				<h1><?= e($pageTitle) ?></h1>
				<?php endif; ?>
				<?= $content ?>
			</main>
			<?= partial('partials/footer') ?>
		</div>
		<?= partial('partials/modal') ?>
<?php
// ページ固有スクリプト（V1 JS の移植: act.js / account-auth.js / line-editor.js など）
$pageScriptList = [];
if (!empty($page_scripts) && is_array($page_scripts)) {
	$pageScriptList = array_merge($pageScriptList, $page_scripts);
}
if (!empty($legacy_scripts) && is_array($legacy_scripts)) {
	$pageScriptList = array_merge($pageScriptList, $legacy_scripts);
}
// V1 のページ別 JS 読み込み（/account 配下は常に act.js などを読む）に合わせる。
// コントローラが明示指定した場合は重複を除去する。
$requestPathForScripts = (string) ($requestPath ?? '');
if (preg_match('~^/account(?:/|$)~', $requestPathForScripts) === 1) {
	$pageScriptList[] = $base . '/js/act.js';
	if (preg_match('~^/account/(?:login|signup)(?:/|$)~', $requestPathForScripts) === 1) {
		$pageScriptList[] = $base . '/js/account-auth.js';
	}
	if (preg_match('~^/account/(?:survey|check)(?:/|$)~', $requestPathForScripts) === 1) {
		$pageScriptList[] = $base . '/js/line-editor.js';
	}
}
$pageScriptList = array_values(array_unique($pageScriptList));
?>
<?php if ($pageScriptList !== []): ?>
<?php foreach ($pageScriptList as $pageScript): ?>
		<script src="<?= e((string) $pageScript) ?>" defer></script>
<?php endforeach; ?>
<?php endif; ?>
		<button id="back-to-top" class="back-to-top fade-target" aria-label="トップへ戻る"><i class="fa-solid fa-chevron-up"></i></button>
	</body>
</html>
