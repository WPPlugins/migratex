/**
 * Export screen: collect the options (including the find/replace rows), start a job, show a progress modal with a live
 * status ticker, then offer the download.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var cfg = OM.api.config;
	var t = cfg.i18n;
	var ui = OM.ui;

	var root = d.querySelector('[data-om-page="export"]');
	if (!root) {
		return;
	}

	/* ---------- Find / Replace rows ---------- */

	var rowsBox = root.querySelector('[data-om-rows]');
	var rowTemplate = root.querySelector('[data-om-row-template]');
	var addButton = root.querySelector('[data-om-add-row]');
	var MAX_ROWS = 20;

	// Every row is its own <details>, so rows open and close independently and the keyboard works natively.
	function addRow() {
		if (rowsBox.children.length >= MAX_ROWS) {
			return null;
		}
		var row = rowTemplate.content.firstElementChild.cloneNode(true);
		row.open = true;
		rowsBox.appendChild(row);
		syncRows();
		return row;
	}

	// The first row is always present so the fields are discoverable; it can be cleared but not removed.
	function syncRows() {
		var rows = rowsBox.children;
		for (var i = 0; i < rows.length; i++) {
			rows[i].querySelector('[data-om-remove-row]').hidden = 1 === rows.length;
		}
		addButton.disabled = rows.length >= MAX_ROWS;
	}

	addButton.addEventListener('click', function () {
		var row = addRow();
		if (row) {
			row.querySelector('input').focus();
		}
	});
	rowsBox.addEventListener('click', function (e) {
		var button = e.target.closest('[data-om-remove-row]');
		if (button && rowsBox.children.length > 1) {
			var row = button.closest('[data-om-row]');
			var next = row.nextElementSibling || row.previousElementSibling;
			row.remove();
			syncRows();
			next.querySelector('summary').focus(); // keep the keyboard where it was
		}
	});
	addRow();

	// The header chips echo what is typed, so a collapsed row still says what it does. An empty field
	// (or only spaces) shows the placeholder again.
	rowsBox.addEventListener('input', function (e) {
		var kind = e.target.hasAttribute('data-om-find-input') ? 'find' : e.target.hasAttribute('data-om-replace-input') ? 'replace' : null;
		if (!kind) {
			return;
		}
		var chip = e.target.closest('[data-om-row]').querySelector('[data-om-chip="' + kind + '"]');
		var typed = e.target.value.trim() ? e.target.value : '';
		chip.textContent = typed || chip.getAttribute('data-om-default');
		chip.classList.toggle('is-typed', '' !== typed);
		if (typed) {
			chip.title = typed; // a long value is cut short in the header; this shows all of it
		} else {
			chip.removeAttribute('title');
		}
	});

	function collectOptions() {
		var options = { find_replace: [] };

		Array.prototype.forEach.call(root.querySelectorAll('[data-om-option]'), function (box) {
			options[box.getAttribute('data-om-option')] = box.checked;
		});

		Array.prototype.forEach.call(rowsBox.children, function (row) {
			var find = row.querySelector('[data-om-find-input]').value;
			if ('' !== find) {
				options.find_replace.push({ find: find, replace: row.querySelector('[data-om-replace-input]').value });
			}
		});

		return options;
	}

	/* ---------- menu ---------- */

	ui.dropdown(root.querySelector('[data-om-dropdown]'), function (target) {
		if ('file' === target) {
			start();
		}
	});

	/* ---------- start ---------- */

	function start() {
		OM.exporter.start(collectOptions());
	}

	// Re-attach after a reload or from a second tab.
	if (cfg.activeJob && 'export' === cfg.activeJob.type) {
		OM.exporter.resume(cfg.activeJob.id);
	}
})(window, document);
