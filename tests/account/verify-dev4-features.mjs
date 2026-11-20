/**
 * dev4 機能検証: 資料編集アカウントページ + お知らせ管理 TinyMCE
 * 実行: node tests/account/verify-dev4-features.mjs
 * 前提: http://localhost:7632 で V2 開発サーバー起動、role=4 の test-account（php tests/account/setup-test-user.php 4 で作成）
 */
import { createRequire } from 'node:module';
import path from 'node:path';
import { mkdir } from 'node:fs/promises';

const require = createRequire(path.resolve('tools/verify/package.json'));
const { chromium } = require('playwright-core');

const BASE = process.env.HWR_BASE || 'http://localhost:7632';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const OUT = path.resolve('tests/account/screenshots/dev4');

let failed = 0;
const results = [];
function check(name, ok, detail = '') {
	results.push({ name, ok, detail });
	if (!ok) failed++;
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' - ' + detail : ''));
}

const stamp = Date.now();
const docTitle = 'E2E資料テスト-' + stamp;
const noticeTitle = 'E2Eお知らせテスト-' + stamp;
const xssTitle = 'E2Eサニタイズテスト-' + stamp;

const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const context = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
await context.addInitScript(() => {
	try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {}
});
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
page.on('pageerror', (e) => pageErrors.push(e.message));
page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });

async function login(target) {
	await target.goto(BASE + '/', { waitUntil: 'load' });
	const res = await target.evaluate(async () => {
		const r = await fetch('/api/act/login', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ user: 'test-account', password: 'testpass123', 'cf-turnstile-response': '' }),
		});
		return { status: r.status, json: await r.json().catch(() => null) };
	});
	check('login api', res.status === 200 && res.json?.status === true, JSON.stringify(res.json));
}

try {
	await mkdir(OUT, { recursive: true });
	await login(page);

	// ================= 資料編集ページ =================
	await page.goto(BASE + '/account/docs', { waitUntil: 'load' });
	check('docs: /account/docs 200', page.url().endsWith('/account/docs'));
	check('docs: 新規作成ボタン', await page.locator('a[href$="/account/docs/edit"]').count() > 0);

	await page.goto(BASE + '/account/docs/edit', { waitUntil: 'load' });
	check('docs: 新規エディタ表示', await page.locator('[data-docs-editor]').count() === 1);
	await page.waitForFunction(() => !!document.querySelector('.tox-tinymce iframe') && !!window.tinymce?.get('docsContent'), null, { timeout: 20000 });
	const docsEditorInfo = await page.evaluate(() => ({
		iframe: !!document.querySelector('.tox-tinymce iframe'),
		menubar: !!document.querySelector('.tox-menubar'),
		menuLabels: Array.from(document.querySelectorAll('.tox-mbtn__select-label')).map((el) => el.textContent || ''),
		textareaHidden: !document.getElementById('docsContent')?.offsetParent,
	}));
	check('docs: TinyMCE表示', docsEditorInfo.iframe, JSON.stringify(docsEditorInfo));
	check('docs: 資料エディタもメニューバー表示', docsEditorInfo.menubar && docsEditorInfo.menuLabels.some((label) => label.includes('編集')), JSON.stringify(docsEditorInfo.menuLabels));
	await page.fill('[data-docs-field="title"]', docTitle);
	await page.fill('[data-docs-field="tags"]', 'E2E, テスト');
	await page.evaluate(() => {
		window.tinymce.get('docsContent').setContent('<h2>E2E見出し</h2><p><strong>太字</strong> と <a href="https://example.com">リンク</a></p><ul><li>項目1</li><li>項目2</li></ul>');
	});
	await page.screenshot({ path: path.join(OUT, 'v2-docs-editor.png'), fullPage: false });

	await page.click('[data-docs-act="save"]');
	await page.waitForFunction(() => location.search.includes('id='), null, { timeout: 15000 });
	const docId = new URL(page.url()).searchParams.get('id') || '';
	check('docs: 新規保存でURLにid', /^[0-9a-f-]{36}$/i.test(docId), docId);

	const savedDoc = await page.evaluate(async (id) => {
		const r = await fetch('/api/docs?id=' + encodeURIComponent(id), { headers: { Accept: 'application/json' } });
		return { status: r.status, json: await r.json().catch(() => null) };
	}, docId);
	check('docs: APIで下書き取得', savedDoc.status === 200 && savedDoc.json?.data?.status === 'draft' && savedDoc.json?.data?.title === docTitle, JSON.stringify(savedDoc.json?.data?.status));
	check('docs: WYSIWYG本文がhtmlで保存', (savedDoc.json?.data?.html || '').includes('<h2>E2E見出し</h2>') && (savedDoc.json?.data?.html || '').includes('<strong>太字</strong>'), (savedDoc.json?.data?.html || '').slice(0, 100));

	await page.click('[data-docs-act="publish"]');
	await page.waitForFunction(() => {
		const badge = document.querySelector('[data-docs-role="status"]');
		return !!badge && badge.textContent.includes('公開中');
	}, null, { timeout: 15000 });
	check('docs: 公開', true);

	await page.goto(BASE + '/docs/' + encodeURIComponent(docTitle), { waitUntil: 'load' });
	const docsBody = await page.evaluate(() => document.querySelector('.docs-body')?.innerHTML || '');
	check('docs: 公開ページ本文', docsBody.includes('<h2') && docsBody.includes('<strong>太字</strong>') && docsBody.includes('<li>項目1</li>'), docsBody.slice(0, 120));
	check('docs: owner用編集リンク', await page.locator('.docs-edit-link').count() === 1);
	await page.screenshot({ path: path.join(OUT, 'v2-docs-show.png'), fullPage: false });

	await page.click('.docs-edit-link');
	await page.waitForFunction(() => !!document.querySelector('.tox-tinymce iframe') && !!window.tinymce?.get('docsContent'), null, { timeout: 20000 });
	check('docs: 編集リンクからエディタ', await page.inputValue('[data-docs-field="title"]') === docTitle);
	// TinyMCE の初期化直後は本文が空のことがあるため、内容が入るまで待つ
	await page.waitForFunction(() => {
		const ed = window.tinymce?.get('docsContent');
		return !!ed && (ed.getContent() || '').includes('E2E見出し');
	}, null, { timeout: 20000 }).catch(() => {});
	const restoredHtml = await page.evaluate(() => window.tinymce?.get('docsContent')?.getContent() || '');
	check('docs: 再編集でWYSIWYG本文復元', restoredHtml.includes('E2E見出し') && restoredHtml.includes('太字'), restoredHtml.slice(0, 80));

	await page.click('[data-docs-act="unpublish"]');
	await page.waitForFunction(() => {
		const badge = document.querySelector('[data-docs-role="status"]');
		return !!badge && badge.textContent.includes('下書き');
	}, null, { timeout: 15000 });
	check('docs: 下書きに戻す', true);

	page.once('dialog', (d) => d.accept());
	await page.click('[data-docs-act="delete"]');
	await page.waitForURL(/\/account\/docs(?:$|\?)/, { timeout: 15000 }).catch(() => {});
	check('docs: 削除後一覧へ', page.url().endsWith('/account/docs') || page.url().includes('/account/docs?'));
	const remains = await page.evaluate(async (title) => {
		const r = await fetch('/api/docs?list=1', { headers: { Accept: 'application/json' } });
		const json = await r.json();
		return (json?.data || []).some((d) => d.title === title);
	}, docTitle);
	check('docs: 削除した資料が一覧に無い', remains === false);

	// 既存の Markdown 資料（html 未保存）も従来どおり公開表示できる
	const legacyDoc = await page.goto(BASE + '/docs/' + encodeURIComponent('ハイウェイラジオとは'), { waitUntil: 'load' });
	const legacyHtml = await page.content();
	check('docs: 既存markdown資料の公開表示', !!legacyDoc && legacyDoc.status() === 200 && legacyHtml.includes('ハイウェイラジオは') && legacyHtml.includes('color-icon'), 'status=' + (legacyDoc && legacyDoc.status()));

	// 未ログインではログインへ
	const anon = await browser.newContext({ locale: 'ja-JP' });
	const anonPage = await anon.newPage();
	const anonResp = await anonPage.goto(BASE + '/account/docs', { waitUntil: 'load' });
	check('docs: 未ログインはログインへ', anonPage.url().includes('/account/login'), 'status=' + (anonResp && anonResp.status()));
	await anon.close();

	// ================= お知らせ管理 TinyMCE =================
	await page.goto(BASE + '/account/notice/admin/add', { waitUntil: 'load' });
	await page.waitForFunction(() => !!document.querySelector('.tox-tinymce') && !!window.tinymce?.get('noticeContent'), null, { timeout: 20000 });
	const tinymceInfo = await page.evaluate(() => ({
		version: window.tinymce?.majorVersion || '',
		i18n: window.tinymce?.util?.I18n?.getCode?.() || '',
		boldLabel: Array.from(document.querySelectorAll('.tox-tbtn')).map((b) => b.getAttribute('aria-label') || '').find((label) => label.includes('太字')) || '',
		iframe: !!document.querySelector('.tox-tinymce iframe'),
		menubar: !!document.querySelector('.tox-menubar'),
		menuLabels: Array.from(document.querySelectorAll('.tox-mbtn__select-label')).map((el) => el.textContent || ''),
	}));
	check('notice: TinyMCE表示', tinymceInfo.version === '7' && tinymceInfo.iframe, JSON.stringify(tinymceInfo));
	check('notice: 日本語UI', tinymceInfo.i18n === 'ja' && tinymceInfo.boldLabel.includes('太字'), JSON.stringify(tinymceInfo));
	check('notice: メニューバー表示', tinymceInfo.menubar && tinymceInfo.menuLabels.some((label) => label.includes('編集')), JSON.stringify(tinymceInfo.menuLabels));
	await page.screenshot({ path: path.join(OUT, 'v2-notice-admin-tinymce.png'), fullPage: false });

	await page.fill('#noticeTitle', noticeTitle);
	await page.selectOption('#noticeFor', 'normal');
	await page.evaluate(() => {
		window.tinymce.get('noticeContent').setContent('<h2>E2E見出し</h2><p>本文の<strong>太字</strong>です。</p><ul><li>項目1</li><li>項目2</li></ul><p><a href="https://example.com">リンク</a></p>');
	});
	await Promise.all([
		page.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => {}),
		page.click('.notice-form button[type=submit]'),
	]);
	check('notice: 保存後一覧へ', page.url().includes('/account/notice/admin'), page.url());

	const noticeData = await page.evaluate(async (title) => {
		const listR = await fetch('/api/notice?for=normal', { headers: { Accept: 'application/json' } });
		const list = await listR.json();
		const row = (list?.notice || []).find((n) => n.title === title);
		if (!row) return null;
		const r = await fetch('/api/notice?id=' + encodeURIComponent(row.id) + '&for=normal', { headers: { Accept: 'application/json' } });
		return { id: row.id, json: await r.json() };
	}, noticeTitle);
	const noticeHtml = noticeData?.json?.notice?.html || '';
	check('notice: APIがサニタイズ済みHTML', noticeHtml.includes('<strong>太字</strong>') && noticeHtml.includes('<ul>') && noticeHtml.includes('<h2>'), noticeHtml.slice(0, 100));
	check('notice: 外部リンクにrel/target', /rel="noopener noreferrer"/.test(noticeHtml) && /target="_blank"/.test(noticeHtml));

	await page.goto(BASE + '/notice', { waitUntil: 'load' });
	const noticePageHtml = await page.content();
	check('notice: /notice SSRでHTML整形', noticePageHtml.includes('<strong>太字</strong>') && noticePageHtml.includes('<li>項目1</li>'));

	// XSS サニタイズ
	await page.goto(BASE + '/account/notice/admin/add', { waitUntil: 'load' });
	await page.waitForFunction(() => !!window.tinymce?.get('noticeContent'), null, { timeout: 20000 });
	await page.fill('#noticeTitle', xssTitle);
	await page.selectOption('#noticeFor', 'normal');
	await page.evaluate(() => {
		window.tinymce.get('noticeContent').setContent('<p>XSS</p><script>window.__xss=1<\/script><b>ok</b><p onclick="window.__xss=2">click</p><a href="javascript:window.__xss=3">bad</a><iframe src="https://example.com"></iframe>');
	});
	await Promise.all([
		page.waitForNavigation({ waitUntil: 'load', timeout: 20000 }).catch(() => {}),
		page.click('.notice-form button[type=submit]'),
	]);
	const xss = await page.evaluate(async (title) => {
		const listR = await fetch('/api/notice?for=normal', { headers: { Accept: 'application/json' } });
		const list = await listR.json();
		const row = (list?.notice || []).find((n) => n.title === title);
		if (!row) return null;
		const r = await fetch('/api/notice?id=' + encodeURIComponent(row.id) + '&for=normal', { headers: { Accept: 'application/json' } });
		const json = await r.json();
		return { id: row.id, html: json?.notice?.html || '', alertFired: window.__xss || 0 };
	}, xssTitle);
	check('notice: XSS除去', !!xss && !/<script/i.test(xss.html) && !/onclick/i.test(xss.html) && !/javascript:/i.test(xss.html) && /<(?:b|strong)>ok<\/(?:b|strong)>/.test(xss.html), xss?.html?.slice(0, 120));
	check('notice: XSSダイアログなし', (xss?.alertFired || 0) === 0, String(xss?.alertFired));

	// 既存のお知らせ表示（後方互換）
	await page.goto(BASE + '/notice', { waitUntil: 'load' });
	const existingCount = await page.locator('.notice-item').count();
	check('notice: 既存お知らせ表示', existingCount >= 3, 'count=' + existingCount);

	// テストお知らせ削除
	const removed = await page.evaluate(async (ids) => {
		const out = [];
		for (const id of ids) {
			const r = await fetch('/api/notice/admin?mode=remove', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ id }),
			});
			out.push(r.status);
		}
		return out;
	}, [noticeData?.id, xss?.id].filter(Boolean));
	check('notice: テストお知らせ削除', removed.every((s) => s === 200), JSON.stringify(removed));

	// PWA 向け API（HTMLお知らせの互換フィールド）
	const mobileApi = await page.evaluate(async () => {
		const list = await (await fetch('/api/mobile/notices', { headers: { Accept: 'application/json' } })).json();
		const first = (list?.data || [])[0];
		const detail = first ? await (await fetch('/api/mobile/notice/' + encodeURIComponent(first.id), { headers: { Accept: 'application/json' } })).json() : null;
		return { listKeys: first ? Object.keys(first) : [], detailKeys: detail?.data ? Object.keys(detail.data) : [] };
	});
	check('pwa: 一覧にcontent_text', mobileApi.listKeys.includes('content_text'), JSON.stringify(mobileApi.listKeys));
	check('pwa: 詳細にhtml', mobileApi.detailKeys.includes('html'), JSON.stringify(mobileApi.detailKeys));

	// ================= 既存機能リグレッション =================
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await page.waitForFunction(() => {
		const el = document.querySelector('.image-stack[data-id="info-1"] .text-overlay');
		return !!el && el.textContent.trim() !== '';
	}, null, { timeout: 15000 });
	check('regression: Top情報板', true);

	// ログアウト（/account/login へ戻る）
	await page.goto(BASE + '/account', { waitUntil: 'load' });
	await page.locator('button[data-btn="logout"]').first().click();
	await page.waitForSelector('[data-modal="1"]', { timeout: 8000 });
	await page.locator('[data-modal="1"]').click();
	await page.waitForFunction(() => location.pathname === '/account/login', null, { timeout: 15000 }).catch(() => {});
	check('regression: ログアウトでログイン画面へ', page.url().includes('/account/login'), page.url());

	const errors = { page: pageErrors, console: consoleErrors.filter((e) => !/Failed to load resource|favicon/i.test(e)) };
	check('regression: JSエラーなし', errors.page.length === 0 && errors.console.length === 0, JSON.stringify(errors).slice(0, 300));
} catch (error) {
	check('verify script completed', false, error.stack || String(error));
} finally {
	console.log('');
	console.log('--- RESULT: ' + (results.length - failed) + ' / ' + results.length + ' checks OK ---');
	await browser.close();
	process.exitCode = failed > 0 ? 1 : 0;
}
