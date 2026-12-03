/**
 * Backups screen: restore a backup straight from the server, or delete it.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var t = OM.api.config.i18n;
	var ui = OM.ui;

	var root = d.querySelector('[data-om-page="backups"]');
	if (!root) {
		return;
	}

	OM.restore.offerResume(root, OM.api.config.activeJob);

	var table = root.querySelector('[data-om-table]');
	var empty = root.querySelector('[data-om-empty]');

	function errorModal(message) {
		ui.modal({
			title: t.restoreFailed,
			icon: 'error',
			tone: 'error',
			body: ui.el('p', null, message),
			actions: [
				{
					label: t.close,
					onClick: function (m) {
						m.close();
					}
				}
			]
		});
	}

	function confirmDelete(file, button) {
		ui.modal({
			title: t.confirmDelete,
			icon: 'warn',
			tone: 'warn',
			body: ui.el('p', { className: 'om-file' }, file),
			actions: [
				{
					label: t.delete,
					primary: true,
					onClick: async function (m) {
						m.close();
						button.disabled = true;
						button.textContent = t.deleting;

						try {
							await OM.api.call('backups/delete', { params: { file: file } });
						} catch (err) {
							button.disabled = false;
							button.textContent = t.delete;
							errorModal(err.message);
							return;
						}

						var row = button.closest('tr');
						if (row) {
							row.remove();
						}
						if (!table.querySelector('tbody tr')) {
							table.hidden = true;
							empty.hidden = false;
						}
						ui.announce(file);
					}
				},
				{
					label: t.cancel,
					onClick: function (m) {
						m.close();
					}
				}
			]
		});
	}

	root.addEventListener('click', function (e) {
		var del = e.target.closest('[data-om-delete]');
		if (del) {
			confirmDelete(del.getAttribute('data-om-delete'), del);
			return;
		}

		var dl = e.target.closest('[data-om-download]');
		if (dl) {
			e.preventDefault();
			var dlLabel = dl.querySelector('span');
			var dlText = dlLabel ? dlLabel.textContent : '';
			if (dlLabel) {
				dlLabel.textContent = t.downloadPreparing;
			}
			OM.downloadBackup(dl.getAttribute('data-om-download'), dl.href).then(function () {
				if (dlLabel) {
					dlLabel.textContent = dlText;
				}
			});
			return;
		}

		var restore = e.target.closest('[data-om-restore]');
		if (restore) {
			var file = restore.getAttribute('data-om-restore');
			// Same warning and same restore engine as an uploaded import; only the upload is skipped.
			OM.restore.confirm(file, function (rules) {
				OM.restore.start({ backup: file, rules: rules });
			});
		}
	});
})(window, document);
