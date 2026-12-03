/**
 * The export progress dialog, shared by the Export screen and the Reset Hub's "Create Backup"
 * buttons: starts an export job, drives it with the pump, shows a live status ticker and offers
 * the download. One export at a time per page.
 *
 *   OM.exporter.start(options)   begin a new export (options as the Export screen collects them)
 *   OM.exporter.resume(jobId)    pick up an export the server already holds
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var cfg = OM.api.config;
	var t = cfg.i18n;
	var ui = OM.ui;

	var running = false;
	var lastOptions = {};

	/* ---------- ticker text ---------- */

	function ticker(job) {
		var x = job.detail || {};

		switch (job.stage) {
			case 'init':
				return t.exportStarting;
			case 'database':
				return t.tickDatabase;
			case 'inventory':
				return t.tickScan;
			case 'archive':
				return x.total_files ? t.tickFiles.replace('{done}', ui.num(x.files)).replace('{total}', ui.num(x.total_files)) : t.tickFilesNoTotal;
			case 'finalize':
				return t.tickPackage;
			default:
				return job.label || t.exportStarting;
		}
	}

	function describe(job) {
		var x = job.detail || {};

		if ('database' === job.stage && x.table) {
			return t.table + ' ' + x.table + ' · ' + ui.num(x.tables_done) + '/' + ui.num(x.tables_total) + ' ' + t.tables + ' · ' + ui.num(x.rows) + ' ' + t.rows;
		}
		if ('inventory' === job.stage && undefined !== x.files) {
			return ui.num(x.files) + ' ' + t.files + ' · ' + ui.bytes(x.bytes);
		}
		if ('archive' === job.stage && x.total_files) {
			return ui.bytes(x.bytes) + ' / ' + ui.bytes(x.total_bytes);
		}

		return '';
	}

	/* ---------- the progress modal ---------- */

	function open() {
		var block = ui.progressBlock();
		var view = ui.progress(block);
		var errorBox = ui.el('p', { className: 'om-run__error', role: 'alert', hidden: '' });
		var state = { jobId: null, pump: null };

		view.label(t.exportStarting);

		var modal = ui.modal({
			title: t.exportTitle,
			dismissible: false,
			className: 'om-modal--progress',
			body: ui.el('div', null, block, errorBox)
		});

		function render(job) {
			view.set(job.progress);
			view.label(ticker(job));
			view.detail(describe(job));
		}

		function finishRun() {
			running = false;
			ui.guardUnload(false);
		}

		function cancelAction() {
			return {
				label: t.cancel,
				onClick: async function (m, e) {
					e.target.disabled = true;
					e.target.textContent = t.cancelling;
					if (state.pump) {
						state.pump.stop();
					}
					try {
						if (state.jobId) {
							await OM.api.call('job/cancel', { params: { job_id: state.jobId } });
						}
					} catch (err) {
						/* Already finished; the dialog closes either way. */
					}
					finishRun();
					m.close();
				}
			};
		}

		function fail(error) {
			finishRun();
			var message = error.message || t.exportFailed;
			var resumable = error.retry && state.jobId;

			if (resumable) {
				message = t.connectionProblem + ': ' + t.connectionHelp;
			} else if ('om_bad_nonce' === error.code || 'rest_cookie_invalid_nonce' === error.code) {
				message = t.sessionExpired;
			}

			modal.setIcon('error', 'error');
			modal.setTitle(t.exportFailed);
			modal.setBody(ui.el('p', { className: 'om-run__error', role: 'alert' }, message));
			modal.setActions([
				{
					label: resumable ? t.resume : t.tryAgain,
					primary: true,
					onClick: function (m) {
						m.close();
						if (resumable) {
							attach(state.jobId);
						} else {
							start(lastOptions);
						}
					}
				},
				{
					label: t.close,
					onClick: function (m) {
						m.close();
					}
				}
			]);
			ui.announce(message);
		}

		function done(job) {
			finishRun();
			var result = job.result || {};
			var label = t.downloadButton.replace('{file}', (result.site_slug || 'site') + '.' + (result.ext || cfg.archiveExt)).replace('{size}', result.size_human || '');

			modal.setIcon('success', 'success');
			modal.setTitle(t.exportReady);
			modal.setBody(ui.el('p', null, t.exportReadyHelp));
			modal.setActions([
				{
					label: label,
					href: cfg.downloadUrl.replace('__FILE__', encodeURIComponent(result.file)),
					download: true,
					primary: true,
					pulse: true,
					className: 'om-green',
					onClick: function (m, e) {
						// The authenticated download URL above; PHP checks login, capability and nonce.
						e.preventDefault();
						OM.downloadBackup(result.file, e.currentTarget.href);
					}
				},
				{
					label: t.close,
					onClick: function (m) {
						m.close();
					}
				}
			]);
			ui.announce(t.exportReady);
		}

		async function attach(jobId) {
			state.jobId = jobId;
			running = true;
			ui.guardUnload(true);
			modal.setActions([cancelAction()]);

			state.pump = new OM.Pump({
				route: 'export/tick',
				jobId: jobId,
				liveBlock: block, // live step, heartbeat and log under the bar
				mainBar: true,
				onUpdate: render,
				onRetry: function (n) {
					view.detail(t.connectionProblem + ' (' + n + ')...');
				}
			});

			try {
				var finished = await state.pump.run();
				if (!finished) {
					return;
				}
				if ('complete' === finished.status) {
					done(finished);
				} else if ('failed' === finished.status) {
					fail(new OM.api.ApiError(finished.error.code, finished.error.message, 200, false));
				} else {
					finishRun();
					modal.close();
				}
			} catch (e) {
				fail(e);
			}
		}

		return {
			attach: attach,
			begin: async function (options) {
				running = true;
				ui.guardUnload(true);
				modal.setActions([]);
				try {
					var reply = await OM.api.call('export/start', { params: { options: JSON.stringify(options) } });
					render(reply.job);
					attach(reply.job.id);
				} catch (e) {
					fail(e);
				}
			}
		};
	}

	function start(options) {
		if (!running) {
			lastOptions = options || {};
			open().begin(lastOptions);
		}
	}

	function resume(jobId) {
		if (!running) {
			running = true;
			open().attach(jobId);
		}
	}

	OM.exporter = { start: start, resume: resume, isRunning: function () { return running; } };
})(window, document);
