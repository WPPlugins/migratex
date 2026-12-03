/**
 * Import screen: a drag-and-drop zone and an "Import From > File" menu. Choosing a
 * file shows the overwrite warning; Proceed hands off to the shared restore flow.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var cfg = OM.api.config;
	var t = cfg.i18n;
	var ui = OM.ui;

	var root = d.querySelector('[data-om-page="import"]');
	if (!root) {
		return;
	}

	var drop = root.querySelector('[data-om-drop]');
	var input = root.querySelector('[data-om-file]');
	var dropError = root.querySelector('[data-om-drop-error]');

	function showDropError(message) {
		dropError.hidden = !message;
		dropError.textContent = message || '';
		if (message) {
			ui.announce(message);
		}
	}

	function choose(file) {
		showDropError('');
		if (!file) {
			return;
		}

		var suffix = '.' + cfg.archiveExt;
		if (file.name.toLowerCase().slice(-suffix.length) !== suffix || file.size < 1) {
			showDropError(t.wrongType);
			return;
		}

		OM.restore.confirm(file.name + ' · ' + ui.bytes(file.size), function (rules) {
			OM.restore.start({ file: file, rules: rules });
		});
	}

	/* ---------- Import From > File ---------- */

	ui.dropdown(drop.querySelector('[data-om-dropdown]'), function (target) {
		if ('file' === target) {
			input.click();
		}
	});
	input.addEventListener('change', function () {
		if (input.files && input.files[0]) {
			choose(input.files[0]);
		}
		input.value = '';
	});

	// Clicking the empty area of the zone also opens the file dialog.
	drop.addEventListener('click', function (e) {
		if (!drop.classList.contains('is-disabled') && !e.target.closest('[data-om-dropdown]')) {
			input.click();
		}
	});
	drop.addEventListener('keydown', function (e) {
		if (('Enter' === e.key || ' ' === e.key) && e.target === drop) {
			e.preventDefault();
			input.click();
		}
	});

	/* ---------- drag and drop ---------- */

	function hasFiles(e) {
		return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1;
	}

	['dragenter', 'dragover'].forEach(function (type) {
		drop.addEventListener(type, function (e) {
			if (hasFiles(e)) {
				e.preventDefault();
				drop.classList.add('is-over');
			}
		});
	});
	drop.addEventListener('dragleave', function (e) {
		if (!drop.contains(e.relatedTarget)) {
			drop.classList.remove('is-over');
		}
	});
	drop.addEventListener('drop', function (e) {
		if (!hasFiles(e)) {
			return;
		}
		e.preventDefault();
		drop.classList.remove('is-over');
		if (drop.classList.contains('is-disabled')) {
			return;
		}
		if (e.dataTransfer.files.length > 1) {
			showDropError(t.wrongType);
			return;
		}
		choose(e.dataTransfer.files[0]);
	});

	// A file dropped just outside the zone must not make the browser navigate to it.
	['dragover', 'drop'].forEach(function (type) {
		w.addEventListener(type, function (e) {
			if (hasFiles(e) && !drop.contains(e.target)) {
				e.preventDefault();
			}
		});
	});

	/* ---------- an import already running on the server ---------- */

	OM.restore.offerResume(root, cfg.activeJob);
})(window, document);
