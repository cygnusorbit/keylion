/* Collapsible product groups. Closed groups are remembered in this browser. */
(function () {
	'use strict';
	var KEY = 'keylion_closed_groups';
	var closed = {};
	try { closed = JSON.parse(window.localStorage.getItem(KEY)) || {}; } catch (e) { closed = {}; }
	Array.prototype.forEach.call(document.querySelectorAll('.kl-group'), function (group) {
		var id = group.getAttribute('data-kl-group');
		var btn = group.querySelector('.kl-group__btn');
		function set(open) {
			group.classList.toggle('is-collapsed', !open);
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		set(!closed[id]);
		btn.addEventListener('click', function () {
			var open = group.classList.contains('is-collapsed');
			set(open);
			if (open) { delete closed[id]; } else { closed[id] = 1; }
			try { window.localStorage.setItem(KEY, JSON.stringify(closed)); } catch (e) {}
		});
	});
}());

/* "Hide $0.00 Product" switch. Also updates each group's count and hides groups left empty. */
(function () {
	'use strict';
	var KEY = 'keylion_hide_free';
	var box = document.querySelector('input[type="checkbox"][name="kl_hide_free"]');
	if (!box) { return; }
	function apply() {
		Array.prototype.forEach.call(document.querySelectorAll('.kl-group'), function (group) {
			var shown = 0;
			Array.prototype.forEach.call(group.querySelectorAll('tr:not(.kl-group__head)'), function (row) {
				var hide = box.checked && row.hasAttribute('data-kl-free');
				row.classList.toggle('is-hidden-free', hide);
				if (!hide) { shown += 1; }
			});
			group.classList.toggle('is-all-free', shown === 0);
			group.querySelector('.kl-group__count').textContent = shown;
		});
	}
	try { box.checked = window.localStorage.getItem(KEY) === '1'; } catch (e) {}
	box.addEventListener('change', function () {
		try { window.localStorage.setItem(KEY, box.checked ? '1' : '0'); } catch (e) {}
		apply();
	});
	apply();
}());
