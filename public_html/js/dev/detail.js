/**
 * 放送局詳細ページ（お気に入りボタン・コメント投稿）
 * - お気に入り: /api/act/favorite に POST。ゲストはログインページへ。
 * - コメント: /api/comment に POST。成功したら再読み込みして SSR の一覧を更新する。
 */
(() => {
	const base = document.querySelector('meta[name="site-base"]')?.content ?? "";

	function notify(message, type = "error") {
		if (typeof window.showAlert === "function") {
			window.showAlert(message, type);
			return;
		}
		window.alert(message);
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
})();
