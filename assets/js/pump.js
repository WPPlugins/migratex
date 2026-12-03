/**
 * The job pump: the browser is the scheduler.
 *
 * Calls the tick endpoint over and over. Each call does one bounded slice of work on
 * the server and returns the job state plus a hint (`next`) saying whether to go
 * again at once, wait, or stop. Transient failures are retried with exponential
 * backoff; when the retries run out the pump stops with the error so the UI can offer
 * a Resume button. Nothing is lost: the server holds the cursor.
 */
(function (w) {
	'use strict';

	var OM = (w.OM = w.OM || {});

	function sleep(ms, signal) {
		return new Promise(function (resolve) {
			var timer = setTimeout(resolve, ms);
			if (signal) {
				signal.addEventListener('abort', function () {
					clearTimeout(timer);
					resolve();
				});
			}
		});
	}

	/**
	 * @param {{route:string, jobId:string, onUpdate:function(Object):void, onRetry?:function(number,Error):void, maxRetries?:number}} options
	 */
	function Pump(options) {
		this.route = options.route;
		this.jobId = options.jobId;
		this.onUpdate = options.onUpdate;
		this.onRetry = options.onRetry || function () {};
		this.maxRetries = options.maxRetries || 6;
		this.controller = new AbortController();
		this.stopped = false;
		// Optional live panel (OM.progress): where to draw it, and whether it also moves the modal's main bar.
		this.liveBlock = options.liveBlock || null;
		this.mainBar = !!options.mainBar;
		this.watcher = null;
	}

	/**
	 * Runs until the job reaches a terminal state.
	 *
	 * @return {Promise<Object|null>} The final job, or null if stopped by the caller.
	 * @throws {OM.api.ApiError} When a non-retryable error occurs or retries are exhausted.
	 */
	Pump.prototype.run = async function () {
		// Show what the server is doing while each request runs. Stops with the pump, however it ends, so a
		// pause for a network error (and Resume, which calls run() again) never leaves two watchers polling.
		if (this.liveBlock && OM.progress) {
			this.watcher = OM.progress.watch(this.jobId, this.liveBlock, { mainBar: this.mainBar });
		}

		try {
			return await this.loop();
		} finally {
			if (this.watcher) {
				this.watcher.stop();
				this.watcher = null;
			}
		}
	};

	Pump.prototype.loop = async function () {
		var failures = 0;

		while (!this.stopped) {
			var reply;

			try {
				reply = await OM.api.call(this.route, { params: { job_id: this.jobId }, signal: this.controller.signal });
				failures = 0;
			} catch (e) {
				if (this.stopped || (e && 'AbortError' === e.name)) {
					return null;
				}
				if (!e.retry || failures >= this.maxRetries) {
					throw e;
				}
				failures++;
				this.onRetry(failures, e);
				await sleep(Math.min(30000, 1000 * Math.pow(2, failures - 1)), this.controller.signal);
				continue;
			}

			this.onUpdate(reply.job, reply);

			var hint = reply.next || {};
			if ('running' !== reply.job.status || 'stop' === hint.action) {
				return reply.job;
			}

			// A zero delay means "go again now": no timer, so a background tab is not throttled.
			if (hint.delay_ms > 0) {
				await sleep(hint.delay_ms, this.controller.signal);
			}
		}

		return null;
	};

	Pump.prototype.stop = function () {
		this.stopped = true;
		this.controller.abort();
		if (this.watcher) {
			this.watcher.stop();
			this.watcher = null;
		}
	};

	OM.Pump = Pump;
	OM.sleep = sleep;
})(window);
