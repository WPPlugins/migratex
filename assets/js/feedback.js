/**
 * The sidebar feedback form: validates, posts to feedback/send without leaving the page,
 * and reports the result inline.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var t = OM.api.config.i18n;

	var form = d.querySelector('[data-om-feedback]');
	if (!form) {
		return;
	}

	var email = form.elements.email;
	var type = form.elements.type;
	var message = form.elements.message;
	var button = form.querySelector('[data-om-feedback-send]');
	var label = form.querySelector('[data-om-feedback-label]');
	var status = form.querySelector('[data-om-feedback-status]');
	var busy = false;

	// A mail server that hangs must not leave the button spinning for minutes. The whole call (REST, and
	// admin-ajax if REST answered with something that is not ours) is cut off after this long; the
	// server's own mail deadline is shorter.
	var ATTEMPT_LIMIT_MS = 30000;

	function newRequestId() {
		try {
			return w.crypto.randomUUID();
		} catch (e) {
			var id = '';
			for (var i = 0; i < 32; i++) {
				id += Math.floor(Math.random() * 16).toString(16);
			}
			return id;
		}
	}

	function show(text, kind) {
		status.hidden = !text;
		status.textContent = text || '';
		status.className = 'om-feedback__status' + (kind ? ' is-' + kind : '');
	}

	function setBusy(on) {
		busy = on;
		button.disabled = on;
		button.classList.toggle('is-busy', on);
		button.setAttribute('aria-busy', on ? 'true' : 'false');
		label.textContent = on ? t.feedbackSending : t.feedbackSend;
	}

	function flag(field, invalid) {
		field.setAttribute('aria-invalid', invalid ? 'true' : 'false');
	}

	// Anything the user changes clears a previous error.
	form.addEventListener('input', function (e) {
		flag(e.target, false);
		if (status.classList.contains('is-error')) {
			show('');
		}
	});

	form.addEventListener('submit', async function (e) {
		e.preventDefault();
		if (busy) {
			return;
		}

		// Start from a clean slate: a flag left by an earlier attempt must not outlive the fix.
		flag(email, false);
		flag(message, false);

		// Plain checks first, so the person gets an instant, specific message and focus lands on the field.
		var addr = email.value.trim();
		if (!addr || !email.checkValidity()) {
			flag(email, true);
			show(t.feedbackBadEmail, 'error');
			email.focus();
			return;
		}
		if (!message.value.trim()) {
			flag(message, true);
			show(t.feedbackNoMessage, 'error');
			message.focus();
			return;
		}

		setBusy(true);
		show('');

		// One id for every attempt at this message, so that if the first attempt got the mail out but
		// its reply was lost (a proxy's 502 page), the retry through admin-ajax does not send it twice.
		var requestId = newRequestId();
		var abort = new AbortController();
		var timer = setTimeout(function () {
			abort.abort();
		}, ATTEMPT_LIMIT_MS);

		try {
			// OM.api tries REST and, when REST answers with something that is not our JSON (a CDN's
			// 502 page, a firewall's block page), repeats the call through admin-ajax.
			var reply = await OM.api.call('feedback/send', { params: { email: addr, type: type.value, message: message.value, request_id: requestId }, signal: abort.signal });
			show((reply.data && reply.data.message) || t.feedbackSent, 'success');
			message.value = '';
			OM.ui.announce(t.feedbackSent);
		} catch (err) {
			show(explain(err), 'error');
		} finally {
			clearTimeout(timer);
			setBusy(false);
		}
	});

	/**
	 * What to tell the person. The server's own wording is friendly (invalid address, rate limit, the
	 * mail-configuration message, which arrives as HTTP 200 with success:false). What is not ours is
	 * a gateway or server error, a reply that is not JSON, or no reply in time: that means the host's
	 * mail or web server is the problem, and the way out is the other contact channel.
	 */
	function explain(err) {
		if (!err) {
			return t.feedbackUnavailable;
		}
		if ('network' === err.code && !(err.status >= 500)) {
			return t.feedbackNetwork;
		}
		if ('AbortError' === err.name || 'bad_response' === err.code || err.status >= 500 || 0 === err.status) {
			return t.feedbackUnavailable;
		}

		return err.message || t.feedbackUnavailable;
	}
})(window, document);
