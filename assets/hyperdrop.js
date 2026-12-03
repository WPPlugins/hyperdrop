/* HyperDrop storefront: one-tap unlock links, and countdowns. */

// Emailed unlock links end in #hyperdrop-code=CODE. Put the code into this page's
// unlock form and submit it, so the server only ever gets it through the normal
// nonce-checked form (never from the URL).
(function () {
	var m = /(?:^|[#&])hyperdrop-code=([^&]+)/.exec(window.location.hash || '');
	if (!m) return;
	var code = '';
	try { code = decodeURIComponent(m[1]); } catch (e) { return; }
	code = code.replace(/[^A-Za-z0-9\-]/g, '').slice(0, 40);
	// Remove the code from the address bar either way.
	if (window.history && history.replaceState) {
		history.replaceState(null, '', window.location.pathname + window.location.search);
	}
	if (!code) return;
	function go() {
		var input = document.querySelector('form.hyperdrop-form input[name="hyperdrop_code"]');
		if (!input || !input.form) return;
		input.value = code;
		if (input.form.requestSubmit) { input.form.requestSubmit(); } else { input.form.submit(); }
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', go); } else { go(); }
})();

(function () {
	var els = document.querySelectorAll('[data-hyperdrop-release]');
	if (!els.length) return;

	function pad(n) { return n < 10 ? '0' + n : '' + n; }
	function fmt(diff) {
		var s = Math.floor(diff / 1000);
		var d = Math.floor(s / 86400); s -= d * 86400;
		var h = Math.floor(s / 3600); s -= h * 3600;
		var m = Math.floor(s / 60); s -= m * 60;
		return (d ? d + 'd ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
	}

	var reloading = false;
	var items = Array.prototype.map.call(els, function (el) {
		return { el: el, target: parseInt(el.getAttribute('data-hyperdrop-release'), 10) * 1000, label: el.textContent.trim() };
	});

	function tick() {
		var now = Date.now();
		items.forEach(function (it) {
			var diff = it.target - now;
			if (diff <= 0) {
				it.el.textContent = it.label;
				// A phase changed (opened / ended) — reload so the page shows the new state.
				if (!reloading) { reloading = true; setTimeout(function () { window.location.reload(); }, 1500); }
				return;
			}
			it.el.innerHTML = '';
			if (it.label) { it.el.appendChild(document.createTextNode(it.label + ' ')); }
			var strong = document.createElement('strong');
			strong.textContent = fmt(diff);
			it.el.appendChild(strong);
		});
	}
	tick();
	setInterval(tick, 1000);
})();
