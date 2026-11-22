/**
 * 資料編集（/account/docs/edit）用スクリプト。
 *
 * TinyMCE 7 の WYSIWYG エディタで本文（HTML）を編集し、保存・公開/下書き・削除・
 * 画像アップロード・サムネイル選択を /api/docs 経由で行う。
 *
 * 記事は保存時に docs JSON の html へ（サニタイズして）保存され、公開ページでは
 * html があればそちらを、無ければ従来どおり markdown を描画する。
 *
 * Turbo 遷移でも再初期化できるよう、初期化は DOMContentLoaded と turbo:load の両方から
 * 呼び、data-docs-editor に初期化済みフラグを付けて二重初期化を防ぐ。
 * turbo:before-cache では TinyMCE を破棄して本文を textarea へ書き戻す。
 */
(() => {
	"use strict";

	/** Tabler Icons（インラインSVGスプライト）の <svg> を組み立てる。 */
	function tiIcon(name, className) {
		const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
		if (!safe) return "";
		const extra = className ? " " + String(className).replace(/[^a-z0-9- ]/gi, "") : "";
		return '<svg class="ti ti-' + safe + extra + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
	}

	const EDITOR_ID = "docsContent";
	const LANGUAGE_URL = "https://cdn.jsdelivr.net/npm/tinymce-i18n@26.11.2/langs7/ja.js";

	// backend/src/Support/DocsSanitizer.php の許可タグ・属性に合わせる（保存時に再サニタイズされる）
	const VALID_ELEMENTS = "h1,h2,h3,h4,h5,p,div[class],span[class|style],strong/b,em/i,u,s/strike,del,ins,code,pre,blockquote,ul,ol,li,dl,dt,dd,hr,br,small,table,thead,tbody,tfoot,tr,th[colspan|rowspan|scope],td[colspan|rowspan],caption,a[href|title|target|rel],img[src|alt|width|height|loading|data-img|data-desc],details,summary,figure,figcaption";
	const INVALID_ELEMENTS = "script,style,iframe,object,embed,form,input,select,textarea,svg,math";

	const base = document.querySelector('meta[name="site-base"]')?.content ?? "";

	const state = {
		el: null,
		id: "",
		status: "draft",
		updatedAt: "",
		thumbnail: "",
		images: [],
		imgCdn: "",
		busy: false,
	};

	/** V1 と同じ HTML エスケープ。 */
	function escHtml(value) {
		return String(value ?? "")
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	function field(name) {
		return state.el?.querySelector('[data-docs-field="' + name + '"]') ?? null;
	}

	function role(name) {
		return state.el?.querySelector('[data-docs-role="' + name + '"]') ?? null;
	}

	function act(name) {
		return state.el?.querySelector('[data-docs-act="' + name + '"]') ?? null;
	}

	function showAlert(message, type = "error") {
		const existing = document.querySelector(".alert");
		if (existing) existing.remove();
		const alert = document.createElement("div");
		alert.className = "alert " + type;
		alert.textContent = message;
		document.body.appendChild(alert);
		window.setTimeout(() => {
			alert.style.transform = "translateX(-50%) translateY(0)";
			alert.style.opacity = "1";
		}, 50);
		window.setTimeout(() => {
			alert.style.transform = "translateX(-50%) translateY(-100px)";
			alert.style.opacity = "0";
			window.setTimeout(() => alert.remove(), 300);
		}, 3000);
	}

	function showState(text) {
		const node = role("state");
		if (node) node.textContent = text ?? "";
	}

	/* ---------- TinyMCE ---------- */

	function editor() {
		try {
			return window.tinymce?.get(EDITOR_ID) ?? null;
		} catch {
			return null;
		}
	}

	function hasJapanese() {
		try {
			const tinymce = window.tinymce;
			return !!tinymce && typeof tinymce.util?.I18n?.hasCode === "function" && tinymce.util.I18n.hasCode("ja");
		} catch {
			return false;
		}
	}

	// ビルド後は CSS が /assets/docs-XXXX.css・/assets/style-XXXX.css のような
	// ハッシュ付き URL になるため、ページが読み込んでいる CSS から探して
	// TinyMCE の content_css に使う（エディタ内の見た目を公開ページに寄せる）。
	function stylesheetHref(predicate) {
		const link = Array.from(document.querySelectorAll('link[rel="stylesheet"]')).find((node) => {
			const href = node.getAttribute("href") || "";
			return href.endsWith(".css") && predicate(href);
		});
		return link ? link.href : "";
	}

	/** サイト共通の style.css（画像の max-width など） */
	function siteCssHref() {
		return stylesheetHref((href) => /\/style(?:-[\w-]+)?\.css$/i.test(href));
	}

	/** 資料ページ用の docs.css（.docs-body img[data-img="click-large"] など） */
	function docsCssHref() {
		return stylesheetHref((href) => href.includes("/docs") && !href.includes("/dark"));
	}

	/** 現在の本文 HTML（TinyMCE が無い場合は textarea の値）。 */
	function contentHtml() {
		const instance = editor();
		if (instance) return instance.getContent();
		return field("html")?.value ?? "";
	}

	/** 本文のカーソル位置へ HTML を挿入する。 */
	function insertHtml(html) {
		const instance = editor();
		if (instance) {
			instance.insertContent(html);
			instance.focus();
			markDirty();
			return;
		}
		// TinyMCE が読み込めなかった場合は textarea（プレーンな HTML）へ追記する
		const area = field("html");
		if (!area) return;
		area.value += html;
		markDirty();
	}

	function initTinyMce() {
		const textarea = document.getElementById(EDITOR_ID);
		if (!textarea || !window.tinymce) return false;
		if (editor() || textarea.dataset.tinymceInitialized === "1") return true;
		textarea.dataset.tinymceInitialized = "1";

		// style.css と docs.css の両方を読み込むことで、公開ページと同じ
		// img max-width や .docs-body img[data-img="click-large"] の縮小が効く。
		const contentCss = [siteCssHref(), docsCssHref()].filter((href) => href !== "").join(",");
		window.tinymce.init({
			selector: "#" + EDITOR_ID,
			license_key: "gpl",
			language: "ja",
			// head の日本語パックが Turbo 遷移の読み込み順で先に失敗しても確実に日本語化する
			language_url: hasJapanese() ? undefined : LANGUAGE_URL,
			// メニューバー（ファイル/編集/表示/挿入/書式/表/ツール）を表示する
			menubar: true,
			height: 600,
			plugins: "lists link table code autolink",
			toolbar: "undo redo | blocks | bold italic underline strikethrough | bullist numlist | link table | removeformat code",
			promotion: false,
			branding: false,
			convert_urls: false,
			relative_urls: false,
			// エディタ本文にも公開ページと同じクラスを付ける（.docs-body / .docs-detail）
			body_class: "docs-body docs-detail",
			content_css: contentCss !== "" ? contentCss : undefined,
			// content_css の読み込みに失敗しても画像が巨大化しないためのフォールバック
			content_style: "html,body{max-width:100%;}img{max-width:100%;height:auto;}img[data-img=\"click-large\"]{max-height:150px;width:auto;height:auto;vertical-align:middle;}",
			block_formats: "段落=p;見出し1=h1;見出し2=h2;見出し3=h3;見出し4=h4;見出し5=h5",
			// 下線は span + style ではなく許可タグの u で出力する（style 属性は保存時に除去されるため）
			formats: {
				underline: { inline: "u" },
			},
			valid_elements: VALID_ELEMENTS,
			invalid_elements: INVALID_ELEMENTS,
			setup: (instance) => {
				instance.on("input change undo redo", markDirty);
			},
		});
		return true;
	}

	let retryTimer = 0;
	let retryAttempts = 0;

	function stopRetry() {
		if (retryTimer !== 0) {
			window.clearInterval(retryTimer);
			retryTimer = 0;
		}
	}

	// TinyMCE がまだ読み込まれていない場合（Turbo 遷移直後など）は短時間だけ再試行する
	function startRetry() {
		stopRetry();
		retryAttempts = 0;
		retryTimer = window.setInterval(() => {
			retryAttempts += 1;
			if (!document.getElementById(EDITOR_ID)) {
				stopRetry();
				return;
			}
			if (initTinyMce() || retryAttempts >= 100) stopRetry();
		}, 100);
	}

	/* ---------- API ---------- */

	async function api(payload, query = {}) {
		const params = new URLSearchParams(query);
		const suffix = params.toString() !== "" ? "?" + params.toString() : "";
		const res = await fetch(base + "/api/docs" + suffix, {
			method: "POST",
			credentials: "same-origin",
			headers: { "Content-Type": "application/json", "Accept": "application/json" },
			body: JSON.stringify(payload),
		});
		let json = null;
		try {
			json = await res.json();
		} catch {
			json = null;
		}
		if (!res.ok || !json || json.status !== true) {
			const error = new Error(json?.message || "処理に失敗しました（" + res.status + "）");
			error.code = json?.code ?? null;
			error.status = res.status;
			throw error;
		}
		return json;
	}

	function imageUrl(name) {
		return state.imgCdn + "/" + encodeURIComponent(state.id) + "/" + encodeURIComponent(name);
	}

	/* ---------- 収集・反映 ---------- */

	function collect() {
		return {
			id: state.id,
			title: field("title")?.value ?? "",
			tags: (field("tags")?.value ?? "").split(/[,、]/).map((tag) => tag.trim()).filter(Boolean),
			html: contentHtml(),
			images: state.images.map((image) => image.name),
			thumbnail: state.thumbnail,
			base_updated_at: state.updatedAt,
		};
	}

	function applyDoc(data) {
		if (!data) return;
		const wasNew = state.id === "";
		state.id = String(data.id ?? "");
		state.status = String(data.status ?? "draft");
		state.updatedAt = String(data.updatedAt ?? "");
		state.thumbnail = String(data.thumbnail ?? "");
		state.images = (Array.isArray(data.images) ? data.images : []).map((name) => {
			const imageName = String(name);
			return { name: imageName, url: imageUrl(imageName) };
		});
		if (wasNew && state.id !== "") {
			// 新規保存後は再読み込み・再編集できるよう URL に id を付ける。
			// Turbo の履歴メタデータ（history.state.turbo）を消すと戻る/進むの復元が壊れるため維持する。
			const next = base + "/account/docs/edit?id=" + encodeURIComponent(state.id);
			window.history.replaceState(window.history.state, "", next);
			state.el.dataset.docId = state.id;
		}
		state.el.dataset.status = state.status;
		state.el.dataset.updatedAt = state.updatedAt;
		renderImages();
		syncChrome();
	}

	function syncChrome() {
		const badge = role("status");
		if (badge) {
			if (state.status === "published") {
				badge.className = "docs-badge";
				badge.textContent = "公開中";
			} else {
				badge.className = "docs-badge docs-badge-draft";
				badge.textContent = "下書き";
			}
		}

		const publishBtn = act("publish");
		if (publishBtn) publishBtn.hidden = state.status === "published";
		const unpublishBtn = act("unpublish");
		if (unpublishBtn) unpublishBtn.hidden = state.status !== "published";

		const viewLink = role("view-link");
		const title = (field("title")?.value ?? "").trim();
		const viewReady = state.id !== "" && state.status === "published" && title !== "";
		if (viewLink) {
			viewLink.hidden = !viewReady;
			if (viewReady) viewLink.href = base + "/docs/" + encodeURIComponent(title);
		}
		renderThumbState();
	}

	function renderThumbState() {
		const node = role("thumb-state");
		if (node) node.textContent = state.thumbnail !== ""
			? "サムネイル: " + state.thumbnail
			: "サムネイル: 未設定（本文の最初の画像を使います）";
	}

	function renderImages() {
		const host = role("images");
		if (!host) return;
		if (state.images.length === 0) {
			host.innerHTML = /* html */ '<p class="docs-editor-meta">画像はまだありません。</p>';
			renderThumbState();
			return;
		}
		host.innerHTML = state.images.map((image) => {
			const isThumb = state.thumbnail === image.name;
			const badge = isThumb
				? /* html */ '<span class="docs-editor-thumb-badge">' + tiIcon("photo") + ' サムネイル</span>'
				: "";
			const thumbButton = isThumb
				? /* html */ '<button type="button" class="btn small" data-docs-unthumb="1">解除</button>'
				: /* html */ '<button type="button" class="btn small" data-docs-thumb="' + escHtml(image.name) + '">サムネイル</button>';
			return /* html */ '<div class="docs-editor-image' + (isThumb ? " is-thumb" : "") + '" data-image-name="' + escHtml(image.name) + '" data-image-url="' + escHtml(image.url) + '">'
				+ badge
				+ '<img src="' + escHtml(image.url) + '" alt="" loading="lazy" decoding="async">'
				+ '<div class="docs-editor-image-actions">'
				+ '<button type="button" class="btn small" data-docs-insert-image="' + escHtml(image.name) + '">挿入</button>'
				+ thumbButton
				+ "</div></div>";
		}).join("");
		renderThumbState();
	}

	/* ---------- 編集操作 ---------- */

	function markDirty() {
		showState("未保存の変更があります");
	}

	function setBusy(flag) {
		state.busy = flag;
		["save", "publish", "unpublish", "delete"].forEach((name) => {
			const button = act(name);
			if (button) button.disabled = flag;
		});
	}

	async function saveDoc(publishAfter) {
		if (state.busy) return null;
		const payload = collect();
		if (payload.title.trim() === "") {
			showAlert("タイトルを入力してください", "warning");
			field("title")?.focus();
			return null;
		}
		setBusy(true);
		showState("保存中…");
		try {
			const saved = await api(payload, { action: "save" });
			applyDoc(saved.data);
			if (publishAfter) {
				const published = await api({ id: state.id }, { action: "publish" });
				applyDoc(published.data);
				showAlert("公開しました", "success");
			} else {
				showAlert("保存しました", "success");
			}
			showState("");
			return state.id;
		} catch (error) {
			showState("");
			showAlert(error.message, "error");
			return null;
		} finally {
			setBusy(false);
		}
	}

	async function unpublish() {
		if (state.id === "" || state.busy) return;
		setBusy(true);
		showState("処理中…");
		try {
			const res = await api({ id: state.id }, { action: "unpublish" });
			applyDoc(res.data);
			showAlert("下書きに戻しました", "success");
			showState("");
		} catch (error) {
			showState("");
			showAlert(error.message, "error");
		} finally {
			setBusy(false);
		}
	}

	async function removeDoc() {
		if (state.busy) return;
		if (state.id === "") {
			showAlert("保存していない資料は削除できません", "warning");
			return;
		}
		if (!window.confirm("この資料を削除しますか？元に戻せません。")) return;
		setBusy(true);
		showState("削除中…");
		try {
			await api({ id: state.id }, { action: "delete" });
			showAlert("削除しました", "success");
			window.setTimeout(() => {
				window.location.href = base + "/account/docs";
			}, 600);
		} catch (error) {
			showState("");
			showAlert(error.message, "error");
			setBusy(false);
		}
	}

	/* ---------- 画像 ---------- */

	async function upload(files) {
		if (!files || files.length === 0) return;
		if (state.busy) return;
		// 新規資料は画像アップロードの前に保存して UUID を確定させる
		if (state.id === "") {
			const saved = await saveDoc(false);
			if (!saved) {
				const input = field("images");
				if (input) input.value = "";
				return;
			}
		}
		// アップロード中に並行して保存されると競合するため、他の操作を止める
		setBusy(true);
		const form = new FormData();
		form.append("doc_id", state.id);
		Array.from(files).forEach((file) => form.append("images[]", file));
		showState("アップロード中…");
		try {
			const res = await fetch(base + "/api/docs/upload", {
				method: "POST",
				credentials: "same-origin",
				body: form,
			});
			let json = null;
			try {
				json = await res.json();
			} catch {
				json = null;
			}
			if (!res.ok || !json || json.status !== true) {
				throw new Error(json?.message || "アップロードに失敗しました");
			}
			if (json.data) {
				applyDoc(json.data);
			} else {
				state.images = (Array.isArray(json.images) ? json.images : []).map((name) => {
					const imageName = String(name);
					return { name: imageName, url: imageUrl(imageName) };
				});
				renderImages();
			}
			const names = Array.isArray(json.files) ? json.files.map(String) : [];
			if (names.length > 0) {
				// 本文のカーソル位置へ画像（HTML）を挿入する
				const imgHtml = names.map((name) => /* html */ '<img src="' + escHtml(imageUrl(name)) + '" alt="' + escHtml(name) + '">').join("");
				insertHtml(imgHtml);
				showAlert(names.length + "枚アップロードしました", "success");
			}
			showState("");
		} catch (error) {
			showState("");
			showAlert(error.message, "error");
		} finally {
			setBusy(false);
			const input = field("images");
			if (input) input.value = "";
		}
	}

	/* ---------- イベント ---------- */

	function handleClick(event) {
		const thumb = event.target.closest("[data-docs-thumb]");
		if (thumb) {
			state.thumbnail = thumb.dataset.docsThumb ?? "";
			renderImages();
			markDirty();
			return;
		}
		if (event.target.closest("[data-docs-unthumb]")) {
			state.thumbnail = "";
			renderImages();
			markDirty();
			return;
		}
		const insertImage = event.target.closest("[data-docs-insert-image]");
		if (insertImage) {
			const name = insertImage.dataset.docsInsertImage ?? "";
			insertHtml(/* html */ '<img src="' + escHtml(imageUrl(name)) + '" alt="' + escHtml(name) + '">');
		}
	}

	function bind() {
		act("save")?.addEventListener("click", () => saveDoc(false));
		act("publish")?.addEventListener("click", () => saveDoc(true));
		act("unpublish")?.addEventListener("click", unpublish);
		act("delete")?.addEventListener("click", removeDoc);
		field("images")?.addEventListener("change", (event) => upload(event.target.files));
		field("title")?.addEventListener("input", () => {
			markDirty();
			syncChrome();
		});
		field("tags")?.addEventListener("input", () => markDirty());
		state.el.addEventListener("click", handleClick);
	}

	function init() {
		const el = document.querySelector("[data-docs-editor]");
		if (!el || el.dataset.docsEditorReady === "1") return;
		el.dataset.docsEditorReady = "1";
		state.el = el;
		state.id = el.dataset.docId ?? "";
		state.status = el.dataset.status || "draft";
		state.updatedAt = el.dataset.updatedAt || "";
		state.imgCdn = (el.dataset.imgCdn || "").replace(/\/+$/, "");
		state.images = Array.from(el.querySelectorAll("[data-image-name]")).map((node) => ({
			name: node.dataset.imageName,
			url: node.dataset.imageUrl,
		}));
		state.thumbnail = el.querySelector(".docs-editor-image.is-thumb")?.dataset.imageName ?? "";
		bind();
		syncChrome();
		showState(state.id === "" ? "未保存（新規）" : "");
		if (!initTinyMce()) startRetry();
	}

	// Turbo は turbo:before-cache より前にスナップショットを作るため、その時点の
	// textarea 内容がキャッシュに残らない。Turbo 遷移の開始時（before-visit）に
	// 現在の本文を textarea へ書き戻しておく。
	function handleBeforeVisit() {
		const instance = editor();
		if (!instance) return;
		const textarea = document.getElementById(EDITOR_ID);
		if (!textarea) return;
		const content = instance.getContent();
		textarea.textContent = content;
		textarea.value = content;
	}

	// Turbo の戻る・進むでキャッシュから復元される場合、初期化フラグや TinyMCE の
	// 残骸が残っていると再初期化できない。キャッシュ保存前に後始末する。
	function handleBeforeCache() {
		stopRetry();
		const instance = editor();
		if (instance) {
			// 復元時に内容が戻るよう textarea へ書き戻してから破棄する
			const content = instance.getContent();
			try {
				instance.remove();
			} catch (error) {
				console.error(error);
			}
			const restored = document.getElementById(EDITOR_ID);
			if (restored) {
				// Turbo のスナップショットは textarea の value プロパティではなく子テキストを
				// シリアライズするため、textContent にも書き戻してキャッシュ復元に備える。
				restored.textContent = content;
				restored.value = content;
			}
		}
		const textarea = document.getElementById(EDITOR_ID);
		if (textarea) delete textarea.dataset.tinymceInitialized;
		document.querySelectorAll("[data-docs-editor]").forEach((el) => {
			delete el.dataset.docsEditorReady;
		});
		document.querySelectorAll(".alert").forEach((el) => el.remove());
	}

	if (!window.__docsEditorBound) {
		window.__docsEditorBound = true;
		document.addEventListener("turbo:load", init);
		document.addEventListener("turbo:before-visit", handleBeforeVisit);
		document.addEventListener("turbo:before-cache", handleBeforeCache);
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})();
