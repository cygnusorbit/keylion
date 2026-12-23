/* KeyLion: collapsible category groups for "What this key also unlocks". */
(function () {
	'use strict';
	Array.prototype.forEach.call(document.querySelectorAll('[data-kl-unlocks]'), function (group) {
		var btn = group.querySelector('.kl-unlocks__btn');
		var body = group.querySelector('.kl-unlocks__body');
		var all = group.querySelector('[data-kl-unlocks-all]');
		var count = group.querySelector('.kl-unlocks__count');
		var boxes = Array.prototype.slice.call(body.querySelectorAll('input[type="checkbox"]'));

		function sync() {
			var on = boxes.filter(function (b) { return b.checked; }).length;
			all.checked = on === boxes.length;
			count.textContent = on + ' / ' + boxes.length;
		}

		btn.addEventListener('click', function () {
			body.hidden = !body.hidden;
			btn.setAttribute('aria-expanded', body.hidden ? 'false' : 'true');
		});
		all.addEventListener('change', function () {
			boxes.forEach(function (b) {
				if (!b.disabled) { b.checked = all.checked; }
			});
			sync();
		});
		body.addEventListener('change', sync);
		sync();
	});
}());
