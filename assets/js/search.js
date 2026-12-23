/* KeyLion: header search. Results are built with textContent only. */
(function () {
	'use strict';
	var cfg = window.keylionSearch;
	var box = document.querySelector('.kl-gsearch');
	if (!cfg || !box) { return; }
	var input = box.querySelector('input');
	var panel = box.querySelector('.kl-gsearch__results');
	var timer = null;
	var latest = 0;
	var active = -1;

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		n.className = cls;
		if (text) { n.textContent = text; }
		return n;
	}

	function links() { return panel.querySelectorAll('a'); }

	function highlight(i) {
		var all = links();
		if (!all.length) { return; }
		active = (i + all.length) % all.length;
		Array.prototype.forEach.call(all, function (a, n) { a.classList.toggle('is-active', n === active); });
		all[active].scrollIntoView({ block: 'nearest' });
	}

	function message(text) {
		panel.textContent = '';
		panel.appendChild(el('p', 'kl-gsearch__none', text));
		panel.hidden = false;
	}

	function draw(groups) {
		active = -1;
		if (!groups.length) { message(cfg.none); return; }
		panel.textContent = '';
		groups.forEach(function (group) {
			panel.appendChild(el('p', 'kl-gsearch__group', group.label));
			group.items.forEach(function (item) {
				var a = el('a', 'kl-gsearch__item');
				a.href = item.url;
				a.appendChild(el('span', 'kl-gsearch__title', item.title));
				if (item.meta) { a.appendChild(el('span', 'kl-gsearch__meta', item.meta)); }
				panel.appendChild(a);
			});
		});
		panel.hidden = false;
		highlight(0);
	}

	function run() {
		var q = input.value.trim();
		var id = ++latest;
		if (q.length < 2) { panel.hidden = true; return; }
		var url = cfg.url + '?action=keylion_search&nonce=' + encodeURIComponent(cfg.nonce) + '&q=' + encodeURIComponent(q);
		window.fetch(url, { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (id !== latest) { return; }
				if (res && res.success) { draw(res.data); } else { message(cfg.error); }
			})
			.catch(function () { if (id === latest) { message(cfg.error); } });
	}

	input.addEventListener('input', function () {
		window.clearTimeout(timer);
		latest++;
		timer = window.setTimeout(run, 250);
	});
	input.addEventListener('focus', function () { if (input.value.trim().length >= 2) { run(); } });
	input.addEventListener('keydown', function (e) {
		if (e.key === 'ArrowDown') { e.preventDefault(); highlight(active + 1); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
		else if (e.key === 'Enter') {
			e.preventDefault();
			var a = links()[active];
			if (a && !panel.hidden) { window.location.href = a.href; }
		} else if (e.key === 'Escape') { panel.hidden = true; }
	});
	document.addEventListener('click', function (e) { if (!box.contains(e.target)) { panel.hidden = true; } });
}());
