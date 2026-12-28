/* KeyLion Pro promotion: slider and full-screen sidebar link. Plain ES5. */
(function () {
	'use strict';
	var doc = document;
	var data = window.keylionPromo || {};

	var menu = doc.querySelector('.kl-sidebar__menu');
	if (menu && data.url) {
		var link = doc.createElement('a');
		link.className = 'kl-side-link kl-promo-side';
		link.href = data.url;
		link.target = '_blank';
		link.rel = 'noopener';
		link.textContent = data.label;
		menu.appendChild(link);
	}

	var locked = data.locked || [];
	Array.prototype.forEach.call(doc.querySelectorAll('.kl-nav a, .kl-side-link'), function (item) {
		var match = /[?&]page=keylion-([a-z0-9-]+)/.exec(item.getAttribute('href') || '');
		if (!match || locked.indexOf(match[1]) === -1) { return; }
		item.removeAttribute('href');
		item.setAttribute('aria-disabled', 'true');
		item.style.opacity = '0.45';
		item.style.cursor = 'default';
		item.style.pointerEvents = 'none';
	});

	var box = doc.querySelector('[data-kl-slider]');
	if (!box) { return; }
	var slides = box.querySelectorAll('.kl-promo-slide');
	var dots = box.querySelector('.kl-promo-dots');
	var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var index = 0;
	var paused = false;
	var i;

	for (i = 0; i < slides.length; i++) { dots.appendChild(doc.createElement('i')); }

	function show(next) {
		index = (next + slides.length) % slides.length;
		for (var n = 0; n < slides.length; n++) {
			if (n === index) { slides[n].removeAttribute('hidden'); } else { slides[n].setAttribute('hidden', 'hidden'); }
			dots.children[n].className = n === index ? 'is-current' : '';
		}
	}

	box.addEventListener('click', function (event) {
		var button = event.target.closest('[data-kl-slide]');
		if (button) { show(index + parseInt(button.getAttribute('data-kl-slide'), 10)); }
	});
	box.addEventListener('mouseenter', function () { paused = true; });
	box.addEventListener('mouseleave', function () { paused = false; });
	box.addEventListener('focusin', function () { paused = true; });
	box.addEventListener('focusout', function () { paused = false; });
	show(0);
	if (!still) {
		window.setInterval(function () { if (!paused) { show(index + 1); } }, parseInt(box.getAttribute('data-kl-slider'), 10) || 5000);
	}
})();
