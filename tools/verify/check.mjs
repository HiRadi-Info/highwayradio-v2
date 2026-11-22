import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const BASE = process.env.HWR_BASE || 'http://127.0.0.1:8080';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const ROOT = path.resolve(process.cwd(), '..', '..');
const OUT = path.join(ROOT, 'docs', 'screenshots', 'v2');

const results = [];
let failed = 0;

function check(name, ok, detail) {
	results.push({ name, ok, detail: detail || '' });
	if (!ok) { failed++; }
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' — ' + detail : ''));
}

async function shot(page, name) {
	try {
		await page.screenshot({ path: path.join(OUT, 'v2-' + name + '.png'), fullPage: false });
	} catch (e) {
		console.log('screenshot failed: ' + name + ' ' + e.message);
	}
}

async function waitTurbo(page) {
	await page.waitForFunction(() => document.documentElement.dataset.turboReady === '1', null, { timeout: 15000 }).catch(() => {});
}

const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const context = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
// 開発サーバーでは初回に「利用上の注意」モーダルが出て操作を妨げるため、事前に非表示にする
await context.addInitScript(() => {
	try { localStorage.setItem('dev-notice-hidden', 'true'); } catch (e) { /* ignore */ }
});
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
page.on('pageerror', (err) => pageErrors.push(err.message));
page.on('console', (msg) => { if (msg.type() === 'error') { consoleErrors.push(msg.text()); } });
const requests = [];
page.on('request', (req) => requests.push({ url: req.url(), type: req.resourceType() }));
const failedResponses = [];
page.on('response', (resp) => { if (resp.status() >= 400) { failedResponses.push({ url: resp.url(), status: resp.status() }); } });

try {
	await mkdir(OUT, { recursive: true });

	// ---------- Home ----------
	const homeResp = await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo(page);
	check('home: status 200', !!homeResp && homeResp.status() === 200, String(homeResp && homeResp.status()));
	check('home: turbo ready', await page.evaluate(() => document.documentElement.dataset.turboReady === '1'));
	check('home: meta view-transition', await page.evaluate(() => {
		const meta = document.querySelector('meta[name="view-transition"]');
		return !!meta && meta.getAttribute('content') === 'same-origin';
	}));
	check('home: header/footer', await page.evaluate(() => !!document.querySelector('.page > header') && !!document.querySelector('.page > footer')));
	check('home: topic rendered', (await page.content()).includes('今日のトピック'));
	check('home: ViewTransition API available', await page.evaluate(() => typeof document.startViewTransition === 'function'));

	// 情報板（/api/info-panel）: 4枚とも文字・前景画像・アイコンが入り、3秒で自動切替する
	await page.waitForFunction(() => {
		const el = document.querySelector('.image-stack[data-id="info-1"] .text-overlay');
		return !!el && el.textContent.trim() !== '';
	}, null, { timeout: 15000 }).catch(() => {});
	const infoPanels = await page.evaluate(() => Array.from(document.querySelectorAll('.image-stack[data-id]')).map((stack) => ({
		id: stack.dataset.id,
		desc1: (stack.querySelector('.text-overlay')?.textContent || '').trim(),
		desc2: (stack.querySelector('.text-overlay-2')?.textContent || '').trim(),
		foreground: !!stack.querySelector('.foreground'),
		icon: !!stack.querySelector('.icon-overlay'),
		fontSize: stack.querySelector('.text-overlay') ? getComputedStyle(stack.querySelector('.text-overlay')).fontSize : '',
	})));
	check('home: info panels filled', infoPanels.length === 4 && infoPanels.every((panel) => panel.desc1 !== '' && panel.desc2 !== ''), JSON.stringify(infoPanels));
	check('home: info panel foreground/icon applied', infoPanels.filter((panel) => panel.foreground).length >= 3 && infoPanels.some((panel) => panel.icon), JSON.stringify(infoPanels.map((panel) => ({ id: panel.id, foreground: panel.foreground, icon: panel.icon }))));
	check('home: info panel text sized', infoPanels.every((panel) => panel.fontSize !== '' && parseFloat(panel.fontSize) > 10), JSON.stringify(infoPanels.map((panel) => panel.fontSize)));
	const infoBeforeRotation = await page.evaluate(() => (document.querySelector('.image-stack[data-id="info-2"] .text-overlay-2')?.textContent || '').trim());
	await page.waitForTimeout(3400);
	const infoAfterRotation = await page.evaluate(() => (document.querySelector('.image-stack[data-id="info-2"] .text-overlay-2')?.textContent || '').trim());
	check('home: info panel auto rotation', infoBeforeRotation !== '' && infoAfterRotation !== '' && infoBeforeRotation !== infoAfterRotation, infoBeforeRotation + ' -> ' + infoAfterRotation);
	check('home: css applied (header bg)', await page.evaluate(() => {
		const header = document.querySelector('header');
		if (!header) { return false; }
		const bg = getComputedStyle(header).backgroundColor;
		return bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent';
	}));
	await shot(page, 'home');

	// ---------- Turbo Drive + prefetch + View Transitions ----------
	await page.evaluate(() => {
		window.__hwrNoReload = 'alive';
		window.__hwrVtUsed = false;
		const original = document.startViewTransition ? document.startViewTransition.bind(document) : null;
		if (original) {
			document.startViewTransition = (cb) => { window.__hwrVtUsed = true; return original(cb); };
		}
	});
	const beforeHover = requests.length;
	const mapLink = page.locator('nav.navbar a[href$="/map"]').first();
	await mapLink.hover();
	await page.waitForTimeout(1500);
	const prefetched = requests.slice(beforeHover).some((r) => {
		const u = r.url.split('?')[0];
		return u.endsWith('/map') && (r.type === 'fetch' || r.type === 'xhr' || r.type === 'document');
	});
	check('turbo: prefetch request on hover', prefetched);
	await mapLink.click();
	await page.waitForFunction(() => location.pathname === '/map', null, { timeout: 20000 }).catch(() => {});
	check('turbo: navigation without full reload', await page.evaluate(() => window.__hwrNoReload === 'alive'));
	check('turbo: View Transition used on navigation', await page.evaluate(() => window.__hwrVtUsed === true));
	await page.waitForSelector('.leaflet-container', { timeout: 25000 }).catch(() => {});
	await page.waitForFunction(() => document.querySelectorAll('path.leaflet-interactive').length > 0, null, { timeout: 25000 }).catch(() => {});

	// ---------- Map ----------
	const mapState = await page.evaluate(() => {
		return {
			container: !!document.querySelector('.leaflet-container'),
			pathCount: document.querySelectorAll('path.leaflet-interactive').length,
			tileCount: document.querySelectorAll('img.leaflet-tile').length,
		};
	});
	check('map: leaflet container', mapState.container);
	check('map: station polylines drawn', mapState.pathCount > 0, 'paths=' + mapState.pathCount);
	check('map: tile layer loaded', mapState.tileCount > 0, 'tiles=' + mapState.tileCount);
	check('map: layer control present', await page.evaluate(() => !!document.querySelector('.leaflet-control-layers')), 'base map switch');
	try {
		await page.locator('.station-icon').first().click({ force: true, timeout: 8000 });
		await page.waitForTimeout(600);
		const popup = await page.evaluate(() => {
			const el = document.querySelector('.leaflet-popup');
			return el ? {
				text: el.textContent.slice(0, 120),
				detailLinks: el.querySelectorAll('a[href*="/detail/"]').length,
				numberingImgs: el.querySelectorAll('img[src*="/data/img/numbering/"]').length,
			} : null;
		});
		check('map: popup opens with detail link', !!popup && popup.detailLinks > 0, popup ? popup.text : 'no popup');
		check('map: popup has numbering image', !!popup && popup.numberingImgs > 0, popup ? 'imgs=' + popup.numberingImgs : 'no popup');
	} catch (e) {
		check('map: popup opens with detail link', false, e.message);
	}
	let operatorLogoFound = false;
	let lastPopupText = '';
	for (let i = 0; i < 8 && !operatorLogoFound; i++) {
		const marker = page.locator('.station-icon').nth(i);
		if ((await marker.count()) === 0) { break; }
		await marker.click({ force: true, timeout: 5000 }).catch(() => {});
		await page.waitForTimeout(350);
		const popupInfo = await page.evaluate(() => {
			const el = document.querySelector('.leaflet-popup');
			if (!el) { return null; }
			return {
				text: el.textContent.slice(0, 120),
				logos: el.querySelectorAll('img[src*="/data/img/E_NEXCO_2"], img[src*="/data/img/C_NEXCO_2"], img[src*="/data/img/W_NEXCO_2"]').length,
			};
		});
		if (popupInfo) {
			lastPopupText = popupInfo.text;
			if (popupInfo.logos > 0) { operatorLogoFound = true; }
		}
	}
	check('map: popup has operator logo', operatorLogoFound, lastPopupText);
	const beforeFilter = await page.evaluate(() => document.querySelectorAll('path.leaflet-interactive').length);
	await page.evaluate(() => {
		document.querySelectorAll('#mapFilterStatus input[type=checkbox]').forEach((cb) => {
			if (cb.value === '0') { cb.checked = false; cb.dispatchEvent(new Event('change', { bubbles: true })); }
		});
	});
	await page.waitForTimeout(1500);
	const afterFilter = await page.evaluate(() => document.querySelectorAll('path.leaflet-interactive').length);
	check('map: filter changes layers', afterFilter !== beforeFilter, 'before=' + beforeFilter + ' after=' + afterFilter);
	await shot(page, 'map');

	// ---------- Settings: map movement data (save/restore/delete) ----------
	await page.locator('[data-btn="settingMenu"]').first().click();
	await page.waitForTimeout(400);
	const settingsState = await page.evaluate(() => ({
		title: (document.querySelector('.modal-title')?.textContent || '').trim(),
		hasRemove: !!document.querySelector('[data-btn="remove-latlng"]'),
	}));
	check('settings: map movement data delete button', settingsState.title.includes('設定') && settingsState.hasRemove, JSON.stringify(settingsState));
	if (settingsState.hasRemove) {
		await page.evaluate(() => { localStorage.setItem('saveLatLng', JSON.stringify({ latlng: { lat: 35.68, lng: 139.76 }, z: 11 })); });
		await page.locator('[data-btn="remove-latlng"]').click();
		await page.waitForTimeout(400);
		const confirmOpen = await page.evaluate(() => (document.querySelector('.modal-title')?.textContent || '').trim() === '地図移動データの削除');
		await page.locator('[data-modal="1"]').click();
		await page.waitForTimeout(600);
		const removedValue = await page.evaluate(() => localStorage.getItem('saveLatLng'));
		check('settings: delete map movement data', confirmOpen && removedValue === null, 'confirm=' + confirmOpen + ' value=' + String(removedValue));
	}

	// 地図を動かすと localStorage saveLatLng に保存される
	await page.evaluate(() => localStorage.removeItem('saveLatLng'));
	const mapBox = await page.locator('#map').boundingBox().catch(() => null);
	if (mapBox) {
		const centerX = mapBox.x + mapBox.width / 2;
		const centerY = mapBox.y + mapBox.height / 2;
		await page.mouse.move(centerX, centerY);
		await page.mouse.down();
		await page.mouse.move(centerX + 90, centerY + 60, { steps: 8 });
		await page.mouse.up();
		await page.waitForTimeout(900);
	}
	const savedAfterDrag = await page.evaluate(() => {
		try {
			const value = JSON.parse(localStorage.getItem('saveLatLng') || 'null');
			return !!(value && value.latlng && Number.isFinite(Number(value.latlng.lat)) && Number.isFinite(Number(value.latlng.lng)) && Number.isFinite(Number(value.z)));
		} catch (error) { return false; }
	});
	check('map: saves movement data on move', savedAfterDrag, 'localStorage saveLatLng');

	// 保存済みの地図移動データから視点が復元される（fitBounds で上書きされない）
	await page.evaluate(() => { localStorage.setItem('saveLatLng', JSON.stringify({ latlng: { lat: 35.681236, lng: 139.767125 }, z: 11 })); });
	const savedViewResp = await page.goto(BASE + '/map', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.waitForSelector('#map .leaflet-container', { timeout: 20000 }).catch(() => {});
	await page.waitForTimeout(1800);
	const restoreState = await page.evaluate(() => {
		const tiles = Array.from(document.querySelectorAll('#map .leaflet-tile')).map((tile) => tile.getAttribute('src') || '');
		return { status: document.readyState, tileCount: tiles.length, z11: tiles.filter((src) => /\/11\//.test(src)).length };
	});
	check('map: restores saved movement data', !!savedViewResp && restoreState.tileCount > 0 && restoreState.z11 > 0, JSON.stringify(restoreState));
	await page.evaluate(() => localStorage.removeItem('saveLatLng'));

	// ---------- Search (Turbo Frame) ----------
	await page.goto(BASE + '/search', { waitUntil: 'load' });
	await waitTurbo(page);
	check('search: turbo-frame present', await page.evaluate(() => !!document.querySelector('turbo-frame#search-results')));
	await page.evaluate(() => { const h = document.querySelector('header'); if (h) { h.dataset.hwrProbe = 'alive'; } });
	await page.locator('[data-search-pane="free"]').first().click();
	await page.waitForTimeout(500);
	const input = page.locator('#searchInput');
	const inputVisible = await input.isVisible().catch(() => false);
	check('search: free-mode input visible', inputVisible);
	if (inputVisible) { await page.evaluate(() => { const h = document.querySelector('header'); if (h) { h.dataset.hwrProbe = 'alive'; } }); }
	if (await input.isVisible()) {
		await input.fill('市川');
		const submit = page.locator('#searchForm button[type=submit], #searchForm button.btn.blue').first();
		await submit.click();
		await page.waitForFunction(() => {
			const frame = document.querySelector('turbo-frame#search-results');
			return !!frame && frame.textContent.includes('市川');
		}, null, { timeout: 20000 }).catch(() => {});
		const frameText = await page.evaluate(() => {
			const frame = document.querySelector('turbo-frame#search-results');
			return frame ? frame.textContent : '';
		});
		check('search: frame updated with results', frameText.includes('市川'));
		check('search: frame update keeps header', await page.evaluate(() => {
			const h = document.querySelector('header');
			return !!h && h.dataset.hwrProbe === 'alive';
		}));
	}
	await shot(page, 'search');

	// ---------- Search pref SSR (都道府県タイル → /search?pref=12) ----------
	await page.goto(BASE + '/search', { waitUntil: 'load' });
	await waitTurbo(page);
	const prefHref = await page.evaluate(() => {
		const tile = document.querySelector('.pref-grid a.tile');
		return tile ? tile.getAttribute('href') : '';
	});
	check('search pref: tile links to /search?pref=', !!prefHref && prefHref.startsWith('/search?pref='), prefHref);
	await page.goto(BASE + '/search?pref=12', { waitUntil: 'load' });
	const prefPageText = await page.content();
	check('search pref: results rendered in pref pane', prefPageText.includes('千葉県') && prefPageText.includes('市川'));
	const prefFrameCount = await page.evaluate(() => document.querySelectorAll('turbo-frame#search-results').length);
	check('search pref: no duplicate turbo-frame id', prefFrameCount <= 1, 'count=' + prefFrameCount);
	await page.goto(BASE + '/search', { waitUntil: 'load' });
	const prefStats = await page.evaluate(() => {
		const tile = document.querySelector('.pref-grid .pref-stats');
		return {
			spans: tile ? tile.querySelectorAll('span').length : 0,
			hasSurvey: !!(tile && tile.querySelector('.ti-camera')),
			hasImage: !!(tile && tile.querySelector('.ti-photo')),
			hasAudio: !!(tile && tile.querySelector('.ti-microphone')),
		};
	});
	check('search pref: survey/photo/audio counts', prefStats.spans >= 5 && prefStats.hasSurvey && prefStats.hasImage && prefStats.hasAudio, JSON.stringify(prefStats));
	await shot(page, 'search-pref');

	// ---------- Docs ----------
	const docsResp = await page.goto(BASE + '/docs', { waitUntil: 'load' });
	check('docs: status 200', !!docsResp && docsResp.status() === 200, String(docsResp && docsResp.status()));
	check('docs: cards', await page.evaluate(() => document.querySelectorAll('.docs-cards a, .docs-card').length > 0));
	await shot(page, 'docs');
	const docUrl = BASE + '/docs/' + encodeURIComponent('ハイウェイラジオとは');
	const docResp = await page.goto(docUrl, { waitUntil: 'load' });
	check('docs show: status 200', !!docResp && docResp.status() === 200, String(docResp && docResp.status()));
	const docHtml = await page.content();
	check('docs show: article rendered', docHtml.includes('ハイウェイラジオとは') && docHtml.includes('<h2'));
	check('docs show: docs.css loaded', await page.evaluate(() => !!document.querySelector('link[href*="docs-"]')));
	await shot(page, 'docs-show');

	// ---------- Detail ----------
	const detailResp = await page.goto(BASE + '/detail/' + encodeURIComponent('E14-市川'), { waitUntil: 'load' });
	check('detail: status 200', !!detailResp && detailResp.status() === 200, String(detailResp && detailResp.status()));
	const detailHtml = await page.content();
	check('detail: basic info', detailHtml.includes('基本情報'));
	check('detail: survey section', detailHtml.includes('現地調査'));
	check('detail: comments section', detailHtml.includes('コメント'));
	await page.waitForSelector('#detail-map .leaflet-container', { timeout: 20000 }).catch(() => {});
	await page.waitForFunction(() => document.querySelectorAll('#detail-map path.leaflet-interactive').length > 0, null, { timeout: 15000 }).catch(() => {});
	const detailEnh = await page.evaluate(() => {
		const mapEl = document.querySelector('#detail-map');
		const statusAll = document.querySelector('.right .status-grid .status-all');
		const sidebarTiles = document.querySelectorAll('.right .latest-tile').length;
		const historyLink = document.querySelector('a[href^="/history/"]');
		const updatedBadge = document.querySelector('.station-updated-badge');
		const thTexts = Array.from(document.querySelectorAll('.detail-section table th')).map((th) => th.textContent.trim());
		return {
			mapLeaflet: !!(mapEl && (mapEl.classList.contains('leaflet-container') || mapEl.querySelector('.leaflet-container'))),
			mapPaths: mapEl ? mapEl.querySelectorAll('path.leaflet-interactive').length : 0,
			statusAll: statusAll ? statusAll.textContent.trim() : '',
			sidebarTiles,
			historyHref: historyLink ? historyLink.getAttribute('href') : '',
			layerControl: !!document.querySelector('#detail-map .leaflet-control-layers'),
			updatedBadge: updatedBadge ? updatedBadge.textContent.trim() : '',
			thTexts,
		};
	});
	check('detail: leaflet map rendered', detailEnh.mapLeaflet && detailEnh.mapPaths > 0, 'paths=' + detailEnh.mapPaths);
	check('detail: status sidebar filled', /^[0-9]+$/.test(detailEnh.statusAll), detailEnh.statusAll);
	check('detail: sidebar latest updates', detailEnh.sidebarTiles > 0, 'tiles=' + detailEnh.sidebarTiles);
	check('detail: history link exists', detailEnh.historyHref.startsWith('/history/'), detailEnh.historyHref);
	check('detail: map layer control present', detailEnh.layerControl, 'base map switch');
	check('detail: updated badge with datetime', /^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2}$/.test(detailEnh.updatedBadge.replace(/\s+/g, ' ').trim()), detailEnh.updatedBadge);
	check('detail: generation rows', detailEnh.thTexts.some((t) => t.includes('世代')), JSON.stringify(detailEnh.thTexts));
	check('detail: facility updated year row', detailEnh.thTexts.some((t) => t.includes('施設更新年') || t.includes('施設廃止年') || t.includes('施設統合年')), JSON.stringify(detailEnh.thTexts));
	check('detail: last-updated row removed', !detailEnh.thTexts.includes('最終更新日'), JSON.stringify(detailEnh.thTexts));

	// survey tabs / user links / image URLs
	const surveyState = await page.evaluate(() => {
		const imageSrcs = Array.from(document.querySelectorAll('.survey-content img[src*="img.highwayradio.f5.si"]')).map((img) => img.getAttribute('src') || '');
		return {
			tabs: document.querySelectorAll('.survey-tab').length,
			contents: document.querySelectorAll('.survey-content').length,
			activeTab: document.querySelector('.survey-tab.active')?.getAttribute('data-date') || '',
			userLinks: document.querySelectorAll('.survey-content a[href^="/user/"]').length,
			avatarImgs: document.querySelectorAll('.survey-content img[src*="/api/act/img"]').length,
			imageSrcs: imageSrcs.slice(0, 3),
			encodedCount: imageSrcs.filter((src) => /%3A/i.test(src) || src.includes('https%3A') || src.split('/').length > 7).length,
		};
	});
	check('detail survey: date tabs', surveyState.tabs >= 2 && surveyState.contents >= 2, JSON.stringify({ tabs: surveyState.tabs, contents: surveyState.contents }));
	check('detail survey: user link', surveyState.userLinks > 0, 'links=' + surveyState.userLinks);
	check('detail survey: avatar image', surveyState.avatarImgs > 0, 'avatars=' + surveyState.avatarImgs);
	check('detail survey: image urls not double-encoded', surveyState.imageSrcs.length > 0 && surveyState.encodedCount === 0, surveyState.imageSrcs.join(' | '));
	if (surveyState.tabs >= 2) {
		const tabDates = await page.evaluate(() => Array.from(document.querySelectorAll('.survey-tab')).map((tab) => tab.dataset.date || ''));
		await page.locator('.survey-tab').nth(1).click();
		await page.waitForTimeout(350);
		const switched = await page.evaluate((date) => ({
			activeTab: document.querySelector('.survey-tab.active')?.getAttribute('data-date') || '',
			activeContent: document.querySelector('.survey-content.active')?.id || '',
		}), tabDates[1]);
		check('detail survey: tab switching works', switched.activeTab === tabDates[1] && switched.activeContent === 'survey-' + tabDates[1], JSON.stringify(switched));
	}
	const avatarResp = await context.request.fetch(BASE + '/api/act/img?id=yu-');
	check('avatar endpoint: image response', avatarResp.status() === 200 && (avatarResp.headers()['content-type'] || '').includes('image/'), avatarResp.status() + ' ' + (avatarResp.headers()['content-type'] || ''));
	await page.locator('.survey-tabs').scrollIntoViewIfNeeded().catch(() => {});
	await page.waitForTimeout(500);
	await page.screenshot({ path: path.join(OUT, 'v2-detail-survey.png'), fullPage: false }).catch(() => {});

	// nearby stations (周辺の局)
	const nearby = await page.evaluate(() => {
		const section = Array.from(document.querySelectorAll('.detail-section'))
			.find((element) => (element.querySelector('h2')?.textContent || '').includes('周辺の局'));
		if (!section) { return null; }
		const links = Array.from(section.querySelectorAll('.tile-container a.tile'));
		return {
			count: links.length,
			hrefs: links.map((link) => link.getAttribute('href') || ''),
			hasDistance: links.length > 0 && links.every((link) => link.textContent.includes('距離')),
			firstText: (links[0]?.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 90),
		};
	});
	check('detail: nearby section', !!nearby && nearby.count > 0 && nearby.count <= 4 && nearby.hasDistance, JSON.stringify(nearby));
	check('detail: nearby excludes current', !!nearby && !nearby.hrefs.some((href) => decodeURIComponent(href).includes('E14-市川')), nearby ? nearby.hrefs.join(' | ') : 'none');
	if (nearby && nearby.count > 0) {
		await page.locator('.detail-section', { hasText: '周辺の局' }).first().scrollIntoViewIfNeeded().catch(() => {});
		await page.waitForTimeout(400);
		await page.screenshot({ path: path.join(OUT, 'v2-detail-nearby.png'), fullPage: false }).catch(() => {});
	}
	await shot(page, 'detail');
	if (detailEnh.historyHref) {
		const historyResp = await page.goto(BASE + detailEnh.historyHref, { waitUntil: 'load' });
		await waitTurbo(page);
		check('history: status 200', !!historyResp && historyResp.status() === 200, String(historyResp && historyResp.status()));
		const historyHtml = await page.content();
		check('history: page rendered', historyHtml.includes('更新履歴') || historyHtml.includes('まだ更新履歴'));
		const historyUserLinks = await page.evaluate(() => document.querySelectorAll('.history-content a[href^="/user/"]').length);
		check('history: user links', historyUserLinks > 0, 'links=' + historyUserLinks);
		await shot(page, 'history');
	}

	// ---------- 404 / 405 / redirect ----------
	const notFound = await page.goto(BASE + '/nonexistent-page-xyz', { waitUntil: 'load' });
	check('404: status 404', !!notFound && notFound.status() === 404, String(notFound && notFound.status()));
	check('404: layout rendered', (await page.content()).includes('404 Not Found'));
	await shot(page, '404');
	const postResp = await context.request.fetch(BASE + '/map', { method: 'POST' });
	check('405: POST /map returns 405', postResp.status() === 405, String(postResp.status()));
	check('405: Allow header', (postResp.headers()['allow'] || '').includes('GET'));
	const apiResp = await context.request.fetch(BASE + '/api/map/stations');
	const apiJson = await apiResp.json().catch(() => null);
	check('api: map stations JSON', apiResp.status() === 200 && !!apiJson && apiJson.status === true && Array.isArray(apiJson.data) && apiJson.data.length === 70, 'count=' + (apiJson && apiJson.data ? apiJson.data.length : 'n/a'));

	// ---------- Migrated remaining pages ----------
	const migratedPages = [
		['/analyze', 'DeepSeekによる分析'],
		['/analyze/deepseek-1', '思考ログ'],
		['/analyze/deepseek-2', 'V4'],
		['/my', '基本情報'],
		['/config-site', '構成図'],
		['/api-docs', 'API一覧'],
		['/account/benefits', 'アカウント'],
		['/app/windows', 'Windows アプリ'],
		['/discord', 'discord.com/widget'],
		['/logo', 'NEXCO'],
		['/logo/highway', '東日本高速道路'],
		['/beta', 'β機能'],
		['/web/numbering', 'ナンバリングジェネレーター'],
		['/user/yu-', 'yu-'],
	];
	for (const [href, marker] of migratedPages) {
		const resp = await page.goto(BASE + href, { waitUntil: 'load' });
		const html = await page.content();
		check('page ' + href + ': 200 HTML', !!resp && resp.status() === 200 && html.includes(marker), String(resp && resp.status()));
	}
	await page.goto(BASE + '/user/nakui', { waitUntil: 'load' });
	check('user: hidden profile message', (await page.content()).includes('非公開'));
	const gpsMissing = await context.request.fetch(BASE + '/gps/00000000-0000-0000-0000-000000000000');
	check('gps: unknown id 404', gpsMissing.status() === 404, String(gpsMissing.status()));
	const numberingApi = await context.request.fetch(BASE + '/api/web/numbering?number=E1');
	check('numbering api: image response', numberingApi.status() === 200 && (numberingApi.headers()['content-type'] || '').includes('image/'), numberingApi.status() + ' ' + (numberingApi.headers()['content-type'] || ''));

	// /web/numbering JS generation
	await page.goto(BASE + '/web/numbering', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.selectOption('#type', { label: '高速道路' }).catch(() => {});
	await page.fill('#number', 'E1');
	await page.click('#generate-numbering');
	await page.waitForTimeout(1200);
	const numberingPreview = await page.evaluate(() => {
		const img = document.getElementById('preview');
		return img ? { src: img.getAttribute('src') || '', loaded: img.complete && img.naturalWidth > 0 } : null;
	});
	check('web-numbering: preview generated', !!numberingPreview && numberingPreview.src.includes('/api/web/numbering') && numberingPreview.loaded, JSON.stringify(numberingPreview));

	// /api-docs sidebar behavior
	await page.goto(BASE + '/api-docs', { waitUntil: 'load' });
	await waitTurbo(page);
	const docsLink = page.locator('.api-docs-link[data-api]:not([data-api="overview"])').first();
	if ((await docsLink.count()) > 0) {
		await docsLink.click();
		await page.waitForTimeout(500);
		const apiDocsState = await page.evaluate(() => {
			const active = document.querySelector('.api-docs-link.active');
			const visible = Array.from(document.querySelectorAll('.api-docs-section')).filter((section) => !section.hidden).length;
			return { active: active?.getAttribute('data-api') || '', visible, hash: location.hash };
		});
		check('api-docs: sidebar switches section', apiDocsState.active !== '' && apiDocsState.visible === 1, JSON.stringify(apiDocsState));
	}

	// ---------- Phase2: account / mobile ----------
	const mobileResp = await page.goto(BASE + '/app/mobile/', { waitUntil: 'load' });
	check('mobile: PWA page', !!mobileResp && mobileResp.status() === 200 && (await page.content()).includes('ハイウェイラジオ 受信マップ'));
	const mobileAsset = await context.request.fetch(BASE + '/app/mobile/app.js');
	check('mobile: app.js asset', mobileAsset.status() === 200 && (mobileAsset.headers()['content-type'] || '').includes('javascript'), mobileAsset.status() + ' ' + (mobileAsset.headers()['content-type'] || ''));
	const mobileList = await context.request.fetch(BASE + '/api/mobile/list');
	const mobileListJson = await mobileList.json().catch(() => null);
	const mobileStations = mobileListJson && (Array.isArray(mobileListJson.stations) ? mobileListJson.stations : mobileListJson.data);
	check('mobile: stations API', mobileList.status() === 200 && Array.isArray(mobileStations) && mobileStations.length === 70, 'count=' + (mobileListJson ? (mobileListJson.count ?? (Array.isArray(mobileStations) ? mobileStations.length : 'n/a')) : 'n/a'));
	const mobileVersion = await context.request.fetch(BASE + '/api/mobile/version');
	const mobileVersionJson = await mobileVersion.json().catch(() => null);
	check('mobile: version API', mobileVersion.status() === 200 && !!mobileVersionJson && mobileVersionJson.status === true, JSON.stringify(mobileVersionJson).slice(0, 100));

	// guest account redirects
	const accountGuest = await context.request.fetch(BASE + '/account', { maxRedirects: 0 });
	check('account: guest redirects to login', accountGuest.status() === 302 && (accountGuest.headers()['location'] || '').includes('/account/login'), accountGuest.status() + ' ' + (accountGuest.headers()['location'] || ''));
	const verifyResp = await context.request.fetch(BASE + '/account/verify', { maxRedirects: 0 });
	check('account: verify 400', verifyResp.status() === 400, String(verifyResp.status()));
	const basicAuthResp = await context.request.fetch(BASE + '/account/basic-auth', { maxRedirects: 0 });
	check('account: basic-auth 401', basicAuthResp.status() === 401, String(basicAuthResp.status()));

	// login flow (real form + session)
	await page.goto(BASE + '/account/login', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.waitForSelector('.login-form', { timeout: 10000 }).catch(() => {});
	const loginFormVisible = await page.locator('.login-form').count();
	check('account: login form rendered', loginFormVisible > 0);
	if (loginFormVisible > 0) {
		await page.fill('#user', 'test-account');
		await page.fill('#password', 'testpass123');
		await page.locator('.login-form button[type=submit], .login-form button').first().click();
		await page.waitForFunction(() => location.pathname === '/account', null, { timeout: 20000 }).catch(() => {});
		check('account: login navigates to dashboard', page.url().endsWith('/account'), page.url());
		const accountHtml = await page.content();
		check('account: dashboard rendered', accountHtml.includes('ようこそ') || accountHtml.includes('アカウント'));
		const infoResp = await page.goto(BASE + '/account/info', { waitUntil: 'load' });
		check('account: info page', !!infoResp && infoResp.status() === 200 && (await page.content()).includes('ユーザー情報'), String(infoResp && infoResp.status()));
		// ログアウトは API のみ。ダッシュボードのボタン → 確認モーダル → ログイン画面
		await page.goto(BASE + '/account', { waitUntil: 'load' });
		await page.locator('button[data-btn="logout"]').first().click();
		await page.waitForSelector('[data-modal="1"]', { timeout: 5000 });
		await page.locator('[data-modal="1"]').click();
		await page.waitForFunction(() => location.pathname === '/account/login', null, { timeout: 15000 }).catch(() => {});
		check('account: logout works', page.url().includes('/account/login'), page.url());
	}

	// ---------- Link page images ----------
	const linkResp = await page.goto(BASE + '/link', { waitUntil: 'load' });
	await page.waitForTimeout(1500);
	check('link: status 200', !!linkResp && linkResp.status() === 200, String(linkResp && linkResp.status()));
	const linkImgs = await page.evaluate(() => {
		const imgs = Array.from(document.querySelectorAll('img[src*="/data/img/link/"]'));
		return { total: imgs.length, broken: imgs.filter((img) => img.complete && img.naturalWidth === 0).length };
	});
	check('link: all images loaded', linkImgs.total > 0 && linkImgs.broken === 0, JSON.stringify(linkImgs));
	await shot(page, 'link');

	// ---------- Search: station link top navigation / filter modal / user tab ----------
	await page.goto(BASE + '/search', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.locator('[data-search-pane="free"]').first().click();
	await page.waitForTimeout(400);
	const searchInput = page.locator('#searchInput');
	if (await searchInput.isVisible()) {
		await searchInput.fill('市川');
		await page.locator('#searchForm button[type=submit], #searchForm button.btn.blue').first().click();
		await page.waitForFunction(() => {
			const frame = document.querySelector('turbo-frame#search-results');
			return !!frame && frame.textContent.includes('市川');
		}, null, { timeout: 20000 }).catch(() => {});
		const stationTop = await page.evaluate(() => {
			const link = document.querySelector('turbo-frame#search-results a.tile[href*="/detail/"]');
			return link ? link.getAttribute('data-turbo-frame') : null;
		});
		check('search: station result targets _top', stationTop === '_top', String(stationTop));
		if (stationTop) {
			await page.locator('turbo-frame#search-results a.tile[href*="/detail/"]').first().click();
			await page.waitForFunction(() => location.pathname.startsWith('/detail/'), null, { timeout: 20000 }).catch(() => {});
			const searchNav = await page.evaluate(() => ({ url: location.pathname, hasContentMissing: document.body.textContent.includes('Content missing') }));
			check('search: station click navigates top', searchNav.url.startsWith('/detail/') && !searchNav.hasContentMissing, JSON.stringify(searchNav));
		}

		// filter modal
		await page.goto(BASE + '/search', { waitUntil: 'load' });
		await waitTurbo(page);
		await page.locator('[data-search-pane="free"]').first().click();
		await page.waitForTimeout(300);
		await page.locator('#searchInput').fill('E');
		await page.locator('#searchForm button[type=submit], #searchForm button.btn.blue').first().click();
		await page.waitForTimeout(1500);
		const beforeCount = await page.evaluate(() => document.querySelectorAll('turbo-frame#search-results .pref-station-list a.tile').length);
		await page.locator('#filterBtn').click();
		await page.waitForTimeout(500);
		const filterModal = await page.evaluate(() => ({
			open: document.getElementById('modal-terms')?.checked === true,
			statusInputs: document.querySelectorAll('#modalFilterStatusChecks input[type=checkbox]').length,
			operatorInputs: document.querySelectorAll('#modalFilterOperatorChecks input[type=checkbox]').length,
		}));
		check('search: filter modal opens', filterModal.open && filterModal.statusInputs > 0 && filterModal.operatorInputs > 0, JSON.stringify(filterModal));
		if (filterModal.open) {
			await page.evaluate(() => {
				document.querySelectorAll('#modalFilterStatusChecks input[type=checkbox]').forEach((cb) => { cb.checked = cb.value === '1'; });
				document.querySelector('.modal-body [data-btn="filter-apply"]')?.click();
			});
			await page.waitForTimeout(1800);
			const afterCount = await page.evaluate(() => document.querySelectorAll('turbo-frame#search-results .pref-station-list a.tile').length);
			const filterState = await page.evaluate(() => ({
				frameText: (document.querySelector('turbo-frame#search-results')?.textContent || '').slice(0, 120),
				hasHidden: !!document.querySelector('#searchForm input[name="status[]"]'),
			}));
			check('search: filter applied to frame', afterCount !== beforeCount || filterState.hasHidden, 'before=' + beforeCount + ' after=' + afterCount + ' hidden=' + filterState.hasHidden);
		}

		// user tab
		await page.goto(BASE + '/search', { waitUntil: 'load' });
		await waitTurbo(page);
		await page.locator('[data-search-pane="free"]').first().click();
		await page.waitForTimeout(300);
		await page.locator('[data-mode="user"]').first().click();
		await page.waitForTimeout(300);
		const typeValue = await page.evaluate(() => document.getElementById('searchTypeInput')?.value || '');
		check('search: user tab sets type=user', typeValue === 'user', typeValue);
		await page.locator('#searchInput').fill('yu');
		await page.locator('#searchForm button[type=submit], #searchForm button.btn.blue').first().click();
		await page.waitForTimeout(1800);
		const userResults = await page.evaluate(() => ({
			frameText: (document.querySelector('turbo-frame#search-results')?.textContent || '').slice(0, 200),
			tiles: document.querySelectorAll('turbo-frame#search-results .user-search-tile').length,
			top: document.querySelector('turbo-frame#search-results .user-search-tile')?.getAttribute('data-turbo-frame') || null,
		}));
		check('search: user results rendered', userResults.tiles > 0 && userResults.frameText.includes('yu'), JSON.stringify(userResults).slice(0, 220));
		check('search: user tile targets _top', userResults.top === '_top', String(userResults.top));
	}
	await shot(page, 'search-filter');

	// ---------- Docs Turbo navigation (no full reload) ----------
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.evaluate(() => { window.__hwrMarker = 'alive'; });
	await page.locator('nav.navbar a[href="/docs"]').first().click();
	await page.waitForFunction(() => location.pathname === '/docs', null, { timeout: 15000 }).catch(() => {});
	check('docs: Turbo navigation (no reload)', await page.evaluate(() => window.__hwrMarker === 'alive'));
	await page.locator('nav.navbar a[href="/"]').first().click();
	await page.waitForFunction(() => location.pathname === '/', null, { timeout: 15000 }).catch(() => {});
	check('docs: return via Turbo (no reload)', await page.evaluate(() => window.__hwrMarker === 'alive'));

	// ---------- Settings version ----------
	await page.waitForTimeout(500);
	await page.locator('[data-btn="settingMenu"]').first().click();
	await page.waitForTimeout(500);
	const settingsBody = await page.evaluate(() => document.querySelector('.modal-body')?.textContent || '');
	check('settings: version string', settingsBody.includes('Ver 2.0.0-dev+--MAIN_JS'), settingsBody.trim().slice(0, 120));
	await page.keyboard.press('Escape');

	// ---------- 404 fallback without flash ----------
	await page.goto(BASE + '/', { waitUntil: 'load' });
	await waitTurbo(page);
	await page.evaluate(() => { window.__hwrMarker = 'alive'; });
	try { await page.evaluate(() => window.Turbo.visit('/nonexistent-page-xyz')); } catch (e) { /* full navigation may abort context */ }
	await page.waitForTimeout(2500);
	const notFoundState = await page.evaluate(() => ({
		url: location.pathname,
		title: document.title,
		modalOpacity: document.querySelector('.modal') ? getComputedStyle(document.querySelector('.modal')).opacity : null,
	})).catch(() => null);
	check('404 fallback: page shown after full load', !!notFoundState && notFoundState.url === '/nonexistent-page-xyz' && notFoundState.title.includes('404'), JSON.stringify(notFoundState));
	check('404 fallback: modal hidden', !!notFoundState && notFoundState.modalOpacity === '0', notFoundState ? String(notFoundState.modalOpacity) : 'n/a');

	// ---------- Dark mode ----------
	await context.addCookies([{ name: 'isDark', value: 'true', url: BASE }]);
	await page.goto(BASE + '/', { waitUntil: 'load' });
	check('dark: dark.css linked', await page.evaluate(() => {
		const link = document.querySelector('link#dark-mode-css');
		return !!link && link.getAttribute('data-turbo-track') === 'reload';
	}));
	const darkBg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
	check('dark: body background dark', darkBg !== 'rgb(255, 255, 255)' && darkBg !== 'rgba(0, 0, 0, 0)', darkBg);
	await shot(page, 'home-dark');

	// ---------- Mobile ----------
	const mobileContext = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'ja-JP' });
	const mobilePage = await mobileContext.newPage();
	await mobilePage.goto(BASE + '/', { waitUntil: 'load' });
	await mobilePage.waitForTimeout(1200);
	const hamburger = await mobilePage.evaluate(() => {
		const el = document.querySelector('.hamburger');
		if (!el) { return false; }
		return getComputedStyle(el).display !== 'none';
	});
	check('mobile: hamburger visible', hamburger);
	await mobilePage.screenshot({ path: path.join(OUT, 'v2-home-mobile.png') });
	await mobileContext.close();

	// ---------- Assets ----------
	const assetUrls = await page.evaluate(() => {
		return Array.from(document.querySelectorAll('link[rel=stylesheet], script[src]'))
			.map((el) => el.href || el.src)
			.filter((u) => u.includes('/assets/'));
	});
	check('assets: css/js referenced', assetUrls.length >= 2, String(assetUrls.length));
	let assetFailures = 0;
	for (const url of assetUrls) {
		const r = await context.request.fetch(url);
		if (r.status() !== 200) { assetFailures++; }
	}
	check('assets: all referenced assets 200', assetFailures === 0, 'failed=' + assetFailures);

	const localFailures = failedResponses.filter((f) => {
		if (!f.url.startsWith(BASE)) { return false; }
		if (f.url.includes('/nonexistent-page-xyz')) { return false; }
		// ゲスト時の /api/act/info 401 は V1 と同じ仕様（accountページのact.jsが取得を試みる）
		if (f.status === 401 && f.url.includes('/api/act/')) { return false; }
		return f.status >= 400;
	});
	check('no local 4xx/5xx responses', localFailures.length === 0, localFailures.slice(0, 4).map((f) => f.status + ' ' + f.url).join(' | '));
	const externalFailures = failedResponses.filter((f) => !f.url.startsWith(BASE));
	if (externalFailures.length > 0) {
		console.log('external resource failures (' + externalFailures.length + '): ' + externalFailures.slice(0, 3).map((f) => f.status + ' ' + f.url).join(' | '));
	}
	check('no JS page errors', pageErrors.length === 0, pageErrors.slice(0, 3).join(' | '));
	if (consoleErrors.length > 0) {
		console.log('console errors (' + consoleErrors.length + '): ' + consoleErrors.slice(0, 5).join(' | '));
	}
} catch (e) {
	check('verify script completed', false, e.stack || e.message);
} finally {
	await browser.close();
}

console.log('');
console.log('RESULT: ' + (results.length - failed) + ' / ' + results.length + ' checks OK');
process.exit(failed > 0 ? 1 : 0);
