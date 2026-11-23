/* ============================================================
   ハイウェイラジオ 情報まとめ V2 Service Worker
   - 画像（局のサムネイル・現地調査の写真など）と音声（現地調査の録音）を
     ランタイムキャッシュする
   - HTML / API / 地図タイル / モバイルPWA（/app/mobile/）はキャッシュしない
   - 設定「キャッシュ管理」からの一覧取得・個別削除・全削除に応答する
   ============================================================ */
"use strict";

const CACHE_PREFIX = "hw-media-";
const CACHE_VERSION = "v1";
const CACHE_NAME = CACHE_PREFIX + CACHE_VERSION;

/** サイトのベースパス（ルート配備なら ""、サブディレクトリ配備なら "/sub"）。 */
const SITE_BASE = new URL(self.location.href).pathname.replace(/\/sw\.js$/, "");

/** キャッシュに保持する最大件数（超えたら古いものから削除する）。 */
const MAX_ENTRIES = 300;

/** 1ファイルの最大サイズ（Content-Length が取れる場合のみ判定する）。 */
const MAX_FILE_BYTES = 50 * 1024 * 1024;

/**
 * キャッシュ対象にする画像・音声のホスト。
 * 地図タイル（OpenStreetMap / 地理院地図 / Google）など大量の外部画像を
 * 巻き込まないよう、サイトの画像CDNだけを許可する。同一オリジンは常に対象。
 */
const MEDIA_HOSTS = new Set([
	"img.highwayradio.f5.si",
	"highwayradio.f5.si",
]);

const AUDIO_EXTENSION = /\.(mp3|m4a|aac|ogg|oga|opus|wav|flac|weba)$/i;
const IMAGE_EXTENSION = /\.(avif|webp|png|jpe?g|gif|svg|ico|bmp)$/i;

/** Cache API のキー（フラグメントを落とした GET リクエスト）。 */
function cacheKeyFor(url) {
	const parsed = new URL(url);
	parsed.hash = "";
	return new Request(parsed.href);
}

/**
 * キャッシュ対象のリクエストか判定する。
 * @returns {"image"|"audio"|null}
 */
function classifyRequest(request) {
	if (request.method !== "GET") return null;

	let url;
	try {
		url = new URL(request.url);
	} catch (error) {
		return null;
	}
	if (url.protocol !== "http:" && url.protocol !== "https:") return null;

	const path = url.pathname;
	// Service Worker 自身・モバイルPWA（専用SWが担当）・API（秘匿データ）は対象外
	if (path.endsWith("/sw.js")) return null;
	if (path.startsWith(SITE_BASE + "/app/mobile/")) return null;
	if (path.startsWith(SITE_BASE + "/api/")) return null;

	const sameOrigin = url.origin === self.location.origin;
	if (!sameOrigin && !MEDIA_HOSTS.has(url.hostname)) return null;

	if (request.destination === "audio" || AUDIO_EXTENSION.test(path)) return "audio";
	if (request.destination === "image" || IMAGE_EXTENSION.test(path)) return "image";
	return null;
}

function canStore(response) {
	if (!response) return false;
	if (response.type === "opaque") return true;      // クロスオリジン（CORSなし）の画像・音声
	if (response.status !== 200) return false;        // 206 Partial Content は保存不可
	const length = Number(response.headers.get("content-length") ?? 0);
	if (Number.isFinite(length) && length > MAX_FILE_BYTES) return false;
	return true;
}

/** 古いエントリを消して MAX_ENTRIES 件以下に保つ（挿入順 = 古い順）。 */
async function trimCache(cache) {
	try {
		const keys = await cache.keys();
		if (keys.length <= MAX_ENTRIES) return;
		for (const key of keys.slice(0, keys.length - MAX_ENTRIES)) {
			await cache.delete(key);
		}
	} catch (error) {
		// 容量不足などで失敗しても配信は続行する
	}
}

/** レスポンスをキャッシュへ保存する（失敗しても例外は投げない）。 */
async function storeResponse(cache, url, response) {
	try {
		if (!canStore(response)) return false;
		await cache.put(cacheKeyFor(url), response);
		await trimCache(cache);
		return true;
	} catch (error) {
		return false;
	}
}

async function handleMediaRequest(request, kind) {
	let cache = null;
	try {
		cache = await caches.open(CACHE_NAME);
		const cached = await cache.match(cacheKeyFor(request.url), { ignoreVary: true });
		if (cached) return { response: cached, cacheTask: null };
	} catch (error) {
		cache = null;
	}

	// 音声は Range リクエストで来ることが多いが、206 は Cache API に保存できない。
	// Range を外して全体を取得し、キャッシュには完全なレスポンスを保存する。
	let fetchRequest = request;
	if (kind === "audio") {
		try {
			fetchRequest = new Request(request.url, {
				mode: "no-cors",
				credentials: "same-origin",
				cache: "default",
			});
		} catch (error) {
			fetchRequest = request;
		}
	}

	const response = await fetch(fetchRequest);
	const cacheTask = (cache && canStore(response))
		? storeResponse(cache, request.url, response.clone())
		: null;
	return { response, cacheTask };
}

// ------------------------------------------------------------
// インストール / 有効化
// ------------------------------------------------------------

self.addEventListener("install", (event) => {
	// 新しい SW をすぐ有効にして、初回訪問からキャッシュ管理を使えるようにする
	event.waitUntil(self.skipWaiting());
});

self.addEventListener("activate", (event) => {
	event.waitUntil((async () => {
		try {
			const keys = await caches.keys();
			await Promise.all(
				keys
					.filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME)
					.map((key) => caches.delete(key))
			);
		} catch (error) {
			// 旧キャッシュの削除に失敗しても続行する
		}
		await self.clients.claim();
	})());
});

// ------------------------------------------------------------
// fetch: 画像・音声のランタイムキャッシュ
// ------------------------------------------------------------

self.addEventListener("fetch", (event) => {
	const request = event.request;
	const kind = classifyRequest(request);
	if (!kind) return;
	if (request.cache === "only-if-cached" && request.mode !== "same-origin") return;

	const work = handleMediaRequest(request, kind);

	// キャッシュへの保存は応答を待たせず、SW が生きている間（waitUntil）に完了させる
	event.waitUntil(
		work
			.then((result) => result.cacheTask)
			.catch(() => undefined)
	);
	event.respondWith(
		work
			.then((result) => result.response)
			.catch(() => fetch(request))
	);
});

// ------------------------------------------------------------
// 設定「キャッシュ管理」とのメッセージ API
//   CACHE_LIST   → CACHE_LIST_RESULT   { items, count, totalSize }
//   CACHE_DELETE → CACHE_DELETE_RESULT { url, ok }
//   CACHE_CLEAR  → CACHE_CLEAR_RESULT  { ok, removed }
// ------------------------------------------------------------

function cacheEntryName(url) {
	try {
		const parsed = new URL(url);
		const segments = parsed.pathname.split("/").filter(Boolean);
		const name = segments.length > 0 ? decodeURIComponent(segments[segments.length - 1]) : "";
		return name !== "" ? name : parsed.host;
	} catch (error) {
		return String(url);
	}
}

async function listCacheEntries() {
	const cache = await caches.open(CACHE_NAME);
	const keys = await cache.keys();
	const items = [];
	let totalSize = 0;
	let sizeKnown = false;

	for (const key of keys) {
		let response = null;
		try {
			response = await cache.match(key, { ignoreVary: true });
		} catch (error) {
			response = null;
		}

		let parsed = null;
		try {
			parsed = new URL(key.url);
		} catch (error) {
			parsed = null;
		}

		const path = parsed ? parsed.pathname : key.url;
		const kind = AUDIO_EXTENSION.test(path) ? "audio" : "image";
		const contentType = response ? response.headers.get("content-type") : null;
		const length = response ? Number(response.headers.get("content-length") ?? 0) : 0;
		const size = Number.isFinite(length) && length > 0 ? length : null;
		if (size !== null) {
			totalSize += size;
			sizeKnown = true;
		}

		items.push({
			url: key.url,
			name: cacheEntryName(key.url),
			kind,
			size,
			contentType,
			host: parsed ? parsed.host : "",
		});
	}

	// 新しくキャッシュされたものから表示する
	items.reverse();

	return {
		type: "CACHE_LIST_RESULT",
		cacheName: CACHE_NAME,
		count: items.length,
		items,
		totalSize,
		sizeKnown,
	};
}

async function deleteCacheEntry(url) {
	const target = String(url ?? "");
	if (target === "") return { type: "CACHE_DELETE_RESULT", url: target, ok: false };
	const cache = await caches.open(CACHE_NAME);
	let removed = 0;
	try {
		const keys = await cache.keys();
		for (const key of keys) {
			if (key.url === target) {
				if (await cache.delete(key)) removed += 1;
			}
		}
	} catch (error) {
		return { type: "CACHE_DELETE_RESULT", url: target, ok: false };
	}
	return { type: "CACHE_DELETE_RESULT", url: target, ok: removed > 0 };
}

async function clearCache() {
	const cache = await caches.open(CACHE_NAME);
	let removed = 0;
	try {
		const keys = await cache.keys();
		for (const key of keys) {
			if (await cache.delete(key)) removed += 1;
		}
	} catch (error) {
		return { type: "CACHE_CLEAR_RESULT", ok: false, removed };
	}
	return { type: "CACHE_CLEAR_RESULT", ok: true, removed };
}

self.addEventListener("message", (event) => {
	const data = event.data;
	if (!data || typeof data !== "object" || typeof data.type !== "string") return;

	const port = event.ports && event.ports[0] ? event.ports[0] : null;
	const reply = (payload) => {
		try {
			if (port) port.postMessage(payload);
			else if (event.source && "postMessage" in event.source) event.source.postMessage(payload);
		} catch (error) {
			// 応答できない場合は無視する
		}
	};

	event.waitUntil((async () => {
		try {
			switch (data.type) {
				case "CACHE_LIST":
					reply(await listCacheEntries());
					break;
				case "CACHE_DELETE":
					reply(await deleteCacheEntry(data.url));
					break;
				case "CACHE_CLEAR":
					reply(await clearCache());
					break;
				default:
					break;
			}
		} catch (error) {
			reply({ type: data.type + "_RESULT", ok: false, error: String(error) });
		}
	})());
});
