/**
 * Talks to the plugin's endpoints.
 *
 * REST is tried first. Hosts and security plugins that block /wp-json/ are detected
 * (HTML instead of JSON, or a core "rest_*" error) and the same call is repeated
 * through admin-ajax, which the server maps to the identical controllers. The choice
 * is remembered for the session.
 */
(function (w) {
	'use strict';

	var OM = (w.OM = w.OM || {});
	var cfg = (w.MigrateXBoot && w.MigrateXBoot.config) || {};
	var STORE_KEY = 'migratex.transport';

	function ApiError(code, message, status, retry) {
		this.name = 'ApiError';
		this.code = code;
		this.message = message;
		this.status = status;
		this.retry = !!retry;
	}
	ApiError.prototype = Object.create(Error.prototype);

	var transport = 'rest';
	try {
		transport = w.sessionStorage.getItem(STORE_KEY) === 'ajax' ? 'ajax' : 'rest';
	} catch (e) {
		/* Storage can be blocked; REST first is a fine default. */
	}

	function rememberTransport(value) {
		transport = value;
		try {
			w.sessionStorage.setItem(STORE_KEY, value);
		} catch (e) {
			/* ignore */
		}
	}

	function buildUrl(route, query, which) {
		var url;

		if ('rest' === which) {
			url = new URL(cfg.restUrl, w.location.href);
			if (url.searchParams.has('rest_route')) {
				// Plain permalinks: the route lives in ?rest_route=/migratex/v1/...
				url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/?$/, '/') + route);
			} else {
				url.pathname = url.pathname.replace(/\/?$/, '/') + route;
			}
		} else {
			url = new URL(cfg.ajaxUrl, w.location.href);
			url.searchParams.set('action', cfg.ajaxPrefix + route.replace(/\//g, '_'));
			// admin-ajax is checked with check_ajax_referer(), which looks for the token in the request, not in a header.
			url.searchParams.set('_wpnonce', cfg.ajaxNonce || '');
		}

		Object.keys(query || {}).forEach(function (key) {
			url.searchParams.set(key, query[key]);
		});

		return url.toString();
	}

	function buildInit(opts, which) {
		var headers = Object.assign({ 'X-WP-Nonce': cfg.nonce, Accept: 'application/json' }, opts.headers || {});
		var init = { method: 'POST', credentials: 'same-origin', headers: headers, signal: opts.signal };

		if (opts.body !== undefined) {
			headers['Content-Type'] = 'application/octet-stream';
			init.body = opts.body;
		} else if ('rest' === which) {
			headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(opts.params || {});
		} else {
			init.body = new URLSearchParams(opts.params || {});
		}

		return init;
	}

	/**
	 * A reply that means "REST itself is unavailable here", as opposed to one of our
	 * own errors. Our codes all start with "om_"; core's start with "rest_".
	 */
	function restUnavailable(data, res) {
		if (!data) {
			return true;
		}
		return typeof data.code === 'string' && 0 === data.code.indexOf('rest_') && res.status !== 200;
	}

	async function attempt(route, opts, which) {
		var res;

		try {
			res = await w.fetch(buildUrl(route, opts.query, which), buildInit(opts, which));
		} catch (e) {
			if (e && 'AbortError' === e.name) {
				throw e;
			}
			throw new ApiError('network', 'Network error', 0, true);
		}

		var data = null;
		try {
			data = await res.json();
		} catch (e) {
			data = null;
		}

		return { res: res, data: data };
	}

	/**
	 * @param {string} route e.g. "export/tick"
	 * @param {{params?:Object,query?:Object,headers?:Object,body?:ArrayBuffer|Blob,signal?:AbortSignal}} opts
	 * @return {Promise<Object>} The decoded success envelope.
	 * @throws {ApiError}
	 */
	async function call(route, opts) {
		opts = opts || {};
		var result = await attempt(route, opts, transport);

		if ('rest' === transport && restUnavailable(result.data, result.res)) {
			rememberTransport('ajax');
			result = await attempt(route, opts, 'ajax');
		}

		var data = result.data;
		var res = result.res;

		if (!data) {
			throw new ApiError('bad_response', 'The server returned an unexpected response (HTTP ' + res.status + ').', res.status, res.status >= 500);
		}

		if (res.ok && false !== data.ok) {
			return data;
		}

		// Our envelope: { ok:false, error:{code,message}, next:{action} }. Core's: { code, message }.
		var error = data.error || data;
		var retry = (data.next && 'retry' === data.next.action) || res.status >= 500 || 429 === res.status;
		throw new ApiError(error.code || 'error', error.message || 'Request failed.', res.status, retry);
	}

	OM.api = { call: call, ApiError: ApiError, config: cfg };

	/**
	 * Starts a backup download through the authenticated download endpoint (login, capability and nonce
	 * are checked by the server; the URL is the one the page already carries). Resolves once the click is made.
	 *
	 * @param {string} file Backup file name (unused: kept so callers read the same).
	 * @param {string} url  The authenticated PHP download URL.
	 */
	OM.downloadBackup = function (file, url) {
		var a = document.createElement('a');
		a.href = url;
		a.download = '';
		a.rel = 'noopener';
		document.body.appendChild(a);
		a.click();
		a.remove();

		return Promise.resolve();
	};
})(window);
