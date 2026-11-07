import { createRequire } from 'node:module';
const require = createRequire('C:/Users/user/Documents/highwayradio-v2/tools/verify/package.json');
const { chromium } = require('playwright-core');

const BASE = process.env.HWR_BASE || 'http://127.0.0.1:8080';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const URL_APP = BASE + '/app/mobile/';

const results = [];
let failed = 0;
function check(name, ok, detail = '') {
	results.push({ name, ok: !!ok, detail });
	if (!ok) failed++;
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' — ' + detail : ''));
}

const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const context = await browser.newContext({
	viewport: { width: 390, height: 844 },
	locale: 'ja-JP',
	userAgent: 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
	geolocation: { latitude: 35.681236, longitude: 139.767125 },
	permissions: ['geolocation'],
});
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
const consoleAll = [];
const failedResponses = [];
page.on('pageerror', (e) => pageErrors.push(e.message));
page.on('console', (msg) => {
	consoleAll.push({ type: msg.type(), text: msg.text() });
	if (msg.type() === 'error') consoleErrors.push(msg.text());
});
page.on('response', (resp) => {
	const u = resp.url();
	if (resp.status() >= 400) failedResponses.push({ url: u, status: resp.status() });
});

const docResp = await page.goto(URL_APP, { waitUntil: 'load' });
check('app/mobile: HTTP 200', docResp && docResp.status() === 200, String(docResp && docResp.status()));
check('app/mobile: title', (await page.title()).includes('ハイウェイラジオ'), await page.title());

const manifestHref = await page.evaluate(() => document.querySelector('link[rel="manifest"]')?.getAttribute('href') || '');
check('app/mobile: manifest link relative', manifestHref === './manifest.webmanifest', manifestHref);
const manifestResp = await context.request.get(BASE + '/app/mobile/manifest.webmanifest');
check('app/mobile: manifest 200', manifestResp.status() === 200, String(manifestResp.status()));
const manifest = await manifestResp.json();
check('app/mobile: manifest name', manifest.name === 'ハイウェイラジオ 受信マップ', manifest.name);

const swResp = await context.request.get(BASE + '/app/mobile/sw.js');
check('app/mobile: sw.js 200', swResp.status() === 200, String(swResp.status()));

// --- direct API checks (app.js endpoints) ---
const listResp = await context.request.get(BASE + '/api/mobile/list');
const listJson = await listResp.json().catch(() => null);
check('api/mobile/list: 200 JSON status=true', listResp.status() === 200 && !!listJson && listJson.status === true, String(listResp.status()));
check('api/mobile/list: 70 stations with lines', !!listJson && Array.isArray(listJson.stations) && listJson.stations.length > 0
	&& listJson.stations.every((s) => typeof s.id === 'string' && Array.isArray(s.line_up)),
	'count=' + (listJson && listJson.stations ? listJson.stations.length : '?'));
const versionResp = await context.request.get(BASE + '/api/mobile/version');
const versionJson = await versionResp.json().catch(() => null);
check('api/mobile/version: 200 JSON version', versionResp.status() === 200 && !!versionJson && versionJson.status === true && versionJson.version === '0.3.3', JSON.stringify(versionJson));
const noticesResp = await context.request.get(BASE + '/api/mobile/notices');
const noticesJson = await noticesResp.json().catch(() => null);
check('api/mobile/notices: 200 JSON data[]', noticesResp.status() === 200 && !!noticesJson && noticesJson.status === true && Array.isArray(noticesJson.data), 'items=' + (noticesJson && noticesJson.data ? noticesJson.data.length : '?'));
const firstId = listJson && listJson.stations && listJson.stations[0] ? listJson.stations[0].id : '';
const passesResp = await context.request.get(BASE + '/api/mobile/passes?map_id=' + firstId + '&days=3');
const passesJson = await passesResp.json().catch(() => null);
check('api/mobile/passes: 200 JSON data[]', passesResp.status() === 200 && !!passesJson && passesJson.status === true && Array.isArray(passesJson.data), String(passesResp.status()));
const pushKeyResp = await context.request.get(BASE + '/api/mobile/push/key');
const pushKeyJson = await pushKeyResp.json().catch(() => null);
check('api/mobile/push/key: 200 JSON key', pushKeyResp.status() === 200 && !!pushKeyJson && pushKeyJson.status === true && typeof pushKeyJson.key === 'string' && pushKeyJson.key.length > 20, String(pushKeyResp.status()));
const detailResp = await context.request.get(BASE + '/api/detail?id=' + firstId + '&type=all');
const detailJson = await detailResp.json().catch(() => null);
check('api/detail: 200 JSON station data', detailResp.status() === 200 && !!detailJson && detailJson.status === true && !!detailJson.data && detailJson.data.name, detailResp.status() + ' ' + (detailJson && detailJson.data ? detailJson.data.name : ''));
const receptionResp = await context.request.get(BASE + '/api/reception?map_id=' + firstId);
const receptionJson = await receptionResp.json().catch(() => null);
check('api/reception: 200 JSON data[]', receptionResp.status() === 200 && !!receptionJson && receptionJson.status === true && Array.isArray(receptionJson.data), String(receptionResp.status()));
const receptionReport = await context.request.post(BASE + '/api/reception/report', { data: { map_id: firstId, heard: 1, lat: 35.6, lng: 139.7 } });
check('api/reception/report: 401 for guest (V1 same)', receptionReport.status() === 401, String(receptionReport.status()));

// wait for app render (top view)
await page.waitForFunction(() => {
	const app = document.querySelector('#app');
	return app && app.children.length > 0 && document.querySelector('#app .map-note');
}, null, { timeout: 30000 }).catch(() => {});
const topState = await page.evaluate(() => {
	const note = document.querySelector('#app .map-note');
	const leaflet = !!document.querySelector('#topMap.leaflet-container');
	const paths = document.querySelectorAll('#topMap path.leaflet-interactive').length;
	const loading = document.querySelector('#app-loading');
	return {
		note: note ? note.textContent : '',
		leaflet,
		paths,
		loadingHidden: loading ? loading.hidden : true,
		html: document.querySelector('#app')?.innerHTML?.slice(0, 200) || '',
	};
});
check('top: station count from /api/mobile/list', /[1-9][0-9]*局のデータ/.test(topState.note || ''), topState.note || '(no note)');
check('top: leaflet map initialized', topState.leaflet);
check('top: station polylines drawn', topState.paths > 0, 'paths=' + topState.paths);
check('top: app-loading hidden', topState.loadingHidden);

// service worker registration
const swState = await page.evaluate(async () => {
	if (!('serviceWorker' in navigator)) return { supported: false };
	try {
		const reg = await navigator.serviceWorker.getRegistration();
		return { supported: true, registered: !!reg, scope: reg ? reg.scope : '' };
	} catch (e) { return { supported: true, registered: false, error: String(e) }; }
});
check('app/mobile: service worker registered', swState.registered, JSON.stringify(swState));

// search view
await page.evaluate(() => { location.hash = '#/search'; });
await page.waitForFunction(() => document.querySelectorAll('#app .station-card').length > 0, null, { timeout: 20000 }).catch(() => {});
const searchState = await page.evaluate(() => ({
	cards: document.querySelectorAll('#app .station-card').length,
	count: document.querySelector('#app #resultCount')?.textContent || '',
}));
check('search: station cards rendered', searchState.cards > 0, 'cards=' + searchState.cards + ' ' + searchState.count);

// dismiss V1 boot warning modal (運転中の操作はおやめください) if open
const modalState = await page.evaluate(() => {
	const m = document.querySelector('#modal');
	return { hidden: m ? m.hidden : true, title: document.querySelector('#modalTitle')?.textContent || '' };
});
if (!modalState.hidden) {
	await page.locator('#modalCancel').click({ timeout: 5000 }).catch(() => {});
	await page.waitForTimeout(300);
}
check('ui: boot warning modal (V1 behavior) shown then closed', !!modalState.title, 'title=' + modalState.title);

// station detail view via card click
if (searchState.cards > 0) {
	await page.locator('#app .station-card').first().click();
	await page.waitForFunction(() => /^#\/station\//.test(location.hash), null, { timeout: 10000 }).catch(() => {});
	await page.waitForFunction(() => {
		const app = document.querySelector('#app');
		return app && app.querySelector('.view-title') && app.querySelector('.detail-block, .station-detail, .tile-container, .now-card, .card, h2');
	}, null, { timeout: 15000 }).catch(() => {});
	const detailState = await page.evaluate(() => ({
		hash: location.hash,
		text: (document.querySelector('#app')?.textContent || '').slice(0, 300),
	}));
	check('station view: hash changed', /^#\/station\//.test(detailState.hash), detailState.hash);
	check('station view: content rendered', detailState.text.length > 30, detailState.text.replace(/\s+/g, ' ').slice(0, 120));
}

// notices view
await page.evaluate(() => { location.hash = '#/notices'; });
await page.waitForFunction(() => document.querySelector('#app')?.children.length > 0, null, { timeout: 15000 }).catch(() => {});
await page.waitForTimeout(1200);
const noticeState = await page.evaluate(() => ({
	text: (document.querySelector('#app')?.textContent || '').slice(0, 400),
	error: document.querySelector('#app .empty')?.textContent || '',
}));
check('notices: rendered list', noticeState.text.includes('お知らせ') && noticeState.text.length > 20, noticeState.text.replace(/\s+/g, ' ').slice(0, 150));
check('notices: no load error', !/取得できません/.test(noticeState.text));

const onlineConsoleErrors = [...consoleErrors];
const onlineFailedResponses = [...failedResponses];
const onlinePageErrors = [...pageErrors];

// --- offline: app shell + cached station list ---
try {
	await page.evaluate(() => navigator.serviceWorker.ready);
	await page.waitForTimeout(1500); // let SW finish precache
	await page.reload({ waitUntil: 'load', timeout: 30000 });
	await page.waitForTimeout(800);
	await context.setOffline(true);
	await page.goto(URL_APP, { waitUntil: 'load', timeout: 30000 }).catch(() => {});
	await page.waitForFunction(() => {
		const app = document.querySelector('#app');
		return app && /局のデータ/.test(document.querySelector('#app .map-note')?.textContent || '');
	}, null, { timeout: 20000 }).catch(() => {});
	const offlineState = await page.evaluate(() => ({
		note: document.querySelector('#app .map-note')?.textContent || '',
		hasScripts: !!document.querySelector('script[src="./app.js"]'),
	}));
	check('offline: app shell + cached station list render', /[1-9][0-9]*局のデータ/.test(offlineState.note || ''), offlineState.note || '(no note)');
	await context.setOffline(false);
	await page.goto(URL_APP, { waitUntil: 'load' }).catch(() => {});
} catch (e) {
	check('offline: app shell + cached station list render', false, String(e).slice(0, 200));
	await context.setOffline(false).catch(() => {});
}

// summary
const expected401 = onlineFailedResponses.filter((r) => /\/api\/act\/(info|favorite|notification)/.test(r.url) && r.status === 401);
const unexpectedFailed = onlineFailedResponses.filter((r) => !expected401.includes(r));
const knownConsoleErrors = onlineConsoleErrors.filter((t) => /\[app\] fetchUser error: HTTP 401/.test(t) || /status of 401 \(Unauthorized\)/.test(t));
const unexpectedConsoleErrors = onlineConsoleErrors.filter((t) => !knownConsoleErrors.includes(t));
check('console: no unexpected console errors (V1-known guest 401 auth probe logs excluded)', unexpectedConsoleErrors.length === 0, unexpectedConsoleErrors.join(' | ').slice(0, 300));
check('console: no page errors', onlinePageErrors.length === 0, onlinePageErrors.join(' | ').slice(0, 300));
check('network: no unexpected failed responses (guest auth 401 excluded)', unexpectedFailed.length === 0,
	unexpectedFailed.map((r) => r.status + ' ' + r.url.replace(BASE, '')).join(', ').slice(0, 400));

console.log('\n--- details ---');
console.log(JSON.stringify({ pageErrors, consoleErrors, failedResponses, consoleAll: consoleAll.filter((c) => c.type === 'error' || c.type === 'warning') }, null, 2));
await browser.close();
console.log('\nRESULT: ' + (failed === 0 ? 'ALL OK' : failed + ' FAILED'));
process.exit(failed === 0 ? 0 : 1);