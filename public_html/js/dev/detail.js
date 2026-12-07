/**
 * 放送局詳細ページ（お気に入りボタン・コメント投稿）
 * - お気に入り: /api/act/favorite に POST。ゲストはログインページへ。
 * - コメント: /api/comment に POST。成功したら再読み込みして SSR の一覧を更新する。
 */
(() => {
	const base = document.querySelector('meta[name="site-base"]')?.content ?? "";

	// ---- Turbo ナビゲーション後の音声・動画の読み直し ----
	// 新しい body の解析中に <audio src> が作られると、document へ挿入される前に
	// 読み込みが始まり「Media load rejected by URL safety check」(error code 4) で
	// 失敗することがある。turbo:load 後に src を付け直して読み込みをやり直す。
	const repairedMedia = new WeakSet();
	function repairMediaElements() {
		document.querySelectorAll("audio[src], video[src]").forEach((media) => {
			if (repairedMedia.has(media)) return;
			const failed = (media.error && media.error.code === 4)
				|| media.networkState === HTMLMediaElement.NETWORK_NO_SOURCE;
			if (!failed) return;
			const src = media.getAttribute("src");
			if (!src) return;
			repairedMedia.add(media);
			media.removeAttribute("src");
			media.load();
			media.setAttribute("src", src);
			media.load();
		});
	}
	document.addEventListener("turbo:load", repairMediaElements);
	if (document.readyState !== "loading") {
		window.setTimeout(repairMediaElements, 0);
	}

	function notify(message, type = "error") {
		if (typeof window.showAlert === "function") {
			window.showAlert(message, type);
			return;
		}
		window.alert(message);
	}

	// ---- 現地調査タブ ----
	const surveyTabs = document.querySelectorAll(".survey-tab");
	if (surveyTabs.length > 0) {
		surveyTabs.forEach((tab) => {
			tab.addEventListener("click", () => {
				document.querySelectorAll(".survey-tab").forEach((item) => item.classList.remove("active"));
				document.querySelectorAll(".survey-content").forEach((content) => content.classList.remove("active"));
				tab.classList.add("active");
				const contentId = "survey-" + (tab.dataset.date ?? "");
				document.getElementById(contentId)?.classList.add("active");
			});
		});
	}

	// ---- お気に入りボタン ----
	const favBtn = document.getElementById("detailFavBtn");
	if (favBtn) {
		const starEl = favBtn.querySelector(".favorite-star");
		const countEl = favBtn.querySelector(".favorite-count");
		let fav = favBtn.dataset.fav === "1";

		const render = (state, count) => {
			fav = !!state;
			favBtn.classList.toggle("is-fav", fav);
			favBtn.setAttribute("aria-pressed", fav ? "true" : "false");
			if (starEl) starEl.textContent = fav ? "★" : "☆";
			if (countEl && count !== null && count !== undefined) countEl.textContent = String(count);
			if (count !== null && count !== undefined) {
				favBtn.setAttribute("aria-label", "お気に入り（" + String(count) + "件）");
			}
		};

		favBtn.addEventListener("click", async () => {
			if (favBtn.dataset.login !== "1") {
				location.href = favBtn.dataset.loginUrl || (base + "/account/login");
				return;
			}

			favBtn.disabled = true;
			favBtn.classList.add("is-loading");
			try {
				const response = await fetch(favBtn.dataset.endpoint || (base + "/api/act/favorite"), {
					method: "POST",
					headers: { "Content-Type": "application/json" },
					credentials: "same-origin",
					body: JSON.stringify({ map_id: favBtn.dataset.mapId, on: !fav }),
				});
				const json = await response.json().catch(() => null);
				if (response.status === 401) {
					notify("ログインと二要素認証が必要です", "error");
					return;
				}
				if (!response.ok || !json?.status) {
					throw new Error("HTTP " + response.status);
				}
				render(!!json.fav, json.count);
				favBtn.classList.remove("bump");
				void favBtn.offsetWidth;
				favBtn.classList.add("bump");
				notify(json.fav ? "お気に入りに追加しました！" : "お気に入りを解除しました", "success");
			} catch (error) {
				console.error(error);
				notify("お気に入りの更新に失敗しました", "error");
			} finally {
				favBtn.disabled = false;
				favBtn.classList.remove("is-loading");
			}
		});
	}

	// ---- コメント投稿 ----
	const form = document.querySelector(".comment-form");
	if (form) {
		form.addEventListener("submit", async (event) => {
			event.preventDefault();
			const nameEl = form.querySelector('[name="comment-name"]');
			const contentEl = form.querySelector('[name="comment-content"]');
			const submit = form.querySelector('button[type="submit"]');
			const name = (nameEl?.value ?? "").trim();
			const content = (contentEl?.value ?? "").trim();
			if (content === "") {
				notify("コメントを入力してください", "error");
				return;
			}

			if (submit) submit.disabled = true;
			try {
				const response = await fetch(form.dataset.endpoint || (base + "/api/comment"), {
					method: "POST",
					headers: { "Content-Type": "application/json" },
					credentials: "same-origin",
					body: JSON.stringify({ map_id: form.dataset.mapId, name, content }),
				});
				const json = await response.json().catch(() => null);
				if (response.status === 401) {
					notify("ログインと二要素認証が必要です", "error");
					return;
				}
				if (!response.ok || !json?.status) {
					throw new Error("HTTP " + response.status);
				}
				form.reset();
				notify("投稿しました", "success");
				setTimeout(() => window.location.reload(), 500);
			} catch (error) {
				console.error(error);
				notify("投稿に失敗しました", "error");
			} finally {
				if (submit) submit.disabled = false;
			}
		});
	}

	// ---- コメント返信・削除 ----
	const commentList = document.querySelector(".comment-list");
	if (commentList) {
		const mapId = document.getElementById("detailFavBtn")?.dataset.mapId
			|| document.querySelector(".comment-form")?.dataset.mapId
			|| "";

		const request = async (method, body) => {
			const response = await fetch(base + "/api/comment", {
				method,
				headers: { "Content-Type": "application/json" },
				credentials: "same-origin",
				body: JSON.stringify(body),
			});
			const json = await response.json().catch(() => null);
			if (response.status === 401) {
				throw new Error("auth");
			}
			if (!response.ok || !json?.status) {
				throw new Error("HTTP " + response.status);
			}
			return json;
		};

		// 返信フォームを対象コメントの直後に開く（V1 js/main.js の comment-reply-form-wrap 相当）
		const openReplyForm = (replyBtn) => {
			document.querySelectorAll(".comment-reply-form-wrap").forEach((el) => el.remove());
			const tile = replyBtn.closest(".tile");
			if (!tile) return;

			const wrap = document.createElement("div");
			wrap.className = "comment-reply-form-wrap";

			const form = document.createElement("div");
			form.className = "comment-reply-form";

			const textarea = document.createElement("textarea");
			textarea.placeholder = "「" + (replyBtn.dataset.replyName ?? "") + "」に返信...";
			textarea.maxLength = 2500;
			textarea.style.minHeight = "70px";

			const actions = document.createElement("div");
			actions.style.cssText = "display:flex;gap:8px;margin-top:6px;";

			const send = document.createElement("button");
			send.type = "button";
			send.className = "btn small blue comment-reply-send";
			send.textContent = "返信する";

			const cancel = document.createElement("button");
			cancel.type = "button";
			cancel.className = "btn small light comment-reply-cancel";
			cancel.textContent = "キャンセル";

			actions.append(send, cancel);
			form.append(textarea, actions);
			wrap.append(form);
			tile.after(wrap);
			textarea.focus();

			cancel.addEventListener("click", () => wrap.remove());
			send.addEventListener("click", async () => {
				const content = textarea.value.trim();
				if (content === "") {
					notify("返信内容を入力してください", "error");
					return;
				}

				send.disabled = true;
				try {
					await request("POST", {
						map_id: mapId,
						parent: replyBtn.dataset.replyTo,
						content,
					});
					notify("返信しました", "success");
					window.setTimeout(() => window.location.reload(), 500);
				} catch (error) {
					console.error(error);
					notify(error.message === "auth" ? "ログインと二要素認証が必要です" : "返信に失敗しました", "error");
				} finally {
					send.disabled = false;
				}
			});
		};

		const removeComment = async (deleteBtn) => {
			const id = deleteBtn.dataset.id ?? "";
			if (id === "") return;

			const confirmed = typeof window.modalConfirm === "function"
				? await window.modalConfirm("削除の確認", "このコメントを削除しますか？")
				: window.confirm("このコメントを削除しますか？");
			if (!confirmed) return;

			deleteBtn.disabled = true;
			try {
				await request("DELETE", { id });
				notify("削除しました", "success");
				window.setTimeout(() => window.location.reload(), 500);
			} catch (error) {
				console.error(error);
				notify(error.message === "auth" ? "ログインと二要素認証が必要です" : "削除に失敗しました", "error");
			} finally {
				deleteBtn.disabled = false;
			}
		};

		commentList.addEventListener("click", (event) => {
			const target = event.target;
			if (!(target instanceof Element)) return;

			const replyBtn = target.closest(".comment-reply-btn");
			if (replyBtn) {
				event.preventDefault();
				openReplyForm(replyBtn);
				return;
			}

			const deleteBtn = target.closest('[data-btn="delete-comment"]');
			if (deleteBtn) {
				event.preventDefault();
				void removeComment(deleteBtn);
			}
		});
	}
})();
