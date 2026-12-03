/**
 * Live progress for a running job: what it is doing this second, how far along, a heartbeat, and a log.
 *
 * The page's pump asks the server to do work, one request at a time. While such a request is still running
 * (it can take many seconds on a big site) this module asks a different, read-only endpoint what is going on,
 * so the screen keeps moving, says exactly which table or file is being handled, and can tell a busy server
 * from a dead one: every snapshot carries the server's heartbeat time, and if it stops advancing for more
 * than 45 seconds a calm warning is shown instead of an apparent hang.
 *
 *   var watcher = OM.progress.watch(jobId, block, { mainBar: true });
 *   ...
 *   watcher.stop();
 *
 * It never writes anything and never blocks the pump: a failed poll is retried with a growing pause, and a
 * hidden tab polls slowly.
 */
(function (w, d) {
	'use strict';

	var OM = (w.OM = w.OM || {});
	var ui = OM.ui;
	var t = OM.api.config.i18n;

	var STALL_AFTER = 45; // seconds without a server heartbeat.
	var FAST = 2000; // ms between polls while the tab is visible.
	var SLOW = 10000; // while it is hidden.
	var MAX_LINES = 500; // lines kept in the log box.

	function pad(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function clock(unix) {
		var date = new Date(unix * 1000);
		return pad(date.getHours()) + ':' + pad(date.getMinutes()) + ':' + pad(date.getSeconds());
	}

	/** Builds the panel and returns the nodes the watcher updates. */
	function build() {
		var phase = ui.el('span', { className: 'om-live__phase', 'data-om-phase': '' });
		var step = ui.el('span', { className: 'om-live__step', 'data-om-substep': '' });
		var bar = ui.el('div', { className: 'om-progress om-progress--thin', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0' }, ui.el('div', { className: 'om-progress__bar', 'data-om-phasebar': '' }));
		var meta = ui.el('p', { className: 'om-live__meta', 'data-om-meta': '' });
		var stall = ui.el('p', { className: 'om-live__stall', role: 'status', hidden: '', 'data-om-stall': '' });
		var lost = ui.el('p', { className: 'om-live__lost', role: 'status', hidden: '', 'data-om-lost': '' });
		var log = ui.el('pre', { className: 'om-live__log', tabindex: '0', role: 'log', 'aria-label': t.progressLogTitle, 'data-om-log': '' });
		var copy = ui.el('button', { type: 'button', className: 'om-btn om-btn--outline om-btn--small om-live__copy', 'data-om-copy': '' }, t.progressCopy);
		var details = ui.el('details', { className: 'om-live__details' }, ui.el('summary', null, t.progressShowLog), log, copy);
		var root = ui.el('div', { className: 'om-live', 'data-om-live': '' }, ui.el('p', { className: 'om-live__line' }, phase, step), bar, meta, stall, lost, details);

		return { root: root, phase: phase, step: step, bar: bar, meta: meta, stall: stall, lost: lost, log: log, copy: copy, details: details };
	}

	function phaseName(phase) {
		return {
			database: t.phaseDatabase,
			files: t.phaseFiles,
			compression: t.phaseCompression,
			verification: t.phaseVerification,
			complete: t.phaseComplete,
			error: t.phaseError
		}[phase] || '';
	}

	/**
	 * @param {string} jobId
	 * @param {Element} block   The progress block of the modal (from ui.progressBlock()).
	 * @param {{mainBar?:boolean}} [options]  mainBar: also move the modal's main bar to the overall percent.
	 */
	function watch(jobId, block, options) {
		options = options || {};

		var ui_ = build();
		block.appendChild(ui_.root);
		var main = options.mainBar ? ui.progress(block) : null;

		var stopped = false;
		var controller = new AbortController();
		var since = 0; // the last log line this page has.
		var failures = 0;
		var snapshot = null; // the latest answer, and when it arrived, to age the heartbeat between polls.
		var arrivedAt = 0;
		var shownPercent = 0;
		var finished = false;
		var timer = null;
		var ticker = null;

		var wake = null; // resolves the pause early: a tab coming back into view, or stop().

		function sleep(ms) {
			return new Promise(function (resolve) {
				wake = resolve;
				timer = w.setTimeout(resolve, ms);
			});
		}

		/** Seconds since the server last reported in: its own reading at the poll, plus the time since. */
		function heartbeatAge() {
			return snapshot ? snapshot.age + Math.floor((Date.now() - arrivedAt) / 1000) : 0;
		}

		function showHeartbeat() {
			if (!snapshot) {
				return;
			}
			var age = heartbeatAge();
			var running = 'running' === snapshot.status;
			var stalled = running && age > STALL_AFTER;

			ui_.stall.hidden = !stalled;
			if (stalled) {
				ui_.stall.textContent = t.progressStall.replace('{s}', String(age));
			}
			ui_.root.classList.toggle('is-stalled', stalled);

			var parts = [];
			if (null !== snapshot.bytes_total && undefined !== snapshot.bytes_total) {
				parts.push(ui.bytes(snapshot.bytes_processed || 0) + ' / ' + ui.bytes(snapshot.bytes_total));
			}
			if (running) {
				parts.push(age < 5 ? t.progressActive : t.progressUpdated.replace('{s}', String(age)));
			}
			ui_.meta.textContent = parts.join(' · ');
		}

		function appendLines(lines) {
			if (!lines.length) {
				return;
			}
			var atBottom = ui_.log.scrollTop + ui_.log.clientHeight >= ui_.log.scrollHeight - 24;
			var fragment = d.createDocumentFragment();
			lines.forEach(function (line) {
				fragment.appendChild(d.createTextNode('[' + clock(line.t) + '] ' + line.m + '\n'));
				since = Math.max(since, line.n);
			});
			ui_.log.appendChild(fragment);

			while (ui_.log.childNodes.length > MAX_LINES) {
				ui_.log.removeChild(ui_.log.firstChild);
			}
			if (atBottom) {
				ui_.log.scrollTop = ui_.log.scrollHeight; // follow the log, unless the reader scrolled up to read.
			}
		}

		function apply(data) {
			snapshot = data;
			arrivedAt = Date.now();

			ui_.phase.textContent = phaseName(data.phase);
			ui_.phase.setAttribute('data-phase', data.phase || '');
			ui_.step.textContent = data.sub_step || '';
			var percent = Math.max(0, Math.min(100, data.phase_percent || 0));
			ui_.bar.firstChild.style.transform = 'scaleX(' + percent / 100 + ')';
			ui_.bar.setAttribute('aria-valuenow', String(Math.round(percent)));

			// The modal's main bar is moved here only if it shows overall progress, and never backwards.
			if (main && 'running' === data.status) {
				shownPercent = Math.max(shownPercent, data.overall_percent || 0);
				main.set(shownPercent);
			}

			appendLines(data.log || []);
			showHeartbeat();

			if ('running' !== data.status) {
				finished = true; // the job has ended: one last update was drawn, polling can stop.
			}
		}

		function link(lost) {
			ui_.lost.hidden = !lost;
			if (lost) {
				ui_.lost.textContent = t.progressLost;
			}
		}

		function interval() {
			if (failures) {
				return Math.min(15000, FAST * Math.pow(2, failures)); // 4s, 8s, 15s, 15s...
			}
			return d.hidden ? SLOW : FAST;
		}

		async function loop() {
			while (!stopped && !finished) {
				try {
					var reply = await OM.api.call('get_detailed_progress', { params: { job_id: jobId, since: since }, signal: controller.signal });
					failures = 0;
					link(false);
					apply(reply.data);
				} catch (e) {
					if (stopped || (e && 'AbortError' === e.name)) {
						return;
					}
					if (e && 404 === e.status) {
						return; // the job is gone (cancelled and cleaned up): nothing more to show.
					}
					// A missed poll says nothing about the job. Say we cannot see it, and try again later.
					failures++;
					link(true);
				}

				if (!stopped && !finished) {
					await sleep(interval());
				}
			}
		}

		// Re-ages the heartbeat every second between polls, so the warning appears on time.
		ticker = w.setInterval(showHeartbeat, 1000);

		function onVisible() {
			if (!d.hidden && wake) {
				w.clearTimeout(timer); // a tab that is back in view polls at once.
				wake();
			}
		}
		d.addEventListener('visibilitychange', onVisible);

		ui_.copy.addEventListener('click', async function () {
			var text = ui_.log.textContent;
			try {
				await w.navigator.clipboard.writeText(text);
				ui.announce(t.progressCopied);
			} catch (e) {
				var range = d.createRange();
				range.selectNodeContents(ui_.log);
				var selection = w.getSelection();
				selection.removeAllRanges();
				selection.addRange(range);
				if (d.execCommand) {
					d.execCommand('copy');
				}
			}
		});

		loop();

		return {
			/** Stops polling and removes nothing from the screen: the last state stays visible. */
			stop: function () {
				stopped = true;
				controller.abort();
				w.clearTimeout(timer);
				if (wake) {
					wake();
				}
				w.clearInterval(ticker);
				d.removeEventListener('visibilitychange', onVisible);
			},
			/** For tests and for pages that want the latest answer. */
			latest: function () {
				return snapshot;
			}
		};
	}

	OM.progress = { watch: watch, STALL_AFTER: STALL_AFTER, clock: clock };
})(window, document);
