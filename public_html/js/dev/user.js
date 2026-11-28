/**
 * ユーザープロフィールページ（/user/{user_id}）
 *
 * - タブ「現地調査 / 予備調査」の切り替え（予備調査は初回表示時に API から遅延取得）
 * - 並び替えセレクト変更時に GET /api/user/activity で一覧だけ差し替え（ページ遷移しない）
 * - フォロー / フォロー解除（POST /api/user/follow）
 * - フォロワー / フォロー一覧モーダル（GET /api/user/follows）
 * - 貢献度モーダル（#user-contribution-source の内容を modalControl で表示）
 * - 報告モーダル（POST /api/report/user）
 *
 * 読み込みは layout/app.php が /user/* のときだけ行う。
 * Turbo 対応: 初回 DOMContentLoaded と turbo:load の両方で初期化する（user-card.js / act.js と同じ流儀）。
 * 二重初期化は「初期化済みページ要素の WeakSet」で防ぐ（DOM クローンの復元でも再初期化できる）。
 * 動的 HTML はサーバーが返した信頼済み HTML だけを innerHTML に挿入し、ユーザー入力は必ず escHtml する。
 */
if (typeof window.__highwayradioUserPageLoaded === "undefined") {
	window.__highwayradioUserPageLoaded = true;
	(() => {
		const base = document.querySelector('meta[name="site-base"]')?.content ?? "";
		/** 初期化済みの .user-page 要素（Turbo のスナップショット復元で DOM が差し替わっても再初期化する） */
		const initializedPages = new WeakSet();

		/** Tabler Icons（インライン SVG スプライト）の <svg> を組み立てる。 */
		function tiIcon(name) {
			const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
			if (!safe) return "";
			return '<svg class="ti ti-' + safe + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
		}

		/** XSS 対策: ユーザー入力由来の文字列を innerHTML に挿入する前にエスケープする。 */
		function escHtml(value) {
			return String(value ?? "").replace(/[&<>"']/g,(ch) => ({
				"&": "&amp;",
				"<": "&lt;",
				">": "&gt;",
				'"': "&quot;",
				"'": "&#39;",
			})[ch]);
		}

		/** window.showAlert が無い環境でも落ちないようにする。 */
		function alertUser(message, type = "error") {
			if (typeof window.showAlert === "function") {
				window.showAlert(message, type);
			}
		}

		function loginLinkHtml() {
			return '<a href="' + escHtml(base + "/account/login") + '">ログイン</a>';
		}

		function selectOf(panel) {
			return panel ? panel.querySelector("[data-user-sort]") : null;
		}

		function activityOf(panel) {
			return panel ? panel.querySelector("[data-user-activity]") : null;
		}

		function updateCount(root, attribute, value) {
			if (typeof value !== "number") return;
			const element = root.querySelector("[" + attribute + "]");
			if (element) element.textContent = String(value);
		}

		/**
		 * アクティビティ一覧を API から取得して差し替える。
		 * 失敗時は既存の表示を保持し（初回遅延読み込み時のみエラー表示）、showAlert で通知する。
		 */
		async function loadActivity(container, select) {
			if (!container || container.dataset.loading === "1") return;
			const apiUrl = container.dataset.apiUrl || select?.dataset.apiUrl || (base + "/api/user/activity");
			const userId = container.dataset.userId || select?.dataset.userId || "";
			const type = container.dataset.type || select?.dataset.type || "survey";
			const [sort, order] = String(select?.value ?? "").split(":");
			const params = new URLSearchParams({ user_id: userId, type });
			if (sort) params.set("sort", sort);
			if (order) params.set("order", order);

			const firstLoad = container.dataset.lazy === "1" || container.dataset.loaded !== "1";
			const panel = container.closest("[data-user-panel]");
			const selects = panel ? panel.querySelectorAll("[data-user-sort]") : [];
			selects.forEach((element) => {
				element.disabled = true;
			});
			container.dataset.loading = "1";
			if (firstLoad) {
				container.innerHTML = /* html */ `<div class="alert2 info">${tiIcon("loader")} 読み込んでいます...</div>`;
			}

			try {
				const response = await fetch(apiUrl + "?" + params.toString(), {
					headers: {
						"Accept": "application/json"
					},
					credentials: "same-origin"
				});
				const json = await response.json().catch(() => null);
				if (!json || json.status !== true || !json.data || typeof json.data.html !== "string") {
					throw new Error("アクティビティの取得に失敗しました。");
				}
				// サーバーが生成した信頼済み HTML
				container.innerHTML = json.data.html;
				container.dataset.loaded = "1";
				delete container.dataset.lazy;
			} catch (error) {
				console.error(error);
				if (firstLoad) {
					container.innerHTML = /* html */ `<div class="alert2 error">${tiIcon("alert-triangle")} アクティビティの取得に失敗しました。時間をおいて再度お試しください。</div>`;
				}
				alertUser("アクティビティの取得に失敗しました。時間をおいて再度お試しください。");
			} finally {
				delete container.dataset.loading;
				selects.forEach((element) => {
					element.disabled = false;
				});
			}
		}

		/** タブ切り替え（予備調査パネルの初回表示で遅延取得する） */
		function initTabs(page) {
			const tabs = Array.from(page.querySelectorAll("[data-user-tab]"));
			if (!tabs.length) return;
			const panels = Array.from(page.querySelectorAll("[data-user-panel]"));
			tabs.forEach((tab) => {
				tab.addEventListener("click", () => {
					const type = tab.dataset.userTab ?? "";
					tabs.forEach((element) => {
						const active = element === tab;
						element.classList.toggle("is-active", active);
						element.setAttribute("aria-selected", active ? "true" : "false");
					});
					panels.forEach((panel) => {
						const active = panel.dataset.userPanel === type;
						if (active) {
							panel.removeAttribute("hidden");
						} else {
							panel.setAttribute("hidden", "");
						}
					});
					if (type !== "check") return;
					const checkPanel = page.querySelector('[data-user-panel="check"]');
					const activity = activityOf(checkPanel);
					if (activity && activity.dataset.lazy === "1") {
						loadActivity(activity, selectOf(checkPanel));
					}
				});
			});
		}

		/** 並び替えセレクト（変更時に API で一覧を差し替える） */
		function initSort(page) {
			page.querySelectorAll("[data-user-sort]").forEach((select) => {
				select.addEventListener("change", () => {
					const activity = activityOf(select.closest("[data-user-panel]"));
					if (!activity) return;
					loadActivity(activity, select);
				});
			});
		}

		/** フォロー / フォロー解除 */
		function followErrorMessage(status, code) {
			if (status === 400 && code === 3) return "自分自身はフォローできません。";
			if (status === 404 || code === 2) return "このユーザーはフォローできません。";
			return "フォローに失敗しました。時間をおいて再度お試しください。";
		}

		function initFollow(page) {
			page.querySelectorAll("[data-follow-user]").forEach((button) => {
				button.addEventListener("click", async () => {
					if (button.dataset.busy === "1") return;
					const apiUrl = button.dataset.apiUrl || (base + "/api/user/follow");
					const following = button.dataset.following === "1";
					button.dataset.busy = "1";
					button.disabled = true;
					try {
						const response = await fetch(apiUrl, {
							method: "POST",
							headers: {
								"Content-Type": "application/json",
								"Accept": "application/json"
							},
							credentials: "same-origin",
							body: JSON.stringify({
								target: button.dataset.followUser ?? "",
								action: following ? "unfollow" : "follow"
							})
						});
						const json = await response.json().catch(() => null);
						if (response.status === 401) {
							alertUser("フォローするにはログインが必要です。" + loginLinkHtml() + "してください。");
							return;
						}
						if (!json || json.status !== true) {
							alertUser(followErrorMessage(response.status, json?.code));
							return;
						}
						const nextFollowing = Boolean(json.following);
						button.dataset.following = nextFollowing ? "1" : "0";
						button.setAttribute("aria-pressed", nextFollowing ? "true" : "false");
						const label = button.querySelector(".user-follow-label");
						if (label) label.textContent = nextFollowing ? "フォロー中" : "フォロー";
						updateCount(page, "data-followers-count", json.followers);
						updateCount(page, "data-following-count", json.following);
						alertUser(nextFollowing ? "フォローしました。" : "フォローを解除しました。", "success");
					} catch (error) {
						console.error(error);
						alertUser("通信エラーが発生しました。");
					} finally {
						delete button.dataset.busy;
						button.disabled = false;
					}
				});
			});
		}

		/** フォロー一覧モーダルのエラー文言（400 code 1 / 404 code 2 / 403 code 3・4）。 */
		function followListErrorMessage(status, code) {
			if (code === 3) return "このユーザーは非公開です。";
			if (code === 4) return "このユーザーはフォロー・フォロワーを非公開にしています。";
			if (code === 2 || status === 404) return "ユーザーが見つかりません。";
			if (code === 1 || status === 400) return "ユーザーIDまたは種別が不正です。";
			return "一覧の取得に失敗しました。時間をおいて再度お試しください。";
		}

		/** フォロー一覧1件分の HTML（hidden ユーザーはリンクなしの「非公開ユーザー」）。 */
		function followListItemHtml(user) {
			const hidden = user?.hidden === true;
			const userId = String(user?.user_id ?? "");
			const name = hidden ? "非公開ユーザー" : String(user?.name ?? "") || (userId !== "" ? userId : "不明なユーザー");
			const avatarUrl = String(user?.avatar_url ?? "");
			const profileUrl = String(user?.profile_url ?? "");
			const avatar = avatarUrl !== ""
				? '<img class="follow-list-avatar" src="' + escHtml(avatarUrl) + '" alt="" loading="lazy">'
				: '<span class="follow-list-avatar follow-list-avatar-empty">' + tiIcon("user") + '</span>';
			const nameHtml = '<span class="follow-list-name">' + escHtml(name) + '</span>';
			const idHtml = !hidden && userId !== "" ? '<span class="follow-list-id">@' + escHtml(userId) + '</span>' : "";
			const body = avatar + '<span class="follow-list-main">' + nameHtml + idHtml + '</span>';
			if (!hidden && profileUrl !== "") {
				return '<a class="follow-list-item" href="' + escHtml(profileUrl) + '">' + body + '</a>';
			}
			return '<div class="follow-list-item">' + body + '</div>';
		}

		/** フォロワー / フォロー一覧をグローバルモーダルに表示する。 */
		async function openFollowList(button) {
			if (typeof window.modalControl !== "function") return;
			const type = button.dataset.followList === "following" ? "following" : "followers";
			const title = type === "followers" ? "フォロワー" : "フォロー";
			const apiUrl = button.dataset.apiUrl || (base + "/api/user/follows");
			const userId = button.dataset.userId || "";
			const params = new URLSearchParams({ user_id: userId, type });

			window.modalControl(true, title, /* html */ `<div class="follow-list" data-follow-list-body><p class="follow-list-loading">${tiIcon("loader")} 読み込んでいます...</p></div>`, true);
			const toggle = document.querySelector("#modal-terms, .modal-toggle");

			let bodyHtml;
			try {
				const response = await fetch(apiUrl + "?" + params.toString(), {
					headers: {
						"Accept": "application/json"
					},
					credentials: "same-origin",
					cache: "no-store"
				});
				const json = await response.json().catch(() => null);
				// ユーザーが読み込み中に閉じた場合は何もしない
				if (toggle && toggle.checked !== true) return;

				if (response.ok && json && json.status === true && json.data) {
					const users = Array.isArray(json.data.users) ? json.data.users : [];
					const total = Number(json.data.total ?? users.length) || 0;
					if (users.length === 0) {
						bodyHtml = /* html */ `<div class="follow-list" data-follow-list-body>
							<div class="alert2 info">${tiIcon("info-circle")} ${type === "followers" ? "フォロワーはまだいません。" : "フォローしているユーザーはまだいません。"}</div>
						</div>`;
					} else {
						bodyHtml = /* html */ `<div class="follow-list" data-follow-list-body>
							<p class="follow-list-summary">合計 <strong>${escHtml(String(total))}</strong> 人</p>
							${users.map(followListItemHtml).join("")}
						</div>`;
					}
				} else {
					bodyHtml = /* html */ `<div class="follow-list" data-follow-list-body>
						<div class="alert2 error">${tiIcon("alert-triangle")} ${escHtml(followListErrorMessage(response.status, Number(json?.code ?? 0)))}</div>
					</div>`;
				}
			} catch (error) {
				console.error(error);
				if (toggle && toggle.checked !== true) return;
				bodyHtml = /* html */ `<div class="follow-list" data-follow-list-body>
					<div class="alert2 error">${tiIcon("alert-triangle")} 通信エラーが発生しました。時間をおいて再度お試しください。</div>
				</div>`;
			}
			window.modalControl(true, title, bodyHtml, false);
		}

		/** フォロワー数 / フォロー数のボタン（クリックで一覧モーダル） */
		function initFollowList(page) {
			page.querySelectorAll("[data-follow-list]").forEach((button) => {
				button.addEventListener("click", () => {
					openFollowList(button).catch((error) => console.error(error));
				});
			});
		}

		/** 貢献度モーダル（隠しソースの innerHTML を表示） */
		function initContribution(page) {
			const openButton = page.querySelector("[data-contribution-open]");
			const source = document.getElementById("user-contribution-source");
			if (!openButton || !source) return;
			openButton.addEventListener("click", () => {
				if (typeof window.modalControl !== "function") return;
				window.modalControl(true, "貢献度", source.innerHTML);
			});
		}

		/** 報告モーダル */
		function reportErrorMessage(status, code) {
			switch (code) {
				case 1: return "報告対象または詳細が入力されていません。";
				case 2: return "詳細は1000文字以内で入力してください。";
				case 3: return "報告対象のユーザーが見つかりません。";
				case 4: return "自分自身を報告することはできません。";
				case 99: return "報告の保存に失敗しました。管理者にお問い合わせください。";
			}
			if (status === 404) return "報告対象のユーザーが見つかりません。";
			return "報告に失敗しました。時間をおいて再度お試しください。";
		}

		function initReport(page) {
			const reportButton = page.querySelector("[data-report-user]");
			if (!reportButton) return;
			reportButton.addEventListener("click", () => {
				if (typeof window.modalControl !== "function") return;
				const target = reportButton.dataset.reportUser ?? "";
				const targetName = reportButton.dataset.reportName ?? "";
				window.modalControl(true, "ユーザーを報告", /* html */ `
					<div class="user-report-form">
						<p class="user-report-lead">「<strong>${escHtml(targetName || target)}</strong>」を管理者に報告します。</p>
						<div class="input-group">
							<label for="user-report-reason">理由</label>
							<select class="input" id="user-report-reason">
								<option value="spam">スパム</option>
								<option value="abuse">迷惑行為</option>
								<option value="impersonation">なりすまし</option>
								<option value="illegal">違法行為</option>
								<option value="other">その他</option>
							</select>
						</div>
						<div class="input-group">
							<label for="user-report-detail">詳細</label>
							<textarea class="input" id="user-report-detail" maxlength="1000" rows="5" required placeholder="報告内容を入力してください（1000文字以内）"></textarea>
						</div>
						<div class="user-report-actions">
							<button type="button" class="btn red" id="user-report-submit">${tiIcon("flag")} 報告する</button>
							<button type="button" class="btn light" onclick="modalControl(false)">キャンセル</button>
						</div>
					</div>
				`);
				const submitButton = document.getElementById("user-report-submit");
				if (!submitButton) return;
				submitButton.addEventListener("click", async () => {
					const reason = document.getElementById("user-report-reason")?.value || "other";
					const detailElement = document.getElementById("user-report-detail");
					const detail = String(detailElement?.value ?? "").trim();
					if (detail === "") {
						alertUser("報告の詳細を入力してください。");
						return;
					}
					if (detail.length > 1000) {
						alertUser("詳細は1000文字以内で入力してください。");
						return;
					}
					const apiUrl = reportButton.dataset.apiUrl || (base + "/api/report/user");
					submitButton.disabled = true;
					try {
						const response = await fetch(apiUrl, {
							method: "POST",
							headers: {
								"Content-Type": "application/json",
								"Accept": "application/json"
							},
							credentials: "same-origin",
							body: JSON.stringify({ target, reason, detail })
						});
						const json = await response.json().catch(() => null);
						if (response.status === 401) {
							window.modalControl(false);
							alertUser("報告するにはログインが必要です。" + loginLinkHtml() + "してください。");
							return;
						}
						if (response.status === 429) {
							alertUser("報告回数が多すぎます。しばらく時間をおいてから再度お試しください。");
							return;
						}
						if (!json || json.status !== true) {
							alertUser(reportErrorMessage(response.status, json?.code));
							return;
						}
						window.modalControl(false);
						alertUser("報告しました。", "success");
					} catch (error) {
						console.error(error);
						alertUser("通信エラーが発生しました。");
					} finally {
						submitButton.disabled = false;
					}
				});
			});
		}

		/** ページ初期化（.user-page があるページだけで動く） */
		function init() {
			const page = document.querySelector(".user-page");
			if (!page || initializedPages.has(page)) return;
			initializedPages.add(page);
			try {
				initTabs(page);
				initSort(page);
				initFollow(page);
				initFollowList(page);
				initContribution(page);
				initReport(page);
			} catch (error) {
				console.error(error);
			}
		}

		if (document.readyState === "loading") {
			document.addEventListener("DOMContentLoaded", init);
		} else {
			init();
		}
		document.addEventListener("turbo:load", init);
	})();
}
