/* KeyLion admin behaviour: modals, copy, reveal, confirm, repeaters, conditional fields, tabs.
   Plain ES5 so it runs the same in Chrome, Safari, Firefox and Edge. */
(function () {
	'use strict';
	var doc = document;

	function qs(sel, ctx) { return (ctx || doc).querySelector(sel); }
	function qsa(sel, ctx) { return Array.prototype.slice.call((ctx || doc).querySelectorAll(sel)); }

	/* Modals */
	function openModal(id) {
		var modal = doc.getElementById(id);
		if (!modal) { return; }
		modal.removeAttribute('hidden');
		var focusable = qs('button, [href], input, select, textarea', modal);
		if (focusable) { focusable.focus(); }
	}
	function closeModal(modal) {
		if (modal) { modal.setAttribute('hidden', 'hidden'); }
	}

	/* Copy to clipboard with a fallback for older Safari */
	function copyText(text, done) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () { legacyCopy(text, done); });
		} else {
			legacyCopy(text, done);
		}
	}
	function legacyCopy(text, done) {
		var area = doc.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', 'readonly');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		doc.body.appendChild(area);
		area.select();
		try { doc.execCommand('copy'); } catch (e) { /* ignore */ }
		doc.body.removeChild(area);
		if (done) { done(); }
	}

	/* Repeaters: <div data-kl-repeat><template data-kl-repeat-template>...{{i}}...</template><div data-kl-repeat-list>... */
	function addRepeatRow(box) {
		var tpl = qs('[data-kl-repeat-template]', box);
		var list = qs('[data-kl-repeat-list]', box);
		if (!tpl || !list) { return; }
		var index = parseInt(box.getAttribute('data-kl-next') || String(list.children.length), 10);
		box.setAttribute('data-kl-next', String(index + 1));
		var html = tpl.innerHTML.replace(/__i__/g, String(index));
		var holder = doc.createElement('div');
		holder.innerHTML = html;
		while (holder.firstChild) { list.appendChild(holder.firstChild); }
		refreshDepends();
	}

	/* Conditional fields: data-kl-depends="field_name" or "field_name=value" */
	function fieldValue(name) {
		var inputs = qsa('[name="' + name.replace(/"/g, '\\"') + '"]');
		var value = '';
		var hasCheckbox = false;
		inputs.forEach(function (el) {
			if (el.type === 'hidden' && inputs.length > 1) { return; }
			if (el.type === 'checkbox' || el.type === 'radio') {
				if (el.type === 'checkbox') { hasCheckbox = true; }
				if (el.checked) { value = el.value; }
			} else {
				value = el.value;
			}
		});
		if (hasCheckbox && value === '') { value = '0'; }
		return value;
	}
	function refreshDepends() {
		qsa('[data-kl-depends]').forEach(function (el) {
			var rule = el.getAttribute('data-kl-depends');
			var parts = rule.split('=');
			var current = fieldValue(parts[0]);
			var show = parts.length > 1 ? (current === parts[1]) : (current !== '' && current !== '0');
			if (show) { el.removeAttribute('hidden'); } else { el.setAttribute('hidden', 'hidden'); }
		});
	}

	doc.addEventListener('click', function (event) {
		var target = event.target;
		if (!target || !target.closest) { return; }

		if (target.closest('[data-kl-sidebar-toggle]')) {
			event.preventDefault();
			var shell = qs('.kl-shell');
			if (shell) { shell.classList.toggle('kl-sidebar-open'); }
			return;
		}
		if (target.closest('[data-kl-sidebar-close]')) {
			var open = qs('.kl-shell');
			if (open) { open.classList.remove('kl-sidebar-open'); }
			return;
		}

		var opener = target.closest('[data-kl-open]');
		if (opener) { event.preventDefault(); openModal(opener.getAttribute('data-kl-open')); return; }

		var closer = target.closest('[data-kl-close]');
		if (closer) { event.preventDefault(); closeModal(closer.closest('.kl-modal')); return; }

		if (target.classList && target.classList.contains('kl-modal')) { closeModal(target); return; }

		var copy = target.closest('[data-kl-copy]');
		if (copy) {
			event.preventDefault();
			if (copy.hasAttribute('data-kl-icon')) {
				var tip = copy.getAttribute('title');
				copyText(copy.getAttribute('data-kl-copy'), function () {
					copy.classList.add('is-done');
					copy.setAttribute('title', copy.getAttribute('data-kl-copied') || 'Copied');
					setTimeout(function () { copy.classList.remove('is-done'); copy.setAttribute('title', tip); }, 1500);
				});
				return;
			}
			var label = copy.textContent;
			copyText(copy.getAttribute('data-kl-copy'), function () {
				copy.textContent = copy.getAttribute('data-kl-copied') || 'Copied';
				setTimeout(function () { copy.textContent = label; }, 1500);
			});
			return;
		}

		var reveal = target.closest('[data-kl-reveal]');
		if (reveal) {
			event.preventDefault();
			var holder = reveal.closest('.kl-key');
			var code = holder ? qs('.kl-key__value', holder) : null;
			if (code) {
				var shown = code.getAttribute('data-shown') === '1';
				code.textContent = shown ? code.getAttribute('data-mask') : code.getAttribute('data-key');
				code.setAttribute('data-shown', shown ? '0' : '1');
				if (reveal.hasAttribute('data-kl-icon')) {
					reveal.classList.toggle('is-on', !shown);
					reveal.setAttribute('aria-pressed', shown ? 'false' : 'true');
					var name = reveal.getAttribute(shown ? 'data-kl-label-off' : 'data-kl-label-on');
					if (name) { reveal.setAttribute('title', name); reveal.setAttribute('aria-label', name); }
				} else {
					var text = reveal.getAttribute(shown ? 'data-kl-label-off' : 'data-kl-label-on');
					if (text) { reveal.textContent = text; }
					reveal.setAttribute('aria-pressed', shown ? 'false' : 'true');
				}
			}
			return;
		}

		var confirmer = target.closest('[data-kl-confirm]');
		if (confirmer && !window.confirm(confirmer.getAttribute('data-kl-confirm'))) { event.preventDefault(); return; }

		var add = target.closest('[data-kl-repeat-add]');
		if (add) { event.preventDefault(); addRepeatRow(add.closest('[data-kl-repeat]')); return; }

		var remove = target.closest('[data-kl-repeat-remove]');
		if (remove) {
			event.preventDefault();
			var item = remove.closest('.kl-repeat__item');
			if (item && item.parentNode) { item.parentNode.removeChild(item); }
			return;
		}

		var tab = target.closest('[data-kl-tab]');
		if (tab) {
			event.preventDefault();
			var group = tab.closest('[data-kl-tabs]');
			var scope = group ? group.parentNode : doc;
			qsa('[data-kl-tab]', group).forEach(function (b) { b.classList.toggle('is-current', b === tab); });
			qsa('.kl-tab-panel', scope).forEach(function (p) {
				if (p.getAttribute('data-kl-panel') === tab.getAttribute('data-kl-tab')) { p.removeAttribute('hidden'); } else { p.setAttribute('hidden', 'hidden'); }
			});
		}
	});

	doc.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' || event.keyCode === 27) {
			qsa('.kl-modal:not([hidden])').forEach(closeModal);
			var drawer = qs('.kl-shell');
			if (drawer) { drawer.classList.remove('kl-sidebar-open'); }
		}
	});

	doc.addEventListener('change', function (event) {
		var menu = event.target;
		if (menu && menu.getAttribute && menu.getAttribute('data-kl-perpage')) {
			window.location.href = menu.getAttribute('data-kl-perpage').replace('__KLPP__', encodeURIComponent(menu.value));
		}
	});

	doc.addEventListener('change', refreshDepends);
	/* Account: show or hide a changelog row */
	doc.addEventListener('click', function (e) {
		var b = e.target.closest ? e.target.closest('[data-kl-notes]') : null;
		if (!b) { return; }
		var row = doc.getElementById(b.getAttribute('data-kl-notes'));
		if (!row) { return; }
		var opening = row.hasAttribute('hidden');
		if (opening) { row.removeAttribute('hidden'); } else { row.setAttribute('hidden', ''); }
		b.setAttribute('aria-expanded', opening ? 'true' : 'false');
	});

	/* Collapsible cards (All Access passes) */
	function initCollapsibles() {
		qsa('.kl-card[data-kl-ms-target]').forEach(function (card) {
			var title = card.querySelector('.kl-card__title');
			var head = card.querySelector('.kl-card__head') || title;
			var body = head ? head.nextElementSibling : null;
			if (!title || !body) { return; }
			var sum = doc.createElement('span');
			sum.className = 'kl-card__sum';
			title.appendChild(sum);
			card.classList.add('is-collapsible', 'is-collapsed');
			head.setAttribute('role', 'button');
			head.setAttribute('tabindex', '0');
			head.setAttribute('aria-expanded', 'false');
			function field(suffix) { return card.querySelector('[name$="' + suffix + '"]'); }
			function opt(sel) { return sel && sel.options && sel.selectedIndex > -1 ? sel.options[sel.selectedIndex].text : ''; }
			function summary() {
				var parts = [opt(field('[mode]'))], lim = field('[limit]');
				if (lim && parseInt(lim.value, 10) > 0) { parts.push(lim.value + ' / ' + opt(field('[period]'))); }
				sum.textContent = parts.filter(Boolean).join(' \u00b7 ');
			}
			function set(open) {
				card.classList.toggle('is-collapsed', !open);
				head.setAttribute('aria-expanded', open ? 'true' : 'false');
			}
			head.addEventListener('click', function () { set(card.classList.contains('is-collapsed')); });
			head.addEventListener('keydown', function (e) {
				var k = e.key || e.keyCode;
				if (k === 'Enter' || k === ' ' || k === 'Spacebar' || k === 13 || k === 32) { e.preventDefault(); set(card.classList.contains('is-collapsed')); }
			});
			card.addEventListener('change', summary);
			card.addEventListener('input', summary);
			card.addEventListener('kl-expand', function () { set(true); });
			summary();
		});
	}

	/* Searchable multi-select */
	function initMultiselects() {
		qsa('[data-kl-ms]').forEach(function (root) {
			var opts = qsa('[data-kl-ms-opt]', root).map(function (s) {
				var inp = s.querySelector('input');
				return { id: s.getAttribute('data-kl-ms-opt'), label: s.getAttribute('data-label'), input: inp, on: inp.getAttribute('data-on') === '1' };
			});
			var targets = root.hasAttribute('data-kl-ms-targets');
			var chips = root.querySelector('.kl-ms__chips');
			var add = root.querySelector('.kl-ms__add');
			var pop = root.querySelector('.kl-ms__pop');
			var search = root.querySelector('.kl-ms__search');
			var list = root.querySelector('.kl-ms__list');
			var nomatch = root.querySelector('.kl-ms__nomatch');
			var empty = root.querySelector('.kl-ms__empty');
			var shown = [], active = -1;

			function isOpen() { return !pop.hidden; }
			function close() { pop.hidden = true; add.setAttribute('aria-expanded', 'false'); }
			function open() {
				pop.hidden = false; add.setAttribute('aria-expanded', 'true');
				search.value = ''; filter(); search.focus();
			}
			function pick(o) {
				o.on = true; render();
				if (targets) { qsa('[data-kl-ms-target="' + o.id + '"]').forEach(function (c) { c.dispatchEvent(new Event('kl-expand')); if (c.scrollIntoView) { c.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } }); }
				if (!opts.some(function (x) { return !x.on; })) { close(); add.focus(); } else { search.focus(); }
			}
			function setActive(i) {
				active = i;
				qsa('.kl-ms__opt', list).forEach(function (li, n) { li.classList.toggle('is-active', n === i); if (n === i && li.scrollIntoView) { li.scrollIntoView({ block: 'nearest' }); } });
			}
			function filter() {
				var q = search.value.toLowerCase().replace(/^\s+|\s+$/g, '');
				shown = opts.filter(function (o) { return !o.on && (!q || o.label.toLowerCase().indexOf(q) !== -1); });
				list.innerHTML = '';
				shown.forEach(function (o) {
					var li = doc.createElement('li');
					li.className = 'kl-ms__opt'; li.setAttribute('role', 'option'); li.textContent = o.label;
					li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(o); });
					list.appendChild(li);
				});
				nomatch.hidden = shown.length > 0;
				nomatch.textContent = root.getAttribute('data-none') || '';
				setActive(shown.length ? 0 : -1);
			}
			function render() {
				chips.innerHTML = '';
				var any = false;
				opts.forEach(function (o) {
					o.input.value = o.on ? '1' : '0';
					if (targets) {
						qsa('[data-kl-ms-target="' + o.id + '"]').forEach(function (c) { if (o.on) { c.removeAttribute('hidden'); } else { c.setAttribute('hidden', 'hidden'); } });
					}
					if (!o.on) { return; }
					any = true;
					var li = doc.createElement('li'); li.className = 'kl-ms__chip';
					var t = doc.createElement('span'); t.textContent = o.label;
					var b = doc.createElement('button'); b.type = 'button';
					b.setAttribute('aria-label', (root.getAttribute('data-remove') || 'Remove') + ' ' + o.label);
					b.innerHTML = '&times;';
					b.addEventListener('click', function () { o.on = false; render(); add.focus(); });
					li.appendChild(t); li.appendChild(b); chips.appendChild(li);
				});
				if (empty) { empty.hidden = any; }
				add.disabled = !opts.some(function (x) { return !x.on; });
				if (isOpen()) { filter(); }
			}
			add.addEventListener('click', function () { if (isOpen()) { close(); } else { open(); } });
			search.addEventListener('input', filter);
			search.addEventListener('keydown', function (e) {
				var k = e.key || e.keyCode;
				if (k === 'ArrowDown' || k === 'Down' || k === 40) { e.preventDefault(); if (shown.length) { setActive((active + 1) % shown.length); } }
				else if (k === 'ArrowUp' || k === 'Up' || k === 38) { e.preventDefault(); if (shown.length) { setActive((active - 1 + shown.length) % shown.length); } }
				else if (k === 'Enter' || k === 13) { e.preventDefault(); if (shown[active]) { pick(shown[active]); } }
				else if (k === 'Escape' || k === 'Esc' || k === 27) { e.preventDefault(); close(); add.focus(); }
			});
			doc.addEventListener('mousedown', function (e) { if (isOpen() && !root.contains(e.target)) { close(); } });
			render();
		});
	}

	/* Settings sidebar scroll-spy */
	function initSettingsNav() {
		var links = qsa('.kl-setnav__link[data-kl-spy]');
		if (!links.length) { return; }
		var items = [];
		links.forEach(function (a) {
			var t = doc.getElementById(a.getAttribute('data-kl-spy'));
			if (t) { items.push({ a: a, t: t }); }
		});
		function mark(a) { items.forEach(function (i) { i.a.classList.toggle('is-active', i.a === a); }); }
		function spy() {
			var cur = items[0] ? items[0].a : null, line = 120;
			items.forEach(function (i) { if (i.t.getBoundingClientRect().top <= line) { cur = i.a; } });
			var se = doc.scrollingElement || doc.documentElement;
			if (items.length && window.innerHeight + window.pageYOffset >= se.scrollHeight - 4) { cur = items[items.length - 1].a; }
			mark(cur);
		}
		var tick = false;
		doc.addEventListener('scroll', function () {
			if (tick) { return; }
			tick = true;
			(window.requestAnimationFrame || function (f) { return setTimeout(f, 16); })(function () { tick = false; spy(); });
		}, true);
		window.addEventListener('resize', spy);
		links.forEach(function (a) {
			a.addEventListener('click', function (e) {
				var t = doc.getElementById(a.getAttribute('data-kl-spy'));
				if (!t) { return; }
				e.preventDefault();
				t.scrollIntoView({ behavior: 'smooth', block: 'start' });
				mark(a);
				if (window.history && history.replaceState) { history.replaceState(null, '', '#' + t.id); }
			});
		});
		spy();
	}

	doc.addEventListener('DOMContentLoaded', function () {
		initSettingsNav();
		initCollapsibles();
		initMultiselects();
		refreshDepends();
		qsa('.kl-modal[data-kl-autoopen]').forEach(function (m) { m.removeAttribute('hidden'); });
	});
})();
