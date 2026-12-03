/**
 * Site-to-Site screen.
 *
 * Source: pick a backup, generate a one-time connection key, copy it, watch its 30-minute countdown,
 * revoke it. The key is shown once, straight from the server's answer; it is not stored in the page or
 * the browser, and a reload shows only that a key is active.
 *
 * Destination: paste a key and press Connect & Pull. After the usual overwrite warning the server connects
 * to the other site and pulls the backup itself; the browser only shows progress, using the same restore
 * dialog as an import (OM.restore.start with the job the server created).
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var t = OM.api.config.i18n;
	var ui = OM.ui;

	var root = d.querySelector('[data-om-page="remote"]');
	if (!root) {
		return;
	}

	OM.restore.offerResume(root, OM.api.config.activeJob);

	function $(selector) {
		return root.querySelector(selector);
	}

	/* ---------- source ---------- */

	var fileSelect = $('[data-om-remote-file]');
	var createButton = $('[data-om-remote-create]');
	var errorBox = $('[data-om-remote-error]');
	var keyBox = $('[data-om-remote-keybox]');
	var keyField = $('[data-om-remote-keyfield]');
	var keyText = $('[data-om-remote-key]');
	var statusLine = $('[data-om-remote-status]');
	var countdown = $('[data-om-remote-countdown]');
	var copyButton = $('[data-om-remote-copy]');
	var revokeButton = $('[data-om-remote-revoke]');

	var remaining = 0; // seconds left on the active key, counted down locally and corrected by the server.
	var timer = null; // the one-second countdown tick.
	var poller = null; // asks the server whether the other site has connected.

	function showError(box, message) {
		box.hidden = !message;
		box.textContent = message || '';
	}

	function clock(seconds) {
		var m = Math.floor(seconds / 60);
		var s = seconds % 60;
		return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
	}

	/** Stops everything that runs while a key is active and clears the key from the page. */
	function keyEnded(message) {
		w.clearInterval(timer);
		w.clearInterval(poller);
		timer = poller = null;
		keyText.value = '';
		keyField.hidden = true;
		copyButton.hidden = true;
		keyBox.hidden = true;
		if (message) {
			ui.announce(message);
		}
	}

	function tick() {
		remaining = Math.max(0, remaining - 1);
		countdown.textContent = clock(remaining);
		if (0 === remaining) {
			keyEnded(t.remoteExpired);
		}
	}

	/** Shows the box for an active key and starts the countdown and the status check. */
	function keyActive(seconds) {
		remaining = seconds;
		countdown.textContent = clock(remaining);
		keyBox.hidden = false;
		w.clearInterval(timer);
		w.clearInterval(poller);
		timer = w.setInterval(tick, 1000);
		poller = w.setInterval(checkStatus, 5000);
	}

	async function checkStatus() {
		try {
			var data = (await OM.api.call('remote/status')).data;
			if (!data.active) {
				keyEnded(t.remoteEnded); // used up, revoked elsewhere, or expired.
				return;
			}
			remaining = data.expires_in; // the server's clock is the one that counts.
			if (data.connected) {
				statusLine.textContent = t.remoteConnected;
			}
			if (data.last_denied) {
				// Why the last request from the other site was refused (wrong address, bad signature, ...).
				var denied = data.last_denied;
				statusLine.textContent = t.remoteRefused + ' ' + denied.reason + ' (' + denied.ip + (denied.pinned ? ' ≠ ' + denied.pinned : '') + ')';
			}
		} catch (e) {
			/* A missed check changes nothing; the next one tries again. */
		}
	}

	if (createButton) {
		createButton.addEventListener('click', async function () {
			var label = createButton.querySelector('span');
			var original = label.textContent;
			createButton.disabled = true;
			label.textContent = t.remoteWorking;
			showError(errorBox, '');

			try {
				var data = (await OM.api.call('remote/create', { params: { file: fileSelect.value } })).data;
				keyText.value = data.key;
				keyField.hidden = false;
				copyButton.hidden = false;
				statusLine.textContent = t.remoteKeyReady;
				keyActive(data.expires_in);
				keyText.focus();
				keyText.select();
			} catch (e) {
				showError(errorBox, e.message);
			} finally {
				createButton.disabled = false;
				label.textContent = original;
			}
		});
	}

	if (copyButton) {
		copyButton.addEventListener('click', async function () {
			keyText.focus();
			keyText.select();
			try {
				await w.navigator.clipboard.writeText(keyText.value);
				ui.announce(t.remoteCopied);
			} catch (e) {
				d.execCommand && d.execCommand('copy'); // older browsers, or no clipboard permission: the text is selected.
			}
		});
	}

	if (revokeButton) {
		revokeButton.addEventListener('click', async function () {
			revokeButton.disabled = true;
			try {
				await OM.api.call('remote/revoke');
				keyEnded(t.remoteRevoked);
			} catch (e) {
				showError(errorBox, e.message);
			} finally {
				revokeButton.disabled = false;
			}
		});
	}

	// A key that was already active when the page loaded: show its time, and watch it.
	var existing = countdown && parseInt(countdown.getAttribute('data-om-seconds'), 10);
	if (existing > 0) {
		keyActive(existing);
	}

	/* ---------- destination ---------- */

	var input = $('[data-om-remote-input]');
	var pullButton = $('[data-om-remote-pull]');
	var pullError = $('[data-om-pull-error]');

	if (pullButton) {
		pullButton.addEventListener('click', function () {
			var key = input.value.trim();
			showError(pullError, '');
			if (!key) {
				showError(pullError, t.remoteNeedKey);
				input.focus();
				return;
			}

			// The same warning as any import: this site is about to be replaced.
			OM.restore.confirm(t.remoteFromSite, async function (rules) {
				var label = pullButton.querySelector('span');
				var original = label.textContent;
				pullButton.disabled = true;
				label.textContent = t.remotePulling;

				try {
					var reply = await OM.api.call('remote/pull', { params: { key: key, custom_replacements: rules && rules.length ? JSON.stringify(rules) : '' } });
					input.value = ''; // the key has done its job here; the server keeps what it needs.
					OM.restore.start({ resume: reply.job });
				} catch (e) {
					showError(pullError, e.message);
				} finally {
					pullButton.disabled = false;
					label.textContent = original;
				}
			});
		});
	}
})(window, document);
