/**
 * 資料編集（/account/docs/edit）用スクリプト。
 *
 * V1 js/conpane/app/docs/module.js のエディタを通常ページ向けに移植したもの。
 * SSR で出力済みの初期値を読み、保存・プレビュー・公開/下書き・削除・
 * 画像アップロード・サムネイル選択・Markdown 挿入を /api/docs 経由で行う。
 *
 * Turbo 遷移でも再初期化できるよう、初期化は DOMContentLoaded と turbo:load の両方から
 * 呼び、data-docs-editor に初期化済みフラグを付けて二重初期化を防ぐ。
 */
(() => {
	"use strict";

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
		return state.el?.querySelector(`[data-docs-field="${name}"]`) ?? null;
	}

	function role(name) {
		return state.el?.querySelector(`[data-docs-role="${name}"]`) ?? null;
	}

	function act(name) {
		return state.el?.querySelector(`[data-docs-act="${name}"]`) ?? null;
	}

	function showAlert(message, type = "error") {
		const existing = document.querySelector(".alert");
		if (existing) existing.remove();
		const alert = document.createElement("div");
		alert.className = `alert ${type}`;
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

	function updateCount() {
		const area = field("markdown");
		const out = role("count");
		if (area && out) out.textContent = area.value.length.toLocaleString("ja-JP") + " 文字";
	}

	/* ---------- API ---------- */

	async function api(payload, query = {}) {
		const params = new URLSearchParams(query);
		const suffix = params.toString() !== "" ? "?" + params.toString() : "";
		const res = await fetch(`${base}/api/docs${suffix}`, {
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
			const error = new Error(json?.message || `処理に失敗しました（${res.status}）`);
			error.code = json?.code ?? null;
			error.status = res.status;
			throw error;
		}
		return json;
	}

	function imageUrl(name) {
		return `${state.imgCdn}/${encodeURIComponent(state.id)}/${encodeURIComponent(name)}`;
	}

	/* ---------- 収集・反映 ---------- */

	function collect() {
		return {
			id: state.id,
			title: field("title")?.value ?? "",
			tags: (field("tags")?.value ?? "").split(/[,、]/).map((tag) => tag.trim()).filter(Boolean),
			markdown: field("markdown")?.value ?? "",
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
			// 新規保存後は再読み込み・再編集できるよう URL に id を付ける
			const next = `${base}/account/docs/edit?id=${encodeURIComponent(state.id)}`;
			window.history.replaceState({}, "", next);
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
			if (viewReady) viewLink.href = `${base}/docs/${encodeURIComponent(title)}`;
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
			host.innerHTML = /* html */ `<p class="docs-editor-meta">画像はまだありません。</p>`;
			renderThumbState();
			return;
		}
		host.innerHTML = state.images.map((image) => {
			const isThumb = state.thumbnail === image.name;
			return /* html */ `
			<div class="docs-editor-image${isThumb ? " is-thumb" : ""}" data-image-name="${escHtml(image.name)}" data-image-url="${escHtml(image.url)}">
				${isThumb ? /* html */ `<span class="docs-editor-thumb-badge"><i class="fa-solid fa-image"></i> サムネイル</span>` : ""}
				<img src="${escHtml(image.url)}" alt="" loading="lazy" decoding="async">
				<div class="docs-editor-image-actions">
					<button type="button" class="btn small" data-docs-insert-image="${escHtml(image.name)}">挿入</button>
					${isThumb
						? /* html */ `<button type="button" class="btn small" data-docs-unthumb="1">解除</button>`
						: /* html */ `<button type="button" class="btn small" data-docs-thumb="${escHtml(image.name)}">サムネイル</button>`}
				</div>
			</div>`;
		}).join("");
		renderThumbState();
	}

	/* ---------- 編集操作 ---------- */

	function markDirty() {
		showState("未保存の変更があります");
		updateCount();
	}

	function insertText(before, after = "", placeholder = "") {
		const area = field("markdown");
		if (!area) return;
		const start = area.selectionStart ?? area.value.length;
		const end = area.selectionEnd ?? start;
		const selected = area.value.slice(start, end) || placeholder;
		area.setRangeText(before + selected + after, start, end, "end");
		area.focus();
		markDirty();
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
				window.location.href = `${base}/account/docs`;
			}, 600);
		} catch (error) {
			showState("");
			showAlert(error.message, "error");
			setBusy(false);
		}
	}

	async function preview() {
		const pane = role("preview");
		const body = role("preview-body");
		if (!pane || !body) return;
		pane.hidden = false;
		role("layout")?.classList.add("has-preview");
		body.innerHTML = /* html */ `<p class="docs-editor-meta"><i class="fa-solid fa-spinner"></i> プレビューを生成中…</p>`;
		try {
			const res = await api({
				id: state.id,
				markdown: field("markdown")?.value ?? "",
			}, { type: "preview" });
			const title = (field("title")?.value ?? "").trim();
			const tags = (field("tags")?.value ?? "").split(/[,、]/).map((tag) => tag.trim()).filter(Boolean);
			body.innerHTML = /* html */ `
				${title !== "" ? `<h1>${escHtml(title)}</h1>` : ""}
				${tags.length > 0
					? `<div class="docs-detail-tags">${tags.map((tag) => `<span class="docs-tag">#${escHtml(tag)}</span>`).join("")}</div>`
					: ""}
				${res.html ?? ""}`;
		} catch (error) {
			body.innerHTML = /* html */ `<p class="alert2 error">${escHtml(error.message)}</p>`;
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
			const res = await fetch(`${base}/api/docs/upload`, {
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
				// 本文のカーソル位置へ Markdown 画像を挿入する
				const markdown = names.map((name) => `![${name}](${name})`).join("\n");
				insertText(markdown + "\n", "");
				showAlert(`${names.length}枚アップロードしました`, "success");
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
			insertText(`![${name}](${name})\n`, "");
			return;
		}
		const md = event.target.closest("[data-docs-md]");
		if (md) {
			insertText(md.dataset.docsMd ?? "", "");
			return;
		}
		const wrap = event.target.closest("[data-docs-wrap]");
		if (wrap) {
			const token = wrap.dataset.docsWrap ?? "";
			insertText(token, token);
			return;
		}
		if (event.target.closest("[data-docs-code]")) {
			const tick = String.fromCharCode(96);
			insertText(tick, tick);
			return;
		}
		if (event.target.closest("[data-docs-link]")) {
			const url = window.prompt("リンク先のURL", "https://");
			if (url) insertText("[", `](${url})`);
			return;
		}
	}

	function bind() {
		act("save")?.addEventListener("click", () => saveDoc(false));
		act("publish")?.addEventListener("click", () => saveDoc(true));
		act("unpublish")?.addEventListener("click", unpublish);
		act("delete")?.addEventListener("click", removeDoc);
		act("preview")?.addEventListener("click", preview);
		field("images")?.addEventListener("change", (event) => upload(event.target.files));
		field("title")?.addEventListener("input", () => {
			markDirty();
			syncChrome();
		});
		field("tags")?.addEventListener("input", () => markDirty());
		field("markdown")?.addEventListener("input", () => markDirty());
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
		updateCount();
		showState(state.id === "" ? "未保存（新規）" : "");
	}

	// Turbo の戻る・進むでキャッシュから復元される場合、data-docs-editor-ready が
	// 残っているとイベントを結び直せない。キャッシュ保存前にフラグを落としておく。
	document.addEventListener("turbo:before-cache", () => {
		document.querySelectorAll("[data-docs-editor]").forEach((el) => {
			delete el.dataset.docsEditorReady;
		});
		document.querySelectorAll(".alert").forEach((el) => el.remove());
	});

	document.addEventListener("turbo:load", init);
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})();
