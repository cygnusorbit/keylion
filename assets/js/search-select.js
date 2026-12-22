/* KeyLion: long dropdowns get a search field and a short, scrolling list.
 * The real <select> stays in the form, so saving works as before. */
(function () {
	'use strict';
	var doc = document;
	var text = window.keylionSearchSelect || { search: 'Search', none: 'No matches' };
	var MIN = 9; // Shorter lists keep the normal dropdown.
	var count = 0;

	function el(tag, cls) {
		var n = doc.createElement(tag);
		if (cls) { n.className = cls; }
		return n;
	}

	function enhance(select) {
		var listId = 'kl-ss-list-' + (++count);
		var wrap = el('div', 'kl-ss');
		var btn = el('button', 'kl-ss__btn');
		var pop = el('div', 'kl-ss__pop');
		var search = el('input', 'kl-input kl-ss__search');
		var list = el('ul', 'kl-ss__list');
		var none = el('p', 'kl-ss__none');
		var active = -1;
		var shown = [];

		btn.type = 'button';
		btn.setAttribute('aria-haspopup', 'listbox');
		btn.setAttribute('aria-expanded', 'false');
		btn.disabled = select.disabled;
		search.type = 'search';
		search.autocomplete = 'off';
		search.placeholder = text.search;
		search.setAttribute('aria-label', text.search);
		search.setAttribute('aria-controls', listId);
		list.id = listId;
		list.setAttribute('role', 'listbox');
		none.textContent = text.none;
		none.hidden = true;
		pop.hidden = true;

		select.parentNode.insertBefore(wrap, select);
		pop.appendChild(search);
		pop.appendChild(list);
		pop.appendChild(none);
		wrap.appendChild(select);
		wrap.appendChild(btn);
		wrap.appendChild(pop);
		select.classList.add('kl-ss__native');
		select.tabIndex = -1;

		function label() {
			var o = select.options[select.selectedIndex];
			btn.textContent = o ? o.text : '';
		}

		function highlight(i) {
			active = i;
			Array.prototype.forEach.call(list.children, function (li, n) {
				li.classList.toggle('is-active', n === i);
			});
			var li = list.children[i];
			if (!li) { search.removeAttribute('aria-activedescendant'); return; }
			search.setAttribute('aria-activedescendant', li.id);
			if (li.offsetTop < list.scrollTop) { list.scrollTop = li.offsetTop; }
			else if (li.offsetTop + li.offsetHeight > list.scrollTop + list.clientHeight) { list.scrollTop = li.offsetTop + li.offsetHeight - list.clientHeight; }
		}

		function draw() {
			var q = search.value.trim().toLowerCase();
			var start = 0;
			list.textContent = '';
			shown = Array.prototype.filter.call(select.options, function (o) {
				return !o.disabled && o.text.toLowerCase().indexOf(q) !== -1;
			});
			shown.forEach(function (o, n) {
				var li = el('li', 'kl-ss__opt');
				li.id = listId + '-' + n;
				li.textContent = o.text;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', o.selected ? 'true' : 'false');
				li.addEventListener('mousedown', function (e) { e.preventDefault(); });
				li.addEventListener('click', function () { choose(n); });
				list.appendChild(li);
				if (o.selected) { start = n; }
			});
			none.hidden = shown.length > 0;
			highlight(shown.length ? start : -1);
		}

		function close(focus) {
			pop.hidden = true;
			btn.setAttribute('aria-expanded', 'false');
			if (focus) { btn.focus(); }
		}

		function open() {
			pop.hidden = false;
			btn.setAttribute('aria-expanded', 'true');
			search.value = '';
			draw();
			search.focus();
		}

		function choose(n) {
			var o = shown[n];
			if (!o) { return; }
			if (!o.selected) {
				o.selected = true;
				select.dispatchEvent(new Event('change', { bubbles: true }));
			}
			label();
			close(true);
		}

		btn.addEventListener('click', function () { if (pop.hidden) { open(); } else { close(false); } });
		btn.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); open(); }
		});
		search.addEventListener('input', draw);
		search.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(active + 1, shown.length - 1)); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(active - 1, 0)); }
			else if (e.key === 'Enter') { e.preventDefault(); choose(active); }
			else if (e.key === 'Escape') { e.preventDefault(); close(true); }
			else if (e.key === 'Tab') { close(false); }
		});
		doc.addEventListener('click', function (e) { if (!pop.hidden && !wrap.contains(e.target)) { close(false); } });
		select.addEventListener('change', label);
		select.addEventListener('focus', function () { btn.focus(); });
		if (select.form) { select.form.addEventListener('reset', function () { setTimeout(label, 0); }); }
		label();
	}

	Array.prototype.forEach.call(doc.querySelectorAll('.kl-wrap select.kl-select'), function (select) {
		// Repeating rows are copied by admin.js, so they keep the normal dropdown.
		if (select.multiple || select.options.length < MIN || select.closest('.kl-repeat__item, template')) { return; }
		enhance(select);
	});
}());
