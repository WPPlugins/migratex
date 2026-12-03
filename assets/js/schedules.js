/**
 * Schedules screen: the tab list (an ARIA tabs pattern, keyboard and mouse), the fields that depend on
 * other fields, and saving the whole form with a toast for the result.
 */
(function (w, d) {
	'use strict';

	var OM = w.OM;
	var t = OM.api.config.i18n;
	var ui = OM.ui;

	var form = d.querySelector('[data-om-sched]');
	if (!form) {
		return;
	}

	var tabs = Array.prototype.slice.call(form.querySelectorAll('[role="tab"]'));
	var panels = Array.prototype.slice.call(form.querySelectorAll('[role="tabpanel"]'));
	var saveButtons = Array.prototype.slice.call(form.querySelectorAll('[data-om-save]'));
	var busy = false;

	/* ---------- tabs ---------- */

	function select(tab, focus) {
		tabs.forEach(function (other) {
			var on = other === tab;
			other.setAttribute('aria-selected', on ? 'true' : 'false');
			other.setAttribute('tabindex', on ? '0' : '-1');
		});
		panels.forEach(function (panel) {
			panel.hidden = panel.id !== tab.getAttribute('aria-controls');
		});
		if (focus) {
			tab.focus();
		}
	}

	tabs.forEach(function (tab, index) {
		tab.addEventListener('click', function () {
			select(tab, false);
		});

		// Up/Down (and Left/Right, for the horizontal layout on a phone), Home and End move through the tabs.
		tab.addEventListener('keydown', function (e) {
			var next = null;
			switch (e.key) {
				case 'ArrowDown':
				case 'ArrowRight':
					next = tabs[(index + 1) % tabs.length];
					break;
				case 'ArrowUp':
				case 'ArrowLeft':
					next = tabs[(index - 1 + tabs.length) % tabs.length];
					break;
				case 'Home':
					next = tabs[0];
					break;
				case 'End':
					next = tabs[tabs.length - 1];
					break;
			}
			if (next) {
				e.preventDefault();
				select(next, true);
			}
		});
	});

	/* ---------- fields that depend on others ---------- */

	var enabled = form.elements.enabled;
	var frequency = form.elements.frequency;
	var retentionOn = form.elements.retention_enabled;

	function syncFields() {
		var when = form.querySelector('[data-om-when-enabled]');
		when.disabled = !enabled.checked;
		when.classList.toggle('is-off', !enabled.checked);

		Array.prototype.forEach.call(form.querySelectorAll('[data-om-for]'), function (field) {
			field.hidden = field.getAttribute('data-om-for') !== frequency.value;
		});

		Array.prototype.forEach.call(form.querySelectorAll('[data-om-when-retention]'), function (field) {
			field.classList.toggle('is-off', !retentionOn.checked);
			Array.prototype.forEach.call(field.querySelectorAll('input'), function (input) {
				input.disabled = !retentionOn.checked;
			});
		});
	}

	form.addEventListener('change', syncFields);
	syncFields();

	/* ---------- saving ---------- */

	function setBusy(on) {
		busy = on;
		saveButtons.forEach(function (button) {
			button.disabled = on;
			button.classList.toggle('is-busy', on);
			button.setAttribute('aria-busy', on ? 'true' : 'false');
			button.querySelector('span').textContent = on ? t.schedSaving : t.schedSave;
		});
	}

	// Shows the tab a problem is on, so the person is not left looking at a different one.
	function problem(field, message) {
		var panel = field.closest('[role="tabpanel"]');
		var tab = panel && form.querySelector('[aria-controls="' + panel.id + '"]');
		if (tab) {
			select(tab, false);
		}
		field.setAttribute('aria-invalid', 'true');
		field.focus();
		ui.toast(message, 'error');
	}

	form.addEventListener('input', function (e) {
		e.target.setAttribute('aria-invalid', 'false');
	});

	function collect() {
		var data = {};

		Array.prototype.forEach.call(form.elements, function (el) {
			if (!el.name || el.disabled && 'checkbox' !== el.type) {
				return;
			}
			data[el.name] = 'checkbox' === el.type ? (el.checked ? '1' : '0') : el.value;
		});

		// A switch that is off is still sent, so turning it off is saved too (disabled inputs report as off).
		['enabled', 'retention_enabled', 'retention_manual', 'notify_success', 'notify_failure'].forEach(function (name) {
			var el = form.elements[name];
			if (el) {
				data[name] = el.checked ? '1' : '0';
			}
		});

		return data;
	}

	form.addEventListener('submit', async function (e) {
		e.preventDefault();
		if (busy) {
			return;
		}

		// Plain checks first: instant, specific, and the focus lands on the field.
		var limit = form.elements.retention_max;
		var n = Number(limit.value);
		if (retentionOn.checked && (!limit.value || !Number.isInteger(n) || n < 1 || n > 365)) {
			problem(limit, t.schedBadLimit);
			return;
		}
		var email = form.elements.notify_email;
		if (email.value.trim() && !email.checkValidity()) {
			problem(email, t.schedBadEmail);
			return;
		}

		setBusy(true);
		try {
			var reply = await OM.api.call('schedules/save', { params: collect() });
			var data = reply.data || {};

			form.querySelector('[data-om-next]').textContent = data.next_human || t.schedNotScheduled;
			if (data.timezone) {
				form.querySelector('[data-om-timezone]').textContent = data.timezone;
			}
			ui.toast(data.message || t.schedSaved, 'success');
			ui.announce(data.message || t.schedSaved);
		} catch (err) {
			ui.toast(err && err.message && 'network' !== err.code ? err.message : t.schedFailed, 'error');
		} finally {
			setBusy(false);
		}
	});
})(window, document);
