/*
 * Acceptance Letter plugin - small helpers for the settings page.
 * Uses event delegation on the document because OJS's Vue layer re-renders the page DOM after load.
 */
(function () {
	var lastField = null;

	document.addEventListener('focusin', function (e) {
		var t = e.target;
		if (t && (t.tagName === 'TEXTAREA' || (t.tagName === 'INPUT' && t.type === 'text')) && t.closest && t.closest('.al')) {
			lastField = t;
		}
	});

	document.addEventListener('click', function (e) {
		var chip = e.target.closest ? e.target.closest('[data-al-insert]') : null;
		if (!chip) { return; }
		e.preventDefault();
		var tag = chip.getAttribute('data-al-insert');
		var field = lastField && document.body.contains(lastField) ? lastField : null;
		if (!field) {
			var hint = document.querySelector('.al-tags-hint');
			if (hint) { hint.style.color = '#cf222e'; }
			return;
		}
		var start = field.selectionStart, end = field.selectionEnd;
		if (typeof start !== 'number') { start = end = field.value.length; }
		field.value = field.value.slice(0, start) + tag + field.value.slice(end);
		var pos = start + tag.length;
		field.focus();
		try { field.setSelectionRange(pos, pos); } catch (err) { /* not supported on this input */ }
		field.dispatchEvent(new Event('input', { bubbles: true }));
	});
})();
