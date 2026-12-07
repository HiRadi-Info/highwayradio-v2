/** パスキー(WebAuthn)は RP ID がドメイン名である必要があり、IPアドレスでは利用できない。 */
function passkeyHostAllowed() {
	const host = window.location.hostname;
	if (host === "localhost" || host === "[::1]" || host === "::1") return true;
	const ipv4 = /^(?:\d{1,3}\.){3}\d{1,3}$/;
	if (ipv4.test(host) || host.startsWith("[")) return false;
	return true;
}
/** Tabler Icons（インラインSVGスプライト）の <svg> を組み立てる。 */
function tiIcon(name, className) {
	const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
	if (!safe) return "";
	const extra = className ? " " + String(className).replace(/[^a-z0-9- ]/gi, "") : "";
	return '<svg class="ti ti-' + safe + extra + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
}


async function initActPage() {
	const base = document.querySelector(`meta[name="site-base"]`)?.content ?? "";

	// XSS対策: ユーザー入力由来の文字列を innerHTML に挿入する前にエスケープ
	function escHtml(s) {
		return String(s ?? "").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;");
	}

	// ---------- プロフィール編集: リンク（最大5件） ----------
	const PROFILE_LINK_MAX = 5;
	const profileLinkRows = document.querySelector("[data-profile-link-rows]");
	const profileLinkAdd = document.querySelector("[data-link-add]");
	const profileLinkLimit = document.querySelector("[data-link-limit]");

	/** リンク入力行（ユーザー入力は入れないので静的な HTML） */
	function profileLinkRowHtml() {
		return /* html */ `
			<div class="profile-link-row">
				<input type="text" class="input" data-link-name maxlength="50" placeholder="表示名（例: X）" autocomplete="off">
				<input type="text" class="input" data-link-url maxlength="2048" placeholder="https://..." autocomplete="off">
				<span class="profile-link-verified" data-link-verified title="本人確認済み（rel=&quot;me&quot;）" aria-label="本人確認済み" hidden>${tiIcon("circle-check")}</span>
				<button type="button" class="btn outline red icon-only" data-link-remove title="削除" aria-label="削除">${tiIcon("trash")}</button>
			</div>
		`;
	}

	/** リンク行の本人確認バッジ（rel="me"）を切り替える */
	function setProfileLinkVerified(row, verified) {
		const badge = row?.querySelector("[data-link-verified]");
		if (badge) badge.hidden = !verified;
	}

	/** 行数に応じて「追加」ボタンの disabled と注記を切り替える */
	function syncProfileLinkRows() {
		if (!profileLinkRows) return;
		const count = profileLinkRows.querySelectorAll(".profile-link-row").length;
		const full = count >= PROFILE_LINK_MAX;
		if (profileLinkAdd) profileLinkAdd.disabled = full;
		if (profileLinkLimit) {
			profileLinkLimit.textContent = full
				? "最大5件まで登録できます。（これ以上追加できません）"
				: "最大5件まで登録できます。";
		}
	}

	/** 送信用の links 配列（name と url が両方入っている行のみ） */
	function collectProfileLinks() {
		if (!profileLinkRows) return [];
		const links = [];
		profileLinkRows.querySelectorAll(".profile-link-row").forEach((row) => {
			const name = row.querySelector("[data-link-name]")?.value.trim() ?? "";
			const url = row.querySelector("[data-link-url]")?.value.trim() ?? "";
			if (name === "" || url === "") return;
			if (links.length >= PROFILE_LINK_MAX) return;
			links.push({ name,url });
		});
		return links;
	}

	if (profileLinkRows) {
		profileLinkRows.addEventListener("click",(event) => {
			const removeButton = event.target.closest("[data-link-remove]");
			if (!removeButton) return;
			removeButton.closest(".profile-link-row")?.remove();
			syncProfileLinkRows();
		});
		profileLinkAdd?.addEventListener("click",() => {
			if (profileLinkRows.querySelectorAll(".profile-link-row").length >= PROFILE_LINK_MAX) return;
			profileLinkRows.insertAdjacentHTML("beforeend", profileLinkRowHtml());
			syncProfileLinkRows();
			profileLinkRows.lastElementChild?.querySelector("[data-link-name]")?.focus();
		});
		syncProfileLinkRows();
	}

	// 詳細ページURL（/detail/<道路コード>-<局名>）。道路コードが無い局は UUID にフォールバックする
	function detailPath(station) {
		const roadCode = String(station?.road_code ?? "").trim();
		return roadCode !== ""
			? `${base}/detail/${encodeURIComponent(roadCode)}-${encodeURIComponent(station?.name ?? "")}`
			: `${base}/detail/${encodeURIComponent(station?.id ?? "")}`;
	}

	document.querySelector(".act-edit-form")?.addEventListener("submit",async(e) => {
		e.preventDefault();
		if(!e.target.reportValidity()) return;

		const target = e.target;
		const name = target.name.value;
		const email = target.email.value;
		const desc = target.desc.value;
		const location = target.location?.value ?? "";
		const pass0 = target.pass0.value ?? "";
		const pass1 = target.pass1.value ?? "";
		const pass2 = target.pass2.value ?? "";
		const links = collectProfileLinks();
		const turnstile = document.querySelector(`[name="cf-turnstile-response"]`)?.value || "";
		// 送信ボタンは data-edit-submit で特定する（リンク行の削除ボタンを書き換えない）
		const btn = target.querySelector("[data-edit-submit]") || target.querySelector(`button[type="submit"]`);
		if (btn) {
			btn.textContent = "変更中...";
			btn.disabled = true;
		}

		try {
			const res = await fetch(`${base}/api/act/edit`,{
				method: "POST",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({
					name,
					email,
					desc,
					location,
					pass0,
					pass1,
					pass2,
					links,
					"cf-turnstile-response": turnstile
				})
			});
			const data = await res.json();
			const errorMessages = {
				1: "ユーザー名またはメールアドレスが入力されていません",
				2: "ユーザー名は30文字以内で入力してください。",
				3: "メールアドレスは60文字以内で入力してください。",
				4: "正しいメールアドレスを入力してください。",
				5: "新しいパスワードと確認用パスワードが一致していません。",
				6: "現在のパスワードが違います。",
				7: `認証に失敗しました。エラー: ${data.error || "[通信エラー]"}`,
				8: "ロケーションは50文字以内で入力してください。",
				9: "このメールアドレスは既に別のアカウントで使用されています。",
				10: "リンクは最大5件までです。",
				11: "リンクのURLが正しく入力されていません。",
				99: "変更に失敗しました。管理者にお問い合わせください。"
			};

			if(!data.status) {
				const message = errorMessages[data.code] || "エラーが発生しました。時間をおいて再度お試しください。";
				showAlert(message,"error");
			} else {
				showAlert("変更しました。","success");
				// 保存時にサーバーが rel="me" の本人確認を行った結果を反映する
				if (Array.isArray(data.links) && profileLinkRows) {
					let linkIndex = 0;
					profileLinkRows.querySelectorAll(".profile-link-row").forEach((row) => {
						const linkName = row.querySelector("[data-link-name]")?.value.trim() ?? "";
						const linkUrl = row.querySelector("[data-link-url]")?.value.trim() ?? "";
						if (linkName === "" || linkUrl === "") return;
						setProfileLinkVerified(row, Boolean(data.links[linkIndex]?.verified));
						linkIndex += 1;
					});
				}
			}
		} catch(e) {
			showAlert("通信エラーが発生しました。");
			console.error(e);
		} finally {
			if (btn) {
				btn.innerHTML = `${tiIcon("pencil")} 変更`;
				btn.disabled = false;
			}
			if(window.turnstile) {
				window.turnstile.reset();
			}
		}
	});

	const passkeyList = document.querySelector(".passkey-list");
	if(passkeyList) {
		(async() => {
			await getAuthnList();

			document.querySelectorAll(`[data-btn="authn-remove"]`).forEach((btn) => {
				btn.addEventListener("click",async(e) => {
					e.preventDefault();
					const name = btn.closest(".notice-item").querySelector("strong").textContent;
					const nameEsc = escHtml(name);
					const id = btn.dataset.id;
					if(btn.disabled) return;
					
					modalControl(true,"パスキーの削除",/* html */`
						<p style="text-align:center;">「${nameEsc}」を本当に削除しますか？</p>
						<div style="display: flex; gap: 8px; justify-content: center;">
							<button class="btn red" id="modal-confirm-delete">
								${tiIcon("trash")} 削除
							</button>
							<button class="btn light" onclick="modalControl(false)">
								キャンセル
							</button>
						</div>
					`);
					
					document.getElementById("modal-confirm-delete")?.addEventListener("click",async() => {
						modalControl(false);
						btn.disabled = true;
						
						try {
							const res = await fetch(`${base}/api/act/authn?type=remove`,{
								method: "POST",
								headers: { "Content-Type": "application/json" },
								body: JSON.stringify({ id })
							});
							const json = await res.json();
							if(json.status) {
								btn.closest(".notice-item")?.remove();
								showAlert(`「${nameEsc}」を削除しました。`,"success");
								if(document.querySelectorAll(".notice-item").length === 0) {
									passkeyList.innerHTML = /* html */ `<div class="alert2 warning">登録されたパスキーはありません。</div>`;
								}
							} else {
								showAlert("削除に失敗しました。");
							}
						} catch(e) {
							console.error(e);
						} finally {
							btn.disabled = false;
						}
					});
				});
			});

			document.querySelectorAll(`[data-btn="authn-edit"]`).forEach((btn) => {
				btn.addEventListener("click",async(e) => {
					e.preventDefault();
					const name = btn.closest(".notice-item").querySelector("strong").textContent;
					const nameEsc = escHtml(name);
					const id = btn.dataset.id;
					if(btn.disabled) return;
					
					modalControl(true,"パスキーの名前変更",/* html */ `
						<div class="input-group">
							<label for="passkey-new-name">新しい名前</label>
							<input type="text" class="input" id="passkey-new-name" value="${nameEsc}" placeholder="例: Windows Hello" required>
						</div>
						<div style="display: flex; gap: 8px; justify-content: center;">
							<button class="btn blue" id="modal-confirm-edit">
								${tiIcon("check")} 変更
							</button>
							<button class="btn light" onclick="modalControl(false)">
								キャンセル
							</button>
						</div>
					`);

					document.getElementById("passkey-new-name")?.addEventListener("keydown",(e) => {
						if(e.key === "Enter") {
							document.getElementById("modal-confirm-edit")?.click();
						}
					});
					
					document.getElementById("modal-confirm-edit")?.addEventListener("click",async() => {
						const newName = document.getElementById("passkey-new-name")?.value.trim();
						if(!newName) {
							showAlert("名前を入力してください。");
							return;
						}
						if(newName === name) {
							modalControl(false);
							return;
						}
						
						modalControl(false);
						btn.disabled = true;
						
						try {
							const res = await fetch(`${base}/api/act/authn?type=edit`,{
								method: "POST",
								headers: { "Content-Type": "application/json" },
								body: JSON.stringify({ id,name: newName })
							});
							const json = await res.json();
							if(json.status) {
								btn.closest(".notice-item").querySelector("strong").textContent = newName;
								showAlert(`「${escHtml(newName)}」に変更しました。`,"success");
							} else {
								showAlert("変更に失敗しました。");
							}
						} catch(e) {
							console.error(e);
						} finally {
							btn.disabled = false;
						}
					});
				});
			});
		})();
	}

	const basicAuthDiv = document.querySelector(".basic-auth-div");
	if(basicAuthDiv) {
		(async() => {
			try {
				const res = await fetch(`${base}/api/act/basic-auth`);
				const json = await res.json();
				if(!json.status) {
					showAlert("Basic-認証の状態確認に失敗しました。");
					return;
				}

				const ok = json.basic;
				if(ok) {
					basicAuthDiv.innerHTML = /* html */ `
					<label class="toggle">
						<input type="checkbox" class="basic-auth-check" checked>
						<span class="slider"></span>
					</label>
					<span>有効にする</span>
					`;
				} else {
					basicAuthDiv.innerHTML = /* html */ `
					<label class="toggle">
						<input type="checkbox" class="basic-auth-check">
						<span class="slider"></span>
					</label>
					<span>有効にする</span>
					`;
				}
			} catch(e) {
				console.error(e);
				showAlert("通信エラーが発生しました。");
			}

			const checkbox = document.querySelector(".basic-auth-check");
			checkbox.addEventListener("change",async() => {
				try {
					const res = await fetch(`${base}/api/act/basic-auth`,{
						method: "POST",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify({ enabled: checkbox.checked ? "enable" : "disable" })
					});
					const json = await res.json();
					if(!json.status) {
						checkbox.checked = !checkbox.checked;
						if(json.code === 2) {
							showAlert("二要素認証が作成されていないため、Basic-認証を有効にできません。");
						} else {
							showAlert("スイッチの切り替えに失敗しました。");
						}
						return;
					}

					showAlert(`${checkbox.checked ? "有効にしました。" : "無効にしました。"}`,"success");
				} catch(e) {
					console.error(e);
					showAlert("通信エラーが発生しました。");
				}
			});
		})();
	}

	async function getAuthnList() {
		try {
			const res = await fetch(`${base}/api/act/authn?type=list`);
			const json = await res.json();
			if(!json.status) {
				showAlert("パスキー一覧の取得に失敗しました。");
				return;
			}

			const data = json.data || [];
			if(data.length === 0) {
				passkeyList.innerHTML = /* html */ `<div class="alert2 warning">登録されたパスキーはありません。</div>`;
				return;
			}
			passkeyList.innerHTML = data.map((e) => /* html */ `
			<div class="notice-item cursor-default">
				<strong>${escHtml(e.name)}</strong>
				<span class="margin-left">使用回数: ${e.counter} | 最終使用日: ${e.last_used_at ? new Date(e.last_used_at).toLocaleDateString("ja-JP",{
					year: "numeric",
					month: "2-digit",
					day: "2-digit",
					hour: "2-digit",
					minute: "2-digit",
					second: "2-digit"
				}) : "----/--/-- --:--:--"}</span><br>
				<button class="btn outline green" data-id="${e.id}" data-btn="authn-edit">${tiIcon("edit")} 編集</button>
				<button class="btn outline red" data-id="${e.id}" data-btn="authn-remove">${tiIcon("trash")} 削除</button>
			</div>
			`).join("");
		} catch(e) {
			console.error(e);
			showAlert("パスキー一覧の取得に失敗しました。");
		}
	}

	document.querySelector(".totp-qr-select")?.addEventListener("change",(e) => {
		e.preventDefault();
		const value = e.target.value;
		switch(value) {
			case "PDF":
				document.querySelector(".totp-qr").src = ``;
				document.querySelector(".totp-qr-pdf").style.display = "block";
				break;
			default:
				document.querySelector(".totp-qr").src = `${base}/api/act/totp?type=show&img=${value.toLowerCase()}&r=${Date.now()}`;
				document.querySelector(".totp-qr-pdf").style.display = "none";
		}
	});
	document.querySelector(".totp-form")?.addEventListener("submit",async(e) => {
		e.preventDefault();
		if(!e.target.reportValidity()) return;

		const target = e.target;
		const code = target.code.value;
		const btn = target.querySelector("button");
		btn.disabled = true;
		btn.textContent = "認証中";

		try {
			const res = await fetch(`${base}/api/act/totp?type=verify`,{
				method: "POST",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({
					code
				})
			});
			const json = await res.json();
			if(!json.status) {
				showAlert("認証に失敗しました。コードが違う可能性があります。");
				return;
			}

			showAlert("コードを確認しました！","success");
			const hash = window.location.hash.substring(1);
			if(hash) {
				location.href = `${base}${hash}`;
			} else {
				location.href = `${base}/account`;
			}
		} catch(e) {
			console.error(e);
			showAlert("通信エラーが発生しました。");
		} finally {
			btn.disabled = false;
			btn.innerHTML = /* html */ `${tiIcon("check")} 認証`;
		}
	});
	document.querySelector(".create-totp")?.addEventListener("click",() => {
		modalControl(true,"二要素認証の作成",/* html */ `
			<p style="text-align:center;">本当に新しく作成しますか？<br>以前のものは利用できなくなります。</p>
			<div style="display: flex; gap: 8px; justify-content: center;">
				<button class="btn blue" id="modal-confirm-create">
					${tiIcon("check")} 作成
				</button>
				<button class="btn light" onclick="modalControl(false)">
					キャンセル
				</button>
			</div>
		`);
		
		document.getElementById("modal-confirm-create")?.addEventListener("click",async() => {
			modalControl(false);
			try {
				const res = await fetch(`${base}/api/act/totp?type=create`, {
					method: "POST",
				});
				const json = await res.json();
				if(!json.status) {
					showAlert("作成に失敗しました。");
					return;
				}
				showAlert("QRコードを認証アプリに見せ、登録してください。", "info");
				document.querySelector(".totp-qr").src = `${base}/api/act/totp?type=show&r=${Date.now()}`;
			} catch(e) {
				console.error(e);
				showAlert("通信エラーが発生しました。");
			}
		});
	});

	document.querySelector(".remove-totp")?.addEventListener("click",() => {
		modalControl(true, "二要素認証の削除", /* html */ `
			<p style="text-align:center;">本当に削除しますか？<br>二度と利用できなくなります。</p>
			<div style="display: flex; gap: 8px; justify-content: center;">
				<button class="btn red" id="modal-confirm-remove">
					${tiIcon("trash")} 削除
				</button>
				<button class="btn light" onclick="modalControl(false)">
					キャンセル
				</button>
			</div>
		`);
		
		document.getElementById("modal-confirm-remove")?.addEventListener("click",async() => {
			modalControl(false);
			try {
				const res = await fetch(`${base}/api/act/totp?type=remove`, {
					method: "POST",
				});
				const json = await res.json();
				if(!json.status) {
					if(json.code === 2) {
						showAlert("Basic-認証が有効になっているため、削除できません。");
					} else {
						showAlert("削除に失敗しました。");
					}
					return;
				}
				showAlert("削除しました。","success");
				document.querySelector(".totp-qr").src = `${base}/api/act/totp?type=show&r=${Date.now()}`;
			} catch(e) {
				console.error(e);
				showAlert("通信エラーが発生しました。");
			}
		});
	});

	document.querySelector(".create-authn")?.addEventListener("click",() => {
		if (!passkeyHostAllowed()) {
			showAlert("パスキーは「localhost」または本番ドメインでのみ利用できます。127.0.0.1 などのIPアドレスではご利用いただけません。");
			return;
		}
		modalControl(true,"パスキーの作成",/* html */ `
			<div class="input-group">
				<label for="passkey-name">パスキーの名前</label>
				<input type="text" class="input" id="passkey-name" placeholder="例: Windows Hello" required>
			</div>
			<div style="display: flex; gap: 8px; justify-content: center;">
				<button class="btn blue" id="modal-confirm-authn">
					${tiIcon("check")} 作成
				</button>
				<button class="btn light" onclick="modalControl(false)">
					キャンセル
				</button>
			</div>
		`);
		
		document.getElementById("modal-confirm-authn")?.addEventListener("click",async() => {
			const passkeyName = document.getElementById("passkey-name")?.value.trim();
			if(!passkeyName) {
				showAlert("名前を入力してください。");
				return;
			}
			modalControl(false);
			
			try {
				const res = await fetch(`${base}/api/act/authn?type=createArgs`);
				const json = await res.json();
				if(json.status === false) return;

				const createArgs = json.publicKey;
				createArgs.challenge = base64url_decode(createArgs.challenge);
				createArgs.user.id = base64url_decode(createArgs.user.id);
				const credential = await navigator.credentials.create({
					publicKey: createArgs
				});

				showAlert("パスキーを現在保存中です。","info",false,true);
				
				await fetch(`${base}/api/act/authn?type=processCreate`, {
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						name: passkeyName,
						clientDataJSON: base64url_encode(credential.response.clientDataJSON),
						attestationObject: base64url_encode(credential.response.attestationObject),
					})
				});
				showAlert(`「${passkeyName}」を作成しました！`,"success");
			} catch(e) {
				console.error(e);
				showAlert(e && e.name === "SecurityError" ? "パスキーは「localhost」または本番ドメインでのみ利用できます。" : "パスキーの作成に失敗しました。");
			}
			await getAuthnList();
		});
		
		document.getElementById("passkey-name")?.addEventListener("keydown",(e) => {
			if(e.key === "Enter") {
				document.getElementById("modal-confirm-authn")?.click();
			}
		});
	});
	document.querySelector(".get-authn")?.addEventListener("click",async() => {
		if (!passkeyHostAllowed()) {
			showAlert("パスキーは「localhost」または本番ドメインでのみ利用できます。127.0.0.1 などのIPアドレスではご利用いただけません。");
			return;
		}
		try {
			showAlert("認証中です。デバイスの指示に従って操作してください。","info",false,true)

			const res = await fetch(`${base}/api/act/authn?type=getArgs`);
			const json = await res.json();
			if(json.status === false) {
				showAlert("問題が発生しました。");
			}

			const getArgs = json.publicKey;
			getArgs.challenge = base64url_decode(getArgs.challenge);
			if(getArgs.allowCredentials) {
				getArgs.allowCredentials = getArgs.allowCredentials.map(c => ({
					...c,
					id: base64url_decode(c.id)
				}));
			}

			const credential = await navigator.credentials.get({
				publicKey: getArgs
			});
			showAlert("ログインしています…","info",false,true);

			const res2 = await fetch(`${base}/api/act/authn?type=processGet`,{
				method: "POST",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({
					id: base64url_encode(credential.rawId),
					clientDataJSON: base64url_encode(credential.response.clientDataJSON),
					authenticatorData: base64url_encode(credential.response.authenticatorData),
					signature: base64url_encode(credential.response.signature),
				})
			});
			const json2 = await res2.json();
			if(json2.status === false) {
				if(json2.code === 3) {
					showAlert("このアカウントは一時停止されているか、不審なログインを検出したため一時停止されました。登録済みのメールアドレスをご確認ください。");
				} else {
					showAlert("エラーが発生しました。ユーザーが見つからないか、パスキーが違う可能性があります。");
				}
				return;
			}
			
			showAlert("ログインしました！","success");
			const hash = window.location.hash.substring(1);
			if(hash) {
				location.href = `${base}${hash}`;
			} else {
				location.href = `${base}/account`;
			}
		} catch(e) {
			console.error(e);
			showAlert("認証に失敗しました。");
		}
	});
	function base64url_decode(str) {
		return Uint8Array.from(atob(str.replace(/-/g,"+").replace(/_/g,"/")),c => c.charCodeAt(0)).buffer;
	}
	function base64url_encode(buffer) {
		return btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g,"-").replace(/\//g,"_").replace(/=+$/,"");
	}

	// 都道府県
	PREF_GROUPS.forEach((group) => {
		const select = document.getElementById("pref");
		if(!select) return;

		const optgroup = document.createElement("optgroup");
		optgroup.label = group.label;
		group.prefs.forEach((pref) => {
			const option = document.createElement("option");
			option.value = pref.code;
			option.textContent = pref.name;
			optgroup.appendChild(option);
		});
		select.appendChild(optgroup);
	});
	// == 予備調査 ==
	// 新規
	if(document.querySelector(".check-add-form")) {
		const mapEditor = initMapLineEditor("map-editor",{
			onChangeUp: (data) => {
				document.getElementById("line_up").value = JSON.stringify(data);
			},
			onChangeDown: (data) => {
				document.getElementById("line_down").value = JSON.stringify(data);
			}
		});
		let checkAddBusy = false;
		document.querySelector(".check-add-form").addEventListener("submit",async(e) => {
			e.preventDefault();
			if(!e.target.reportValidity()) return;
			if(checkAddBusy) return; // 連打・二重送信防止
			checkAddBusy = true;
			const submitBtn = e.target.querySelector(".btn[type='submit']");
			if(submitBtn) submitBtn.disabled = true;

			const lineUp = mapEditor.getUpData();
			const lineDown = mapEditor.getDownData();
			const sendData = {
				name: document.getElementById("name").value,
				operator: document.getElementById("operator").value,
				road_name: document.getElementById("road_name").value,
				road_code: document.getElementById("road_code").value,
				pref: parseInt(document.getElementById("pref").value),
				description: document.getElementById("description").value,
				generation: document.getElementById("generation").value || null,
				generation2: document.getElementById("generation2").value || null,
				generation_2: document.getElementById("generation_2").value || null,
				generation2_2: document.getElementById("generation2_2").value || null,
				cable: document.getElementById("cable").value || null,
				status: parseInt(document.getElementById("status").value),
				move_id: document.getElementById("move_id").value || null,
				kp1: document.getElementById("kp1").value || null,
				kp2: document.getElementById("kp2").value || null,
				ic1: document.getElementById("ic1").value || null,
				ic2: document.getElementById("ic2").value || null,
				started_at: document.getElementById("started_at").value || null,
				closed_at: document.getElementById("closed_at").value || null,
				updated_at_map: document.getElementById("updated_at_map").value || null,
				line_up: lineUp,
				line_down: lineDown
			};

			let addDone = false;
			try {
				// 確認モーダル（現地調査の確認と同じスタイル）
				const kpText = sendData.kp1 ? `${escHtml(sendData.kp1)}kp ～ ${sendData.kp2 ? escHtml(sendData.kp2)+"kp" : "?"}` : "キロポスト未入力";
				const confirmed = await modalConfirm("放送局の登録確認",/* html */ `
					<div class="conflict-item">
						<strong>${escHtml(sendData.name)}</strong>
						<small>${escHtml(sendData.road_name || "道路名未入力")} / ${kpText}</small>
					</div>
					<p style="margin-top:10px">この内容で放送局を登録しますか？</p>
				`,false);
				if(!confirmed) return;

				// 競合チェック（同名・近いキロポストの局が既にあるか）
				try {
					const conflictRes = await fetch(`${base}/api/check/conflict`,{
						method: "POST",
						headers: {
							"Content-Type": "application/json"
						},
						body: JSON.stringify({
							name: sendData.name,
							kp1: sendData.kp1,
							kp2: sendData.kp2,
							road_code: sendData.road_code,
							road_name: sendData.road_name
						})
					});
					const conflictJson = await conflictRes.json();
					if(conflictJson.status && conflictJson.conflicts?.length) {
						const proceed = await showConflictModal(conflictJson.conflicts);
						if(!proceed) return;
					}
				} catch(err) {
					console.error("conflict check error:",err);
				}

				// 登録中モーダル（現地調査の送信中と同じスタイル・×で閉じられない）
				modalControl(true,"放送局を登録中",/* html */ `
					<div style="text-align:center">
						<img src="/data/img/loading.svg" width="60">
						<p>サーバーに登録しています...</p>
					</div>
				`,false,false);

				const res = await fetch(`${base}/api/check/add`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify(sendData)
				});
				const json = await res.json();
				if(json.status) {
					// モーダルは表示したままページ遷移（遷移の瞬間に消える）
					addDone = true;
					location.href = `${base}/account/check`;
				} else {
					console.error("survey-form error:",json.code);
					showAlert("エラーが発生しました。");
				}
			} catch(err) {
				showAlert("通信エラーが発生しました");
				console.error(err);
			} finally {
				// 成功時はモーダルを閉じずにナビゲーションさせる（勝手に閉じる見え方を防ぐ）
				if(!addDone) modalControl(false);
				checkAddBusy = false;
				if(submitBtn) submitBtn.disabled = false;
			}
		});

		const statusSelect = document.getElementById("status");
		statusSelect.addEventListener("change",() => {
			document.getElementById("move-group").style.display = statusSelect.value === "3" ? "block" : "none";
		});
	}

	// 競合確認モーダル（true: このまま作成する / false: キャンセル）
	async function showConflictModal(conflicts) {
		return new Promise((resolve) => {
			const statusNames = {
				"-2": "不明",
				"-1": "廃止",
				"0": "運用中",
				"1": "準備中",
				"2": "休止中",
				"3": "統合"
			};
			const esc = (s) => String(s ?? "").replace(/[&<>"']/g,(c) => ({
				"&": "&amp;",
				"<": "&lt;",
				">": "&gt;",
				"\"": "&quot;",
				"'": "&#39;"
			}[c]));
			const listHtml = conflicts.map(c => {
				const reasons = c.reasons.map(r => r === "same_name" ? "同名" : "キロポスト近接").join("・");
				const kpText = `${c.kp1 ?? "?"}kp ～ ${c.kp2 ?? "?"}kp`;
				const statusText = statusNames[c.status] ?? "不明";
				return /* html */ `
					<div class="conflict-item">
						<a href="${esc(detailPath(c))}" target="_blank" rel="noopener"><strong>${esc(c.name)}</strong></a>
						<span class="badge status-${c.status}">${statusText}</span>
						<small>${esc(c.road_name)} / ${esc(kpText)} / ${esc(reasons)}</small>
					</div>
				`;
			}).join("");
			modalControl(true,"競合の可能性があります",/* html */ `
				<p>同じ名前・近いキロポストの局が既に登録されています。<br>登録内容を確認してください。</p>
				<div class="conflict-list">${listHtml}</div>
				<hr>
				<div style="text-align:center">
					<button class="btn blue" data-conflict="proceed">${tiIcon("check")} このまま作成する</button>
					<button class="btn light" data-conflict="cancel">キャンセル</button>
				</div>
			`);
			document.querySelector(`[data-conflict="proceed"]`)?.addEventListener("click",() => {
				resolve(true);
			});
			document.querySelector(`[data-conflict="cancel"]`)?.addEventListener("click",() => {
				modalControl(false);
				resolve(false);
			});
		});
	}
	// 編集
	if(document.querySelector(".check-edit-form")) {
		const urlParams = new URLSearchParams(location.search);
		const editId = urlParams.get("id");
		if(!editId) {
			showAlert("編集IDがありません");
			return;
		}
		document.querySelector(".edit-id-display").textContent = editId;

		const mapEditor = initMapLineEditor("map-editor",{
			onChangeUp: (data) => {
				document.getElementById("line_up").value = JSON.stringify(data);
			},
			onChangeDown: (data) => {
				document.getElementById("line_down").value = JSON.stringify(data);
			}
		});
		(async() => {
			const res = await fetch(`${base}/api/detail?id=${editId}&type=map`);
			const json = await res.json();
			if(!json.status) {
				showAlert("データの取得に失敗しました");
				return;
			}
			const data = json.data;
			
			document.getElementById("name").value = data.name || "";
			document.getElementById("operator").value = data.operator || "";
			document.getElementById("description").value = data.description || "";
			document.getElementById("generation").value = data.generation || "";
			document.getElementById("generation2").value = data.generation2 || "";
			document.getElementById("generation_2").value = data.generation_2 || "";
			document.getElementById("generation2_2").value = data.generation2_2 || "";
			document.getElementById("pref").value = data.pref ?? "";
			document.getElementById("cable").value = data.cable ?? "";
			document.getElementById("status").value = data.status ?? 0;
			document.getElementById("move_id").value = data.move_id || "";
			document.getElementById("kp1").value = data.kp1 || "";
			document.getElementById("kp2").value = data.kp2 || "";
			document.getElementById("ic1").value = data.ic1 || "";
			document.getElementById("ic2").value = data.ic2 || "";
			document.getElementById("started_at").value = data.started_at || "";
			document.getElementById("closed_at").value = data.closed_at || "";
			document.getElementById("updated_at_map").value = data.updated_at_map || "";
			
			const roadSelect = document.getElementById("road_select");
			const roadCodeInput = document.getElementById("road_code");
			const roadNameInput = document.getElementById("road_name");
			const customGroup = document.getElementById("road_custom_group");
			const customGroupName = document.getElementById("road_custom_group_name");
			
			const existingCode = data.road_code || "";
			const existingName = data.road_name || "";
			
			if(existingCode && roadSelect) {
				let found = false;
				for(const opt of roadSelect.options) {
					if(opt.value === existingCode && opt.dataset.name === existingName) {
						opt.selected = true;
						found = true;
						break;
					}
				}
				
				if(!found) {
					let codeFound = false;
					for(const opt of roadSelect.options) {
						if(opt.value === existingCode) {
							opt.selected = true;
							codeFound = true;
							break;
						}
					}
					
					if(!codeFound) {
						roadSelect.value = "__other__";
						if(customGroup) customGroup.style.display = "block";
						if(customGroupName) customGroupName.style.display = "block";
					}
					roadCodeInput.value = existingCode;
					roadNameInput.value = existingName;
				}
			}
			
			if(data.status === 3) {
				document.getElementById("move-group").style.display = "";
			}
			if(data.line_up_geojson?.coordinates) {
				mapEditor.setUpData(data.line_up_geojson.coordinates.map(c => ({ lng: c[0],lat: c[1] })));
			}
			if(data.line_down_geojson?.coordinates) {
				mapEditor.setDownData(data.line_down_geojson.coordinates.map(c => ({ lng: c[0],lat: c[1] })));
			}
		})();
		
		let checkEditBusy = false;
		document.querySelector(".check-edit-form").addEventListener("submit",async(e) => {
			e.preventDefault();
			if(!e.target.reportValidity()) return;
			if(checkEditBusy) return; // 連打・二重送信防止
			checkEditBusy = true;
			const submitBtn = e.target.querySelector(".btn[type='submit']");
			if(submitBtn) submitBtn.disabled = true;

			const roadSelect = document.getElementById("road_select");
			let roadCode = document.getElementById("road_code").value;
			let roadName = document.getElementById("road_name").value;
			if(roadSelect && roadSelect.value !== "__other__" && roadSelect.value !== "") {
				const selectedOption = roadSelect.options[roadSelect.selectedIndex];
				roadCode = roadSelect.value;
				roadName = selectedOption.getAttribute("data-name");
			}

			const lineUp = mapEditor.getUpData();
			const lineDown = mapEditor.getDownData();
			const sendData = {
				id: editId,
				name: document.getElementById("name").value,
				operator: document.getElementById("operator").value,
				road_name: roadName,
				road_code: roadCode,
				pref: parseInt(document.getElementById("pref").value),
				description: document.getElementById("description").value,
				generation: document.getElementById("generation").value || null,
				generation2: document.getElementById("generation2").value || null,
				generation_2: document.getElementById("generation_2").value || null,
				generation2_2: document.getElementById("generation2_2").value || null,
				cable: document.getElementById("cable").value || null,
				status: parseInt(document.getElementById("status").value),
				move_id: document.getElementById("move_id").value || null,
				kp1: document.getElementById("kp1").value || null,
				kp2: document.getElementById("kp2").value || null,
				ic1: document.getElementById("ic1").value || null,
				ic2: document.getElementById("ic2").value || null,
				started_at: document.getElementById("started_at").value || null,
				closed_at: document.getElementById("closed_at").value || null,
				updated_at_map: document.getElementById("updated_at_map").value || null,
				line_up: lineUp,
				line_down: lineDown
			};

			let editDone = false;
			try {
				// 確認モーダル（現地調査の確認と同じスタイル）
				const kpText = sendData.kp1 ? `${escHtml(sendData.kp1)}kp ～ ${sendData.kp2 ? escHtml(sendData.kp2)+"kp" : "?"}` : "キロポスト未入力";
				const confirmed = await modalConfirm("放送局の更新確認",/* html */ `
					<div class="conflict-item">
						<strong>${escHtml(sendData.name)}</strong>
						<small>${escHtml(sendData.road_name || "道路名未入力")} / ${kpText}</small>
					</div>
					<p style="margin-top:10px">この内容で放送局を更新しますか？</p>
				`,false);
				if(!confirmed) return;

				// 更新中モーダル（現地調査の送信中と同じスタイル・×で閉じられない）
				modalControl(true,"放送局を更新中",/* html */ `
					<div style="text-align:center">
						<img src="/data/img/loading.svg" width="60">
						<p>サーバーに更新を送信しています...</p>
					</div>
				`,false,false);

				const res = await fetch(`${base}/api/check/edit`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify(sendData)
				});
				const json = await res.json();
				if(json.status) {
					// モーダルは表示したままページ遷移（遷移の瞬間に消える）
					editDone = true;
					location.href = `${base}/account/check`;
				} else {
					console.error("survey-form error:",json.code);
					showAlert("エラーが発生しました。");
				}
			} catch(err) {
				showAlert("通信エラーが発生しました");
				console.error(err);
			} finally {
				// 成功時はモーダルを閉じずにナビゲーションさせる（勝手に閉じる見え方を防ぐ）
				if(!editDone) modalControl(false);
				checkEditBusy = false;
				if(submitBtn) submitBtn.disabled = false;
			}
		});

		const statusSelect = document.getElementById("status");
		statusSelect.addEventListener("change",() => {
			document.getElementById("move-group").style.display = statusSelect.value === "3" ? "block" : "none";
		});
	}
	// 削除
	// 予備調査の削除
	document.querySelectorAll("[data-check-delete]").forEach(btn => {
		btn.addEventListener("click",async() => {
			const id = btn.dataset.checkDelete;
			const name = btn.dataset.checkName;
			const confirm = await modalConfirm("予備調査の削除確認",/*html */ `
				「${name}」を本当に削除しますか？<br>
				この予備調査に紐づいている現地調査も同時に削除されます。<br><br>
				<strong>この操作は取り消せません！</strong>
			`);
			if(!confirm) return;
			
			try {
				const res = await fetch(`${base}/api/check/remove`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						id
					})
				});
				const json = await res.json();
				
				if(json.status) {
					showAlert(`「${json.name}」を削除しました。`,"success");
					location.reload();
				} else {
					showAlert("削除に失敗しました。");
				}
			} catch(e) {
				console.error(e);
				showAlert("エラーが発生しました。");
			}
		});
	});
	// == 現地調査 ==
	// ==================== 現地調査 追加/編集 ====================
	const surveyForm = document.querySelector(".survey-add-form, .survey-edit-form");
	if(surveyForm) {
		const isEdit = surveyForm.classList.contains("survey-edit-form");
		const urlParams = new URLSearchParams(location.search);
		const editId = urlParams.get("id");
		const mapId = urlParams.get("map");

		const ytList = [];
		const ytContainer = document.querySelector(".yt-list");
		const ytInput = document.getElementById("youtube");

		function renderYtList() {
			if(!ytContainer) return;
			ytContainer.innerHTML = ytList.map((url,i) => /* html */ `
				<div class="yt-item">
					<span>${url}</span>
					<button type="button" class="btn small red remove-yt" data-index="${i}">
						${tiIcon("x")}
					</button>
				</div>
			`).join("");
			
			ytContainer.querySelectorAll(".remove-yt").forEach(btn => {
				btn.addEventListener("click", () => {
					ytList.splice(parseInt(btn.dataset.index),1);
					renderYtList();
				});
			});
		}

		function extractYoutubeId(url) {
			const patterns = [
				/(?:https?:\/\/)?(?:www\.)?youtube\.com\/watch\?v=([a-zA-Z0-9_-]{11})/,
				/(?:https?:\/\/)?youtu\.be\/([a-zA-Z0-9_-]{11})/,
				/(?:https?:\/\/)?(?:www\.)?youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/,
				/(?:https?:\/\/)?(?:www\.)?youtube\.com\/shorts\/([a-zA-Z0-9_-]{11})/
			];
			
			for(const pattern of patterns) {
				const match = url.match(pattern);
				if(match) return match[1];
			}
			return null;
		}

		document.querySelector(".add-yt-btn")?.addEventListener("click",() => {
			const url = ytInput?.value.trim();
			if(!url) return;
			
			const videoId = extractYoutubeId(url);
			if(!videoId) {
				showAlert("YouTubeのURLを正しく入力してください");
				return;
			}
			
			ytList.push(videoId);
			ytInput.value = "";
			renderYtList();
		});

		const imagesInput = document.getElementById("images");
		const previewContainer = document.querySelector(".preview-container");
		let existingImages = [];
		let removedImages = [];
		let imageFiles = [];

		// ---- 音声 ----
		const audioInput = document.getElementById("audio");
		const audioListContainer = document.querySelector(".audio-list");
		let audioFiles = [];       // 新規選択ファイル（1件1ファイル）
		let existingAudio = [];    // 編集時の既存音声
		let removedAudio = [];     // 編集時に削除した既存音声

		function renderAudioList() {
			if(!audioListContainer) return;
			let html = "";
			existingAudio.forEach((f,i) => {
				html += /* html */ `
					<div class="audio-item" data-existing-audio="${i}">
						<audio controls preload="none" src="https://img.highwayradio.f5.si/${document.querySelector("[name='map_id']")?.value || ""}/${f}"></audio>
						<button type="button" class="btn small red remove-audio" data-existing="${i}">${tiIcon("x")} 削除</button>
					</div>
				`;
			});
			audioFiles.forEach((f,i) => {
				const url = URL.createObjectURL(f);
				html += /* html */ `
					<div class="audio-item" data-new-audio="${i}">
						<audio controls preload="none" src="${url}"></audio>
						<button type="button" class="btn small red remove-audio" data-new="${i}">${tiIcon("x")} 削除</button>
					</div>
				`;
			});
			audioListContainer.innerHTML = html;

			audioListContainer.querySelectorAll(".remove-audio").forEach(btn => {
				btn.addEventListener("click",() => {
					if(btn.dataset.existing !== undefined) {
						const idx = parseInt(btn.dataset.existing);
						const target = existingAudio[idx];
						existingAudio = existingAudio.filter(f => f !== target);
						removedAudio.push(target);
					}
					if(btn.dataset.new !== undefined) {
						const idx = parseInt(btn.dataset.new);
						audioFiles.splice(idx,1);
					}
					renderAudioList();
				});
			});
		}

		audioInput?.addEventListener("change",() => {
			const file = audioInput.files[0];
			audioInput.value = "";
			if(!file) return;
			const ext = (file.name.split(".").pop() || "").toLowerCase();
			if(!["mp3","m4a","ogg"].includes(ext)) {
				showAlert("mp3 / m4a / ogg のみ対応しています");
				return;
			}
			if(file.size > 10 * 1024 * 1024) {
				showAlert("音声ファイルは10MBまでです");
				return;
			}
			audioFiles = [file];
			renderAudioList();
		});

		function updateAllFileIndices() {
			const wrappers = previewContainer.querySelectorAll("[data-file-index]");
			wrappers.forEach((w, i) => {
				w.dataset.fileIndex = i;
			});
		}

		function updateExistingIndices() {
			const wrappers = previewContainer.querySelectorAll("[data-existing-index]");
			wrappers.forEach((w, i) => {
				w.dataset.existingIndex = i;
			});
		}

		function updateFileInput() {
			const dt = new DataTransfer();
			imageFiles.forEach(f => dt.items.add(f));
			imagesInput.files = dt.files;
		}

		imagesInput?.addEventListener("change",() => {
			Array.from(imagesInput.files).forEach((file) => {
				if(!file.type.match(/^image\//)) return;
				imageFiles.push(file);
				
				const wrapper = document.createElement("div");
				wrapper.style.position = "relative";
				wrapper.style.display = "inline-block";
				wrapper.style.margin = "4px";
				wrapper.dataset.fileIndex = imageFiles.length - 1;
				
				const reader = new FileReader();
				reader.onload = (e) => {
					const img = document.createElement("img");
					img.src = e.target.result;
					img.height = 150;
					img.style.borderRadius = "8px";
					wrapper.appendChild(img);
				};
				reader.readAsDataURL(file);
				
				const removeBtn = document.createElement("button");
				removeBtn.type = "button";
				removeBtn.innerHTML = `${tiIcon("x")}`;
				removeBtn.className = "btn red small img-preview-x-btn";
				
				removeBtn.addEventListener("click",() => {
					const idx = parseInt(wrapper.dataset.fileIndex);
					imageFiles.splice(idx,1);
					wrapper.remove();
					updateAllFileIndices();
					updateFileInput();
				});
				
				wrapper.appendChild(removeBtn);
				previewContainer.appendChild(wrapper);
			});
			
			imagesInput.value = "";
		});

		document.querySelectorAll(`[data-btn="survey-remove"]`).forEach(btn => {
			btn.addEventListener("click",async() => {
				if(!editId) {
					showAlert("削除対象が見つかりません");
					return;
				}

				const date = document.getElementById("date")?.value || "この調査";
				const confirm = await modalConfirm("現地調査の削除確認",/* html */ `「${date}」の現地調査を削除しますか？<br><strong>この操作は取り消せません。</strong>`);
				if (!confirm) return;

				try {
					const res = await fetch(`${base}/api/survey/form`,{
						method: "DELETE",
						headers: {
							"Content-Type": "application/json"
						},
						body: JSON.stringify({ id: editId })
					});
					const json = await res.json();

					if(json.status) {
						showAlert("削除しました。", "success");
						location.href = `${base}/account/survey`;
					} else {
						showAlert(`削除に失敗しました: ${json.message || ""}`);
					}
				} catch(e) {
					console.error(e);
					showAlert("エラーが発生しました。");
				}
			});
		});

		if(isEdit && editId) {
			document.querySelector(".edit-id-display").textContent = editId;
			
			(async() => {
				const res = await fetch(`${base}/api/detail?id=${editId}&type=detail`);
				const json = await res.json();
				if(!json.status) return;
				
				const data = json.data;
				document.getElementById("date").value = data.date || "";
				document.getElementById("memo").value = data.memo || "";
				document.querySelector("[name='map_id']").value = data.map || "";
				
				if(data.ytbe) {
					ytList.push(...data.ytbe);
					renderYtList();
				}
				
				if(data.img && data.img.length > 0) {
					previewContainer.innerHTML = "";
					existingImages = [...data.img];
					
					data.img.forEach((fileName,index) => {
						const wrapper = document.createElement("div");
						wrapper.style.position = "relative";
						wrapper.style.display = "inline-block";
						wrapper.style.margin = "4px";
						wrapper.dataset.existingIndex = index;
						
						const img = document.createElement("img");
						img.src = `https://img.highwayradio.f5.si/${data.map}/${fileName}`;
						img.height = 150;
						img.style.borderRadius = "8px";
						img.dataset.img = "click-large";
						img.dataset.desc = `${index + 1}枚目`;
						wrapper.appendChild(img);
						
						const removeBtn = document.createElement("button");
						removeBtn.type = "button";
						removeBtn.innerHTML = `${tiIcon("x")}`;
						removeBtn.className = "img-preview-x-btn btn red small";
						
						removeBtn.addEventListener("click",() => {
							const existIdx = parseInt(wrapper.dataset.existingIndex);
							const targetFile = existingImages[existIdx];
							wrapper.remove();
							existingImages = existingImages.filter(f => f !== targetFile);
							removedImages.push(targetFile);
							updateExistingIndices();
						});
						
						wrapper.appendChild(removeBtn);
						previewContainer.appendChild(wrapper);
					});
				}

				// 既存音声の読み込み
				if(data.audio && data.audio.length > 0) {
					existingAudio = [...data.audio];
					renderAudioList();
				}
			})();
		}

		surveyForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			if (!e.target.reportValidity()) return;

			const btn = surveyForm.querySelector(".btn[type='submit']");
			btn.disabled = true;

			// ---- 送信モーダル（プログレスバー・×で閉じられない） ----
			modalControl(true,"現地調査を送信中",/* html */ `
				<div class="upload-progress">
					<div class="upload-progress-item">
						<span class="upload-progress-label">${tiIcon("photo")} 画像アップロード</span>
						<div class="progress-bar"><div class="progress-fill" id="pg-img" style="width:0%"></div></div>
						<small id="pg-img-text">待機中</small>
					</div>
					<div class="upload-progress-item">
						<span class="upload-progress-label">${tiIcon("microphone")} 音声アップロード</span>
						<div class="progress-bar"><div class="progress-fill" id="pg-audio" style="width:0%"></div></div>
						<small id="pg-audio-text">待機中</small>
					</div>
					<div class="upload-progress-item">
						<span class="upload-progress-label">${tiIcon("database")} DB送信</span>
						<div class="progress-bar"><div class="progress-fill" id="pg-db" style="width:0%"></div></div>
						<small id="pg-db-text">待機中</small>
					</div>
				</div>
			`,false,false);
			const setProgress = (id,pct,text) => {
				const fill = document.getElementById(`pg-${id}`);
				const label = document.getElementById(`pg-${id}-text`);
				if(fill) fill.style.width = `${pct}%`;
				if(label) label.textContent = text ?? `${pct}%`;
			};

			// アップロード進捗付き fetch
			const uploadWithProgress = (url,formData,onProgress) => new Promise((resolve,reject) => {
				const xhr = new XMLHttpRequest();
				xhr.open("POST",url);
				xhr.upload.onprogress = (ev) => {
					if(ev.lengthComputable) onProgress(Math.round(ev.loaded / ev.total * 100));
				};
				xhr.onload = () => {
					try { resolve(JSON.parse(xhr.responseText)); }
					catch { reject(new Error("サーバーからの応答が不正です")); }
				};
				xhr.onerror = () => reject(new Error("通信エラーが発生しました"));
				xhr.send(formData);
			});

			try {
				// 1. 画像アップロード
				let uploadedFiles = [...existingImages];
				if(imageFiles.length > 0) {
					setProgress("img",0,`0% (${imageFiles.length}枚)`);
					const imageFormData = new FormData();
					imageFormData.append("map_id",document.querySelector("[name='map_id']").value);
					imageFiles.forEach(file => {
						imageFormData.append("images[]", file);
					});
					const uploadJson = await uploadWithProgress(`${base}/api/survey/upload`,imageFormData,(pct) => {
						setProgress("img",pct,`${pct}% (${imageFiles.length}枚)`);
					});
					if(!uploadJson.status) {
						throw new Error(`画像アップロードエラー: ${uploadJson.message || "失敗しました"}`);
					}
					uploadedFiles = [...uploadedFiles,...uploadJson.files];
					setProgress("img",100,`完了 (${uploadJson.files.length}枚)`);
				} else {
					setProgress("img",100,"なし");
				}

				// 2. 音声アップロード
				let uploadedAudio = [...existingAudio];
				if(audioFiles.length > 0) {
					setProgress("audio",0,"0%");
					const audioFormData = new FormData();
					audioFormData.append("map_id",document.querySelector("[name='map_id']").value);
					audioFormData.append("audio",audioFiles[0]);
					const audioJson = await uploadWithProgress(`${base}/api/survey/audio`,audioFormData,(pct) => {
						setProgress("audio",pct,`${pct}%`);
					});
					if(!audioJson.status) {
						throw new Error(`音声アップロードエラー: ${audioJson.message || "失敗しました"}`);
					}
					uploadedAudio = [...uploadedAudio,audioJson.file];
					setProgress("audio",100,"完了");
				} else {
					setProgress("audio",100,"なし");
				}

				// 3. DB送信
				setProgress("db",30,"送信中...");
				const payload = {
					map_id: document.querySelector("[name='map_id']").value,
					date: document.getElementById("date").value,
					memo: document.getElementById("memo").value,
					youtube: ytList,
					img: uploadedFiles,
					audio: uploadedAudio,
					removed_images: removedImages,
				};
				if (isEdit) {
					payload.id = editId;
					payload.removed_audio = removedAudio;
				}

				const res = await fetch(`${base}/api/survey/form`,{
					method: isEdit ? "PUT" : "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify(payload)
				});
				const json = await res.json();

				if(!json.status) {
					throw new Error(json.message || "送信に失敗しました");
				}
				setProgress("db",100,"完了");
				modalControl(false);
				showAlert(isEdit ? "更新しました！" : "送信しました！","success");
				location.href = `${base}/account/survey`;
			} catch(err) {
				modalControl(false);
				showAlert(err.message || "通信エラーが発生しました");
				console.error(err);
			} finally {
				btn.disabled = false;
			}
		});
	}
	// 現地調査の削除
	document.querySelectorAll("[data-survey-delete]").forEach(btn => {
		btn.addEventListener("click",async() => {
			const id = btn.dataset.surveyDelete;
			const date = btn.dataset.surveyDate;
			const confirm = await modalConfirm("現地調査の削除確認",/* html */ `「${date}」の現地調査を削除しますか？<br><strong>この操作は取り消せません。</strong>`);
			if(!confirm) return;

			try {
				const res = await fetch(`${base}/api/survey/form`,{
					method: "DELETE",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						id
					})
				});
				const json = await res.json();
				
				if(json.status) {
					showAlert("削除しました。","success");
					location.reload();
				} else {
					showAlert("削除に失敗しました。");
				}
			} catch(e) {
				console.error(e);
				showAlert("エラーが発生しました。");
			}
		});
	});

	const visibilityForm = document.querySelector(".profile-visibility-form");
	if(visibilityForm) {
		const hiddenAll = visibilityForm.querySelector("[name='hidden_all']");
		// bit: 1=ポイント / 2=役職 / 4=現地調査 / 16=予備調査 / 32=フォロー・フォロワー
		const otherCheckboxes = visibilityForm.querySelectorAll("[name='hidden_point'], [name='hidden_role'], [name='hidden_survey'], [name='hidden_check'], [name='hidden_follow']");

		const applyAllHidden = (isAllHidden) => {
			otherCheckboxes.forEach(cb => {
				cb.checked = isAllHidden;
				cb.disabled = isAllHidden;
			});
		};

		hiddenAll.addEventListener("change",() => {
			applyAllHidden(hiddenAll.checked);
		});

		(async() => {
			try {
				const res = await fetch(`${base}/api/act/visibility`);
				const json = await res.json();
				if(!json.status) return;
				const flags = json.flags || 0;
				// V1 互換: (flags & 14) === 14 なら「プロフィール全体」非公開として表示する
				if((flags & 14) === 14) {
					hiddenAll.checked = true;
					applyAllHidden(true);
				} else {
					hiddenAll.checked = false;
					otherCheckboxes.forEach(cb => {
						cb.checked = !!(flags & parseInt(cb.value));
						cb.disabled = false;
					});
				}
			} catch(e) {}
		})();

		visibilityForm.addEventListener("submit",async(e) => {
			e.preventDefault();

			let flags = 0;
			if(hiddenAll.checked) {
				// 全体非公開は V1 互換マーカー(8)を含む全ビットを立てる
				flags = 63;
			} else {
				otherCheckboxes.forEach(cb => {
					if(cb.checked) flags |= parseInt(cb.value);
				});
			}

			try {
				const res = await fetch(`${base}/api/act/visibility`, {
					method: "PUT",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						flags
					})
				});
				const json = await res.json();

				if(json.status) {
					showAlert("プロフィール公開設定を保存しました","success");
				} else {
					showAlert("保存に失敗しました");
				}
			} catch(err) {
				showAlert("保存に失敗しました");
			}
		});
	}

	// 通知設定（アカウント情報 > 通知設定）
	const notifSettingsForm = document.querySelector(".notification-settings-form");
	if(notifSettingsForm) {
		(async() => {
			try {
				const res = await fetch(`${base}/api/act/notification/settings`);
				const json = await res.json();
				if(json.status) {
					notifSettingsForm.querySelectorAll("input[name='type']").forEach(cb => {
						cb.checked = !!json.settings[cb.value];
					});
				}
			} catch(e) {}
		})();
		notifSettingsForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			let ok = true;
			for(const cb of notifSettingsForm.querySelectorAll("input[name='type']")) {
				try {
					const res = await fetch(`${base}/api/act/notification/settings`,{
						method: "PUT",
						headers: { "Content-Type": "application/json" },
						body: JSON.stringify({ type: cb.value, on: cb.checked })
					});
					const json = await res.json();
					if(!json.status) ok = false;
				} catch(err) { ok = false; }
			}
			showAlert(ok ? "通知設定を保存しました" : "保存に失敗しました", ok ? "success" : "error");
		});
	}

	// 不審なログイン検出のレベル設定（プライベートリレー等のIP毎回変わる環境向け）
	const suspiciousForm = document.querySelector(".suspicious-login-form");
	if(suspiciousForm) {
		const levelSelect = suspiciousForm.querySelector("select[name='level']");

		(async() => {
			try {
				const res = await fetch(`${base}/api/act/suspicious-login`);
				const json = await res.json();
				if(json.status) {
					levelSelect.value = json.level;
				}
			} catch(e) {}
		})();

		suspiciousForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			const res = await fetch(`${base}/api/act/suspicious-login`, {
				method: "PUT",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({
					level: levelSelect.value
				})
			});
			const json = await res.json();
			if(json.status) {
				const levelNames = {
					strict: "厳密",
					region: "地域",
					country: "国",
					off: "無効"
				};
				showAlert(`不審なログイン検出のレベルを「${levelNames[json.level] ?? json.level}」に設定しました`,"success");
			} else {
				showAlert("保存に失敗しました");
			}
		});
	}

	document.querySelector("#road_select")?.addEventListener("change",function() {
		const codeGroup = document.querySelector("#road_custom_group");
		const nameGroup = document.querySelector("#road_custom_group_name");
		const codeInput = document.querySelector("#road_code");
		const nameInput = document.querySelector("#road_name");
		
		if(this.value === "__other__") {
			codeGroup.style.display = "block";
			nameGroup.style.display = "block";
			codeInput.required = true;
			nameInput.required = true;
			codeInput.value = "";
			nameInput.value = "";
		} else if(this.value) {
			codeGroup.style.display = "none";
			nameGroup.style.display = "none";
			codeInput.required = false;
			nameInput.required = false;
			const selected = this.options[this.selectedIndex];
			codeInput.value = this.value;
			nameInput.value = selected.dataset.name;
		}
	});

	// ポイント履歴の古いデータ削除（管理パネル）
	document.querySelector("#point-cleanup")?.addEventListener("click",async() => {
		const count = document.querySelector("#point-cleanup").dataset.count;
		const ok = await modalConfirm("ポイント履歴の削除",/* html */ `
			1か月より前のポイント履歴が <strong>${count}件</strong> あります。<br>
			削除しますか？<br><br>
			<strong>この操作は取り消せません！</strong>
		`);
		if(!ok) return;
		try {
			const res = await fetch(`${base}/api/admin/point`,{
				method: "POST",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({ action: "cleanup" })
			});
			const json = await res.json();
			if(json.status) {
				showAlert(`ポイント履歴を ${json.deleted} 件削除しました。`,"success");
				location.reload();
			} else {
				showAlert("削除に失敗しました。");
			}
		} catch(e) {
			console.error(e);
			showAlert("エラーが発生しました。");
		}
	});

	document.querySelector("#act-status")?.addEventListener("change",function() {
		const banGroup = document.querySelector("#ban-group");
		if(this.value === "-2") {
			banGroup.style.display = "block";
		} else {
			banGroup.style.display = "none";
		}
	});

	document.querySelectorAll("[data-mode-toggle]").forEach(btn => {
		btn.addEventListener("click",async() => {
			const mode = btn.dataset.modeToggle;
			const current = btn.dataset.current === "true";
			const action = current ? "OFF" : "ON";
			
			if(!await modalConfirm("モード切替",`${mode === "maintenance" ? "メンテナンス" : "サイトロック"}モードを${action}にしますか？`)) return;
			
			try {
				const res = await fetch(`${base}/api/admin/mode`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						mode,
						action: current ? 0 : 1
					})
				});
				const json = await res.json();
				if(json.status) {
					location.reload();
				} else {
					showAlert("切り替えに失敗しました。");
				}
			} catch(e) {
				console.error(e);
				showAlert("エラーが発生しました。");
			}
		});
	});

	// お知らせ管理
	const noticeForm = document.querySelector(".notice-form");
	if(noticeForm) {
		noticeForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			
			const id = noticeForm.querySelector("[name='id']")?.value ?? "";
			const title = document.getElementById("noticeTitle").value.trim();
			const type = document.getElementById("noticeType").value;
			const forValue = document.getElementById("noticeFor")?.value ?? "act";
			// TinyMCE 導入後はエディタの内容（HTML）を優先する。無ければ textarea の値を使う。
			const contentTextarea = document.getElementById("noticeContent");
			const content = (window.tinymce?.get("noticeContent")?.getContent() ?? contentTextarea?.value ?? "").trim();
			
			if(!title || !content) {
				showAlert("タイトルと内容を入力してください。");
				return;
			}
			
			try {
				const res = await fetch(`${base}/api/notice/admin?mode=save`,{
					method: "POST",
					headers: { "Content-Type": "application/json" },
					body: JSON.stringify({
						id,
						title,
						type,
						for: forValue,
						content
					})
				});
				const json = await res.json();
				
				if(json.status) {
					showAlert(id ? "更新しました！" : "作成しました！", "success");
					location.href = `${base}/account/notice/admin`;
				} else {
					showAlert("保存に失敗しました。");
				}
			} catch(e) {
				console.error(e);
				showAlert("エラーが発生しました。");
			}
		});
	}

	document.getElementById("leaveConfirm")?.addEventListener("click",() => {
		modalControl(true,"退会確認",/* html */ `
			<div style="text-align:center;">
				<p>本当に退会しますか？<br>この操作は取り消せません。</p>
			</div>
			<div style="display:flex;gap:8px;justify-content:center;">
				<button class="btn red" id="modal-leave-step2">退会する</button>
				<button class="btn light" onclick="modalControl(false)">キャンセル</button>
			</div>
		`);
		
		document.getElementById("modal-leave-step2")?.addEventListener("click",(e) => {
			e.stopPropagation();
			modalControl(true,"最終確認",/* html */ `
				<div style="text-align:center;">
					<p style="font-size:3rem;font-weight:bold;margin:0;">最後にお聞きします。</p>
					<p style="font-size:1.5rem;margin-top:16px;">本当に退会しますか？</p>
					<p style="color:#999;">この操作は<strong>絶対に</strong>取り消せません。</p>
				</div>
				<div style="display:flex;gap:8px;justify-content:center;margin-top:100px;">
					<button class="btn red outline" id="modal-leave-ok">本当に退会する</button>
					<button class="btn blue" onclick="modalControl(false)" style="font-size:1.5rem;padding:16px 32px;">やっぱりやめる</button>
				</div>
			`);
			
			document.getElementById("modal-leave-ok")?.addEventListener("click",async() => {
				const turnstile = document.querySelector(`[name="cf-turnstile-response"]`)?.value || "";
				if(!turnstile) {
					showAlert("認証を完了してから、退会を実行してください。","error");
					return;
				}
				modalControl(false);
				const res = await fetch(`${base}/api/act/leave`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						"cf-turnstile-response": turnstile
					})
				});
				const json = await res.json();
				if(json.status) {
					showAlert("退会しました。","info");
					location.href = `${base}/`;
				} else {
					showAlert("認証に失敗したため、退会できませんでした。時間をおいて再度お試しください。","error");
				}
				if(window.turnstile) {
					window.turnstile.reset();
				}
			});
		});
	});

	// 管理者：ユーザー編集
	const adminUserEditForm = document.querySelector(".admin-user-edit-form");
	if(adminUserEditForm) {
		document.getElementById("act-status")?.addEventListener("change",function() {
			const banGroup = document.getElementById("ban-group");
			if(banGroup) {
				banGroup.style.display = this.value === "-2" ? "block" : "none";
			}
		});
		
		adminUserEditForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			
			const id = adminUserEditForm.querySelector("[name='id']").value;
			const role = document.getElementById("role").value;
			const status = document.getElementById("act-status").value;
			const ban = document.getElementById("ban")?.value ?? "";
			const pointAdj = document.getElementById("point_adj")?.value ?? "0";
			
			try {
				const res = await fetch(`${base}/api/admin/user/edit`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						id,
						role: parseInt(role),
						status: parseInt(status),
						ban,
						point_adj: parseInt(pointAdj)
					})
				});
				const json = await res.json();
				const errorMessages = {
					1: "ユーザーIDが指定されていません",
					2: "自分自身は編集できません",
					3: "ユーザーが見つかりません",
					4: "自分より上位または同等の権限者は変更できません",
					5: "[モデレーター]から[管理者]には変更できません",
					6: "自分より上位の権限には変更できません",
					7: "無効な権限です",
					8: "無効な状態です",
					9: "BAN理由が長すぎます。500文字以内で入力してください"
				};
				
				if(json.status) {
					showAlert("保存しました！","success");
				} else {
					const message = errorMessages[json.code] || "エラーが発生しました。時間をおいて再度お試しください。";
					showAlert(message);
				}
			} catch(e) {
				console.error(e);
				showAlert("エラーが発生しました。");
			}
		});
	}

	document.querySelector(`[data-btn="print-points"]`)?.addEventListener("click",function() {
		const currentPoint = document.querySelector("p strong").textContent;
		const table = document.querySelector("table");
		const thead = table.querySelector("thead").innerHTML;
		const tbody = table.querySelector("tbody").innerHTML;
		
		const printWindow = window.open("","_blank","width=800,height=600");
		printWindow.document.write(/* html */ `
		<!DOCTYPE html>
		<html lang="ja">
			<head>
				<meta charset="UTF-8">
				<title>ポイント明細書</title>
				<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono&family=IBM+Plex+Sans+JP&family=Noto+Serif+Hentaigana&family=DotGothic16&display=swap">
				<style>
					* { box-sizing: border-box; margin: 0; padding: 0; }
					body { 
						font-family: "JetBrains Mono","IBM Plex Sans JP";
						padding: 40px;
						color: #333;
					}
					img {
						border-radius: 5px;
					}
					.header {
						text-align: center;
						margin-bottom: 30px;
						padding-bottom: 20px;
						border-bottom: 2px solid #333;
					}
					.header h1 { font-size: 24px; margin-bottom: 10px; }
					.header .date { font-size: 14px; color: #666; }
					.current-point {
						background: #f8f9fa;
						padding: 15px 20px;
						border-radius: 15px;
						margin-bottom: 25px;
						font-size: 18px;
						text-align: center;
						border: 1px solid #dee2e6;
					}
					.current-point strong {
						font-size: 24px;
						color: #28a745;
						margin-left: 8px;
					}
					table,
					tr,
					th,
					td {
						border-collapse: collapse;
						border: .15em solid #444;
						padding: 5px;
					}
					.table-container {
						overflow-x: auto;
						-webkit-overflow-scrolling: touch;
						margin: 16px 0;
						border: 1px solid #e5e5e5;
					}
					.table-container table {
						width: 100%;
						border-collapse: collapse;
						font-size: 0.95rem;
						white-space: nowrap;
					}
					.table-container th,
					.table-container td {
						padding: 10px 14px;
						border-bottom: 1px solid #f0f0f0;
						word-break: break-word;
						white-space: nowrap;
					}
					@media(min-width: 768px) {
						.table-container th,
						.table-container td {
							white-space: normal;
						}
					}
					.table-container th {
						background: #f8f9fa;
						font-weight: 600;
						color: #555;
						position: sticky;
						top: 0;
					}
					.table-container tr:last-child td {
						border-bottom: none;
					}
					.table-container tr:hover td {
						background: #ddf0dd;
					}
					.footer {
						margin-top: 30px;
						padding-top: 15px;
						border-top: 1px solid #dee2e6;
						text-align: center;
						font-size: 11px;
						color: #999;
					}
					@media print {
						body { padding: 20px; }
						button { display: none; }
						@page { margin: 15mm; }
					}
				</style>
			</head>
			<body>
				<div class="header">
					<img src="https://highwayradio.cloudfree.jp/data/img/Header.avif" height="100">
					<h1>ポイント明細書</h1>
					<div class="date">発行日: ${new Date().toLocaleDateString("ja-JP",{
						year: "numeric",
						month: "short",
						day: "numeric",
						hour: "numeric",
						minute: "2-digit",
						second: "2-digit"
					})}</div>
				</div>
				<div class="current-point">
					現在の保有ポイント　　<strong>${escHtml(currentPoint)} pt</strong>
				</div>
				<div class="table-container">
					<table>
						<thead>${thead}</thead>
						<tbody>${tbody}</tbody>
					</table>
				</div>
				<div class="footer">
					本明細書は発行日時点の情報です。ポイントは各種活動により変動します。
				</div>
			</body>
		</html>
		`);
		
		printWindow.document.close();
		printWindow.onafterprint = function() {
			printWindow.close();
		};
		printWindow.onbeforeunload = function() {
			printWindow.close();
		};
		printWindow.onload = function() {
			printWindow.print();
		};
		setTimeout(function() {
			printWindow.print();
		},500);
	});

	const linkErr = {
		1: "すべての項目に入力してください",
		2: "URLが正しくありません",
		3: "すべての項目に入力してください",
		4: "IDがありません"
	};
	const linkContainer = document.querySelector(".link-container");
	async function loadLinks() {
		linkContainer.innerHTML = /* html */ `<div class="alert2 info auto-img"><img src="${base}/data/img/loading.svg" class="loading-img"> 読み込んでいます...</div>`;

		const res = await fetch(`${base}/api/act/link?type=list`);
		const json = await res.json();
		if(!json || !json.status || !json.data || json.data.length === 0) {
			linkContainer.innerHTML = /* html */ `<div class="alert2 warning">まだリンクはありません。「追加」ボタンから作成してみましょう。</div>`;
			return;
		}

		let html = /* html */ `<h2>自分のリンク</h2>
		<div class="tile-container">`;
		json.data.forEach(data => {
			const favicon = `https://t2.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=${encodeURIComponent(data.url)}&size=32`;
			const date = new Date(data.updated_at).toLocaleString("ja-JP",{
				year: "numeric",
				month: "short",
				day: "numeric",
				hour: "numeric",
				minute: "numeric",
				second: "numeric"
			});
			html += /* html */ `
			<div class="tile" data-id="${data.id}" data-open="${data.open}">
				<h3 class="auto-img">
					<img src="${favicon}" width="16" height="16"> ${data.name}
				</h3>
				<div>
					<p>最終更新日: ${date}</p>
					${parseInt(data.open) ? /* html */ `<div class="badge status-0">公開中</div>` : /* html */ `<div class="badge status--1">非公開</div>`}
				</div>
				<p>
					<a href="${data.url}" class="btn light" target="_blank">${tiIcon("external-link")} 開く</a>
					<button data-btn="edit-link">${tiIcon("pencil")} 編集</button>
					<button class="btn red" data-btn="remove-link">${tiIcon("trash")} 削除</button>
				</p>
			</div>`;
		});
		html += /* html */ `</div>`;
		linkContainer.innerHTML = html;
	}
	if(linkContainer) loadLinks();

	const searchInput = document.querySelector(`[data-search="link"]`);
	if(searchInput) {
		searchInput.addEventListener("input",debounce(async() => {
			const q = searchInput.value.trim();
			if(!q) {
				loadLinks();
				return;
			}
			
			showAlert("検索しています...","info",true,true);
			const res = await fetch(`${base}/api/act/link?type=search&q=${encodeURIComponent(q)}`);
			const json = await res.json();
			showAlert("検索しました","success",true);
			
			linkContainer.innerHTML = /* html */ `<h2>検索結果</h2>`;
			if(!json || !json.data || json.data.length === 0) {
				linkContainer.innerHTML += /* html */ `<div class="alert2 info">見つかりませんでした</div>`;
				return;
			}
			
			let html = /* html */ `<div class="tile-container">`;
			json.data.forEach(data => {
				const favicon = `https://t2.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=${encodeURIComponent(data.url)}&size=32`;
				const userInfo = data.user_name ?
				/* html */ `<a href="${base}/user/${data.user_user_id}" class="auto-img">
					<img src="${base}/api/act/img?id=${data.user_user_id}" class="user-icon-small"> ${data.user_name}
				</a> さん` :
				/* html */ `<small>非公開ユーザー</small>`;
				
				html += /* html */ `
				<div class="tile">
					<h3 class="auto-img">
						<img src="${favicon}" width="16" height="16">
						<a href="${data.url}" target="_blank">${data.name}</a>
					</h3>
					<p class="text-gray">${userInfo}</p>
				</div>`;
			});
			html += `</div>`;
			linkContainer.innerHTML += html;
		},300));
	}

	function debounce(fn,delay) {
		let timer;
		return (...args) => {
			clearTimeout(timer);
			timer = setTimeout(() => fn(...args),delay);
		};
	}

	document.querySelector(`[data-click-numbering]`)?.addEventListener("click",async() => {
		await modalControl(true,"説明",/* html */ `
			<p>道路のナンバリングコードを入力してください。<br>入力したコードに対応する路線記号が自動で生成・表示されます。</p>
			<div>
				<h3>入力フォーマット一覧</h3>
				<table>
					<tr>
						<td><code>E1, C2</code></td>
						<td>高速道路</td>
					</tr>
					<tr>
						<td><code>r12-123</code></td>
						<td>都道府県道（都道府県コード + 路線番号）</td>
					</tr>
					<tr>
						<td><code>[1], [31]</code></td>
						<td>阪神高速など</td>
					</tr>
					<tr>
						<td><code>R1 〜 R507</code></td>
						<td>国道</td>
					</tr>
				</table>
			</div>
			<p>
				※ 対応していないコードを入力した場合は、デフォルトのデザインが適用されます。
			</p>`);
	});

	window.__highwayradioActDocClick ||= async(e) => {
		const btn = e.target.closest("button");
		if(!btn) return;

		if(btn.dataset.btn === "add-link") {
			modalControl(true,"リンクを追加",/* html */ `
				<div class="form">
					<label>名前</label>
					<input class="input" type="text" name="link-name" placeholder="例: Google">
					<label>URL</label>
					<textarea name="link-url" placeholder="https://...."></textarea>
					<br>
					<div class="toggle-container">
						<label class="toggle">
							<input type="checkbox" name="link-open">
							<span class="slider"></span>
						</label>
						<span>公開</span>
					</div>
					<hr>
					<button class="btn blue" data-modal="save">保存</button>
					<button class="btn light" data-modal="cancel">キャンセル</button>
				</div>
			`);

			document.querySelector(`[data-modal="cancel"]`).addEventListener("click",() => {
				modalControl(false);
			});
			document.querySelector(`[data-modal="save"]`).addEventListener("click",async() => {
				const name = document.querySelector(`[name="link-name"]`).value.trim();
				const url = document.querySelector(`[name="link-url"]`).value.trim();
				const open = document.querySelector(`[name="link-open"]`).checked;
				if(!name || !url) return;

				const formData = new FormData();
				formData.append("name",name);
				formData.append("url",url);
				formData.append("open",open ? "1" : "0");
				
				showAlert("保存しています...","info",false,true);

				const res = await fetch(`${base}/api/act/link?type=add`,{
					method: "POST",
					body: formData
				});
				const json = await res.json();
				if(json.status) {
					modalControl(false);
					showAlert("保存しました","success");
					loadLinks();
				} else {
					showAlert(linkErr[json.code] || "エラーが発生しました。時間をおいて再度お試しください。");
				}
			});
		}
		if(btn.dataset.btn === "edit-link") {
			const tile = btn.closest(".tile");
			const id = tile.dataset.id;
			const open = parseInt(tile.dataset.open);
			const currentName = tile.querySelector("h3").textContent.trim();
			const currentUrl = tile.querySelector("a")?.href || "";

			modalControl(true,"リンクを編集",/* html */ `
				<div class="form">
					<label>名前</label>
					<input class="input" type="text" name="link-name" value="${escHtml(currentName)}">
					<label>URL</label>
					<textarea name="link-url" placeholder="https://....">${escHtml(currentUrl)}</textarea>
					<br>
					<div class="toggle-container">
						<label class="toggle">
							<input type="checkbox" name="link-open" ${open ? "checked" : ""}>
							<span class="slider"></span>
						</label>
						<span>公開</span>
					</div>
					<hr>
					<button class="btn blue" data-modal="save">保存</button>
					<button class="btn light" data-modal="cancel">キャンセル</button>
				</div>
			`);

			document.querySelector(`[data-modal="cancel"]`).addEventListener("click",() => {
				modalControl(false);
			});
			document.querySelector(`[data-modal="save"]`).addEventListener("click",async() => {
				const name = document.querySelector(`[name="link-name"]`).value.trim();
				const url = document.querySelector(`[name="link-url"]`).value.trim();
				const open = document.querySelector(`[name="link-open"]`).checked;
				if(!name || !url) return;

				const formData = new FormData();
				formData.append("id",id);
				formData.append("name",name);
				formData.append("url",url);
				formData.append("open",open ? "1" : "0");

				showAlert("保存しています...","info",false,true);

				const res = await fetch(`${base}/api/act/link?type=edit`,{
					method: "POST",
					body: formData
				});
				const json = await res.json();
				if(json.status) {
					modalControl(false);
					showAlert("保存しました","success");
					loadLinks();
				} else {
					showAlert(linkErr[json.code] || "エラーが発生しました。時間をおいて再度お試しください。");
				}
			});
		}
		if(btn.dataset.btn === "remove-link") {
			const tile = btn.closest(".tile");
			const id = tile.dataset.id;
			const name = tile.querySelector("h3").textContent.trim();

			const ok = await modalConfirm("削除の確認",`「${escHtml(name)}」を削除しますか？`);
			if(!ok) return;

			const formData = new FormData();
			formData.append("id",id);
			
			showAlert("削除しています...","info",false,true);

			const res = await fetch(`${base}/api/act/link?type=remove`,{
				method: "POST",
				body: formData
			});
			const json = await res.json();
			if(json.status) {
				showAlert("削除しました","success");
				loadLinks();
			} else {
				showAlert(linkErr[json.code] || "エラーが発生しました。時間をおいて再度お試しください。");
			}
		}
		if(btn.dataset.btn === "delete-notice") {
			const id = btn.dataset.id;
			const title = btn.dataset.title;

			const ok = await modalConfirm("削除の確認",`「${escHtml(title)}」を削除しますか？`);
			if(!ok) return;

			const formData = new FormData();
			formData.append("id",id);

			const res = await fetch(`${base}/api/notice/admin?mode=remove`,{
				method: "POST",
				body: formData
			});
			const json = await res.json();
			if(json.status) {
				showAlert("削除しました", "success");
				btn.closest("tr").remove();
			} else {
				showAlert("削除に失敗しました");
			}
		}
		if(btn.dataset.commentDelete) {
			const id = btn.dataset.commentDelete;
			// modalConfirm は innerHTML で表示されるため、コメント名をエスケープする
			const name = String(btn.dataset.commentName ?? "").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");
			const ok = await modalConfirm("削除の確認",`「${name}」のコメントを削除しますか？`);
			if(!ok) return;

			const res = await fetch(`${base}/api/comment`,{
				method: "DELETE",
				headers: {
					"Content-Type": "application/json"
				},
				body: JSON.stringify({
					id,
					admin: true
				})
			});
			const json = await res.json();
			if(json.status) {
				showAlert("削除しました","success");
				btn.closest("tr").remove();
			} else {
				showAlert("削除に失敗しました");
			}
		}
		if(btn.dataset.contactDelete) {
			const deleteBtn = e.target.closest("[data-contact-delete]");
			
			const file = deleteBtn.dataset.contactDelete;
			// 表示用にデコード（送信はエンコード済みのまま）
			let fileDisplay = file;
			try { fileDisplay = decodeURIComponent(file); } catch {}
			const confirmMsg = /* html */ `問い合わせ「${escHtml(fileDisplay)}」を削除しますか？<br>この操作は取り消せません。`;
			if(!await modalConfirm("問い合わせ削除",confirmMsg)) return;
			
			try {
				const res = await fetch(`${base}/account/admin/deleteContact`,{
					method: "POST",
					headers: { "Content-Type": "application/json" },
					body: JSON.stringify({ file: file })
				});
				const data = await res.json();
				
				if(data.status) {
					showAlert("削除しました","success");
					location.reload();
				} else {
					showAlert(`削除に失敗しました`);
				}
			} catch(err) {
				console.error(err);
				showAlert("通信エラーが発生しました");
			}
		}
		if(btn.dataset.reportDelete) {
			const file = btn.dataset.reportDelete;
			// 表示用にデコード（送信はエンコード済みのまま）
			let fileDisplay = file;
			try { fileDisplay = decodeURIComponent(file); } catch {}
			const ok = await modalConfirm("ユーザー報告の削除",`「${escHtml(fileDisplay)}」を削除しますか？<br>この操作は取り消せません。`);
			if(!ok) return;

			try {
				const res = await fetch(`${base}/account/admin/reportUserDelete`,{
					method: "POST",
					headers: { "Content-Type": "application/json" },
					body: JSON.stringify({ file: file })
				});
				const data = await res.json();
				if(data.status) {
					showAlert("削除しました","success");
					location.reload();
				} else {
					showAlert("削除に失敗しました");
				}
			} catch(err) {
				console.error(err);
				showAlert("通信エラーが発生しました");
			}
		}
		const form = e.target.closest(".contact-reply-form");
		if(form) {
			e.preventDefault();
			
			const submitBtn = form.querySelector(`button[type="submit"]`);
			submitBtn.disabled = true;
			submitBtn.innerHTML = /* html */ `${tiIcon("loader", "spin")} 送信中...`;
			
			const formData = new FormData(form);
			const data = {
				file: formData.get("file"),
				subject: formData.get("subject"),
				body: formData.get("body")
			};
			
			try {
				const res = await fetch(`${base}/account/admin/sendReply`,{
					method: "POST",
					headers: { "Content-Type": "application/json" },
					body: JSON.stringify(data)
				});
				const result = await res.json();
				
				if(result.status) {
					showAlert("返信を送信しました","success");
					location.reload();
				} else {
					showAlert(`送信に失敗しました`);
				}
			} catch(err) {
				console.error(err);
				showAlert("通信エラーが発生しました");
			} finally {
				submitBtn.disabled = false;
				submitBtn.innerHTML = /* html */ `${tiIcon("send")} 送信`;
			}
		}
	};
	if (!window.__highwayradioActDocClickAdded) {
		window.__highwayradioActDocClickAdded = true;
		document.addEventListener("click", window.__highwayradioActDocClick);
	}

	// パスワードリセット
	document.querySelectorAll(".reset-password-form").forEach((form) => {
		form.addEventListener("submit",async(e) => {
			e.preventDefault();
			if(!form.reportValidity()) return;

			const type = form.dataset.type;
			const turnstile = document.querySelector(`[name="cf-turnstile-response"]`)?.value || "";
			const btn = form.querySelector("button");
			btn.disabled = true;
			btn.textContent = "処理中...";
			showAlert("処理しています。しばらくお待ちください。","info",false,true);

			const data = {
				type,
				"cf-turnstile-response": turnstile
			};
			if(type === "request") {
				data.user = document.getElementById("rp-id").value.trim();
			} else {
				data.token = form.querySelector(`[name="token"]`).value;
				data.password = document.getElementById("rp-pass1").value;
				data.password2 = document.getElementById("rp-pass2").value;
			}

			const errorMessages = {
				1: "入力内容に不備があります。",
				2: `認証に失敗しました。エラー: ${data.error || "[通信エラー]"}`,
				3: "パスワードが一致していません。",
				4: "このリンクは無効か、有効期限が切れています。再度リクエストしてください。",
				5: "パスワードは8文字以上で、英数字を含めてください。",
				6: "ユーザーが見つかりません。",
				99: "処理に失敗しました。時間をおいて再度お試しください。"
			};

			try {
				const res = await fetch(`${base}/api/act/reset-password`,{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify(data)
				});
				const json = await res.json();

				if(json.status) {
					if(type === "request") {
						showAlert("リセットメールを送信しました。登録済みのメールアドレスをご確認ください。","success");
					} else {
						showAlert("パスワードを変更しました！ログインしてください。","success");
						setTimeout(() => location.href = `${base}/account/login`,1200);
					}
				} else {
					const message = errorMessages[json.code] || "エラーが発生しました。時間をおいて再度お試しください。";
					showAlert(message,"error");
					if(window.turnstile) {
						window.turnstile.reset();
					}
				}
			} catch(err) {
				console.error(err);
				showAlert("通信エラーが発生しました。");
			} finally {
				btn.disabled = false;
				btn.innerHTML = type === "request"
					? `${tiIcon("send")} リセットメールを送信`
					: `${tiIcon("lock")} パスワードを変更`;
				if(window.turnstile) {
					window.turnstile.reset();
				}
			}
		});
	});

	// ===================== 本人確認（/account/challenge） =====================
	const challengeForm = document.querySelector(".challenge-form");
	if(challengeForm) {
		const turnstileToken = () => document.querySelector('[name="cf-turnstile-response"]')?.value || "";
		const resetTurnstile = () => { if(window.turnstile) window.turnstile.reset(); };
		// パスワード認証とパスキー認証でコードの意味が違うため、メッセージを分ける
		const challengeCommon = {
			3: "試行回数の上限に達しました。しばらくしてからもう一度お試しください。",
			5: "認証（Turnstile）に失敗しました。もう一度お試しください。",
			"-1": "ログインし直してください。"
		};
		const challengePasswordErrors = {
			...challengeCommon,
			1: "パスワードが違います。",
			2: "認証コードが違います。",
			4: "認証コードを入力してください。"
		};
		const challengePasskeyErrors = {
			...challengeCommon,
			1: "パスキー認証でエラーが発生しました。",
			2: "このパスキーは使用できません。パスワードでの認証をお試しください。"
		};
		const challengeMessage = (messages,json,fallback) => {
			const text = messages[json.code] || fallback;
			return json.err ? text + "（エラー: " + json.err + "）" : text;
		};
		const goAfterChallenge = (json) => {
			// 戻り先はサーバー側（セッション）で決まるため、そのまま遷移する
			location.href = json.redirect || (base + "/account");
		};
		const challengeSubmit = challengeForm.querySelector(".challenge-submit");
		challengeForm.addEventListener("submit",async(e) => {
			e.preventDefault();
			if(challengeSubmit.disabled) return;
			challengeSubmit.disabled = true;
			try {
				const res = await fetch(base + "/api/act/challenge",{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						password: document.getElementById("password").value,
						code: document.getElementById("code")?.value ?? "",
						"cf-turnstile-response": turnstileToken()
					})
				});
				const json = await res.json();
				if(json.status) {
					goAfterChallenge(json);
					return;
				}
				showAlert(challengeMessage(challengePasswordErrors,json,"認証に失敗しました。"),"error");
			} catch(err) {
				console.error(err);
				showAlert("通信エラーが発生しました。","error");
			} finally {
				challengeSubmit.disabled = false;
				resetTurnstile();
			}
		});
		challengeForm.querySelector(".challenge-passkey")?.addEventListener("click",async(e) => {
			const btn = e.target.closest("button");
			btn.disabled = true;
			try {
				const res = await fetch(base + "/api/act/challenge?type=getArgs",{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						"cf-turnstile-response": turnstileToken()
					})
				});
				const json = await res.json();
				if(json.status === false) {
					showAlert(challengeMessage(challengePasskeyErrors,json,"パスキー認証を開始できませんでした。"),"error");
					resetTurnstile();
					return;
				}
				const getArgs = json.publicKey;
				getArgs.challenge = base64url_decode(getArgs.challenge);
				if(getArgs.allowCredentials) {
					getArgs.allowCredentials = getArgs.allowCredentials.map(c => ({
						...c,
						id: base64url_decode(c.id)
					}));
				}
				const credential = await navigator.credentials.get({
					publicKey: getArgs
				});
				const res2 = await fetch(base + "/api/act/challenge?type=processGet",{
					method: "POST",
					headers: {
						"Content-Type": "application/json"
					},
					body: JSON.stringify({
						id: base64url_encode(credential.rawId),
						clientDataJSON: base64url_encode(credential.response.clientDataJSON),
						authenticatorData: base64url_encode(credential.response.authenticatorData),
						signature: base64url_encode(credential.response.signature)
					})
				});
				const json2 = await res2.json();
				if(json2.status) {
					goAfterChallenge(json2);
					return;
				}
				showAlert(challengeMessage(challengePasskeyErrors,json2,"パスキー認証に失敗しました。"),"error");
				resetTurnstile();
			} catch(err) {
				console.error(err);
				showAlert("パスキー認証に失敗しました。","error");
				resetTurnstile();
			} finally {
				btn.disabled = false;
			}
		});
	}
}

// V2/Turbo 対応: DOMContentLoaded と turbo:load の両方で初期化する。
// Turbo は body を差し替えるため DOMContentLoaded が再発火しないことへの対応で、
// body 要素の同一性で二重初期化を防ぐ。
if (typeof window.__highwayradioActInit !== "function") {
	window.__highwayradioActInit = async () => {
		const body = document.body;
		if (!body || window.__highwayradioActBody === body) return;
		window.__highwayradioActBody = body;
		try {
			await initActPage();
		} catch (error) {
			console.error(error);
		}
	};
	document.addEventListener("DOMContentLoaded", window.__highwayradioActInit);
	document.addEventListener("turbo:load", window.__highwayradioActInit);
}