/**
 * "Advanced Database Find & Replace (Optional)": a collapsed panel of find / replace rows that the restore
 * dialog shows before it starts.
 *
 *   var panel = OM.findReplace.mount();       // a <details> element to put in a dialog
 *   var result = panel.collect();             // { rules: [{find, replace}, ...], error: string|null }
 *
 * Rules are plain text, matched exactly (upper and lower case apart), never patterns. Each side is trimmed of
 * leading and trailing spaces unless the row's "Exact" box is ticked, since a pasted address so often carries
 * a stray space. The same checks the server makes (empty or too-short "find", same on both sides, duplicates,
 * the limits) are made here first so a mistake is shown next to the row instead of after Proceed. The server
 * checks again regardless: this is a convenience, not the guard.
 */
(function (w, d) {
	'use strict';

	var OM = (w.OM = w.OM || {});
	var ui = OM.ui;
	var t = OM.api.config.i18n;

	var MAX_RULES = 20;
	var MAX_LENGTH = 1000;
	var MIN_FIND = 3;

	/** Why one rule cannot be used, or '' if it can. Mirrors ReplacementRules::problem(). */
	function problem(find, replace) {
		if ('' === find) {
			return t.frFindEmpty;
		}
		if ('' === find.trim()) {
			return t.frFindSpaces;
		}
		if (find.length < MIN_FIND) {
			return t.frFindShort.replace('{n}', String(MIN_FIND));
		}
		if (find.length > MAX_LENGTH || replace.length > MAX_LENGTH) {
			return t.frTooLong.replace('{n}', String(MAX_LENGTH));
		}
		if (find === replace) {
			return t.frSame;
		}
		return '';
	}

	function mount() {
		var rows = ui.el('div', { className: 'om-fr__rows' });
		var error = ui.el('p', { className: 'om-fr__error', role: 'alert', hidden: '' });
		var add = ui.el('button', { type: 'button', className: 'om-btn om-btn--outline om-btn--small om-fr__add' }, '+ ' + t.frAddRow);
		var panel = ui.el(
			'details',
			{ className: 'om-fr' },
			ui.el('summary', null, t.frTitle),
			ui.el('p', { className: 'om-fr__help' }, t.frHelp),
			rows,
			error,
			add
		);

		/** One row: find, replace with, "exact", and remove. */
		function addRow() {
			if (rows.childNodes.length >= MAX_RULES) {
				return;
			}

			var find = ui.el('input', { type: 'text', className: 'om-fr__find', maxlength: String(MAX_LENGTH), autocomplete: 'off', spellcheck: 'false', placeholder: t.frFind, 'aria-label': t.frFind });
			var replace = ui.el('input', { type: 'text', className: 'om-fr__replace', maxlength: String(MAX_LENGTH), autocomplete: 'off', spellcheck: 'false', placeholder: t.frReplace, 'aria-label': t.frReplace });
			// The plugin's own checkbox: the real input with an SVG tick beside it, so it matches the Export options.
			var exact = ui.el('input', { type: 'checkbox', className: 'om-fr__exact' });
			var box = ui.el('span', { className: 'om-checkbox' }, exact, ui.el('span', { className: 'om-checkbox__tick', 'aria-hidden': 'true', html: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>' }));
			var remove = ui.el('button', { type: 'button', className: 'om-fr__remove', 'aria-label': t.frRemove, title: t.frRemove }, '×');
			var row = ui.el('div', { className: 'om-fr__row' }, find, replace, ui.el('label', { className: 'om-fr__exactlabel', title: t.frExactHelp }, box, ui.el('span', null, t.frExact)), remove);

			remove.addEventListener('click', function () {
				rows.removeChild(row);
				add.disabled = rows.childNodes.length >= MAX_RULES;
				showError('');
			});
			rows.appendChild(row);
			add.disabled = rows.childNodes.length >= MAX_RULES;
			return row;
		}

		function showError(message) {
			error.hidden = !message;
			error.textContent = message || '';
		}

		add.addEventListener('click', function () {
			var row = addRow();
			if (row) {
				row.querySelector('.om-fr__find').focus();
			}
		});

		addRow();

		return {
			root: panel,

			/**
			 * Reads the rows. A completely empty row is ignored; a half-filled or invalid one is an error, shown
			 * under the rows and marked on the row, and no rules are returned.
			 */
			collect: function () {
				var rules = [];
				var seen = {};
				var first = '';

				Array.prototype.forEach.call(rows.childNodes, function (row, i) {
					var f = row.querySelector('.om-fr__find');
					var r = row.querySelector('.om-fr__replace');
					var exact = row.querySelector('.om-fr__exact').checked;
					var find = exact ? f.value : f.value.trim();
					var replace = exact ? r.value : r.value.trim();

					f.removeAttribute('aria-invalid');
					if ('' === f.value && '' === r.value) {
						return;
					}

					var why = problem(find, replace);
					if (!why && seen[find]) {
						why = t.frDuplicate;
					}
					if (why) {
						f.setAttribute('aria-invalid', 'true');
						first = first || t.frRule.replace('{n}', String(i + 1)) + ' ' + why;
						return;
					}

					seen[find] = true;
					rules.push({ find: find, replace: replace });
				});

				showError(first);
				if (first) {
					panel.open = true;
					return { rules: [], error: first };
				}
				return { rules: rules, error: null };
			}
		};
	}

	OM.findReplace = { mount: mount, problem: problem };
})(window, document);
