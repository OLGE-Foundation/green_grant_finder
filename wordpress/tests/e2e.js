// Checks the grant finder end to end in a browser.
// Needs a test WordPress with the plugin, a test database holding at least 30 grants, and mail written to MAIL_LOG (one JSON object per line).
// BASE=http://localhost:8088 PAGE=/green-grant-finder-preview/ node e2e.js   (PART=layout checks the page widths instead)
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = process.env.BASE || 'http://localhost:8088';
const PAGE = BASE + (process.env.PAGE || '/green-grant-finder-preview/');
const MAIL = process.env.MAIL_LOG || '/tmp/mail.log';
const SHOTS = process.env.SHOTS;
let bad = 0;
const ok = (c, m, x) => { console.log((c ? 'ok   ' : 'FAIL ') + m + (c || x === undefined ? '' : ' -> ' + JSON.stringify(x))); if (!c) { bad++; } };

(async () => {
	const b = await chromium.launch();
	const errors = [];
	const open = async (w, h, url, ctx) => {
		const c = ctx || await b.newContext({ viewport: { width: w, height: h }, permissions: ['clipboard-read', 'clipboard-write'] });
		const p = await c.newPage(); p.setDefaultTimeout(8000);
		p.on('console', (m) => { if (m.type() === 'error' && !/status of 4(09|22|29|04)|ERR_TUNNEL/.test(m.text())) { errors.push(m.text()); } });
		p.on('pageerror', (e) => errors.push(e.message));
		await p.goto(url || PAGE);
		return p;
	};
	const count = async (p) => parseInt(await p.textContent('#gf-count'), 10);
	const cards = (p) => p.locator('#gf-results .gf-card').count();
	if (process.env.PART === 'layout') { await layout(); } else { await flow(); }
	ok(!errors.length, 'no script errors', errors.slice(0, 5));
	await b.close();
	console.log(bad ? bad + ' failed' : 'All passed');
	process.exit(bad ? 1 : 0);

	async function flow() {
		const p = await open(1440, 900);
		const data = JSON.parse(await p.textContent('#gf-config')).grants;
		const total = await count(p);
		ok(total === data.length && total >= 30, 'all open grants load', total);
		ok(!data.some((g) => 'contact_email' in g || 'notes' in g), 'no private details in the page');
		ok(await cards(p) === 24, 'first 24 are shown');
		await p.click('.gf-moreresults'); ok(await cards(p) > 24, 'show more works');

		// Filters, each checked against the data itself
		const lo = (g) => g.amount_min ?? g.amount_max, hi = (g) => g.amount_max ?? g.amount_min;
		for (const v of ['Biodiversity', 'Clean transport']) { await p.selectOption('#gf-f-sector', v); ok(await count(p) === data.filter((g) => g.sectors.includes(v)).length, 'topic filter: ' + v); }
		await p.selectOption('#gf-f-sector', '');
		await p.selectOption('#gf-f-region', 'South Asia');
		ok(await count(p) === data.filter((g) => g.regions.includes('South Asia') || g.regions.includes('Global')).length, 'region filter includes worldwide grants');
		ok((await p.textContent('#gf-count')).includes('worldwide'), 'and says so');
		await p.selectOption('#gf-f-region', '');
		await p.selectOption('#gf-f-who', 'Individuals'); ok(await count(p) === data.filter((g) => g.eligibility.includes('Individuals')).length, 'who can apply filter');
		await p.selectOption('#gf-f-who', '');
		await p.selectOption('#gf-f-amount', 'unstated'); ok(await count(p) === data.filter((g) => lo(g) === null).length, 'amount not stated is separate');
		await p.selectOption('#gf-f-amount', 'under_50k'); ok(await count(p) === data.filter((g) => lo(g) !== null && lo(g) < 50000).length, 'under $50K leaves out unstated amounts');
		await p.selectOption('#gf-f-amount', '50k_500k'); ok(await count(p) === data.filter((g) => lo(g) !== null && lo(g) < 500000 && hi(g) >= 50000).length, '$50K to $500K');
		await p.click('#gf-clear'); ok(await count(p) === total, 'clear brings everything back');

		// Sorting
		const first = async () => p.$eval('#gf-results .gf-card', (c) => +c.dataset.id);
		await p.selectOption('#gf-f-sort', 'amount');
		const big = await first(); ok(hi(data.find((g) => g.id === big)) === Math.max(...data.map((g) => hi(g) || 0)), 'the top one is the largest');
		await p.selectOption('#gf-f-sort', 'deadline'); const soon = await first();
		ok(data.find((g) => g.id === soon).deadline === data.map((g) => g.deadline).filter(Boolean).sort()[0], 'closing soonest first');

		// Search and shareable address
		const word = data[0].provider;
		await p.fill('#gf-q', word.toUpperCase()); await p.waitForTimeout(300); ok(await count(p) >= 1 && await count(p) < total, 'search by funder, any case');
		await p.selectOption('#gf-f-sector', data[0].sectors[0]);
		const n = await count(p);
		await p.click('#gf-share-search'); await p.waitForTimeout(100);
		const shared = await p.evaluate(() => navigator.clipboard.readText());
		const s = await open(1440, 900, shared); ok(await count(s) === n && await s.inputValue('#gf-q') === word.toUpperCase(), 'a shared search opens the same way', shared); await s.context().close();
		await p.fill('#gf-q', 'zzzz'); await p.waitForTimeout(300); ok(await count(p) === 0 && await p.isVisible('.gf-empty'), 'an empty result is explained');
		await p.click('.gf-empty button'); ok(await count(p) === total, 'and offers a way back');

		// Grant page
		await p.click('#gf-results h3 a >> nth=0'); await p.waitForSelector('.gf-single h1');
		ok(await p.locator('h1').count() >= 1 && /\/grant\/[a-z0-9-]+\/$/.test(p.url()), 'each grant has its own address', p.url());
		ok((await p.getAttribute('link[rel=canonical]', 'href')) === p.url(), 'canonical address');
		ok(JSON.parse(await p.textContent('script[type="application/ld+json"]'))['@type'] === 'Grant', 'data for search engines');
		ok((await p.getAttribute('.gf-full', 'href')).startsWith('http') && (await p.getAttribute('.gf-full', 'rel')).includes('noopener'), 'link to the funder');
		await p.click('[data-gf-share]'); ok(await p.evaluate(() => navigator.clipboard.readText()) === p.url(), 'share copies the address');

		// Sign in with an emailed link, saving a grant on the way
		fs.writeFileSync(MAIL, '');
		const mail = 'visitor' + Date.now() + '@example.org';
		await p.click('[data-gf-save]'); ok(await p.isVisible('#gf-login'), 'saving asks for sign-in');
		await p.fill('#gf-login [name=email]', 'nope'); await p.click('#gf-login button[type=submit]'); ok(await p.isVisible('#gf-login .gf-err'), 'a wrong email address is explained');
		await p.fill('#gf-login [name=email]', mail); await p.click('#gf-login button[type=submit]'); await p.waitForSelector('text=We sent a link');
		const msg = JSON.parse(fs.readFileSync(MAIL, 'utf8').trim().split('\n').pop());
		const link = msg.message.match(/http\S+key=[0-9a-f]{64}/)[0];
		ok(msg.to === mail, 'the link goes to that address');
		await p.request.get(link); await p.request.get(link); // A mail scanner opening the link must not use it up.
		await p.goto(link); ok((await p.textContent('.gf-narrow')).includes(mail), 'the link shows who is signing in');
		await p.click('text=Continue'); await p.waitForSelector('#gf-results .gf-card');
		ok(p.url().includes('gf_view=saved') && await count(p) === 1, 'the grant is saved after sign-in', await count(p));
		const ck = (await p.context().cookies()).find((c) => c.name === 'olge_gf_session');
		ok(ck && ck.httpOnly && ck.sameSite === 'Lax', 'the sign-in cookie is protected');
		await p.goto(link); ok(await p.isVisible('text=no longer works'), 'a used link stops working');
		await p.goto(PAGE); await p.waitForFunction(() => document.querySelector('[data-gf-save][aria-pressed=true]'));
		ok(true, 'saved grants are marked in the full list');
		await p.locator('[data-gf-save][aria-pressed=false]').first().click(); await p.waitForFunction(() => document.querySelectorAll('[data-gf-save][aria-pressed=true]').length === 2);
		await p.click('#gf-tab-saved'); ok(await count(p) === 2, 'second grant saved');
		await p.fill('#gf-q', await p.textContent('#gf-results h3')); await p.waitForTimeout(300); ok(await count(p) === 1, 'the same search works on saved grants'); await p.click('#gf-clear');
		await p.locator('[data-gf-save]').first().click(); await p.waitForTimeout(500); ok(await count(p) === 1, 'removing a saved grant');
		if (SHOTS) { await p.screenshot({ path: SHOTS + '/saved.png' }); }
		await p.click('#gf-logout'); await p.waitForSelector('#gf-signin:not([hidden])'); ok(true, 'signing out');
		await p.fill('#gf-signin [name=email]', mail); await p.click('#gf-signin button[type=submit]'); await p.waitForSelector('#gf-signin >> text=We sent a link');
		await p.goto(JSON.parse(fs.readFileSync(MAIL, 'utf8').trim().split('\n').pop()).message.match(/http\S+key=[0-9a-f]{64}/)[0]); await p.click('text=Continue'); await p.waitForSelector('#gf-results .gf-card');
		ok(await count(p) === 1, 'saved grants come back on the next sign-in');
		await p.click('#gf-delete'); await p.click('#gf-delete-yes'); await p.waitForSelector('#gf-signin:not([hidden])');
		ok(!(await p.context().cookies()).some((c) => c.name === 'olge_gf_session'), 'deleting the account signs out');

		// Submit form
		await p.goto(PAGE); await p.click('[data-gf-open=gf-submit]');
		await p.click('#gf-submit button[type=submit]');
		ok(await p.locator('#gf-submit .gf-err').count() === 9, 'every missing field is marked', await p.locator('#gf-submit .gf-err').count());
		if (SHOTS) { await p.screenshot({ path: SHOTS + '/submit.png' }); }
		const title = 'Test fund ' + Date.now(), f = (k) => '#gff-' + k;
		await p.fill(f('title'), title); await p.fill(f('provider'), 'Tester'); await p.fill(f('contact_email'), 'a@example.org'); await p.fill(f('description'), 'Pays for <script>alert(1)</script> trees.'); await p.fill(f('url'), 'example.org/fund');
		await p.fill(f('amount_min'), '5000'); await p.fill(f('amount_max'), '1000');
		await p.check('[name="sectors[]"][value=Biodiversity]'); await p.check('[name="regions[]"][value=Global]'); await p.check('[name="eligibility[]"][value=NGOs]'); await p.check('[name=consent]');
		await p.click('#gf-submit button[type=submit]'); await p.waitForSelector('#gf-err-amount_max'); ok(true, 'amounts the wrong way round are caught');
		await p.fill(f('amount_max'), '10,000'); await p.click('#gf-submit button[type=submit]'); await p.waitForSelector('.gf-thanks'); ok(true, 'a grant can be submitted');
		ok(JSON.parse(fs.readFileSync(MAIL, 'utf8').trim().split('\n').pop()).subject.includes(title), 'OLGE is told by email');
		await p.click('.gf-thanks button');
		const again = await p.request.post(BASE + '/?rest_route=/olge-gf/v1/submit', { form: { title: title.toUpperCase() + '!', provider: 'tester', contact_email: 'a@example.org', description: 'x', url: 'https://other.example.org', 'sectors[]': 'Biodiversity', 'regions[]': 'Global', 'eligibility[]': 'NGOs', consent: '1' } });
		ok(again.status() === 409, 'the same grant twice is refused', again.status());

		// Admin
		await p.goto(BASE + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit');
		await p.goto(BASE + '/wp-admin/admin.php?page=olge-grant-finder'); ok((await p.textContent('table')).includes(title), 'it waits for review in WordPress');
		await p.click('text=' + title); await p.fill(f('amount_text'), 'GBP 4,000 to 8,000'); await p.selectOption('[name=status]', 'approved'); await p.click('#submit');
		ok((await p.textContent('.notice')).includes('Saved'), 'edited and approved', await p.textContent('.notice'));
		await p.fill(f('url'), 'nonsense'); await p.fill(f('provider'), 'Kept text'); await p.click('#submit');
		ok((await p.textContent('.notice-error')).includes('Not saved') && await p.inputValue(f('provider')) === 'Kept text', 'a mistake is explained and nothing typed is lost');
		const v = await open(1440, 900); await v.fill('#gf-q', title); await v.waitForTimeout(300);
		ok(await count(v) === 1 && (await v.textContent('#gf-results')).includes('GBP 4,000 to 8,000') && (await v.textContent('#gf-results')).includes('Pays for'), 'visitors see it once approved'); await v.context().close();
		await p.goto(BASE + '/wp-admin/admin.php?page=olge-grant-finder&status=approved&s=' + encodeURIComponent(title));
		await p.check('[name="ids[]"]'); p.on('dialog', (d) => d.accept()); await p.selectOption('[name=bulk]', 'delete'); await p.click('text=Apply'); ok((await p.textContent('.notice')).includes('1 grant'), 'deleted in bulk');
		await p.goto(BASE + '/wp-admin/admin.php?page=olge-gf-activity'); ok(await p.isVisible('text=Daily jobs'), 'activity page'); if (SHOTS) { await p.screenshot({ path: SHOTS + '/activity.png' }); }
		await p.goto(BASE + '/wp-admin/admin.php?page=olge-gf-settings'); ok(await p.isVisible('text=Connected'), 'settings page');

		// Contributors
		await p.goto(PAGE); await p.click('text=Contributors');
		ok(await p.locator('#gf-contributors a').count() === 2 && (await p.textContent('#gf-contributors')).includes('Built by OLGE'), 'contributors pop-up');
		await p.keyboard.press('Escape'); ok(!await p.isVisible('#gf-contributors'), 'Escape closes it');
	}

	async function layout() {
		const slug = (await (await open(1440, 900)).$eval('#gf-results h3 a', (a) => a.href));
		for (const w of [320, 375, 430, 768, 921, 1024, 1440, 1920]) {
			for (const [name, url] of [['finder', PAGE], ['grant', slug]]) {
				const p = await open(w, 900, url); await p.waitForTimeout(300);
				const r = await p.evaluate(() => {
					const vw = document.documentElement.clientWidth, root = document.querySelector('.gf');
					const wide = [...root.querySelectorAll('*')].filter((e) => { const b = e.getBoundingClientRect(); return b.width && getComputedStyle(e).position !== 'absolute' && (b.right > vw + 1 || b.left < -1) && !e.closest('.gf-tabs,.gf-sr,.gf-trap,.gf-band'); });
					const small = [...root.querySelectorAll('button,select,input:not([type=hidden]),.gf-btn')].filter((e) => { const b = e.getBoundingClientRect(); return b.width && !e.closest('.gf-trap') && b.height < 32; });
					return { scroll: document.documentElement.scrollWidth - vw, wide: wide.slice(0, 3).map((e) => e.className || e.tagName), small: small.slice(0, 3).map((e) => e.className || e.id) };
				});
				ok(r.scroll <= 0 && !r.wide.length && !r.small.length, name + ' at ' + w + ' px', r);
				if (name === 'finder' && w <= 640) { await p.click('.gf-filter-toggle'); ok(await p.isVisible('#gf-f-sector'), 'filters open at ' + w); await p.click('[data-gf-open=gf-submit]'); const d = await p.$eval('#gf-submit', (e) => e.scrollWidth - e.clientWidth); ok(d <= 0, 'form fits at ' + w, d); await p.keyboard.press('Escape'); }
				if (SHOTS) { await p.screenshot({ path: SHOTS + '/' + name + '-' + w + '.png', fullPage: false }); }
				await p.context().close();
			}
		}
	}
})();
