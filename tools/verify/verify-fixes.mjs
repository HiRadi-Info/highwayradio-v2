/**
 * 修正フェーズ（アカウント/お知らせ）の受け入れ検証。
 * 実行: node tools/verify/verify-fixes.mjs
 * 前提: http://127.0.0.1:8080 で V2 開発サーバーが起動、highwayradio_act（V1 と共通）に test-account が存在。
 */
import { createRequire } from 'node:module';
import path from 'node:path';
import { mkdir } from 'node:fs/promises';

const require = createRequire(path.resolve('tools/verify/package.json'));
const { chromium } = require('playwright-core');

const BASE = process.env.HWR_BASE || 'http://127.0.0.1:8080';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const OUT = path.resolve('tools/verify/fix-shots');

const results = [];
let failed = 0;
function check(name, ok, detail = '') {
	results.push({ name, ok, detail: String(detail ?? '') });
	if (!ok) failed++;
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' — ' + detail : ''));
}

const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const context = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
await context.addInitScript(() => { try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) {} });
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
page.on('pageerror', (e) => pageErrors.push(e.message));
page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
const resetErrors = () => { pageErrors.length = 0; consoleErrors.length = 0; };
const filteredErrors = () => ({
	page: pageErrors.filter((e) => !/Turnstile|challenges\.cloudflare\.com/i.test(e)).slice(0, 4),
	console: consoleErrors.filter((e) => !/404|Failed to load resource|net::ERR|gravatar/i.test(e)).slice(0, 4),
});
const waitTurbo = () => page.waitForFunction(() => document.documentElement.dataset.turboReady === '1', null, { timeout: 15000 }).catch(() => {});
async function shot(name) { try { await mkdir(OUT, { recursive: true }); await page.screenshot({ path: path.join(OUT, name + '.png'), fullPage: false }); } catch (e) { /* ignore */ } }

try {
	await mkdir(OUT, { recursive: true });
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo();
	const login = await page.evaluate(async () => {
		const res = await fetch('/api/act/login', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ user: 'test-account', password: 'testpass123', 'cf-turnstile-response': '' }),
		});
		let json = null;
		try { json = await res.json(); } catch (e) {}
		return { status: res.status, json };
	});
	check('login(api) status true', login.status === 200 && login.json?.status === true, JSON.stringify(login.json));

	// ---------- 1. /api/notice ----------
	const apiNotice = await page.evaluate(async () => {
		const out = {};
		for (const u of ['/api/notice?for=normal', '/api/notice?for=act']) {
			const res = await fetch(u, { credentials: 'same-origin' });
			let json = null;
			try { json = await res.json(); } catch (e) {}
			out[u] = { status: res.status, ok: json?.status === true && Array.isArray(json.notice), count: Array.isArray(json?.notice) ? json.notice.length : null };
		}
		return out;
	});
	check('/api/notice?for=normal 200 + notice[]', apiNotice['/api/notice?for=normal']?.ok === true, JSON.stringify(apiNotice['/api/notice?for=normal']));
	check('/api/notice?for=act 200 + notice[]', apiNotice['/api/notice?for=act']?.ok === true, JSON.stringify(apiNotice['/api/notice?for=act']));

	// ---------- 2. Top お知らせカード → モーダル ----------
	resetErrors();
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(800);
	const cards = await page.locator('[data-notice-open]').count();
	check('Top: お知らせカードが存在', cards > 0, 'cards=' + cards);
	if (cards > 0) {
		await page.locator('[data-notice-open]').first().click();
		await page.waitForTimeout(1500);
		const modal = await page.evaluate(() => ({
			checked: document.getElementById('modal-terms')?.checked ?? null,
			title: document.querySelector('.modal-title')?.textContent ?? '',
			bodyLen: (document.querySelector('.modal-body')?.innerText ?? '').trim().length,
		}));
		check('Top: カードクリックでモーダルが開く', modal.checked === true, JSON.stringify(modal));
		check('Top: モーダル本文あり', modal.bodyLen > 0, 'bodyLen=' + modal.bodyLen);
	}
	check('Top: JSエラーなし', filteredErrors().page.length === 0 && filteredErrors().console.length === 0, JSON.stringify(filteredErrors()));
	await shot('top-notice');

	// ---------- 3. /account/notice お知らせが出る ----------
	resetErrors();
	const noticeResp = await page.goto(BASE + '/account/notice', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(2000);
	const noticeState = await page.evaluate(() => {
		const el = document.querySelector('.notice-display');
		return { exists: !!el, text: (el?.innerText ?? '').trim(), items: el ? el.querySelectorAll('.notice-item, .alert2').length : 0 };
	});
	check('/account/notice 200', noticeResp?.status() === 200, 'status=' + noticeResp?.status());
	check('/account/notice: 描画された（読み込み中のまま/空でない）', noticeState.exists && noticeState.text.length > 0, JSON.stringify(noticeState));
	check('/account/notice: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));
	await shot('account-notice');

	// ---------- 4. 通知ポップオーバー（ヘッダー常設ベル）----------
	resetErrors();
	const notifPageResp = await page.goto(BASE + '/account/info/notifications', { waitUntil: 'load' });
	check('通知ページ廃止（/account/info/notifications 404）', notifPageResp?.status() === 404, 'status=' + notifPageResp?.status());

	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo();
	const bellCount = await page.locator('[data-btn="notificationMenu"]').count();
	check('通知: ヘッダーベル常設', bellCount === 1, 'count=' + bellCount);
	if (bellCount > 0) {
		await page.locator('[data-btn="notificationMenu"]').first().click();
		await page.waitForTimeout(1500);
		const notifPopover = await page.evaluate(() => {
			const pop = document.querySelector('.menu-popover');
			return {
				exists: !!pop,
				title: pop?.querySelector('.menu-popover-head span')?.textContent ?? '',
				text: (pop?.querySelector('.menu-popover-body')?.innerText ?? '').trim(),
				items: pop ? pop.querySelectorAll('.notification-item').length : 0,
				readAll: !!pop?.querySelector('[data-notification-read-all]'),
				settings: !!pop?.querySelector('[data-notification-settings-link]'),
				badge: !!document.querySelector('[data-notification-badge]'),
			};
		});
		check('通知: ポップオーバーが開く', notifPopover.exists && notifPopover.title.includes('通知'), JSON.stringify({ exists: notifPopover.exists, title: notifPopover.title }));
		check('通知: 読み込み中でない', notifPopover.text.length > 0 && !notifPopover.text.includes('読み込み中'), notifPopover.text.slice(0, 80));
		check('通知: 一覧・すべて既読・通知設定リンク', notifPopover.readAll && notifPopover.settings, JSON.stringify({ readAll: notifPopover.readAll, settings: notifPopover.settings }));
		check('通知: 未読バッジ要素', notifPopover.badge === true);
		check('通知: JSエラーなし', filteredErrors().page.length === 0 && filteredErrors().console.length === 0, JSON.stringify(filteredErrors()));
		await shot('notification-popover');
		await page.keyboard.press('Escape');
	}

	// ---------- 5. /account/info/favorites ----------
	resetErrors();
	await page.goto(BASE + '/account/info/favorites', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(2000);
	const favText = await page.evaluate(() => (document.getElementById('favTiles')?.innerText ?? '').trim());
	check('お気に入り: 読み込み中でない', favText.length > 0 && !favText.includes('読み込み中'), favText.slice(0, 80));
	check('お気に入り: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));
	await shot('account-favorites');

	// ---------- 6. /account/survey 地図 + 作成/編集導線 ----------
	resetErrors();
	const surveyResp = await page.goto(BASE + '/account/survey', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(4000);
	const surveyState = await page.evaluate(() => {
		const el = document.getElementById('survey-map');
		return {
			exists: !!el,
			isContainer: el ? el.classList.contains('leaflet-container') : false,
			markers: el ? el.querySelectorAll('.leaflet-marker-icon').length : 0,
			paths: el ? el.querySelectorAll('path').length : 0,
		};
	});
	check('/account/survey 200', surveyResp?.status() === 200, 'status=' + surveyResp?.status());
	check('/account/survey: Leaflet 地図が出る', surveyState.isContainer === true && surveyState.paths > 0, JSON.stringify(surveyState));
	check('/account/survey: 局マーカーが出る', surveyState.markers > 0, 'markers=' + surveyState.markers);
	let surveyPopupLinks = [];
	if (surveyState.markers > 0) {
		await page.evaluate(() => {
			const markers = document.querySelectorAll('#survey-map .leaflet-marker-icon');
			markers[Math.floor(markers.length / 2)]?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
		});
		await page.waitForTimeout(1200);
		surveyPopupLinks = await page.evaluate(() => Array.from(document.querySelectorAll('#survey-map .leaflet-popup-content a')).map((a) => a.getAttribute('href')));
	}
	check('/account/survey: popup に「新規調査」リンク', surveyPopupLinks.some((h) => h && h.includes('/account/survey/add?map=')), JSON.stringify(surveyPopupLinks));
	check('/account/survey: JSエラーなし', filteredErrors().page.length === 0 && filteredErrors().console.length === 0, JSON.stringify(filteredErrors()));
	await shot('account-survey');

	// ---------- 7. /account/check 局ポップアップの編集ボタン ----------
	resetErrors();
	const checkResp = await page.goto(BASE + '/account/check', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(3500);
	const checkState = await page.evaluate(() => {
		const el = document.getElementById('map');
		return {
			isContainer: el ? el.classList.contains('leaflet-container') : false,
			markers: el ? el.querySelectorAll('.leaflet-marker-icon').length : 0,
			detailUrl: el?.dataset.detailUrl ?? '',
		};
	});
	check('/account/check 200', checkResp?.status() === 200, 'status=' + checkResp?.status());
	check('/account/check: 地図が出る', checkState.isContainer === true, JSON.stringify(checkState));
	let checkPopupLinks = [];
	if (checkState.markers > 0) {
		await page.evaluate(() => {
			const markers = document.querySelectorAll('#map .leaflet-marker-icon');
			markers[Math.floor(markers.length / 2)]?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
		});
		await page.waitForTimeout(1200);
		checkPopupLinks = await page.evaluate(() => Array.from(document.querySelectorAll('#map .leaflet-popup-content a')).map((a) => a.getAttribute('href')));
	}
	check('/account/check: popup に編集ボタン', checkPopupLinks.some((h) => h && h.startsWith('/account/check/edit?id=')), JSON.stringify(checkPopupLinks));
	check('/account/check: JSエラーなし', filteredErrors().page.length === 0 && filteredErrors().console.length === 0, JSON.stringify(filteredErrors()));
	await shot('account-check');

	// ---------- 8. 作成・編集画面が実際に開ける ----------
	resetErrors();
	const addResp = await page.goto(BASE + '/account/check/add', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(3000);
	const addState = await page.evaluate(() => {
		const el = document.getElementById('map-editor');
		return {
			form: !!document.querySelector('.check-add-form'),
			mapEditor: !!el && el.classList.contains('leaflet-container'),
			prefOptions: document.querySelectorAll('#pref option').length,
		};
	});
	check('/account/check/add: フォーム + ラインエディター地図', addState.form && addState.mapEditor, JSON.stringify(addState));
	check('/account/check/add: 都道府県が選択できる', addState.prefOptions >= 47, 'options=' + addState.prefOptions);
	await shot('account-check-add');

	const surveyAddResp = await page.goto(BASE + '/account/survey/add?map=test', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(1200);
	const surveyAddState = await page.evaluate(() => ({
		form: !!document.querySelector('.survey-add-form'),
		date: !!document.getElementById('date'),
		images: !!document.getElementById('images'),
	}));
	check('/account/survey/add: 作成フォーム', surveyAddResp?.status() === 200 && surveyAddState.form && surveyAddState.date && surveyAddState.images, JSON.stringify(surveyAddState));
	await shot('account-survey-add');

	// 編集画面は実在する局IDで route 到達性を確認（既存データが無くてもフォームは表示される）
	const anyStationId = await page.evaluate(async () => {
		const res = await fetch('/api/map/stations');
		const json = await res.json();
		return json?.data?.[0]?.id ?? '';
	});
	if (anyStationId) {
		const editResp = await page.goto(BASE + '/account/check/edit?id=' + encodeURIComponent(anyStationId), { waitUntil: 'load' });
		await waitTurbo();
		await page.waitForTimeout(2500);
		const editState = await page.evaluate(() => ({
			form: !!document.querySelector('.check-edit-form'),
			mapEditor: document.getElementById('map-editor')?.classList.contains('leaflet-container') ?? false,
		}));
		check('/account/check/edit: 編集フォーム + ラインエディター地図', editResp?.status() === 200 && editState.form && editState.mapEditor, JSON.stringify(editState));
		await shot('account-check-edit');
	}

	// ---------- 9. Gravatar ----------
	// ブラウザの fetch(redirect:'manual') は opaqueredirect（status 0）になるため、
	// Playwright の APIRequestContext でリダイレクトを追わずに確認する。
	resetErrors();
	const gravatarApi = context.request;
	const g1res = await gravatarApi.get(BASE + '/api/act/img?id=yu-', { maxRedirects: 0, headers: { Cookie: (await context.cookies()).map((c) => c.name + '=' + c.value).join('; ') } });
	const g1 = { status: g1res.status(), loc: g1res.headers()['location'] ?? '' };
	check('Gravatar: yu- は gravatar.com へリダイレクト', g1.status === 302 && String(g1.loc).startsWith('https://www.gravatar.com/avatar/'), JSON.stringify(g1));
	const g2res = await gravatarApi.get(BASE + '/api/act/img?id=test-account', { maxRedirects: 0, headers: { Cookie: (await context.cookies()).map((c) => c.name + '=' + c.value).join('; ') } });
	const g2 = { status: g2res.status(), ct: g2res.headers()['content-type'] ?? '' };
	check('Gravatar: 未登録ユーザーは SVG フォールバック', g2.status === 200 && String(g2.ct).includes('image/svg+xml'), JSON.stringify(g2));

	// ---------- 10. 更新履歴の左タブ（2カラム・タブ切替） ----------
	resetErrors();
	const historyResp = await page.goto(BASE + '/history/E14-%E5%B8%82%E5%B7%9D', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(1000);
	const historyState = await page.evaluate(() => {
		const tabs = document.querySelectorAll('.history-tab');
		const contents = document.querySelectorAll('.history-content');
		const box = document.querySelector('.history-tabs');
		return {
			tabs: tabs.length,
			contents: contents.length,
			visibleContents: Array.from(contents).filter((c) => getComputedStyle(c).display !== 'none').length,
			tabBox: box ? { display: getComputedStyle(box).display, width: box.getBoundingClientRect().width } : null,
			columns: document.querySelector('.history-container') ? getComputedStyle(document.querySelector('.history-container')).gridTemplateColumns : '',
		};
	});
	check('/history: 200', historyResp?.status() === 200, 'status=' + historyResp?.status());
	check('/history: 左タブが表示される', historyState.tabs > 0 && historyState.tabBox?.display !== 'none' && historyState.tabBox?.width > 100, JSON.stringify(historyState.tabBox));
	check('/history: 2カラム（タブ + diff）', String(historyState.columns).split(' ').length === 2, historyState.columns);
	check('/history: 内容は1件だけ表示（一覧化していない）', historyState.visibleContents === 1 && historyState.contents === historyState.tabs, JSON.stringify({ visible: historyState.visibleContents, contents: historyState.contents, tabs: historyState.tabs }));
	if (historyState.tabs >= 2) {
		await page.locator('.history-tab').nth(1).click();
		await page.waitForTimeout(500);
		const switched = await page.evaluate(() => {
			const tab = document.querySelector('.history-tab.active');
			const visible = Array.from(document.querySelectorAll('.history-content')).filter((c) => getComputedStyle(c).display !== 'none');
			return { tabId: tab?.dataset.id ?? '', visibleId: visible[0]?.id ?? '', count: visible.length };
		});
		check('/history: タブクリックで切り替わる', switched.count === 1 && switched.visibleId === 'history-' + switched.tabId, JSON.stringify(switched));
	}
	check('/history: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));
	await shot('history');

	// ---------- 11. 既存主要ページの回帰 ----------
	resetErrors();
	await page.goto(BASE + '/map', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(4000);
	const mapState = await page.evaluate(() => {
		const el = document.getElementById('map');
		return { isContainer: el ? el.classList.contains('leaflet-container') : false, markers: el ? el.querySelectorAll('.leaflet-marker-icon').length : 0, paths: el ? el.querySelectorAll('path').length : 0, editAttr: el?.dataset.detailUrl ?? '' };
	});
	check('/map: Leaflet + マーカー', mapState.isContainer && mapState.markers > 50 && mapState.paths > 50, JSON.stringify(mapState));
	check('/map: 編集ボタン属性なし', mapState.editAttr === '', 'detailUrl=' + mapState.editAttr);
	check('/map: JSエラーなし', filteredErrors().page.length === 0 && filteredErrors().console.length === 0, JSON.stringify(filteredErrors()));
	await shot('map-regression');

	resetErrors();
	await page.goto(BASE + '/detail/E14-%E5%B8%82%E5%B7%9D', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(3500);
	const detailState = await page.evaluate(() => ({
		detailMap: !!document.getElementById('detail-map')?.classList.contains('leaflet-container'),
		surveyTabs: document.querySelectorAll('.survey-tab').length,
		h1: document.querySelector('h1')?.textContent ?? '',
	}));
	check('/detail: 地図 + 現地調査タブ', detailState.detailMap, JSON.stringify(detailState));
	check('/detail: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));
	await shot('detail-regression');

	resetErrors();
	await page.goto(BASE + '/search', { waitUntil: 'load' });
	await waitTurbo();
	await page.waitForTimeout(1500);
	const searchState = await page.evaluate(() => ({
		frame: !!document.getElementById('search-results'),
		form: !!document.querySelector('form[data-turbo-frame="search-results"]'),
		prefs: document.querySelectorAll('.pref-tile, .pref-grid a').length,
	}));
	check('/search: Turbo Frame とフォーム', searchState.frame && searchState.form, JSON.stringify(searchState));
	check('/search: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));

	// アカウントメニュー（アバター/名前）
	resetErrors();
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo();
	await page.locator('[data-btn="actMenu"]').first().click();
	await page.waitForTimeout(2500);
	const actMenu = await page.evaluate(() => ({
		checked: document.getElementById('modal-terms')?.checked ?? null,
		text: (document.querySelector('.modal-body')?.innerText ?? '').trim(),
		avatar: document.querySelector('.modal-body img')?.getAttribute('src') ?? '',
	}));
	check('アカウントメニュー: ログイン済み情報', actMenu.checked === true && actMenu.text.includes('アカウントホームへ'), actMenu.text.slice(0, 80));
	check('アカウントメニュー: JSエラーなし', filteredErrors().page.length === 0, JSON.stringify(filteredErrors()));
	await shot('account-menu');
} catch (e) {
	check('検証スクリプト例外', false, e?.message ?? String(e));
} finally {
	await browser.close();
}

console.log('\nRESULT: ' + (results.length - failed) + '/' + results.length + ' passed, ' + failed + ' failed');
process.exit(failed > 0 ? 1 : 0);
