/* HyperDrop admin helpers */
(function () {
	// Confirm dialogs for destructive buttons/forms.
	document.addEventListener('submit', function (e) {
		var msg = e.target.getAttribute && e.target.getAttribute('data-hyperdrop-confirm');
		if (msg && !window.confirm(msg)) { e.preventDefault(); }
	}, true);
	document.addEventListener('click', function (e) {
		var el = e.target.closest ? e.target.closest('button[data-hyperdrop-confirm]') : null;
		if (el && !window.confirm(el.getAttribute('data-hyperdrop-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); }
		var copy = e.target.closest ? e.target.closest('[data-hyperdrop-copy]') : null;
		if (copy) {
			var src = document.querySelector(copy.getAttribute('data-hyperdrop-copy'));
			if (src && navigator.clipboard) { navigator.clipboard.writeText(src.textContent); }
			copy.textContent = copy.getAttribute('data-hyperdrop-copied') || copy.textContent;
		}
	}, true);
})();
(function(){
	document.querySelectorAll('.hdp-card').forEach(function(card){
		var s = card.querySelector('.hdp-search'), all = card.querySelector('.hdp-all');
		if (s) s.addEventListener('input', function(){ var q=this.value.toLowerCase(); card.querySelectorAll('.hdp-row').forEach(function(r){ r.hidden = q && r.getAttribute('data-name').indexOf(q) === -1; }); });
		if (all) all.addEventListener('change', function(){ var on=this.checked; card.querySelectorAll('.hdp-row:not([hidden]) input[name="ids[]"]').forEach(function(c){ c.checked=on; }); });
	});
})();
