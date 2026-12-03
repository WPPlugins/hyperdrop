/* HyperDrop: card design screen (live preview) */
(function ($) {
	var form = $('#hyperdrop-design-form');
	var stage = $('#hyperdrop-design-stage');
	if (!form.length) { return; }

	function val(name) {
		var f = form.find('[name="design[' + name + ']"]');
		if (f.is(':radio')) { return f.filter(':checked').val(); }
		if (f.is(':checkbox')) { return f.is(':checked') ? 'yes' : 'no'; }
		return f.val();
	}

	function preview() {
		var style = val('style'), accent = val('accent');
		var wrap = stage.find('.hyperdrop-gate'), box = stage.find('.hyperdrop-box');
		var vars = {
			'--hd-radius': val('radius') + 'px',
			'--hd-width': val('width') + 'px',
			'--hd-accent': accent || '',
			'--hd-accent-text': val('accent_text') || '#ffffff'
		};
		wrap.attr('class', 'hyperdrop-gate');
		box.attr('class', 'hyperdrop-box hyperdrop-box-term hd-skin-' + style)
			.toggleClass('hd-accent', !!accent)
			.toggleClass('hd-no-icon', val('icon') !== 'yes');
		// Add-ons can change the preview: detail.vars, detail.wrap, detail.box, detail.val().
		var detail = { vars: vars, wrap: wrap, box: box, val: val, form: form };
		document.dispatchEvent(new CustomEvent('hyperdrop-design-preview', { detail: detail }));
		$.each(detail.vars, function (k, v) {
			if (v === '' || v === null) { wrap[0].style.removeProperty(k); box[0].style.removeProperty(k); return; }
			wrap[0].style.setProperty(k, v);
			box[0].style.setProperty(k, v);
		});
		form.find('output[data-for]').each(function () {
			$(this).text($('#' + $(this).data('for')).val() + ($(this).data('unit') || ''));
		});
	}

	window.hyperdropDesignPreview = preview;
	form.find('.hyperdrop-color').wpColorPicker({ change: function () { setTimeout(preview, 0); }, clear: function () { setTimeout(preview, 0); } });
	form.on('input change', 'input, select', preview);
	preview();
})(jQuery);
