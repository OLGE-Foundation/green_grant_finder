/* OLGE Green Grant Finder. No build step and no dependencies. */
(function () {
	'use strict';
	const $ = (s, r) => (r || document).querySelector(s);
	const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
	const node = $('#gf-config');
	if (!node) { return; }
	const C = JSON.parse(node.textContent);

	/** Builds an element. Text is always set as text, so grant content can never become markup. */
	function el(tag, attrs, ...kids) {
		const e = document.createElement(tag);
		for (const [k, v] of Object.entries(attrs || {})) {
			if (v === null || v === undefined || v === false) { continue; }
			if (k.startsWith('on')) { e.addEventListener(k.slice(2), v); } else { e.setAttribute(k, v === true ? '' : v); }
		}
		e.append(...kids.flat().filter((x) => x !== null && x !== undefined && x !== ''));
		return e;
	}
	const clip = (t, n) => (t.length > n ? t.slice(0, n).replace(/\s+\S*$/, '') + '…' : t);
	const fold = (t) => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
	const today = new Date().toISOString().slice(0, 10);
	const days = (d) => Math.round((Date.parse(d) - Date.parse(today)) / 864e5);
	const left = (d) => { const n = days(d); return n < 0 ? '' : n === 0 ? 'last day' : n === 1 ? '1 day left' : n + ' days left'; };
	const nice = (d) => new Date(d + 'T12:00:00Z').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

	// Pop-ups ------------------------------------------------------------------
	document.addEventListener('click', (e) => {
		const open = e.target.closest('[data-gf-open]');
		if (open) { $('#' + open.dataset.gfOpen).showModal(); }
		if (e.target.closest('[data-gf-close]')) { e.target.closest('dialog').close(); }
		if (e.target.matches('dialog.gf-dialog') && !$('form', e.target)) { e.target.close(); }
		const share = e.target.closest('[data-gf-share]');
		if (share) { shareLink(share, share.dataset.gfShare, share.dataset.title); }
		const save = e.target.closest('[data-gf-save]');
		if (save) { toggleSave(+save.dataset.gfSave, save); }
	});

	async function shareLink(btn, url, title) {
		if (navigator.share && matchMedia('(pointer: coarse)').matches) {
			try { await navigator.share({ title, url }); return; } catch (e) { if (e.name === 'AbortError') { return; } }
		}
		const was = btn.dataset.label || btn.textContent;
		btn.dataset.label = was;
		try {
			await navigator.clipboard.writeText(url);
			btn.textContent = 'Link copied';
		} catch (e) {
			prompt('Copy this link', url);
			return;
		}
		say('Link copied.');
		setTimeout(() => { btn.textContent = was; }, 2000);
	}
	/** Shows a short result at the bottom of the screen and speaks it to screen readers. */
	const live = document.body.appendChild(el('p', { class: 'gf-live', role: 'status' }));
	let gone;
	const say = (t) => { live.textContent = ''; clearTimeout(gone); setTimeout(() => { live.textContent = t; }, 50); gone = setTimeout(() => { live.textContent = ''; }, 5000); };

	// Forms ----------------------------------------------------------------------
	function showErrors(form, errors) {
		$$('.gf-err', form).forEach((x) => x.remove());
		$$('[aria-invalid]', form).forEach((x) => { x.removeAttribute('aria-invalid'); if (x.dataset.hint !== undefined) { x.setAttribute('aria-describedby', x.dataset.hint); } else { x.removeAttribute('aria-describedby'); } });
		let first = null;
		$$('[data-field]', form).forEach((box) => {
			const msg = errors[box.dataset.field];
			if (!msg) { return; }
			const input = $('input,select,textarea', box), id = 'gf-err-' + box.dataset.field;
			box.append(el('p', { class: 'gf-err', id }, msg));
			if (input) {
				const hint = input.getAttribute('aria-describedby');
				if (hint) { input.dataset.hint = hint; }
				input.setAttribute('aria-invalid', 'true');
				input.setAttribute('aria-describedby', (hint ? hint + ' ' : '') + id);
			}
			first = first || input;
		});
		if (first) { first.focus(); }
	}
	async function send(path, body) {
		const data = new URLSearchParams(body instanceof FormData ? body : new URLSearchParams(body || {}));
		const r = await fetch(C.api + path, { method: 'POST', body: data, credentials: 'same-origin' });
		let j = {};
		try { j = await r.json(); } catch (e) { /* handled by the caller */ }
		return { code: r.status, ...j };
	}
	const OFFLINE = 'You seem to be offline. Check your connection and try again.';
	function wire(form, path, done) {
		if (!form) { return; }
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const status = $('.gf-status', form), btn = $('button[type=submit]', form), errs = {};
			$$('input,select,textarea', form).forEach((f) => {
				const box = f.closest('[data-field]');
				if (!box || f.checkValidity()) { return; }
				errs[box.dataset.field] = f.type === 'checkbox' ? 'Tick the box to continue.' : f.validity.valueMissing ? 'Fill in this field.' : f.type === 'email' ? 'Enter a valid email address.' : f.validationMessage;
			});
			$$('fieldset[data-field]', form).forEach((b) => { if (!$('input:checked', b)) { errs[b.dataset.field] = 'Tick at least one.'; } });
			showErrors(form, errs);
			if (Object.keys(errs).length) { status.textContent = 'Check the marked fields.'; return; }
			btn.disabled = true; status.textContent = 'Sending…';
			try {
				const r = await send(path, new FormData(form));
				status.textContent = '';
				if (r.errors) { showErrors(form, r.errors); status.textContent = 'Check the marked fields.'; }
				else if (r.duplicate) { status.replaceChildren('We already have this grant. ', r.url ? el('a', { href: r.url }, 'View it') : 'It is waiting for review.'); }
				else if (r.ok) { done(form); }
				else { status.textContent = r.message || 'Something went wrong. Please try again.'; }
			} catch (x) { status.textContent = OFFLINE; }
			btn.disabled = false;
		});
	}
	wire($('#gf-submit-form'), 'submit', (form) => {
		const box = el('div', { class: 'gf-thanks', tabindex: '-1' }, el('h2', { id: 'gf-thanks-h' }, 'Thank you'), el('p', {}, 'Your grant is waiting for review. It appears in the list once we have checked it.'), el('button', { type: 'button', class: 'gf-btn', 'data-gf-close': true }, 'Close'));
		const dialog = form.closest('dialog'), label = dialog.getAttribute('aria-labelledby');
		const rest = [...dialog.children].filter((c) => !c.matches('.gf-x'));
		form.reset(); rest.forEach((c) => { c.hidden = true; }); dialog.append(box);
		dialog.setAttribute('aria-labelledby', 'gf-thanks-h'); box.focus();
		dialog.addEventListener('close', () => { box.remove(); rest.forEach((c) => { c.hidden = false; }); dialog.setAttribute('aria-labelledby', label); }, { once: true });
	});
	$$('.gf-login-form').forEach((f) => wire(f, 'login', () => {
		const mail = f.elements.email.value;
		$('.gf-status', f).textContent = 'We sent a link to ' + mail + '. It works for one hour. Check your spam folder too.';
	}));

	// Saved grants -----------------------------------------------------------------
	let me = null; // null until the server has answered.
	const saved = new Map();
	function setMe(r) {
		me = { on: !!r.signed_in, email: r.email };
		saved.clear();
		(r.saved || []).forEach((g) => saved.set(g.id, g));
		$$('[data-gf-save]').forEach(paintSave);
		const n = $('#gf-tab-saved .gf-n');
		if (n) { n.hidden = !saved.size; n.textContent = saved.size; }
	}
	function paintSave(b) {
		const on = saved.has(+b.dataset.gfSave);
		b.setAttribute('aria-pressed', String(on));
		b.textContent = on ? 'Saved' : 'Save';
	}
	const meReady = send('me').then((r) => { if (r.code === 200) { setMe(r); } }, () => {});
	async function toggleSave(id, btn) {
		btn.disabled = true;
		await meReady;
		if (!me || !me.on) {
			btn.disabled = false;
			const d = $('#gf-login');
			$('[name=grant_id]', d).value = id; $('.gf-status', d).textContent = '';
			d.showModal();
			return;
		}
		const on = !saved.has(id);
		let r;
		try { r = await send('save', { grant_id: id, on: on ? 1 : 0 }); } catch (e) { r = { message: OFFLINE }; }
		btn.disabled = false;
		if (r.code !== 200) { say(r.message || 'This did not work. Please try again.'); btn.textContent = 'Try again'; return; }
		setMe(r);
		say(!r.signed_in ? 'You were signed out. Please sign in again.' : on ? 'Saved.' : 'Removed from your saved grants.');
		if (view === 'saved') { apply(true); }
	}

	// One grant's page ---------------------------------------------------------------
	$$('.gf-left').forEach((x) => { x.textContent = left(x.dataset.date) && '(' + left(x.dataset.date) + ')'; });
	let view = 'all';
	if (!C.grants) { return; }

	// Finder ---------------------------------------------------------------------------
	const PAGE = 24;
	const q = $('#gf-q'), out = $('#gf-results'), count = $('#gf-count'), clear = $('#gf-clear'), shareBtn = $('#gf-share-search');
	const F = Object.fromEntries($$('[data-f]').map((s) => [s.dataset.f, s]));
	const usd = (n) => 'US$' + Math.round(n).toLocaleString('en-US');
	const lo = (g) => (g.amount_min !== null ? +g.amount_min : g.amount_max !== null ? +g.amount_max : null);
	const hi = (g) => (g.amount_max !== null ? +g.amount_max : g.amount_min !== null ? +g.amount_min : null);
	const BANDS = { under_50k: [0, 49999.99], '50k_500k': [50000, 499999.99], over_500k: [500000, Infinity] };
	function amount(g) {
		if (g.amount_text) { return g.amount_text; }
		const a = g.amount_min, b = g.amount_max;
		if (a !== null && b !== null) { return +a === +b ? usd(a) : usd(a) + ' to ' + usd(b); }
		return b !== null ? 'Up to ' + usd(b) : a !== null ? 'From ' + usd(a) : 'Not stated';
	}
	const closed = (g) => g.deadline && g.deadline < today;
	const open = C.grants.filter((g) => !closed(g)); // The page may be cached for a few hours past midnight.
	const text = new Map();
	function hay(g) {
		if (!text.has(g.id)) { text.set(g.id, fold([g.title, g.provider, g.description, g.countries, ...g.sectors, ...g.regions, ...g.eligibility].join(' | '))); }
		return text.get(g.id);
	}
	let limit = PAGE;

	function card(g) {
		const url = C.grantBase + g.slug + '/', n = g.deadline ? days(g.deadline) : null;
		const when = !g.deadline ? 'Open all year' : closed(g) ? 'Closed ' + nice(g.deadline) : 'Closes ' + nice(g.deadline);
		const soon = n !== null && n >= 0 && n <= 30;
		const fact = (k, v) => el('div', {}, el('dt', {}, k), el('dd', {}, v));
		const save = el('button', { type: 'button', class: 'gf-textbtn', 'data-gf-save': g.id, 'aria-label': 'Save ' + g.title });
		paintSave(save);
		return el('article', { class: 'gf-card' + (closed(g) ? ' is-closed' : ''), 'data-id': g.id },
			el('p', { class: 'gf-when' + (soon ? ' is-soon' : '') }, when, soon ? el('span', {}, left(g.deadline)) : null),
			el('h3', {}, el('a', { href: url }, g.title)),
			el('p', { class: 'gf-by' }, g.provider),
			el('p', { class: 'gf-text' }, clip(g.description.replace(/\s+/g, ' '), 150)),
			el('dl', { class: 'gf-mini' }, fact('Amount', amount(g)), fact('Region', g.regions.join(', ')), fact('For', g.eligibility.join(', '))),
			el('ul', { class: 'gf-chips' }, g.sectors.map((s) => el('li', {}, s))),
			el('div', { class: 'gf-cardfoot' }, save, el('button', { type: 'button', class: 'gf-textbtn', 'data-gf-share': url, 'data-title': g.title, 'aria-label': 'Share ' + g.title }, 'Share')));
	}

	function match(g) {
		const words = fold(q.value).split(/\s+/).filter(Boolean);
		if (!words.every((w) => hay(g).includes(w))) { return false; }
		if (F.sector.value && !g.sectors.includes(F.sector.value)) { return false; }
		// A grant open worldwide is open in every region too.
		if (F.region.value && !g.regions.includes(F.region.value) && !g.regions.includes('Global')) { return false; }
		if (F.who.value && !g.eligibility.includes(F.who.value)) { return false; }
		const a = F.amount.value;
		if (a === 'unstated') { return lo(g) === null; }
		return !a || (lo(g) !== null && lo(g) <= BANDS[a][1] && hi(g) >= BANDS[a][0]);
	}
	const SORT = {
		deadline: (a, b) => (closed(a) ? 1 : 0) - (closed(b) ? 1 : 0) || (a.deadline || '9999').localeCompare(b.deadline || '9999'),
		amount: (a, b) => (hi(b) === null ? -1 : hi(b)) - (hi(a) === null ? -1 : hi(a)),
		new: (a, b) => b.added.localeCompare(a.added),
	};
	const filtered = () => !!(q.value.trim() || F.sector.value || F.region.value || F.who.value || F.amount.value);

	function draw() {
		const isSaved = view === 'saved', list = (isSaved ? [...saved.values()] : open).filter(match).sort((a, b) => SORT[F.sort.value](a, b) || a.title.localeCompare(b.title));
		$('#gf-signin').hidden = !isSaved || !me || me.on;
		$('#gf-tools').hidden = isSaved && !(me && me.on);
		const acc = $('#gf-account');
		acc.hidden = !(isSaved && me && me.on);
		$('strong', acc).textContent = (me && me.email) || '';
		const noun = isSaved ? ' saved grant' : ' open grant';
		count.textContent = list.length + noun + (list.length === 1 ? '' : 's') + (F.region.value && F.region.value !== 'Global' ? ', including those open worldwide' : '');
		clear.hidden = !filtered();
		shareBtn.hidden = !filtered() || isSaved;
		out.replaceChildren(...list.slice(0, limit).map(card));
		if (list.length > limit) {
			out.append(el('button', { type: 'button', class: 'gf-btn gf-line gf-moreresults', onclick: () => { const at = limit; limit += PAGE; draw(); const next = $$('.gf-card h3 a', out)[at]; if (next) { next.focus(); } } }, 'Show more grants'));
		}
		if (!list.length) {
			out.append(isSaved && !saved.size
				? el('div', { class: 'gf-empty' }, el('h3', {}, 'Nothing saved yet'), el('p', {}, 'Choose Save on any grant and it appears here.'), el('button', { type: 'button', class: 'gf-btn', onclick: () => show('all') }, 'Browse grants'))
				: el('div', { class: 'gf-empty' }, el('h3', {}, 'No grants match'), el('p', {}, 'Try fewer filters or a broader search. New grants are added every day.'), el('button', { type: 'button', class: 'gf-btn', onclick: reset }, 'Clear filters')));
		}
	}
	function address() {
		const u = new URL(location.href);
		const set = (k, v) => (v ? u.searchParams.set('gf_' + k, v) : u.searchParams.delete('gf_' + k));
		set('q', q.value.trim());
		Object.entries(F).forEach(([k, s]) => set(k, k === 'sort' && s.value === 'deadline' ? '' : s.value));
		set('view', view === 'saved' ? 'saved' : '');
		return u;
	}
	function apply(keep) {
		if (!keep) { limit = PAGE; }
		draw();
		history.replaceState(null, '', address());
	}
	function reset() {
		q.value = '';
		Object.entries(F).forEach(([k, s]) => { if (k !== 'sort') { s.value = ''; } });
		apply();
		q.focus();
	}
	const tabs = $$('.gf-tabs [role=tab]');
	function show(v, focus) {
		view = v;
		tabs.forEach((t) => {
			const on = t.dataset.view === v;
			t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1;
			if (on) { $('#gf-main').setAttribute('aria-labelledby', t.id); if (focus) { t.focus(); } }
		});
		apply();
	}
	tabs.forEach((t, i) => {
		t.addEventListener('click', () => show(t.dataset.view));
		t.addEventListener('keydown', (e) => { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { show(tabs[(i + 1) % tabs.length].dataset.view, true); } });
	});

	let timer;
	q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(apply, 150); });
	$('#gf-filters').addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(timer); apply(); });
	Object.values(F).forEach((s) => s.addEventListener('change', () => apply()));
	clear.addEventListener('click', reset);
	shareBtn.addEventListener('click', () => shareLink(shareBtn, address().href, 'Green Grant Finder'));
	$('.gf-filter-toggle').addEventListener('click', (e) => { const on = $('#gf-selects').classList.toggle('is-open'); e.currentTarget.setAttribute('aria-expanded', String(on)); });
	const account = async (path, done) => { try { const r = await send(path); if (r.code === 200) { setMe(r); draw(); say(done); return; } say(r.message || 'This did not work. Please try again.'); } catch (e) { say(OFFLINE); } };
	$('#gf-logout').addEventListener('click', () => account('logout', 'You are signed out.'));
	$('#gf-delete').addEventListener('click', () => $('#gf-delete-ask').showModal());
	$('#gf-delete-yes').addEventListener('click', async () => { await account('delete', 'Your account is deleted.'); $('#gf-delete-ask').close(); });

	// Start from the address, so a shared search opens the same way.
	const P = new URLSearchParams(location.search);
	q.value = P.get('gf_q') || '';
	Object.entries(F).forEach(([k, s]) => { const v = P.get('gf_' + k); if (v && [...s.options].some((o) => o.value === v)) { s.value = v; } });
	view = P.get('gf_view') === 'saved' ? 'saved' : 'all';
	show(view);
	meReady.then(() => { if (!me) { me = { on: false }; } draw(); });
})();
