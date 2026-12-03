/* HyperDrop setup wizard */
(function(){
	var T = window.hyperdropWizard || {};
	var form = document.getElementById('hdw-form');
	if (!form || !form.querySelector('.hdw-step')) { return; }
	var steps = form.querySelectorAll('.hdw-step');
	var bar = document.querySelectorAll('.hdw-progress li');
	var back = form.querySelector('.hdw-back'), next = form.querySelector('.hdw-next'), launch = form.querySelector('.hdw-launch');
	var err = form.querySelector('.hdw-error');
	var cur = 0;
	function $(s){ return form.querySelector(s); }
	function $$(s){ return Array.prototype.slice.call(form.querySelectorAll(s)); }
	function val(n){ var el = form.querySelector('[name="'+n+'"]:checked') || form.querySelector('[name="'+n+'"]'); return el ? el.value : ''; }
	function fmt(s){ var a = Array.prototype.slice.call(arguments,1), i=0; return s.replace(/%(\d\$)?[sd]/g, function(m,p){ return p ? a[parseInt(p,10)-1] : a[i++]; }).replace('%%','%'); }
	function kind(){ return val('kind'); }
	function isCat(){ return kind() !== 'product'; }

	function applyVisibility(){
		var k = kind(), su = val('signup');
		$$('[data-show]').forEach(function(el){ el.hidden = el.getAttribute('data-show').split(' ').indexOf(k) === -1; });
		var vis = val('visibility');
		$$('[data-vis]').forEach(function(el){ el.hidden = el.getAttribute('data-vis') !== vis; });
		$$('[data-signup-not]').forEach(function(el){ el.hidden = el.getAttribute('data-signup-not').split(' ').indexOf(su) !== -1; });
		$$('[data-signup-only]').forEach(function(el){ el.hidden = el.getAttribute('data-signup-only').split(' ').indexOf(su) === -1; });
		$$('.hdw-multi').forEach(function(el){ el.hidden = !isCat(); });
		$$('.hdw-single').forEach(function(el){ el.hidden = isCat(); });
		// Existing category: pre-tick its current products.
		if (k === 'existing_cat') {
			var cid = $('[name="cat_id"]').value;
			$$('.hdw-product').forEach(function(row){
				var inCat = row.getAttribute('data-cats').split(',').indexOf(cid) !== -1;
				var cb = row.querySelector('.hdw-multi');
				if (inCat) { cb.checked = true; }
			});
		}
		count();
	}
	function count(){
		var n = $$('.hdw-multi:checked').length;
		var c = $('.hdw-count'); if (c) c.textContent = fmt(T.selected, n);
	}
	function show(i){
		cur = i;
		steps.forEach(function(s, j){ s.hidden = j !== i; });
		bar.forEach(function(li, j){ li.className = j < i ? 'is-done' : (j === i ? 'is-current' : ''); });
		back.style.visibility = i === 0 ? 'hidden' : 'visible';
		next.hidden = i === steps.length - 1;
		launch.hidden = i !== steps.length - 1;
		err.textContent = '';
		if (i === steps.length - 1) review();
		window.scrollTo({top:0, behavior:'smooth'});
	}
	function sch(k){ var map={start:'hdw_has_start',release:'hdw_has_release',end:'hdw_has_end'}; return $('#'+map[k]).checked ? $('[name="sch_'+k+'"]').value : ''; }
	function validate(i){
		if (i === 2) {
			var ids = {start:'hdw_has_start',release:'hdw_has_release',end:'hdw_has_end'};
			for (var k in ids) { if ($('#'+ids[k]).checked && !$('[name="sch_'+k+'"]').value) return T.pickDate; }
			var st = sch('start'), rel = sch('release'), en = sch('end');
			if (st && rel && rel <= st) return T.order1;
			if (en && st && en <= st) return T.order2;
			if (en && rel && en <= rel) return T.order3;
		}
		if (i === 3) {
			var bad = $$('.hdw-limit').some(function(row){ return !row.closest('[hidden]') && row.querySelector('.hdw-limit-on').checked && !(parseInt(row.querySelector('input[type=number]').value, 10) >= 1); });
			if (bad) return T.limitNum;
		}
		if (i === 0 && kind() === 'new_cat' && !$('[name="cat_name"]').value.trim()) return T.catName;
		if (i === 1 && isCat() && !$$('.hdw-multi:checked').length) return T.pickProducts;
		if (i === 1 && !isCat() && !$('.hdw-single:checked')) return T.pickProduct;
		if (i === 4) {
			var code = $('[name="shared_code"]'); code.value = normCode(code.value);
			if (code.value.replace(/-/g, '').length < 4) return T.codeBad;
			if ($('[name="vip_on"]').checked) {
				var n = vipEmails().length, uses = parseInt($('[name="shared_uses"]').value, 10) || 0;
				if (!n) return T.emails;
				if (val('vip_mode') === 'shared' && uses > 0 && n > uses) return fmt(T.usesLow, uses, n);
			}
		}
		// Add-ons can validate their own fields.
		var ev = { step: i, error: '', form: form };
		document.dispatchEvent(new CustomEvent('hyperdrop-wizard-validate', { detail: ev }));
		return ev.error;
	}
	function review(){
		var R = T.review, rows = [], k = kind();
		var what = k === 'new_cat' ? R.newCol + $('[name="cat_name"]').value
			: k === 'existing_cat' ? R.cat + $('[name="cat_id"]').selectedOptions[0].text
			: R.prod + ($('.hdw-single:checked') ? $('.hdw-single:checked').closest('.hdw-product').querySelector('strong').textContent : '');
		rows.push([R.what, what]);
		if (isCat()) {
			var names = $$('.hdw-multi:checked').map(function(c){ return c.closest('.hdw-product').querySelector('strong').textContent; });
			rows.push([R.products, names.length + ' — ' + names.slice(0,6).join(', ') + (names.length > 6 ? '…' : '')]);
		}
		var imgSet = $('[name="cat_image_set"]');
		if (isCat() && imgSet && imgSet.value) rows.push([R.image, $('[name="cat_image"]').value ? (imgName || R.imgNew) : R.imgNone]);
		if (isCat()) rows.push([R.visible, val('visibility') === 'preview' ? R.vPreview + ($('[name="hide_price"]').checked ? R.vNoPrice : '') : R.vHidden]);
		rows.push([R.access, R.signup[val('signup')] || val('signup')]);
		var st = sch('start'), rel = sch('release'), en = sch('end');
		rows.push([R.start, st ? st.replace('T',' ') + ($('[name="sch_notify"]').checked ? ' · ' + R.notify : '') : R.now]);
		rows.push([R.release, rel ? rel.replace('T',' ') : R.never]);
		if (en) rows.push([R.end, en.replace('T',' ')]);
		var lims = [];
		$$('[name^="limits["]').forEach(function(el){
			if (el.closest('[data-show][hidden],[data-signup-not][hidden]')) return;
			var key = el.name.slice(7,-1);
			var n = parseInt(el.value,10); if (n > 0) lims.push(n === 1 && R.lim1 && R.lim1[key] ? R.lim1[key] : fmt(R.lim[key], el.value));
		});
		rows.push([R.limits, lims.length ? lims.join(' · ') : R.none]);
		// Add-ons can add review rows: detail.rows.push([label, value]).
		document.dispatchEvent(new CustomEvent('hyperdrop-wizard-review', { detail: { rows: rows, form: form } }));
		var codes = [fmt(R.shared, normCode($('[name="shared_code"]').value), $('[name="shared_uses"]').value > 0 ? $('[name="shared_uses"]').value : '∞')];
		if ($('[name="vip_on"]').checked) codes.push(fmt(val('vip_mode') === 'personal' ? R.mailOwn : R.mailShared, vipEmails().length));
		if (val('signup') !== 'off') codes.push(R.auto);
		rows.push([R.codes, codes.length ? codes.join(' · ') : R.none]);
		var dl = $('.hdw-review'); dl.innerHTML = '';
		rows.forEach(function(r){ var dt=document.createElement('dt'), dd=document.createElement('dd'); dt.textContent=r[0]; dd.textContent=r[1]; dl.appendChild(dt); dl.appendChild(dd); });
	}

	// If an unfinished field sits inside a closed Advanced section, open it so the problem is visible.
	function revealAdvanced(){ if ($('#hdw_has_release').checked || $('#hdw_has_end').checked) { var d = steps[2].querySelector('.hdw-advanced'); if (d) d.open = true; } }
	next.addEventListener('click', function(){ var e = validate(cur); if (e) { if (cur === 2) revealAdvanced(); err.textContent = e; return; } show(cur + 1); });
	back.addEventListener('click', function(){ show(Math.max(0, cur - 1)); });
	form.addEventListener('submit', function(ev){ for (var i=0;i<steps.length;i++){ var e = validate(i); if (e) { ev.preventDefault(); show(i); if (i === 2) revealAdvanced(); err.textContent = e; return; } } ['start','release','end'].forEach(function(k){ if (!sch(k)) { $('[name="sch_'+k+'"]').value = ''; } }); launch.disabled = true; });
	form.addEventListener('keydown', function(ev){ if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') { ev.preventDefault(); if (!next.hidden) next.click(); } });
	form.addEventListener('input', function(){ err.textContent = ''; });
	form.addEventListener('change', function(){ err.textContent = ''; });
	// Existing protected category: load its saved settings into every step so nothing gets wiped.
	function loadSettings(){
		if (kind() !== 'existing_cat') return;
		var opt = $('[name="cat_id"]').selectedOptions[0];
		var s = opt && opt.getAttribute('data-settings');
		try { s = s ? JSON.parse(s) : null; } catch (e) { s = null; }
		if (!s) return;
		function radio(name, v){ var el = form.querySelector('[name="'+name+'"][value="'+v+'"]'); if (el) el.checked = true; }
		radio('visibility', s.visibility); radio('signup', s.signup);
		$('[name="hide_price"]').checked = !!s.hide_price;
		$('[name="message"]').value = s.message || '';
		['start','release','end'].forEach(function(k){
			var id = {start:'hdw_has_start',release:'hdw_has_release',end:'hdw_has_end'}[k];
			$('#'+id).checked = !!s[k];
			$('[data-for="'+id+'"]').hidden = !s[k];
			$('[name="sch_'+k+'"]').value = s[k] || '';
		});
		$('#hdw_launch_now').checked = !s.start;
		$('[name="sch_notify"]').checked = !!s.notify;
		$('[name="testing"]').checked = !!s.testing;
		Object.keys(s.limits || {}).forEach(function(k){ var el = $('[name="limits['+k+']"]'); if (el) el.value = s.limits[k] ? s.limits[k] : ''; });
		syncLimitsFromValues();
		// Show Advanced when this drop already uses something in it, so nothing is hidden from view.
		var L = s.limits || {}, adv = $$('.hdw-advanced');
		if (adv[0] && (s.visibility === 'preview' || s.message || s.release || s.end)) adv[0].open = true;
		if (adv[1] && (parseInt(L.max_items, 10) > 0 || (L.activations !== undefined && parseInt(L.activations, 10) !== 2) || (L.code_uses !== undefined && parseInt(L.code_uses, 10) !== 1))) adv[1].open = true;
		document.dispatchEvent(new CustomEvent('hyperdrop-wizard-load', { detail: { settings: s, form: form } }));
	}
	$$('[name="kind"],[name="cat_id"]').forEach(function(el){ el.addEventListener('change', loadSettings); });
	$$('[name="kind"],[name="signup"],[name="cat_id"],[name="visibility"]').forEach(function(el){ el.addEventListener('change', applyVisibility); });
	$$('.hdw-multi').forEach(function(el){ el.addEventListener('change', count); });
	// A label targets its first input (the checkbox). In single-product mode, pick the radio instead.
	$$('.hdw-product').forEach(function(row){ row.addEventListener('click', function(ev){ if (isCat()) return; ev.preventDefault(); row.querySelector('.hdw-single').checked = true; }); });
	['hdw_has_release','hdw_has_end'].forEach(function(id){ $('#'+id).addEventListener('change', function(){ $('[data-for="'+id+'"]').hidden = !this.checked; }); });
	// "When does it launch?": Right away / At a set time.
	function syncLaunch(){ $('[data-for="hdw_has_start"]').hidden = !$('#hdw_has_start').checked; }
	$$('[name="launch"]').forEach(function(el){ el.addEventListener('change', syncLaunch); });
	$$('.hdw-toggle input').forEach(function(cb){ cb.addEventListener('change', function(){ var f = cb.closest('.hdw-box').querySelector('.hdw-sub-fields'); if (f) f.hidden = !cb.checked; }); });
	$('.hdw-search').addEventListener('input', function(){ var q = this.value.toLowerCase(); $$('.hdw-product').forEach(function(r){ r.hidden = q && r.getAttribute('data-name').indexOf(q) === -1; }); });
	$$('[data-step]').forEach(function(li){ if (li.tagName === 'LI') li.addEventListener('click', function(){ var t = parseInt(li.getAttribute('data-step'),10); if (t < cur) show(t); }); });

	// ---- Codes step: one shared code (required), optionally emailed ----
	function normCode(v){ return String(v || '').toUpperCase().replace(/[^A-Z0-9\-]/g, ''); }
	function vipEmails(){ var v = $('[name="vip_emails"]'); return v ? v.value.split(/[\s,;]+/).filter(function(e){ return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(e); }) : []; }
	var codeIn = $('[name="shared_code"]');
	if (codeIn) codeIn.addEventListener('blur', function(){ codeIn.value = normCode(codeIn.value); });
	var gen = $('.hdw-gen-code');
	if (gen) gen.addEventListener('click', function(){
		var chars = T.alphabet || 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', rnd = new Uint32Array(8), parts = ['', ''];
		(window.crypto || window.msCrypto).getRandomValues(rnd);
		for (var i = 0; i < 8; i++) parts[i < 4 ? 0 : 1] += chars[rnd[i] % chars.length];
		var cur = normCode(codeIn.value), prefix = cur.indexOf('-') > 0 ? cur.split('-')[0] : 'DROP';
		codeIn.value = prefix + '-' + parts.join('-'); err.textContent = '';
	});
	var vip = $('[name="vip_emails"]'), vipCount = $('.hdw-vip-count');
	function countVip(){ var n = vipEmails().length; vipCount.textContent = n ? (n === 1 ? T.vipOne : fmt(T.vipCount, n)) : ''; }
	if (vip && vipCount) { vip.addEventListener('input', countVip); }

	// ---- Limits: on/off switch + stepper per limit. Off = empty = no limit. ----
	function limitRow(row, fill){
		var on = row.querySelector('.hdw-limit-on').checked, input = row.querySelector('input[type=number]');
		if (fill) { input.value = on ? (input.value && parseInt(input.value, 10) > 0 ? input.value : row.querySelector('.hdw-limit-on').getAttribute('data-suggest')) : ''; }
		row.classList.toggle('is-on', on);
		row.querySelector('.hdw-stepper').hidden = !on;
		row.querySelector('.hdw-nolimit').hidden = on;
	}
	function syncLimitsFromValues(){
		$$('.hdw-limit').forEach(function(row){ row.querySelector('.hdw-limit-on').checked = parseInt(row.querySelector('input[type=number]').value, 10) > 0; limitRow(row, false); });
	}
	$$('.hdw-limit').forEach(function(row){
		var cb = row.querySelector('.hdw-limit-on'), input = row.querySelector('input[type=number]');
		cb.addEventListener('change', function(){ limitRow(row, true); if (cb.checked) input.focus(); });
		row.querySelectorAll('.hdw-step-btn').forEach(function(btn){
			btn.addEventListener('click', function(){ input.value = Math.max(1, (parseInt(input.value, 10) || 0) + parseInt(btn.getAttribute('data-d'), 10)); err.textContent = ''; });
		});
	});
	var preset = $('.hdw-limits-preset');
	if (preset) preset.addEventListener('click', function(){
		[['max_qty', 1], ['max_orders', 1]].forEach(function(p){
			var input = $('[name="limits[' + p[0] + ']"]'), row = input.closest('.hdw-limit');
			row.querySelector('.hdw-limit-on').checked = true; input.value = p[1]; limitRow(row, false);
		});
		$('.hdw-preset-note').hidden = false;
	});

	// ---- Category image (Media Library) ----
	var imgBox = $('.hdw-image'), imgName = '', frame = null;
	function setImage(id, url, touched){
		if (!imgBox) return;
		var img = imgBox.querySelector('img'), pick = imgBox.querySelector('.hdw-image-pick');
		$('[name="cat_image"]').value = id || '';
		if (touched) $('[name="cat_image_set"]').value = '1';
		img.hidden = !url; if (url) img.src = url; else img.removeAttribute('src');
		imgBox.querySelector('.dashicons').hidden = !!url;
		imgBox.querySelector('.hdw-image-remove').hidden = !id;
		pick.textContent = id ? pick.getAttribute('data-change') : pick.getAttribute('data-choose');
	}
	// Show the selected category's current image (and forget unsaved picks) when the target changes.
	function loadImage(){
		if (!imgBox) return;
		$('[name="cat_image_set"]').value = ''; imgName = '';
		if (kind() === 'existing_cat') {
			var opt = $('[name="cat_id"]').selectedOptions[0];
			setImage(opt ? opt.getAttribute('data-image') : '', opt ? opt.getAttribute('data-image-url') : '', false);
		} else {
			setImage('', '', false);
		}
	}
	if (imgBox) {
		imgBox.querySelector('.hdw-image-pick').addEventListener('click', function(){
			if (!window.wp || !wp.media) { err.textContent = T.noMedia; return; }
			if (!frame) {
				frame = wp.media({ title: T.mediaTitle, button: { text: T.mediaButton }, library: { type: 'image' }, multiple: false });
				frame.on('select', function(){
					var a = frame.state().get('selection').first().toJSON();
					var url = (a.sizes && (a.sizes.thumbnail || a.sizes.medium) || a).url;
					imgName = a.filename || a.title || '';
					setImage(a.id, url, true);
				});
			}
			frame.open();
		});
		imgBox.querySelector('.hdw-image-remove').addEventListener('click', function(){ imgName = ''; setImage('', '', true); });
		$$('[name="kind"],[name="cat_id"]').forEach(function(el){ el.addEventListener('change', loadImage); });
		imgBox.querySelector('.hdw-image-preview').addEventListener('click', function(){ imgBox.querySelector('.hdw-image-pick').click(); });
	}

	applyVisibility(); loadImage(); show(0);
})();
