/**
 * ユーザーカード（編集者アバターのポップアップ）
 *
 * - [data-user]（編集者アバター・現地調査のユーザーリンク）を1回クリック → 下にポップアップ
 * - もう1回クリック / 外側クリック / Esc → 閉じる
 * - ダブルクリック → そのユーザーの画面へ
 *
 * データは GET /api/user?id=… から取得（公開設定に従う）
 */
if (typeof window.__highwayradioUserCardLoaded === "undefined") {
	window.__highwayradioUserCardLoaded = true;
	(() => {
	const base = document.querySelector('meta[name="site-base"]')?.content ?? "";

	/** Tabler Icons（インラインSVGスプライト）の <svg> を組み立てる。 */
	function tiIcon(name, className) {
		const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
		if (!safe) return "";
		const extra = className ? " " + String(className).replace(/[^a-z0-9- ]/gi, "") : "";
		return '<svg class="ti ti-' + safe + extra + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
	}

	const cache = new Map();
	let popup = null;
	let currentAvatar = null;
	let openTimer = null;

	function escapeHtml(value) {
		return String(value ?? "").replace(/[&<>"']/g,ch => ({
			"&": "&amp;",
			"<": "&lt;",
			">": "&gt;",
			'"': "&quot;",
			"'": "&#39;",
		})[ch]);
	}

	function closePopup() {
		if(popup) {
			popup.remove();
			popup = null;
		}
		currentAvatar = null;
	}

	/** アバターの下に出す（画面外にはみ出さないよう調整） */
	function position(anchor) {
		if(!popup || !anchor) return;
		const rect = anchor.getBoundingClientRect();
		const width = popup.offsetWidth || 300;
		const height = popup.offsetHeight || 220;
		const margin = 8;
		let left = rect.left + window.scrollX;
		if(left + width > window.scrollX + document.documentElement.clientWidth - margin) {
			left = window.scrollX + document.documentElement.clientWidth - width - margin;
		}
		if(left < window.scrollX + margin) left = window.scrollX + margin;
		let top = rect.bottom + window.scrollY + margin;
		// 下に入りきらなければ上に出す
		if(rect.bottom + margin + height > document.documentElement.clientHeight) {
			const above = rect.top + window.scrollY - height - margin;
			if(above > window.scrollY + margin) top = above;
		}
		popup.style.left = left + "px";
		popup.style.top = top + "px";
	}

	function levelOf(count) {
		if(count <= 0) return 0;
		if(count === 1) return 1;
		if(count <= 3) return 2;
		if(count <= 6) return 3;
		return 4;
	}

	/** 3か月分のGitHub風ミニグラフ */
	function graphHtml(days) {
		if(!days.length) return '<span class="user-card-empty">記録がありません</span>';
		const weeks = [];
		let week = [];
		const firstDay = new Date(days[0].date + "T00:00:00");
		for(let i = 0; i < firstDay.getDay(); i++) week.push(null);
		for(const day of days) {
			week.push(day);
			if(week.length === 7) {
				weeks.push(week);
				week = [];
			}
		}
		if(week.length) weeks.push(week);
		const columns = weeks.map(daysInWeek => '<span class="user-card-week">' + daysInWeek.map(day => {
			if(!day) return '<span class="user-card-cell is-empty"></span>';
			return '<span class="user-card-cell" data-level="' + levelOf(day.count) + '" title="' + escapeHtml(day.date) + ': ' + day.count + '件"></span>';
		}).join("") + '</span>').join("");
		return '<span class="user-card-weeks">' + columns + '</span>';
	}

	function cardHtml(data) {
		// 全部非公開（14）のユーザーは名前・ポイント・ロール・貢献度・リンクを出さない
		if(data.hidden) {
			return [
				'<h3 class="user-card-name">非公開ユーザー</h3>',
				'<p class="user-card-muted">このユーザーはプロフィールを非公開にしています。</p>',
			].join("");
		}
		const name = data.name ?? "非公開ユーザー";
		const meta = [];
		if(data.point !== null && data.point !== undefined) {
			meta.push('<span>' + tiIcon("coins") + ' ' + Number(data.point).toLocaleString("ja-JP") + ' pt</span>');
		}
		if(data.roleLabel) {
			meta.push('<span>' + tiIcon(data.roleIcon ?? "user") + ' ' + escapeHtml(data.roleLabel) + '</span>');
		}
		const total = data.contrib?.total ?? 0;
		const link = data.profileUrl
			? '<hr><a class="user-card-more" href="' + escapeHtml(data.profileUrl) + '">詳細情報を見る ' + tiIcon("arrow-right") + '</a>'
			: "";
		return [
			'<h3 class="user-card-name">' + escapeHtml(name) + '</h3>',
			meta.length ? '<p class="user-card-meta">' + meta.join(" ・ ") + '</p>' : "",
			'<p class="user-card-label">貢献度<span>（3か月: ' + Number(total).toLocaleString("ja-JP") + '件）</span></p>',
			'<div class="user-card-graph">' + graphHtml(data.contrib?.days ?? []) + '</div>',
			link,
		].join("");
	}

	async function openPopup(anchor) {
		closePopup();
		currentAvatar = anchor;
		popup = document.createElement("div");
		popup.className = "user-card-popup";
		popup.setAttribute("role","dialog");
		popup.setAttribute("aria-label","ユーザー情報");
		popup.innerHTML = '<p class="user-card-loading">' + tiIcon("loader") + ' 読み込み中…</p>';
		document.body.appendChild(popup);
		position(anchor);

		const userId = anchor.dataset.user ?? "";
		if(userId === "") {
			popup.innerHTML = '<p class="user-card-error">ユーザー情報を取得できません。</p>';
			return;
		}
		try {
			let data = cache.get(userId);
			if(!data) {
				const response = await fetch(base + "/api/user?id=" + encodeURIComponent(userId),{ credentials: "same-origin" });
				const json = await response.json().catch(() => null);
				if(!json?.status) throw new Error("ユーザー情報を取得できませんでした。");
				data = json.data;
				cache.set(userId,data);
			}
			if(currentAvatar !== anchor || !popup) return;
			popup.innerHTML = cardHtml(data);
			position(anchor);
		} catch(error) {
			if(popup) popup.innerHTML = '<p class="user-card-error">' + escapeHtml(error?.message ?? "読み込みに失敗しました。") + '</p>';
		}
	}

	function toggle(anchor) {
		if(currentAvatar === anchor) {
			closePopup();
			return;
		}
		openPopup(anchor);
	}

	document.addEventListener("click",event => {
		const avatar = event.target.closest("[data-user]");
		if(avatar) {
			event.preventDefault();
			// js/show.js のページ遷移（document のバブリング）に横取りされないようにする
			event.stopPropagation();
			const href = avatar.getAttribute("href");
			// キーボード操作（Enter）はそのままユーザー画面へ
			if(event.detail === 0) {
				if(href) location.href = href;
				return;
			}
			// ダブルクリック → ユーザー画面へ
			if(event.detail >= 2) {
				if(openTimer) {
					clearTimeout(openTimer);
					openTimer = null;
				}
				closePopup();
				if(href) location.href = href;
				return;
			}
			if(openTimer) clearTimeout(openTimer);
			openTimer = setTimeout(() => {
				openTimer = null;
				toggle(avatar);
			},240);
			return;
		}
		if(popup && !popup.contains(event.target)) closePopup();
	},true);

	document.addEventListener("keydown",event => {
		if(event.key === "Escape") closePopup();
	});
	window.addEventListener("resize",() => position(currentAvatar));
	window.addEventListener("scroll",() => position(currentAvatar),true);
	})();
}
