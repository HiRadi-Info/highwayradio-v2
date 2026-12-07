/**
 * /user/{user_id} 刷新版の E2E 検証（Lead）
 *
 * 使い方:
 *   cd tools/verify
 *   node user-page.mjs                 # 既定 http://127.0.0.1:8080
 *   $env:HWR_BASE="http://127.0.0.1:8090"; node user-page.mjs
 *
 * 前提: 開発サーバー起動 + フロントビルド済み + tests/account/setup-test-user.php 実行済み
 * 出力: docs/screenshots/v2/v2-user-profile*.png
 */
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const BASE = process.env.HWR_BASE || 'http://127.0.0.1:8080';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const ROOT = path.resolve(process.cwd(), '..', '..');
const OUT = path.join(ROOT, 'docs', 'screenshots', 'v2');
const USER = 'yu-';

const results = [];
let failed = 0;
function check(name, ok, detail) {
	results.push({ name, ok: !!ok, detail: detail || '' });
	if (!ok) failed++;
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' — ' + detail : ''));
}
async function shot(page, name) {
	try { await page.screenshot({ path: path.join(OUT, 'v2-user-profile-' + name + '.png'), fullPage: false }); }
	catch (e) { console.log('screenshot failed: ' + name + ' ' + e.message); }
}
async function waitTurbo(page) {
	await page.waitForFunction(() => document.documentElement.dataset.turboReady === '1', null, { timeout: 15000 }).catch(() => {});
}
async function waitActivityResponse(page, type) {
	try {
		return await page.waitForResponse((resp) => resp.url().includes('/api/user/activity') && resp.url().includes('type=' + type) && resp.status() === 200, { timeout: 10000 });
	} catch { return null; }
}

await mkdir(OUT, { recursive: true });
const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const consoleErrors = [];

try {
	/* ---------------- 未ログイン（デスクトップ・ライト） ---------------- */
	const context = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
	await context.addInitScript(() => { try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {} });
	const page = await context.newPage();
	page.on('console', (msg) => { if (msg.type() === 'error') consoleErrors.push(msg.text()); });
	page.on('pageerror', (err) => consoleErrors.push('pageerror: ' + err.message));

	const resp = await page.goto(BASE + '/user/' + encodeURIComponent(USER), { waitUntil: 'load' });
	await waitTurbo(page);
	check('user: status 200', !!resp && resp.status() === 200, String(resp && resp.status()));
	await page.waitForSelector('.user-page', { timeout: 10000 }).catch(() => {});
	check('user: 2カラムコンテナ', await page.locator('.user-page').count() === 1);
	const grid = await page.evaluate(() => {
		const el = document.querySelector('.user-page');
		return el ? getComputedStyle(el).gridTemplateColumns : '';
	});
	check('user: grid が2カラム', grid.trim().split(/\s+/).length === 2, grid);
	check('user: 左プロフィールカード', await page.locator('.user-profile-card').count() === 1);
	const cardText = (await page.locator('.user-profile-card').innerText().catch(() => ''));
	check('user: 名前・@ID・フォロワー/フォロー', cardText.includes('@' + USER) && cardText.includes('フォロワー') && cardText.includes('フォロー'), cardText.replace(/\s+/g, ' ').slice(0, 120));
	check('user: 貢献度ボタン', await page.locator('[data-contribution-open]').count() === 1);
	check('user: 未ログインはフォローボタンなし', await page.locator('[data-follow-user]').count() === 0);
	check('user: 未ログインは報告ボタンなし', await page.locator('[data-report-user]').count() === 0);
	check('user: タブ2つ', await page.locator('.user-tabs .user-tab').count() === 2);
	check('user: 並び替え select', await page.locator('[data-user-sort]').count() >= 1);
	check('user: 現地調査パネル表示', await page.locator('[data-user-panel="survey"]').isVisible());
	check('user: 予備調査パネルは非表示', !(await page.locator('[data-user-panel="check"]').isVisible()));
	const surveyCount = await page.locator('[data-user-panel="survey"] .user-activity .tile, [data-user-panel="survey"] .user-activity .alert2').count();
	check('user: 現地調査の初期一覧', surveyCount > 0, String(surveyCount));
	await shot(page, 'desktop');

	/* ---------------- 予備調査タブ: API 取得 ---------------- */
	const checkResponse = waitActivityResponse(page, 'check');
	await page.click('[data-user-tab="check"]');
	const checkResp = await checkResponse;
	check('check: タブ切替で /api/user/activity(type=check) 取得', !!checkResp);
	await page.waitForSelector('[data-user-panel="check"] .user-check-item, [data-user-panel="check"] .alert2', { timeout: 10000 }).catch(() => {});
	check('check: パネル表示', await page.locator('[data-user-panel="check"]').isVisible());
	const checkItems = await page.locator('[data-user-panel="check"] .user-check-item').count();
	const checkEmpty = await page.locator('[data-user-panel="check"] .alert2').count();
	check('check: 一覧または空表示', checkItems > 0 || checkEmpty > 0, 'items=' + checkItems);
	await shot(page, 'check-tab');

	/* ---------------- 並び替え（ページ遷移なし・API 取得） ---------------- */
	const urlBefore = page.url();
	const surveyResponse = waitActivityResponse(page, 'survey');
	await page.click('[data-user-tab="survey"]');
	const sortSelect = page.locator('[data-user-panel="survey"] [data-user-sort]');
	const firstValue = await sortSelect.inputValue();
	const options = await sortSelect.locator('option').evaluateAll((els) => els.map((el) => el.value));
	const nextValue = options.find((v) => v !== firstValue) || firstValue;
	await sortSelect.selectOption(nextValue);
	const sortResp = await surveyResponse;
	check('sort: select 変更で API 取得', !!sortResp, nextValue);
	check('sort: ページ遷移しない', page.url() === urlBefore, page.url());
	await page.waitForTimeout(300);
	check('sort: select の値が維持される', (await sortSelect.inputValue()) === nextValue);

	/* ---------------- 貢献度モーダル ---------------- */
	await page.click('[data-contribution-open]');
	await page.waitForTimeout(400);
	const modalOpen = await page.evaluate(() => {
		const toggle = document.querySelector('#modal-terms, .modal-toggle');
		const modal = document.querySelector('.modal');
		if (!toggle || !modal) return { checked: false, visible: false, text: '' };
		const style = getComputedStyle(modal);
		return { checked: toggle.checked, visible: style.visibility !== 'hidden' && style.opacity !== '0' && style.display !== 'none', text: modal.innerText };
	});
	check('contribution: モーダルが開く', modalOpen.checked && modalOpen.visible, JSON.stringify({ checked: modalOpen.checked, visible: modalOpen.visible }));
	check('contribution: タイトル/本文', modalOpen.text.includes('貢献度') && modalOpen.text.includes('過去1年'), modalOpen.text.replace(/\s+/g, ' ').slice(0, 100));
	await shot(page, 'contribution-modal');
	await page.keyboard.press('Escape');
	await page.click('.modal-close').catch(() => {});
	await page.waitForTimeout(300);

	/* ---------------- フォロー・フォロワー一覧モーダル ---------------- */
	const followsResponsePromise = page.waitForResponse((r) => r.url().includes('/api/user/follows') && r.status() === 200, { timeout: 10000 }).catch(() => null);
	await page.click('[data-follow-list="followers"]');
	const followsResponse = await followsResponsePromise;
	check('follow-list: フォロワー数クリックで API 取得', !!followsResponse);
	await page.waitForTimeout(500);
	const followModal = await page.evaluate(() => {
		const toggle = document.querySelector('#modal-terms, .modal-toggle');
		const modal = document.querySelector('.modal');
		return {
			checked: !!(toggle && toggle.checked),
			title: document.querySelector('.modal-title')?.textContent ?? '',
			items: modal ? modal.querySelectorAll('.follow-list-item').length : 0,
			empty: !!modal?.querySelector('.alert2'),
			loading: (modal?.innerText ?? '').includes('読み込んでいます'),
		};
	});
	check('follow-list: モーダルが開く', followModal.checked && followModal.title.includes('フォロワー'), JSON.stringify({ checked: followModal.checked, title: followModal.title }));
	check('follow-list: 一覧または空表示', !followModal.loading && (followModal.items > 0 || followModal.empty), JSON.stringify({ items: followModal.items, empty: followModal.empty }));
	await shot(page, 'followers-modal');
	await page.keyboard.press('Escape');
	await page.click('.modal-close').catch(() => {});
	await page.waitForTimeout(300);

	/* ---------------- ライト/ダーク/モバイル ---------------- */
	const darkContext = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
	await darkContext.addCookies([{ name: 'isDark', value: 'true', url: BASE }]);
	await darkContext.addInitScript(() => { try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {} });
	const darkPage = await darkContext.newPage();
	await darkPage.goto(BASE + '/user/' + encodeURIComponent(USER), { waitUntil: 'load' });
	await waitTurbo(darkPage);
	check('dark: dark.css が読み込まれる', await darkPage.locator('link#dark-mode-css').count() === 1);
	check('dark: 左カードの背景が暗色', await darkPage.evaluate(() => {
		const el = document.querySelector('.user-profile-card');
		if (!el) return false;
		const bg = getComputedStyle(el).backgroundColor;
		const m = bg.match(/\d+/g);
		return !!m && parseInt(m[0], 10) < 80;
	}));
	await shot(darkPage, 'dark');
	await darkContext.close();

	const mobileContext = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'ja-JP', isMobile: true });
	await mobileContext.addInitScript(() => { try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {} });
	const mobilePage = await mobileContext.newPage();
	await mobilePage.goto(BASE + '/user/' + encodeURIComponent(USER), { waitUntil: 'load' });
	await waitTurbo(mobilePage);
	const mobileGrid = await mobilePage.evaluate(() => {
		const el = document.querySelector('.user-page');
		return el ? getComputedStyle(el).gridTemplateColumns : '';
	});
	check('mobile: 1カラム', mobileGrid.trim().split(/\s+/).length === 1, mobileGrid);
	check('mobile: 横スクロールなし', await mobilePage.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2));
	await shot(mobilePage, 'mobile');
	await mobileContext.close();
	await context.close();

	/* ---------------- ログイン: フォロー・報告モーダル ---------------- */
	const authContext = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
	await authContext.addInitScript(() => { try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {} });
	const login = await authContext.request.post(BASE + '/api/act/login', {
		data: { user: 'test-account', password: 'testpass123', 'cf-turnstile-response': '' },
		headers: { 'Content-Type': 'application/json' },
	});
	const loginJson = await login.json().catch(() => null);
	check('auth: test-account ログイン', login.status() === 200 && loginJson && loginJson.status === true);
	if (loginJson && loginJson.status === true) {
		const authPage = await authContext.newPage();
		await authPage.goto(BASE + '/user/' + encodeURIComponent(USER), { waitUntil: 'load' });
		await waitTurbo(authPage);
		check('auth: フォローボタン表示', await authPage.locator('[data-follow-user="' + USER + '"]').count() === 1);
		check('auth: 報告ボタン（アイコンのみ）', await authPage.locator('[data-report-user="' + USER + '"]').count() === 1);

		const followersBefore = await authPage.locator('[data-followers-count]').first().innerText().catch(() => '');
		const followRespPromise = authPage.waitForResponse((r) => r.url().includes('/api/user/follow') && r.status() === 200, { timeout: 10000 }).catch(() => null);
		await authPage.click('[data-follow-user="' + USER + '"]');
		const followResp = await followRespPromise;
		check('auth: フォロー API 成功', !!followResp);
		await authPage.waitForTimeout(500);
		const followersAfter = await authPage.locator('[data-followers-count]').first().innerText().catch(() => '');
		check('auth: フォロワー数が増える', followersAfter !== followersBefore, followersBefore + ' -> ' + followersAfter);
		check('auth: フォロー中表示に変化', (await authPage.locator('[data-follow-user="' + USER + '"]').getAttribute('data-following')) === '1');
		await shot(authPage, 'following');
		const unfollowRespPromise = authPage.waitForResponse((r) => r.url().includes('/api/user/follow') && r.status() === 200, { timeout: 10000 }).catch(() => null);
		await authPage.click('[data-follow-user="' + USER + '"]');
		await unfollowRespPromise;
		await authPage.waitForTimeout(300);

		await authPage.click('[data-report-user="' + USER + '"]');
		await authPage.waitForTimeout(400);
		const reportModal = await authPage.evaluate(() => {
			const toggle = document.querySelector('#modal-terms, .modal-toggle');
			const modal = document.querySelector('.modal');
			return {
				checked: !!(toggle && toggle.checked),
				text: modal ? modal.innerText : '',
				select: !!document.querySelector('.modal-body select'),
				textarea: !!document.querySelector('.modal-body textarea'),
			};
		});
		check('report: モーダルが開く', reportModal.checked);
		check('report: 理由 select と詳細 textarea', reportModal.select && reportModal.textarea, JSON.stringify({ select: reportModal.select, textarea: reportModal.textarea }));
		check('report: 見出しに報告', reportModal.text.includes('報告'));
		await shot(authPage, 'report-modal');
		await authPage.keyboard.press('Escape');
		await authPage.close();

		/* ---------------- プロフィール編集: リンク（最大5件） ---------------- */
		const editPayload = {
			name: 'テストアカウント',
			email: 'test@example.com',
			desc: '',
			location: '',
			pass0: '', pass1: '', pass2: '',
			'cf-turnstile-response': '',
			links: [
				{ name: 'Example', url: 'example.com' },
				{ name: 'Site', url: 'https://example.org' },
			],
		};
		const saveLinks = await authContext.request.post(BASE + '/api/act/edit', {
			data: editPayload,
			headers: { 'Content-Type': 'application/json' },
		});
		const saveLinksJson = await saveLinks.json().catch(() => null);
		check('link: プロフィールリンク2件を保存', saveLinks.status() === 200 && saveLinksJson && saveLinksJson.status === true, JSON.stringify(saveLinksJson));

		const linkPage = await authContext.newPage();
		await linkPage.goto(BASE + '/user/test-account', { waitUntil: 'load' });
		await waitTurbo(linkPage);
		check('link: 左カードにリンク一覧', await linkPage.locator('.user-links .user-link').count() === 2);
		const linkText = await linkPage.locator('.user-links').innerText().catch(() => '');
		check('link: リンク名とホスト表示', linkText.includes('Example') && linkText.includes('example.org'), linkText.replace(/\s+/g, ' ').slice(0, 100));
		check('link: rel="me" が付与される', await linkPage.locator('.user-links .user-link[rel~="me"]').count() === 2);
		await shot(linkPage, 'links');
		await linkPage.close();

		const editViewPage = await authContext.newPage();
		await editViewPage.goto(BASE + '/account/info/edit', { waitUntil: 'load' });
		await waitTurbo(editViewPage);
		check('link: プロフィール編集にリンク行', await editViewPage.locator('[data-profile-link-rows] .profile-link-row').count() === 2);
		check('link: 削除ボタンが赤 outline', await editViewPage.locator('[data-profile-link-rows] [data-link-remove].btn.outline.red').count() === 2);
		check('link: 送信ボタンに data-edit-submit', await editViewPage.locator('.act-edit-form [data-edit-submit]').count() === 1);
		check('link: 本人確認バッジの要素', await editViewPage.locator('[data-profile-link-rows] [data-link-verified]').count() === 2);
		await shot(editViewPage, 'edit-links');

		/* ---------------- リンク保存後も削除ボタンが置換されない（回帰） ---------------- */
		const saveLinkResponse = editViewPage.waitForResponse((r) => r.url().includes('/api/act/edit') && r.status() === 200, { timeout: 15000 }).catch(() => null);
		await editViewPage.click('[data-edit-submit]');
		await saveLinkResponse;
		await editViewPage.waitForTimeout(600);
		const deleteButtons = editViewPage.locator('[data-profile-link-rows] [data-link-remove]');
		check('link: 保存後も削除ボタンが残る（置換バグ回帰）', await deleteButtons.count() === 2);
		const firstDelete = deleteButtons.first();
		const firstDeleteText = (await firstDelete.innerText().catch(() => '')).trim();
		const firstDeleteClass = (await firstDelete.getAttribute('class').catch(() => '')) || '';
		check('link: 削除ボタンが「変更」に置き換わらない', firstDeleteText === '' && firstDeleteClass.includes('outline') && firstDeleteClass.includes('red'), firstDeleteText + ' / ' + firstDeleteClass);
		await deleteButtons.first().click();
		check('link: 削除ボタンで行が消える', await editViewPage.locator('[data-profile-link-rows] .profile-link-row').count() === 1);
		await editViewPage.click('[data-link-add]');
		check('link: 追加ボタンで行が増える', await editViewPage.locator('[data-profile-link-rows] .profile-link-row').count() === 2);
		await editViewPage.close();

		// 後片付け: リンクを空に戻す
		await authContext.request.post(BASE + '/api/act/edit', {
			data: { ...editPayload, links: [] },
			headers: { 'Content-Type': 'application/json' },
		});
	}
	await authContext.close();
} finally {
	await browser.close();
}

check('console/page errors なし', consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | '));
console.log('');
console.log('RESULT: ' + (failed === 0 ? 'ALL OK' : failed + ' FAILED') + ' / ' + results.length);
process.exit(failed === 0 ? 0 : 1);
