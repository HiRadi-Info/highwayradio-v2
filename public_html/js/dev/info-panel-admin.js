"use strict";

/**
 * 管理パネル「情報板カスタマイズ」の行操作・プレビュー・保存。
 *
 * - サーバーが埋め込んだ JSON（data-info-panel-data）から初期行を組み立てる
 * - 行の追加 / 削除 / 上下移動、色タグのプレビューを行う
 * - 保存は /api/admin/info-panel へ JSON を POST する
 */
(function() {
	const MAX_ENTRIES = 30;

	function siteBase() {
		return document.querySelector('meta[name="site-base"]')?.content ?? "";
	}

	function escapeHtml(value) {
		return String(value ?? "")
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	function alertMessage(message, type) {
		if (typeof window.showAlert === "function") {
			window.showAlert(message, type || "error");
			return;
		}
		window.alert(message);
	}

	/** [color=red]...[/color] をトップページと同じ規則で span にする。 */
	function colorTagHtml(text) {
		return escapeHtml(text).replace(/\[color=(#[0-9a-fA-F]{6}|[a-z]+)\](.*?)\[\/color\]/g, function(_, color, content) {
			if (String(color).toLowerCase() === "orange") {
				return /* html */ '<span style="position:relative;display:inline-block;"><span style="color:red;">' + content + '</span><span style="color:darkgreen;position:absolute;left:0;top:0;mix-blend-mode:screen;">' + content + '</span></span>';
			}
			return /* html */ '<span style="color:' + color + '">' + content + '</span>';
		});
	}

	function initInfoPanelAdmin() {
		const admin = document.querySelector("[data-info-panel-admin]");
		const template = document.querySelector("template[data-info-row-template]");
		if (!admin || !template) {
			return;
		}

		const base = siteBase();
		const iconBase = base + "/data/img/info/";

		let panelData = {};
		const dataElement = admin.querySelector("[data-info-panel-data]");
		if (dataElement) {
			try {
				panelData = JSON.parse(dataElement.textContent || "{}") || {};
			} catch (error) {
				console.error(error);
				panelData = {};
			}
		}

		let fingerprints = {};
		try {
			fingerprints = JSON.parse(admin.dataset.fingerprints || "{}") || {};
		} catch (error) {
			console.error(error);
			fingerprints = {};
		}

		function syncPreview(input, row) {
			const isDesc1 = input.matches("[data-info-desc1]");
			const preview = row.querySelector(isDesc1 ? "[data-info-preview1]" : "[data-info-preview2]");
			if (!preview) {
				return;
			}
			const value = input.value.trim();
			preview.innerHTML = value === ""
				? '<span style="opacity:.55">（プレビュー）</span>'
				: colorTagHtml(value);
			const center = isDesc1
				? row.querySelector("[data-info-center1]")?.checked
				: row.querySelector("[data-info-center2]")?.checked;
			preview.style.textAlign = center ? "center" : "left";
		}

		function syncIconPreview(row) {
			const select = row.querySelector("[data-info-icon]");
			const preview = row.querySelector("[data-info-icon-preview]");
			if (!select || !preview) {
				return;
			}
			const icon = String(select.value ?? "").trim();
			if (icon === "") {
				preview.removeAttribute("src");
				preview.style.display = "none";
				return;
			}
			preview.src = iconBase + encodeURIComponent(icon) + ".svg";
			preview.style.display = "block";
		}

		function reindex(panel) {
			if (!panel) {
				return;
			}
			const rows = Array.from(panel.querySelectorAll("[data-info-row]"));
			rows.forEach(function(row, index) {
				const number = row.querySelector("[data-info-row-number]");
				if (number) {
					number.textContent = String(index + 1);
				}
				const up = row.querySelector("[data-info-up]");
				const down = row.querySelector("[data-info-down]");
				if (up) {
					up.disabled = index === 0;
				}
				if (down) {
					down.disabled = index === rows.length - 1;
				}
			});
			const add = panel.querySelector("[data-info-add]");
			if (add) {
				add.disabled = rows.length >= MAX_ENTRIES;
			}
			const empty = panel.querySelector("[data-info-empty]");
			if (empty) {
				empty.hidden = rows.length > 0;
			}
		}

		function wireRow(row) {
			row.querySelectorAll("[data-info-desc1],[data-info-desc2]").forEach(function(input) {
				syncPreview(input, row);
			});
			syncIconPreview(row);
		}

		function addRow(panel, entry) {
			const rows = panel.querySelector("[data-info-rows]");
			if (!rows) {
				return null;
			}
			const row = template.content.firstElementChild.cloneNode(true);
			const data = entry && typeof entry === "object" ? entry : {};

			const desc1 = row.querySelector("[data-info-desc1]");
			const desc2 = row.querySelector("[data-info-desc2]");
			if (desc1) {
				desc1.value = String(data.desc1 ?? "");
			}
			if (desc2) {
				desc2.value = String(data.desc2 ?? "");
			}

			const iconSelect = row.querySelector("[data-info-icon]");
			const iconValue = String(data.icon ?? "").trim();
			if (iconSelect && iconValue !== "" && !Array.from(iconSelect.options).some(function(option) { return option.value === iconValue; })) {
				const option = document.createElement("option");
				option.value = iconValue;
				option.textContent = iconValue;
				iconSelect.appendChild(option);
			}
			if (iconSelect) {
				iconSelect.value = iconValue;
			}

			const foreground = row.querySelector("[data-info-foreground]");
			if (foreground) {
				foreground.value = String(data.foreground ?? "");
			}
			const center1 = row.querySelector("[data-info-center1]");
			const center2 = row.querySelector("[data-info-center2]");
			if (center1) {
				center1.checked = !!data.center1;
			}
			if (center2) {
				center2.checked = !!data.center2;
			}

			rows.appendChild(row);
			wireRow(row);
			reindex(panel);
			return row;
		}

		// 既存エントリを描画
		document.querySelectorAll("[data-info-panel]").forEach(function(panel) {
			const key = String(panel.dataset.infoPanel ?? "");
			const entries = Array.isArray(panelData[key]) ? panelData[key] : [];
			entries.forEach(function(entry) {
				addRow(panel, entry);
			});
			reindex(panel);
		});

		admin.addEventListener("input", function(event) {
			const input = event.target;
			if (!(input instanceof HTMLElement)) {
				return;
			}
			if (input.matches("[data-info-desc1],[data-info-desc2]")) {
				const row = input.closest("[data-info-row]");
				if (row) {
					syncPreview(input, row);
				}
			}
		});

		admin.addEventListener("change", function(event) {
			const target = event.target;
			if (!(target instanceof HTMLElement)) {
				return;
			}
			if (target.matches("[data-info-icon]")) {
				const row = target.closest("[data-info-row]");
				if (row) {
					syncIconPreview(row);
				}
				return;
			}
			if (target.matches("[data-info-center1],[data-info-center2]")) {
				const row = target.closest("[data-info-row]");
				if (!row) {
					return;
				}
				const desc = row.querySelector(target.matches("[data-info-center1]") ? "[data-info-desc1]" : "[data-info-desc2]");
				if (desc) {
					syncPreview(desc, row);
				}
			}
		});

		admin.addEventListener("click", function(event) {
			const target = event.target;
			if (!(target instanceof Element)) {
				return;
			}

			const add = target.closest("[data-info-add]");
			if (add) {
				const panel = add.closest("[data-info-panel]");
				const row = panel ? addRow(panel, {}) : null;
				row?.querySelector("[data-info-desc1]")?.focus();
				return;
			}

			const remove = target.closest("[data-info-remove]");
			if (remove) {
				const row = remove.closest("[data-info-row]");
				const panel = row?.closest("[data-info-panel]");
				if (row && panel) {
					row.remove();
					reindex(panel);
				}
				return;
			}

			const up = target.closest("[data-info-up]");
			if (up) {
				const row = up.closest("[data-info-row]");
				const previous = row?.previousElementSibling;
				if (row && previous) {
					row.parentElement.insertBefore(row, previous);
					reindex(row.closest("[data-info-panel]"));
				}
				return;
			}

			const down = target.closest("[data-info-down]");
			if (down) {
				const row = down.closest("[data-info-row]");
				const next = row?.nextElementSibling;
				if (row && next) {
					row.parentElement.insertBefore(next, row);
					reindex(row.closest("[data-info-panel]"));
				}
			}
		});

		function collectPayload() {
			const payload = { panels: {}, titles: {}, fingerprints: fingerprints };
			document.querySelectorAll("[data-info-panel]").forEach(function(panel) {
				const key = String(panel.dataset.infoPanel ?? "");
				const title = panel.querySelector("[data-info-title]");
				payload.titles[key] = String(title?.value ?? "").trim();

				const rows = [];
				panel.querySelectorAll("[data-info-row]").forEach(function(row) {
					const value = function(selector) {
						return String(row.querySelector(selector)?.value ?? "").trim();
					};
					rows.push({
						desc1: value("[data-info-desc1]"),
						desc2: value("[data-info-desc2]"),
						icon: value("[data-info-icon]"),
						foreground: value("[data-info-foreground]"),
						center1: !!row.querySelector("[data-info-center1]")?.checked,
						center2: !!row.querySelector("[data-info-center2]")?.checked
					});
				});
				payload.panels[key] = rows.filter(function(row) {
					return row.desc1 !== "" || row.desc2 !== "";
				});
			});
			return payload;
		}

		admin.addEventListener("submit", async function(event) {
			event.preventDefault();

			const buttons = Array.from(admin.querySelectorAll("[data-info-save]"));
			const labels = buttons.map(function(button) { return button.innerHTML; });
			buttons.forEach(function(button) {
				button.disabled = true;
				button.textContent = "保存中...";
			});

			try {
				const response = await fetch(admin.dataset.saveUrl || (base + "/api/admin/info-panel"), {
					method: "POST",
					headers: { "Content-Type": "application/json" },
					body: JSON.stringify(collectPayload())
				});
				const json = await response.json().catch(function() { return {}; });
				if (response.ok && json.status) {
					const pageUrl = admin.dataset.pageUrl || (base + "/account/admin/info-panel");
					window.location.assign(pageUrl + "?saved=1");
					return;
				}
				alertMessage(json.error || "情報板の保存に失敗しました。", "error");
			} catch (error) {
				console.error(error);
				alertMessage("情報板の保存に失敗しました。", "error");
			} finally {
				buttons.forEach(function(button, index) {
					button.disabled = false;
					button.innerHTML = labels[index];
				});
			}
		});
	}

	function boot() {
		const body = document.body;
		if (!body || window.__hwrInfoPanelAdminBody === body) {
			return;
		}
		window.__hwrInfoPanelAdminBody = body;
		try {
			initInfoPanelAdmin();
		} catch (error) {
			console.error(error);
		}
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", boot);
	} else {
		boot();
	}
	document.addEventListener("turbo:load", boot);
})();
