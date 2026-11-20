/*
	TinyMCE 7 によるお知らせ本文エディタ（/account/notice/admin/add|edit）

	- head で読み込んだ TinyMCE 本体＋日本語パック（NoticeAdminController の head_scripts）を使う
	- textarea#noticeContent を TinyMCE 化する（textarea 自体は残す）
	- TinyMCE / textarea が無い場合は安全に何もしない
	- 送信時の内容取得は act.js 側が tinymce 優先で行う
*/
(function() {
	"use strict";

	const EDITOR_ID = "noticeContent";
	const LANGUAGE_URL = "https://cdn.jsdelivr.net/npm/tinymce-i18n@26.11.2/langs7/ja.js";

	// 許可要素を制限する（実際の安全確保はサーバー側 App\Support\NoticeHtml で再度行う）
	const VALID_ELEMENTS = "p,br,strong/b,em/i,u,s/strike,del,ins,ul,ol,li,a[href|title|target|rel],blockquote,code,pre,hr,h2,h3,h4,table,thead,tbody,tr,th,td,span";

	const hasJapanese = () => {
		try {
			const tinymce = window.tinymce;
			return !!tinymce && typeof tinymce.util?.I18n?.hasCode === "function" && tinymce.util.I18n.hasCode("ja");
		} catch(e) {
			return false;
		}
	};

	const initEditor = () => {
		const textarea = document.getElementById(EDITOR_ID);
		if(!textarea || !window.tinymce) {
			return false;
		}
		// 既に初期化済み（Turbo の後退・再実行など）なら何もしない
		if(window.tinymce.get(EDITOR_ID)) {
			return true;
		}
		if(textarea.dataset.tinymceInitialized === "1") {
			return true;
		}
		textarea.dataset.tinymceInitialized = "1";

		window.tinymce.init({
			selector: "#" + EDITOR_ID,
			license_key: "gpl",
			language: "ja",
			// head の日本語パックが Turbo 遷移の読み込み順で先に失敗しても確実に日本語化する
			language_url: hasJapanese() ? undefined : LANGUAGE_URL,
			// メニューバー（ファイル/編集/表示/挿入/書式/表/ツール）を表示する
			menubar: true,
			height: 420,
			plugins: "lists link table code autolink",
			toolbar: "undo redo | blocks | bold italic underline strikethrough | bullist numlist | link table | removeformat code",
			promotion: false,
			branding: false,
			convert_urls: false,
			relative_urls: false,
			// 見出しは許可タグ（h2/h3/h4）だけにする
			block_formats: "段落=p;見出し2=h2;見出し3=h3;見出し4=h4",
			// 下線は span + style ではなく許可タグの u で出力する（style 属性は保存時に除去されるため）
			formats: {
				underline: { inline: "u" },
			},
			valid_elements: VALID_ELEMENTS,
			invalid_elements: "script,style,iframe,object,embed,form,input,select,textarea,svg,math",
		});
		return true;
	};

	window.__noticeAdminInit = initEditor;

	if(!window.__noticeAdminBound) {
		window.__noticeAdminBound = true;
		document.addEventListener("turbo:load", () => {
			window.__noticeAdminInit?.();
		});
		document.addEventListener("turbo:before-cache", () => {
			// キャッシュ前にエディタを破棄して textarea を元に戻す
			try {
				window.tinymce?.get(EDITOR_ID)?.remove();
			} catch(e) {
				console.error(e);
			}
			const textarea = document.getElementById(EDITOR_ID);
			if(textarea) {
				delete textarea.dataset.tinymceInitialized;
			}
		});
	}

	if(initEditor()) {
		return;
	}

	// TinyMCE がまだ読み込まれていない場合（Turbo 遷移直後など）は短時間だけ再試行する
	let attempts = 0;
	const timer = setInterval(() => {
		attempts += 1;
		if(!document.getElementById(EDITOR_ID)) {
			clearInterval(timer);
			return;
		}
		if(window.__noticeAdminInit?.() || attempts >= 100) {
			clearInterval(timer);
		}
	},100);
})();
