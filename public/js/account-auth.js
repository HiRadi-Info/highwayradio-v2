/**
 * /account/login・/account/signup の送信処理（V1 js/main.js 651-781 の移植）
 *
 * - POST {base}/api/act/login・{base}/api/act/signup（JSON, credentials: same-origin）
 * - エラーメッセージは V1 と同じ errorMessages を使用
 * - TOTP 必須アカウントは /account/totp へ遷移
 * - Turbo 対応: DOMContentLoaded / turbo:load の両方で初期化（<body> 単位の二重初期化ガード）
 * - Turnstile スクリプトは .cf-turnstile が存在する場合のみ読み込む
 */
(() => {
	if (window.__highwayradioAccountAuthBooted === true) return;
	window.__highwayradioAccountAuthBooted = true;

	const base = document.querySelector('meta[name="site-base"]')?.content ?? "";

	/**
	 * ローカル開発ホストかどうか。
	 * Turnstile の sitekey は本番ドメインのみ登録されているため、localhost /
	 * プライベートIPでは読み込むと "TurnstileError: Error: 110200" が発生する
	 * （cross-origin スクリプトのため window の error イベントでは詳細を取得できず抑止できない）。
	 * 開発ではサーバー側の Turnstile 検証がスキップされるので、読み込み自体を省略する。
	 */
	function isLocalDevHost() {
		const hostname = window.location.hostname;
		return (
			hostname === "localhost" ||
			hostname === "127.0.0.1" ||
			hostname === "[::1]" ||
			hostname === "::1" ||
			/^192\.168\./.test(hostname) ||
			/^10\./.test(hostname) ||
			/^172\.(?:1[6-9]|2\d|3[01])\./.test(hostname)
		);
	}

	/** window.showAlert（V2 main.js）が使えない場合のフォールバック。 */
	function showMessage(message, type = "error", bottom = false, always = false) {
		if (typeof window.showAlert === "function") {
			window.showAlert(message, type, bottom, always);
		} else {
			console.log("[account-auth]", message);
		}
	}

	/** V1 js/main.js の lockedUntilFunc 相当。 */
	function lockedUntilFunc(date) {
		if (!date || date === "") {
			return { minutes: 0, seconds: 0 };
		}
		const lockedUntil = new Date(date);
		const remainingSeconds = Math.floor((lockedUntil - new Date()) / 1000);
		return {
			minutes: Math.max(0, Math.floor(remainingSeconds / 60)),
			seconds: Math.max(0, remainingSeconds % 60),
		};
	}

	function readTurnstileToken() {
		return document.querySelector('[name="cf-turnstile-response"]')?.value || "";
	}

	function resetTurnstile() {
		try {
			if (window.turnstile) window.turnstile.reset();
		} catch (error) {
			// ウィジェット未生成時は無視
		}
	}

	/** 送信中のボタン表示と復元。 */
	function beginSubmit(button, loadingText) {
		if (!button) return () => {};
		const original = button.innerHTML;
		button.textContent = loadingText;
		button.disabled = true;
		return () => {
			button.innerHTML = original;
			button.disabled = false;
		};
	}

	function redirectAfterLogin() {
		const hash = window.location.hash.substring(1);
		location.href = hash !== "" ? `${base}${hash}` : `${base}/account`;
	}

	/** V1 js/main.js の login errorMessages 相当。 */
	function loginErrorMessage(data) {
		const lockedUntil = lockedUntilFunc(data.lockedUntil);
		switch (Number(data.code)) {
			case 1:
				return "すべての項目を入力してください。";
			case 2:
				return "ユーザーID / メールアドレスまたはパスワードが違います。";
			case 3:
				return `このアカウントは現在利用が停止されています。<a href="${base}/account/ban">理由を確認</a>`;
			case 4:
				return "このアカウントはまだメール認証が済んでいません。";
			case 5:
				return `ロックされました。次の解除: ${lockedUntil.minutes}分${lockedUntil.seconds}秒後`;
			case 6:
				return `ロックされています。次の解除: ${lockedUntil.minutes}分${lockedUntil.seconds}秒後`;
			case 7:
				return `認証に失敗しました。エラー: ${data.error || "[通信エラー]"}`;
			case 8:
				return "このアカウントは一時停止されています。登録済みのメールアドレスをご確認ください。";
			case 9:
				return "不審なログインを検出したため、アカウントを一時停止しました。登録済みのメールアドレスをご確認ください。";
			default:
				return "エラーが発生しました。時間をおいて再度お試しください。";
		}
	}

	/** V1 js/main.js の signup errorMessages 相当。 */
	function signupErrorMessage(data) {
		switch (Number(data.code)) {
			case 1:
				return "すべての項目を入力してください。";
			case 2:
				return "ユーザー名は30文字以内で入力してください。";
			case 3:
				return "ユーザーIDは25文字以内で入力してください。";
			case 4:
				return "メールアドレスは60文字以内で入力してください。";
			case 5:
				return "正しいメールアドレスを入力してください。";
			case 6:
				return "パスワードが一致していません。";
			case 7:
				return "このメールアドレスは既に登録されています。";
			case 8:
				return `認証に失敗しました。エラー: ${data.error || "[通信エラー]"}`;
			case 9:
				return "このユーザーIDは既に登録されています。";
			case 10:
				return "ユーザーIDは「英字・数字・記号（_-.）」のみ許可されています。";
			case 98:
				return "認証メールの送信に失敗しました。時間をおいて再度お試しください。";
			case 429:
				return "登録が集中しています。時間をおいて再度お試しください。";
			case 99:
				return "登録に失敗しました。管理者にお問い合わせください。";
			default:
				return "エラーが発生しました。時間をおいて再度お試しください。";
		}
	}

	/** ログインフォーム（V1 js/main.js の .login-form ハンドラ）。 */
	async function submitLogin(event) {
		event.preventDefault();
		const form = event.currentTarget;
		if (typeof form.reportValidity === "function" && !form.reportValidity()) return;

		const user = (document.getElementById("user")?.value ?? "").trim();
		const password = (document.getElementById("password")?.value ?? "").trim();
		const turnstileToken = readTurnstileToken();
		const restoreButton = beginSubmit(form.querySelector(".btn"), "ログイン中...");
		showMessage("ログインしています...", "info", false, true);

		try {
			const response = await fetch(`${base}/api/act/login`, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				credentials: "same-origin",
				body: JSON.stringify({
					user,
					password,
					"cf-turnstile-response": turnstileToken,
				}),
			});
			const data = await response.json().catch(() => ({}));
			if (response.ok && data.status === true) {
				showMessage("ログインしました！", "success");
				if (data.totp === true) {
					// 二要素認証（TOTP）が未完了のアカウント
					location.href = `${base}/account/totp`;
				} else {
					redirectAfterLogin();
				}
			} else {
				showMessage(loginErrorMessage(data), "error");
				resetTurnstile();
			}
		} catch (error) {
			console.error(error);
			showMessage(`通信エラーが発生しました: ${error}`);
		} finally {
			restoreButton();
			resetTurnstile();
		}
	}

	/** 新規登録フォーム（V1 js/main.js の .signup-form ハンドラ）。 */
	async function submitSignup(event) {
		event.preventDefault();
		const form = event.currentTarget;
		if (typeof form.reportValidity === "function" && !form.reportValidity()) return;

		const name = (document.getElementById("user")?.value ?? "").trim();
		const id = (document.getElementById("id")?.value ?? "").trim();
		const email = (document.getElementById("email")?.value ?? "").trim();
		const password = (document.getElementById("password")?.value ?? "").trim();
		const password2 = (document.getElementById("password2")?.value ?? "").trim();
		const turnstileToken = readTurnstileToken();
		const restoreButton = beginSubmit(form.querySelector(".btn"), "登録中...");
		showMessage("現在登録中です。しばらくお待ちください。", "info", false, true);

		try {
			const response = await fetch(`${base}/api/act/signup`, {
				method: "POST",
				headers: { "Content-Type": "application/json" },
				credentials: "same-origin",
				body: JSON.stringify({
					name,
					id,
					email,
					password,
					password2,
					"cf-turnstile-response": turnstileToken,
				}),
			});
			const data = await response.json().catch(() => ({}));
			if (response.ok && data.status === true) {
				showMessage("認証メールを送信しました。メールをご確認ください。", "success");
			} else {
				showMessage(signupErrorMessage(data), "error");
			}
		} catch (error) {
			console.error(error);
			showMessage("通信エラーが発生しました。");
		} finally {
			restoreButton();
			resetTurnstile();
		}
	}

	/** Turnstile ウィジェット（.cf-turnstile）を描画する。未読込ならスクリプトを注入する。 */
	function renderTurnstileWidgets() {
		if (!window.turnstile || typeof window.turnstile.render !== "function") return;
		// 開発ホストではサイトキーが未登録のため描画しない（スクリプト読み込みのみ）。
		// 本番ドメインでは以下のとおりウィジェットを描画する。
		if (isLocalDevHost()) return;
		document.querySelectorAll(".cf-turnstile").forEach((element) => {
			if (element.dataset.turnstileRendered === "1") return;
			if (element.childElementCount > 0) {
				element.dataset.turnstileRendered = "1";
				return;
			}
			element.dataset.turnstileRendered = "1";
			try {
				window.turnstile.render(element, { sitekey: element.dataset.sitekey });
			} catch (error) {
				// すでに暗黙レンダリング済みの場合は無視
			}
		});
	}

	function ensureTurnstile() {
		if (document.querySelectorAll(".cf-turnstile").length === 0) return;
		if (window.turnstile) {
			renderTurnstileWidgets();
			return;
		}
		if (document.querySelector('script[src*="turnstile/v0/api.js"]')) return;
		// 暗黙レンダリングを止めるため explicit モードで読み込む（描画は renderTurnstileWidgets で制御）。
		// 開発ホスト（localhost 等）はサイトキー未登録のため描画しないが、V1 同様スクリプトは読み込む。
		const script = document.createElement("script");
		script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
		script.async = true;
		script.defer = true;
		script.addEventListener("load", () => {
			window.setTimeout(renderTurnstileWidgets, 300);
		});
		script.addEventListener("error", () => {
			console.warn("[account-auth] Turnstile スクリプトを読み込めませんでした");
		});
		document.head.appendChild(script);
	}

	/** ログイン / 新規登録フォームを新しい DOM にバインドする（body 単位の二重初期化ガード）。 */
	function bindAccountAuth() {
		const body = document.body;
		if (!body || window.__highwayradioAccountAuthBody === body) return;
		window.__highwayradioAccountAuthBody = body;

		document.querySelector(".login-form")?.addEventListener("submit", submitLogin);
		document.querySelector(".signup-form")?.addEventListener("submit", submitSignup);
		ensureTurnstile();
		renderTurnstileWidgets();
	}

	document.addEventListener("DOMContentLoaded", bindAccountAuth);
	document.addEventListener("turbo:load", bindAccountAuth);
	// Turbo 遷移後に動的ロードされた場合は DOMContentLoaded が発火済みのため即時実行
	if (document.readyState !== "loading") {
		bindAccountAuth();
	}
})();
