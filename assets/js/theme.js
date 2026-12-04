/* KeyLion Theme screen: syncs color pickers with their hex fields, updates the live preview, and runs the logo picker.
   Plain ES5 so it runs the same in Chrome, Safari, Firefox and Edge. */
(function () {
	'use strict';
	var doc = document;
	var cfg = window.KeyLionTheme || { defaults: {}, fonts: {}, i18n: {} };
	var form = doc.getElementById('kl-theme-form');
	var preview = doc.getElementById('kl-theme-preview');
	if (!form || !preview) { return; }

	var COLOR_KEYS = ['primary', 'text', 'muted', 'bg', 'card', 'border', 'ok', 'warn', 'bad', 'info'];
	var HEX = /^#[0-9a-f]{6}$/i;

	function qs(sel, ctx) { return (ctx || doc).querySelector(sel); }
	function field(key) { return form.elements['keylion_theme[' + key + ']']; }

	/* Same formulas as KeyLion_Theme in PHP, so the preview matches what is saved. */
	function rgb(hex) {
		var n = parseInt(hex.slice(1), 16);
		return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
	}
	function toHex(c) {
		return '#' + c.map(function (x) {
			var s = Math.round(x).toString(16);
			return s.length < 2 ? '0' + s : s;
		}).join('');
	}
	function mix(a, b, t) {
		var x = rgb(a), y = rgb(b);
		return toHex([x[0] + (y[0] - x[0]) * t, x[1] + (y[1] - x[1]) * t, x[2] + (y[2] - x[2]) * t]);
	}
	function readableOn(hex) {
		var c = rgb(hex);
		return ((0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2]) / 255) > 0.62 ? '#09090b' : '#ffffff';
	}
	function intValue(key, min, max) {
		var el = field(key);
		var n = parseInt(el ? el.value : '', 10);
		if (isNaN(n)) { n = parseInt(cfg.defaults[key], 10); }
		return Math.max(min, Math.min(max, n));
	}

	function applyPreview() {
		var v = {};
		COLOR_KEYS.forEach(function (key) {
			var el = field(key);
			v[key] = (el && HEX.test(el.value)) ? el.value.toLowerCase() : cfg.defaults[key];
		});
		var s = preview.style;
		var p = rgb(v.primary);
		s.setProperty('--kl-primary', v.primary);
		s.setProperty('--kl-primary-dark', mix(v.primary, '#000000', 0.15));
		s.setProperty('--kl-primary-soft', mix(v.primary, '#ffffff', 0.92));
		s.setProperty('--kl-primary-foreground', readableOn(v.primary));
		s.setProperty('--kl-ring', 'rgba(' + p[0] + ', ' + p[1] + ', ' + p[2] + ', 0.35)');
		s.setProperty('--kl-foreground', v.text);
		s.setProperty('--kl-muted-fg', v.muted);
		s.setProperty('--kl-bg', v.bg);
		s.setProperty('--kl-card', v.card);
		s.setProperty('--kl-background', v.card);
		s.setProperty('--kl-border', v.border);
		s.setProperty('--kl-input', mix(v.border, '#000000', 0.04));
		['ok', 'warn', 'bad', 'info'].forEach(function (key) {
			s.setProperty('--kl-' + key, v[key]);
			s.setProperty('--kl-' + key + '-soft', mix(v[key], '#ffffff', 0.88));
		});
		s.setProperty('--kl-destructive', v.bad);

		var radius = intValue('radius', 0, 20);
		s.setProperty('--kl-radius', radius + 'px');
		s.setProperty('--kl-radius-lg', (radius + 4) + 'px');
		s.setProperty('--kl-radius-sm', Math.max(0, radius - 2) + 'px');

		var fontEl = field('font');
		var stack = fontEl ? cfg.fonts[fontEl.value] : '';
		if (stack) {
			s.setProperty('--kl-font', stack);
			s.fontFamily = stack;
		} else {
			s.removeProperty('--kl-font');
			s.fontFamily = '';
		}
		s.fontSize = intValue('font_size', 12, 16) + 'px';
		s.color = v.text;
	}

	/* Color picker <-> hex field */
	form.addEventListener('input', function (event) {
		var t = event.target;
		if (t && t.getAttribute) {
			var forId = t.getAttribute('data-kl-color-for');
			if (forId) {
				var hexField = doc.getElementById(forId);
				if (hexField) { hexField.value = t.value; }
			} else if (t.getAttribute('data-kl-color') && HEX.test(t.value)) {
				var swatch = qs('[data-kl-color-for="' + t.id + '"]', form);
				if (swatch) { swatch.value = t.value.toLowerCase(); }
			}
		}
		applyPreview();
	});
	form.addEventListener('change', applyPreview);

	/* Logo picker (WordPress media library) */
	var logoId = qs('[data-kl-logo-id]', form);
	var logoBox = qs('[data-kl-logo-box]', form);
	var pickBtn = qs('[data-kl-logo-pick]', form);
	var removeBtn = qs('[data-kl-logo-remove]', form);
	var previewLogo = qs('[data-kl-preview-logo]', preview);
	var frame = null;

	function fill(box, url, fallback) {
		if (!box) { return; }
		while (box.firstChild) { box.removeChild(box.firstChild); }
		if (url) {
			var img = doc.createElement('img');
			img.src = url;
			img.alt = '';
			box.appendChild(img);
		} else if (fallback === 'mark') {
			var mark = doc.createElement('span');
			mark.className = 'kl-header__logo';
			mark.setAttribute('aria-hidden', 'true');
			mark.appendChild(doc.createTextNode('K'));
			box.appendChild(mark);
		} else {
			var none = doc.createElement('span');
			none.className = 'kl-muted';
			none.appendChild(doc.createTextNode(cfg.i18n.none || ''));
			box.appendChild(none);
		}
	}
	function setLogo(id, url) {
		if (logoId) { logoId.value = id ? String(id) : '0'; }
		fill(logoBox, url, 'none');
		fill(previewLogo, url, 'mark');
		if (removeBtn) { if (id) { removeBtn.removeAttribute('hidden'); } else { removeBtn.setAttribute('hidden', 'hidden'); } }
	}

	if (pickBtn) {
		pickBtn.addEventListener('click', function (event) {
			event.preventDefault();
			if (!window.wp || !window.wp.media) { return; }
			if (!frame) {
				frame = window.wp.media({
					title: cfg.i18n.title || 'Choose store logo',
					button: { text: cfg.i18n.button || 'Use this logo' },
					library: { type: 'image' },
					multiple: false
				});
				frame.on('select', function () {
					var item = frame.state().get('selection').first().toJSON();
					var url = (item.sizes && item.sizes.medium) ? item.sizes.medium.url : item.url;
					setLogo(item.id, url);
				});
			}
			frame.open();
		});
	}
	if (removeBtn) {
		removeBtn.addEventListener('click', function (event) {
			event.preventDefault();
			setLogo(0, '');
		});
	}

	applyPreview();
})();
