/* ============================================================
   ハイウェイラジオ 受信マップ アプリ Service Worker
   - アプリシェル: キャッシュファースト（オフライン動作）
   - /api/mobile/list: ネットワークファースト（オフライン時はキャッシュ）
   - その他API: ネットワークのみ（ログイン等の秘匿データはキャッシュしない）
   ============================================================ */
"use strict";

const VERSION = "v0.3.3";
const CACHE_NAME = "hw-mobile-" + VERSION;
const SW_URL = new URL(self.location.href);
const SITE_BASE = SW_URL.pathname.replace(/\/app\/mobile\/sw\.js$/, "");
const LIST_API = SITE_BASE + "/api/mobile/list";

const PRECACHE = [
	"./",
	"./index.html",
	"./app.css",
	"./detect.js",
	"./app.js",
	"./manifest.webmanifest",
	"./icons/icon-192.png",
	"./icons/icon-512.png",
	"./icons/icon-512-maskable.png",
	"./icons/apple-touch-icon.png",
	"/data/img/Header.avif",
	"/data/img/Header-w400.avif",
	"/data/img/no-image.avif",
	"https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.css",
	"https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.min.js",
	"https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free/css/all.min.css",
	"https://fonts.googleapis.com/css2?family=JetBrains+Mono&family=IBM+Plex+Sans+JP&family=Noto+Serif+Hentaigana&display=swap",
];

self.addEventListener("install", event => {
	event.waitUntil((async () => {
		const cache = await caches.open(CACHE_NAME);
		await Promise.allSettled(PRECACHE.map(async url => {
			try { await cache.add(new Request(url, { cache: "reload" })); } catch(e) {}
		}));
		await self.skipWaiting();
	})());
});

self.addEventListener("activate", event => {
	event.waitUntil((async () => {
		const keys = await caches.keys();
		await Promise.all(keys.filter(k => k !== CACHE_NAME && k.startsWith("hw-mobile-")).map(k => caches.delete(k)));
		await self.clients.claim();
	})());
});

// アプリからの「更新」指示: キャッシュを cache:"reload" で再取得する
// （HTTPキャッシュ・古いキャッシュ内容に関係なく最新ファイルを取得できる）
// 完了後、送信元ページに "CACHE_DONE" を返す（ページ側はこれを受けてからリロードする）
self.addEventListener("message", event => {
	if(event.data !== "CACHE_UPDATE") return;
	event.waitUntil((async () => {
		const cache = await caches.open(CACHE_NAME);
		await Promise.allSettled(PRECACHE.map(async url => {
			try {
				const res = await fetch(new Request(url, { cache: "reload" }));
				if(res && (res.ok || res.type === "opaque")) cache.put(url, res.clone());
			} catch(e) {}
		}));
		// 完了通知（クライアントが受信できなくても致命的ではない）
		try {
			if(event.source && "postMessage" in event.source) {
				event.source.postMessage("CACHE_DONE");
			}
		} catch(e) {}
	})());
});

// お知らせ通知のクリック → 該当のお知らせページへ
self.addEventListener("notificationclick", event => {
	event.notification.close();
	const data = event.notification.data || {};
	const base = SW_URL.href.replace(/\/sw\.js$/, "/");
	const target = base + "#/notice/" + (data.id || "");
	event.waitUntil((async () => {
		const clients = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
		for(const client of clients) {
			if("focus" in client) {
				try { await client.navigate(target); } catch(e) {}
				return client.focus();
			}
		}
		return self.clients.openWindow(target);
	})());
});

// ============================================================
// Web Push（お知らせ・バックグラウンド通知）
// サーバー（/api/mobile/push/subscribe）から受信する payload:
//   { id, title, type, body }
// ============================================================
self.addEventListener("push", event => {
	let data = null;
	try { data = event.data ? event.data.json() : null; } catch(e) {
		// JSONでない場合はテキストとして扱う
		try { data = { title: event.data ? event.data.text() : "" }; } catch(e2) {}
	}
	if(!data || typeof data !== "object") data = {};
	const id = String(data.id || "");
	const title = String(data.title || "ハイウェイラジオ 受信マップ");
	const body = String(data.body || "").slice(0, 200);
	event.waitUntil((async () => {
		try {
			await self.registration.showNotification(
				id ? title : "ハイウェイラジオ 受信マップ",
				{
					body: body || "新しいお知らせがあります",
					icon: SW_URL.href.replace(/\/sw\.js$/, "/icons/icon-192.png"),
					badge: SW_URL.href.replace(/\/sw\.js$/, "/icons/icon-192.png"),
					tag: id ? "notice-" + id : "notice-update",
					renotify: !!id,
					data: { id: id, type: data.type || "" },
				}
			);
		} catch(e) {}
	})());
});

// プッシュエンドポイントが変わったとき（ブラウザ側で再登録を促す）
self.addEventListener("pushsubscriptionchange", event => {
	event.waitUntil((async () => {
		const clients = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
		for(const client of clients) {
			try { client.postMessage("PUSH_SUBS_CHANGED"); } catch(e) {}
		}
	})());
});

async function cacheFirst(request) {
	const cache = await caches.open(CACHE_NAME);
	const hit = await cache.match(request);
	if(hit) return hit;
	try {
		const res = await fetch(request);
		if(res && (res.ok || res.type === "opaque")) cache.put(request, res.clone());
		return res;
	} catch(e) {
		return hit || Response.error();
	}
}

async function staleWhileRevalidate(request) {
	const cache = await caches.open(CACHE_NAME);
	const hit = await cache.match(request);
	const update = fetch(request).then(res => {
		if(res && (res.ok || res.type === "opaque")) cache.put(request, res.clone());
		return res;
	}).catch(() => null);
	return hit || (await update) || Response.error();
}

async function networkFirstWithCache(request) {
	const cache = await caches.open(CACHE_NAME);
	try {
		const res = await fetch(request);
		if(res && res.ok) cache.put(request, res.clone());
		return res;
	} catch(e) {
		const hit = await cache.match(request);
		return hit || Response.error();
	}
}

self.addEventListener("fetch", event => {
	const req = event.request;
	if(req.method !== "GET") return;
	const url = new URL(req.url);

	// ナビゲーション（アプリのHTML）
	if(req.mode === "navigate") {
		event.respondWith((async () => {
			try {
				const res = await fetch(req);
				if(res && res.ok) {
					const cache = await caches.open(CACHE_NAME);
					cache.put("./index.html", res.clone());
				}
				return res;
			} catch(e) {
				const cache = await caches.open(CACHE_NAME);
				const hit = await cache.match("./index.html");
				if(hit) return hit;
				const listHit = await cache.match("./");
				return listHit || Response.error();
			}
		})());
		return;
	}

	// 放送局一覧API: ネットワークファースト（オフラインはキャッシュ）
	if(url.origin === location.origin && url.pathname === LIST_API) {
		event.respondWith(networkFirstWithCache(req));
		return;
	}

	// その他のAPI: ネットワークのみ（キャッシュしない）
	if(url.origin === location.origin && url.pathname.indexOf(SITE_BASE + "/api/") === 0) {
		return;
	}

	// 同一オリジンの静的ファイル: キャッシュファースト
	if(url.origin === location.origin) {
		event.respondWith(cacheFirst(req));
		return;
	}

	// CDN等（フォント・CSS・地図タイル・画像）: stale-while-revalidate
	event.respondWith(staleWhileRevalidate(req));
});
