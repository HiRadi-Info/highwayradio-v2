/**
 * account 担当: /account の実ブラウザ E2E（Playwright + Edge）。
 *
 * 前提:
 *  - V2 開発サーバーが起動している（既定 http://127.0.0.1:8083、HWR_BASE で変更可）
 *  - highwayradio_act（V1 と共通）に test-account / testpass123 ユーザーが存在する
 *  - tools/verify/node_modules/playwright-core と Edge が利用可能
 *
 * 実行: node tests/account/account-e2e.mjs
 */
import { createRequire } from 'node:module';
import path from 'node:path';
import { mkdir } from 'node:fs/promises';

const require = createRequire(path.resolve('tools/verify/package.json'));
const { chromium } = require('playwright-core');

const BASE = process.env.HWR_BASE || 'http://127.0.0.1:8083';
const EDGE = process.env.HWR_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const OUT = path.resolve('tests/account/screenshots');

const results = [];
let failed = 0;

function check(name, ok, detail = '') {
	results.push({ name, ok, detail });
	if (!ok) { failed++; }
	console.log((ok ? 'OK   ' : 'FAIL ') + name + (detail ? ' — ' + detail : ''));
}

async function shot(page, name) {
	try {
		await page.screenshot({ path: path.join(OUT, name + '.png'), fullPage: false });
	} catch (e) {
		console.log('screenshot failed: ' + name + ' ' + e.message);
	}
}

async function waitTurbo(page) {
	await page.waitForFunction(() => document.documentElement.dataset.turboReady === '1', null, { timeout: 15000 }).catch(() => {});
}

const browser = await chromium.launch({ executablePath: EDGE, headless: true });
const context = await browser.newContext({ viewport: { width: 1400, height: 1100 }, locale: 'ja-JP' });
const page = await context.newPage();
const pageErrors = [];
const consoleErrors = [];
page.on('pageerror', (err) => pageErrors.push(err.message));
page.on('console', (msg) => { if (msg.type() === 'error') { consoleErrors.push(msg.text()); } });

try {
	await mkdir(OUT, { recursive: true });

	// ---------- ログインページ ----------
	const loginResp = await page.goto(BASE + '/account/login', { waitUntil: 'load' });
	await waitTurbo(page);
	check('login: status 200', loginResp.status() === 200, 'status=' + loginResp.status());
	check('login: h1=ログイン', (await page.locator('h1').first().innerText()).trim() === 'ログイン');
	check('login: form.login-form', await page.locator('form.login-form').count() > 0);
	check('login: #user/#password', await page.locator('#user').count() > 0 && await page.locator('#password').count() > 0);
	check('login: layout header/footer', await page.evaluate(() => !!document.querySelector('.page > header') && !!document.querySelector('.page > footer')));
	check('login: legacy act.js loaded', await page.evaluate(() => Array.from(document.scripts).some((s) => s.src.includes('/js/act.js'))));
	await shot(page, 'account-login');

	// ログイン（フォームJSがあれば実フォーム、無ければブラウザ内 fetch で /api/act/login）
	const hasAuthJs = await page.evaluate(async () => {
		try { return (await fetch('/js/account-auth.js', { method: 'HEAD' })).ok; } catch (e) { return false; }
	});
	check('login: account-auth.js available', hasAuthJs);
	let loggedInViaForm = false;
	if (hasAuthJs) {
		await page.fill('#user', 'test-account');
		await page.fill('#password', 'testpass123');
		const nav = page.waitForURL(/\/account$/, { timeout: 20000 }).catch(() => null);
		await page.locator('form.login-form button').first().click();
		await nav;
		await page.waitForTimeout(1500);
		loggedInViaForm = new URL(page.url()).pathname === '/account';
		check('login(form): /account へ遷移', loggedInViaForm, page.url());
	}
	if (!loggedInViaForm) {
		const login = await page.evaluate(async () => {
			const res = await fetch('/api/act/login', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ user: 'test-account', password: 'testpass123', 'cf-turnstile-response': '' }),
			});
			return { status: res.status, json: await res.json().catch(() => null) };
		});
		check('login(api): status true', login.status === 200 && login.json && login.json.status === true, JSON.stringify(login.json));
		await page.goto(BASE + '/account', { waitUntil: 'load' });
	}

	// ---------- /account ----------
	await waitTurbo(page);
	const acctResp = await page.goto(BASE + '/account', { waitUntil: 'load' });
	await waitTurbo(page);
	check('account: status 200', acctResp.status() === 200, 'status=' + acctResp.status());
	check('account: h1=アカウント', (await page.locator('h1').first().innerText()).trim() === 'アカウント');
	const acctMain = await page.evaluate(() => (document.querySelector('main') || {}).innerText || '');
	check('account: ようこそ表示', acctMain.includes('ようこそ'));
	const tileCount = await page.locator('.tile-container a.tile').count();
	check('account: タイル表示', tileCount >= 8, 'tiles=' + tileCount);
	await shot(page, 'account');

	// ---------- /account → /account/info（Turbo 遷移） ----------
	await page.evaluate(() => { window.__hwrNoReload = 'alive'; });
	const infoTile = page.locator('a.tile[href$="/account/info"]').first();
	check('account: ユーザー情報タイル', await infoTile.count() > 0);
	await infoTile.click();
	await page.waitForFunction(() => location.pathname === '/account/info', null, { timeout: 20000 }).catch(() => {});
	check('account→info: URL', new URL(page.url()).pathname === '/account/info', page.url());
	check('account→info: Turbo遷移（フルリロードなし）', await page.evaluate(() => window.__hwrNoReload === 'alive'));
	const infoH1 = await page.locator('h1').first().innerText().catch(() => '');
	check('account→info: h1=ユーザー情報', infoH1.includes('ユーザー情報'), infoH1);
	check('account→info: プロフィール表示', await page.evaluate(() => !!document.querySelector('.profile-body, .profile-card, .profile-header')));
	await waitTurbo(page);
	await shot(page, 'account-info');

	// ---------- ログアウト → 保護ページがログインへ ----------
	await page.goto(BASE + '/account', { waitUntil: 'load' });
	await waitTurbo(page);
	const logoutTile = page.locator('a.tile.logout').first();
	check('account: ログアウトタイル', await logoutTile.count() > 0);
	await logoutTile.click();
	await page.waitForTimeout(2000);
	const logoutText = await page.evaluate(() => (document.querySelector('main') || {}).innerText || '');
	check('logout: メッセージ表示', logoutText.includes('ログアウトしました'), logoutText.slice(0, 60));
	await page.goto(BASE + '/account', { waitUntil: 'load' });
	check('logout後: /account はログインへ', new URL(page.url()).pathname === '/account/login', page.url());
	check('logout後: h1=ログイン', (await page.locator('h1').first().innerText()).trim() === 'ログイン');

	// Turnstile は localhost では sitekey のドメイン制限（error 110200）で初期化できないため、
	// ウィジェット由来の pageerror は許容する（サーバー側は開発環境スキップで検証）。
	const pageErrorsFiltered = pageErrors.filter((e) => !/Turnstile|challenges\.cloudflare\.com/i.test(e));
	check('pageerror なし（Turnstileウィジェット由来を除く）', pageErrorsFiltered.length === 0, pageErrorsFiltered.slice(0, 3).join(' | '));
	const consoleErrorsFiltered = consoleErrors.filter((e) => !/404|Failed to load resource|net::ERR/.test(e));
	check('console error なし（リソース404除く）', consoleErrorsFiltered.length === 0, consoleErrorsFiltered.slice(0, 3).join(' | '));
} catch (e) {
	check('E2E 例外', false, e.message);
} finally {
	await browser.close();
}

console.log('\nRESULT: ' + (results.length - failed) + '/' + results.length + ' passed, ' + failed + ' failed');
process.exit(failed > 0 ? 1 : 0);
