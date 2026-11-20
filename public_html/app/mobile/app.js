"use strict";
/* ============================================================
   ハイウェイラジオ 受信マップ アプリ (SPA)
   - オフライン対応: 放送局一覧を IndexedDB にキャッシュ
   - ビュー: #/top #/search #/station/{id} #/gps #/my #/history #/settings #/about
   ============================================================ */
(() => {
	/* ---------- 定数 ---------- */
	const VERSION = "0.3.3";
	const IS_BETA = 1;
	const APP_PATH = new URL("./", location.href).pathname;          // .../app/mobile/
	const SITE_BASE = APP_PATH.replace(/\/app\/mobile\/?$/, "") || ""; // サイトルート(サブパス対応)

	const API = {
		list:       SITE_BASE + "/api/mobile/list",
		gps:        SITE_BASE + "/api/mobile/gps",
		gpsDelete:  SITE_BASE + "/api/mobile/gps/delete",
		version:    SITE_BASE + "/api/mobile/version",
		pass:       SITE_BASE + "/api/mobile/pass",
		passes:     SITE_BASE + "/api/mobile/passes",
		notices:    SITE_BASE + "/api/mobile/notices",
		notice:     SITE_BASE + "/api/mobile/notice",
		noticeRead: SITE_BASE + "/api/mobile/notice/read",
		pushKey:    SITE_BASE + "/api/mobile/push/key",
		pushSub:    SITE_BASE + "/api/mobile/push/subscribe",
		pushUnsub:  SITE_BASE + "/api/mobile/push/unsubscribe",
		reception:      SITE_BASE + "/api/reception/report",
		receptionHis:   SITE_BASE + "/api/reception/history",
		userInfo:   SITE_BASE + "/api/act/info",
		login:      SITE_BASE + "/api/act/login",
		logout:     SITE_BASE + "/api/act/logout",
		img:        SITE_BASE + "/api/act/img",
		detail:     SITE_BASE + "/api/detail",
		favorite:   SITE_BASE + "/api/act/favorite",
		totpVerify: SITE_BASE + "/api/act/totp?type=verify",
		authnArgs:  SITE_BASE + "/api/act/authn?type=getArgs",
		authnGet:   SITE_BASE + "/api/act/authn?type=processGet",
	};
	const FAV_LIST_DETAIL = SITE_BASE + "/api/act/favorite?list=1&detail=1";
	const BETA_FLAG = {
		0: "",
		1: " (Public β)",
		2: " (Private β)"
	}

	const TURNSTILE_SITEKEY = "0x4AAAAAACwV9qoZ0sWv-R_5";

	const STATUS_MAP = { "-2": "不明", "-1": "廃止", "0": "運用中", "1": "準備中", "2": "休止中", "3": "統合" };
	// アカウントロール（サイトの accountRole() と一致させる）
	const ROLE_NAMES = { "4": "管理者", "3": "モデレーター", "2": "データ検査者", "1": "情報提供者", "0": "利用者" };
	const OPERATOR_NAMES = {
		"e-nexco-1": "北海道道路管制", "e-nexco-2": "新潟道路管制", "e-nexco-3": "仙台道路管制", "e-nexco-4": "岩槻道路管制",
		"c-nexco-1": "川崎道路管制", "c-nexco-2": "八王子道路管制", "c-nexco-3": "一宮道路管制", "c-nexco-4": "金沢道路管制",
		"w-nexco-1": "吹田道路管制", "w-nexco-2": "四国管制", "w-nexco-3": "中国管制", "w-nexco-4": "九州管制",
		"mlit": "国土交通省", "nagoya": "名古屋高速", "hanshin": "阪神高速", "pref": "都道府県警察",
		"honshi": "本四路側", "fukuoka": "福岡高速", "other": "その他", "unknown": "不明",
	};
	const PREF_NAMES = ["", "北海道", "青森県", "岩手県", "宮城県", "秋田県", "山形県", "福島県", "茨城県", "栃木県", "群馬県",
		"埼玉県", "千葉県", "東京都", "神奈川県", "新潟県", "富山県", "石川県", "福井県", "山梨県", "長野県", "岐阜県",
		"静岡県", "愛知県", "三重県", "滋賀県", "京都府", "大阪府", "兵庫県", "奈良県", "和歌山県", "鳥取県", "島根県",
		"岡山県", "広島県", "山口県", "徳島県", "香川県", "愛媛県", "高知県", "福岡県", "佐賀県", "長崎県", "熊本県",
		"大分県", "宮崎県", "鹿児島県", "沖縄県"];
	const GEN_MAP = { "1": "初代", "2": "第2世代", "3": "第3世代", "4": "第4世代", "5": "第5世代", "88": "路側情報板（縦）", "89": "路側情報板（横）", "99": "なし" };
	const CABLE_MAP = { "0": "中央分離帯", "1": "路肩", "2": "中央分離帯＋路肩", "3": "その他" };
	const LINE_UP_COLOR = "#0063c6";
	const LINE_DOWN_COLOR = "#009ec6";

	/* ---------- 設定（localStorage） ---------- */
	const DEFAULT_SETTINGS = {
		inside: 250,        // 放送区間内判定距離 (m)
		near: 1000,         // まもなく判定距離 (m)
		gpsInterval: 3,     // GPS計測間隔 (秒)
		autoDetect: true,   // 自動放送検出
		recordAudio: false, // 音声をデバイスに保存
		useSpeech: true,    // Web Speech API 文字起こし
		mapZoomOnLocate: 14,
		gpsDeviceId: null,  // 選択済みオーディオデバイス
		autoCheckUpdate: true, // 起動時に更新チェック
		sharePassAccount: false, // 通過実績にアカウント情報を付与するか
		noticeNotify: false, // お知らせ通知（ブラウザ通知）
		gpsContinuous: false, // GPS連続計測（放送区間ごとに自動保存して次の計測へ）
		detectSensitivity: "standard", // 音声検出の感度 (low/standard/high)
		detectRelease: 6,   // 放送終了と判定するまでのノイズ継続時間（秒）
		listTtlDays: 7,    // 放送局一覧の自動更新期間（日）
	};
	let settings = { ...DEFAULT_SETTINGS };
	try { Object.assign(settings, JSON.parse(localStorage.getItem("hw-mobile-settings") || "{}")); } catch(e) {}

	function saveSettings() {
		localStorage.setItem("hw-mobile-settings", JSON.stringify(settings));
		applyDark();
	}

	function applyDark() {
		const dark = settings.dark === null
			? matchMedia("(prefers-color-scheme: dark)").matches
			: settings.dark;
		document.documentElement.classList.toggle("dark", !!dark);
		try { document.cookie = "isDark=" + (dark ? "true" : "false") + "; path=/; max-age=" + 60 * 60 * 24 * 365; } catch(e) {}
		return !!dark;
	}

	/* ---------- ユーティリティ ---------- */
	const $ = sel => document.querySelector(sel);
	const appEl = () => $("#app");

	function esc(s) {
		return String(s ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");
	}

	// 詳細ページURL（/detail/<道路コード>-<局名>）。道路コードが無い局は UUID にフォールバックする
	function detailPath(station) {
		const roadCode = String(station?.road_code ?? "").trim();
		return roadCode !== ""
			? `${SITE_BASE}/detail/${encodeURIComponent(roadCode)}-${encodeURIComponent(station?.name ?? "")}`
			: `${SITE_BASE}/detail/${encodeURIComponent(station?.id ?? "")}`;
	}

	let toastTimer = null;
	function toast(msg, type = "") {
		const el = $("#toast");
		if(!el) return;
		el.textContent = msg;
		el.className = "toast show" + (type ? " " + type : "");
		clearTimeout(toastTimer);
		toastTimer = setTimeout(() => { el.className = "toast"; }, 3200);
	}

	/* ---------- 確認モーダル ---------- */
	let modalOnOk = null;
	let modalOnCancel = null;

	function closeModal() {
		const m = $("#modal");
		if(m) m.hidden = true;
		modalOnOk = null;
		modalOnCancel = null;
	}

	function cancelModal() {
		const fn = modalOnCancel;
		closeModal();
		if(fn) { try { fn(); } catch(e) {} }
	}

	function showConfirmModal(opts) {
		opts = opts || {};
		$("#modalTitle").textContent = opts.title || "確認";
		$("#modalBody").innerHTML = opts.message || "";
		const ok = $("#modalOk");
		if(ok) {
			ok.textContent = opts.okText || "OK";
			ok.className = "btn" + (opts.danger ? " danger" : "");
		}
		const cancel = $("#modalCancel");
		if(cancel) cancel.textContent = opts.cancelText || "キャンセル";
		modalOnOk = opts.onOk || null;
		modalOnCancel = opts.onCancel || null;
		$("#modal").hidden = false;
	}

	function initModal() {
		$("#modalOk").addEventListener("click", async () => {
			const fn = modalOnOk;
			closeModal();
			if(fn) { try { await fn(); } catch(e) { console.error("[app] modal onOk error:", e); } }
		});
		$("#modalCancel").addEventListener("click", cancelModal);
		document.querySelectorAll("[data-modal-close]").forEach(el => el.addEventListener("click", cancelModal));
		document.addEventListener("keydown", e => { if(e.key === "Escape") cancelModal(); });
	}

	/* ---------- アップデートチェック ---------- */

	function semverCompare(a, b) {
		// "1.2.3" 同士を比較。a > b なら 1, a < b なら -1
		const pa = String(a).split(".").map(n => parseInt(n, 10) || 0);
		const pb = String(b).split(".").map(n => parseInt(n, 10) || 0);
		for(let i = 0; i < Math.max(pa.length, pb.length); i++) {
			const x = pa[i] || 0, y = pb[i] || 0;
			if(x > y) return 1;
			if(x < y) return -1;
		}
		return 0;
	}

	/** 更新適用: キャッシュを最新化してSWを更新し、再読み込みする */
	async function applyAppUpdate() {
		showConfirmModal({
			title: "アップデートしています",
			message: /* html */ `<p>現在新しいアップデートを適応中です。</p><p><strong>そのままお待ちください。</strong></p>`,
		});

		try {
			if("serviceWorker" in navigator) {
				// SWがまだこのページを制御していない場合は、まず制御される/登録されるまで待つ
				if(!navigator.serviceWorker.controller) {
					try { await navigator.serviceWorker.register("./sw.js", { updateViaCache: "none" }); } catch(e) {}
					await new Promise(resolve => {
						const t = setTimeout(resolve, 6000);
						navigator.serviceWorker.addEventListener("controllerchange", () => { clearTimeout(t); resolve(); }, { once: true });
					});
				}
				if(navigator.serviceWorker.controller) {
					// SWにキャッシュ再取得を指示（cache:"reload" でHTTPキャッシュも迂回）。
					// 通信が遅いタブレット等でも必ず完了を待つ（完了通知 or 最大30秒でタイムアウト）
					const done = new Promise(resolve => {
						const onMsg = event => {
							if(event.data === "CACHE_DONE") {
								navigator.serviceWorker.removeEventListener("message", onMsg);
								resolve();
							}
						};
						navigator.serviceWorker.addEventListener("message", onMsg);
					});
					navigator.serviceWorker.controller.postMessage("CACHE_UPDATE");
					const timeout = new Promise(resolve => setTimeout(resolve, 30000));
					await Promise.race([done, timeout]);

					// sw.js自体が変わっている場合に備えて更新確認
					const reg = await navigator.serviceWorker.getRegistration();
					if(reg) {
						await reg.update();
						// 新しいSWがアクティブ化（controllerchange）したら再読み込み
						await new Promise(resolve => {
							const t = setTimeout(resolve, 6000);
							navigator.serviceWorker.addEventListener("controllerchange", () => { clearTimeout(t); resolve(); }, { once: true });
						});
					}
				}
			}
		} catch(e) {
			console.error("[app] SW update error:", e);
		}
		setTimeout(() => location.reload(), 350);
	}

	/**
	 * 更新チェック。サーバー管理の `/api/mobile/version` のバージョンと
	 * 実行中のアプリの VERSION を比較するだけ。
	 * @param {boolean} interactive true= 結果をトーストで通知（設定画面の手動チェック用）
	 * @returns 更新ありなら true
	 */
	async function checkForUpdate(interactive = false) {
		try {
			const info = await fetchJSON(API.version);
			const latest = info.version || null;
			if(!latest) {
				if(interactive) toast("バージョン情報を取得できませんでした", "error");
				return false;
			}
			if(semverCompare(latest, VERSION) > 0) {
				showConfirmModal({
					title: "アップデートがあります",
					message: /* html */ `新しいバージョン <b>Ver ${esc(latest)}</b> が公開されています。<br>` +
						/* html */ `現在のバージョン: Ver ${esc(VERSION)}${BETA_FLAG[IS_BETA]}<br>` +
						/* html */ `<small>「更新する」でアプリを再読み込みして最新版に切り替えます。</small>`,
					okText: "更新する",
					cancelText: "後で",
					onOk: applyAppUpdate,
				});
				return true;
			}
			if(interactive) toast(`最新バージョンです（Ver ${esc(VERSION)}${BETA_FLAG[IS_BETA]}）`, "success");
			return false;
		} catch(e) {
			if(interactive) toast("更新チェックに失敗しました。通信環境を確認してください", "error");
			return false;
		}
	}

	function fmtDateTime(str) {
		if(!str) return "—";
		const d = new Date(String(str).replace(" ", "T") + (String(str).length === 19 ? "+09:00" : ""));
		if(isNaN(d)) return String(str);
		const p = n => String(n).padStart(2, "0");
		return `${d.getFullYear()}/${p(d.getMonth() + 1)}/${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`;
	}

	function fmtDuration(sec) {
		const m = Math.floor(sec / 60), s = Math.floor(sec % 60);
		return `${m}分${String(s).padStart(2, "0")}秒`;
	}

	async function fetchJSON(url, opts = {}) {
		const ctrl = new AbortController();
		const t = setTimeout(() => ctrl.abort(), 20000);
		try {
			const res = await fetch(url, { ...opts, credentials: "same-origin", signal: ctrl.signal });
			let data = null;
			try { data = await res.json(); } catch(e) {}
			if(!res.ok) {
				const err = new Error("HTTP " + res.status);
				err.status = res.status;
				err.data = data;
				throw err;
			}
			return data;
		} finally { clearTimeout(t); }
	}

	/* ---------- IndexedDB ---------- */
	const IDB_NAME = "highway-mobile";
	let _db = null;
	function idbOpen() {
		return new Promise((resolve, reject) => {
			if(_db) return resolve(_db);
			const req = indexedDB.open(IDB_NAME, 1);
			req.onupgradeneeded = e => {
				const db = e.target.result;
				if(!db.objectStoreNames.contains("kv")) db.createObjectStore("kv", { keyPath: "key" });
				if(!db.objectStoreNames.contains("queue")) db.createObjectStore("queue", { keyPath: "id", autoIncrement: true });
				if(!db.objectStoreNames.contains("recordings")) db.createObjectStore("recordings", { keyPath: "id", autoIncrement: true });
			};
			req.onsuccess = () => { _db = req.result; resolve(_db); };
			req.onerror = () => reject(req.error);
		});
	}

	function idbRequest(req) {
		return new Promise((resolve, reject) => {
			req.onsuccess = () => resolve(req.result);
			req.onerror = () => reject(req.error);
		});
	}

	async function idbSet(store, value) {
		const db = await idbOpen();
		const tx = db.transaction(store, "readwrite");
		tx.objectStore(store).put(value);
		return new Promise(res => { tx.oncomplete = res; tx.onerror = () => res(); });
	}

	async function idbGet(store, key) {
		const db = await idbOpen();
		return idbRequest(db.transaction(store).objectStore(store).get(key));
	}

	async function idbAll(store) {
		const db = await idbOpen();
		return idbRequest(db.transaction(store).objectStore(store).getAll());
	}

	async function idbDelete(store, key) {
		const db = await idbOpen();
		const tx = db.transaction(store, "readwrite");
		tx.objectStore(store).delete(key);
		return new Promise(res => { tx.oncomplete = res; tx.onerror = () => res(); });
	}

	/* ---------- 放送局データ ---------- */
	let stations = [];
	let stationsServerTime = null;
	let listSyncedAt = 0;

	async function loadStations(force = false) {
		if(stations.length && stationsServerTime && !force) return;
		const cached = await idbGet("kv", "stations");
		const ttlDays = Math.max(1, Number(settings.listTtlDays) || 7); // 設定で変更可（既定7日）
		const cacheAge = cached ? (Date.now() - (cached.syncedAt || 0)) : Infinity;
		if(cached && cached.data && !force && cacheAge < ttlDays * 24 * 60 * 60 * 1000) {
			stations = cached.data.stations || [];
			stationsServerTime = cached.data.server_time;
			listSyncedAt = cached.syncedAt;
			return;
		}
		// ネットワーク取得
		const data = await fetchJSON(API.list);
		if(data && data.status && Array.isArray(data.stations)) {
			stations = data.stations;
			stationsServerTime = data.server_time;
			listSyncedAt = Date.now();
			await idbSet("kv", { key: "stations", data: { server_time: data.server_time, stations: data.stations }, syncedAt: Date.now() });
			return;
		}
		// フォールバック: 古いキャッシュがあれば使う
		if(cached && cached.data) {
			stations = cached.data.stations || [];
			stationsServerTime = cached.data.server_time;
			listSyncedAt = cached.syncedAt;
			return;
		}
		throw new Error("放送局一覧を取得できませんでした");
	}

	function stationById(id) {
		return stations.find(s => s.id === id) || null;
	}

	/* ---------- アカウント ---------- */
	let user = null;
	let userLoaded = false;
	// パスワードは通ったが、二要素認証（TOTP）のコードが未入力の状態
	let pendingTotp = false;

	async function fetchUser(force = false) {
		if(userLoaded && !force) return user;
		userLoaded = true;
		try {
			const data = await fetchJSON(API.userInfo);
			// パスワードのみでログインし二要素認証が未完了の間は、コード入力ステップへ誘導する
			if(data && data.totp_pending === true) {
				pendingTotp = true;
				user = null;
			} else {
				pendingTotp = false;
				user = data.data;
			}
		} catch(e) {
			console.error("[app] fetchUser error:", e && e.message, e && e.status, e && e.data);
			user = null;
		}
		return user;
	}

	async function doLogin(identifier, password, token) {
		const data = await fetchJSON(API.login, {
			method: "POST",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({ user: identifier, password, "cf-turnstile-response": token }),
		});
		return data;
	}

	/** 二要素認証（TOTP）のコードを検証する */
	async function doTotpVerify(code) {
		const data = await fetchJSON(API.totpVerify, {
			method: "POST",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({ code }),
		});
		// コード違い・ロック時は HTTP 200 + {status:false,code:N} で返るため、ここでエラーにする
		if(data && data.status === false) {
			const err = new Error("TOTP verify failed");
			err.data = data;
			throw err;
		}
		return data;
	}

	/* ---------- パスキー（WebAuthn） ---------- */

	/** base64url → ArrayBuffer（js/act.js と同じ） */
	function b64urlToBuffer(value) {
		return Uint8Array.from(atob(String(value).replace(/-/g, "+").replace(/_/g, "/")), c => c.charCodeAt(0)).buffer;
	}

	/** ArrayBuffer → base64url（js/act.js と同じ） */
	function bufferToB64url(buffer) {
		return btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
	}

	/** パスキーでログインする（Turnstile 不要） */
	async function doPasskeyLogin() {
		const args = await fetchJSON(API.authnArgs);
		if(!args || args.status === false || !args.publicKey) throw new Error("パスキーの認証情報を取得できませんでした");
		const publicKey = args.publicKey;
		publicKey.challenge = b64urlToBuffer(publicKey.challenge);
		if(publicKey.allowCredentials) {
			publicKey.allowCredentials = publicKey.allowCredentials.map(cred => ({ ...cred, id: b64urlToBuffer(cred.id) }));
		}
		const credential = await navigator.credentials.get({ publicKey });
		const data = await fetchJSON(API.authnGet, {
			method: "POST",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({
				id: bufferToB64url(credential.rawId),
				clientDataJSON: bufferToB64url(credential.response.clientDataJSON),
				authenticatorData: bufferToB64url(credential.response.authenticatorData),
				signature: bufferToB64url(credential.response.signature),
			}),
		});
		if(data && data.status === false) {
			const err = new Error("Passkey login failed");
			err.data = data;
			throw err;
		}
		return data;
	}

	async function doLogout() {
		try {
			await fetchJSON(API.logout, { method: "POST" });
		} catch(e) {
			console.error("[app] logout error:", e && e.message);
		}
		user = null;
		userLoaded = true;
		pendingTotp = false;
	}

	/* ---------- お気に入り ---------- */
	let favSet = new Set();      // お気に入り中の放送局UUID
	let favLoaded = false;

	async function loadFavs(force = false) {
		if(favLoaded && !force) return favSet;
		favSet = new Set();
		try {
			const u = await fetchUser();
			if(u) {
				const res = await fetchJSON(API.favorite + "?list=1");
				favSet = new Set((res.data || []).filter(id => typeof id === "string"));
			}
		} catch(e) {
			// 未ログイン・オフライン時は空のまま
		}
		favLoaded = true;
		return favSet;
	}

	function favStarHtml(id) {
		const on = favSet.has(id);
		return /* html */ `<span class="fav-star${on ? " active" : ""}" data-fav-id="${esc(id)}" role="button" tabindex="0"
			aria-label="お気に入り" title="${on ? "お気に入りを解除" : "お気に入りに追加"}"><i class="fa-solid fa-star"></i></span>`;
	}

	/** 表示中の★の表示を現在の状態に合わせる */
	function refreshFavStars() {
		document.querySelectorAll(".fav-star[data-fav-id]").forEach(el => {
			const on = favSet.has(el.dataset.favId);
			el.classList.toggle("active", on);
			el.title = on ? "お気に入りを解除" : "お気に入りに追加";
			el.setAttribute("aria-label", on ? "お気に入りを解除" : "お気に入りに追加");
		});
	}

	async function toggleFav(id) {
		const u = await fetchUser();
		if(!u) {
			toast("お気に入りはログインが必要です", "warning");
			return;
		}
		const on = !favSet.has(id);
		try {
			const res = await fetchJSON(API.favorite, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				body: JSON.stringify({ map_id: id, on }),
			});
			if(res.status !== false) {
				if(on) favSet.add(id); else favSet.delete(id);
				refreshFavStars();
				toast(on ? "お気に入りに追加しました" : "お気に入りを解除しました", "success");
				return;
			}
			throw new Error("status false");
		} catch(e) {
			toast("お気に入りを更新できませんでした", "error");
		}
	}

	/* ---------- Web Push（バックグラウンドお知らせ通知） ---------- */
	let pushVapidKey = null;
	async function getPushKey() {
		if(pushVapidKey) return pushVapidKey;
		const res = await fetchJSON(API.pushKey);
		pushVapidKey = res.key;
		return pushVapidKey;
	}

	function urlBase64ToUint8Array(base64String) {
		const padding = "=".repeat((4 - (base64String.length % 4)) % 4);
		const base64 = (base64String + padding).replace(/-/g, "+").replace(/_/g, "/");
		const raw = atob(base64);
		const arr = new Uint8Array(raw.length);
		for(let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
		return arr;
	}

	/** ブラウザにサブスクリプションを作成し、サーバー（アカウント）に登録する */
	async function pushSubscribe() {
		if(!("serviceWorker" in navigator) || !("PushManager" in window)) return false;
		const u = await fetchUser();
		if(!u) return false;
		try {
			const reg = await navigator.serviceWorker.ready;
			let sub = await reg.pushManager.getSubscription();
			if(!sub) {
				const key = await getPushKey();
				sub = await reg.pushManager.subscribe({
					userVisibleOnly: true,
					applicationServerKey: urlBase64ToUint8Array(key),
				});
			}
			const j = sub.toJSON();
			if(!j.endpoint || !j.keys) return false;
			const res = await fetchJSON(API.pushSub, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				body: JSON.stringify({ endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth }),
			});
			return res.status !== false;
		} catch(e) {
			console.error("[app] pushSubscribe:", e && e.message);
			return false;
		}
	}

	/** サブスクリプションを解除（サーバー → ブラウザの順） */
	async function pushUnsubscribe() {
		if(!("serviceWorker" in navigator) || !("PushManager" in window)) return false;
		try {
			const reg = await navigator.serviceWorker.ready;
			const sub = await reg.pushManager.getSubscription();
			if(sub) {
				const j = sub.toJSON();
				if(j.endpoint) {
					try {
						await fetchJSON(API.pushUnsub, {
							method: "POST",
							headers: { "Content-Type": "application/json" },
							body: JSON.stringify({ endpoint: j.endpoint }),
						});
					} catch(e) {}
				}
				await sub.unsubscribe();
			}
			return true;
		} catch(e) {
			console.error("[app] pushUnsubscribe:", e && e.message);
			return false;
		}
	}

	/** 設定ON時に、登録がなければサブスクリプションを作成・サーバー登録する */
	async function ensurePushSync() {
		if(!settings.noticeNotify) return false;
		if(!("serviceWorker" in navigator) || !("PushManager" in window)) return false;
		const u = await fetchUser();
		if(!u) return false;
		try {
			const reg = await navigator.serviceWorker.ready;
			const sub = await reg.pushManager.getSubscription();
			if(sub) return true; // すでに登録済み
			return await pushSubscribe();
		} catch(e) {
			return false;
		}
	}

	/* ---------- ジオ・距離計算 ---------- */
	let lastPos = null;          // {lat,lng,acc,ts}
	let lastHeading = null;      // 度 (0=北)
	let posHistory = [];         // 直近位置 (傾き推定用)

	function distPointToSegment(lat, lng, a, b) {
		// a,b = [lng,lat]
		const kLat = 111320;
		const kLng = 111320 * Math.cos((lat * Math.PI) / 180);
		const px = lng * kLng, py = lat * kLat;
		const ax = a[0] * kLng, ay = a[1] * kLat;
		const bx = b[0] * kLng, by = b[1] * kLat;
		const dx = bx - ax, dy = by - ay;
		const len2 = dx * dx + dy * dy;
		if(len2 <= 0) return Math.hypot(px - ax, py - ay);
		let t = ((px - ax) * dx + (py - ay) * dy) / len2;
		t = Math.max(0, Math.min(1, t));
		return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
	}

	function polyDist(lat, lng, line) {
		// 最短距離と最寄り点・セグメント情報
		let best = null;
		const n = line.length;
		for(let i = 0; i < n - 1; i++) {
			const a = line[i], b = line[i + 1];
			if(!Array.isArray(a) || !Array.isArray(b) || a.length < 2 || b.length < 2) continue;
			const kLat = 111320;
			const kLng = 111320 * Math.cos((lat * Math.PI) / 180);
			const px = lng * kLng, py = lat * kLat;
			const ax = a[0] * kLng, ay = a[1] * kLat;
			const bx = b[0] * kLng, by = b[1] * kLat;
			const dx = bx - ax, dy = by - ay;
			const len2 = dx * dx + dy * dy;
			let t = len2 > 0 ? ((px - ax) * dx + (py - ay) * dy) / len2 : 0;
			t = Math.max(0, Math.min(1, t));
			const cx = ax + t * dx, cy = ay + t * dy;
			const d = Math.hypot(px - cx, py - cy);
			if(best === null || d < best.d) {
				best = { d, lat: cy / kLat, lng: cx / kLng, seg: i, t };
			}
		}
		if(best) return best;
		if(n > 0) {
			const a = line[0];
			const kLat = 111320, kLng = 111320 * Math.cos((lat * Math.PI) / 180);
			return { d: Math.hypot((lng - a[0]) * kLng, (lat - a[1]) * kLat), lat: a[1], lng: a[0], seg: 0, t: 0 };
		}
		return null;
	}

	function stationDist(pos, st) {
		let best = null;
		for(const line of [st.line_up, st.line_down]) {
			if(!Array.isArray(line) || line.length === 0) continue;
			const r = polyDist(pos.lat, pos.lng, line);
			if(r && (best === null || r.d < best.d)) best = r;
		}
		return best;
	}

	function nearestStation(pos) {
		let best = null;
		for(const st of stations) {
			const r = stationDist(pos, st);
			if(r && (best === null || r.d < best.d)) best = { st, ...r };
		}
		return best;
	}

	function computeHeading() {
		// 最新2点から進行方向（度）
		if(posHistory.length < 2) return null;
		const [p1, p2] = posHistory.slice(-2);
		const dlat = p2.lat - p1.lat;
		const dlng = p2.lng - p1.lng;
		if(Math.hypot(dlat, dlng) < 0.00003) return null; // 3m 未満はノイズ
		let deg = (Math.atan2(dlng * Math.cos(p1.lat * Math.PI / 180), dlat) * 180) / Math.PI;
		return (deg + 360) % 360;
	}

	/* 現在の状況分類 */
	function classify(pos) {
		const near = nearestStation(pos);
		if(!near) return { state: "none", st: null, d: null };
		const d = near.d;
		if(d <= settings.inside) return { state: "inside", st: near.st, d, pt: near };
		if(d <= settings.near) {
			// 進行方向が分かる場合、後方の区間は「通り過ぎた」扱いにする
			const heading = lastHeading;
			if(heading !== null && posHistory.length >= 2) {
				const b = posHistory[posHistory.length - 1];
				const a = posHistory[posHistory.length - 2];
				const bearing = (Math.atan2((near.lng - a.lng) * Math.cos(a.lat * Math.PI / 180), near.lat - a.lat) * 180 / Math.PI + 360) % 360;
				const diff = Math.abs(((bearing - heading + 540) % 360) - 180);
				if(diff < 75 || diff > 285) {} // 前方
				else if(diff > 105 && diff < 255) return { state: "passed", st: near.st, d, pt: near };
			}
			return { state: "approach", st: near.st, d, pt: near };
		}
		return { state: "none", st: near.st, d, pt: near };
	}

	let watchId = null;
	let watchStartedAt = 0;
	const geoListeners = [];

	function stopWatch() {
		if(watchId !== null) {
			navigator.geolocation.clearWatch(watchId);
			watchId = null;
		}
	}

	function startWatch(intervalSec) {
		stopWatch();
		if(!("geolocation" in navigator)) return;
		watchStartedAt = Date.now();
		watchId = navigator.geolocation.watchPosition(
			p => {
				const pos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy || null, ts: Date.now(), speed: p.coords.speed };
				lastPos = pos;
				posHistory.push(pos);
				if(posHistory.length > 30) posHistory.shift();
				lastHeading = computeHeading();
				geoListeners.forEach(fn => { try { fn(pos); } catch(e) {} });
			},
			() => {},
			{ enableHighAccuracy: true, maximumAge: 3000, timeout: 15000 }
		);
	}

	/* ---------- 通過実績（放送局付近で50km/h以上を1回記録したら送信） ---------- */
	const PASS_MIN_SPEED = 50 / 3.6;          // 50km/h → m/s
	const PASS_SENT_KEY = "hw-pass-sent:";   // 局ごとの連続送信防止（30分）
	let passTarget = null;                   // 現在近くにいる局
	let passMaxSpeed = 0;                    // その間に観測した最高速度

	function trackPass(pos) {
		if(!pos || !("lat" in pos)) return;
		// 最新の速度: GPSの速値（0や未提供なら）前回位置から推定
		const now = Date.now();
		const prev = posHistory[posHistory.length - 2];
		let speed = (typeof pos.speed === "number" && pos.speed > 0.5) ? pos.speed : null;
		if(speed === null && prev && pos.ts - prev.ts > 500 && pos.ts - prev.ts < 15000) {
			const d = Math.hypot((pos.lat - prev.lat) * 111320, (pos.lng - prev.lng) * 111320 * Math.cos(pos.lat * Math.PI / 180));
			speed = d / ((pos.ts - prev.ts) / 1000);
		}
		if(speed === null) return;

		const n = nearestStation(pos);
		const st = n && n.d <= settings.near ? n.st : null;
		if(st) {
			if(!passTarget || passTarget.id !== st.id) {
				passTarget = st;
				passMaxSpeed = 0;
			}
			passMaxSpeed = Math.max(passMaxSpeed, speed);
			if(passMaxSpeed >= PASS_MIN_SPEED && !passSentRecently(st.id)) {
				sendPassOnce(st);
			}
		} else {
			// 放送局から離れたらリセット
			passTarget = null;
			passMaxSpeed = 0;
		}
	}

	function passSentRecently(stationId) {
		try {
			const last = Number(localStorage.getItem(PASS_SENT_KEY + stationId) || 0);
			return Date.now() - last < 30 * 60 * 1000;
		} catch(e) { return false; }
	}

	async function sendPassOnce(st) {
		const key = PASS_SENT_KEY + st.id;
		try {
			localStorage.setItem(key, String(Date.now())); // 二重送信防止（先にマーク）
			await fetchJSON(API.pass, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				body: JSON.stringify({
					map_id: st.id,
					ts: new Date().toISOString(),
					publish: !!settings.sharePassAccount, // サーバー側でセッションと照合してactを決める
				}),
			});
		} catch(e) {
			// クールダウン(429)等はそのまま、通信系は送信可能に戻す
			if(!e.status || e.status === 429 || e.status === 400) {
				try { localStorage.removeItem(key); } catch(e2) {}
			}
		}
	}

	/* ---------- マップ ---------- */
	let activeMap = null;
	function destroyMap() {
		if(activeMap) {
			try { activeMap.remove(); } catch(e) {}
			activeMap = null;
		}
	}

	function baseTile() {
		return L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
			subdomains: "abc", maxZoom: 20, maxNativeZoom: 19,
			detectRetina: true,
			referrerPolicy: "strict-origin-when-cross-origin",
		});
	}

	function initMap(elId, opts = {}) {
		destroyMap();
		const map = L.map(elId, { center: opts.center || [35.65, 137.5], zoom: opts.zoom || 5, zoomControl: true });
		baseTile().addTo(map);
		L.control.scale({ imperial: false }).addTo(map);
		activeMap = map;
		setTimeout(() => { try { map.invalidateSize(); } catch(e) {} }, 60);
		return map;
	}

	function drawStationLine(map, st, highlight) {
		for(const [line, color, key] of [[st.line_up, LINE_UP_COLOR, "up"], [st.line_down, LINE_DOWN_COLOR, "down"]]) {
			if(!Array.isArray(line) || line.length < 2) continue;
			const latlngs = line.map(c => [c[1], c[0]]);
			const weight = highlight ? 5 : 3;
			const opacity = highlight ? 0.95 : 0.55;
			L.polyline(latlngs, { color, weight, opacity }).addTo(map);
		}
	}

	function drawUserMarker(map, pos) {
		if(!pos) return;
		if(map._userMarker) {
			map._userMarker.setLatLng([pos.lat, pos.lng]);
		} else {
			// マーカー: 周りは白(#fff)、中は青(#1E88E5)
			map._userMarker = L.circleMarker([pos.lat, pos.lng], { 
				radius: 7, 
				color: "#fff",          // 周りの縁取り
				weight: 2, 
				fillColor: "#1E88E5",   // 中の色 (青)
				fillOpacity: 1 
			}).addTo(map);
		}
		if(map._userCircle) {
			map._userCircle.setLatLng([pos.lat, pos.lng]).setRadius(pos.acc || 30);
		} else {
			// 精度円: 青系
			map._userCircle = L.circle([pos.lat, pos.lng], { 
				radius: pos.acc || 30, 
				color: "#1E88E5",         // 枠線
				fillColor: "#1E88E5",     // 塗りつぶし
				fillOpacity: 0.15,        // 中は薄い青
				weight: 1 
			}).addTo(map);
		}
	}

	/* ---------- フッター（放送確認ボタン） ---------- */
	let passedInfo = null; // {stationId, passedAt}
	let lastReportAt = 0;

	function updateReceptionZone(ctx) {
		const zone = $("#receptionZone");
		if(!zone) return;
		const nowSec = Date.now() / 1000;
		let active = null;
		if(ctx && (ctx.state === "inside" || ctx.state === "approach" || ctx.state === "passed")) active = ctx;
		else if(passedInfo && nowSec - passedInfo.passedAt < 240) active = { st: stationById(passedInfo.stationId), passed: true };
		if(!active || !active.st) { zone.innerHTML = ""; return; }
		const st = active.st;
		const label = active.state === "approach" ? "まもなく放送区間" : (active.state === "passed" || active.passed ? "通り過ぎた放送区間" : "放送区間中");
		zone.innerHTML = /* html */ `
			<div class="reception-card">
				<h3><i class="fa-solid fa-radio"></i> ${label}: <b>${esc(st.name)}局</b></h3>
				<p>${esc(st.road_name || "")} の放送は聞こえましたか？</p>
				<div class="reception-buttons">
					<button class="btn small" data-heard="1"><i class="fa-solid fa-circle-check"></i> 放送していた</button>
					<button class="btn small secondary" data-heard="0"><i class="fa-solid fa-circle-xmark"></i> 放送していなかった</button>
				</div>
			</div>`;
		zone.querySelectorAll("button[data-heard]").forEach(btn => {
			btn.addEventListener("click", async () => {
				const heard = btn.dataset.heard === "1" ? 1 : 0;
				btn.disabled = true;
				const u = await fetchUser();
				if(!u) { toast("マイページからログインしてください", "warning"); btn.disabled = false; location.hash = "#/my"; return; }
				if(Date.now() - lastReportAt < 5000) { toast("少し待ってから送信してください"); btn.disabled = false; return; }
				try {
					const res = await fetchJSON(API.reception, {
						method: "POST",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify({ map_id: st.id, heard, lat: lastPos ? lastPos.lat : 35.5, lng: lastPos ? lastPos.lng : 137.5, accuracy: lastPos ? lastPos.acc : null }),
					});
					if(res.status) { lastReportAt = Date.now(); toast(heard ? "放送していた、を送信しました" : "放送していなかった、を送信しました", "success"); zone.innerHTML = ""; }
				} catch(e) {
					toast(heard ? "送信に失敗しました (コード " + (e.data && e.data.code) + ")" : "送信に失敗しました", "error");
					btn.disabled = false;
				}
			});
		});
	}

	/* ---------- 部品 ---------- */
	function thumbSrc(st) {
		return st.thumbnail ? `https://img.highwayradio.f5.si/${st.id}/${esc(st.thumbnail)}` : `${SITE_BASE}/data/img/no-image.avif`;
	}

	function stationCardHtml(st, extra = "") {
		const status = STATUS_MAP[String(st.status)] || "不明";
		const sur = st.survey || 0, img = st.img || 0;
		return /* html */ `
		<a class="tile station-card" href="#/station/${esc(st.id)}">
			${favStarHtml(st.id)}
			<img class="thumbnail" src="${thumbSrc(st)}" alt="${esc(st.name)}局" loading="lazy" onerror="this.src='${SITE_BASE}/data/img/no-image.avif'">
			<div class="info">
				<h3>${esc(st.name)}局</h3>
				<div class="icon-info"><i class="fa-solid fa-camera"></i><span>${sur}</span></div>
				<div class="icon-info"><i class="fa-solid fa-image"></i><span>${img}</span></div>
			</div>
			<div class="station-meta">
				<span class="road"><strong>${esc(st.road_code || "")}</strong> ${esc(st.road_name || "高速道路")}</span>
				<span>${esc(PREF_NAMES[st.pref] || "")}</span>
				<small class="badge status-${st.status}">${status}</small>
				${extra}
			</div>
		</a>`;
	}

	/* ---------- ビュー基盤 ---------- */
	let currentCleanup = null;
	let renderSeq = 0;

	function setCleanup(fn) { currentCleanup = fn; }

	/* ---------- スクロール位置の保存・復元 ---------- */
	// 通常遷移 → 上部へ / 戻る（history.back等）→ 元のスクロール位置を復元
	try { history.scrollRestoration = "manual"; } catch(e) {}
	const navStack = [];       // 閲覧順のハッシュ（戻る移動の判定用）
	const scrollMemory = {};   // ハッシュ → scrollY
	let lastHash = null;

	async function navigate() {
		// 直前のビューのスクロール位置を保存
		const newHash = location.hash;
		if(lastHash !== null && lastHash !== newHash) {
			scrollMemory[lastHash] = window.scrollY || 0;
		}
		// 戻る/進むの判定（自身のスタックで管理）
		const useBack = navStack.length >= 2 && navStack[navStack.length - 2] === newHash;
		if(useBack) navStack.pop(); else navStack.push(newHash);

		destroyMap();
		if(typeof currentCleanup === "function") { try { currentCleanup(); } catch(e) {} currentCleanup = null; }
		stopWatch();
		geoListeners.length = 0;

		const h = location.hash.replace(/^#\/?/, "");
		const [path, qs] = h.split("?");
		const segs = decodeURIComponent(path).split("/").filter(Boolean);
		const seq = ++renderSeq;

		let view = "top", param = null;
		if(segs.length === 0) view = "top";
		else if(segs[0] === "station" && segs[1]) { view = "station"; param = segs[1]; }
		else if(segs[0] === "notice" && segs[1]) { view = "notice"; param = segs[1]; }
		else view = segs[0];

		$("#menuToggle").classList.remove("active");
		$("#appNav").classList.remove("open");

		document.querySelectorAll(".nav-menu a").forEach(a => {
			a.classList.toggle("active", a.dataset.nav === view || (view === "notice" && a.dataset.nav === "notices"));
		});

		try {
			if(view === "top") { document.title = "Top | ハイウェイラジオ 受信マップ"; await renderTop(seq); }
			else if(view === "search") { document.title = "局を検索 | ハイウェイラジオ 受信マップ"; await renderSearch(seq); }
			else if(view === "station") { await renderStation(param, seq); }
			else if(view === "gps") { document.title = "GPS（β） | ハイウェイラジオ 受信マップ"; await renderGps(seq); }
			else if(view === "notices") { document.title = "お知らせ | ハイウェイラジオ 受信マップ"; await renderNotices(seq); }
			else if(view === "notice") { await renderNoticeDetail(param, seq); }
			else if(view === "favorites") { document.title = "お気に入り | ハイウェイラジオ 受信マップ"; await renderFavorites(seq); }
			else if(view === "my") { document.title = "マイページ | ハイウェイラジオ 受信マップ"; await renderMy(seq); }
			else if(view === "history") { document.title = "投稿履歴 | ハイウェイラジオ 受信マップ"; await renderHistory(seq); }
			else if(view === "settings") { document.title = "設定 | ハイウェイラジオ 受信マップ"; await renderSettings(seq); }
			else if(view === "about") { document.title = "このアプリについて | ハイウェイラジオ 受信マップ"; await renderAbout(seq); }
			else { appEl().innerHTML = `<div class="empty"><i class="fa-solid fa-compass"></i>ページが見つかりません<br><a class="btn" href="#/top" style="margin-top:12px">Topへ</a></div>`; }
		} catch(e) {
			if(seq !== renderSeq) return;
			console.error(e);
			appEl().innerHTML = `<div class="alert error">読み込みエラー: ${esc(e.message)}</div>`;
		}

		// スクロール位置の適用（戻りなら復元、通常遷移は先頭へ）
		const applyScroll = () => {
			if(seq !== renderSeq) return;
			window.scrollTo(0, useBack ? (scrollMemory[newHash] || 0) : 0);
		};
		applyScroll();
		setTimeout(applyScroll, 150); // レイアウト安定後に再適用
		lastHash = newHash;
	}

	/* ---------- お知らせ ---------- */
	const NOTICE_SEEN_KEY = "hw-notice-seen";
	const NOTICE_TYPE_NAMES = { notice: "お知らせ", maintenance: "メンテナンス", issue: "データ問題", alert: "緊急連絡" };

	function noticeSeenLoad() {
		try { return JSON.parse(localStorage.getItem(NOTICE_SEEN_KEY) || "[]"); } catch(e) { return []; }
	}
	function noticeSeenSave(list) {
		try { localStorage.setItem(NOTICE_SEEN_KEY, JSON.stringify(list.slice(0, 500))); } catch(e) {}
	}
	function noticeSeenAdd(ids) {
		const set = new Set(noticeSeenLoad());
		for(const id of ids) set.add(id);
		noticeSeenSave(Array.from(set));
	}
	function noticeUnreadCount(list, seen) {
		const set = new Set(seen);
		return list.filter(n => !set.has(n.id)).length;
	}
	function updateNoticeBadge(unreadCount) {
		const badge = $("#navNoticeBadge");
		if(!badge) return;
		if(unreadCount > 0) {
			badge.textContent = unreadCount > 99 ? "99+" : String(unreadCount);
			badge.hidden = false;
		} else {
			badge.hidden = true;
		}
	}
	function noticeTypeHtml(type) {
		const name = NOTICE_TYPE_NAMES[type] || "お知らせ";
		return `<span class="notice-type ${esc(type)}">${name}</span>`;
	}

	/* 通知済みの記録（同じお知らせを何度も通知しないためのガード） */
	const NOTICE_NOTIFIED_KEY = "hw-notice-notified";
	function noticeNotifiedLoad() {
		try { return JSON.parse(localStorage.getItem(NOTICE_NOTIFIED_KEY) || "[]"); } catch(e) { return []; }
	}
	function noticeNotifiedAdd(ids) {
		const set = new Set(noticeNotifiedLoad());
		for(const id of ids) set.add(id);
		try { localStorage.setItem(NOTICE_NOTIFIED_KEY, JSON.stringify(Array.from(set).slice(0, 500))); } catch(e) {}
	}

	/** お知らせチェック（起動時・5分ごと・画面復帰時） */
	async function checkNotices() {
		try {
			const res = await fetchJSON(API.notices);
			const list = res.data || [];
			const seen = noticeSeenLoad();
			updateNoticeBadge(noticeUnreadCount(list, seen));
			// ブラウザ通知（許可時のみ・未読かつ未通知のものだけ・1件にまとめて通知）
			if(settings.noticeNotify && "Notification" in window && Notification.permission === "granted") {
				const set = new Set(seen);
				const notified = new Set(noticeNotifiedLoad());
				const fresh = list.filter(n => !set.has(n.id) && !notified.has(n.id));
				if(fresh.length) {
					try {
						const reg = await navigator.serviceWorker.ready;
						const latest = fresh[0];
						const more = fresh.length - 1;
						await reg.showNotification("ハイウェイラジオ 受信マップ", {
							body: more > 0 ? `${latest.title} ほか${more}件のお知らせがあります` : latest.title,
							icon: APP_PATH + "icons/icon-192.png",
							badge: APP_PATH + "icons/icon-192.png",
							tag: "notice-update",
							data: { id: latest.id },
						});
						// 通知済みにする（次の5分チェックで再通知しない）
						noticeNotifiedAdd(fresh.map(n => n.id));
					} catch(e) { console.error("[app] notify error:", e); }
				}
			}
			return list;
		} catch(e) {
			return [];
		}
	}

	/** お知らせページ（一覧） */
	async function renderNotices(seq) {
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-bell"></i> お知らせ</h1>
			<p class="lead">運営からのお知らせです。アカウント専用のお知らせはログイン中のみ表示されます。</p>
			<div id="noticeList"><i class="fa-solid fa-spinner spin"></i> 読み込み中…</div>`;

		const listEl = $("#noticeList");
		if(!listEl) return;
		try {
			const res = await fetchJSON(API.notices);
			const list = res.data || [];
			const seen = noticeSeenLoad();
			const unreadBefore = noticeUnreadCount(list, seen);

			if(!list.length) {
				listEl.innerHTML = `<div class="empty"><i class="fa-solid fa-bell-slash"></i>お知らせはありません</div>`;
				updateNoticeBadge(0);
				return;
			}

			const excerpt = c => {
				const s = String(c || "").replace(/\s+/g, " ");
				return s.slice(0, 90) + (s.length > 90 ? "…" : "");
			};
			listEl.innerHTML = list.map(n => {
				const isUnread = !seen.includes(n.id);
				return /* html */ `
				<a class="notice-item" href="#/notice/${esc(n.id)}">
					<h3>${isUnread ? `<span class="unread-dot" title="未読"></span>` : ""}${esc(n.title)}</h3>
					<p>${esc(excerpt(n.content_text ?? n.content))}</p>
					<div class="notice-meta">
						${noticeTypeHtml(n.type)}
						${n.for === "act" ? `<span class="notice-type notice-account-badge">アカウント専用</span>` : ""}
						<span>${fmtDateTime(n.updated_at)}</span>
					</div>
				</a>`;
			}).join("");

			// 表示したので既読化（ローカル既読 + ログイン中はサーバー既読(act/all)）
			noticeSeenAdd(list.map(n => n.id));
			updateNoticeBadge(0);
			const u = await fetchUser();
			if(u) {
				for(const n of list) {
					if(n.for === "act" || n.for === "all") {
						try {
							await fetchJSON(API.noticeRead, {
								method: "POST",
								headers: { "Content-Type": "application/json" },
								body: JSON.stringify({ id: n.id }),
							});
						} catch(e) {}
					}
				}
			}
		} catch(e) {
			listEl.innerHTML = `<div class="alert error">お知らせを取得できませんでした（オフライン？）</div>`;
		}
	}

	/** お知らせ詳細 */
	async function renderNoticeDetail(id, seq) {
		appEl().innerHTML = /* html */ `
			<p><a class="btn secondary small" href="javascript:history.back()"><i class="fa-solid fa-arrow-left"></i> 戻る</a></p>
			<div id="noticeDetail"><i class="fa-solid fa-spinner spin"></i> 読み込み中…</div>`;

		const el = $("#noticeDetail");
		if(!el) return;
		try {
			const res = await fetchJSON(API.notice + "/" + esc(id));
			const n = res.data;
			if(!n) throw new Error("not found");
			document.title = `${n.title} | ハイウェイラジオ 受信マップ`;
			el.innerHTML = /* html */ `
				<div class="detail-section">
					<div class="notice-meta" style="justify-content:flex-start">
						${noticeTypeHtml(n.type)}
						${n.for === "act" ? `<span class="notice-type notice-account-badge">アカウント専用</span>` : ""}
						<span>${fmtDateTime(n.updated_at)}</span>
					</div>
					<h2 style="margin-top:10px">${esc(n.title)}</h2>
					<div class="notice-body">${n.html ?? esc(n.content)}</div>
				</div>
				<div class="space-12"></div>
				<p><a class="btn block" href="#/notices"><i class="fa-solid fa-bell"></i> すべてのお知らせ</a></p>`;
			// 既読化
			noticeSeenAdd([n.id]);
			const u = await fetchUser();
			if(u && (n.for === "act" || n.for === "all")) {
				try {
					await fetchJSON(API.noticeRead, {
						method: "POST",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify({ id: n.id }),
					});
				} catch(e) {}
			}
			checkNotices(); // バッジ再計算
		} catch(e) {
			el.innerHTML = `<div class="alert error">お知らせを取得できませんでした。<a href="#/notices">一覧へ</a></div>`;
		}
	}

	/* ---------- お気に入り ---------- */
	async function renderFavorites(seq) {
		await loadStations();
		const u = await fetchUser();
		if(!u) {
			appEl().innerHTML = /* html */ `
				<h1 class="view-title"><i class="fa-solid fa-star"></i> お気に入り</h1>
				<p class="lead">お気に入りに登録した放送局を保存します。</p>
				<div class="empty"><i class="fa-solid fa-star"></i>お気に入りはログインが必要です<br><a class="btn" href="#/my" style="margin-top:12px">マイページ（ログイン）へ</a></div>`;
			return;
		}
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-star"></i> お気に入り</h1>
			<p class="lead">登録した放送局です。★を押すと解除できます。</p>
			<div id="favList"><i class="fa-solid fa-spinner spin"></i> 読み込み中…</div>`;

		const listEl = $("#favList");
		if(!listEl) return;
		try {
			await loadFavs(true);
			const res = await fetchJSON(FAV_LIST_DETAIL);
			const rows = (res.data || []).filter(r => typeof r === "object" && r.id);
			if(!rows.length) {
				listEl.innerHTML = /* html */ `<div class="empty"><i class="fa-solid fa-star"></i>お気に入りはまだありません<br><a class="btn" href="#/search" style="margin-top:12px">局を検索</a></div>`;
				return;
			}
			listEl.innerHTML = rows.map(r => {
				const st = stationById(r.id) || { id: r.id, name: r.name, road_name: r.road_name, road_code: r.road_code, pref: 0, status: 0, survey: 0, img: 0 };
				return stationCardHtml(st);
			}).join("");
		} catch(e) {
			listEl.innerHTML = /* html */ `<div class="alert error">お気に入りを取得できませんでした（オフライン？）</div>`;
		}
	}

	/* ---------- Top ---------- */
	async function renderTop(seq) {
		await loadStations();
		loadFavs().catch(() => {});

		const inDemo = typeof DEMO_POS !== "undefined" && DEMO_POS;

		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-house"></i> Top</h1>
			<p class="lead">現在地周辺のハイウェイラジオ放送区間を表示します。</p>
			<div id="nowCard" class="tile now-card none">
				<span class="now-status"><i class="fa-solid fa-spinner spin"></i> 位置情報を取得中…</span>
				<h3>位置情報を確認しています</h3>
			</div>
			<div class="map-frame"><div id="topMap"></div></div>
			<p class="map-note">青: 上り線 / 水色: 下り線 <span class="pull-right">${esc(stations.length)}局のデータ</span></p>`;

		// 地図
		const map = initMap("topMap", { center: [35.65, 137.5], zoom: 5 });
		stations.forEach(st => drawStationLine(map, st, false));

		// 放送区間からの離脱検出（4分間ボタン表示のため）
		let prevInsideId = null;
		const update = pos => {
			if(seq !== renderSeq) return;
			const c = classify(pos);
			const card = $("#nowCard");
			if(!card) return;
			if(c.state === "inside" && c.st) {
				prevInsideId = c.st.id;
				passedInfo = null;
				card.className = "tile now-card broadcasting";
				card.innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-tower-broadcast"></i> 放送区間中</span>` + stationCardHtml(c.st, /* html */ `<span><i class="fa-solid fa-arrows-up-down"></i> 直接下 ${Math.round(c.d)}m</span>`);
			} else if(c.state === "approach" && c.st) {
				card.className = "tile now-card approaching";
				card.innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-hourglass-half"></i> まもなくハイウェイラジオ受信区間です！</span>` + stationCardHtml(c.st, /* html */ `<span><i class="fa-solid fa-arrows-up-down"></i> 約 ${Math.round(c.d)}m</span>`);
			} else if(c.state === "passed") {
				card.className = "tile now-card none";
				card.innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-arrows-up-down"></i> 通り過ぎました</span>
					<h3>ここは放送していません</h3>
					<p style="font-size:.85rem;color:var(--muted)">直近の放送区間: ${c.st ? esc(c.st.name) + "局" : ""}（4分以内なら下のボタンから放送を確認できます）</p>`;
			} else {
				// 放送区間外（最寄りが遠い＆離脱直後）
				if(prevInsideId && c.st && c.st.id === prevInsideId && !passedInfo) {
					passedInfo = { stationId: prevInsideId, passedAt: Date.now() / 1000 };
				}
				card.className = "tile now-card none";
				card.innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-ban"></i> 放送区間外</span>
					<h3>ここは放送していません</h3>
					<p style="font-size:.85rem;color:var(--muted)">最寄りの放送区間: ${c.st ? esc(c.st.name) + "局（約 " + Math.round(c.d) + "m）" : "—"}</p>`;
			}
			// 地図へ現在地描画
			if(map && typeof L !== "undefined") {
				drawUserMarker(map, pos);
				map.setView([pos.lat, pos.lng], Math.max(map.getZoom(), settings.mapZoomOnLocate), { animate: false });
			}
			updateReceptionZone(c);
		};

		if(inDemo) {
			const pos = { lat: DEMO_POS[0], lng: DEMO_POS[1], acc: 10, ts: Date.now() };
			lastPos = pos;
			update(pos);
			return;
		}

		if(!("geolocation" in navigator)) {
			$("#nowCard").innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-ban"></i> 位置情報利用不可</span><h3>ここは放送していません</h3><p style="font-size:.85rem;color:var(--muted)">この環境では位置情報を利用できません。</p>`;
			return;
		}

		geoListeners.push(pos => { update(pos); trackPass(pos); });
		startWatch(settings.gpsInterval);

		// 位置取得失敗・タイムアウト時のUI
		setTimeout(() => {
			if(seq !== renderSeq) return;
			if(!lastPos && !inDemo) {
				const card = $("#nowCard");
				if(card && card.innerHTML.includes("取得中")) {
					card.className = "tile now-card none";
					card.innerHTML = /* html */ `<span class="now-status"><i class="fa-solid fa-ban"></i> 位置情報が取得できません</span>
						<h3>ここは放送していません</h3>
						<p style="font-size:.85rem;color:var(--muted)">位置情報の許可が必要です。<br><button id="geoRetry" class="btn small" style="margin-top:8px"><i class="fa-solid fa-location-crosshairs"></i> 再試行</button></p>`;
					$("#geoRetry")?.addEventListener("click", () => { lastPos = null; startWatch(settings.gpsInterval); location.reload(); return; });
				}
			}
		}, 12000);

		setCleanup(() => {
			// 位置処理は navigate() 側で stopWatch 済み
		});
	}

	/* ---------- 検索 ---------- */
	async function renderSearch(seq) {
		await loadStations();
		await loadFavs();

		const statusOptions = Object.entries(STATUS_MAP).map(([k, v]) => /* html */ `<option value="${k}">${v}</option>`).join("");
		const prefOptions = PREF_NAMES.map((n, i) => i === 0 ? /* html */ `<option value="">すべて</option>` : `<option value="${i}">${n}</option>`).join("");

		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-magnifying-glass"></i> 局を検索</h1>
			<div class="search-box">
				<input id="searchInput" class="input" type="search" placeholder="局名・道路名・IC・キロポスト…" autocomplete="off">
				<button id="searchClear" class="btn secondary" title="クリア"><i class="fa-solid fa-xmark"></i></button>
			</div>
			<div class="search-filters">
				<select id="searchPref" class="input">${prefOptions}</select>
				<select id="searchStatus" class="input"><option value="">すべての状態</option>${statusOptions}</select>
			</div>
			<p class="result-count" id="resultCount"></p>
			<div class="tile-container" id="searchResults"></div>`;

		const input = $("#searchInput"), prefSel = $("#searchPref"), statusSel = $("#searchStatus"), results = $("#searchResults"), countEl = $("#resultCount");

		const qs = new URLSearchParams(location.hash.split("?")[1] || "");
		if(qs.get("q")) input.value = qs.get("q");

		function run() {
			if(seq !== renderSeq) return;
			const q = input.value.trim().toLowerCase();
			const pref = prefSel.value ? Number(prefSel.value) : null;
			const status = statusSel.value === "" ? null : Number(statusSel.value);

			let list = stations.filter(st => {
				if(pref !== null && st.pref !== pref) return false;
				if(status !== null && st.status !== status) return false;
				if(!q) return true;
				const hay = [st.name, st.road_name, st.road_code, st.kp1, st.kp2, st.ic1, st.ic2, st.description, OPERATOR_NAMES[st.operator] || ""].join(" ").toLowerCase();
				if(hay.includes(q)) return true;
				// キーロストポスト "320.4" 等の部分一致
				if(/^\d+(\.\d+)?$/.test(q)) {
					const kp = Number(q);
					return hay.split(" ").some(t => {
						const n = Number(t);
						return !isNaN(n) && Math.abs(n - kp) < 0.6;
					});
				}
				return false;
			});

			// 現在地に近い順
			if(lastPos) {
				list = list.map(st => {
					const r = stationDist(lastPos, st);
					return { st, d: r ? r.d : 1e12 };
				}).sort((a, b) => a.d - b.d).map(x => x.st);
			} else {
				list = [...list].sort((a, b) => (a.road_code || "").localeCompare(b.road_code || "") || a.name.localeCompare(b.name));
			}

			countEl.textContent = `${list.length}件`;
			results.innerHTML = list.length
				? list.map(st => stationCardHtml(st)).join("")
				: /* html */ `<div class="empty"><i class="fa-solid fa-magnifying-glass"></i>該当する局が見つかりませんでした</div>`;
		}

		let deb = null;
		input.addEventListener("input", () => { clearTimeout(deb); deb = setTimeout(run, 180); });
		prefSel.addEventListener("change", run);
		statusSel.addEventListener("change", run);
		$("#searchClear").addEventListener("click", () => { input.value = ""; run(); input.focus(); });

		run();
	}

	/* ---------- 局詳細 ---------- */
	async function renderStation(id, seq) {
		await loadStations();
		await loadFavs();
		const st = stationById(id);
		if(!st) {
			appEl().innerHTML = /* html */ `<div class="empty"><i class="fa-solid fa-ban"></i>局が見つかりませんでした<br><a class="btn" href="#/search" style="margin-top:12px">検索へ</a></div>`;
			return;
		}

		const status = STATUS_MAP[String(st.status)] || "不明";
		const dataStatus = st.data_status === 0 ? "本データ" : "仮データ";
		const pref = PREF_NAMES[st.pref] || "不明";
		const operator = OPERATOR_NAMES[st.operator] || st.operator;
		const genUp = [GEN_MAP[String(st.generation)], GEN_MAP[String(st.generation2)]].filter(Boolean).join(" / ") || "非分類・不明";
		const genDown = [GEN_MAP[String(st.generation_2)], GEN_MAP[String(st.generation2_2)]].filter(Boolean).join(" / ") || "非分類・不明";
		const cable = st.cable !== null && st.cable !== undefined ? (CABLE_MAP[String(st.cable)] || "不明") : "不明";
		const kp = (st.kp1 || st.kp2) ? `${esc(st.kp1)}kp ～ ${esc(st.kp2)}kp` : "—";
		const ic = (st.ic1 || st.ic2) ? `${esc(st.ic1)} ～ ${esc(st.ic2)}` : "—";

		let moveAlert = "";
		if(st.status === 3 && st.move_id) {
			const moved = stationById(st.move_id);
			moveAlert = /* html */ `<div class="alert warning"><i class="fa-solid fa-triangle-exclamation"></i> この局は統合されています。統合先: <a href="#/station/${esc(st.move_id)}">${moved ? esc(moved.name) + "局" : "不明"}</a></div>`;
		}

		document.title = `${st.name}局 | ハイウェイラジオ 受信マップ`;
		appEl().innerHTML = /* html */ `
			<p><a class="btn secondary small" href="javascript:history.back()"><i class="fa-solid fa-arrow-left"></i> 戻る</a></p>
			${stationCardHtml(st)}
			${moveAlert}
			<div class="detail-grid" style="margin-top:12px">
				<div class="detail-section">
					<h2><i class="fa-solid fa-circle-info"></i> 基本情報</h2>
					<table class="detail-table">
						<tr><th>状態</th><td><span class="badge status-${st.status}">${status}</span> <span class="badge data-${st.data_status}">${dataStatus}</span></td></tr>
						<tr><th>管理会社</th><td>${esc(operator)}</td></tr>
						<tr><th>道路名</th><td>${esc(st.road_code || "")} ${esc(st.road_name || "")}</td></tr>
						<tr><th>都道府県</th><td>${esc(pref)}</td></tr>
						<tr><th>キロポスト</th><td>${kp}</td></tr>
						<tr><th>施設</th><td>${ic}</td></tr>
						<tr><th>世代</th><td>上り: ${esc(genUp)}<br>下り: ${esc(genDown)}</td></tr>
						<tr><th>漏洩同軸ケーブル</th><td>${esc(cable)}</td></tr>
						<tr><th>最終更新日</th><td>${fmtDateTime(st.updated_at)}</td></tr>
					</table>
					${st.description ? `<hr class="divider"><h2><i class="fa-solid fa-file-lines"></i> 説明</h2><div class="description-box">${esc(st.description)}</div>` : ""}
				</div>
				<div class="detail-section">
					<h2><i class="fa-solid fa-map-location-dot"></i> 地図</h2>
					<div id="detailMap" style="height:260px;border-radius:12px;overflow:hidden"></div>
					<p class="map-note">青: 上り線 / 水色: 下り線</p>
				</div>
			</div>
			<div class="space-12"></div>
			<a class="tile official-link-card" href="${esc(detailPath(st))}">
				<i class="fa-solid fa-arrow-up-right-from-square"></i>
				<span>詳しい情報はこちら<small>現地調査・コメント・周辺の局を見る（サイトへ）</small></span>
			</a>
			<div class="space-12"></div>
			<div class="detail-section">
				<h2><i class="fa-solid fa-route"></i> 最近通過したユーザー（3日以内）</h2>
				<div id="passersList">
					<i class="fa-solid fa-spinner spin"></i> 読み込み中…
				</div>
			</div>
			<div class="space-12"></div>
			<p><a class="btn block" href="#/search"><i class="fa-solid fa-magnifying-glass"></i> 局を検索</a></p>`;

		// 最近通過したユーザー（3日以内・アカウント公開者のみ名前が出ます）
		(async () => {
			const listEl = $("#passersList");
			if(!listEl) return;
			try {
				const res = await fetchJSON(API.passes + "?map_id=" + esc(st.id) + "&days=3");
				const rows = (res.data || []).slice(0, 20);
				if(!rows.length) {
					listEl.innerHTML = /* html */ `<p style="font-size:.85rem;color:var(--muted)">まだ通過記録はありません。通過実績はモバイルアプリから送信されます。</p>`;
					return;
				}
				listEl.innerHTML = rows.map(r => {
					const who = r.user
						? /* html */ `<b>${esc(r.user.name)}</b> <small style="color:var(--muted)">(${esc(r.user.user_id)})</small>`
						: /* html */ `<b>匿名ユーザー</b> <small style="color:var(--muted)">(アカウント未公開)</small>`;
					const t = fmtDateTime(new Date(r.time).toISOString());
					return /* html */ `<div style="display:flex;align-items:center;gap:10px;padding:8px 4px;border-bottom:1px solid var(--border)">
						<i class="fa-solid fa-car" style="color:var(--accent)"></i>
						<span style="flex:1">${who}</span>
						<small style="color:var(--muted)">${t}</small>
					</div>`;
				}).join("");
			} catch(e) {
				listEl.innerHTML = /* html */ `<p style="font-size:.85rem;color:var(--muted)">通過記録を取得できませんでした（オフライン？）</p>`;
			}
		})();

		// 詳細地図
		const map = initMap("detailMap", { center: null, zoom: 12 });
		let hasLine = false;
		for(const [line, color] of [[st.line_up, LINE_UP_COLOR], [st.line_down, LINE_DOWN_COLOR]]) {
			if(Array.isArray(line) && line.length >= 2) {
				const latlngs = line.map(c => [c[1], c[0]]);
				L.polyline(latlngs, { color, weight: 4, opacity: 0.9 }).addTo(map);
				hasLine = true;
			}
		}
		if(hasLine) {
			const all = [...(st.line_up || []), ...(st.line_down || [])];
			const lat = all.reduce((s, c) => s + c[1], 0) / all.length;
			const lng = all.reduce((s, c) => s + c[0], 0) / all.length;
			map.setView([lat, lng], 12);
		} else {
			map.setView([35.65, 137.5], 5);
		}
	}

	/* ---------- GPS（β） ---------- */
	const gps = {
		stream: null, audioCtx: null, analyser: null, sourceNode: null, raf: 0,
		mediaRecorder: null, recChunks: [], recStartedAt: 0,
		recog: null, speechText: "", recSessionText: "",
		watch: null, points: [], runStartedAt: 0, lastPointAt: 0, intervalMs: 3000, dropped: 0,
		timeBuf: null, freqBuf: null, byteFreqBuf: null, useFloat: true, analyzeStep: 100, lastAnalyze: 0,
		detector: null, metrics: null,   // 音声検出エンジン (HWDetect.BroadcastDetector)
		broadcastSince: null, measured: false,
		running: false, wakeLock: null, devices: [],
		lastStopAuto: false, // 自動終了（放送終了検出）で停止したか
	};

	/* ---------- 音声検出（HWDetect） ---------- */
	const DETECT_FLOOR_KEY = "hw-mobile-detect-floor";   // 学習済みノイズフロア(dB)
	const DETECT_LABEL = {
		program: "クリアな音声（放送中？）",
		noise: "ノイズ（放送なし？）",
		silence: "無音（放送の間・ラジオOFF？）",
		unclear: "判定中…",
	};

	function loadDetectFloor() {
		try {
			const v = Number(localStorage.getItem(DETECT_FLOOR_KEY));
			return Number.isFinite(v) && v > -95 && v < -18 ? v : null;
		} catch(e) { return null; }
	}

	function saveDetectFloor(db) {
		if(!Number.isFinite(db)) return;
		try { localStorage.setItem(DETECT_FLOOR_KEY, String(db)); } catch(e) {}
	}

	// 検出エンジンを生成する（設定の感度・猶予を反映。前回学習したノイズフロアを引き継ぐ）
	function newDetector() {
		const HW = window.HWDetect;
		if(!HW) return null;
		const releaseSec = Math.max(3, Math.min(15, Number(settings.detectRelease) || 6));
		return new HW.BroadcastDetector({
			sensitivity: settings.detectSensitivity || "standard",
			attackMs: Math.max(1500, Math.round(releaseSec * 1000 / 3)),
			releaseMs: Math.round(releaseSec * 1000),
			unclearMs: Math.round(releaseSec * 1500),
			silenceMs: Math.max(20000, Math.round(releaseSec * 3000)),
			noiseFloorDb: loadDetectFloor(),
		});
	}

	function updateDetectorConfig() {
		if(!gps.detector) return;
		const releaseSec = Math.max(3, Math.min(15, Number(settings.detectRelease) || 6));
		gps.detector.configure({
			sensitivity: settings.detectSensitivity || "standard",
			attackMs: Math.max(1500, Math.round(releaseSec * 1000 / 3)),
			releaseMs: Math.round(releaseSec * 1000),
			unclearMs: Math.round(releaseSec * 1500),
			silenceMs: Math.max(20000, Math.round(releaseSec * 3000)),
		});
	}

	async function renderGps(seq) {
		await loadStations();

		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-satellite-dish"></i> GPS（β）</h1>
			<p class="lead">ポケットラジオ（スマホ←3.5mmジャック経由）とGPSを連携し、放送区間を自動記録します。</p>
			<div class="alert warning"><i class="fa-solid fa-triangle-exclamation"></i> <b>β版</b>です。画面を開いたままにしてください（WakeLock使用・スリープ防止）。<br>計測データはブロードキャスト区間が判明した場合にのみ自動保存されます。</div>
			<div id="gpsDeviceBox"></div>
			<div class="gps-status-bar" id="gpsStatusBar">
				<span class="led"></span>
				<span id="gpsStatusText">未開始 - デバイスを選択してください</span>
			</div>
			<div class="gps-stats">
				<div class="gps-stat"><b id="gpsElapsed">0:00</b><span>経過</span></div>
				<div class="gps-stat"><b id="gpsPoints">0</b><span>測定点</span></div>
				<div class="gps-stat"><b id="gpsDist">0m</b><span>移動距離</span></div>
			</div>
			<div id="gpsMeterWrap" class="hidden">
				<div class="audio-meter"><div class="bar" id="gpsMeterBar"></div><div class="threshold" id="gpsMeterThreshold" title="ここを超えると放送と判定"></div></div>
				<p class="detect-line" id="gpsDetectLine">放送検出: 待機中</p>
				<div class="detect-chips">
					<span class="chip" id="gpsChipLevel">レベル -</span>
					<span class="chip" id="gpsChipFloor">ノイズフロア -</span>
					<span class="chip" id="gpsChipSnr">SNR -</span>
					<span class="chip" id="gpsChipFlat">平坦度 -</span>
				</div>
				<button class="btn small secondary" id="gpsRecal" style="margin-top:8px"><i class="fa-solid fa-sliders"></i> ノイズフロアを再取得</button>
			</div>
			<div id="gpsResult"></div>
			<div class="space-12"></div>
			<div class="tile">
				<h3><i class="fa-solid fa-microphone"></i> 録音した音声（デバイス内）</h3>
				<p style="font-size:.8rem;color:var(--muted)">計測中に保存した音声です。必要に応じてダウンロードできます。</p>
				<div id="recordingsList"></div>
				<button class="btn small" id="recordingsRefresh"><i class="fa-solid fa-rotate"></i> 更新</button>
			</div>
			<hr class="divider">
			<h2>使い方</h2>
			<ul class="gps-hint-list">
				<li>ポケットラジオをスマホのイヤホンジャックに接続して、デバイス選択でその入力（外部マイク）を選びます。内蔵マイクはノイズの影響を受けやすいため非推奨です。</li>
				<li>「計測開始」でGPS記録を開始。自動検出がONの場合は、ノイズ→クリアな音声（放送開始）を自動判定。</li>
				<li>放送区間が終わると計測が自動終了し、GPSデータをサーバーにアップロードします（オフライン時はキューへ保存）。</li>
				<li>判定は「絶対音量」ではなく<b>その場のノイズ（ノイズフロア）との差</b>で行います。放送が始まる前に数秒ノイズを聞かせておくと精度が上がります。</li>
				<li>走行中の数秒のノイズ（トンネル・フェージング・段差）では終了しません。設定の「終了判定の猶予」秒だけノイズが続いたときに終了します。</li>
				<li>短すぎる検出は誤検出として取り消され、計測はそのまま続きます。</li>
			</ul>
			<p class="rec-order-note"><i class="fa-solid fa-circle-info"></i> 放送中に「計測終了 (放送確認)」を押しても、その区間を確認できます。</p>`;

		renderRecordingsList();
		await renderDevicePicker(seq);

		// 更新ボタン
		$("#recordingsRefresh").addEventListener("click", renderRecordingsList);

		// ノイズフロアの再取得（ラジオをノイズに合わせた状態で押す）
		$("#gpsRecal").addEventListener("click", () => {
			if(!gps.detector) gps.detector = newDetector();
			if(!gps.detector) return;
			gps.detector.recalibrate();
			try { localStorage.removeItem(DETECT_FLOOR_KEY); } catch(e) {}
			toast("ノイズフロアを再取得します。数秒間そのままにしてください", "success");
		});

		setCleanup(() => {
			if(gps.running) stopGpsSession(true);
			gpsStopTracks();
			if(gps.detector) saveDetectFloor(gps.detector.noiseFloorDb);
			gps.detector = null;
		});
	}

	async function renderDevicePicker(seq) {
		const box = $("#gpsDeviceBox");
		if(!box) return;
		box.innerHTML = /* html */ `<div class="tile"><h3><i class="fa-solid fa-plug"></i> オーディオデバイスを選択</h3><p id="gpsDeviceMsg" style="font-size:.8rem;color:var(--muted)">デバイスを読み込んでいます…</p><div id="gpsDeviceList" style="margin-top:8px"></div></div>`;

		// マイク使用許可を取得してからデバイス一覧を列挙
		let stream = null;
		try {
			stream = await navigator.mediaDevices.getUserMedia({ audio: true });
		} catch(e) {
			$("#gpsDeviceMsg").innerHTML = /* html */ `<i class="fa-solid fa-triangle-exclamation"></i> マイク（音声入力）の使用が許可されていません。ブラウザから許可してください。<br><small>GPS計測には音声入力が必要です。</small>`;
			return;
		}
		stream.getTracks().forEach(t => t.stop());

		let devices = [];
		try {
			devices = await navigator.mediaDevices.enumerateDevices();
			devices = devices.filter(d => d.kind === "audioinput");
		} catch(e) {}

		gps.devices = devices;
		const listEl = $("#gpsDeviceList");
		if(!devices.length) {
			listEl.innerHTML = /* html */ `<p style="font-size:.85rem">入力デバイスが見つかりません。</p>`;
			return;
		}

		// 外部入力（ポケットラジオ接続など）の判定（/i で大文字小文字は吸収）
		const isExternal = d => /jack|external|front|usb|\bext\b|外付け|ジャック|aux|ヘッドセット|ヘッドホン|ヘッドフォン|ラインイン|line[\s_-]?in|bluetooth|virtual/i.test(d.label || "");
		// 内蔵マイク判定: 「マイク(mic)」等は外部デバイスにも使われるため、外部判定と重複する場合は内蔵扱いにしない
		const isInternal = d => !isExternal(d) && /internal|built|onboard|realtek|intel|aki|内蔵|mic|マイク/i.test(d.label || "");

		listEl.innerHTML = devices.map((d, i) => {
			const id = d.deviceId;
			const checked = settings.gpsDeviceId === id ? "checked" : "";
			const warn = isInternal(d) ? /* html */ `<small style="color:#b8860b"><i class="fa-solid fa-triangle-exclamation"></i> 内蔵マイクです。ポケットラジオ(3.5mmジャック)を選択してください</small>` : (isExternal(d) ? /* html */ `<small style="color:#237447"><i class="fa-solid fa-check"></i> 外部入力のようです</small>` : "");
			return /* html */ `<label style="display:flex;align-items:flex-start;gap:10px;padding:8px 4px;border-bottom:1px solid var(--border);cursor:pointer">
				<input type="radio" name="gpsDevice" value="${esc(id)}" ${checked} style="margin-top:4px">
				<span style="flex:1;min-width:0"><b style="font-size:.9rem;word-break:break-all">${esc(d.label || `入力デバイス ${i + 1}`)}</b> ${warn}</span>
			</label>`;
		}).join("");

		listEl.querySelectorAll("input[name=gpsDevice]").forEach(radio => {
			radio.addEventListener("change", () => {
				settings.gpsDeviceId = radio.value;
				saveSettings();
			});
		});

		$("#gpsDeviceMsg").innerHTML = /* html */ `<i class="fa-solid fa-circle-info"></i> 使用する入力を選んでください（外付けマイク＝ポケットラジオ推奨）。`;

		// 開始ボタン
		const resEl = $("#gpsResult");
		resEl.innerHTML = /* html */ `
			<div class="tile">
				<button class="btn block" id="gpsStart"><i class="fa-solid fa-play"></i> 計測開始</button>
				<label style="display:flex;align-items:center;gap:8px;margin-top:12px;cursor:pointer">
					<input type="checkbox" id="gpsContinuous" ${settings.gpsContinuous ? "checked" : ""} style="width:18px;height:18px">
					<span style="font-size:.9rem"><b>連続計測</b><br><small style="color:var(--muted)">放送区間が終わるたびに自動で保存し、次の計測を開始します（運転中の手動操作を省略）</small></span>
				</label>
				<p class="rec-order-note"><i class="fa-solid fa-circle-info"></i> 計測開始には上記デバイス選択が必須です。</p>
			</div>`;
		$("#gpsContinuous").addEventListener("change", e => {
			settings.gpsContinuous = e.target.checked;
			saveSettings();
		});
		$("#gpsStart").addEventListener("click", () => startGpsSession(seq));
	}

	// 測位ウォッチの停止（連続計測でウォッチが積み増されるのを防ぐ）
	function gpsStopWatch() {
		if(gps.watch !== null) {
			try { navigator.geolocation.clearWatch(gps.watch); } catch(e) {}
			gps.watch = null;
		}
	}

	function gpsStopTracks() {
		if(gps.raf) cancelAnimationFrame(gps.raf);
		gps.raf = 0;
		gpsStopWatch();
		try { gps.audioCtx && gps.audioCtx.close(); } catch(e) {}
		gps.audioCtx = null;
		gps.analyser = null;
		gps.sourceNode = null;
		try {
			if(gps.mediaRecorder && gps.mediaRecorder.state !== "inactive") gps.mediaRecorder.stop();
		} catch(e) {}
		gps.mediaRecorder = null;
		try {
			if(gps.recog) gps.recog.stop();
		} catch(e) {}
		gps.recog = null;
		try {
			if(gps.stream) gps.stream.getTracks().forEach(t => t.stop());
		} catch(e) {}
		gps.stream = null;
		gps.releaseWakeLock();
	}

	async function requestWakeLock() {
		try {
			if("wakeLock" in navigator) {
				gps.wakeLock = await navigator.wakeLock.request("screen");
				gps.wakeLock.addEventListener("release", () => { gps.wakeLock = null; });
			}
		} catch(e) {}
	}

	gps.releaseWakeLock = async function() {
		try { if(gps.wakeLock) await gps.wakeLock.release(); } catch(e) {}
		gps.wakeLock = null;
	};

	async function startGpsSession(seq) {
		const deviceId = settings.gpsDeviceId;
		if(!deviceId) { toast("先にデバイスを選択してください", "warning"); return; }
		if(gps.running) return;
		if(settings.autoDetect && !window.HWDetect) {
			// 古いキャッシュで detect.js が読めていない場合
			toast("検出モジュールを読み込めませんでした。ページを再読み込みしてください", "warning");
		}

		const statEl = $("#gpsStatusBar"), statText = $("#gpsStatusText");
		try {
			gps.stream = await navigator.mediaDevices.getUserMedia({ audio: { deviceId: { exact: deviceId } } });
		} catch(e) {
			statEl.classList.add("error");
			statText.textContent = "デバイスの取得に失敗しました。接続を確認してください。";
			return;
		}
		statEl.classList.remove("error");
		statEl.classList.add("recording");
		statText.textContent = "計測開始 - GPSを取得中…";
		gps.running = true;
		gps.points = [];
		gps.measureStart = null;
		gps.broadcastSince = null;
		gps.broadcastEnded = null;
		gps.measured = false;
		gps.runStartedAt = Date.now();
		gps.recSessionText = "";
		gps.lastPointAt = 0;
		gps.dropped = 0;
		gps.metrics = null;
		gps.lastAnalyze = 0;
		gps.intervalMs = Math.max(1000, (Number(settings.gpsInterval) || 3) * 1000);

		// 検出エンジン（前回学習したノイズフロアを引き継ぐ／状態は毎回リセット）
		if(!gps.detector) gps.detector = newDetector();
		else updateDetectorConfig();
		if(gps.detector) gps.detector.reset();

		// タイマー（経過・表示更新）
		gps.timer = setInterval(() => {
			if(seq !== renderSeq) return;
			const el = $("#gpsElapsed");
			if(el) el.textContent = fmtDuration((Date.now() - gps.runStartedAt) / 1000);
		}, 1000);

		// GPS（設定の「GPS更新間隔」で測定点を間引く／精度の悪い点は捨てる）
		gpsStopWatch();
		gps.watch = navigator.geolocation.watchPosition(p => {
			if(!gps.running) return;
			const now = Date.now();
			const pt = { lat: p.coords.latitude, lng: p.coords.longitude, ts: new Date(now).toISOString(), acc: Math.round(p.coords.accuracy || 0) };
			// 通過実績（50km/h以上で放送局付近を通過したら送信）
			trackPass({ lat: pt.lat, lng: pt.lng, ts: now, speed: p.coords.speed });
			// 精度が悪すぎる点は除外（トンネル・高架下の測位飛び）
			if(pt.acc > 150 && gps.points.length >= 3) { gps.dropped++; return; }
			if(gps.lastPointAt && now - gps.lastPointAt < gps.intervalMs) return;
			gps.lastPointAt = now;
			gps.points.push(pt);
			const pe = $("#gpsPoints");
			if(pe) pe.textContent = String(gps.points.length);
			const de = $("#gpsDist");
			if(de) {
				const len = trackLengthM(gps.points);
				de.textContent = len >= 1000 ? (len / 1000).toFixed(2) + "km" : Math.round(len) + "m";
			}
		}, e => {
			if(!gps.running) return;
			const st = $("#gpsStatusText");
			if(st && e && e.code === 1) st.textContent = "位置情報が許可されていません";
		}, { enableHighAccuracy: true, maximumAge: 2000, timeout: 15000 });

		// WakeLockは失敗しても計測を続ける（fire-and-forget）
		requestWakeLock();

		// 結果エリアを差し替え: 自動停止ボタン
		$("#gpsResult").innerHTML = /* html */ `
			<div class="tile">
				<button class="btn block danger" id="gpsStop"><i class="fa-solid fa-stop"></i> 計測終了（放送確認）</button>
				${settings.autoDetect ? /* html */ `<p class="rec-order-note"><i class="fa-solid fa-circle-info"></i> 自動検出がONのときは、放送の開始〜終了を自動判定します。手動で「計測終了」を押すとその区間を確認できます。</p>` : ""}
			</div>`;
		$("#gpsStop").addEventListener("click", () => { gps.lastStopAuto = false; stopGpsSession(false, seq); });

		// 音声解析 + 録音
		if(settings.autoDetect || settings.recordAudio) {
			try { gps.audioCtx = new (window.AudioContext || window.webkitAudioContext)(); } catch(e) {}
		}
		if(gps.audioCtx) {
			try {
				// 自動再生ポリシーで AudioContext が suspended のままの端末があるため明示的に再開する
				if(gps.audioCtx.state === "suspended" && gps.audioCtx.resume) gps.audioCtx.resume().catch(() => {});
				gps.sourceNode = gps.audioCtx.createMediaStreamSource(gps.stream);
				gps.analyser = gps.audioCtx.createAnalyser();
				gps.analyser.fftSize = 2048;            // ≒23Hz 分解能（平坦度を安定させる）
				gps.analyser.smoothingTimeConstant = 0.5;
				gps.analyser.minDecibels = -100;
				gps.analyser.maxDecibels = -20;
				gps.sourceNode.connect(gps.analyser);
				gps.useFloat = typeof gps.analyser.getFloatTimeDomainData === "function";
				gps.timeBuf = null;
				gps.freqBuf = null;
				$("#gpsMeterWrap").classList.remove("hidden");
				detectLoop(seq);
			} catch(e) {}
		}
		if(settings.recordAudio) {
			try {
				const mime = ["audio/webm;codecs=opus", "audio/webm", "audio/mp4", "audio/ogg"].find(m => MediaRecorder.isTypeSupported(m)) || "";
				const rec = new MediaRecorder(gps.stream, mime ? { mimeType: mime } : undefined);
				gps.mediaRecorder = rec;
				gps.recChunks = [];
				gps.mediaRecorder.ondataavailable = e => { if(e.data.size) gps.recChunks.push(e.data); };
				gps.mediaRecorder.onstop = () => { saveRecording(rec); };
				gps.mediaRecorder.start(1000);
				gps.recStartedAt = Date.now();
			} catch(e) { console.warn("MediaRecorder利用不可:", e); }
		}
		if(settings.useSpeech && (window.SpeechRecognition || window.webkitSpeechRecognition)) {
			try {
				const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
				gps.recog = new SR();
				gps.recog.lang = "ja-JP";
				gps.recog.continuous = true;
				gps.recog.interimResults = false;
				const onRes = e => {
					for(const r of e.results) {
						if(r.isFinal) gps.recSessionText += (gps.recSessionText ? "\n" : "") + r[0].transcript;
					}
				};
				gps.recog.onresult = onRes;
				gps.recog.onerror = () => {};
				gps.recog.start();
			} catch(e) {}
		}
	}

	/* ---------- 音声検出ループ ----------
	   解析は 100ms ごと（CPU・電池の節約）。判定は HWDetect の状態機械に任せ、
	   ここでは UI 更新とイベント処理だけを行う。 */
	function detectLoop(seq) {
		if(!gps.analyser || !gps.running) return;
		const now = Date.now();
		if(!gps.lastAnalyze || now - gps.lastAnalyze >= gps.analyzeStep) {
			gps.lastAnalyze = now;
			// 解析中の例外で計測ループが止まらないようにする
			try { analyzeAudio(now, seq); } catch(e) { console.error("[gps] 音声解析エラー:", e); }
			if(!gps.running) return;   // 放送終了で停止した
		}
		gps.raf = requestAnimationFrame(() => detectLoop(seq));
	}

	function analyzeAudio(now, seq) {
		const an = gps.analyser;
		const HW = window.HWDetect;
		if(!an || !HW) return;
		if(!gps.timeBuf || gps.timeBuf.length !== an.fftSize) {
			gps.timeBuf = gps.useFloat ? new Float32Array(an.fftSize) : new Uint8Array(an.fftSize);
		}
		if(!gps.freqBuf || gps.freqBuf.length !== an.frequencyBinCount) gps.freqBuf = new Float32Array(an.frequencyBinCount);
		if(gps.useFloat) an.getFloatTimeDomainData(gps.timeBuf);
		else an.getByteTimeDomainData(gps.timeBuf);
		if(typeof an.getFloatFrequencyData === "function") {
			an.getFloatFrequencyData(gps.freqBuf);
		} else {
			// 古い実装向け: バイト値(0-255)を dB に戻して使う
			if(!gps.byteFreqBuf || gps.byteFreqBuf.length !== an.frequencyBinCount) gps.byteFreqBuf = new Uint8Array(an.frequencyBinCount);
			an.getByteFrequencyData(gps.byteFreqBuf);
			const min = an.minDecibels, span = an.maxDecibels - min;
			for(let i = 0; i < gps.byteFreqBuf.length; i++) gps.freqBuf[i] = min + (gps.byteFreqBuf[i] / 255) * span;
		}

		const frame = HW.measure({
			time: gps.timeBuf,
			freqDb: gps.freqBuf,
			sampleRate: gps.audioCtx ? gps.audioCtx.sampleRate : 48000,
			fftSize: an.fftSize,
			timeIsByte: !gps.useFloat,
			config: gps.detector ? gps.detector.cfg : undefined,
		});

		if(!gps.detector) { gps.metrics = frame; renderDetectUi("unclear"); return; }
		const res = gps.detector.update(frame, now);
		gps.metrics = res.metrics;   // detector が SNR を付けた値を使う
		renderDetectUi(res.verdict);
		if(settings.autoDetect && res.event) handleDetectEvent(res.event, seq);
	}

	// メーター・数値表示の更新（SNR -6dB=0% / +18dB=100%）
	function renderDetectUi(verdict) {
		const m = gps.metrics;
		if(!m) return;
		const snap = gps.detector ? gps.detector.snapshot() : null;
		const air = !!(snap && snap.state === "air");
		const onSnr = snap ? snap.thresholds.onSnrDb : 6;
		const snrDb = Number.isFinite(m.snrDb) ? m.snrDb : null;
		const bar = $("#gpsMeterBar");
		if(bar) {
			bar.style.width = (snrDb === null ? 0 : Math.max(0, Math.min(100, Math.round(((snrDb + 6) / 24) * 100)) )) + "%";
			bar.className = "bar " + (air ? "air" : (verdict || "unclear"));
		}
		const th = $("#gpsMeterThreshold");
		if(th) th.style.left = Math.max(0, Math.min(100, Math.round(((onSnr + 6) / 24) * 100))) + "%";
		const line = $("#gpsDetectLine");
		if(line) {
			line.textContent = air
				? `放送検出: 放送中（${fmtDuration((Date.now() - snap.airStartedAt) / 1000)}）`
				: `放送検出: ${DETECT_LABEL[verdict] || "判定中…"}`;
		}
		setChip("#gpsChipLevel", Number.isFinite(m.dbfs) ? `レベル ${m.dbfs.toFixed(1)}dB` : "レベル -");
		setChip("#gpsChipFloor", (snap && Number.isFinite(snap.floorDb)) ? `ノイズフロア ${snap.floorDb.toFixed(1)}dB` : "ノイズフロア 学習中");
		setChip("#gpsChipSnr", snrDb === null ? "SNR -" : `SNR ${snrDb.toFixed(1)}dB`);
		setChip("#gpsChipFlat", Number.isFinite(m.flatness) ? `平坦度 ${m.flatness.toFixed(2)}` : "平坦度 -");
	}

	function setChip(sel, text) {
		const el = $(sel);
		if(el && el.textContent !== text) el.textContent = text;
	}

	// 検出イベント（放送開始・終了）
	function handleDetectEvent(ev, seq) {
		if(ev.type === "air-start") {
			gps.broadcastSince = ev.at;
			gps.measured = true;
			const st = $("#gpsStatusText");
			if(st) st.textContent = "放送開始を検出！計測中…";
			toast("放送の開始を検出しました", "success");
			return;
		}
		if(ev.type !== "air-end") return;
		gps.broadcastEnded = ev.at;
		if(gps.detector) saveDetectFloor(gps.detector.noiseFloorDb);
		if(!ev.valid) {
			// 短すぎる検出は誤検出だったとして取り消し、計測はそのまま続ける
			gps.broadcastSince = null;
			gps.measured = false;
			const st = $("#gpsStatusText");
			if(st) st.textContent = "計測中（短い検出を取り消しました）";
			return;
		}
		gps.lastStopAuto = true;
		toast("放送が終了しました" + (settings.gpsContinuous ? "。区間を保存して次の計測を開始します" : "。計測を保存します"), "success");
		stopGpsSession(false, seq);
	}

	function trackLengthM(points) {
		let d = 0;
		for(let i = 1; i < points.length; i++) {
			const a = points[i - 1], b = points[i];
			const k = Math.cos(((a.lat + b.lat) / 2) * Math.PI / 180) * 111320;
			d += Math.hypot((b.lat - a.lat) * 111320, (b.lng - a.lng) * k);
		}
		return d;
	}

	// 最寄り局の候補（通過した測定点が最も多い局）
	function bestStationCandidates() {
		if(!gps.points.length) return [];
		const counts = new Map();
		gps.points.forEach(p => {
			const n = nearestStation({ lat: p.lat, lng: p.lng });
			if(n && n.d <= Math.max(settings.inside * 2, 500)) {
				counts.set(n.st.id, (counts.get(n.st.id) || 0) + 1);
			}
		});
		let bestId = null, bestN = 0;
		counts.forEach((n, id) => { if(n > bestN) { bestN = n; bestId = id; } });
		if(bestId) return [bestId];
		const n = nearestStation(gps.points[0]);
		return n ? [n.st.id] : [];
	}

	async function stopGpsSession(isCleanup, seq) {
		if(!gps.running) return;
		gps.running = false;
		gpsStopTracks();
		clearInterval(gps.timer);
		const statEl = $("#gpsStatusBar"), statText = $("#gpsStatusText");
		if(statEl) statEl.classList.remove("recording");
		if(statText) statText.textContent = "計測終了";
		// 学習したノイズフロアを保存（次の計測・次回起動で引き継ぐ）
		if(gps.detector) { saveDetectFloor(gps.detector.noiseFloorDb); gps.detector.reset(); }
		if(isCleanup) return;

		// 計測区間の切り出し
		const trackPoints = gps.points.filter(p => {
			const t = new Date(p.ts).getTime();
			if(gps.measured && gps.broadcastSince) {
				return t >= gps.broadcastSince - 2000;
			}
			return true;
		});

		// 結果エリア
		const resEl = $("#gpsResult");
		const heardDefault = gps.measured ? 1 : 0;
		const candidates = bestStationCandidates();

		// 自動終了（放送区間終了）× 連続計測 → 自動保存して次の計測を開始
		if(gps.lastStopAuto && settings.gpsContinuous) {
			if(trackPoints.length && gps.measured && candidates[0]) {
				const payload = {
					map_id: candidates[0],
					heard: 1,
					started_at: gps.broadcastSince ? new Date(gps.broadcastSince).toISOString() : new Date(gps.runStartedAt).toISOString(),
					ended_at: new Date().toISOString(),
					points: trackPoints,
					transcript: gps.recSessionText || "",
				};
				await uploadOrQueueGps(payload);
				if(resEl) resEl.innerHTML = /* html */ `<div class="alert success"><i class="fa-solid fa-circle-check"></i> 区間を保存しました。3秒後に次の計測を開始します…</div>`;
			} else if(resEl) {
				resEl.innerHTML = /* html */ `<div class="alert info"><i class="fa-solid fa-circle-info"></i> 放送区間を検出しませんでした。計測を継続します…</div>`;
			}
			setTimeout(() => { if(seq === renderSeq) startGpsSession(seq); }, 3000);
			return;
		}

		if(!trackPoints.length) {
			resEl.innerHTML = /* html */ `<div class="alert warning"><i class="fa-solid fa-triangle-exclamation"></i> 測定点がありませんでした。GPSの受信状況を確認してください。${gps.dropped ? "（精度の悪い測定点を" + gps.dropped + "件除外しました）" : ""}</div>`;
			return;
		}

		const optionsHtml = stations.map(st => {
			const sel = candidates[0] === st.id ? " selected" : "";
			return /* html */ `<option value="${esc(st.id)}"${sel}>${esc(st.name)}局（${esc(st.road_name || "")}）</option>`;
		}).join("");

		resEl.innerHTML = /* html */ `
			<div class="tile">
				<h3><i class="fa-solid fa-flag-checkered"></i> 計測結果</h3>
				<p style="font-size:.85rem;color:var(--muted)">測定点: ${trackPoints.length}件 / 距離: ${trackLengthM(trackPoints) >= 1000 ? (trackLengthM(trackPoints) / 1000).toFixed(2) + "km" : Math.round(trackLengthM(trackPoints)) + "m"}${gps.measured ? " / 放送検出あり" : " / 放送検出なし"}${gps.dropped ? " / 精度不良 " + gps.dropped + "件を除外" : ""}</p>
				<label class="field">局（保存先）</label>
				<select class="input" id="gpsStationSelect">${optionsHtml}</select>
				<label class="field">放送は聞こえましたか？</label>
				<select class="input" id="gpsHeardSelect">
					<option value="1" ${heardDefault ? "selected" : ""}>放送していた</option>
					<option value="0" ${heardDefault ? "" : "selected"}>放送していなかった</option>
				</select>
				${gps.recSessionText ? `<label class="field">文字起こし（Web Speech API）</label><textarea class="input" id="gpsTranscript" rows="3">${esc(gps.recSessionText)}</textarea><p style="font-size:.72rem;color:var(--muted)">文字起こしは参考情報です。正確性は保証されません。</p>` : ""}
				<div class="space-12"></div>
				<button class="btn block" id="gpsSave"><i class="fa-solid fa-cloud-arrow-up"></i> 保存する</button>
			</div>`;

		$("#gpsSave").addEventListener("click", async () => {
			const mapId = $("#gpsStationSelect").value;
			const heard = Number($("#gpsHeardSelect").value);
			const transcript = $("#gpsTranscript") ? $("#gpsTranscript").value : "";
			const payload = {
				map_id: mapId,
				heard,
				started_at: gps.broadcastSince ? new Date(gps.broadcastSince).toISOString() : new Date(gps.runStartedAt).toISOString(),
				ended_at: new Date().toISOString(),
				points: trackPoints,
				transcript,
			};
			const btn = $("#gpsSave");
			btn.disabled = true;
			const ok = await uploadOrQueueGps(payload);
			btn.disabled = false;
			if(ok) {
				resEl.innerHTML = /* html */ `<div class="alert success"><i class="fa-solid fa-circle-check"></i> 保存しました。<a href="#/history" style="color:#fff;text-decoration:underline">投稿履歴へ</a></div>`;
			} else {
				resEl.innerHTML = /* html */ `<div class="alert info"><i class="fa-solid fa-server"></i> オフラインまたはログインが必要なため、<b>キューに保存</b>しました。設定・履歴から再アップロードできます。</div>`;
			}
			renderRecordingsList();
		});
	}

	async function uploadOrQueueGps(payload) {
		const u = await fetchUser();
		if(!u) { await queueAddGps(payload); return false; }
		try {
			const res = await fetchJSON(API.gps, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				body: JSON.stringify(payload),
			});
			if(res.status) return true;
			await queueAddGps(payload);
			return false;
		} catch(e) {
			await queueAddGps(payload);
			return false;
		}
	}

	async function queueAddGps(payload) {
		await idbSet("queue", { type: "gps", payload, createdAt: Date.now() });
	}

	async function saveRecording(rec) {
		if(!gps.recChunks.length) return;
		const mime = (rec && rec.mimeType) || "audio/webm";
		const blob = new Blob(gps.recChunks, { type: mime });
		const nearest = gps.points.length ? nearestStation(gps.points[gps.points.length - 1]) : null;
		await idbSet("recordings", {
			stationName: nearest ? nearest.st.name + "局" : "位置不明",
			createdAt: new Date().toISOString(),
			blob,
			mime,
			duration: Math.max(1, Math.round((Date.now() - gps.recStartedAt) / 1000)),
		});
		gps.recChunks = [];
		toast("録音をデバイスに保存しました", "success");
	}

	async function renderRecordingsList() {
		const listEl = $("#recordingsList");
		if(!listEl) return;
		let items = [];
		try { items = await idbAll("recordings"); } catch(e) {}
		if(!items.length) {
			listEl.innerHTML = /* html */ `<p style="font-size:.82rem;color:var(--muted)">録音はまだありません（設定で「音声を保存」をONにすると計測中に録音されます）。</p>`;
			return;
		}
		listEl.innerHTML = items.slice().reverse().map(rec => {
			const url = URL.createObjectURL(rec.blob);
			return /* html */ `
			<div class="recordings-item">
				<span class="rec-icon"><i class="fa-solid fa-file-audio"></i></span>
				<span class="rec-meta">
					<b>${esc(rec.stationName || "位置不明")} ${fmtDuration(rec.duration)}</b>
					<small>${fmtDateTime(rec.createdAt)}</small>
					<audio controls preload="none" src="${url}" style="width:100%;height:30px;margin-top:4px"></audio>
				</span>
				<button class="btn small secondary" data-del="${rec.id}"><i class="fa-solid fa-trash-can"></i></button>
			</div>`;
		}).join("");

		listEl.querySelectorAll("button[data-del]").forEach(btn => {
			btn.addEventListener("click", async () => {
				await idbDelete("recordings", Number(btn.dataset.del));
				renderRecordingsList();
			});
		});
	}

	/* ---------- マイページ ---------- */
	let turnstileWidget = null;

	function ensureTurnstile() {
		return new Promise(resolve => {
			if(window.turnstile) return resolve(true);
			let n = 0;
			const t = setInterval(() => {
				if(window.turnstile || ++n > 40) { clearInterval(t); resolve(!!window.turnstile); }
			}, 250);
		});
	}

	/** 表示中の Turnstile ウィジェットを片付ける */
	function removeTurnstile() {
		try { if(window.turnstile && turnstileWidget !== null) window.turnstile.remove(turnstileWidget); } catch(e) {}
		turnstileWidget = null;
	}

	/** 二要素認証（TOTP）のコード入力ステップ */
	function renderTotpStep(seq) {
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-shield-halved"></i> 二要素認証</h1>
			<p class="lead">パスワードの確認ができました。認証アプリに表示されている6桁のコードを入力してください。</p>
			<div class="tile">
				<h3><i class="fa-solid fa-shield-halved"></i> 認証コード</h3>
				<label class="field">認証コード（6桁）</label>
				<input class="input" id="totpCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" spellcheck="false" placeholder="000000">
				<button class="btn block" id="totpBtn"><i class="fa-solid fa-check"></i> 認証する</button>
				<button class="btn block secondary" id="totpBack"><i class="fa-solid fa-arrow-left"></i> 戻る</button>
				<p class="rec-order-note"><i class="fa-solid fa-circle-info"></i> 「戻る」を押すとパスワードの入力からやり直せます。</p>
			</div>`;

		const codeEl = $("#totpCode");
		codeEl.focus();
		codeEl.addEventListener("input", () => { codeEl.value = codeEl.value.replace(/[^0-9]/g, "").slice(0, 6); });
		codeEl.addEventListener("keydown", e => {
			if(e.key === "Enter") { e.preventDefault(); $("#totpBtn").click(); }
		});

		$("#totpBack").addEventListener("click", async () => {
			pendingTotp = false;
			await renderMy(seq);
		});

		$("#totpBtn").addEventListener("click", async () => {
			const code = codeEl.value.replace(/[^0-9]/g, "");
			if(code.length !== 6) { toast("6桁のコードを入力してください", "warning"); codeEl.focus(); return; }
			const btn = $("#totpBtn");
			btn.disabled = true;
			try {
				await doTotpVerify(code);
				pendingTotp = false;
				toast("ログインしました", "success");
				userLoaded = true;
				await loadFavs(true);
				if(settings.noticeNotify) { try { await ensurePushSync(); } catch(e) {} }
				await renderMy(seq);
			} catch(e) {
				const errCode = e && e.data && e.data.code;
				if(errCode === -1) {
					// セッションが切れた（ログインからやり直す）
					pendingTotp = false;
					toast("ログインの有効期限が切れました", "error");
					await renderMy(seq);
					return;
				}
				const msgs = { 1: "コードが違います", 2: "二段階認証が設定されていません", 3: "しばらく待ってから再度お試しください" };
				toast(msgs[errCode] || "認証に失敗しました", "error");
				codeEl.value = "";
				codeEl.focus();
				btn.disabled = false;
			}
		});

		setCleanup(removeTurnstile);
	}

	async function renderMy(seq) {
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-user"></i> マイページ</h1>
			<span class="now-status"><i class="fa-solid fa-spinner spin"></i> アカウント情報を取得中…</span>`;
			
		await loadStations();
		const u = await fetchUser(true);

		// パスワードは通ったが二要素認証が未入力の状態（/api/act/info は 200 + totp_pending:true）
		if(!u && pendingTotp) {
			renderTotpStep(seq);
			return;
		}

		if(!u) {
			appEl().innerHTML = /* html */ `
				<h1 class="view-title"><i class="fa-solid fa-user"></i> マイページ</h1>
				<p class="lead">放送確認やGPS記録の保存にはログインが必要です。</p>
				<div class="tile">
					<h3><i class="fa-solid fa-right-to-bracket"></i> ログイン</h3>
					<label class="field">ユーザーID または メールアドレス</label>
					<input class="input" id="loginUser" type="text" autocomplete="username" placeholder="highway_1620">
					<label class="field">パスワード</label>
					<input class="input" id="loginPass" type="password" autocomplete="current-password">
					<div class="turnstile-wrap" id="turnstileWrap"></div>
					<button class="btn block" id="loginBtn"><i class="fa-solid fa-arrow-right-to-bracket"></i> ログイン</button>
					<button class="btn block secondary" id="passkeyBtn"><i class="fa-solid fa-fingerprint"></i> パスキーでログイン</button>
					<p class="rec-order-note"><i class="fa-solid fa-fingerprint"></i> パスキーをお使いの場合、ロボットでないことの確認は不要です。</p>
					<p class="rec-order-note"><i class="fa-solid fa-circle-info"></i> アカウントが無い場合は<a href="${SITE_BASE}/account/signup" target="_blank" rel="noopener">こちらから登録</a>（サイトを開きます）。パスワードを忘れた場合は<a href="${SITE_BASE}/account/reset-password" target="_blank" rel="noopener">こちら</a>。</p>
				</div>`;

			(async () => {
				const ok = await ensureTurnstile();
				const wrap = $("#turnstileWrap");
				if(!ok || !wrap) {
					wrap.innerHTML = /* html */ `<small style="color:#b8860b"><i class="fa-solid fa-triangle-exclamation"></i> 認証ウィジェットを読み込めませんでした。インターネット接続を確認してください。</small>`;
					return;
				}
				turnstileWidget = window.turnstile.render(wrap, {
					sitekey: TURNSTILE_SITEKEY,
					theme: document.documentElement.classList.contains("dark") ? "dark" : "light",
				});
			})();

			$("#loginBtn").addEventListener("click", async () => {
				const idv = $("#loginUser").value.trim();
				const pw = $("#loginPass").value;
				if(!idv || !pw) { toast("IDとパスワードを入力してください", "warning"); return; }
				const token = window.turnstile ? window.turnstile.getResponse(turnstileWidget) : "";
				if(!token) { toast("認証を完了してください", "warning"); return; }
				const btn = $("#loginBtn");
				btn.disabled = true;
				try {
					const res = await doLogin(idv, pw, token);
					// 二要素認証が未入力のアカウントは、同じ画面でコード入力を促す
					if(res && res.totp === true) {
						pendingTotp = true;
						removeTurnstile();
						toast("認証コードを入力してください", "warning");
						await renderMy(seq);
						return;
					}
					pendingTotp = false;
					toast("ログインしました", "success");
					userLoaded = true;
					await loadFavs(true);
					if(settings.noticeNotify) { try { await ensurePushSync(); } catch(e) {} }
					await renderMy(seq);
				} catch(e) {
					const msgs = { 1: "IDとパスワードを入力してください", 2: "IDまたはパスワードが違います", 3: "アカウントは停止されています", 4: "メール確認が完了していません", 5: "ロックされています。しばらく待ってください", 6: "ロックされています", 7: "認証に失敗しました", 8: "アカウントは一時停止されています", 9: "不審なログインのため一時停止しました。メールをご確認ください。プライベートリレー等をご利用の場合は、サイトのアカウント設定 > セキュリティ から「不審なログイン検出」のレベルを「地域」などに変更できます" };
					toast(msgs[(e.data && e.data.code)] || "ログインに失敗しました", "error");
					if(window.turnstile) window.turnstile.reset(turnstileWidget);
					btn.disabled = false;
				}
			});

			$("#passkeyBtn").addEventListener("click", async () => {
				if(!window.PublicKeyCredential || !navigator.credentials || !navigator.credentials.get) {
					toast("この端末はパスキーでのログインに対応していません", "warning");
					return;
				}
				const btn = $("#passkeyBtn");
				btn.disabled = true;
				try {
					await doPasskeyLogin();
					pendingTotp = false;
					toast("ログインしました", "success");
					userLoaded = true;
					await loadFavs(true);
					if(settings.noticeNotify) { try { await ensurePushSync(); } catch(e) {} }
					await renderMy(seq);
				} catch(e) {
					if(e && (e.name === "NotAllowedError" || e.name === "AbortError")) {
						toast("認証がキャンセルされました", "warning");
					} else if(e && e.data && e.data.code === 3) {
						toast("このアカウントは一時停止されているか、不審なログインを検出したため一時停止されました", "error");
					} else if(e && e.data && (e.data.code === 1 || e.data.code === 2)) {
						toast("ログインできませんでした。パスキーが違う可能性があります", "error");
					} else {
						toast("パスキーでのログインに失敗しました", "error");
					}
					btn.disabled = false;
				}
			});

			setCleanup(removeTurnstile);
			return;
		}

		const roleName = ROLE_NAMES[u.role] || "利用者";
		const statusName = STATUS_MAP[String(u.status)] || "不明";
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-user"></i> マイページ</h1>
			<div class="tile profile-card">
				<img class="avatar" src="${API.img}?id=${esc(u.user_id)}" alt="アイコン" onerror="this.style.display='none'">
				<div class="profile-info">
					<b>${esc(u.name)}</b>
					<small>${esc(u.user_id)} / ${roleName}</small>
					<small><span class="badge status-${u.status}">${statusName}</span> ポイント: ${esc(u.point || 0)}</small>
				</div>
			</div>
			<div class="tile-container">
				<a class="tile menu-tile" href="#/history">
					<span class="m-icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
					<span class="m-body"><b>投稿履歴</b><small>放送確認・GPS記録の一覧</small></span>
					<i class="fa-solid fa-chevron-right m-arrow"></i>
				</a>
				<a class="tile menu-tile" href="${SITE_BASE}/account/info" target="_blank" rel="noopener">
					<span class="m-icon"><i class="fa-solid fa-sliders"></i></span>
					<span class="m-body"><b>アカウント設定（サイト）</b><small>プロフィール・パスワード・二段階認証など</small></span>
					<i class="fa-solid fa-arrow-up-right-from-square m-arrow"></i>
				</a>
				<div class="tile menu-tile" role="button" tabindex="0" id="logoutBtn" style="cursor:pointer">
					<span class="m-icon" style="background:#f8d7da;color:#721c24"><i class="fa-solid fa-right-from-bracket"></i></span>
					<span class="m-body"><b>ログアウト</b><small>この端末でのログインを解除します</small></span>
					<i class="fa-solid fa-chevron-right m-arrow"></i>
				</div>
			</div>`;

		$("#logoutBtn").addEventListener("click", () => {
			showConfirmModal({
				title: "ログアウト",
				message: `ログアウトしてもよろしいですか？<br>` +
					/* html */ `<small>放送確認やGPS記録の送信にはログインが必要です。この端末でのログイン状態を解除します。</small>`,
				okText: "ログアウト",
				danger: true,
				onOk: async () => {
					// プッシュ解除はログイン中に行う（解除APIは要ログイン）
					if(settings.noticeNotify) { try { await pushUnsubscribe(); } catch(e) {} }
					await doLogout();
					favSet = new Set();
					favLoaded = false;
					toast("ログアウトしました", "success");
					await renderMy(seq);
				},
			});
		});
	}

	/* ---------- 投稿履歴 ---------- */
	async function renderHistory(seq) {
		await loadStations();
		const u = await fetchUser();

		if(!u) {
			// 未ログインでも、アップロード待ちキューだけは見られるようにする
			appEl().innerHTML = /* html */ `
				<h1 class="view-title"><i class="fa-solid fa-clock-rotate-left"></i> 投稿履歴</h1>
				<div class="alert warning"><i class="fa-solid fa-triangle-exclamation"></i> 履歴を見るには<a href="#/my">ログイン</a>が必要です。</div>
				<div id="historyQueue"></div>`;
			await renderQueueSection(seq);
			return;
		}

		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-clock-rotate-left"></i> 投稿履歴</h1>
			<p class="lead">放送確認とGPS記録の履歴です。</p>
			<div id="historyQueue"></div>
			<h2><i class="fa-solid fa-list"></i> 履歴</h2>
			<div id="historyList"><div class="empty"><i class="fa-solid fa-spinner spin"></i> 読み込み中…</div></div>`;

		await renderHistoryList(seq);
		await renderQueueSection(seq);
	}

	async function renderHistoryList(seq) {
		const listEl = $("#historyList");
		if(!listEl) return;
		let history = [];
		try {
			const res = await fetchJSON(API.receptionHis + "?page=1");
			const gpsRes = await fetchJSON(API.gps);
			history = (res.data || []).map(r => ({ ...r, kind: "reception" }))
				.concat((gpsRes.data || []).map(r => ({ ...r, kind: "gps" })))
				.sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));
		} catch(e) {
			listEl.innerHTML = /* html */ `<div class="alert error">履歴の取得に失敗しました: ${esc(e.message)}</div>`;
			return;
		}

		if(!history.length) {
			listEl.innerHTML = /* html */ `<div class="empty"><i class="fa-solid fa-clock"></i>履歴はまだありません。Top画面の「放送していた？」ボタンやGPS計測で記録できます。</div>`;
			return;
		}

		listEl.innerHTML = history.map(h => {
			const isGps = h.kind === "gps";
			const icon = isGps ? "fa-satellite-dish" : "fa-radio";
			const heard = isGps
				? (h.heard ? /* html */ `<span class="heard yes">放送していた</span>` : `<span class="heard no">放送していなかった</span>`)
				: (h.heard ? /* html */ `<span class="heard yes">放送していた</span>` : `<span class="heard no">放送していなかった</span>`);
			const sub = isGps
				? `${fmtDateTime(h.started_at)} 〜 ${fmtDateTime(h.ended_at)} / 測定点 ${h.point_count}件`
				: `${fmtDateTime(h.created_at)} / 位置 ${h.lat.toFixed(4)}, ${h.lng.toFixed(4)}`;
			return /* html */ `
			<div class="history-item">
				<span class="h-icon"><i class="fa-solid ${icon}"></i></span>
				<span class="h-body">
					<b>${esc(h.station)}</b>
					<small>${esc(h.road_name || "")}<br>${esc(sub)}</small>
				</span>
				${isGps ? `<a class="btn small secondary" href="${SITE_BASE}/gps/${esc(h.id)}" target="_blank" rel="noopener"><i class="fa-solid fa-map-location-dot"></i> 詳細</a>` : ""}
				${isGps ? `<button class="btn small secondary" data-del-gps="${esc(h.id)}"><i class="fa-solid fa-trash-can"></i></button>` : ""}
				${heard}
			</div>`;
		}).join("");

		listEl.querySelectorAll("button[data-del-gps]").forEach(btn => {
			btn.addEventListener("click", async () => {
				try {
					await fetchJSON(API.gpsDelete, {
						method: "POST",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify({ id: btn.dataset.delGps }),
					});
					toast("削除しました", "success");
					renderHistoryList(seq);
				} catch(e) { toast("削除に失敗しました", "error"); }
			});
		});
	}

	async function renderQueueSection(seq) {
		const el = $("#historyQueue");
		if(!el) return;
		let items = [];
		try { items = await idbAll("queue"); } catch(e) {}
		if(!items.length) { el.innerHTML = ""; return; }
		el.innerHTML = /* html */ `
			<h2><i class="fa-solid fa-server"></i> アップロード待ち（キュー）: ${items.length}件</h2>
			${items.map(q => `
				<div class="history-item">
					<span class="h-icon"><i class="fa-solid fa-satellite-dish"></i></span>
					<span class="h-body">
						<b>${esc(q.payload && q.payload.map_id ? (stationById(q.payload.map_id) ? stationById(q.payload.map_id).name + "局" : "局ID " + q.payload.map_id) : "GPS記録")}</b>
						<small>${fmtDateTime(new Date(q.createdAt).toISOString())} / 未送信</small>
					</span>
					<button class="btn small" data-retry="${q.id}"><i class="fa-solid fa-cloud-arrow-up"></i> 送信</button>
				</div>`).join("")}`;

		el.querySelectorAll("button[data-retry]").forEach(btn => {
			btn.addEventListener("click", async () => {
				const q = items.find(x => x.id === Number(btn.dataset.retry));
				btn.disabled = true;
				try {
					await fetchJSON(API.gps, {
						method: "POST",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify(q.payload),
					});
					await idbDelete("queue", q.id);
					toast("送信しました", "success");
					renderQueueSection(seq);
					renderHistoryList(seq);
				} catch(e) {
					toast("送信に失敗しました（" + (e.message || "") + "）", "error");
					btn.disabled = false;
				}
			});
		});
	}

	/* ---------- 設定 ---------- */
	async function renderSettings(seq) {
		await loadStations();
		const stationsTtlText = `（自動更新: ${Math.max(1, Number(settings.listTtlDays) || 7)}日ごと）`;

		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-gear"></i> 設定</h1>
			<h2>表示</h2>
			<div class="settings-group">
				<div class="switch-row">
					<span class="label"><b>ダークモード</b><small>サイトとCookie(isDark)で同期します。未設定時は端末設定に追従</small></span>
					<label class="switch"><input type="checkbox" id="setDark"><span class="slider"></span></label>
				</div>
			</div>
			<h2>放送区間の判定</h2>
			<div class="settings-group">
				<label class="field">「放送区間中」判定距離 (m)</label>
				<select class="input" id="setInside">
					<option value="150">150m</option><option value="250">250m</option><option value="500">500m</option><option value="800">800m</option>
				</select>
				<label class="field">「まもなく」判定距離 (m)</label>
				<select class="input" id="setNear">
					<option value="500">500m</option><option value="1000">1000m</option><option value="1500">1500m</option><option value="2000">2000m</option>
				</select>
			</div>
			<h2>GPS計測（β）</h2>
			<div class="settings-group">
				<label class="field">GPS更新間隔（秒）</label>
				<select class="input" id="setInterval">
					<option value="1">1秒</option><option value="2">2秒</option><option value="3">3秒</option><option value="5">5秒</option><option value="10">10秒</option>
				</select>
				<div class="switch-row">
					<span class="label"><b>自動放送検出</b><small>音声からノイズ⇄放送を自動判定（β）</small></span>
					<label class="switch"><input type="checkbox" id="setAutoDetect"><span class="slider"></span></label>
				</div>
				<label class="field">検出感度<small style="display:block;font-weight:400;color:var(--muted)">音が小さい・判定が渋いときは「高」、誤検出が多いときは「低」</small></label>
				<select class="input" id="setDetectSens">
					<option value="low">低（誤検出を減らす）</option>
					<option value="standard">標準</option>
					<option value="high">高（小さな音でも拾う）</option>
				</select>
				<label class="field">終了判定の猶予（秒）<small style="display:block;font-weight:400;color:var(--muted)">ノイズがこの秒数続いたら放送終了とみなします（走行中の取りこぼし対策）</small></label>
				<select class="input" id="setDetectRelease">
					<option value="3">3秒</option>
					<option value="6">6秒</option>
					<option value="10">10秒</option>
					<option value="15">15秒</option>
				</select>
				<div class="switch-row">
					<span class="label"><b>音声をデバイスに保存</b><small>計測中の音声をIndexedDBに録音（電池消費多め）</small></span>
					<label class="switch"><input type="checkbox" id="setRecord"><span class="slider"></span></label>
				</div>
				<div class="switch-row">
					<span class="label"><b>文字起こし（Web Speech API）</b><small>信用度は低め・動作は端末依存</small></span>
					<label class="switch"><input type="checkbox" id="setSpeech"><span class="slider"></span></label>
				</div>
			</div>
			<h2>データ</h2>
			<div class="settings-group">
				<div class="switch-row">
					<span class="label"><b>放送局一覧</b><small style="font-size: x-small">${esc(stations.length)}局 / 最終更新 ${fmtDateTime(new Date(listSyncedAt).toISOString())} ${esc(stationsTtlText)}</small></span>
					<button class="btn small" id="setReload"><i class="fa-solid fa-rotate"></i> 再ダウンロード</button>
				</div>
				<label class="field">放送局一覧を自動で更新する期間（満了時に次回起動で再取得）</label>
				<select class="input" id="setListTtl">
					<option value="1">1日ごと</option>
					<option value="3">3日ごと</option>
					<option value="7">7日ごと</option>
					<option value="14">14日ごと</option>
					<option value="30">30日ごと</option>
				</select>
				<div class="switch-row">
					<span class="label"><b>キャッシュを削除</b><small>更新キュー・録音も削除されます</small></span>
					<button class="btn small danger" id="setClear"><i class="fa-solid fa-trash-can"></i> 削除</button>
				</div>
			</div>
			<h2>アップデート</h2>
			<div class="settings-group">
				<div class="switch-row">
					<span class="label"><b>起動時に自動チェック</b><small>アプリ起動時に新しいバージョンがないか確認します</small></span>
					<label class="switch"><input type="checkbox" id="setAutoUpdate"><span class="slider"></span></label>
				</div>
				<div class="switch-row">
					<span class="label"><b>アプリのバージョン</b><small>現在: Ver ${esc(VERSION)}${BETA_FLAG[IS_BETA]}<span id="updateResult"></span></small></span>
					<button class="btn small" id="setCheckUpdate"><i class="fa-solid fa-rotate"></i> 更新をチェック</button>
				</div>
			</div>
			<h2>通過実績</h2>
			<div class="settings-group">
				<div class="switch-row">
					<span class="label"><b>アカウント情報を公開する</b><small>通過した放送局・時刻がアカウントに紐付いて記録されます（デフォルトOFF）</small></span>
					<label class="switch"><input type="checkbox" id="setSharePass"><span class="slider"></span></label>
				</div>
			</div>
			<h2>お知らせ通知</h2>
			<div class="settings-group">
				<div class="switch-row">
					<span class="label"><b>お知らせを通知する</b><small>新しいお知らせをプッシュ通知でお知らせします（<b>アプリを閉じていても届きます</b>・ログインが必要）</small></span>
					<label class="switch"><input type="checkbox" id="setNotice"><span class="slider"></span></label>
				</div>
				<p class="rec-order-note" id="pushNote" style="${settings.noticeNotify ? "" : "display:none"}">
					<i class="fa-solid fa-circle-info"></i> この端末のプッシュ登録状態: <b id="pushState">確認中…</b>
				</p>
			</div>
			<h2>アプリについて</h2>
			<div class="settings-group">
				<a class="tile" href="#/about" style="margin:10px 0"><i class="fa-solid fa-circle-info"></i> このアプリについて</a>
				<a class="tile menu-tile" href="${SITE_BASE}/" target="_blank" rel="noopener">
					<span class="m-icon"><i class="fa-solid fa-radio"></i></span>
					<span class="m-body"><b>サイトを開く</b><small>ハイウェイラジオ 情報まとめ</small></span>
					<i class="fa-solid fa-arrow-up-right-from-square m-arrow"></i>
				</a>
			</div>
			<p class="tagline">Ver ${VERSION}${BETA_FLAG[IS_BETA]}</p>`;

		const setDark = $("#setDark");
		setDark.checked = document.documentElement.classList.contains("dark");
		setDark.addEventListener("change", () => {
			settings.dark = setDark.checked ? true : false;
			saveSettings();
		});

		const setInside = $("#setInside"); setInside.value = String(settings.inside);
		setInside.addEventListener("change", () => { settings.inside = Number(setInside.value); saveSettings(); });
		const setNear = $("#setNear"); setNear.value = String(settings.near);
		setNear.addEventListener("change", () => { settings.near = Number(setNear.value); saveSettings(); });
		const setInterval = $("#setInterval"); setInterval.value = String(settings.gpsInterval);
		setInterval.addEventListener("change", () => { settings.gpsInterval = Number(setInterval.value); saveSettings(); });
		const setAuto = $("#setAutoDetect"); setAuto.checked = !!settings.autoDetect;
		setAuto.addEventListener("change", () => { settings.autoDetect = setAuto.checked; saveSettings(); });
		const setSens = $("#setDetectSens"); setSens.value = settings.detectSensitivity || "standard";
		setSens.addEventListener("change", () => {
			settings.detectSensitivity = setSens.value;
			saveSettings();
			if(gps.detector) gps.detector.applySensitivity(settings.detectSensitivity);
		});
		const setRelease = $("#setDetectRelease"); setRelease.value = String(settings.detectRelease || 6);
		setRelease.addEventListener("change", () => {
			settings.detectRelease = Number(setRelease.value);
			saveSettings();
			updateDetectorConfig();
		});
		const setRec = $("#setRecord"); setRec.checked = !!settings.recordAudio;
		setRec.addEventListener("change", () => { settings.recordAudio = setRec.checked; saveSettings(); });
		const setSpeech = $("#setSpeech"); setSpeech.checked = !!settings.useSpeech;
		setSpeech.addEventListener("change", () => { settings.useSpeech = setSpeech.checked; saveSettings(); });
		const setAutoUpdate = $("#setAutoUpdate"); setAutoUpdate.checked = settings.autoCheckUpdate !== false;
		setAutoUpdate.addEventListener("change", () => { settings.autoCheckUpdate = setAutoUpdate.checked; saveSettings(); });

		// 通過実績: アカウント情報の公開（ONにすると確認モーダル）
		const setSharePass = $("#setSharePass");
		setSharePass.checked = !!settings.sharePassAccount;
		setSharePass.addEventListener("change", () => {
			if(setSharePass.checked) {
				showConfirmModal({
					title: "確認",
					message: `アカウント情報の公開をONにすると、<b>通過した放送局・時刻がアカウントに紐付いて記録</b>されます。<br><br>複数地点のデータが組み合わさることで、<b>あなたの移動経路が推測される可能性</b>があります。<br><br>この内容を理解した上でONにしますか？`,
					okText: "理解してONにする",
					cancelText: "キャンセル",
					onOk: () => { settings.sharePassAccount = true; saveSettings(); toast("アカウント情報の公開をONにしました", "success"); },
					onCancel: () => { setSharePass.checked = false; },
				});
			} else {
				settings.sharePassAccount = false;
				saveSettings();
				toast("アカウント情報の公開をOFFにしました");
			}
		});

		// お知らせ通知（ONにするとブラウザの許可を要求）
		const setNotice = $("#setNotice");
		setNotice.checked = !!settings.noticeNotify;

		async function updatePushState() {
			const stateEl = $("#pushState");
			if(!stateEl) return;
			try {
				if(!("serviceWorker" in navigator) || !("PushManager" in window)) {
					stateEl.textContent = "この環境では利用できません";
					return;
				}
				const reg = await navigator.serviceWorker.ready;
				const sub = await reg.pushManager.getSubscription();
				stateEl.textContent = sub ? "登録済み（サーバー同期はマイページ・ログイン時に確認）" : "未登録";
			} catch(e) {
				stateEl.textContent = "確認できませんでした";
			}
		}
		updatePushState();

		setNotice.addEventListener("change", async () => {
			if(setNotice.checked) {
				if(!("Notification" in window) || !("PushManager" in window) || !("serviceWorker" in navigator)) {
					toast("この環境ではプッシュ通知を利用できません", "error");
					setNotice.checked = false;
					return;
				}
				const perm = await Notification.requestPermission();
				if(perm !== "granted") {
					toast("通知が許可されませんでした。ブラウザの設定から許可してください", "warning");
					setNotice.checked = false;
					return;
				}
				// サーバー登録にはアカウントが必要（ログイン中でなければマイページへ案内）
				const u = await fetchUser();
				if(!u) {
					toast("プッシュ通知はログインが必要です。マイページからログインしてから再度ONにしてください", "warning");
					setNotice.checked = false;
					return;
				}
				toast("プッシュ通知を有効化しています…");
				const ok = await pushSubscribe();
				if(ok) {
					settings.noticeNotify = true;
					saveSettings();
					const note = $("#pushNote"); if(note) note.style.display = "";
					updatePushState();
					toast("プッシュ通知をONにしました（アプリを閉じていても届きます）", "success");
					checkNotices();
				} else {
					toast("サーバー登録に失敗しました。ネットワークを確認してください", "error");
					setNotice.checked = false;
				}
			} else {
				await pushUnsubscribe();
				settings.noticeNotify = false;
				saveSettings();
				const note = $("#pushNote"); if(note) note.style.display = "none";
				toast("プッシュ通知をOFFにしました");
			}
		});

		$("#setCheckUpdate").addEventListener("click", async () => {
			const btn = $("#setCheckUpdate");
			btn.disabled = true;
			const res = $("#updateResult");
			if(res) res.textContent = " チェック中…";
			try {
				const hasNew = await checkForUpdate(true);
				if(res) res.textContent = hasNew ? "" : " / 最新版";
			} catch(e) {
				if(res) res.textContent = " 取得失敗";
			}
			btn.disabled = false;
		});

		$("#setReload").addEventListener("click", async () => {
			const btn = $("#setReload");
			btn.disabled = true;
			try {
				await loadStations(true);
				toast("一覧を更新しました（" + stations.length + "局）", "success");
				renderSettings(seq);
			} catch(e) {
				toast("更新に失敗しました", "error");
				btn.disabled = false;
			}
		});

		// 放送局一覧の自動更新期間
		const setListTtl = $("#setListTtl");
		if(setListTtl) {
			setListTtl.value = String(Math.max(1, Number(settings.listTtlDays) || 7));
			setListTtl.addEventListener("change", () => {
				settings.listTtlDays = Math.max(1, Number(setListTtl.value) || 7);
				saveSettings();
				toast("自動更新期間を " + settings.listTtlDays + "日ごとに変更しました");
			});
		}

		$("#setClear").addEventListener("click", async () => {
			if(!await modalConfirm("確認",/* html */ `
				<p style="text-align: center;">キャッシュ（放送局一覧・キュー・録音）をすべて削除しますか？</p>
			`)) return;

			const db = await idbOpen();
			await Promise.all(["kv", "queue", "recordings"].map(store => new Promise(res => {
				const tx = db.transaction(store, "readwrite");
				tx.objectStore(store).clear();
				tx.oncomplete = res; tx.onerror = res;
			})));
			toast("キャッシュを削除しました");
			stations = [];
			await loadStations();
			renderSettings(seq);
		});
	}

	/* ---------- このアプリについて ---------- */
	async function renderAbout(seq) {
		await loadStations();
		appEl().innerHTML = /* html */ `
			<h1 class="view-title"><i class="fa-solid fa-circle-info"></i> このアプリについて</h1>
			<div class="about-logo">
				<img src="/data/img/Header.avif" alt="">
				<h1>ハイウェイラジオ 受信マップ</h1>
				<small class="muted">Ver ${VERSION}${BETA_FLAG[IS_BETA]} / 放送局データ ${esc(stations.length)}局</small>
			</div>
			<div class="about-body tile">
				<p>日本全国の高速道路で放送されている「ハイウェイラジオ」を、走行中に手軽に確認・記録するためのオフライン対応アプリです。</p>
				<h2>できること</h2>
				<ul>
					<li><b>Top</b>: 現在地周辺の放送区間を自動判定。「放送区間中」「まもなく受信区間」をカードで表示</li>
					<li><b>局を検索</b>: 局名・道路名・キロポストなどのキーワードで検索</li>
					<li><b>GPS（β）</b>: ポケットラジオと連携して放送区間を計測・記録（WakeLock必須）</li>
					<li><b>投稿履歴</b>: 放送確認・GPS記録の一覧</li>
				</ul>
				<h2>オフライン動作</h2>
				<p>放送局一覧は初回起動時にダウンロードされ、端末内（IndexedDB）に保存されます。以降は電波の届かない場所でも検索・マップ表示ができます。GPS記録が送信できなかった場合はキューに保存され、接続回復後にアップロードされます。</p>
				<h2>GPS（β）の仕組み</h2>
				<ol>
					<li>ポケットラジオをスマホのイヤホンジャックに接続し、GPS画面でデバイスを選択</li>
					<li>計測開始。音声が「ノイズ」「放送（クリアな音声）」を自動判定（判定はβ品質。手動の「計測終了」も使えます）</li>
					<li>判定は音量の絶対値ではなく、学習した<b>ノイズフロアからの差分</b>と<b>スペクトルの平坦さ</b>で行います。音量が小さい放送でも拾い、大きいノイズは放送と誤認しません</li>
					<li>トンネル・フェージングなどの短いノイズでは終了せず、設定した猶予秒数ぶんノイズが続いたときに区間を確定します。短すぎる検出は取り消して計測を続けます</li>
					<li>放送区間のGPSトラックをサーバーにアップロード / 音声は端末内に保存（文字起こしはWeb Speech API、参考程度）</li>
				</ol>
				<div class="alert warning" style="margin-top:12px"><i class="fa-solid fa-triangle-exclamation"></i> 運転中の操作はおやめください。計測は同乗者または停車中に行ってください。</div>
				<h2>データについて</h2>
				<ul>
					<li>放送局データ・写真・音声は<a href="${SITE_BASE}/" target="_blank" rel="noopener">「ハイウェイラジオ 情報まとめ」</a>のデータを使用しています。</li>
					<li>位置情報は計測中のみ使用し、アップロードされたデータには利用規約・プライバシーポリシーが適用されます。</li>
					<li><a href="${SITE_BASE}/terms" target="_blank" rel="noopener">利用規約</a> / <a href="${SITE_BASE}/privacy" target="_blank" rel="noopener">プライバシーポリシー</a> / <a href="${SITE_BASE}/config-site" target="_blank" rel="noopener">サイトの仕様・仕組み</a></li>
				</ul>
				<h2>謝辞</h2>
				<p>アイコン: Font Awesome / 地図: OpenStreetMap contributors, 国土地理院 / オープンソースライブラリ: Leaflet</p>
				<hr class="divider">
				<p class="center"><a class="btn" href="#/top"><i class="fa-solid fa-house"></i> Topへ</a></p>
			</div>`;
	}

	/* ---------- デモ用位置（ローカルテスト専用） ---------- */
	const DEMO_POS = (() => {
		try {
			const u = new URL(location.href);
			if(u.searchParams.get("demo") && /^(127\.0\.0\.1|localhost)/.test(location.hostname)) {
				const [lat, lng] = u.searchParams.get("demo").split(",").map(Number);
				if(isFinite(lat) && isFinite(lng)) return [lat, lng];
			}
		} catch(e) {}
		return null;
	})();

	/* ---------- 起動 ---------- */
	$("#menuToggle").addEventListener("click", () => {
		const nav = $("#appNav");
		nav.classList.toggle("open");
		$("#menuToggle").classList.toggle("active", nav.classList.contains("open"));
	});

	$("#copyYear").textContent = String(new Date().getFullYear());

	window.addEventListener("hashchange", navigate);
	document.addEventListener("visibilitychange", () => {
		if(document.visibilityState === "visible") {
			if(activeMap) {
				setTimeout(() => { try { activeMap.invalidateSize(); } catch(e) {} }, 100);
			}
			// 画面復帰時に音声解析が止まっていないか確認（バックグラウンドで suspend される端末対策）
			if(gps.running && gps.audioCtx && gps.audioCtx.state !== "running" && gps.audioCtx.resume) {
				gps.audioCtx.resume().catch(() => {});
			}
			checkNotices(); // 画面復帰時にお知らせを再チェック
		}
	});

	// ★ クリック（カード上の子要素: アンカー遷移を止めてお気に入り切替）
	document.addEventListener("click", e => {
		const star = e.target.closest(".fav-star[data-fav-id]");
		if(!star) return;
		e.preventDefault();
		e.stopPropagation();
		toggleFav(star.dataset.favId);
	}, true);
	document.addEventListener("keydown", e => {
		if(e.key === "Enter" || e.key === " ") {
			const star = e.target.closest ? e.target.closest(".fav-star[data-fav-id]") : null;
			if(star) { e.preventDefault(); toggleFav(star.dataset.favId); }
		}
	});

	// プッシュエンドポイント変更（SW経由）→ 自動で再登録
	navigator.serviceWorker?.addEventListener?.("message", e => {
		if(e.data === "PUSH_SUBS_CHANGED") {
			setTimeout(() => { ensurePushSync(); }, 500);
		}
	});

	(async function boot() {
		applyDark();
		initModal();
		if("serviceWorker" in navigator) {
			// updateViaCache: "none" → 毎回キャッシュを迂回して sw.js の更新を確認する
			navigator.serviceWorker.register("./sw.js", { updateViaCache: "none" }).catch(() => {});
		}
		await navigate();
		// お気に入り状態の読み込み（ログインしていれば）とプッシュ同期
		loadFavs().catch(() => {});
		if(settings.noticeNotify) { try { await ensurePushSync(); } catch(e) {} }
		// 注意警告
		showConfirmModal({
			title: "警告",
			message: /* html */ `運転中の操作はおやめください。計測は同乗者または停車中に行ってください。`
		})
		// 起動時の自動更新チェック（設定でOFF可）
		if(settings.autoCheckUpdate !== false) {
			checkForUpdate(false);
		}
		// お知らせチェック（起動時 + 5分ごと）
		checkNotices();
		setInterval(() => checkNotices(), 5 * 60 * 1000);
	})();
})();