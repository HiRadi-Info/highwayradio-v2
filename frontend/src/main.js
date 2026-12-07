/**
 * highwayradio-v2 frontend entry point
 *
 * V1 の js/main.js / js/map.js / js/img-overlay.js のうち、フェーズ1で必要な操作だけを
 * Hotwire Turbo 8 向けに再実装したもの。V1 の CSS クラス名・id・data 属性は変えない。
 *
 * - Turbo Drive は import 時に自動で start() される（@hotwired/turbo の dist 末尾で start() を呼ぶ）
 * - 初期化は DOMContentLoaded と turbo:load の両方から呼び、<body> 要素の同一性で二重初期化を防ぐ
 * - turbo:before-cache でページ固有の状態（Leaflet / モーダル / 検索デバウンス）を後始末する
 */
import * as Turbo from "@hotwired/turbo";

// プログレスバーは既定 500ms 後。V2 では 200ms に短縮する。
if (Turbo?.config?.drive) {
	Turbo.config.drive.progressBarDelay = 200;
}
/** Tabler Icons（インラインSVGスプライト）の <svg> を組み立てる。 */
function tiIcon(name, className) {
	const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
	if (!safe) return "";
	const extra = className ? " " + String(className).replace(/[^a-z0-9- ]/gi, "") : "";
	return '<svg class="ti ti-' + safe + extra + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
}


/* 
   ユーティリティ
*/

const base = document.querySelector('meta[name="site-base"]')?.content ?? "";
const meta = document.querySelector(`meta[name="site-is-develop"]`)?.content ?? "0";
const isDevelop = meta === "1" ? true : false;

/** V1 と同じ HTML エスケープ。JS 内で HTML を組み立てるときは必ず通す。 */
function escHtml(value) {
	return String(value ?? "")
		.replace(/&/g, "&amp;")
		.replace(/</g, "&lt;")
		.replace(/>/g, "&gt;")
		.replace(/"/g, "&quot;")
		.replace(/'/g, "&#39;");
}

/** BASE 込みの API URL。 */
function apiUrl(path) {
	return `${base}${path}`;
}

/** 詳細ページ URL（/detail/<道路コード>-<局名>）。道路コードが無い局は UUID にフォールバックする。 */
function detailPath(station) {
	const roadCode = String(station?.road_code ?? "").trim();
	return roadCode !== ""
		? `${base}/detail/${encodeURIComponent(roadCode)}-${encodeURIComponent(station?.name ?? "")}`
		: `${base}/detail/${encodeURIComponent(station?.id ?? "")}`;
}

/** テーマ cookie（V1 と同じ isDark=true/false）。サーバーが dark.css を出し分ける。 */
function getThemeCookie() {
	const match = document.cookie.match(/(?:^|;\s*)isDark=([^;]+)/);
	return match ? match[1] : null;
}

function setThemeCookie(isDark) {
	const value = isDark ? "true" : "false";
	const maxAge = 365 * 24 * 60 * 60;
	document.cookie = `isDark=${value}; path=/; max-age=${maxAge}; SameSite=Lax`;
}

/* 
   アラート・モーダル（V1 js/main.js の showAlert / modalControl 相当）
*/

function showAlert(message, type = "error", bottom = false, always = false) {
	const existingAlert = document.querySelector(".alert");
	if (existingAlert) existingAlert.remove();

	const alert = document.createElement("div");
	alert.className = `alert ${type} ${bottom ? "bottom" : ""}`;
	alert.innerHTML = message;

	if (always) {
		const closeBtn = document.createElement("span");
		closeBtn.innerHTML = "✕";
		closeBtn.style.cssText = "margin-left:12px;cursor:pointer;font-weight:bold;opacity:.7;";
		closeBtn.onclick = () => {
			alert.style.transform = bottom ? "translateX(-50%) translateY(100px)" : "translateX(-50%) translateY(-100px)";
			alert.style.opacity = "0";
			window.setTimeout(() => alert.remove(), 300);
		};
		alert.appendChild(closeBtn);
	}

	document.body.appendChild(alert);

	window.setTimeout(() => {
		alert.classList.add("show");
		alert.style.transform = "translateX(-50%) translateY(0)";
		alert.style.opacity = "1";
	}, 50);

	if (!always) {
		window.setTimeout(() => {
			alert.style.transform = bottom ? "translateX(-50%) translateY(100px)" : "translateX(-50%) translateY(-100px)";
			alert.style.opacity = "0";
			window.setTimeout(() => alert.remove(), 300);
		}, 3000);
	}
}

/** モーダルのトグル input（V1 と同じ input#modal-terms 方式）。 */
function modalToggleElement() {
	return document.querySelector("#modal-terms, .modal-toggle");
}

/**
 * モーダルを開閉する（V1 modalControl）。
 * V1 と同じく input.modal-toggle の checked と CSS の兄弟セレクタで表示を制御する。
 */
function modalControl(show, title = "", body = "", loading = false, closable = true) {
	const toggle = modalToggleElement();
	if (!toggle) return;
	toggle.checked = !!show;
	if (!show) return;

	if (document.fullscreenElement) {
		document.exitFullscreen().catch(() => {});
	}

	const modal = document.querySelector(".modal");
	if (!modal) return;

	const titleEl = modal.querySelector(".modal-title");
	if (titleEl) titleEl.textContent = title;
	const bodyEl = modal.querySelector(".modal-body");
	if (bodyEl) bodyEl.innerHTML = body;

	// closable=false のときは×ボタン・背景クリックで閉じない（進行中モーダル）
	modal.classList.toggle("modal-locked", !closable);

	const loadingEl = modal.querySelector('[data-loading="modal-header"]');
	if (loadingEl) loadingEl.style.display = loading ? "" : "none";
}

/* 
   アカウント / 設定メニューのポップオーバー
   （モーダルではなく、押したボタンの下に縦長のパネルを出す）
*/

let activeMenuPopover = null;
let activeMenuAnchor = null;
let accountMenuState = null;
let accountMenuDragId = null;
let accountMenuDragOver = null;

function closeMenuPopover() {
	if (activeMenuPopover) {
		activeMenuPopover.remove();
	}
	activeMenuPopover = null;
	activeMenuAnchor = null;
	accountMenuState = null;
	cleanupAccountMenuDrag();
}

function positionMenuPopover(popover, anchor) {
	if (!popover || !anchor || !anchor.isConnected) {
		closeMenuPopover();
		return;
	}
	const vw = window.innerWidth;
	const vh = window.innerHeight;
	const margin = 6;

	// ---------- モバイル: 画面中央にモーダル表示 ----------
	if (vw <= 640) {
		popover.style.left = "50%";
		popover.style.right = "auto";
		popover.style.top = "50%";
		popover.style.bottom = "auto";
		popover.style.transform = "translate(-50%, -50%)";
		popover.style.width = Math.min(360, vw - 20) + "px";
		popover.style.maxWidth = "calc(100vw - 20px)";
		popover.style.maxHeight = "calc(100vh - 40px)";
		popover.style.borderRadius = "16px";
		return;
	}

	// ---------- デスクトップ: 従来通りボタン下にドロップダウン ----------
	const rect = anchor.getBoundingClientRect();
	popover.style.transform = "";               // ← モバイル用の transform を解除
	popover.style.borderRadius = "";

	const width = Math.min(340, vw - margin * 2);
	popover.style.width = width + "px";
	popover.style.maxWidth = "";

	let left;
	if (rect.width > width + margin * 2) {
		left = rect.left + (rect.width - width) / 2;
	} else if (rect.left + width <= vw - margin) {
		left = rect.left;
	} else {
		left = rect.right - width;
	}
	left = Math.max(margin, Math.min(left, vw - width - margin));

	const top = rect.bottom + margin;
	popover.style.top = top + "px";
	popover.style.bottom = "auto";
	popover.style.left = left + "px";
	popover.style.right = "auto";
	popover.style.maxHeight = Math.max(180, vh - top - margin) + "px";
}

function openMenuPopover(anchor, title, body) {
	if (!anchor) return;
	closeMenuPopover();
	const popover = document.createElement("div");
	popover.className = "menu-popover";
	popover.setAttribute("role", "dialog");
	popover.setAttribute("aria-label", title);
	/* html */
	popover.innerHTML = `<div class="menu-popover-head"><span>${escHtml(title)}</span><button type="button" class="menu-popover-close" aria-label="閉じる">${tiIcon("x")}</button></div><div class="menu-popover-body">${body}</div>`;
	document.body.appendChild(popover);
	activeMenuPopover = popover;
	activeMenuAnchor = anchor;
	positionMenuPopover(popover, anchor);
	popover.querySelector(".menu-popover-close")?.addEventListener("click", (event) => {
		event.preventDefault();
		closeMenuPopover();
	});
	requestAnimationFrame(() => positionMenuPopover(popover, anchor));
}

document.addEventListener("click", (event) => {
	if (!activeMenuPopover) return;
	const target = event.target;
	if (!(target instanceof Element)) return;
	if (activeMenuPopover.contains(target)) return;
	if (target.closest('[data-btn="actMenu"], [data-btn="settingMenu"], [data-btn="notificationMenu"]')) return;
	closeMenuPopover();
});

document.addEventListener("keydown", (event) => {
	if (event.key === "Escape") closeMenuPopover();
});

window.addEventListener("resize", () => {
	if (activeMenuPopover && activeMenuAnchor) positionMenuPopover(activeMenuPopover, activeMenuAnchor);
});

window.addEventListener("scroll", () => {
	if (activeMenuPopover && activeMenuAnchor) positionMenuPopover(activeMenuPopover, activeMenuAnchor);
}, true);

document.addEventListener("turbo:before-render", closeMenuPopover);

/** OK / キャンセルの確認モーダル（V1 modalConfirm 相当）。 */
function modalConfirm(title = "", body = "", autoClose = true) {
	if (document.fullscreenElement) {
		document.exitFullscreen().catch(() => {});
	}
	return new Promise((resolve) => {
		modalControl(true, title, /* html */ `
			<div style="text-align:center;">
				${body}
				<hr>
				<button class="btn outline" data-modal="1">OK</button>
				<button class="btn light" data-modal="0">キャンセル</button>
			</div>
		`);

		document.querySelector('[data-modal="1"]')?.addEventListener("click", () => {
			if (autoClose) modalControl(false);
			resolve(true);
		});
		document.querySelector('[data-modal="0"]')?.addEventListener("click", () => {
			if (autoClose) modalControl(false);
			resolve(false);
		});
	});
}

/**
 * ログアウト（確認モーダル → API → 完了表示 → ログイン画面）。
 * GET /account/logout は廃止し、ログアウトは POST /api/act/logout のみ。
 */
async function handleLogout() {
	closeMenuPopover();
	const ok = await modalConfirm("ログアウト","<p>アカウントからログアウトしますか？</p>");
	if(!ok) return;

	modalControl(true,"ログアウト",/* html */ `<p style="text-align:center;">ログアウトしています…</p>`,true,false);
	try {
		const response = await fetch(`${base}/api/act/logout`,{
			method: "POST",
			headers: { "Content-Type": "application/json" },
			credentials: "same-origin",
			body: "{}",
		});
		const json = await response.json().catch(() => null);
		if(!response.ok || !json?.status) {
			throw new Error(`HTTP ${response.status}`);
		}
		
		const isAccountPath = /^\/account(\/|$)/.test(location.pathname);

		modalControl(true,"ログアウト",/* html */ `
			<div style="text-align:center;">
				<p>ログアウトしました。またのお越しをお待ちしております。</p>
			</div>
		`,false,!isAccountPath);
		if(isAccountPath) {
			window.setTimeout(() => {
				// V2 のログイン画面は /account/login（/login は存在しない）
				location.href = `${base}/account/login`;
			},1000);
		}
	} catch(error) {
		console.error(error);
		modalControl(false);
		showAlert("ログアウトに失敗しました","error");
	}
}

/** フッター等で使うバージョン表記（V1 と同じ「Ver x.y.z+--MAIN_JS」形式）。layout の meta から読む。 */
function siteVersionLabel() {
	const version = (document.querySelector('meta[name="site-version"]')?.content ?? "").trim();
	return version !== "" ? `Ver ${version}+--MAIN_JS` : "ハイウェイラジオ 情報まとめ V2";
}

/** Windows アプリ（WebView2 ホスト）内で動いているか。ホストが APP_INFO_WEBVIEW を注入する。 */
function isWindowsAppWebView() {
	return typeof window.APP_INFO_WEBVIEW !== "undefined";
}

/** Windows アプリのネイティブホストへメッセージを送る。 */
function postToWindowsApp(message) {
	window.chrome?.webview?.postMessage(message);
}

/** Windows アプリの状態通知（メッセージ・appinfochange）を設定のスイッチへ反映する。 */
function applyWindowsAppState(detail) {
	if (!detail) return;
	const shortcut = document.querySelector(".shortcut-checkbox");
	if (shortcut instanceof HTMLInputElement && typeof detail.shortcut === "boolean") {
		shortcut.checked = detail.shortcut;
	}
	const autoStart = document.querySelector(".autostart-checkbox");
	if (autoStart instanceof HTMLInputElement && typeof detail.autoStart === "boolean") {
		autoStart.checked = detail.autoStart;
	}
}

// ネイティブホストからの応答（モジュール読み込み時に1回だけ登録し、Turbo 遷移で重複させない）
window.chrome?.webview?.addEventListener("message", (event) => {
	const message = String(event.data ?? "");

	if (message === "shortcut:failed") {
		showAlert("ショートカットキーの登録に失敗しました。他のアプリと競合している可能性があります。", "error");
		applyWindowsAppState({ shortcut: false });
	} else if (message === "shortcut:true" || message === "shortcut:false") {
		applyWindowsAppState({ shortcut: message === "shortcut:true" });
	} else if (message === "autostart:failed") {
		showAlert("自動起動の設定に失敗しました。", "error");
		applyWindowsAppState({ autoStart: false });
	} else if (message === "autostart:true" || message === "autostart:false") {
		applyWindowsAppState({ autoStart: message === "autostart:true" });
	}
});

// ネイティブホストは状態変更後に APP_INFO_WEBVIEW を再代入し、appinfochange を発火する
window.addEventListener("appinfochange", (event) => {
	applyWindowsAppState(event.detail);
});

/** 設定メニュー（ダークモード切替）。cookie を書いて再読み込みし、サーバーに dark.css を出させる。 */
function openSettingsMenu(anchor) {
	const isDark = getThemeCookie() === "true";
	const isWebView = isWindowsAppWebView();
	const appInfo = isWebView ? window.APP_INFO_WEBVIEW : null;
	const shortcutOn = appInfo?.shortcut === true;
	const autoStartOn = appInfo?.autoStart === true;
	openMenuPopover(anchor, "設定", /* html */ `
		<div class="toggle-container">
			<label class="toggle">
				<input type="checkbox" class="darkmode-checkbox" ${isDark ? "checked" : ""}>
				<span class="slider"></span>
			</label>
			<span>ダークモード</span>
		</div>
		${isWebView ? /* html */ `
		<div class="toggle-container">
			<label class="toggle">
				<input type="checkbox" class="shortcut-checkbox" ${shortcutOn ? "checked" : ""}>
				<span class="slider"></span>
			</label>
			<span>ショートカットキー（Ctrl+Shift+H）</span>
		</div>
		<div class="toggle-container">
			<label class="toggle">
				<input type="checkbox" class="autostart-checkbox" ${autoStartOn ? "checked" : ""}>
				<span class="slider"></span>
			</label>
			<span>Windows 起動時に自動起動</span>
		</div>
		` : ""}
		<hr>
		<button class="btn yellow" data-btn="cache-manager">${tiIcon("database")} キャッシュ管理</button>
		<button class="btn red" data-btn="remove-latlng">${tiIcon("trash")} 地図移動データの削除</button>
		${isDevelop ? /* html */ `<button class="btn light" data-btn="show-modal-warning">利用上の注意</button>` : ""}
		<pre>${escHtml(siteVersionLabel())}${isWebView ? /* html */ ` <a href="#" data-btn="check-app-version" style="white-space:nowrap">アプリバージョンを確認</a>` : ""}</pre>
	`);
}

/* 
   設定: キャッシュ管理
   Service Worker（public_html/sw.js）が保存した画像・音声の一覧を表示し、
   プレビュー・個別削除・全削除を行う。
*/

const MEDIA_CACHE_TIMEOUT = 15000;
let cacheManagerState = null;

/** バイト数を読みやすい単位にする。 */
function formatCacheSize(bytes) {
	if (!Number.isFinite(bytes) || bytes <= 0) return "";
	if (bytes < 1024) return bytes + " B";
	if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + " KB";
	if (bytes < 1024 * 1024 * 1024) return (bytes / 1024 / 1024).toFixed(1) + " MB";
	return (bytes / 1024 / 1024 / 1024).toFixed(1) + " GB";
}

/** メディアキャッシュ用 Service Worker を登録する（初回のみ）。 */
let mediaCacheWorkerRegistered = false;
function registerMediaCacheWorker() {
	if (mediaCacheWorkerRegistered) return;
	if (!("serviceWorker" in navigator)) return;
	if (location.protocol !== "http:" && location.protocol !== "https:") return;
	mediaCacheWorkerRegistered = true;

	// 初回インストール時の controllerchange(clients.claim 由来)は通知しない
	let isFirstInstall = !navigator.serviceWorker.controller;
	let updateNotified = false;

	navigator.serviceWorker.addEventListener("controllerchange", () => {
		if (isFirstInstall) {
			isFirstInstall = false;
			return;
		}
		if (updateNotified) return;
		updateNotified = true;
		showAlert("Service Workerが更新されました。ページを再読み込みすると最新の状態になります。","info");
	});

	navigator.serviceWorker
		.register(base + "/sw.js", { scope: base + "/", updateViaCache: "none" })
		.then((registration) => {
			const checkUpdate = () => registration.update().catch(() => {});

			// 開きっぱなしのタブ対策：1時間ごと + タブに戻ってきたときに確認
			setInterval(checkUpdate, 60 * 60 * 1000);
			document.addEventListener("visibilitychange", () => {
				if (document.visibilityState === "visible") checkUpdate();
			});
		})
		.catch((error) => {
			// 登録できない環境（プライベートモード等）でもサイト自体は動作させる
			console.warn("[cache] Service Worker を登録できませんでした", error);
		});
}

/** 現在有効なメディアキャッシュ用 Service Worker（未登録なら登録して待つ）。 */
async function mediaCacheWorker() {
	if (!("serviceWorker" in navigator)) return null;
	let registration = null;
	try {
		registration = await navigator.serviceWorker.getRegistration(base + "/");
	} catch (error) {
		registration = null;
	}
	if (!registration) {
		registerMediaCacheWorker();
		registration = await Promise.race([
			navigator.serviceWorker.ready,
			new Promise((resolve) => window.setTimeout(() => resolve(null), 5000)),
		]);
	}
	if (!registration) return null;
	return registration.active ?? registration.waiting ?? null;
}

/** Service Worker へ要求を送り、MessageChannel で応答を受け取る。 */
async function mediaCacheRequest(type, payload = {}) {
	const worker = await mediaCacheWorker();
	if (!worker) throw new Error("service worker is not active");
	return new Promise((resolve, reject) => {
		const channel = new MessageChannel();
		const timer = window.setTimeout(() => {
			channel.port1.close();
			reject(new Error("service worker response timeout"));
		}, MEDIA_CACHE_TIMEOUT);
		channel.port1.onmessage = (event) => {
			window.clearTimeout(timer);
			channel.port1.close();
			resolve(event.data);
		};
		try {
			worker.postMessage(Object.assign({ type }, payload), [channel.port2]);
		} catch (error) {
			window.clearTimeout(timer);
			reject(error);
		}
	});
}

function cacheManagerFileName(url) {
	try {
		const parsed = new URL(url);
		const segments = parsed.pathname.split("/").filter(Boolean);
		const name = segments.length > 0 ? decodeURIComponent(segments[segments.length - 1]) : "";
		return name !== "" ? name : parsed.host;
	} catch (error) {
		return String(url);
	}
}

function cacheManagerItemHtml(item, index) {
	const kind = item.kind === "audio" ? "audio" : "image";
	const kindLabel = kind === "audio" ? "音声" : "画像";
	const icon = tiIcon(kind === "audio" ? "file-music" : "photo");
	const meta = [];
	if (item.host) meta.push(item.host);
	const sizeText = formatCacheSize(Number(item.size));
	if (sizeText !== "") meta.push(sizeText);
	const metaText = meta.length > 0 ? kindLabel + " ・ " + meta.join(" ・ ") : kindLabel;
	const lines = [];
	lines.push(/* html */ `<div class="cache-manager-item" data-cache-index="${index}">`);
	lines.push(/* html */ `<span class="cache-manager-kind">${icon}</span>`);
	lines.push(/* html */ `<div class="cache-manager-info">`);
	lines.push(/* html */ `<span class="cache-manager-name" title="${escHtml(item.url)}">${escHtml(item.name)}</span>`);
	lines.push(/* html */ `<span class="cache-manager-meta">${escHtml(metaText)}</span>`);
	lines.push(/* html */ `<div class="cache-manager-preview" hidden></div>`);
	lines.push(/* html */ `</div>`);
	lines.push(/* html */ `<div class="cache-manager-actions">`);
	lines.push(/* html */ `<button type="button" class="btn light small" data-cache-action="preview" data-cache-index="${index}"><span data-cache-preview-label>${tiIcon("eye")} プレビュー</span></button>`);
	lines.push(/* html */ `<button type="button" class="btn red small" data-cache-action="delete" data-cache-index="${index}">${tiIcon("trash")} 削除</button>`);
	lines.push(/* html */ `</div>`);
	lines.push(/* html */ `</div>`);
	return lines.join("");
}

function cacheManagerBodyHtml(state) {
	const items = Array.isArray(state?.items) ? state.items : [];
	let totalSize = 0;
	items.forEach((item) => {
		const size = Number(item.size);
		if (Number.isFinite(size) && size > 0) totalSize += size;
	});
	const rows = items.map(cacheManagerItemHtml).join("");
	const lines = [];
	lines.push(/* html */ `<div class="cache-manager">`);
	lines.push(/* html */ `<div class="cache-manager-summary"><span class="cache-manager-count">${items.length} 件</span>${totalSize > 0 ? /* html */ `<span class="cache-manager-total">合計 ${escHtml(formatCacheSize(totalSize))}</span>` : ""}</div>`);
	lines.push(/* html */ `<div class="cache-manager-toolbar">`);
	lines.push(/* html */ `<button type="button" class="btn red small" data-cache-action="clear"${items.length === 0 ? " disabled" : ""}>${tiIcon("trash")} すべて削除</button>`);
	lines.push(/* html */ `<button type="button" class="btn light small" data-cache-action="reload">${tiIcon("refresh")} 更新</button>`);
	lines.push(/* html */ `</div>`);
	lines.push(/* html */ `<div class="cache-manager-confirm" hidden><span>キャッシュしたファイルをすべて削除しますか？</span><button type="button" class="btn red small" data-cache-action="clear-confirm">${tiIcon("trash")} 削除する</button><button type="button" class="btn light small" data-cache-action="clear-cancel">キャンセル</button></div>`);
	if (items.length === 0) {
		lines.push(/* html */ `<div class="cache-manager-empty">${tiIcon("database")} キャッシュされたファイルはありません。</div>`);
	} else {
		lines.push(/* html */ `<div class="cache-manager-list">${rows}</div>`);
	}
	lines.push(/* html */ `<p class="cache-manager-note">${tiIcon("info-circle")} 画像と音声は表示・再生したときに自動でキャッシュされます。削除したファイルは次回の表示・再生時に再取得します。</p>`);
	lines.push(/* html */ `</div>`);
	return lines.join("");
}

function cacheManagerPreviewNode(item) {
	let parsed;
	try {
		parsed = new URL(item.url);
	} catch (error) {
		return null;
	}
	if (parsed.protocol !== "http:" && parsed.protocol !== "https:") return null;

	const wrap = document.createElement("div");
	wrap.className = "cache-manager-preview-inner";
	if (item.kind === "audio") {
		const audio = document.createElement("audio");
		audio.controls = true;
		audio.preload = "metadata";
		audio.className = "cache-manager-audio";
		audio.src = parsed.href;
		wrap.appendChild(audio);
	} else {
		const image = document.createElement("img");
		image.className = "cache-manager-image";
		image.loading = "lazy";
		image.alt = String(item.name ?? "");
		image.src = parsed.href;
		image.addEventListener("error", () => {
			wrap.textContent = "プレビューを表示できませんでした。";
			wrap.classList.add("cache-manager-preview-error");
		});
		wrap.appendChild(image);
	}
	return wrap;
}

/** モーダルを開いてキャッシュ一覧を表示する。 */
async function openCacheManager() {
	closeMenuPopover();

	if (!("serviceWorker" in navigator) || !("caches" in window)) {
		showAlert("この環境ではキャッシュ管理を利用できません", "error");
		return;
	}

	modalControl(true, "キャッシュ管理", /* html */ `<p class="cache-manager-loading">${tiIcon("loader")} キャッシュ情報を読み込んでいます…</p>`, true, true);
	cacheManagerState = { items: [] };

	let result = null;
	try {
		result = await mediaCacheRequest("CACHE_LIST");
	} catch (error) {
		console.warn("[cache] キャッシュ一覧の取得に失敗しました", error);
	}

	if (!result || result.type !== "CACHE_LIST_RESULT") {
		cacheManagerState = null;
		modalControl(true, "キャッシュ管理", /* html */ `<div class="alert2 warning">${tiIcon("alert-triangle")} キャッシュ情報を取得できませんでした。Service Worker の準備ができていない可能性があります。ページを再読み込みしてからもう一度お試しください。</div>`, false, true);
		return;
	}

	cacheManagerState = { items: Array.isArray(result.items) ? result.items : [] };
	modalControl(true, "キャッシュ管理", cacheManagerBodyHtml(cacheManagerState), false, true);
}

/** 一覧を再描画する。 */
function renderCacheManager() {
	if (!cacheManagerState) return;
	modalControl(true, "キャッシュ管理", cacheManagerBodyHtml(cacheManagerState), false, true);
}

/** モーダル内のボタン操作を処理する。 */
async function handleCacheManagerAction(action, button) {
	const state = cacheManagerState;
	if (!state) return;
	const index = Number(button.dataset.cacheIndex ?? "-1");

	if (action === "reload") {
		openCacheManager();
		return;
	}

	if (action === "clear") {
		const box = document.querySelector(".cache-manager-confirm");
		if (box) box.hidden = false;
		return;
	}

	if (action === "clear-cancel") {
		const box = document.querySelector(".cache-manager-confirm");
		if (box) box.hidden = true;
		return;
	}

	if (action === "clear-confirm") {
		const box = document.querySelector(".cache-manager-confirm");
		box?.querySelectorAll("button").forEach((el) => { el.disabled = true; });
		try {
			const result = await mediaCacheRequest("CACHE_CLEAR");
			if (!result || result.ok !== true) throw new Error("clear failed");
			state.items = [];
			renderCacheManager();
			showAlert("キャッシュをすべて削除しました", "success", true);
		} catch (error) {
			console.warn("[cache] キャッシュの削除に失敗しました", error);
			showAlert("キャッシュを削除できませんでした", "error");
			if (box) box.hidden = true;
			renderCacheManager();
		}
		return;
	}

	const item = state.items[index];
	if (!item) return;

	if (action === "preview") {
		const itemEl = document.querySelector('.cache-manager-item[data-cache-index="' + index + '"]');
		const preview = itemEl?.querySelector(".cache-manager-preview");
		const label = button.querySelector("[data-cache-preview-label]");
		if (!preview) return;

		// ほかのプレビューは閉じる
		document.querySelectorAll(".cache-manager-item").forEach((el) => {
			if (el === itemEl) return;
			const other = el.querySelector(".cache-manager-preview");
			if (other) {
				other.hidden = true;
				other.innerHTML = "";
			}
			const otherLabel = el.querySelector("[data-cache-preview-label]");
			if (otherLabel) otherLabel.innerHTML = tiIcon("eye") + " プレビュー";
		});

		if (preview.hidden) {
			preview.innerHTML = "";
			const node = cacheManagerPreviewNode(item);
			if (node) preview.appendChild(node);
			preview.hidden = false;
			if (label) label.innerHTML = tiIcon("x") + " 閉じる";
		} else {
			preview.hidden = true;
			preview.innerHTML = "";
			if (label) label.innerHTML = tiIcon("eye") + " プレビュー";
		}
		return;
	}

	if (action === "delete") {
		button.disabled = true;
		try {
			const result = await mediaCacheRequest("CACHE_DELETE", { url: item.url });
			if (!result || result.ok !== true) throw new Error("delete failed");
			state.items = state.items.filter((_, i) => i !== index);
			renderCacheManager();
			showAlert("キャッシュを削除しました", "success", true);
		} catch (error) {
			console.warn("[cache] キャッシュの削除に失敗しました", error);
			showAlert("キャッシュを削除できませんでした", "error");
			button.disabled = false;
		}
	}
}

/* 
   アカウントメニューのカスタマイズ
   （カタログから select で追加し、ドラッグ / 矢印 / 削除で並べ替え）
*/

const ACCOUNT_MENU_API = "/api/act/account-menu";

let accountMenuSaveQueue = Promise.resolve();

function accountMenuIcon(icon) {
	return tiIcon(icon);
}

function accountMenuCatalogItem(state, id) {
	return state.catalogById.get(id) ?? null;
}

function accountMenuHomeTileHtml(state) {
	if (state.editMode) {
		return /* html */ `<div class="tile account-menu-fixed"><h3>${tiIcon("user")} アカウントホームへ <span class="account-menu-lock" title="このボタンは固定です">${tiIcon("lock")}</span></h3></div>`;
	}
	return /* html */ `<a href="${escHtml(base)}/account" class="tile account-menu-fixed"><h3>${tiIcon("user")} アカウントホームへ</h3></a>`;
}

function accountMenuNormalTileHtml(item) {
	const heading = /* html */ `<h3>${accountMenuIcon(item.icon)} ${escHtml(item.label)}</h3>`;
	const badge = item.badge
		? /* html */ `<span class="tile-badge is-dot" aria-label="新着があります" title="新着があります"></span>`
		: "";
	if (item.action === "logout") {
		return /* html */ `<button type="button" class="tile logout" data-btn="logout">${heading}</button>`;
	}
	return /* html */ `<a href="${escHtml(item.href)}" class="tile">${heading}${badge}</a>`;
}

function accountMenuEditRowHtml(state, id, index) {
	const item = accountMenuCatalogItem(state, id);
	if (!item) return "";
	const isFirst = index === 0;
	const isLast = index === state.items.length - 1;
	const tools = [];
	tools.push(/* html */ `<button type="button" class="account-menu-tool" data-amenu-action="up" aria-label="上へ移動" title="上へ移動"${isFirst ? " disabled" : ""}>${tiIcon("arrow-up")}</button>`);
	tools.push(/* html */ `<button type="button" class="account-menu-tool" data-amenu-action="down" aria-label="下へ移動" title="下へ移動"${isLast ? " disabled" : ""}>${tiIcon("arrow-down")}</button>`);
	tools.push(/* html */ `<button type="button" class="account-menu-tool account-menu-tool-danger" data-amenu-action="delete" aria-label="このボタンを削除" title="このボタンを削除">${tiIcon("trash")}</button>`);
	const lines = [];
	lines.push(/* html */ `<div class="tile account-menu-item" draggable="true" data-amenu-id="${escHtml(id)}">`);
	lines.push(/* html */ `<div class="account-menu-item-head"><span class="account-menu-grip" aria-hidden="true">${tiIcon("grip-vertical")}</span><h3>${accountMenuIcon(item.icon)} ${escHtml(item.label)}</h3></div>`);
	lines.push(/* html */ `<div class="account-menu-item-tools">${tools.join("")}</div>`);
	lines.push(/* html */ `</div>`);
	return lines.join("");
}

function accountMenuAddRowHtml(state) {
	const available = state.catalog.filter(function (item) {
		return state.items.indexOf(item.id) < 0;
	});
	const options = [/* html */ `<option value="">メニューを選択...</option>`];
	available.forEach(function (item) {
		options.push(/* html */ `<option value="${escHtml(item.id)}">${escHtml(item.label)}</option>`);
	});
	const disabled = available.length === 0;
	const lines = [];
	lines.push(/* html */ `<div class="account-menu-add-row">`);
	lines.push(/* html */ `<select class="input small" data-amenu-select aria-label="追加するメニュー"${disabled ? " disabled" : ""}>${options.join("")}</select>`);
	lines.push(/* html */ `<button type="button" class="btn small blue" data-amenu-action="add"${disabled ? " disabled" : ""}>${tiIcon("plus")} 追加</button>`);
	lines.push(/* html */ `</div>`);
	if (disabled) {
		lines.push(/* html */ `<p class="account-menu-note">追加できるメニューはすべて追加済みです。</p>`);
	}
	return lines.join("");
}

function accountMenuBodyHtml(state) {
	const user = state.user;
	const roleMap = {
		4: ["管理者", "crown"],
		3: ["モデレーター", "shield-half"],
		2: ["データ検査者", "flask"],
		1: ["情報提供者", "news"],
		0: ["利用者", "user"],
	};
	const role = roleMap[Number(user.role)] ?? roleMap[0];
	const statusLabel = {
		"-2": "BAN",
		"-1": "警告",
		"0": "利用中",
		"1": "未認証",
	}[String(user.status)] ?? "不明";
	const lines = [];
	if (state.totpPending) {
		lines.push(/* html */ `<div class="alert2 warning" style="text-align:left;">${tiIcon("shield-half")} 二要素認証が未完了です。認証を完了するまで、コメントの投稿など一部の機能はご利用いただけません。<a href="${escHtml(base)}/account/totp" class="btn blue" style="display:block;margin-top:8px;">${tiIcon("shield-half")} 認証を完了する</a></div>`);
	}
	lines.push(/* html */ `<div style="text-align:center;"><img src="${escHtml(base)}/api/act/img?id=${encodeURIComponent(String(user.user_id ?? ""))}" style="width:64px;height:64px;border-radius:50%;" alt="${escHtml(String(user.name ?? ""))}"><h3>${escHtml(String(user.name ?? ""))}</h3>${tiIcon(role[1])} ${escHtml(role[0])}<br>${tiIcon("coins")} ${escHtml(String(user.point ?? 0))} pt<br>${tiIcon("info-circle")} ${escHtml(statusLabel)}<br></div>`);
	lines.push(/* html */ `<hr>`);
	lines.push(/* html */ `<div class="account-menu-editbar">`);
	if (state.editMode) {
		lines.push(/* html */ `<span class="account-menu-editbar-title">${tiIcon("pencil")} メニューを編集</span>`);
		lines.push(/* html */ `<button type="button" class="btn small green account-menu-done" data-amenu-action="done">${tiIcon("check")} 完了</button>`);
	} else {
		lines.push(/* html */ `<button type="button" class="btn small account-menu-edit-btn" data-amenu-action="edit" aria-label="メニューを編集" title="メニューを編集">${tiIcon("pencil")}</button>`);
	}
	lines.push(/* html */ `</div>`);
	if (state.catalog.length === 0) {
		lines.push(/* html */ `<p class="account-menu-error" role="alert">${tiIcon("alert-circle")} メニュー項目を読み込めませんでした。ページを再読み込みしてください。</p>`);
	}
	if (state.editMode && state.catalog.length > 0) {
		lines.push(/* html */ `<p class="account-menu-edit-hint">${tiIcon("info-circle")} 追加したいメニューを選んで「追加」を押してください。追加済みのボタンはドラッグ・矢印・削除で並べ替え・削除できます。</p>`);
		lines.push(accountMenuAddRowHtml(state));
	}
	lines.push(/* html */ `<div class="tile-container${state.editMode ? " is-editing" : ""}">`);
	lines.push(accountMenuHomeTileHtml(state));
	if (state.editMode) {
		if (state.items.length === 0) {
			lines.push(/* html */ `<p class="account-menu-empty">${state.catalog.length > 0 ? "追加されたボタンはありません。上の選択欄から追加してください。" : "追加できるメニューがありません。"}</p>`);
		} else {
			state.items.forEach(function (id, index) {
				lines.push(accountMenuEditRowHtml(state, id, index));
			});
		}
	} else {
		state.items.forEach(function (id) {
			const item = accountMenuCatalogItem(state, id);
			if (item) {
				lines.push(accountMenuNormalTileHtml(item));
			}
		});
	}
	lines.push(/* html */ `</div>`);
	if (state.editMode) {
		lines.push(/* html */ `<div class="account-menu-toolbar"><button type="button" class="btn light" data-amenu-action="reset">${tiIcon("arrow-back-up")} 既定に戻す</button></div>`);
	}
	return lines.join("");
}

function renderAccountMenu(state) {
	const popover = activeMenuPopover;
	if (!popover) return;
	const body = popover.querySelector(".menu-popover-body");
	if (!body) return;
	const scrollTop = body.scrollTop;
	body.innerHTML = accountMenuBodyHtml(state);
	body.scrollTop = scrollTop;
}

/** サーバーから返るカタログを検証する（表示名・アイコン・リンク先は固定値）。 */
function normalizeAccountMenuCatalog(raw) {
	if (!Array.isArray(raw)) return [];
	const catalog = [];
	const seen = new Set();
	raw.forEach(function (item) {
		if (!item || typeof item !== "object") return;
		const id = String(item.id ?? "");
		const label = String(item.label ?? "");
		const icon = String(item.icon ?? "");
		const action = item.action === "logout" ? "logout" : "";
		const href = action === "logout" ? "" : String(item.href ?? "");
		const badge = item.badge === true;
		if (id === "" || seen.has(id) || label === "" || !/^[a-z0-9-]{1,40}$/.test(icon)) return;
		if (action !== "logout" && href.charAt(0) !== "/") return;
		seen.add(id);
		catalog.push({ id: id, label: label, icon: icon, href: href, action: action, badge: badge });
	});
	return catalog;
}

/** 保存済み ID 配列を、カタログに存在する ID だけに絞る。 */
function normalizeAccountMenuIds(raw, catalogById) {
	if (!Array.isArray(raw)) return [];
	const ids = [];
	raw.forEach(function (value) {
		const id = String(value ?? "");
		if (id !== "" && catalogById.has(id) && ids.indexOf(id) < 0) {
			ids.push(id);
		}
	});
	return ids;
}

/** 保存は直列化する（連続操作で順序が入れ替わらないようにする）。 */
function queueAccountMenuSave(state) {
	const payload = JSON.stringify({ items: state.items.slice() });
	accountMenuSaveQueue = accountMenuSaveQueue.then(function () {
		return fetch(base + ACCOUNT_MENU_API, {
			method: "PUT",
			headers: { "Content-Type": "application/json" },
			credentials: "same-origin",
			body: payload,
		}).then(function (response) {
			return response.json().catch(function () {
				return null;
			}).then(function (json) {
				if (!response.ok || !json || json.status !== true) {
					throw new Error("HTTP " + response.status);
				}
				return true;
			});
		});
	}).catch(function (error) {
		console.error(error);
		showAlert("アカウントメニューの保存に失敗しました。");
		return false;
	});
	return accountMenuSaveQueue;
}

async function handleAccountMenuAction(action,button) {
	const state = accountMenuState;
	if(!state) return;

	if(action === "edit") {
		state.editMode = true;
		renderAccountMenu(state);
		return;
	}
	if(action === "done") {
		state.editMode = false;
		renderAccountMenu(state);
		return;
	}
	if(action === "add") {
		const select = activeMenuPopover?.querySelector("[data-amenu-select]");
		if (!(select instanceof HTMLSelectElement)) return;
		const id = select.value;
		if (id === "" || state.items.indexOf(id) >= 0 || !state.catalogById.has(id)) return;
		state.items.push(id);
		renderAccountMenu(state);
		await queueAccountMenuSave(state);
		return;
	}
	if(action === "reset") {
		if(!await modalConfirm("確認",/* html */ `
			<p style="text-align: center;">アカウントメニューを既定に戻しますか？</p>
		`)) return;

		state.items = state.defaults.slice();
		renderAccountMenu(state);
		await queueAccountMenuSave(state);
		return;
	}

	const row = button.closest("[data-amenu-id]");
	const id = row?.dataset.amenuId ?? "";
	const index = state.items.indexOf(id);
	if(index < 0) return;

	if(action === "up" || action === "down") {
		const next = index + (action === "up" ? -1 : 1);
		if(next < 0 || next >= state.items.length) return;

		const moved = state.items.splice(index,1)[0];
		state.items.splice(next,0,moved);
		renderAccountMenu(state);
		await queueAccountMenuSave(state);
		return;
	}
	if(action === "delete") {
		state.items.splice(index, 1);
		renderAccountMenu(state);
		await queueAccountMenuSave(state);
	}
}

/** アカウントメニュー（V1 js/main.js の [data-btn="actMenu"] ハンドラを移植＋カスタマイズ）。 */
async function openAccountMenu(anchor) {
	openMenuPopover(anchor, "アカウントメニュー", /* html */ `<p style="text-align:center;">読み込んでいます...</p>`);

	try {
		const responses = await Promise.all([
			fetch(base + "/api/act/info", { credentials: "same-origin" }),
			fetch(base + ACCOUNT_MENU_API, { credentials: "same-origin" }).catch(function () {
				return null;
			}),
		]);
		const response = responses[0];
		const menuResponse = responses[1];
		const json = await response.json().catch(function () {
			return {};
		});

		// ゲスト（未ログイン）: HTTP 401/403 または code -1
		if (response.status === 401 || response.status === 403 || json.code === -1) {
			openMenuPopover(anchor, "アカウントメニュー", /* html */ `<div style="text-align:center;"><p>${tiIcon("alert-circle", "text-orange")} アカウントにログインしていません。</p><a href="/account/login" class="btn blue">${tiIcon("login")} ログイン</a><br><a href="/account/signup" class="btn outline blue" style="margin-top:8px;">${tiIcon("user-plus")} 新規登録</a></div>`);
			return;
		}

		if (json.status !== true || !json.data) {
			throw new Error("API Error (code: " + (json.code ?? response.status) + ")");
		}

		let menuJson = null;
		if (menuResponse && menuResponse.ok) {
			menuJson = await menuResponse.json().catch(function () {
				return null;
			});
		}

		const catalog = normalizeAccountMenuCatalog(menuJson ? menuJson.catalog : null);
		const catalogById = new Map(catalog.map(function (item) {
			return [item.id, item];
		}));
		const defaults = normalizeAccountMenuIds(menuJson ? menuJson.defaults : null, catalogById);
		const items = menuJson && Array.isArray(menuJson.items)
			? normalizeAccountMenuIds(menuJson.items, catalogById)
			: defaults.slice();

		const state = {
			user: json.data,
			totpPending: json.totp_pending === true,
			catalog: catalog,
			catalogById: catalogById,
			items: items,
			defaults: defaults.length > 0 ? defaults : items.slice(),
			editMode: false,
		};
		openMenuPopover(anchor, "アカウントメニュー", accountMenuBodyHtml(state));
		accountMenuState = state;
	} catch (error) {
		console.error(error);
		showAlert("アカウントデータの取得に失敗しました。");
		openMenuPopover(anchor, "アカウントメニュー", /* html */ `<p style="text-align:center;">${tiIcon("circle-x", "text-red")} エラーが発生しました。</p>`);
	}
}

document.addEventListener("click", function (event) {
	const target = event.target;
	if (!(target instanceof Element) || !activeMenuPopover) return;
	const button = target.closest("[data-amenu-action]");
	if (!button || !activeMenuPopover.contains(button)) return;
	event.preventDefault();
	handleAccountMenuAction(button.getAttribute("data-amenu-action") || "", button).catch(function (error) {
		console.error(error);
	});
});

function cleanupAccountMenuDrag() {
	document.querySelectorAll(".account-menu-item.is-dragging, .account-menu-item.drag-over").forEach(function (element) {
		element.classList.remove("is-dragging", "drag-over");
	});
	accountMenuDragId = null;
	accountMenuDragOver = null;
}

document.addEventListener("dragstart", function (event) {
	if (!accountMenuState || !accountMenuState.editMode) return;
	const target = event.target;
	if (!(target instanceof Element)) return;
	const row = target.closest("[data-amenu-id]");
	if (!row || !activeMenuPopover || !activeMenuPopover.contains(row) || row.getAttribute("draggable") !== "true") return;
	accountMenuDragId = row.getAttribute("data-amenu-id");
	if (!accountMenuDragId) return;
	row.classList.add("is-dragging");
	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = "move";
		try {
			event.dataTransfer.setData("text/plain", accountMenuDragId);
		} catch (error) {
			// 一部ブラウザでは setData が制限されるが、並べ替え自体は動く
		}
	}
});

document.addEventListener("dragover", function (event) {
	if (!accountMenuDragId) return;
	const target = event.target;
	if (!(target instanceof Element)) return;
	const row = target.closest("[data-amenu-id]");
	if (!row || !activeMenuPopover || !activeMenuPopover.contains(row)) return;
	event.preventDefault();
	if (event.dataTransfer) event.dataTransfer.dropEffect = "move";
	if (accountMenuDragOver && accountMenuDragOver !== row) accountMenuDragOver.classList.remove("drag-over");
	row.classList.add("drag-over");
	accountMenuDragOver = row;
});

document.addEventListener("drop", function (event) {
	if (!accountMenuDragId) return;
	const target = event.target;
	const row = target instanceof Element ? target.closest("[data-amenu-id]") : null;
	if (!row || !activeMenuPopover || !activeMenuPopover.contains(row)) {
		cleanupAccountMenuDrag();
		return;
	}
	event.preventDefault();
	const state = accountMenuState;
	const draggedId = accountMenuDragId;
	if (state && draggedId) {
		const from = state.items.indexOf(draggedId);
		const to = state.items.indexOf(row.getAttribute("data-amenu-id") || "");
		if (from >= 0 && to >= 0 && from !== to) {
			const moved = state.items.splice(from, 1)[0];
			state.items.splice(to, 0, moved);
			renderAccountMenu(state);
			void queueAccountMenuSave(state);
		}
	}
	cleanupAccountMenuDrag();
});

document.addEventListener("dragend", cleanupAccountMenuDrag);

/** 検索: 色・アイコンの説明（views の <template id="searchIconHelpTemplate"> を使う）。 */
function openSearchIconHelp() {
	const template = document.getElementById("searchIconHelpTemplate");
	modalControl(true, "色・アイコンの説明", template ? template.innerHTML : /* html */ `
		<p>説明を読み込めませんでした。</p>
	`);
}

/** 検索: 指定検索のやり方（V1 js/main.js の modal 内容を移植）。 */
function openMatchSearchHelp() {
	modalControl(true, "指定検索のやり方", /* html */ `
		<p>キーワードの前に <strong>カラム名:</strong> をつけると、ピンポイントで検索できます。</p>
		<table>
			<thead>
				<tr><th>入力例</th><th>検索内容</th></tr>
			</thead>
			<tbody>
				<tr><td><code>pref:東京</code></td><td>東京都の放送局を検索</td></tr>
				<tr><td><code>pref:13</code></td><td>都道府県ID（13=東京）で検索</td></tr>
				<tr><td><code>status:0</code></td><td>運用中の局のみ検索</td></tr>
				<tr><td><code>op:e-nexco-1</code></td><td>NEXCO東日本 北海道の局を検索</td></tr>
				<tr><td><code>road:東名</code></td><td>道路名に「東名」を含む局を検索</td></tr>
				<tr><td><code>code:E1</code></td><td>ナンバリング「E1」の局を検索</td></tr>
				<tr><td><code>kp1:80</code></td><td>キロポスト「80」付近の局を検索</td></tr>
				<tr><td><code>ic1:横浜</code></td><td>IC名に「横浜」を含む局を検索</td></tr>
			</tbody>
		</table>
		<hr>
		<small>
			※ カラム名と値の間は <strong>半角コロン (:)</strong> で区切ってください。<br>
			※ 通常のキーワード検索と組み合わせることもできます（例: <code>pref:東京 東名</code>）。
		</small>
	`);
}

/** マップ: 地図について（V1 js/main.js の modal 内容を移植）。 */
function openMapDescription() {
	modalControl(true, "地図について", /* html */ `
		<h3>絞り込み</h3>
		<p>「絞り込み」のチェックボックスで、<strong>局の状態</strong>（運用中・廃止など）と<strong>管制</strong>（管理会社）ごとに表示する局を絞り込めます。</p>
		<h3>ポップアップ</h3>
		<ul>
			<li>局名</li>
			<li>状態（運用中・廃止など）</li>
			<li>道路名とナンバリング</li>
			<li>管制（管理会社）</li>
			<li>詳細ページへのリンク</li>
		</ul>
		<h3>ピン</h3>
		<img src="${base}/data/img/map/other.svg" alt="現地調査なし" height="60">
		<p>現地調査がなく、予備調査しかない局のことを表します。</p>
		<img src="${base}/data/img/map/survey.svg" alt="現地調査あり" height="60">
		<p>現地調査がある局のことを表します。</p>
		<img src="${base}/data/img/map/gone.svg" alt="廃止済み" height="60">
		<p>廃止されたことを表します。</p>
		<img src="${base}/data/img/map/unify.svg" alt="統合済み" height="60">
		<p>廃止され、統合されたことを表します。</p>
		<img src="${base}/data/img/map/ready.svg" alt="準備中" height="60">
		<p>まだ放送されていなく、準備中を表します。</p>
		<hr>
		<small>※ ラインがないとピンは表示されません。</small>
	`);
}

/** フッター: 各高速道路会社のロゴについて（V1 と同じくページ内容をモーダルに読み込む）。 */
async function openNexcoLicense() {
	modalControl(true, "各高速道路会社に関するロゴについて", /* html */ `
		<div class="alert2 info"><span><img src="${base}/data/img/loading.svg"> 読み込み中...</span></div>
	`, true);
	try {
		const response = await fetch(`${base}/logo/highway`, { cache: "no-store" });
		if (!response.ok) throw new Error(`HTTP ${response.status}`);
		const html = await response.text();
		const doc = new DOMParser().parseFromString(html, "text/html");
		const main = doc.querySelector("main");
		if (!main) throw new Error("main not found");
		const h1 = main.querySelector("h1");
		if (h1) h1.remove();
		modalControl(true, "各高速道路会社に関するロゴについて", main.innerHTML);
	} catch (error) {
		console.error(error);
		modalControl(true, "各高速道路会社に関するロゴについて", /* html */ `
			<div class="alert2 warning">${tiIcon("info-circle")} ライセンス情報は V2 準備中です。</div>
		`);
	}
}

/* 
   画像拡大オーバーレイ（V1 js/img-overlay.js の Turbo 対応版）
*/

function ensureImageOverlay() {
	let overlay = document.querySelector(".img-overlay");
	if (overlay) return overlay;

	overlay = document.createElement("div");
	overlay.className = "img-overlay";
	overlay.innerHTML = /* html */ `
		<div class="nav-arrow prev" data-direction="prev"></div>
		<div class="nav-arrow next" data-direction="next"></div>
		<img class="img-overlay-img" alt="">
		<small></small>
	`;
	document.body.appendChild(overlay);

	const overlayImg = overlay.querySelector(".img-overlay-img");
	let touchStartX = 0;
	let touchCurrentX = 0;
	let isDragging = false;

	overlay.addEventListener("touchstart", (event) => {
		if (!overlay.classList.contains("show") || !event.touches[0]) return;
		touchStartX = event.touches[0].clientX;
		touchCurrentX = touchStartX;
		isDragging = true;
		overlayImg.style.transition = "none";
	});

	overlay.addEventListener("touchmove", (event) => {
		if (!isDragging || !overlay.classList.contains("show") || !event.touches[0]) return;
		event.preventDefault();
		touchCurrentX = event.touches[0].clientX;
		const diffX = Math.max(Math.min(touchCurrentX - touchStartX, 200), -200);
		overlayImg.style.transform = `translateX(${diffX}px) rotate(${diffX * 0.05}deg)`;
	}, { passive: false });

	overlay.addEventListener("touchend", () => {
		if (!isDragging || !overlay.classList.contains("show")) return;
		const diffX = touchStartX - touchCurrentX;
		overlayImg.style.transition = "transform 0.3s ease, opacity 0.3s ease";
		if (Math.abs(diffX) > 50) {
			slideImageOverlay(diffX > 0 ? "next" : "prev");
		} else {
			overlayImg.style.transform = "";
			overlayImg.style.opacity = "";
		}
		isDragging = false;
	});

	return overlay;
}

/** 現在 DOM にある拡大対象画像（Turbo 遷移後も最新を取得する）。 */
function overlayTargetImages() {
	return Array.from(document.querySelectorAll('[data-img="click-large"]'));
}

/** キャプションは「ファイル名 - 説明」。説明が無ければファイル名だけ。 */
function overlayCaption(node) {
	const fileName = String(node?.src ?? "").split("/").pop() || "";
	const desc = String(node?.dataset?.desc || node?.alt || "").trim();
	return desc === "" ? fileName : `${fileName} - ${desc}`;
}

function openImageOverlay(node) {
	const overlay = ensureImageOverlay();
	const images = overlayTargetImages();
	const index = images.indexOf(node);
	overlay.dataset.currentIndex = String(index >= 0 ? index : 0);
	overlay.dataset.totalImages = String(images.length);
	overlay.dataset.single = String(images.length === 1);

	const overlayImg = overlay.querySelector(".img-overlay-img");
	overlayImg.src = node.src;
	overlayImg.alt = "拡大画像";
	overlayImg.style.transform = "";
	overlayImg.style.opacity = "";

	const caption = overlay.querySelector("small");
	if (caption) caption.textContent = overlayCaption(node);

	overlay.classList.add("show");
}

function slideImageOverlay(direction) {
	const overlay = document.querySelector(".img-overlay");
	if (!overlay || !overlay.classList.contains("show")) return;

	const images = overlayTargetImages();
	if (images.length === 0) return;

	let index = Number.parseInt(overlay.dataset.currentIndex ?? "0", 10);
	if (!Number.isFinite(index)) index = 0;
	index = direction === "prev"
		? (index - 1 + images.length) % images.length
		: (index + 1) % images.length;

	const target = images[index];
	if (!target) return;

	const overlayImg = overlay.querySelector(".img-overlay-img");
	const caption = overlay.querySelector("small");
	window.setTimeout(() => {
		overlayImg.src = target.src;
		if (caption) caption.textContent = overlayCaption(target);
		overlay.dataset.currentIndex = String(index);
		overlayImg.style.transform = "";
	}, 50);
}

function closeImageOverlay() {
	const overlay = document.querySelector(".img-overlay");
	if (!overlay) return;
	overlay.classList.remove("show");
	const overlayImg = overlay.querySelector(".img-overlay-img");
	if (overlayImg) {
		overlayImg.style.transform = "";
		overlayImg.style.opacity = "";
	}
}

/* 
   放送マップ（V1 js/map.js の stations 描画・フィルタ・popup 部分）
*/

const LINE_UP_COLOR = "#0063c6";
const LINE_DOWN_COLOR = "#009ec6";
const MAP_FILTER_STORAGE_KEY = "mapFilter";
/** V1 互換の地図移動データ（最後に表示した中心座標・ズーム）の localStorage キー。 */
const MAP_VIEW_STORAGE_KEY = "saveLatLng";

const MAP_STATUS_TEXT = {
	"-2": "不明",
	"-1": "廃止",
	"0": "運用中",
	"1": "準備中",
	"2": "休止中",
	"3": "統合",
};

const MAP_OPERATOR_TEXT = {
	"e-nexco-1": "北海道道路管制",
	"e-nexco-2": "新潟道路管制",
	"e-nexco-3": "仙台道路管制",
	"e-nexco-4": "岩槻道路管制",
	"c-nexco-1": "川崎道路管制",
	"c-nexco-2": "八王子道路管制",
	"c-nexco-3": "一宮道路管制",
	"c-nexco-4": "金沢道路管制",
	"w-nexco-1": "吹田道路管制",
	"w-nexco-2": "四国管制",
	"w-nexco-3": "中国管制",
	"w-nexco-4": "九州管制",
	"pref": "都道府県警察",
	"mlit": "国土交通省",
	"nagoya": "名古屋高速",
	"hanshin": "阪神高速",
	"honshi": "本四路側",
	"fukuoka": "福岡高速",
	"other": "その他",
	"unknown": "不明",
};

/** V1 map.js と同じ管制ロゴ（NEXCO 3社のみ画像あり）。 */
const MAP_OPERATOR_LOGOS = {
	"e-nexco-1": "E_NEXCO_2.avif",
	"e-nexco-2": "E_NEXCO_2.avif",
	"e-nexco-3": "E_NEXCO_2.avif",
	"e-nexco-4": "E_NEXCO_2.avif",
	"c-nexco-1": "C_NEXCO_2.avif",
	"c-nexco-2": "C_NEXCO_2.avif",
	"c-nexco-3": "C_NEXCO_2.avif",
	"c-nexco-4": "C_NEXCO_2.avif",
	"w-nexco-1": "W_NEXCO_2.avif",
	"w-nexco-2": "W_NEXCO_2.avif",
	"w-nexco-3": "W_NEXCO_2.avif",
	"w-nexco-4": "W_NEXCO_2.avif",
};

let mapState = null;
let detailMapState = null;
let gpsMapState = null;
let surveyMapState = null;
let leafletWaitTimer = null;
const initializedMapElements = new WeakSet();

/** [[lng,lat],...] を Leaflet の [[lat,lng],...] に正規化する。 */
function normalizeMapLine(line) {
	if (!Array.isArray(line)) return [];
	const points = [];
	for (const point of line) {
		if (Array.isArray(point) && point.length >= 2) {
			const lng = Number(point[0]);
			const lat = Number(point[1]);
			if (Number.isFinite(lng) && Number.isFinite(lat)) points.push([lat, lng]);
		}
	}
	return points;
}

function mapLineMidpoint(line) {
	if (!Array.isArray(line) || line.length === 0) return null;
	return line[Math.floor(line.length / 2)];
}

function currentMapFilter() {
	const statusEl = document.querySelector("#mapFilterStatus");
	const operatorEl = document.querySelector("#mapFilterOperator");
	return {
		status: statusEl ? Array.from(statusEl.querySelectorAll("input:checked"), (checkbox) => checkbox.value) : [],
		operator: operatorEl ? Array.from(operatorEl.querySelectorAll("input:checked"), (checkbox) => checkbox.value) : [],
	};
}

/** チェックが1つも無いグループは「絞り込みなし」として全件を通す（V1 と同じ）。 */
function stationMatchesMapFilter(station, filter) {
	const statusOk = filter.status.length === 0 || filter.status.includes(String(station.status));
	const operatorOk = filter.operator.length === 0 || filter.operator.includes(String(station.operator ?? "unknown"));
	return statusOk && operatorOk;
}

function restoreMapFilterState() {
	let saved = null;
	try {
		saved = JSON.parse(localStorage.getItem(MAP_FILTER_STORAGE_KEY) || "null");
	} catch (error) {
		saved = null;
	}
	if (!saved) return;
	const statusEl = document.querySelector("#mapFilterStatus");
	const operatorEl = document.querySelector("#mapFilterOperator");
	if (statusEl && Array.isArray(saved.status)) {
		statusEl.querySelectorAll("input").forEach((checkbox) => {
			checkbox.checked = saved.status.includes(checkbox.value);
		});
	}
	if (operatorEl && Array.isArray(saved.operator)) {
		operatorEl.querySelectorAll("input").forEach((checkbox) => {
			checkbox.checked = saved.operator.includes(checkbox.value);
		});
	}
}

function saveMapFilterState() {
	try {
		localStorage.setItem(MAP_FILTER_STORAGE_KEY, JSON.stringify(currentMapFilter()));
	} catch (error) {
		// localStorage が使えない環境では何もしない
	}
}

/** URL ハッシュの地図位置（#lat=..&lng=..&z=..）を読む（V1 map.js の hashUrlInit 相当）。 */
function readMapViewFromHash() {
	const params = new URLSearchParams(location.hash.substring(1));
	const latValue = params.get("lat");
	const lngValue = params.get("lng");
	const zoomValue = params.get("z");
	if (latValue === null || lngValue === null || zoomValue === null) return null;
	if (latValue === "" || lngValue === "" || zoomValue === "") return null;
	const lat = Number(latValue);
	const lng = Number(lngValue);
	const zoom = Number(zoomValue);
	if (!Number.isFinite(lat) || !Number.isFinite(lng) || !Number.isFinite(zoom)) return null;
	return { lat, lng, zoom };
}

/** 保存済みの地図移動データ（localStorage saveLatLng、V1 互換）を読む。 */
function readSavedMapView() {
	try {
		const saved = JSON.parse(localStorage.getItem(MAP_VIEW_STORAGE_KEY) || "null");
		if (!saved || !saved.latlng) return null;
		const lat = Number(saved.latlng.lat);
		const lng = Number(saved.latlng.lng);
		const zoom = Number(saved.z);
		if (!Number.isFinite(lat) || !Number.isFinite(lng) || !Number.isFinite(zoom)) return null;
		return { lat, lng, zoom };
	} catch (error) {
		return null;
	}
}

/** 地図の現在位置を地図移動データとして保存する（V1 map.js の hashUrlChange 相当）。 */
function saveMapView(map) {
	const center = map.getCenter();
	try {
		localStorage.setItem(MAP_VIEW_STORAGE_KEY, JSON.stringify({
			latlng: { lat: center.lat, lng: center.lng },
			z: map.getZoom(),
		}));
	} catch (error) {
		// localStorage が使えない環境では何もしない
	}
}

function updateMapFilterCount() {
	const countEl = document.querySelector(".map-filter-count") || document.querySelector("[data-map-filter-count]");
	if (!countEl) return;
	const statusEl = document.querySelector("#mapFilterStatus");
	const operatorEl = document.querySelector("#mapFilterOperator");
	const statusAll = statusEl ? statusEl.querySelectorAll("input").length : 0;
	const operatorAll = operatorEl ? operatorEl.querySelectorAll("input").length : 0;
	if (statusAll === 0 && operatorAll === 0) {
		countEl.textContent = "";
		return;
	}
	const statusChecked = statusEl ? statusEl.querySelectorAll("input:checked").length : statusAll;
	const operatorChecked = operatorEl ? operatorEl.querySelectorAll("input:checked").length : operatorAll;
	countEl.textContent = (statusChecked === statusAll && operatorChecked === operatorAll)
		? ""
		: `（状態 ${statusChecked}/${statusAll}・管制 ${operatorChecked}/${operatorAll}）`;
}

/** V1 map.js の getStationIcon 相当。状態に応じて data/img/map/*.svg を使う。 */
function mapStationIcon(station) {
	const status = Number(station?.status);
	let iconFile = "other.svg";
	if (status === 0 && Number(station?.survey_count ?? 0) > 0) {
		iconFile = "survey.svg";
	} else if (status === -1) {
		iconFile = "gone.svg";
	} else if (status === 1) {
		iconFile = "ready.svg";
	} else if (status === 3) {
		iconFile = "unify.svg";
	}
	return window.L.icon({
		iconUrl: `${base}/data/img/map/${iconFile}`,
		iconSize: [32, 32],
		iconAnchor: [16, 32],
		popupAnchor: [0, -32],
		className: "station-icon",
	});
}

/**
 * 局ポップアップの HTML。
 * detailUrlTemplate（#map の data-detail-url）があるページ（/account/check）だけ、
 * V1 と同じ「編集」ボタンを「詳細を見る」の後に出す。無いページ（/map）では出さない。
 */
function mapStationPopupHtml(station, detailUrlTemplate = "") {
	const status = Number(station?.status);
	const statusText = MAP_STATUS_TEXT[String(status)] ?? "不明";
	const operatorKey = String(station?.operator ?? "");
	const operatorText = MAP_OPERATOR_TEXT[operatorKey] ?? (operatorKey !== "" ? operatorKey : "不明");
	const operatorLogo = MAP_OPERATOR_LOGOS[operatorKey] ?? "";
	const operatorLogoImg = operatorLogo !== ""
		? `<img src="${escHtml(`${base}/data/img/${operatorLogo}`)}" class="img-radius-0" alt="NEXCOロゴ"> `
		: "";
	const roadCode = String(station?.road_code ?? "").trim();
	const title = `[${roadCode}] ${String(station?.road_name ?? "")} - ${String(station?.name ?? "")}局`;
	// ナンバリング画像（data/img/numbering/{road_code}.avif）。道路コードは URL エンコードして安全に埋め込む
	const numberingImg = roadCode !== ""
		? `<img src="${escHtml(`${base}/data/img/numbering/${encodeURIComponent(roadCode)}.avif`)}" class="img-radius-0 numbering-img" alt="ナンバリング" title="${escHtml(roadCode)}"> `
		: "";
	// data-detail-url の {id} をこの局の ID に置き換えた「編集」ボタン（/account/check のみ）
	const editButton = detailUrlTemplate !== ""
		? /* html */ `<a href="${escHtml(detailUrlTemplate.replace("{id}", encodeURIComponent(String(station?.id ?? ""))))}" class="btn blue">${tiIcon("pencil")} 編集</a>`
		: "";
	return /* html */ `
		<div style="text-align:center;">
			<strong>${escHtml(station?.name)}局</strong>
			<small class="badge status-${status} badge-sm">${escHtml(statusText)}</small>
			<p>
				<small>${numberingImg}${escHtml(station?.road_name ?? "")}</small><br>
				<small><span class="auto-img">${operatorLogoImg}管制: ${escHtml(operatorText)}</span></small>
			</p>
			<a href="${detailPath(station)}" class="btn teal" title="${escHtml(title)}">${tiIcon("eye")} 詳細を見る</a>
			${editButton}
		</div>
	`;
}

function renderMapStations(state) {
	if (!state || mapState !== state || !window.L) return;
	const L = window.L;
	state.stationLayer.clearLayers();

	const filter = currentMapFilter();
	const bounds = L.latLngBounds([]);
	const stations = state.stations.filter((station) => stationMatchesMapFilter(station, filter));
	const popupOptions = { maxWidth: 300, minWidth: 150, autoPan: true, closeOnClick: true };
	// /account/check の #map だけ data-detail-url を持つ（編集ボタンのリンク先テンプレート）
	const detailUrlTemplate = typeof state.detailUrlTemplate === "string" ? state.detailUrlTemplate : "";

	for (const station of stations) {
		const popupHtml = mapStationPopupHtml(station, detailUrlTemplate);
		const lineUp = normalizeMapLine(station.line_up);
		const lineDown = normalizeMapLine(station.line_down);

		if (lineUp.length >= 2) {
			L.polyline(lineUp, { color: LINE_UP_COLOR, weight: 5 })
				.bindPopup(popupHtml, popupOptions)
				.addTo(state.stationLayer);
			lineUp.forEach((latlng) => bounds.extend(latlng));
		}
		if (lineDown.length >= 2) {
			L.polyline(lineDown, { color: LINE_DOWN_COLOR, weight: 5 })
				.bindPopup(popupHtml, popupOptions)
				.addTo(state.stationLayer);
			lineDown.forEach((latlng) => bounds.extend(latlng));
		}

		// 上り線を優先し、無ければ下り線の中央に駅マーカーを置く
		const markerLatLng = mapLineMidpoint(lineUp) ?? mapLineMidpoint(lineDown);
		if (markerLatLng) {
			L.marker(markerLatLng, {
				icon: mapStationIcon(station),
				title: `[${String(station.road_code ?? "")}] ${String(station.road_name ?? "")} - ${String(station.name ?? "")}局`,
			})
				.bindPopup(popupHtml, popupOptions)
				.addTo(state.stationLayer);
			bounds.extend(markerLatLng);
		}
	}

	// 初回描画時だけ全体が見えるように fitBounds する（フィルタ変更では視点を維持）
	if (!state.fitted && bounds.isValid()) {
		state.map.fitBounds(bounds, { padding: [20, 20] });
		state.fitted = true;
	}
}

async function loadMapStations(state) {
	try {
		const response = await fetch(apiUrl("/api/map/stations"), {
			headers: { Accept: "application/json" },
			cache: "no-store",
		});
		if (!response.ok) {
			console.warn(`[map] /api/map/stations が HTTP ${response.status} を返しました`);
			return;
		}
		const json = await response.json();
		if (!json || json.status !== true || !Array.isArray(json.data)) {
			console.warn("[map] /api/map/stations のレスポンス形式が不正です");
			return;
		}
		if (!mapState || mapState !== state) return; // すでに破棄済み
		state.stations = json.data;
		renderMapStations(state);
		updateMapFilterCount();
	} catch (error) {
		if (error?.name !== "AbortError") {
			console.error("[map] 放送局データの取得に失敗しました", error);
		}
	}
}

function destroyMap() {
	if (mapState) {
		try {
			mapState.map.remove();
		} catch (error) {
			console.error("[map] Leaflet の破棄に失敗しました", error);
		}
		mapState = null;
	}
	if (detailMapState) {
		try {
			detailMapState.map.remove();
		} catch (error) {
			console.error("[detail-map] Leaflet の破棄に失敗しました", error);
		}
		detailMapState = null;
	}
	if (gpsMapState) {
		try {
			gpsMapState.map.remove();
		} catch (error) {
			console.error("[gps-map] Leaflet の破棄に失敗しました", error);
		}
		gpsMapState = null;
	}
	if (surveyMapState) {
		try {
			surveyMapState.map.remove();
		} catch (error) {
			console.error("[survey-map] Leaflet の破棄に失敗しました", error);
		}
		surveyMapState = null;
	}
}

/** Leaflet の CDN 読み込みが遅い場合は、最大10秒待ってから initFn を呼ぶ。 */
function waitForLeaflet(mapEl, initFn) {
	if (leafletWaitTimer !== null) return;
	const startedAt = Date.now();
	leafletWaitTimer = window.setInterval(() => {
		if (!document.body.contains(mapEl)) {
			window.clearInterval(leafletWaitTimer);
			leafletWaitTimer = null;
			return;
		}
		if (window.L) {
			window.clearInterval(leafletWaitTimer);
			leafletWaitTimer = null;
			initFn();
			return;
		}
		if (Date.now() - startedAt > 10000) {
			window.clearInterval(leafletWaitTimer);
			leafletWaitTimer = null;
			console.warn("[map] Leaflet が読み込まれないためマップを初期化しません");
		}
	}, 200);
	pageCleanups.push(() => {
		if (leafletWaitTimer !== null) {
			window.clearInterval(leafletWaitTimer);
			leafletWaitTimer = null;
		}
	});
}

/** V1 js/map.js と同じベースマップ定義（既定は OpenStreetMap）。 */
function createBaseMaps() {
	const L = window.L;
	return {
		"OpenStreetMap": L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
			subdomains: "abc",
			maxZoom: 20,
			maxNativeZoom: 19,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"地理院地図": L.tileLayer("https://cyberjapandata.gsi.go.jp/xyz/std/{z}/{x}/{y}.png", {
			attribution: '<a href="https://maps.gsi.go.jp/development/ichiran.html" target="_blank">国土地理院</a>',
			maxZoom: 20,
			maxNativeZoom: 18,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"地理院地図 航空写真": L.tileLayer("https://cyberjapandata.gsi.go.jp/xyz/seamlessphoto/{z}/{x}/{y}.jpg", {
			attribution: '<a href="https://maps.gsi.go.jp/development/ichiran.html" target="_blank">国土地理院</a>',
			maxZoom: 20,
			maxNativeZoom: 18,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"Google マップ": L.tileLayer("https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}", {
			attribution: '&copy; <a href="https://developers.google.com/maps/documentation" target="_blank">Google</a>',
			maxZoom: 20,
			maxNativeZoom: 19,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"Google 航空写真": L.tileLayer("https://mt1.google.com/vt/lyrs=s&x={x}&y={y}&z={z}", {
			attribution: '&copy; <a href="https://developers.google.com/maps/documentation" target="_blank">Google</a>',
			maxZoom: 20,
			maxNativeZoom: 20,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
	};
}

function initMapPage() {
	const mapEl = document.querySelector("#map");
	if (!mapEl || initializedMapElements.has(mapEl)) return;
	if (!window.L) {
		waitForLeaflet(mapEl, initMapPage);
		return;
	}
	initializedMapElements.add(mapEl);

	const L = window.L;
	// URLハッシュ（共有リンク）→ 保存済みの地図移動データ → 既定位置の順で復元する（V1 同等）。
	const restoredView = readMapViewFromHash() ?? readSavedMapView();
	const initialView = restoredView ?? { lat: 35.652832, lng: 139.839478, zoom: 5 };
	const map = L.map("map", {
		center: [initialView.lat, initialView.lng],
		zoom: initialView.zoom,
	});
	L.control.scale({ position: "topleft", imperial: false }).addTo(map);

	const baseMaps = createBaseMaps();
	L.control.layers(baseMaps).addTo(map);
	baseMaps["OpenStreetMap"].addTo(map);

	const stationLayer = L.layerGroup().addTo(map);
	// 地図移動データを復元した場合は初回の fitBounds で視点を上書きしない。
	// data-detail-url（/account/check の編集ボタン用テンプレート）は #map から読む。
	const state = {
		map,
		stationLayer,
		stations: [],
		fitted: restoredView !== null,
		detailUrlTemplate: mapEl.dataset.detailUrl ?? "",
	};
	mapState = state;

	// 地図を動かしたら、その位置を地図移動データとして保存する（V1 同等）。
	map.on("moveend", () => saveMapView(map));

	// 前回のフィルタ状態を復元してから描画
	restoreMapFilterState();
	updateMapFilterCount();
	loadMapStations(state);

	// チェックボックス変更でクライアント側で再描画（再 fetch しない）
	const onFilterChange = () => {
		saveMapFilterState();
		updateMapFilterCount();
		renderMapStations(state);
	};
	const candidates = [
		document.querySelector(".map-filter"),
		document.querySelector("#mapFilterStatus"),
		document.querySelector("#mapFilterOperator"),
	].filter(Boolean);
	const filterTargets = [];
	for (const candidate of candidates) {
		if (filterTargets.some((target) => target.contains(candidate))) continue;
		filterTargets.push(candidate);
	}
	filterTargets.forEach((target) => target.addEventListener("change", onFilterChange));

	pageCleanups.push(() => destroyMap());
}

/* 
   詳細ページの地図（#detail-map）
   views が data-detail-up / data-detail-down に V1 互換の GeoJSON LineString
   （{"type":"LineString","coordinates":[[lng,lat],...]}）を出力する。
   素の配列 [[lng,lat],...] でも動くようにしておく。
*/

/** data-detail-up/down を [[lat,lng],...] に変換する。解釈できない場合は空配列。 */
function parseDetailLine(rawValue) {
	if (!rawValue) return [];
	let parsed = null;
	try {
		parsed = JSON.parse(rawValue);
	} catch (error) {
		console.warn("[detail-map] ライン座標の JSON を解析できませんでした", error);
		return [];
	}
	if (Array.isArray(parsed)) {
		return normalizeMapLine(parsed);
	}
	if (parsed && parsed.type === "LineString" && Array.isArray(parsed.coordinates)) {
		return normalizeMapLine(parsed.coordinates);
	}
	return [];
}

/** /detail の #detail-map を Leaflet で初期化する。上り #0063c6 / 下り #009ec6、座標が無ければ何もしない。 */
function initDetailMap() {
	const mapEl = document.getElementById("detail-map");
	if (!mapEl || initializedMapElements.has(mapEl)) return;
	if (!window.L) {
		waitForLeaflet(mapEl, initDetailMap);
		return;
	}

	const lineUp = parseDetailLine(mapEl.dataset.detailUp);
	const lineDown = parseDetailLine(mapEl.dataset.detailDown);
	const hasUp = lineUp.length >= 2;
	const hasDown = lineDown.length >= 2;
	if (!hasUp && !hasDown) return; // 座標が無いときは何もしない

	initializedMapElements.add(mapEl);

	const L = window.L;
	const fallbackLat = Number.parseFloat(mapEl.dataset.lat ?? "");
	const fallbackLng = Number.parseFloat(mapEl.dataset.lng ?? "");
	const hasFallback = Number.isFinite(fallbackLat) && Number.isFinite(fallbackLng);
	const center = hasFallback ? [fallbackLat, fallbackLng] : [35.652832, 139.839478];
	const map = L.map("detail-map", { center, zoom: 5 });

	const baseMaps = createBaseMaps();
	L.control.layers(baseMaps).addTo(map);
	baseMaps["OpenStreetMap"].addTo(map);
	L.control.scale({ position: "topleft", imperial: false }).addTo(map);

	const bounds = L.latLngBounds([]);
	if (hasUp) {
		L.polyline(lineUp, { color: LINE_UP_COLOR, weight: 5 }).bindPopup("上り線").addTo(map);
		lineUp.forEach((latlng) => bounds.extend(latlng));
	}
	if (hasDown) {
		L.polyline(lineDown, { color: LINE_DOWN_COLOR, weight: 5 }).bindPopup("下り線").addTo(map);
		lineDown.forEach((latlng) => bounds.extend(latlng));
	}
	if (hasFallback) {
		bounds.extend([fallbackLat, fallbackLng]);
	}
	if (bounds.isValid()) {
		map.fitBounds(bounds, { padding: [20, 20] });
	}

	detailMapState = { map };
	pageCleanups.push(() => destroyMap());
}

/* 
   GPS記録ページの地図（#gps-map）
   V1 js/map.js の gps-map 相当。data-gps-points（[[lng,lat],...]）を描画する。
*/

/** /gps/{id} の #gps-map を Leaflet で初期化する。座標が無い場合は何もしない。 */
function initGpsMap() {
	const mapEl = document.getElementById("gps-map");
	if (!mapEl || initializedMapElements.has(mapEl)) return;
	if (!window.L) {
		waitForLeaflet(mapEl, initGpsMap);
		return;
	}

	let points = [];
	try {
		const parsed = JSON.parse(mapEl.dataset.gpsPoints || "[]");
		if (Array.isArray(parsed)) points = normalizeMapLine(parsed);
	} catch (error) {
		console.warn("[gps-map] data-gps-points の JSON を解析できませんでした", error);
	}
	if (points.length === 0) return; // 座標が無いときは何もしない

	initializedMapElements.add(mapEl);

	const L = window.L;
	const map = L.map("gps-map", { center: points[0], zoom: 5 });
	const baseMaps = createBaseMaps();
	L.control.layers(baseMaps).addTo(map);
	baseMaps["OpenStreetMap"].addTo(map);
	L.control.scale({ position: "topleft", imperial: false }).addTo(map);

	if (points.length === 1) {
		L.marker(points[0]).addTo(map).bindPopup("<b>計測地点</b>");
		map.setView(points[0], 14);
	} else {
		L.polyline(points, { color: "#006432", weight: 4, opacity: 0.9 }).addTo(map);
		// 開始・終了マーカー（V1 と同じ色）
		L.circleMarker(points[0], { radius: 7, color: "#fff", weight: 2, fillColor: "#2e7d32", fillOpacity: 1 })
			.addTo(map)
			.bindPopup("<b>計測開始</b>");
		L.circleMarker(points[points.length - 1], { radius: 7, color: "#fff", weight: 2, fillColor: "#c62828", fillOpacity: 1 })
			.addTo(map)
			.bindPopup("<b>計測終了</b>");
		map.fitBounds(L.latLngBounds(points).pad(0.15));
	}

	gpsMapState = { map };
	pageCleanups.push(() => destroyMap());
}

/* 
   アカウント - 現地調査の地図（#survey-map）
   V1 js/map.js 630-791 を Turbo 対応で移植。
   /api/survey/map の局データ（line_*_geojson / my_surveys）を描画する。
*/

/** V1 の getSurveyedIcon / getNormalIcon 相当。調査済みなら survey.svg、無ければ other.svg。 */
function surveyMapStationIcon(hasSurveys) {
	return window.L.icon({
		iconUrl: `${base}/data/img/map/${hasSurveys ? "survey.svg" : "other.svg"}`,
		iconSize: [32, 32],
		iconAnchor: [16, 32],
		popupAnchor: [0, -32],
		className: "station-icon",
	});
}

/** GeoJSON LineString の中央の座標を [lat,lng] で返す（上り優先・無ければ下り）。 */
function surveyMapMarkerLatLng(station) {
	const up = station?.line_up_geojson;
	const down = station?.line_down_geojson;
	const geojson = (up && up.type === "LineString" ? up : null) ?? (down && down.type === "LineString" ? down : null);
	if (!geojson || !Array.isArray(geojson.coordinates) || geojson.coordinates.length === 0) return null;
	const mid = geojson.coordinates[Math.floor(geojson.coordinates.length / 2)];
	if (!Array.isArray(mid) || mid.length < 2) return null;
	const lat = Number(mid[1]);
	const lng = Number(mid[0]);
	return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : null;
}

/** V1 と同じ局ポップアップ（自分の調査一覧 + 新規調査の導線）。XSS 対策で必ず escHtml する。 */
function surveyMapPopupHtml(station) {
	const surveys = Array.isArray(station?.my_surveys) ? station.my_surveys : [];
	const stationId = encodeURIComponent(String(station?.id ?? ""));
	let html = /* html */ `<strong>${escHtml(station?.name ?? "")}局</strong><br>`;
	if (surveys.length > 0) {
		html += /* html */ `<small>あなたの調査 (${surveys.length}件):</small><br>`;
		for (const survey of surveys) {
			const editHref = `${base}/account/survey/edit?id=${encodeURIComponent(String(survey?.id ?? ""))}&amp;map=${stationId}`;
			html += /* html */ `<a href="${escHtml(editHref)}">${escHtml(survey?.date || "日付不明")} (${escHtml(survey?.img_count ?? 0)}枚)</a><br>`;
		}
	}
	const addHref = `${base}/account/survey/add?map=${stationId}`;
	html += /* html */ `<a href="${escHtml(addHref)}" class="btn small blue">${tiIcon("plus")} 新規調査</a>`;
	return html;
}

/** #survey-map（現地調査ページ）を Leaflet で初期化する。 */
function initSurveyMap() {
	const mapEl = document.getElementById("survey-map");
	if (!mapEl || initializedMapElements.has(mapEl)) return;
	if (!window.L) {
		waitForLeaflet(mapEl, initSurveyMap);
		return;
	}
	initializedMapElements.add(mapEl);

	const L = window.L;
	// URLハッシュ（共有リンク）→ 保存済みの地図移動データ → 既定位置の順で復元する（V1 同等）。
	const restoredView = readMapViewFromHash() ?? readSavedMapView();
	const initialView = restoredView ?? { lat: 35.652832, lng: 139.839478, zoom: 5 };
	const map = L.map("survey-map", {
		center: [initialView.lat, initialView.lng],
		zoom: initialView.zoom,
	});
	const baseMaps = createBaseMaps();
	L.control.layers(baseMaps).addTo(map);
	baseMaps["OpenStreetMap"].addTo(map);
	L.control.scale({ position: "topleft", imperial: false }).addTo(map);

	const state = { map, stationLayer: null, abortController: null };
	surveyMapState = state;

	const loadStations = async () => {
		const center = map.getCenter();
		if (state.abortController) state.abortController.abort();
		state.abortController = new AbortController();
		try {
			const response = await fetch(`${base}/api/survey/map?lat=${center.lat}&lng=${center.lng}&limit=45`, {
				headers: { Accept: "application/json" },
				cache: "no-store",
				signal: state.abortController.signal,
			});
			const json = await response.json().catch(() => null);
			if (!response.ok || !json?.status || !Array.isArray(json.data)) return;
			if (surveyMapState !== state || !mapEl.isConnected) return;

			if (state.stationLayer) map.removeLayer(state.stationLayer);
			const layer = L.layerGroup().addTo(map);
			state.stationLayer = layer;

			for (const station of json.data) {
				// ライン（上り #0063c6 / 下り #009ec6）
				if (station?.line_up_geojson) {
					L.geoJSON(station.line_up_geojson, { style: { color: LINE_UP_COLOR, weight: 5 } }).addTo(layer);
				}
				if (station?.line_down_geojson) {
					L.geoJSON(station.line_down_geojson, { style: { color: LINE_DOWN_COLOR, weight: 5 } }).addTo(layer);
				}

				const markerLatLng = surveyMapMarkerLatLng(station);
				if (!markerLatLng) continue;
				const surveys = Array.isArray(station?.my_surveys) ? station.my_surveys : [];
				L.marker(markerLatLng, {
					icon: surveyMapStationIcon(surveys.length > 0),
					title: `${String(station?.name ?? "")}局`,
				})
					.bindPopup(surveyMapPopupHtml(station))
					.addTo(layer);
			}
		} catch (error) {
			if (error?.name !== "AbortError") {
				console.error("[survey-map] 現地調査データの取得に失敗しました", error);
			}
		}
	};

	// 移動したら位置を保存し、zoom 7 以上で描画する（V1 と同じ。低ズームでは既存の描画を残す）。
	map.on("moveend", () => {
		saveMapView(map);
		if (map.getZoom() < 7) return;
		loadStations();
	});

	// 初期表示時も1回読み込む（ユーザー要望: 最初から地図に局が出る）
	loadStations();

	pageCleanups.push(() => {
		if (state.abortController) state.abortController.abort();
		if (surveyMapState === state) {
			try {
				map.remove();
			} catch (error) {
				console.error("[survey-map] Leaflet の破棄に失敗しました", error);
			}
			surveyMapState = null;
		}
	});
}

/* 
   検索: Turbo Frame の自動サブミット（input は 300ms デバウンス）
*/

function initSearchFrame() {
	const form = document.querySelector('form[data-turbo-frame="search-results"]');
	if (!form) return;

	const timers = new Set();
	pageCleanups.push(() => {
		timers.forEach((timer) => window.clearTimeout(timer));
		timers.clear();
	});

	const submit = () => {
		if (typeof form.requestSubmit === "function") {
			form.requestSubmit();
		} else {
			form.submit();
		}
	};

	form.querySelectorAll("input").forEach((input) => {
		const type = (input.getAttribute("type") || "text").toLowerCase();
		if (type !== "text" && type !== "search") return;
		let debounceTimer = null;
		input.addEventListener("input", () => {
			if (debounceTimer !== null) window.clearTimeout(debounceTimer);
			debounceTimer = window.setTimeout(() => {
				timers.delete(debounceTimer);
				debounceTimer = null;
				submit();
			}, 300);
			timers.add(debounceTimer);
		});
	});

	// セレクト・ラジオ・チェックは即時に反映する
	form.querySelectorAll("select, input[type=radio], input[type=checkbox]").forEach((element) => {
		element.addEventListener("change", submit);
	});
}

/* 
   検索ページ: ペイン切替（都道府県 / 検索）・放送局/ユーザー・フィルターモーダル
*/

/** フィルターモーダルのステータス定義（V1 js/main.js と同じ）。 */
const SEARCH_FILTER_STATUS_DEFS = [
	{ value: "0", label: "運用中" },
	{ value: "1", label: "準備中" },
	{ value: "2", label: "休止中" },
	{ value: "-1", label: "廃止" },
	{ value: "3", label: "統合" },
	{ value: "-2", label: "不明" },
];

/** 管理会社グループのロゴ（V1 js/main.js と同じ）。 */
const SEARCH_FILTER_GROUP_LOGOS = {
	"NEXCO東日本": "E_NEXCO_2.avif",
	"NEXCO中日本": "C_NEXCO_2.avif",
	"NEXCO西日本": "W_NEXCO_2.avif",
};

/** [data-search-pane] のタブで #searchPanePref / #searchPaneFree を切り替える（V1 と同じ）。 */
function initSearchPaneTabs() {
	const buttons = Array.from(document.querySelectorAll("[data-search-pane]"));
	if (buttons.length === 0) return;

	buttons.forEach((button) => {
		button.addEventListener("click", () => {
			const pane = button.dataset.searchPane;
			buttons.forEach((other) => other.classList.toggle("active", other === button));
			const prefPane = document.getElementById("searchPanePref");
			const freePane = document.getElementById("searchPaneFree");
			if (prefPane) prefPane.style.display = pane === "pref" ? "" : "none";
			if (freePane) freePane.style.display = pane === "free" ? "" : "none";
		});
	});
}

/** 検索フォームを Turbo Frame で送信する（二重送信防止のため requestSubmit を優先）。 */
function requestSearchSubmit(form) {
	if (typeof form.requestSubmit === "function") {
		form.requestSubmit();
	} else {
		form.submit();
	}
}

/** 検索フォームの現在のフィルタ状態を読む（data-search-filters → hidden input → URL の順）。 */
function readSearchFilters(form) {
	const empty = { status: [], operator: [], logic: "and" };
	const raw = form.dataset?.searchFilters ?? "";
	if (raw !== "") {
		try {
			const parsed = JSON.parse(raw);
			if (Array.isArray(parsed?.status)) empty.status = parsed.status.map((value) => String(value));
			if (Array.isArray(parsed?.operator)) empty.operator = parsed.operator.map((value) => String(value));
			const logic = parsed?.logic ?? parsed?.mode;
			if (logic === "or" || logic === "and") empty.logic = logic;
			return empty;
		} catch (error) {
			console.warn("[search] data-search-filters の JSON を解析できませんでした", error);
		}
	}

	const hiddenInputsByName = (name) => Array.from(form.elements).filter((element) => element.tagName === "INPUT" && element.name === name);
	empty.status = hiddenInputsByName("status[]").map((input) => input.value).filter((value) => value !== "");
	empty.operator = hiddenInputsByName("operator[]").map((input) => input.value).filter((value) => value !== "");
	if (empty.status.length === 0) {
		empty.status = hiddenInputsByName("status").flatMap((input) => input.value.split(",")).filter(Boolean);
	}
	if (empty.operator.length === 0) {
		empty.operator = hiddenInputsByName("operator").flatMap((input) => input.value.split(",")).filter(Boolean);
	}
	const logicInput = hiddenInputsByName("logic")[0];
	if (logicInput && logicInput.value === "or") empty.logic = "or";

	// hidden input も data 属性も無い場合は URL から復元（リロード・直リンク向けフォールバック）
	if (empty.status.length === 0 && empty.operator.length === 0) {
		const params = new URLSearchParams(window.location.search);
		const urlStatus = params.getAll("status[]");
		const urlOperator = params.getAll("operator[]");
		empty.status = urlStatus.length > 0 ? urlStatus : (params.get("status") ?? "").split(",").filter(Boolean);
		empty.operator = urlOperator.length > 0 ? urlOperator : (params.get("operator") ?? "").split(",").filter(Boolean);
		if (params.get("logic") === "or") empty.logic = "or";
	}
	return empty;
}

/** フィルタ状態を #searchForm の hidden input（status[] / operator[] / logic）へ書き戻す。 */
function writeSearchFilters(form, filters) {
	const hiddenInputsByName = (name) => Array.from(form.elements).filter((element) => element.tagName === "INPUT" && element.name === name);
	for (const name of ["status[]", "operator[]", "logic"]) {
		hiddenInputsByName(name).forEach((input) => input.remove());
	}
	const appendHidden = (name, value) => {
		const input = document.createElement("input");
		input.type = "hidden";
		input.name = name;
		input.value = value;
		form.appendChild(input);
	};
	filters.status.forEach((value) => appendHidden("status[]", value));
	filters.operator.forEach((value) => appendHidden("operator[]", value));
	appendHidden("logic", filters.logic);
	form.dataset.searchFilters = JSON.stringify(filters);
}

/** #filterOperator の option / optgroup から管理会社チェックボックスの HTML を作る（V1 と同じ）。 */
function buildOperatorFilterChecks(filters) {
	const source = document.getElementById("filterOperator");
	if (!source) return "";
	let html = "";
	source.querySelectorAll("optgroup, option").forEach((element) => {
		if (element.tagName === "OPTGROUP") {
			const label = element.getAttribute("label") ?? "";
			const logoFile = SEARCH_FILTER_GROUP_LOGOS[label] ?? "";
			const logo = logoFile !== ""
				? `<img src="${escHtml(`${base}/data/img/${logoFile}`)}" class="filter-group-logo" alt="">`
				: "";
			html += `<div class="filter-check-group">${logo}${escHtml(label)}</div>`;
			return;
		}
		const value = element.value;
		if (!value) return;
		const text = (element.textContent ?? "").trim();
		html += `<label class="filter-check"><input type="checkbox" value="${escHtml(value)}" ${filters.operator.includes(value) ? "checked" : ""}> ${escHtml(text)}</label>`;
	});
	return html;
}

/** V1 と同じフィルターモーダルを開く。適用で hidden input を更新し、q があれば Frame を再検索する。 */
function openSearchFilterModal(form) {
	const filters = readSearchFilters(form);
	const statusChecks = SEARCH_FILTER_STATUS_DEFS.map((definition) => `
		<label class="filter-check">
			<input type="checkbox" value="${definition.value}" ${filters.status.includes(definition.value) ? "checked" : ""}>
			${definition.label}
		</label>
	`).join("");
	const operatorChecks = buildOperatorFilterChecks(filters);

	modalControl(true, "フィルター", /* html */ `
		<div class="input-group">
			<label for="modalFilterLogic">検索方法</label>
			<select id="modalFilterLogic">
				<option value="and" ${filters.logic === "and" ? "selected" : ""}>AND</option>
				<option value="or" ${filters.logic === "or" ? "selected" : ""}>OR</option>
			</select>
		</div>
		<div class="input-group">
			<label>ステータス（複数選択可・すべて外すとフィルタなし）</label>
			<div class="filter-check-grid" id="modalFilterStatusChecks">${statusChecks}</div>
		</div>
		<div class="input-group">
			<label>管理会社（複数選択可・すべて外すとフィルタなし）</label>
			<div class="filter-check-grid" id="modalFilterOperatorChecks">${operatorChecks}</div>
		</div>
		<div style="display:flex;gap:8px;justify-content:center;margin-top:16px;">
			<button class="btn blue" type="button" data-btn="filter-apply">${tiIcon("check")} 適用</button>
			<button class="btn light" type="button" data-btn="filter-cancel">キャンセル</button>
		</div>
	`);

	const modalBody = document.querySelector(".modal-body");
	modalBody?.querySelector('[data-btn="filter-apply"]')?.addEventListener("click", () => {
		applySearchFilterModal(form);
	});
	modalBody?.querySelector('[data-btn="filter-cancel"]')?.addEventListener("click", () => {
		modalControl(false);
	});
}

/** フィルターモーダルの「適用」。hidden input を更新し、キーワードがあれば Frame を再検索する。 */
function applySearchFilterModal(form) {
	const filters = {
		status: Array.from(document.querySelectorAll("#modalFilterStatusChecks input:checked"), (checkbox) => checkbox.value),
		operator: Array.from(document.querySelectorAll("#modalFilterOperatorChecks input:checked"), (checkbox) => checkbox.value),
		logic: document.getElementById("modalFilterLogic")?.value === "or" ? "or" : "and",
	};
	writeSearchFilters(form, filters);
	modalControl(false);
	const query = document.getElementById("searchInput")?.value.trim() ?? "";
	if (query !== "") {
		requestSearchSubmit(form);
	}
}

/** #filterBtn でフィルターモーダルを開く（V1 と同じ操作）。 */
function initSearchFilterButton() {
	const filterButton = document.getElementById("filterBtn");
	const form = document.getElementById("searchForm");
	if (!filterButton || !form) return;
	filterButton.addEventListener("click", () => {
		openSearchFilterModal(form);
	});
}

/**
 * 検索ペイン内の「放送局 / ユーザー」タブ。#searchTypeInput（hidden: type）を
 * station | user に切り替え、ユーザー検索時はフィルタボタンを隠す（V1 と同じ）。
 * キーワードが入力済みなら Frame を再検索する。mode(pref/free) には触らない。
 */
function initSearchModeTabs() {
	const tabs = Array.from(document.querySelectorAll("#searchPaneFree .search-mode-tab[data-mode]"));
	if (tabs.length === 0) return;

	const form = document.getElementById("searchForm");
	const searchInput = document.getElementById("searchInput");
	const filterButton = document.getElementById("filterBtn");
	let typeInput = document.getElementById("searchTypeInput");
	if (!typeInput && form) {
		typeInput = document.createElement("input");
		typeInput.type = "hidden";
		typeInput.id = "searchTypeInput";
		typeInput.name = "type";
		typeInput.value = new URLSearchParams(window.location.search).get("type") === "user" ? "user" : "station";
		form.appendChild(typeInput);
	}

	const currentType = () => (typeInput?.value === "user" ? "user" : "station");
	const applyTypeUi = (type) => {
		tabs.forEach((tab) => tab.classList.toggle("active", tab.dataset.mode === type));
		if (filterButton) filterButton.style.display = type === "user" ? "none" : "";
		if (searchInput) {
			searchInput.placeholder = type === "station"
				? "局名、路線名、ナンバリング、説明など..."
				: "ユーザー名、ユーザーID、自己紹介など...";
		}
	};
	const setType = (type, { submit = false } = {}) => {
		if (typeInput) typeInput.value = type;
		applyTypeUi(type);
		const query = searchInput?.value.trim() ?? "";
		if (submit && form && query !== "") {
			requestSearchSubmit(form);
		}
	};

	tabs.forEach((tab) => {
		tab.addEventListener("click", () => {
			setType(tab.dataset.mode === "user" ? "user" : "station", { submit: true });
		});
	});

	applyTypeUi(currentType());
}

function initSearchPage() {
	initSearchPaneTabs();
	initSearchModeTabs();
	initSearchFilterButton();
}

/*
   詳細ページ: 現地調査の日付タブ切替（V1 js/main.js と同じ）
*/

/**
 * .survey-tab をクリックしたら .survey-tab / .survey-content の active を切り替え、
 * #survey-{data-date} を表示する。要素が無いページでは何もしない。
 * turbo:load ごとに新しい DOM へ再バインドする（dataset フラグで二重バインド防止）。
 */
function initSurveyTabs() {
	const tabs = Array.from(document.querySelectorAll(".survey-tab"));
	if (tabs.length === 0) return;

	tabs.forEach((tab) => {
		if (tab.dataset.surveyTabBound === "1") return;
		tab.dataset.surveyTabBound = "1";
		tab.addEventListener("click", () => {
			document.querySelectorAll(".survey-tab").forEach((other) => other.classList.remove("active"));
			document.querySelectorAll(".survey-content").forEach((content) => content.classList.remove("active"));
			tab.classList.add("active");
			const target = document.getElementById(`survey-${tab.dataset.date ?? ""}`);
			if (target) target.classList.add("active");
		});
	});
}

/*
   更新履歴: 左のタブ切替（V1 js/main.js の .history-tab 相当）
*/

/**
 * .history-tab をクリックしたら .history-tab / .history-content の active を切り替え、
 * #history-{data-id} を表示する（2カラムのWiki風レイアウト）。
 * turbo:load ごとに新しい DOM へ再バインドする（dataset フラグで二重バインド防止）。
 */
function initHistoryTabs() {
	const tabs = Array.from(document.querySelectorAll(".history-tab"));
	if (tabs.length === 0) return;

	tabs.forEach((tab) => {
		if (tab.dataset.historyTabBound === "1") return;
		tab.dataset.historyTabBound = "1";
		tab.addEventListener("click", () => {
			document.querySelectorAll(".history-tab").forEach((other) => other.classList.remove("active"));
			document.querySelectorAll(".history-content").forEach((content) => content.classList.remove("active"));
			tab.classList.add("active");
			const target = document.getElementById(`history-${tab.dataset.id ?? ""}`);
			if (target) target.classList.add("active");
		});
	});
}

/*
   ナンバリングジェネレーター（/web/numbering）
   V1 js/main.js の generate-numbering 相当。
*/

/** /api/web/numbering の URL。#preview の data-numbering-api、window.siteUrl、BASE の順で解決。 */
function numberingApiUrl() {
	const preview = document.getElementById("preview");
	const attribute = (preview?.dataset?.numberingApi ?? "").trim();
	if (attribute !== "") return attribute;

	const siteUrl = window.siteUrl;
	if (typeof siteUrl === "function") {
		try {
			const url = siteUrl("/api/web/numbering");
			if (typeof url === "string" && url !== "") return url;
		} catch (error) {
			// siteUrl が使えない場合はフォールバックへ
		}
	} else if (typeof siteUrl === "string" && siteUrl !== "") {
		return siteUrl.replace(/\/+$/, "") + "/api/web/numbering";
	}

	return `${base}/api/web/numbering`;
}

/** プレビュー画像の読み込みに失敗したら no-image.avif に戻す。 */
function fallbackNumberingPreview() {
	const preview = document.getElementById("preview");
	if (!preview || preview.dataset.fallbackApplied === "1") return;
	preview.dataset.fallbackApplied = "1";
	preview.src = `${base}/data/img/no-image.avif`;
}

/** ナンバリングジェネレーターの UI（V1 js/main.js と同じ検証・URL 構築）。 */
function initNumberingGenerator() {
	const generateButton = document.getElementById("generate-numbering");
	if (!generateButton) return;

	const typeSelect = document.getElementById("type");
	const numberInput = document.getElementById("number");
	const preview = document.getElementById("preview");
	const prefGroup = document.getElementById("pref-group");
	const prefSelect = document.getElementById("pref");
	if (!typeSelect || !numberInput || !preview) return;

	preview.addEventListener("error", fallbackNumberingPreview);

	const updateTypeUi = (type) => {
		const isPrefectureRoute = type === "ヘキサ（都道府県道）";
		if (prefGroup) prefGroup.style.display = isPrefectureRoute ? "" : "none";
		if (type === "おにぎり（国道）") {
			numberInput.placeholder = "例: 1（国道1号）";
			numberInput.pattern = "^[0-9]{1,3}$";
		} else if (isPrefectureRoute) {
			numberInput.placeholder = "例: 111（路線番号）";
			numberInput.pattern = "^\\d{1,4}$";
		} else {
			numberInput.placeholder = "例: E1（高速道路番号）";
			numberInput.pattern = "^[CE][\\dA-Za-z]*$";
		}
		numberInput.classList.remove("valid", "invalid");
	};

	typeSelect.addEventListener("change", () => updateTypeUi(typeSelect.value));

	generateButton.addEventListener("click", () => {
		const type = typeSelect.value;
		const rawValue = numberInput.value.trim();
		if (rawValue === "") {
			showAlert("番号を入力してください");
			return;
		}

		let param = "";
		if (type === "おにぎり（国道）") {
			const routeNumber = Number.parseInt(rawValue, 10);
			if (!Number.isFinite(routeNumber) || routeNumber < 1 || routeNumber > 999) {
				showAlert("国道番号は1～999の範囲で入力してください");
				return;
			}
			param = `R${routeNumber}`;
		} else if (type === "ヘキサ（都道府県道）") {
			const prefId = prefSelect?.value ?? "";
			if (prefId === "") {
				showAlert("都道府県を選択してください");
				return;
			}
			if (!/^\d{1,4}$/.test(rawValue)) {
				showAlert("路線番号は1～4桁の数字で入力してください");
				return;
			}
			param = `r${prefId}-${rawValue}`;
		} else if (type === "高速道路") {
			if (!/^[CE][\dA-Za-z]*$/.test(rawValue)) {
				showAlert("高速道路は「E1」や「C2」のような形式で入力してください");
				return;
			}
			param = rawValue;
		} else {
			showAlert("不明な種類です");
			return;
		}

		delete preview.dataset.fallbackApplied;
		preview.src = `${numberingApiUrl()}?number=${encodeURIComponent(param)}&r=${Date.now()}`;
	});

	updateTypeUi(typeSelect.value);
}

/*
   APIドキュメント（/api-docs）
   V1 js/api-docs.js を Turbo 対応で移植。
*/

/** 現在の API ドキュメントページの表示切替関数（turbo:before-cache 後の hash 同期用）。 */
let apiDocsShow = null;

/** .api-docs-layout 内の [data-api] リンクと .api-docs-section を切り替える（hash 対応）。 */
function initApiDocs() {
	const layout = document.querySelector(".api-docs-layout");
	if (!layout) return;

	const links = Array.from(layout.querySelectorAll("[data-api]"));
	const sections = Array.from(layout.querySelectorAll(".api-docs-section"));
	if (sections.length === 0) return;
	const content = layout.querySelector(".api-docs-content");

	const normalizeKey = (raw) => {
		const key = String(raw ?? "").replace(/^#\/?/, "").trim();
		return key === "" ? "overview" : key;
	};

	const show = (rawKey) => {
		const key = normalizeKey(rawKey);
		const finalKey = sections.some((section) => section.dataset.api === key) ? key : "overview";
		sections.forEach((section) => {
			section.hidden = section.dataset.api !== finalKey;
		});
		links.forEach((link) => {
			link.classList.toggle("active", link.dataset.api === finalKey);
		});
		content?.scrollTo({ top: 0 });
		window.scrollTo({ top: 0, behavior: "smooth" });
	};

	/**
	 * location.hash を直接書き換えると popstate が発火し、Turbo が履歴移動として
	 * turbo:before-cache（= このページの後始末）を走らせてしまう。
	 * そのため pushState で URL だけ更新し、表示は show() で直接切り替える。
	 */
	const setHash = (hash) => {
		if (window.location.hash === hash) {
			show(hash);
			return;
		}
		try {
			window.history.pushState(null, "", hash);
		} catch (error) {
			window.location.hash = hash; // pushState が使えない場合のフォールバック
		}
		show(hash);
	};

	// 同一ページ内のハッシュ遷移なので Turbo にページ遷移させず、hash だけ更新する
	// （戻る/進むは Turbo の turbo:before-cache 後にこのファイル末尾のフックで同期する）
	links.forEach((link) => {
		link.addEventListener("click", (event) => {
			const key = link.dataset.api ?? "";
			if (key === "") return;
			event.preventDefault();
			setHash(key === "overview" ? "#/" : `#/${key}`);
		});
	});

	apiDocsShow = show;
	show(window.location.hash);
}

/*
   お知らせ（アカウント - お知らせ）
   V1 js/main.js の typeNotice / noticeList を移植。
   /api/notice の一覧を描画し、各項目は専用ページ /notice/{id} へリンクする。
*/

/** V1 typeNotice 相当。お知らせの種類ラベル。 */
function noticeTypeLabel(type) {
	switch (type) {
		case "notice": return "お知らせ";
		case "maintenance": return "メンテナンス";
		case "issue": return "データ問題";
		case "alert": return "緊急連絡";
		default: return "不明";
	}
}

/** お知らせ一覧を .notice-display に表示する（V1 noticeList 相当）。 */
async function noticeList(displayEl, signal) {
	if (!displayEl) return;
	const forValue = displayEl.dataset.for ?? "act";
	try {
		const response = await fetch(`${base}/api/notice?for=${encodeURIComponent(forValue)}`, {
			headers: { Accept: "application/json" },
			cache: "no-store",
			signal,
		});
		const data = await response.json().catch(() => null);
		if (!response.ok || !data?.status) throw new Error(`HTTP ${response.status}`);
		if (!displayEl.isConnected) return;

		const notices = Array.isArray(data.notice) ? data.notice : [];
		if (notices.length === 0) {
			displayEl.innerHTML = /* html */ `<div class="alert2 info">${tiIcon("info-circle")} 現在、お知らせはありません。</div>`;
			return;
		}

		// 各お知らせは専用ページ /notice/{id} へのリンクとして描画する
		displayEl.innerHTML = notices.map((notice) => {
			const id = String(notice?.id ?? "");
			const href = id !== "" ? `${base}/notice/${encodeURIComponent(id)}` : `${base}/notice`;
			return /* html */ `
				<a class="notice-item notice-${escHtml(notice?.type ?? "")}" href="${href}" data-id="${escHtml(id)}">
					<h3>${String(notice?.title ?? "")}</h3>
					<p>${escHtml(noticeTypeLabel(notice?.type))}</p>
					<small>${escHtml(notice?.updated_at ?? "")}</small>
				</a>
			`;
		}).join("");
	} catch (error) {
		if (error?.name === "AbortError") return;
		console.error(error);
		showAlert("お知らせの取得に失敗しました。", "error");
		// 失敗しても「読み込み中」のままにしない（空のときだけエラー表示に切り替える）
		if (displayEl.isConnected && displayEl.textContent.trim() === "") {
			displayEl.innerHTML = /* html */ `<div class="alert2 warning">${tiIcon("alert-triangle")} お知らせを読み込めませんでした。</div>`;
		}
	}
}

/** .notice-display があれば一覧を読み込む（V1 347-351）。Turbo 遷移ごとに新しい DOM で実行する。 */
function initNoticeDisplay() {
	const displayEl = document.querySelector(".notice-display");
	if (!displayEl) return;
	// /notice は SSR で一覧を出しているため、描画済みなら上書きしない（CONTRACT §6.9）
	if (displayEl.querySelector(".notice-item")) return;
	const controller = new AbortController();
	pageCleanups.push(() => controller.abort());
	noticeList(displayEl, controller.signal);
}

/*
  アカウント - お気に入り / 通知
  V1 js/main.js 2520-2555（#favTiles）/ 2557-2607（#notificationList）を
  Turbo 対応で移植。通知はヘッダーの常設ベル + メニューポップオーバー方式に変更した。
*/

/** #favTiles（お気に入り一覧）を /api/act/favorite から描画する。 */
async function initFavoriteTiles() {
	const favTiles = document.getElementById("favTiles");
	if (!favTiles) return;

	const controller = new AbortController();
	pageCleanups.push(() => controller.abort());

	try {
		const response = await fetch(`${base}/api/act/favorite?list=1&detail=1`, {
			headers: { Accept: "application/json" },
			cache: "no-store",
			credentials: "same-origin",
			signal: controller.signal,
		});
		const json = await response.json().catch(() => null);
		if (!response.ok || !json?.status) throw new Error(`HTTP ${response.status}`);
		if (!favTiles.isConnected) return;

		const favorites = Array.isArray(json.data) ? json.data : [];
		if (favorites.length === 0) {
			// 空でも #favTiles 自体は残す（verify / 「読み込み中...」のままにしない）
			favTiles.innerHTML = /* html */ `<div class="alert2 info" style="grid-column:1/-1;">${tiIcon("star")} まだお気に入りはありません。放送局の詳細ページから追加できます。</div>`;
			return;
		}

		const template = document.getElementById("favTileTemplate");
		if (!template?.content) throw new Error("favTileTemplate が見つかりません");
		favTiles.innerHTML = "";
		for (const station of favorites) {
			const clone = template.content.cloneNode(true);
			const link = clone.querySelector("a.tile");
			if (!link) continue;
			link.href = detailPath(station);
			const title = clone.querySelector("h3");
			if (title) title.textContent = `${station?.name ?? ""}局`;
			const thumbnail = clone.querySelector(".thumbnail");
			if (thumbnail) thumbnail.src = `${base}/data/img/no-image.avif`;
			const meta = clone.querySelector(".station-meta");
			if (meta) {
				const statusLabel = MAP_STATUS_TEXT[String(station?.status)] ?? "不明";
				meta.innerHTML = /* html */ `<p>${escHtml(station?.road_name ?? "")}</p><small class="badge status-${escHtml(station?.status ?? "")}">${escHtml(statusLabel)}</small>`;
			}
			favTiles.appendChild(clone);
		}
	} catch (error) {
		if (error?.name === "AbortError") return;
		console.error(error);
		if (favTiles.isConnected) favTiles.innerHTML = /* html */ `<p>読み込みに失敗しました。</p>`;
	}
}

/** V1 と同じ通知種別アイコン。 */
const NOTIFICATION_TYPE_ICONS = {
	role_change: "user-shield",
	comment_reply: "corner-up-left",
	favorite: "star",
	point: "coins",
	docs_invite: "file-text",
	follow: "user-plus",
};

/** 通知ポップオーバーの1件分（既読/未読・リンクは dataset に持たせる）。 */
function buildNotificationItem(notification) {
	const item = document.createElement("div");
	item.className = "notification-item" + (notification?.read_at ? "" : " unread");
	item.dataset.notificationId = String(notification?.id ?? "");
	item.dataset.notificationLink = String(notification?.link ?? "");
	item.innerHTML = /* html */ `
		<div class="notification-icon">${tiIcon(NOTIFICATION_TYPE_ICONS[notification?.type] ?? "bell")}</div>
		<div class="notification-body">
			<div class="notification-title">${escHtml(notification?.title ?? "")}</div>
			<div class="notification-text">${escHtml(notification?.body ?? "")}</div>
			<div class="notification-date">${escHtml(String(notification?.created_at ?? "").replace("T", " ").slice(0, 16))}</div>
		</div>
	`;
	item.addEventListener("click", () => handleNotificationItemClick(item));
	return item;
}

/** 未読バッジ（.nav-badge）を更新する。0 件は非表示、100 件以上は 99+。 */
function updateNotificationBadge(unread) {
	const badge = document.querySelector("[data-notification-badge]");
	if (!badge) return;
	const count = Math.max(0, Number(unread) || 0);
	if (count <= 0) {
		badge.hidden = true;
		badge.textContent = "0";
		return;
	}
	badge.hidden = false;
	badge.textContent = count > 99 ? "99+" : String(count);
}

/** 通知1件を既読にしてからリンクへ遷移する（ポップアップは閉じる）。 */
async function handleNotificationItemClick(item) {
	const id = item.dataset.notificationId ?? "";
	const link = String(item.dataset.notificationLink ?? "");
	const unread = item.classList.contains("unread");
	closeMenuPopover();
	if (unread && id !== "") {
		try {
			const response = await fetch(`${base}/api/act/notification`, {
				method: "PUT",
				headers: { "Content-Type": "application/json", Accept: "application/json" },
				credentials: "same-origin",
				body: JSON.stringify({ id }),
			});
			const json = await response.json().catch(() => null);
			if (response.ok && json?.status) updateNotificationBadge(Number(json.unread ?? 0));
		} catch (error) {
			console.error(error);
		}
	}
	if (link !== "" && link !== "#") {
		window.location.href = link.startsWith("/") ? base + link : link;
	}
}

/** すべて既読（V1 notifReadAll 相当）。 */
async function markAllNotificationsRead(button) {
	if (!button || button.dataset.busy === "1") return;
	button.dataset.busy = "1";
	button.disabled = true;
	try {
		const response = await fetch(`${base}/api/act/notification`, {
			method: "PUT",
			headers: { "Content-Type": "application/json", Accept: "application/json" },
			credentials: "same-origin",
			body: JSON.stringify({ id: "all" }),
		});
		const json = await response.json().catch(() => null);
		if (!response.ok || !json?.status) throw new Error(`HTTP ${response.status}`);
		document.querySelectorAll(".notification-item.unread").forEach((item) => item.classList.remove("unread"));
		updateNotificationBadge(0);
		showAlert("すべて既読にしました", "success");
	} catch (error) {
		console.error(error);
		showAlert("既読にできませんでした。", "error");
	} finally {
		delete button.dataset.busy;
		button.disabled = false;
	}
}

/** 通知ポップオーバーの本文（一覧・すべて既読・通知設定リンク）。 */
function notificationPopoverBodyHtml() {
	return /* html */ `
		<div class="notification-popover">
			<div class="notification-popover-actions">
				<button type="button" class="btn light" data-notification-read-all>${tiIcon("check")} すべて既読にする</button>
			</div>
			<div data-notification-list></div>
			<div class="notification-popover-footer">
				<a href="${base}/account/info#notification-settings" data-notification-settings-link>${tiIcon("settings")} 通知設定</a>
			</div>
		</div>
	`;
}

/** 通知ポップオーバーの内容を描画してイベントを張る。 */
function renderNotificationPopover(popover, notifications) {
	const body = popover?.querySelector(".menu-popover-body");
	if (!body) return;
	body.innerHTML = notificationPopoverBodyHtml();
	const list = body.querySelector("[data-notification-list]");
	if (!list) return;
	if (notifications.length === 0) {
		list.innerHTML = /* html */ `<div class="alert2 info">通知はまだありません。</div>`;
	} else {
		for (const notification of notifications.slice(0, 20)) {
			list.appendChild(buildNotificationItem(notification));
		}
	}
	body.querySelector("[data-notification-read-all]")?.addEventListener("click", (event) => {
		event.preventDefault();
		markAllNotificationsRead(event.currentTarget);
	});
}

/** 通知ポップオーバーのログイン案内（未ログイン / セッション切れ）。 */
function renderNotificationLogin(popover) {
	const body = popover?.querySelector(".menu-popover-body");
	if (!body) return;
	body.innerHTML = /* html */ `
		<div class="notification-login">
			<p>${tiIcon("alert-circle", "text-orange")} 通知を見るにはログインが必要です。</p>
			<a href="${base}/account/login" class="btn blue">${tiIcon("login")} ログイン</a>
		</div>
	`;
}

/** ヘッダーの通知ベルを開く（アカウント/設定メニューと同じポップオーバー方式）。 */
async function openNotificationMenu(anchor) {
	if (!anchor) return;
	if (anchor.dataset.loggedIn !== "1") {
		openMenuPopover(anchor, "通知", /* html */ `
			<div class="notification-login">
				<p>${tiIcon("alert-circle", "text-orange")} 通知を見るにはログインが必要です。</p>
				<a href="${base}/account/login" class="btn blue">${tiIcon("login")} ログイン</a>
			</div>
		`);
		return;
	}

	openMenuPopover(anchor, "通知", /* html */ `<p class="notification-loading">${tiIcon("loader")} 読み込んでいます...</p>`);
	const popover = activeMenuPopover;
	try {
		const response = await fetch(`${base}/api/act/notification`, {
			headers: { Accept: "application/json" },
			cache: "no-store",
			credentials: "same-origin",
		});
		const json = await response.json().catch(() => null);
		if (!popover || !popover.isConnected) return;
		// 未ログイン / TOTP 未認証はログイン案内を出す
		if (response.status === 401 || response.status === 403 || json?.code === -1 || response.redirected) {
			renderNotificationLogin(popover);
			return;
		}
		if (!response.ok || json?.status !== true) throw new Error(`HTTP ${response.status}`);
		const notifications = Array.isArray(json.data) ? json.data : [];
		renderNotificationPopover(popover, notifications);
		updateNotificationBadge(Number(json.unread ?? 0));
	} catch (error) {
		console.error(error);
		if (popover && popover.isConnected) {
			const body = popover.querySelector(".menu-popover-body");
			if (body) body.innerHTML = /* html */ `<div class="alert2 error">${tiIcon("alert-triangle")} 通知の取得に失敗しました。時間をおいて再度お試しください。</div>`;
		}
	}
}

/** 未読数を取得してバッジを更新する（ログイン中のみ・turbo:load ごと）。 */
async function refreshNotificationBadge() {
	const bell = document.querySelector('[data-btn="notificationMenu"]');
	if (!bell || bell.dataset.loggedIn !== "1") return;
	try {
		const response = await fetch(`${base}/api/act/notification`, {
			headers: { Accept: "application/json" },
			cache: "no-store",
			credentials: "same-origin",
		});
		if (!response.ok) return;
		const json = await response.json().catch(() => null);
		if (!json?.status || !bell.isConnected) return;
		updateNotificationBadge(Number(json.unread ?? 0));
	} catch (error) {
		// 未ログイン・TOTP 未認証・オフラインなどはバッジ非表示のままでよい
	}
}

/** ヘッダーの通知ベル初期化（旧 initNotificationList の置き換え）。 */
function initNotificationBell() {
	const bell = document.querySelector('[data-btn="notificationMenu"]');
	if (!bell) return;
	if (bell.dataset.notificationInit !== "1") {
		bell.dataset.notificationInit = "1";
		bell.addEventListener("click", (event) => {
			event.preventDefault();
			openNotificationMenu(bell);
		});
	}
	refreshNotificationBadge();
}

/* 
   トップページの情報板（V1 js/main.js 861-1010 の loadInfo / parseColorTags / resizeText を Turbo 対応で移植）
*/

/**
 * [color=...]テキスト[/color] を span に変換する（V1 parseColorTags 相当）。
 * CSV は管理者が編集するが、色タグ以外の文字列は必ずエスケープする。
 */
function parseColorTags(text) {
	return escHtml(text).replace(/\[color=(#[0-9a-fA-F]{6}|[a-z]+)\](.*?)\[\/color\]/g, (_, color, content) => {
		if (String(color).toLowerCase() === "orange") {
			return /* html */ `<span style="position:relative;display:inline-block;"><span style="color:red;">${content}</span><span style="color:darkgreen;position:absolute;left:0;top:0;mix-blend-mode: screen">${content}</span></span>`;
		}
		return /* html */ `<span style="color:${color}">${content}</span>`;
	});
}

/** 情報板の画像パス（CSV は "data/img/..." の相対パス）を BASE 込み URL にする。 */
function infoPanelAssetUrl(path) {
	const value = String(path ?? "").trim();
	if (value === "") return "";
	if (/^(?:[a-z]+:)?\/\//i.test(value) || value.startsWith("/")) return value;
	return `${base}/${value}`;
}

/** 情報板1枚分の表示内容を切り替える（V1 showEntry 相当）。 */
function showInfoEntry(stack, entry) {
	const desc1 = stack.querySelector(".text-overlay");
	const desc2 = stack.querySelector(".text-overlay-2");

	if (desc1) {
		desc1.innerHTML = parseColorTags(entry?.desc1 ?? "");
		desc1.classList.toggle("center", !!entry?.center1);
	}
	if (desc2) {
		desc2.innerHTML = parseColorTags(entry?.desc2 ?? "");
		desc2.classList.toggle("center", !!entry?.center2);
	}

	const background = stack.querySelector(".background");
	let foreground = stack.querySelector(".foreground");
	const foregroundUrl = infoPanelAssetUrl(entry?.foreground);
	if (foregroundUrl !== "") {
		if (!foreground) {
			foreground = document.createElement("img");
			foreground.className = "foreground";
			foreground.alt = "前景";
			if (background && background.nextSibling) {
				stack.insertBefore(foreground, background.nextSibling);
			} else {
				stack.insertBefore(foreground, stack.firstChild);
			}
		}
		foreground.src = foregroundUrl;
	} else if (foreground) {
		foreground.remove();
	}

	let icon = stack.querySelector(".icon-overlay");
	const iconUrl = infoPanelAssetUrl(entry?.icon);
	if (iconUrl !== "") {
		if (!icon) {
			icon = document.createElement("img");
			icon.className = "icon-overlay";
			icon.alt = "アイコン";
			stack.appendChild(icon);
		}
		icon.src = iconUrl;
	} else if (icon) {
		icon.remove();
	}

	if (typeof stack._resizeInfoText === "function") stack._resizeInfoText();
}

/**
 * .image-stack[data-id] に /api/info-panel の内容を描画し、複数エントリなら3秒ごとに切り替える。
 * 文字サイズは V1 と同じく情報板の実幅から算出し、ResizeObserver で追従する。
 */
function initInfoPanels() {
	const stacks = Array.from(document.querySelectorAll(".image-stack[data-id]"));
	if (stacks.length === 0) return;

	const activeIntervals = new Map();
	const observers = [];
	const controller = new AbortController();

	pageCleanups.push(() => {
		controller.abort();
		for (const timer of activeIntervals.values()) window.clearInterval(timer);
		activeIntervals.clear();
		for (const observer of observers) observer.disconnect();
	});

	// 文字サイズ調整（V1 resizeText 相当）
	stacks.forEach((stack) => {
		const texts = stack.querySelectorAll(".text-overlay, .text-overlay-2");

		const resizeText = () => {
			const width = stack.clientWidth;
			if (width <= 0) return;
			const fontSize = width * 0.1;

			const iconImg = stack.querySelector(".icon-overlay");
			const hasIcon = !!iconImg && !!iconImg.getAttribute("src");
			const maxWidth = (hasIcon ? width * 0.68 : width) - 40;

			texts.forEach((el) => {
				const isCenter = hasIcon && el.classList.contains("center");
				el.style.fontSize = `${fontSize}px`;
				el.style.transform = "scaleX(1)";
				el.style.marginTop = "";

				if (isCenter) {
					el.style.transformOrigin = "center center";
					el.style.textAlign = "center";
					el.style.justifySelf = "center";
					el.style.marginLeft = "25%";
				} else if (hasIcon) {
					el.style.transformOrigin = "left center";
					el.style.textAlign = "left";
					el.style.justifySelf = "start";
					el.style.marginLeft = "32%";
				} else {
					el.style.transformOrigin = "center center";
					el.style.textAlign = "center";
					el.style.justifySelf = "center";
					el.style.marginLeft = "0";
				}

				if (el.scrollWidth > maxWidth && maxWidth > 0) {
					const ratio = maxWidth / el.scrollWidth;
					const newFontSize = fontSize * ratio;
					el.style.fontSize = `${newFontSize}px`;

					const delta = fontSize - newFontSize;
					const currentMargin = el.classList.contains("text-overlay-2") ? width * 0.25 : width * 0.045 * 1.1;
					el.style.marginTop = `${currentMargin + delta / 2}px`;
				}
			});
		};

		stack._resizeInfoText = resizeText;
		const observer = new ResizeObserver(() => resizeText());
		observer.observe(stack);
		observers.push(observer);
		resizeText();
	});

	const load = async () => {
		try {
			const response = await fetch(`${base}/api/info-panel`, {
				headers: { Accept: "application/json" },
				cache: "no-store",
				signal: controller.signal,
			});
			if (!response.ok) throw new Error(`HTTP ${response.status}`);
			const data = await response.json();

			stacks.forEach((stack) => {
				if (!stack.isConnected) return;
				const id = stack.dataset.id;
				const info = Array.isArray(data?.[id]) ? data[id] : [];
				if (info.length === 0) return;

				// 5分ごとの再取得時は前回の自動切替を止めてから張り直す（V1 と同じ）
				const previous = activeIntervals.get(stack);
				if (previous) window.clearInterval(previous);
				activeIntervals.delete(stack);

				let index = 0;
				showInfoEntry(stack, info[0]);

				if (info.length > 1) {
					activeIntervals.set(stack, window.setInterval(() => {
						if (!stack.isConnected) {
							window.clearInterval(activeIntervals.get(stack));
							activeIntervals.delete(stack);
							return;
						}
						index = (index + 1) % info.length;
						showInfoEntry(stack, info[index]);
					}, 3000));
				}
			});
		} catch (error) {
			if (error?.name === "AbortError") return;
			console.error("情報板の取得に失敗:", error);
		}
	};

	load();
	const refreshTimer = window.setInterval(load, 60 * 1000);
	pageCleanups.push(() => window.clearInterval(refreshTimer));
}

// ページ単位の初期化（DOMContentLoaded / turbo:load から呼ぶ）

let initializedBody = null;
let pageCleanups = [];

function runPageCleanups() {
	if (pageCleanups.length === 0) return;
	const cleanups = pageCleanups;
	pageCleanups = [];
	for (const cleanup of cleanups) {
		try {
			cleanup();
		} catch (error) {
			console.error(error);
		}
	}
}

function initHamburger() {
	const hamburger = document.querySelector(".hamburger");
	const navbar = document.querySelector(".navbar");
	if (!hamburger || !navbar) return;

	hamburger.addEventListener("click", () => {
		hamburger.classList.toggle("active");
		navbar.classList.toggle("open");
		const expanded = hamburger.getAttribute("aria-expanded") === "true";
		hamburger.setAttribute("aria-expanded", String(!expanded));
	});

	document.querySelectorAll(".nav-menu a").forEach((link) => {
		link.addEventListener("click", () => {
			hamburger.classList.remove("active");
			navbar.classList.remove("open");
			hamburger.setAttribute("aria-expanded", "false");
		});
	});
}

function initBackToTop() {
	const backToTop = document.querySelector("#back-to-top") || document.querySelector(".back-to-top");
	if (!backToTop) return;

	const onScroll = () => {
		backToTop.classList.toggle("fade-in", window.scrollY > 300);
	};
	window.addEventListener("scroll", onScroll, { passive: true });
	pageCleanups.push(() => window.removeEventListener("scroll", onScroll));
	onScroll();

	backToTop.addEventListener("click", (event) => {
		event.preventDefault();
		window.scrollTo({ top: 0, behavior: "smooth" });
	});
}

function initModal() {
	const modal = document.querySelector(".modal");
	if (!modal) return;

	// 背景クリックで閉じる（進行中モーダルは閉じない。V1 と同じ）
	modal.addEventListener("click", (event) => {
		const target = event.target;
		if (!(target instanceof Element)) return;
		if (target.closest(".modal-content") || target.closest(".modal-header") || target.closest(".modal-body")) return;
		if (modal.classList.contains("modal-locked")) return;
		modalControl(false);
	});
}

/**
 * ログイン中トップの左サイドバー（現地調査 / 放送局 / 人気 / ニュース）を
 * 右メインのスクロール位置に合わせてハイライトし、クリック時はそのセクションまで
 * スクロールする（Turbo のページ遷移は起こさない）。
 */
function initMemberTopNav() {
	const nav = document.querySelector(".member-top-nav");
	if (!nav) return;

	const links = Array.from(nav.querySelectorAll("[data-section]"));
	const sections = links
		.map((link) => document.getElementById(link.dataset.section || ""))
		.filter((section) => section instanceof HTMLElement);
	if (links.length === 0 || sections.length === 0) return;

	// サイドバーはページ内メニューなので、クリックで Turbo の Visit（再取得 +
	// View Transition）を開始させず、該当セクションまでスクロールするだけにする。
	// リンク自体は JS 無効時にも動くようアンカーのまま残す。
	const onClick = (event) => {
		if (event.defaultPrevented || event.button !== 0) return;
		if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		const link = event.currentTarget;
		if (!(link instanceof HTMLElement)) return;
		const section = document.getElementById(link.dataset.section || "");
		if (!section) return;

		// Turbo は preventDefault 済みのクリックを追跡しない
		event.preventDefault();

		for (const item of links) {
			item.classList.toggle("is-active", item === link);
		}

		const reduceMotion = window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches === true;
		section.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });

		// 履歴は増やさずハッシュだけ同期する（戻る操作でページを離れられるように）
		const url = new URL(window.location.href);
		url.hash = section.id;
		window.history.replaceState(window.history.state, "", url.href);
	};
	for (const link of links) {
		link.addEventListener("click", onClick);
	}

	let ticking = false;
	const update = () => {
		ticking = false;
		const offset = 180;
		let active = sections[0];
		for (const section of sections) {
			if (section.getBoundingClientRect().top <= offset) {
				active = section;
			}
		}
		const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
		if (atBottom) {
			active = sections[sections.length - 1];
		}
		for (const link of links) {
			link.classList.toggle("is-active", link.dataset.section === active.id);
		}
	};

	const onScroll = () => {
		if (ticking) return;
		ticking = true;
		window.requestAnimationFrame(update);
	};

	window.addEventListener("scroll", onScroll, { passive: true });
	window.addEventListener("resize", onScroll);
	pageCleanups.push(() => {
		window.removeEventListener("scroll", onScroll);
		window.removeEventListener("resize", onScroll);
		for (const link of links) {
			link.removeEventListener("click", onClick);
		}
	});
	update();
}

function initPage() {
	const body = document.body;
	if (!body || initializedBody === body) return;
	initializedBody = body;

	// 通常は turbo:before-cache で実行済みだが、念のため残留を掃除する
	runPageCleanups();

	// 動作確認（ヘッドレススモークテスト）用マーカー
	document.documentElement.dataset.turboReady = "1";

	initHamburger();
	initBackToTop();
	initModal();
	registerMediaCacheWorker();
	ensureImageOverlay();
	initMapPage();
	initDetailMap();
	initGpsMap();
	initSurveyMap();
	initNoticeDisplay();
	initInfoPanels();
	initFavoriteTiles();
	initNotificationBell();
	initMemberTopNav();
	initSurveyTabs();
	initHistoryTabs();
	initNumberingGenerator();
	initApiDocs();
	initSearchFrame();
	initSearchPage();
	ensureAccountAuthScript();
}

/**
 * ログイン / 新規登録フォーム用のレガシースクリプト（public/js/account-auth.js）を
 * 必要時のみ読み込む。LegacyBridge が script タグを出すページでは二重読み込みしない。
 */
function ensureAccountAuthScript() {
	if (!document.querySelector(".login-form, .signup-form")) return;
	if (window.__highwayradioAccountAuthLoaded === true) return;
	if (document.querySelector('script[src*="account-auth.js"]')) return;
	window.__highwayradioAccountAuthLoaded = true;
	const script = document.createElement("script");
	script.src = `${base}/js/${isDevelop}/account-auth.js`;
	script.defer = true;
	document.head.appendChild(script);
}

/**
 * V1 js/main.js の PREF_GROUPS。レガシースクリプト（public/js/act.js）が
 * 都道府県セレクトの生成に参照するためグローバル公開する。
 */
const PREF_GROUPS = [
	{
		label: "北海道・東北",
		prefs: [
			{ code: 1, name: "北海道" },
			{ code: 2, name: "青森県" },
			{ code: 3, name: "岩手県" },
			{ code: 4, name: "宮城県" },
			{ code: 5, name: "秋田県" },
			{ code: 6, name: "山形県" },
			{ code: 7, name: "福島県" }
		]
	},
	{
		label: "関東",
		prefs: [
			{ code: 8, name: "茨城県" },
			{ code: 9, name: "栃木県" },
			{ code: 10, name: "群馬県" },
			{ code: 11, name: "埼玉県" },
			{ code: 12, name: "千葉県" },
			{ code: 13, name: "東京都" },
			{ code: 14, name: "神奈川県" }
		]
	},
	{
		label: "中部",
		prefs: [
			{ code: 15, name: "新潟県" },
			{ code: 16, name: "富山県" },
			{ code: 17, name: "石川県" },
			{ code: 18, name: "福井県" },
			{ code: 19, name: "山梨県" },
			{ code: 20, name: "長野県" },
			{ code: 21, name: "岐阜県" },
			{ code: 22, name: "静岡県" },
			{ code: 23, name: "愛知県" }
		]
	},
	{
		label: "近畿",
		prefs: [
			{ code: 24, name: "三重県" },
			{ code: 25, name: "滋賀県" },
			{ code: 26, name: "京都府" },
			{ code: 27, name: "大阪府" },
			{ code: 28, name: "兵庫県" },
			{ code: 29, name: "奈良県" },
			{ code: 30, name: "和歌山県" }
		]
	},
	{
		label: "中国・四国",
		prefs: [
			{ code: 31, name: "鳥取県" },
			{ code: 32, name: "島根県" },
			{ code: 33, name: "岡山県" },
			{ code: 34, name: "広島県" },
			{ code: 35, name: "山口県" },
			{ code: 36, name: "徳島県" },
			{ code: 37, name: "香川県" },
			{ code: 38, name: "愛媛県" },
			{ code: 39, name: "高知県" }
		]
	},
	{
		label: "九州・沖縄",
		prefs: [
			{ code: 40, name: "福岡県" },
			{ code: 41, name: "佐賀県" },
			{ code: 42, name: "長崎県" },
			{ code: 43, name: "熊本県" },
			{ code: 44, name: "大分県" },
			{ code: 45, name: "宮崎県" },
			{ code: 46, name: "鹿児島県" },
			{ code: 47, name: "沖縄県" }
		]
	}
];
window.PREF_GROUPS = PREF_GROUPS;

window.showAlert = showAlert;
window.modalControl = modalControl;
window.modalConfirm = modalConfirm;

/**
 * ブラウザ履歴を戻れるかを返す。
 * Navigation API の canGoBack は about:blank などのスキップ対象を除外するため、
 * 直接URLを開いただけの状態で戻ってしまうのを防げる。
 * 未対応ブラウザでは history.length で判定する。
 */
function canGoBackInBrowserHistory() {
	const navigation = window.navigation;
	if (navigation && typeof navigation.canGoBack === "boolean") {
		return navigation.canGoBack;
	}
	return window.history.length > 1;
}

// 戻るボタン: ブラウザ履歴があれば戻り、なければ data-back-btn の既定URLへ遷移する。
// Turbo のクリック処理より先に止めるため capture フェーズで登録する。
document.addEventListener("click", (event) => {
	const target = event.target;
	if (!(target instanceof Element)) return;

	const backButton = target.closest("[data-back-btn]");
	if (!backButton) return;
	if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

	event.preventDefault();

	if (canGoBackInBrowserHistory()) {
		window.history.back();
		return;
	}

	const fallbackUrl = backButton.getAttribute("data-back-btn") ?? "";
	if (fallbackUrl !== "") {
		window.location.assign(fallbackUrl);
	}
}, true);

// グローバルイベント（document レベルなので Turbo 遷移でも1回だけ登録）

// ナンバリング画像が存在しない道路コードでも崩れないよう、読み込み失敗した画像は隠す
document.addEventListener("error", (event) => {
	const target = event.target;
	if (target instanceof HTMLImageElement && target.classList.contains("numbering-img")) {
		target.style.display = "none";
	}
}, true);

document.addEventListener("click", (event) => {
	const target = event.target;
	if (!(target instanceof Element)) return;

	// 設定: アプリバージョンを確認（Windows アプリのネイティブポップアップを開く）
	const checkAppVersionButton = target.closest('[data-btn="check-app-version"]');
	if (checkAppVersionButton) {
		event.preventDefault();
		postToWindowsApp("showPopupVersion");
		return;
	}

	// 設定: キャッシュ管理（モーダル内の一覧・プレビュー・削除）
	const cacheActionButton = target.closest("[data-cache-action]");
	if (cacheActionButton && cacheManagerState) {
		event.preventDefault();
		event.stopPropagation();
		handleCacheManagerAction(cacheActionButton.dataset.cacheAction ?? "", cacheActionButton);
		return;
	}

	// 設定メニュー（ダークモード切替・地図移動データ削除）
	const settingButton = target.closest('[data-btn="settingMenu"]');
	if (settingButton) {
		event.preventDefault();
		openSettingsMenu(settingButton);
		document.querySelector('[data-btn="cache-manager"]')?.addEventListener("click", (event) => {
			// モーダルを開くのでポップオーバーは閉じる
			event.preventDefault();
			event.stopPropagation();
			openCacheManager();
		});
		document.querySelector('[data-btn="remove-latlng"]')?.addEventListener("click", async (event) => {
			// モーダル内で body を書き換えるため、イベントが背景クリック判定へ届いて閉じるのを防ぐ
			event.preventDefault();
			event.stopPropagation();
			const ok = await modalConfirm("地図移動データの削除", "<p>本当に削除しますか？</p>");
			if (!ok) return;
			try {
				localStorage.removeItem(MAP_VIEW_STORAGE_KEY);
			} catch (error) {
				// localStorage が使えない環境では何もしない
			}
			showAlert("地図移動データを削除しました", "success");
		});
		document.querySelector(`[data-btn="show-modal-warning"]`)?.addEventListener("click",showModalWarning);
		return;
	}

	// ログアウト（確認モーダル → POST /api/act/logout → ログイン画面）
	const logoutButton = target.closest('[data-btn="logout"]');
	if (logoutButton) {
		event.preventDefault();
		handleLogout();
		return;
	}

	// アカウントメニュー
	const accountButton = target.closest('[data-btn="actMenu"]');
	if (accountButton) {
		event.preventDefault();
		openAccountMenu(accountButton);
		return;
	}

	// 検索: 色・アイコンの説明
	const searchIconHelpButton = target.closest('[data-btn="search-icon-help"]');
	if (searchIconHelpButton) {
		event.preventDefault();
		openSearchIconHelp();
		return;
	}

	// 検索: 指定検索のやり方
	const matchSearchButton = target.closest('[data-btn="match_search"]');
	if (matchSearchButton) {
		event.preventDefault();
		openMatchSearchHelp();
		return;
	}

	// マップ: 地図について
	const mapDescriptionButton = target.closest('[data-btn="map-desc"]');
	if (mapDescriptionButton) {
		event.preventDefault();
		openMapDescription();
		return;
	}

	// フッター: 各高速道路会社のロゴについて（ページ内リンクをモーダル表示）
	const nexcoLicenseLink = target.closest('[data-btn="nexco-license"]');
	if (nexcoLicenseLink) {
		event.preventDefault();
		event.stopPropagation();
		openNexcoLicense();
		return;
	}

	// 画像拡大
	const expandableImage = target.closest('img[data-img="click-large"]');
	if (expandableImage) {
		event.preventDefault();
		openImageOverlay(expandableImage);
		return;
	}
	const arrow = target.closest(".nav-arrow");
	if (arrow) {
		slideImageOverlay(arrow.dataset.direction);
		return;
	}
	if (target.classList.contains("img-overlay")) {
		closeImageOverlay();
		return;
	}

	// V1 互換: data-click-alert はモーダルでメッセージ表示
	const clickAlert = target.closest("[data-click-alert]");
	if (clickAlert) {
		event.preventDefault();
		modalControl(true, "メッセージ内容", escHtml(clickAlert.dataset.clickAlert ?? ""));
	}
});

document.addEventListener("change", (event) => {
	const target = event.target;
	if (!(target instanceof HTMLInputElement)) return;

	if (target.classList.contains("darkmode-checkbox")) {
		setThemeCookie(target.checked);
		window.location.reload();
		return;
	}

	// Windows アプリ: グローバルホットキー（Ctrl+Shift+H）の有効/無効
	if (target.classList.contains("shortcut-checkbox")) {
		postToWindowsApp(target.checked ? "enableShortcut" : "disableShortcut");
		return;
	}

	// Windows アプリ: サインイン時の自動起動の有効/無効
	if (target.classList.contains("autostart-checkbox")) {
		postToWindowsApp(target.checked ? "enableAutoStart" : "disableAutoStart");
		return;
	}
});

document.addEventListener("keydown", (event) => {
	const overlay = document.querySelector(".img-overlay");
	if (overlay && overlay.classList.contains("show")) {
		if (event.key === "ArrowLeft") {
			event.preventDefault();
			slideImageOverlay("prev");
			return;
		}
		if (event.key === "ArrowRight") {
			event.preventDefault();
			slideImageOverlay("next");
			return;
		}
		if (event.key === "Escape") {
			closeImageOverlay();
			return;
		}
	}

	if (event.key === "Escape") {
		const toggle = modalToggleElement();
		const modal = document.querySelector(".modal");
		if (toggle && toggle.checked && modal && !modal.classList.contains("modal-locked")) {
			modalControl(false);
		}
	}
});

// Turbo ライフサイクル

/**
 * エラーページのちらつき対策。
 * Turbo は 4xx/5xx 応答でも <head> ごと差し替えて描画するため、CSS が一瞬外れて
 * モーダル等がちらつく。エラー応答は preventDefault してフルロードにフォールバックし、
 * サーバーが描画したエラーページをそのまま表示する。
 *
 * 先読み（prefetch）は hover しただけで発生するため、その応答はフルロード対象外にする
 * （prefetch のリクエストは X-Sec-Purpose: prefetch ヘッダで判別できる）。
 */
const prefetchPendingUrls = new Map();

document.addEventListener("turbo:before-fetch-request", (event) => {
	const headers = event.detail?.fetchOptions?.headers ?? {};
	if (headers["X-Sec-Purpose"] !== "prefetch") return;
	const url = event.detail?.url;
	const href = typeof url === "string" ? url : url?.href;
	if (!href) return;
	prefetchPendingUrls.set(href, Date.now());
	if (prefetchPendingUrls.size > 5) {
		const oldest = [...prefetchPendingUrls.entries()].sort((a, b) => a[1] - b[1])[0];
		if (oldest) prefetchPendingUrls.delete(oldest[0]);
	}
});

document.addEventListener("turbo:before-fetch-response", (event) => {
	const fetchResponse = event.detail?.fetchResponse;
	if (!fetchResponse) return;
	const responseUrl = fetchResponse.response?.url ?? "";

	// 先読みの応答はそのまま Turbo に任せる（エラーでもフルロードしない）
	if (responseUrl !== "" && prefetchPendingUrls.has(responseUrl)) {
		const requestedAt = prefetchPendingUrls.get(responseUrl);
		prefetchPendingUrls.delete(responseUrl);
		if (Date.now() - requestedAt < 15000) return;
	}

	if (fetchResponse.statusCode < 400) return;
	event.preventDefault();
	window.location.assign(responseUrl !== "" ? responseUrl : window.location.href);
});

document.addEventListener("turbo:load", () => {
	document.documentElement.dataset.turboReady = "1";
	initPage();
});

const DEV_NOTICE_STORAGE_KEY = "dev-notice-hidden";

document.addEventListener("DOMContentLoaded",() => {
	initPage();
	if(isDevelop && localStorage.getItem(DEV_NOTICE_STORAGE_KEY) !== "true") showModalWarning();
});

document.addEventListener("change",(e) => {
	if(e.target?.id !== "dev-notice-hide") return;
	if(e.target.checked) {
		localStorage.setItem(DEV_NOTICE_STORAGE_KEY,"true");
	} else {
		localStorage.removeItem(DEV_NOTICE_STORAGE_KEY);
	}
});

function showModalWarning() {
	if(!isDevelop) return;

	modalControl(true,"利用上の注意",/* html */ `
		<p>
			このサーバーは、<strong>バージョン2</strong>の開発・デバッグ用です。<br>
			以下の注意点をよく読みご利用下さい。
		</p>
		<ol>
			<li>メール送信は<strong class="text-orange">失敗</strong>します。そのため、新規登録や一時停止対応が動作しません。</li>
			<li>Windows PCで動かしているため、アクセスできないタイミングがあるかもしれません。</li>
			<li>内部モデレーター専用です。<strong class="text-red">絶対に漏らさないでください。</strong></li>
		</ol>
		<label class="dev-notice-checkbox">
			<input type="checkbox" id="dev-notice-hide" ${localStorage.getItem(DEV_NOTICE_STORAGE_KEY) === "true" ? "checked" : ""}>
			理解したので、2度と表示しない
		</label>
	`);
}

// キャッシュされる前にページ固有の状態を後始末する
document.addEventListener("turbo:before-cache", () => {
	runPageCleanups();
	destroyMap();

	// モーダルを閉じてロックを解除
	const modal = document.querySelector(".modal");
	if (modal) {
		modal.classList.remove("modal-locked");
	}
	modalControl(false);

	// 画像拡大オーバーレイを閉じる（開いた状態をキャッシュしない）
	const overlay = document.querySelector(".img-overlay");
	if (overlay) {
		overlay.classList.remove("show");
		const overlayImg = overlay.querySelector(".img-overlay-img");
		if (overlayImg) {
			overlayImg.style.transform = "";
			overlayImg.style.opacity = "";
			overlayImg.removeAttribute("src");
		}
	}

	// ハンバーガー / ナビの開閉状態を戻す
	const hamburger = document.querySelector(".hamburger");
	const navbar = document.querySelector(".navbar");
	if (hamburger) {
		hamburger.classList.remove("active");
		hamburger.setAttribute("aria-expanded", "false");
	}
	if (navbar) navbar.classList.remove("open");

	// 一時アラートを除去
	document.querySelectorAll(".alert").forEach((alert) => alert.remove());

	// hash 移動（popstate）のとき Turbo はキャッシュだけして再描画しないため、
	// APIドキュメントは現在の hash に表示を合わせる（戻る/進む対応）
	window.setTimeout(() => {
		const layout = document.querySelector(".api-docs-layout");
		if (layout?.isConnected && typeof apiDocsShow === "function") {
			apiDocsShow(window.location.hash);
		}
	}, 0);
});

