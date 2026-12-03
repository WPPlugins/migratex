/**
 * Reset Hub: five destructive tools, each behind a dialog that makes the person type RESET,
 * and a "Create Backup" button on each that runs the normal export.
 *
 * The dialog is a convenience. The server refuses to start a reset without the same word in the
 * request, so nothing here is what stands between a click and a deletion.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var cfg = OM.api.config;
	var t = cfg.i18n;
	var ui = OM.ui;

	var root = d.querySelector('[data-om-page="reset"]');
	if (!root) {
		return;
	}

	var WORD = 'RESET';
	var running = false;
	var serial = 0;

	function text(key, scope) {
		return t['reset' + scope.charAt(0).toUpperCase() + scope.slice(1) + key] || '';
	}

	/* ---------- Create Backup: the existing export, in its own dialog ---------- */

	Array.prototype.forEach.call(root.querySelectorAll('[data-om-backup]'), function (button) {
		button.addEventListener('click', function () {
			if (!running) {
				OM.exporter.start({});
			}
		});
	});

	/* ---------- the typed confirmation ---------- */

	function confirmReset(scope, buttonLabel) {
		var inputId = 'om-confirm-' + ++serial;
		var input = ui.el('input', { type: 'text', className: 'om-confirm__input', id: inputId, autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false', 'aria-required': 'true' });
		var body = ui.el(
			'div',
			{ className: 'om-confirm' },
			ui.el('p', null, text('What', scope)),
			ui.el('p', { className: 'om-confirm__warn' }, t.resetIrreversible),
			ui.el('label', { className: 'om-confirm__label', for: inputId }, t.resetTypeLabel.replace('{word}', WORD)),
			input
		);

		function matches() {
			return WORD === input.value.trim();
		}

		function proceed(modal) {
			if (matches()) {
				modal.close();
				begin(scope);
			}
		}

		var modal = ui.modal({
			title: text('Title', scope),
			icon: 'warn',
			tone: 'warn',
			body: body,
			actions: [
				{
					label: t.cancel,
					onClick: function (m) {
						m.close();
					}
				},
				{ label: buttonLabel, primary: true, className: 'om-danger', disabled: true, onClick: proceed }
			]
		});

		input.addEventListener('input', function () {
			modal.setActionDisabled(1, !matches());
		});
		input.addEventListener('keydown', function (e) {
			if ('Enter' === e.key) {
				e.preventDefault();
				proceed(modal);
			}
		});
		input.focus();
	}

	Array.prototype.forEach.call(root.querySelectorAll('[data-om-reset]'), function (button) {
		button.addEventListener('click', function () {
			if (!running) {
				confirmReset(button.getAttribute('data-om-reset'), button.textContent.trim());
			}
		});
	});

	/* ---------- running a reset ---------- */

	function describe(job) {
		var x = job.detail || {};

		if (undefined !== x.removed && x.removed > 0) {
			return t.resetRemoved + ': ' + ui.num(x.removed) + (x.total ? ' / ' + ui.num(x.total) : '');
		}
		if (undefined !== x.tables) {
			return ui.num(x.tables) + ' ' + t.tables;
		}

		return '';
	}

	function openProgress(scope) {
		var block = ui.progressBlock();
		var view = ui.progress(block);
		var state = { jobId: null, pump: null };

		view.label(t.resetStarting);

		var modal = ui.modal({
			title: t.resetRunning,
			dismissible: false,
			className: 'om-modal--progress',
			body: ui.el('div', null, block)
		});

		function finish() {
			running = false;
			ui.guardUnload(false);
		}

		function reload() {
			w.location.reload();
		}

		function fail(error) {
			finish();
			var message = error.message || t.resetFailed;
			var resumable = error.retry && state.jobId;

			if (resumable) {
				message = t.connectionProblem + ': ' + t.connectionHelp;
			} else if ('om_bad_nonce' === error.code || 'rest_cookie_invalid_nonce' === error.code) {
				message = t.sessionExpired;
			}

			modal.setIcon('error', 'error');
			modal.setTitle(t.resetFailed);
			modal.setBody(ui.el('p', { className: 'om-run__error', role: 'alert' }, message));
			modal.setActions([
				resumable
					? {
							label: t.resume,
							primary: true,
							onClick: function (m) {
								m.close();
								running = true;
								openProgress(scope).attach(state.jobId);
							}
					  }
					: { label: t.close, primary: true, onClick: reload }
			]);
			ui.announce(message);
		}

		function done() {
			finish();
			var message = scope ? text('Done', scope) : '';

			modal.setIcon('success', 'success');
			modal.setTitle(t.resetDone);
			modal.setBody(ui.el('p', null, message));
			modal.setActions([{ label: t.resetReload, primary: true, onClick: reload }]);
			ui.announce(t.resetDone);
		}

		async function attach(jobId) {
			state.jobId = jobId;
			running = true;
			ui.guardUnload(true);
			modal.setActions([
				{
					label: t.cancel,
					onClick: async function (m, e) {
						e.target.disabled = true;
						e.target.textContent = t.cancelling;
						if (state.pump) {
							state.pump.stop();
						}
						try {
							await OM.api.call('job/cancel', { params: { job_id: jobId } });
						} catch (err) {
							/* Already finished, or past the point where it can be cancelled. */
						}
						finish();
						reload();
					}
				}
			]);

			state.pump = new OM.Pump({
				route: 'reset/tick',
				jobId: jobId,
				liveBlock: block,
				mainBar: true,
				onUpdate: function (job) {
					view.set(job.progress);
					view.label(job.label || t.resetStarting);
					view.detail(describe(job));
				},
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
					done();
				} else if ('failed' === finished.status) {
					fail(new OM.api.ApiError(finished.error.code, finished.error.message, 200, false));
				} else {
					finish();
					reload();
				}
			} catch (e) {
				fail(e);
			}
		}

		return { attach: attach, fail: fail };
	}

	async function begin(scope) {
		if (running) {
			return;
		}
		running = true;
		ui.guardUnload(true);
		var run = openProgress(scope);

		try {
			var reply = await OM.api.call('reset/start', { params: { scope: scope, confirm: WORD } });
			run.attach(reply.job.id);
		} catch (e) {
			run.fail(e);
		}
	}

	// Pick up a reset the server is still holding (page reloaded, second tab).
	if (cfg.activeJob && 'reset' === cfg.activeJob.type) {
		running = true;
		var scope = cfg.activeJob.scope || '';
		openProgress(scope).attach(cfg.activeJob.id);
	}
})(window, document);
