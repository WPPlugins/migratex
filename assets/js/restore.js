/**
 * The restore flow shared by the Import screen (uploads a file first) and the Backups
 * screen (restores a file already on the server). Both end up in the same server-side
 * job, so after the upload step they behave identically.
 *
 *   OM.restore.confirm(fileLabel, onProceed)   the "will overwrite" warning, with optional find & replace rules: onProceed(rules)
 *   OM.restore.start({file: File})             upload in slices (cfg.chunkSize, 5 MB at most), then restore
 *   OM.restore.start({backup: 'name.wpmig'})   restore from the Backups folder (either start() also takes rules: [{find, replace}])
 *   OM.restore.start({resume: job})            carry on a job the server already holds
 *
 * Uploads send one Blob.slice() per request with its index, the total and its SHA-256;
 * a retry of a slice the server already has is harmless, so every failure is simply
 * retried with backoff.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var cfg = OM.api.config;
	var t = cfg.i18n;
	var ui = OM.ui;

	var MAX_CHUNK_ATTEMPTS = 6;
	var busy = false;

	// Server stage name -> label key, in the order they run.
	var STEPS = [
		['upload', 'stepUpload'],
		['assemble', 'stepAssemble'],
		['extract', 'stepExtract'],
		['validate', 'stepValidate'],
		['database', 'stepDatabase'],
		['replace', 'stepReplace'],
		['files', 'stepFiles'],
		['finalize', 'stepFinalize']
	];

	/**
	 * Pre-restore warning. Close or Proceed; nothing happens until Proceed. It also holds the optional, collapsed
	 * "Advanced Database Find & Replace" panel: Proceed hands onProceed the rules (an array of {find, replace},
	 * empty when none were entered), and refuses to go on while a rule is invalid.
	 */
	function confirm(fileLabel, onProceed) {
		var rules = OM.findReplace ? OM.findReplace.mount() : null;

		ui.modal({
			title: t.restoreWarnTitle,
			icon: 'warn',
			tone: 'warn',
			body: ui.el('div', null, fileLabel ? ui.el('p', { className: 'om-file' }, fileLabel) : null, ui.el('p', null, t.restoreWarning), rules ? rules.root : null),
			actions: [
				{
					label: t.close,
					onClick: function (m) {
						m.close();
					}
				},
				{
					label: t.proceed,
					primary: true,
					onClick: function (m) {
						var chosen = rules ? rules.collect() : { rules: [], error: null };
						if (chosen.error) {
							return; // the panel shows what is wrong; the dialog stays open.
						}
						m.close();
						onProceed(chosen.rules);
					}
				}
			]
		});
	}

	function describe(job) {
		var x = job.detail || {};

		switch (job.stage) {
			case 'upload':
				if (x.problem) {
					// The source did not answer: say so, and what it said, while the server retries.
					return t.remoteRetrying + ' (' + x.attempt + '): ' + x.problem;
				}
				return x.total_chunks ? t.chunk + ' ' + ui.num(x.chunks) + ' ' + t.of + ' ' + ui.num(x.total_chunks) : '';
			case 'extract':
				return ui.num(x.files) + ' ' + t.files;
			case 'database':
				return ui.num(x.tables) + ' ' + t.tables;
			case 'replace':
				return x.tables_total ? ui.num(x.tables_done) + ' / ' + ui.num(x.tables_total) + ' ' + t.tables : '';
			case 'files':
			case 'finalize':
				return x.total ? ui.num(x.done) + ' / ' + ui.num(x.total) : '';
			default:
				return '';
		}
	}

	/** The rules for the server: a JSON list, or '' when there are none. */
	function rulesParam(source) {
		return source.rules && source.rules.length ? JSON.stringify(source.rules) : '';
	}

	/** True for an import whose backup the server is fetching from another site. */
	function isRemote(job) {
		return !!(job && job.detail && job.detail.remote);
	}

	async function start(source) {
		if (busy) {
			return;
		}
		busy = true;
		// Armed for the whole run: uploading, every server-side step, and the paused state after a network
		// error (the job is still unfinished then). Registering the same handler twice is a no-op, so
		// Resume, which calls proceed() again, cannot stack listeners. finish() is the only place it is removed.
		ui.guardUnload(true);

		// A job the server fills by pulling from another site has an upload step too, but no file in this browser.
		var pulling = isRemote(source.resume);
		var hasUpload = !!source.file || pulling;
		var steps = STEPS.filter(function (s) {
			return hasUpload || 'upload' !== s[0];
		});

		var list = ui.el('ol', { className: 'om-steps-list' });
		var items = {};
		steps.forEach(function (s) {
			items[s[0]] = ui.el('li', { className: 'is-pending' }, ui.el('span', { className: 'om-steps-list__dot', 'aria-hidden': 'true' }), t[s[1]]);
			list.appendChild(items[s[0]]);
		});

		var block = ui.progressBlock();
		var view = ui.progress(block);
		var errorBox = ui.el('p', { className: 'om-run__error', role: 'alert', hidden: '' });
		var fileLine = source.file ? source.file.name + ' · ' + ui.bytes(source.file.size) : source.backup || '';
		var state = { job: source.resume || null, next: 0, sent: 0, startedAt: 0, cancelled: false, pump: null, controller: new AbortController(), stepIndex: -1 };

		var modal = ui.modal({
			title: t.restoreTitle,
			dismissible: false,
			className: 'om-modal--progress om-modal--wide',
			body: ui.el('div', null, fileLine ? ui.el('p', { className: 'om-file' }, fileLine) : null, list, block, ui.el('p', { className: 'om-hint' }, t.restoreHelp), errorBox)
		});

		// Called on success, failure and Cancel: the run is over, so leaving the page is safe again.
		function finish() {
			busy = false;
			ui.guardUnload(false);
		}

		function markSteps(stage, complete) {
			var index = steps.findIndex(function (s) {
				return s[0] === stage;
			});

			steps.forEach(function (s, i) {
				var cls = complete || (index > -1 && i < index) ? 'is-done' : i === index ? 'is-active' : 'is-pending';
				items[s[0]].className = cls;
				items[s[0]].setAttribute('aria-current', 'is-active' === cls ? 'step' : 'false');
			});

			return index;
		}

		function showStep(stage, percent) {
			var index = markSteps(stage, false);
			if (index > -1) {
				var step = steps[index];
				view.label(t.step + ' ' + (index + 1) + ' ' + t.of + ' ' + steps.length + ': ' + t[step[1]]);
				if (index !== state.stepIndex) {
					state.stepIndex = index;
					ui.announce(t[step[1]]);
				}
			}
			view.set(percent);
		}

		function actions(job) {
			// After the database swap there is no way back: only moving forward is offered.
			var cancellable = !job || false !== job.cancellable;
			modal.setActions(cancellable ? [cancelAction()] : []);
		}

		function cancelAction() {
			return {
				label: t.cancel,
				onClick: async function () {
					state.cancelled = true;
					state.controller.abort();
					if (state.pump) {
						state.pump.stop();
					}
					try {
						if (state.job) {
							await OM.api.call('job/cancel', { params: { job_id: state.job.id } });
						}
					} catch (e) {
						/* Already finished or gone; nothing to undo. */
					}
					finish();
					modal.close();
				}
			};
		}

		function onUpdate(job) {
			var wasCancellable = !state.job || false !== state.job.cancellable;
			state.job = job;
			if ('running' === job.status) {
				showStep(job.stage, (job.stage_progress || 0) * 100);
				view.detail(describe(job));
				if (wasCancellable && false === job.cancellable) {
					actions(job);
				}
			}
		}

		function pause() {
			errorBox.hidden = false;
			errorBox.textContent = t.connectionProblem + ': ' + t.connectionHelp;
			modal.setActions([
				{
					label: t.resume,
					primary: true,
					onClick: function () {
						errorBox.hidden = true;
						proceed();
					}
				}
			].concat(state.job && false === state.job.cancellable ? [] : [cancelAction()]));
		}

		function failed(error) {
			finish();
			var job = state.job;
			var swapped = !!(job && job.swapped);
			var stage = job ? job.stage : '';
			var reassure = swapped ? t.restoreFailedSwapped : -1 !== ['files', 'finalize'].indexOf(stage) ? t.restoreFailedFiles : t.restoreFailedHelp;

			modal.setIcon('error', 'error');
			modal.setTitle(t.restoreFailed);
			modal.setBody(ui.el('div', null, ui.el('p', { className: 'om-run__error', role: 'alert' }, error.message || t.restoreFailed), ui.el('p', null, reassure)));
			modal.setActions([
				{
					label: t.close,
					primary: true,
					onClick: function () {
						modal.close();
						w.location.reload();
					}
				}
			]);
			ui.announce(error.message || t.restoreFailed);
		}

		function succeeded() {
			finish();
			markSteps('', true);
			modal.setIcon('success', 'success');
			modal.setTitle(t.restoreDone);
			modal.setBody(ui.el('div', null, ui.el('p', null, t.restoreDoneHelp), ui.el('ol', { className: 'om-perma' }, ui.el('li', null, t.permaStep1), ui.el('li', null, t.permaStep2))));
			modal.setActions([
				{ label: t.permaButton, href: cfg.permalinksUrl, primary: true, pulse: true, className: 'om-green' },
				{
					label: t.close,
					onClick: function (m) {
						m.close();
						w.location.reload();
					}
				}
			]);
			ui.announce(t.restoreDone);
		}

		async function proceed() {
			actions(state.job);

			try {
				// A pull from another site has nothing to upload from here: the server fetches, and the pump below
				// shows its progress.
				if ('upload' === state.job.stage && !isRemote(state.job)) {
					await upload(state, view, showStep, onUpdate);
					if (state.cancelled) {
						return;
					}
				}

				state.pump = new OM.Pump({
					route: 'import/tick',
					jobId: state.job.id,
					liveBlock: block, // live step, heartbeat and log; the main bar here shows the current step, so it is left alone
					onUpdate: onUpdate,
					onRetry: function (n) {
						view.detail(t.connectionProblem + ' (' + n + ')...');
					}
				});

				var final = await state.pump.run();
				if (!final || state.cancelled) {
					return;
				}
				if ('complete' === final.status) {
					succeeded();
				} else {
					failed(final.error || { message: t.restoreFailed });
				}
			} catch (e) {
				if (state.cancelled || (e && 'AbortError' === e.name)) {
					return;
				}
				if (e.retry) {
					pause();
				} else {
					failed(e);
				}
			}
		}

		// ---- create (or adopt) the job, then run it
		try {
			if (!state.job) {
				var reply;
				if (hasUpload) {
					reply = await OM.api.call('import/init', { params: { filename: source.file.name, size: source.file.size, custom_replacements: rulesParam(source) }, signal: state.controller.signal });
				} else {
					reply = await OM.api.call('import/from-backup', { params: { file: source.backup, custom_replacements: rulesParam(source) }, signal: state.controller.signal });
				}
				state.job = reply.job;
			}
			state.file = source.file;
			onUpdate(state.job);
		} catch (e) {
			failed(e);
			return;
		}

		proceed();
	}

	/** How many slices a file of this size makes: the last one is the shorter remainder, if any. */
	function sliceCount(fileSize, size) {
		return Math.ceil(fileSize / size);
	}

	/**
	 * Slice number `index` of the file. Start and end come from the same size the server was given at
	 * init, and the end is clamped to the file's length, so the last slice is exactly the remainder:
	 * never empty, never past the end, and the slices together are the file byte for byte. The server
	 * derives each slice's offset and expected length from the same numbers.
	 */
	function sliceAt(file, index, size) {
		var start = index * size;
		var end = Math.min(file.size, start + size);
		return file.slice(start, end);
	}

	/** Sends every slice in order, starting from state.next so Resume continues where it stopped. */
	async function upload(state, view, showStep, onUpdate) {
		var file = state.file;
		var size = cfg.chunkSize; // 5 MB, or less on a host with a low post_max_size / memory_limit (set by the server).
		var total = sliceCount(file.size, size);

		state.startedAt = state.startedAt || Date.now();

		for (var i = state.next; i < total && !state.cancelled; i++) {
			var buffer = await sliceAt(file, i, size).arrayBuffer();
			var hash = await OM.hash.sha256Hex(buffer);
			var reply = await sendChunk(state, i, total, hash, buffer);

			state.next = i + 1;
			state.sent += buffer.byteLength;
			state.job = reply.job;

			// The bar here is the upload's own percentage, as the user expects while a file goes up.
			var percent = (state.sent / file.size) * 100;
			showStep('upload', percent);
			view.label(t.uploading + ' ' + Math.floor(percent) + '%');

			var elapsed = (Date.now() - state.startedAt) / 1000;
			var rate = elapsed > 0 ? state.sent / elapsed : 0;
			var eta = rate > 0 ? (file.size - state.sent) / rate : 0;
			view.detail(t.chunk + ' ' + (i + 1) + ' ' + t.of + ' ' + total + ' · ' + ui.bytes(state.sent) + ' / ' + ui.bytes(file.size) + (rate ? ' · ' + ui.bytes(rate) + '/s · ' + ui.duration(eta) : ''));
		}

		if (!state.cancelled) {
			onUpdate(state.job);
		}
	}

	async function sendChunk(state, index, total, hash, buffer) {
		for (var attempt = 1; ; attempt++) {
			if (w.navigator && false === w.navigator.onLine) {
				await waitForOnline(state);
			}

			try {
				return await OM.api.call('import/chunk', {
					query: { job_id: state.job.id },
					headers: { 'X-OM-Chunk-Index': String(index), 'X-OM-Chunk-Total': String(total), 'X-OM-Chunk-Hash': hash },
					body: buffer,
					signal: state.controller.signal
				});
			} catch (e) {
				if (state.cancelled || (e && 'AbortError' === e.name)) {
					throw e;
				}

				// A failed integrity check means the bytes were damaged in transit: send them again.
				if (!(e.retry || 'om_chunk_corrupt' === e.code)) {
					throw e;
				}
				if (attempt >= MAX_CHUNK_ATTEMPTS) {
					e.retry = true;
					throw e;
				}
				await OM.sleep(Math.min(20000, 800 * Math.pow(2, attempt - 1)), state.controller.signal);
			}
		}
	}

	function waitForOnline(state) {
		ui.announce(t.offline);
		return new Promise(function (resolve) {
			function done() {
				w.removeEventListener('online', done);
				resolve();
			}
			w.addEventListener('online', done);
			state.controller.signal.addEventListener('abort', done);
		});
	}

	/**
	 * A restore is already on the server (the tab was reloaded or closed, or it was started on
	 * another screen). Shows the banner from partials/resume-banner.php and wires its buttons:
	 * Resume carries on from the saved cursor, Cancel throws the job away.
	 */
	function offerResume(root, job) {
		var banner = root.querySelector('[data-om-resume]');
		if (!banner || !job || 'import' !== job.type) {
			return;
		}

		var go = banner.querySelector('[data-om-resume-go]');
		var cancel = banner.querySelector('[data-om-resume-cancel]');
		var uploading = 'upload' === job.stage && !isRemote(job); // a pull carries on by itself; only a browser upload needs the file again.

		banner.hidden = false;
		banner.querySelector('[data-om-resume-help]').textContent = uploading ? t.resumeUploadHelp : t.resumeHelp;

		// Server-side stages carry on from their saved cursor; an upload needs the file again.
		go.hidden = uploading;
		go.addEventListener('click', function () {
			banner.hidden = true;
			start({ resume: job });
		});

		// Once the new database is live there is no way back, so cancelling is not offered.
		cancel.hidden = false === job.cancellable;
		cancel.addEventListener('click', async function () {
			cancel.disabled = true;
			try {
				await OM.api.call('job/cancel', { params: { job_id: job.id } });
			} catch (e) {
				/* Fall through to reload; the banner will say if it is still active. */
			}
			w.location.reload();
		});
	}

	OM.restore = { isRemote: isRemote, confirm: confirm, start: start, offerResume: offerResume, sliceCount: sliceCount, sliceAt: sliceAt };
})(window, document);
