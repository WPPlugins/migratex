/**
 * Custom dropdown for every `select.om-select`.
 *
 * The browser draws the popup of a native <select> itself (blue highlight, system fonts) and CSS cannot
 * reach it. So each select is paired with a button and a listbox that we style. The real <select> stays
 * in the page, invisible but still laid out: it keeps the value, takes part in form posts and `change`
 * listeners, and gives the control its width (the widest option), so nothing that reads it breaks.
 *
 *   .om-select-wrap        existing wrapper, now also `.is-enhanced`
 *     select.om-select     the real control (hidden, aria-hidden, out of the tab order)
 *     .om-custom-select    container
 *       button.om-select-trigger   shows the chosen label and a chevron
 *       ul.om-select-dropdown      the listbox
 *         li.om-select-item       one per <option>
 *
 * `.is-keyboard` on the container marks keyboard use, so the highlighted item is drawn only then (a mouse
 * user sees the selected item in its own colours, and the hovered one follows the pointer).
 *
 * Keyboard (focus stays on the button; the highlighted item is announced with aria-activedescendant):
 * Up/Down/Home/End move, Enter/Space choose or open, Escape closes, typing jumps to a label.
 *
 * Public: OM.select.init(root), OM.select.refresh(select) after changing a select from script,
 * OM.select.closeAll().
 */
(function (w, d) {
	'use strict';

	var OM = (w.OM = w.OM || {});
	var SVG_NS = 'http://www.w3.org/2000/svg';
	var TYPEAHEAD_MS = 600;

	var uid = 0;
	var current = null; // the instance whose list is open; only one can be at a time

	function icon(className, path) {
		var svg = d.createElementNS(SVG_NS, 'svg');
		var p = d.createElementNS(SVG_NS, 'path');
		svg.setAttribute('class', className);
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('fill', 'none');
		svg.setAttribute('stroke', 'currentColor');
		svg.setAttribute('stroke-width', '2');
		svg.setAttribute('stroke-linecap', 'round');
		svg.setAttribute('stroke-linejoin', 'round');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('focusable', 'false');
		p.setAttribute('d', path);
		svg.appendChild(p);
		return svg;
	}

	function make(tag, className, attrs) {
		var node = d.createElement(tag);
		node.className = className;
		Object.keys(attrs || {}).forEach(function (key) {
			node.setAttribute(key, attrs[key]);
		});
		return node;
	}

	function closeAll() {
		if (current) {
			current.close(false);
		}
	}

	function enhance(select) {
		if (select.__omSelect) {
			return select.__omSelect;
		}
		if (select.multiple || select.size > 1) {
			return null; // a list box has no popup to restyle
		}

		var prefix = 'om-select-' + ++uid;
		var wrap = select.parentNode;
		if (!wrap.classList || !wrap.classList.contains('om-select-wrap')) {
			var made = make('span', 'om-select-wrap');
			wrap.insertBefore(made, select);
			made.appendChild(select);
			wrap = made;
		}

		// The old arrow is replaced by the trigger's own.
		Array.prototype.forEach.call(wrap.querySelectorAll('.om-select-wrap__icon'), function (old) {
			old.parentNode.removeChild(old);
		});

		var root = make('div', 'om-custom-select');
		var trigger = make('button', 'om-select-trigger', {
			type: 'button',
			role: 'combobox',
			'aria-haspopup': 'listbox',
			'aria-expanded': 'false',
			'aria-controls': prefix + '-list'
		});
		var text = make('span', 'om-select-trigger__text');
		var list = make('ul', 'om-select-dropdown', { id: prefix + '-list', role: 'listbox', tabindex: '-1' });
		var items = [];
		var active = -1;
		var typed = '';
		var typedTimer = 0;

		// The button is named like the select was: by its <label>, or by its aria-label.
		var labelIds = [];
		Array.prototype.forEach.call(select.labels || [], function (label) {
			if (!label.id) {
				label.id = prefix + '-label-' + labelIds.length;
			}
			labelIds.push(label.id);
		});
		if (select.getAttribute('aria-label')) {
			trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
		} else if (labelIds.length) {
			trigger.setAttribute('aria-labelledby', labelIds.join(' '));
		}

		trigger.appendChild(text);
		trigger.appendChild(icon('om-select-trigger__icon', 'M6 9l6 6 6-6'));
		root.appendChild(trigger);
		root.appendChild(list);
		select.parentNode.insertBefore(root, select.nextSibling);

		select.setAttribute('aria-hidden', 'true');
		select.setAttribute('tabindex', '-1');
		wrap.classList.add('is-enhanced');

		/* ---------- state ---------- */

		function isOpen() {
			return root.classList.contains('is-open');
		}

		/** Rebuilds the items from the <option>s. Item n is option n. */
		function build() {
			list.textContent = '';
			items = Array.prototype.map.call(select.options, function (option, i) {
				var item = make('li', 'om-select-item', { id: prefix + '-opt-' + i, role: 'option', 'data-value': option.value });
				item.appendChild(make('span', 'om-select-item__text'));
				item.firstChild.textContent = option.text;
				item.appendChild(icon('om-select-item__check', 'M20 6L9 17l-5-5'));
				if (option.disabled) {
					item.setAttribute('aria-disabled', 'true');
					item.classList.add('is-disabled');
				}
				list.appendChild(item);
				return item;
			});
			active = -1;
			sync();
		}

		/** Makes the button and the list show what the <select> holds. */
		function sync() {
			var chosen = select.selectedIndex;
			text.textContent = chosen >= 0 ? select.options[chosen].text.trim() : '';
			items.forEach(function (item, i) {
				item.classList.toggle('is-selected', i === chosen);
				item.setAttribute('aria-selected', i === chosen ? 'true' : 'false');
			});
			trigger.disabled = select.disabled;
		}

		function setActive(i, scroll) {
			if (active >= 0 && items[active]) {
				items[active].classList.remove('is-active');
			}
			active = i;
			if (i < 0 || !items[i]) {
				trigger.removeAttribute('aria-activedescendant');
				return;
			}
			items[i].classList.add('is-active');
			trigger.setAttribute('aria-activedescendant', items[i].id);
			if (scroll) {
				var top = items[i].offsetTop;
				var bottom = top + items[i].offsetHeight;
				if (0 === i) {
					list.scrollTop = 0;
				} else if (top < list.scrollTop) {
					list.scrollTop = top;
				} else if (bottom > list.scrollTop + list.clientHeight) {
					list.scrollTop = bottom - list.clientHeight + 4; // + the list's bottom padding
				}
			}
		}

		/** Next enabled item from `from` in direction `step`; stays put at either end. */
		function find(from, step) {
			for (var i = from; i >= 0 && i < items.length; i += step) {
				if (!select.options[i].disabled) {
					return i;
				}
			}
			return -1;
		}

		function move(step) {
			var next = find(active < 0 ? (step > 0 ? 0 : items.length - 1) : active + step, step);
			if (next >= 0) {
				setActive(next, true);
			}
		}

		/** Opens downward, or upward when the page below the button is too short for the list. */
		function place() {
			root.classList.remove('om-custom-select--up');
			var rect = trigger.getBoundingClientRect();
			var need = Math.min(list.scrollHeight, 240) + 8;
			var below = w.innerHeight - rect.bottom;
			root.classList.toggle('om-custom-select--up', below < need && rect.top > below);
		}

		function open() {
			if (isOpen() || trigger.disabled || !items.length) {
				return;
			}
			closeAll();
			place();
			root.classList.add('is-open');
			trigger.setAttribute('aria-expanded', 'true');
			current = api;
			setActive(select.selectedIndex, true);
		}

		function close(refocus) {
			if (!isOpen()) {
				return;
			}
			root.classList.remove('is-open');
			trigger.setAttribute('aria-expanded', 'false');
			setActive(-1, false);
			if (current === api) {
				current = null;
			}
			if (refocus) {
				trigger.focus();
			}
		}

		function choose(i) {
			if (i < 0 || !items[i] || select.options[i].disabled) {
				return;
			}
			var changed = select.selectedIndex !== i;
			select.selectedIndex = i;
			sync();
			close(true);
			if (changed) {
				// Bubbling matters: forms listen for `change` on the form itself.
				select.dispatchEvent(new Event('input', { bubbles: true }));
				select.dispatchEvent(new Event('change', { bubbles: true }));
			}
		}

		/** Typing "3" then "0" jumps to the first label starting "30". */
		function typeahead(key) {
			w.clearTimeout(typedTimer);
			typed += key.toLowerCase();
			typedTimer = w.setTimeout(function () {
				typed = '';
			}, TYPEAHEAD_MS);
			// A first key looks after the highlighted item, so repeating a letter walks through its matches.
			var start = 1 === typed.length ? active + 1 : Math.max(active, 0);
			for (var n = 0; n < items.length; n++) {
				var i = (start + n) % items.length;
				if (!select.options[i].disabled && 0 === select.options[i].text.trim().toLowerCase().indexOf(typed)) {
					open();
					setActive(i, true);
					return;
				}
			}
		}

		/* ---------- events ---------- */

		trigger.addEventListener('click', function () {
			root.classList.remove('is-keyboard');
			if (isOpen()) {
				close(false);
			} else {
				open();
			}
		});

		trigger.addEventListener('keydown', function (e) {
			if (e.altKey || e.ctrlKey || e.metaKey) {
				return;
			}
			root.classList.add('is-keyboard');
			switch (e.key) {
				case 'ArrowDown':
				case 'ArrowUp':
					e.preventDefault();
					if (isOpen()) {
						move('ArrowDown' === e.key ? 1 : -1);
					} else {
						open();
					}
					break;
				case 'Home':
				case 'End':
					e.preventDefault();
					open();
					setActive(find('Home' === e.key ? 0 : items.length - 1, 'Home' === e.key ? 1 : -1), true);
					break;
				case 'Enter':
				case ' ':
					e.preventDefault();
					if (' ' === e.key && typed) {
						typeahead(' ');
					} else if (isOpen()) {
						choose(active);
					} else {
						open();
					}
					break;
				case 'Tab':
					close(false);
					break;
				default:
					if (1 === e.key.length) {
						e.preventDefault();
						typeahead(e.key);
					}
			}
		});

		// Space would also click the button on keyup, which would open the list again after choosing with it.
		trigger.addEventListener('keyup', function (e) {
			if (' ' === e.key) {
				e.preventDefault();
			}
		});

		trigger.addEventListener('blur', function (e) {
			if (!e.relatedTarget || !root.contains(e.relatedTarget)) {
				close(false);
			}
		});

		// The list never takes focus from the button, so a click on it (or its scrollbar) does not blur.
		list.addEventListener('mousedown', function (e) {
			e.preventDefault();
		});

		list.addEventListener('click', function (e) {
			var item = e.target.closest ? e.target.closest('.om-select-item') : null;
			if (item && list.contains(item)) {
				choose(items.indexOf(item));
			}
		});

		list.addEventListener('mousemove', function (e) {
			root.classList.remove('is-keyboard');
			var item = e.target.closest ? e.target.closest('.om-select-item') : null;
			var i = item ? items.indexOf(item) : -1;
			if (i >= 0 && i !== active && !select.options[i].disabled) {
				setActive(i, false);
			}
		});

		// Whatever moves the real control (a label click, a script, a reset) is followed.
		select.addEventListener('focus', function () {
			trigger.focus();
		});
		select.addEventListener('change', sync);
		if (select.form) {
			select.form.addEventListener('reset', function () {
				w.setTimeout(sync, 0);
			});
		}
		if (w.MutationObserver) {
			new w.MutationObserver(build).observe(select, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['disabled'] });
		}

		var api = { select: select, root: root, trigger: trigger, close: close, refresh: build };
		select.__omSelect = api;
		build();
		return api;
	}

	function init(scope) {
		Array.prototype.forEach.call((scope || d).querySelectorAll('select.om-select'), enhance);
	}

	// Outside click and Escape close every open list. Escape is taken in the capture phase so that it
	// closes only the list, not a dialog the select happens to sit in.
	d.addEventListener('mousedown', function (e) {
		if (current && !current.root.contains(e.target)) {
			closeAll();
		}
	});

	d.addEventListener(
		'keydown',
		function (e) {
			if ('Escape' === e.key && current) {
				e.stopPropagation();
				current.close(true);
			}
		},
		true
	);

	w.addEventListener('resize', function () {
		closeAll();
	});

	OM.select = {
		init: init,
		enhance: enhance,
		refresh: function (select) {
			if (select && select.__omSelect) {
				select.__omSelect.refresh();
			}
		},
		closeAll: closeAll
	};

	if ('loading' === d.readyState) {
		d.addEventListener('DOMContentLoaded', function () {
			init();
		});
	} else {
		init();
	}
})(window, document);
