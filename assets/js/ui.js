/**
 * Small DOM helpers: element builder, formatting, modal dialog, progress view.
 * No framework; everything is plain DOM so it works inside wp-admin untouched.
 */
(function (w, d) {
	'use strict';

	var OM = (w.OM = w.OM || {});
	var ui = (OM.ui = {});
	var uid = 0;

	/**
	 * el('div', {className:'x', 'aria-hidden':'true'}, 'text', childNode)
	 */
	ui.el = function (tag, props) {
		var node = d.createElement(tag);
		var children = Array.prototype.slice.call(arguments, 2);

		Object.keys(props || {}).forEach(function (key) {
			var value = props[key];
			if (null === value || undefined === value || false === value) {
				return;
			}
			if ('className' === key) {
				node.className = value;
			} else if ('html' === key) {
				node.innerHTML = value; // Only ever used with trusted, static SVG below.
			} else if (0 === key.indexOf('on') && 'function' === typeof value) {
				node.addEventListener(key.slice(2).toLowerCase(), value);
			} else {
				node.setAttribute(key, true === value ? '' : value);
			}
		});

		children.forEach(function (child) {
			if (null === child || undefined === child || false === child) {
				return;
			}
			node.appendChild('object' === typeof child ? child : d.createTextNode(String(child)));
		});

		return node;
	};

	ui.num = function (n) {
		return Number(n || 0).toLocaleString();
	};

	ui.bytes = function (n) {
		n = Number(n || 0);
		if (n < 1024) {
			return n + ' B';
		}
		var units = ['KB', 'MB', 'GB', 'TB'];
		var i = -1;
		do {
			n /= 1024;
			i++;
		} while (n >= 1024 && i < units.length - 1);

		return n.toFixed(n >= 100 ? 0 : 1) + ' ' + units[i];
	};

	ui.duration = function (seconds) {
		seconds = Math.max(0, Math.round(seconds));
		if (seconds < 60) {
			return seconds + 's';
		}
		var m = Math.floor(seconds / 60);
		return m < 60 ? m + 'm ' + (seconds % 60) + 's' : Math.floor(m / 60) + 'h ' + (m % 60) + 'm';
	};

	var ICONS = {
		success: '<svg viewBox="0 0 48 48" width="48" height="48" aria-hidden="true"><circle cx="24" cy="24" r="22" fill="currentColor" opacity=".12"/><path d="M14 25l7 7 14-15" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		error: '<svg viewBox="0 0 48 48" width="48" height="48" aria-hidden="true"><circle cx="24" cy="24" r="22" fill="currentColor" opacity=".12"/><path d="M17 17l14 14M31 17L17 31" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>',
		warn: '<svg viewBox="0 0 48 48" width="48" height="48" aria-hidden="true"><circle cx="24" cy="24" r="22" fill="currentColor" opacity=".12"/><path d="M24 14v13M24 33v1" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>'
	};

	var live;
	/** Politely announces a message to screen readers. */
	ui.announce = function (message) {
		if (!live) {
			live = ui.el('div', { className: 'screen-reader-text', role: 'status', 'aria-live': 'polite' });
			d.body.appendChild(live);
		}
		live.textContent = '';
		setTimeout(function () {
			live.textContent = message;
		}, 50);
	};

	var toasts;

	/**
	 * A short message that appears in the corner and goes away by itself. Announced to screen readers
	 * (role="status" for good news, role="alert" for errors), and can be dismissed with its button.
	 *
	 * @param {string} message
	 * @param {string} [kind] "success" (default) or "error". Errors stay longer.
	 */
	ui.toast = function (message, kind) {
		if (!toasts) {
			toasts = ui.el('div', { className: 'om-toasts' });
			d.body.appendChild(toasts);
		}

		var error = 'error' === kind;
		var toast = ui.el('div', { className: 'om-toast is-' + (error ? 'error' : 'success'), role: error ? 'alert' : 'status' }, ui.el('span', { className: 'om-toast__text' }, message));
		var close = ui.el('button', { type: 'button', className: 'om-toast__close', 'aria-label': (OM.api && OM.api.config.i18n.toastClose) || 'Dismiss' }, '×');
		var timer;

		function remove() {
			clearTimeout(timer);
			toast.classList.add('is-leaving');
			setTimeout(function () {
				toast.remove();
			}, 200);
		}

		close.addEventListener('click', remove);
		toast.appendChild(close);
		toasts.appendChild(toast);
		timer = setTimeout(remove, error ? 8000 : 4000);

		return { close: remove };
	};

	var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),[tabindex]:not([tabindex="-1"])';

	/**
	 * @param {{title:string, body?:Node|string, icon?:string, tone?:string, actions?:Array, dismissible?:boolean, className?:string}} options
	 * actions: [{label, primary, href, download, pulse, onClick(modal)}]
	 */
	ui.modal = function (options) {
		var id = 'om-modal-' + ++uid;
		var previous = d.activeElement;
		var dismissible = false !== options.dismissible;

		var iconBox = ui.el('div', { className: 'om-modal__icon' + (options.tone ? ' is-' + options.tone : ''), html: options.icon && ICONS[options.icon] ? ICONS[options.icon] : '' });
		var title = ui.el('h2', { className: 'om-modal__title', id: id + '-title' }, options.title);
		var body = ui.el('div', { className: 'om-modal__body' });
		var actions = ui.el('div', { className: 'om-modal__actions' });
		var dialog = ui.el(
			'div',
			{ className: 'om-modal ' + (options.className || ''), role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': id + '-title', tabindex: '-1' },
			options.icon ? iconBox : null,
			title,
			body,
			actions
		);
		var backdrop = ui.el('div', { className: 'om-modal-backdrop' }, dialog);
		var api = { root: dialog, body: body, title: title, closed: false };

		api.setBody = function (content) {
			body.textContent = '';
			if (content) {
				body.appendChild('object' === typeof content ? content : d.createTextNode(content));
			}
		};

		api.buttons = [];

		/** Enables or disables the action at this position (see the confirm dialogs). */
		api.setActionDisabled = function (index, disabled) {
			if (api.buttons[index]) {
				api.buttons[index].disabled = !!disabled;
			}
		};

		api.setActions = function (list) {
			actions.textContent = '';
			api.buttons = [];
			(list || []).forEach(function (action) {
				var cls = 'button' + (action.primary ? ' button-primary' : '') + (action.pulse ? ' om-pulse' : '') + (action.className ? ' ' + action.className : '');
				var node = action.href
					? ui.el('a', { className: cls, href: action.href, download: action.download ? '' : null }, action.label)
					: ui.el('button', { className: cls, type: 'button' }, action.label);
				if (action.disabled) {
					node.disabled = true;
				}
				if (action.onClick) {
					node.addEventListener('click', function (e) {
						action.onClick(api, e);
					});
				}
				api.buttons.push(node);
				actions.appendChild(node);
			});
		};

		api.setIcon = function (icon, tone) {
			iconBox.innerHTML = ICONS[icon] || '';
			iconBox.className = 'om-modal__icon' + (tone ? ' is-' + tone : '');
			if (!iconBox.parentNode) {
				dialog.insertBefore(iconBox, title);
			}
		};

		api.setTitle = function (text) {
			title.textContent = text;
		};

		api.close = function () {
			if (api.closed) {
				return;
			}
			api.closed = true;
			d.removeEventListener('keydown', onKey, true);
			backdrop.remove();
			d.body.classList.remove('om-modal-open');
			if (previous && previous.focus) {
				previous.focus();
			}
		};

		function onKey(e) {
			if ('Escape' === e.key && dismissible) {
				e.stopPropagation();
				api.close();
				return;
			}
			if ('Tab' !== e.key) {
				return;
			}
			var items = Array.prototype.slice.call(dialog.querySelectorAll(FOCUSABLE));
			if (!items.length) {
				e.preventDefault();
				dialog.focus();
				return;
			}
			var first = items[0];
			var last = items[items.length - 1];
			if (e.shiftKey && (d.activeElement === first || d.activeElement === dialog)) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && d.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		}

		if (dismissible) {
			backdrop.addEventListener('mousedown', function (e) {
				if (e.target === backdrop) {
					api.close();
				}
			});
		}

		api.setBody(options.body);
		api.setActions(options.actions);
		d.addEventListener('keydown', onKey, true);
		d.body.appendChild(backdrop);
		d.body.classList.add('om-modal-open');

		var firstAction = actions.querySelector('.button-primary') || actions.querySelector('.button');
		(firstAction || dialog).focus();

		return api;
	};

	/**
	 * Wraps the progress markup used on the page and inside modals.
	 */
	ui.progress = function (root) {
		var bar = root.querySelector('[data-om-bar]');
		var meter = root.querySelector('.om-progress') || root;
		var label = root.querySelector('[data-om-label]');
		var detail = root.querySelector('[data-om-detail]');
		var pct = root.querySelector('[data-om-pct]');

		return {
			set: function (percent) {
				percent = Math.max(0, Math.min(100, percent || 0));
				bar.style.transform = 'scaleX(' + percent / 100 + ')';
				meter.setAttribute('aria-valuenow', String(Math.round(percent)));
				if (pct) {
					pct.textContent = Math.floor(percent) + '%';
				}
			},
			label: function (text) {
				if (label && label.textContent !== text) {
					label.textContent = text;
				}
			},
			detail: function (text) {
				if (detail) {
					detail.textContent = text || '';
				}
			}
		};
	};

	/** Builds the progress block used inside modals. */
	ui.progressBlock = function () {
		return ui.el(
			'div',
			{ className: 'om-run om-run--modal' },
			ui.el(
				'div',
				{ className: 'om-run__top' },
				ui.el('span', { className: 'om-spinner', 'aria-hidden': 'true' }),
				ui.el('div', { className: 'om-run__text' }, ui.el('p', { className: 'om-run__label', 'data-om-label': '' }), ui.el('p', { className: 'om-run__detail', 'data-om-detail': '' })),
				ui.el('span', { className: 'om-run__pct', 'data-om-pct': '' }, '0%')
			),
			ui.el('div', { className: 'om-progress', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0' }, ui.el('div', { className: 'om-progress__bar', 'data-om-bar': '' }))
		);
	};

	/**
	 * Accessible menu button: Enter/Space/click opens, arrows move, Escape closes and
	 * returns focus, a click elsewhere closes. Calls onSelect(value) for enabled items.
	 */
	ui.dropdown = function (root, onSelect) {
		var toggle = root.querySelector('[data-om-menu-toggle]');
		var menu = root.querySelector('.om-menu');

		function items() {
			return Array.prototype.slice.call(menu.querySelectorAll('button.om-menu__item'));
		}

		function set(open) {
			menu.hidden = !open;
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open && items()[0]) {
				items()[0].focus();
			}
		}

		toggle.addEventListener('click', function (e) {
			e.stopPropagation();
			set(menu.hidden);
		});
		d.addEventListener('click', function (e) {
			if (!root.contains(e.target)) {
				set(false);
			}
		});
		root.addEventListener('keydown', function (e) {
			if ('Escape' === e.key && !menu.hidden) {
				e.stopPropagation();
				set(false);
				toggle.focus();
			}
			if (('ArrowDown' === e.key || 'ArrowUp' === e.key) && !menu.hidden) {
				e.preventDefault();
				var list = items();
				var i = list.indexOf(d.activeElement);
				i = 'ArrowDown' === e.key ? (i + 1) % list.length : (i - 1 + list.length) % list.length;
				list[i].focus();
			}
		});
		menu.addEventListener('click', function (e) {
			var item = e.target.closest('[data-om-target]');
			if (item) {
				e.stopPropagation();
				set(false);
				onSelect(item.getAttribute('data-om-target'));
			}
		});

		return { close: function () { set(false); } };
	};

	/** Warns before the tab is closed while work is in flight. */
	var guard = function (e) {
		e.preventDefault();
		e.returnValue = '';
	};
	ui.guardUnload = function (on) {
		w[on ? 'addEventListener' : 'removeEventListener']('beforeunload', guard);
	};
})(window, document);
