(function (window, document) {
	'use strict';

	/*
	 * Internal search adapter (5.98).
	 *
	 * A normal WordPress search navigates to a page and is recorded by the PHP
	 * MySearch path.  The requests below do not navigate, so they are sent as a
	 * short-lived virtual visit through the existing tracker.  That preserves
	 * the site's normal UID, consent checks, and site_search/Internal Search
	 * storage without adding a second event transport.
	 */
	var maximumTermLength = 255;
	var dedupeWindow = 1000;
	var pending = [];
	var pendingTimer = null;
	var pendingAttempts = 0;
	var recent = [];

	function trim(value) {
		return value === null || value === undefined ? '' : String(value).replace(/^\s+|\s+$/g, '');
	}

	function decode(value) {
		value = String(value === undefined || value === null ? '' : value).replace(/\+/g, ' ');
		try { return decodeURIComponent(value); } catch (ignore) { return value; }
	}

	function normalizeTerm(value) {
		value = trim(decode(value)).replace(/[\u0000-\u001f\u007f]/g, '').replace(/\s+/g, ' ');
		if (!value || value.length > maximumTermLength) return '';
		if (/(?:^|\s)(?:https?:\/\/|ftp:\/\/|www\.|mailto:|tel:)/i.test(value) || /\S+@\S+/.test(value)) return '';
		return value;
	}

	function parseUrl(raw) {
		var value = trim(raw), hash, query, question, path;
		if (!value) return { path: '', params: {} };
		hash = value.indexOf('#');
		if (hash >= 0) value = value.substr(0, hash);
		question = value.indexOf('?');
		if (question < 0) return { path: value.toLowerCase(), params: {} };
		path = value.substr(0, question).toLowerCase();
		query = value.substr(question + 1);
		return { path: path, params: parsePairs(query) };
	}

	function parsePairs(raw) {
		var result = {}, parts = String(raw || '').split('&'), i, part, equals, key, value;
		for (i = 0; i < parts.length; i++) {
			part = parts[i];
			if (!part) continue;
			equals = part.indexOf('=');
			key = decode(equals < 0 ? part : part.substr(0, equals)).toLowerCase();
			value = equals < 0 ? '' : decode(part.substr(equals + 1));
			if (key) result[key] = value;
		}
		return result;
	}

	function parseBody(body) {
		var value = trim(body), parsed;
		if (!value) return {};
		if (value.charAt(0) === '{') {
			try {
				parsed = JSON.parse(value);
				if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) return parsed;
			} catch (ignore) {}
		}
		return parsePairs(value);
	}

	function merge(left, right) {
		var result = {}, key;
		for (key in left) if (Object.prototype.hasOwnProperty.call(left, key)) result[key] = left[key];
		for (key in right) if (Object.prototype.hasOwnProperty.call(right, key)) result[key] = right[key];
		return result;
	}

	function valueFor(params, keys) {
		var i, key, value;
		for (i = 0; i < keys.length; i++) {
			key = keys[i];
			value = params[key];
			if (value !== undefined && value !== null && trim(value) !== '') return value;
		}
		return '';
	}

	function lower(value) {
		return trim(value).toLowerCase();
	}

	function endpointInfo(url, body) {
		var parsed = parseUrl(url), params = merge(parsed.params, parseBody(body)), rest = lower(params.rest_route), action = lower(params.action || params['wc-ajax'] || ''), path = parsed.path, ajax, isWordPressRest, isWooProducts, isSearchLike;
		if (rest) path += '/' + rest;
		isWordPressRest = /(?:^|\/)wp-json\/wp\/v\d+\/search(?:\/|$)/.test(path) || /(?:^|\/)wp\/v\d+\/search(?:\/|$)/.test(path);
		isWooProducts = /(?:^|\/)wc\/store\/v\d+\/products(?:\/|$)/.test(path) || /(?:^|\/)wc\/store\/v\d+\/products(?:\/|$)/.test(rest);
		ajax = /(?:admin-ajax\.php|wc-ajax(?:\.php)?)(?:\/|$)/.test(path) || !!params['wc-ajax'];
		isSearchLike = /(search|autocomplete|suggest|json[_-]?search|product[_-]?search|live[_-]?search)/.test(action + ' ' + path);
		if (!isWordPressRest && !isWooProducts && !(ajax && isSearchLike)) return null;
		return {
			term: normalizeTerm(valueFor(params, isWordPressRest ? ['search'] : ['search', 'q', 'query', 'term', 'keyword', 'keywords', 's'])),
			source: isWordPressRest ? 'WordPress REST Search' : (isWooProducts ? 'WooCommerce Store Search' : 'WordPress AJAX Search')
		};
	}

	function currentPath() {
		try { return lower(window.location && window.location.pathname); } catch (ignore) { return ''; }
	}

	function wasRecentlySent(term, source) {
		var key = source + '|' + currentPath() + '|' + term, now = new Date().getTime(), i, row;
		for (i = recent.length - 1; i >= 0; i--) {
			row = recent[i];
			if (now - row.time > dedupeWindow) recent.splice(i, 1);
			else if (row.key === key) return true;
		}
		recent.push({ key: key, time: now });
		if (recent.length > 32) recent.shift();
		return false;
	}

	function getTracker() {
		return window.hitsteps && typeof window.hitsteps === 'object' && typeof window.hitsteps.logVisit === 'function' ? window.hitsteps : null;
	}

	function sendNow(term) {
		var hadValue = Object.prototype.hasOwnProperty.call(window, 'MySearch'), previous = window.MySearch, tracker = getTracker();
		if (!tracker) return false;
		window.MySearch = encodeURIComponent(term);
		try {
			tracker.logVisit();
		} catch (ignore) {
			return false;
		} finally {
			try {
				if (hadValue) window.MySearch = previous;
				else delete window.MySearch;
			} catch (ignoreRestore) { window.MySearch = hadValue ? previous : ''; }
		}
		return true;
	}

	function scheduleDrain() {
		if (pendingTimer !== null || !pending.length) return;
		pendingTimer = setTimeout(function () {
			var item = pending.shift();
			pendingTimer = null;
			if (item && new Date().getTime() - item.time < 15000 && !sendNow(item.term)) {
				if (pendingAttempts++ < 100) {
					pending.unshift(item);
					scheduleDrain();
				}
			} else pendingAttempts = 0;
			if (pending.length) scheduleDrain();
		}, 100);
	}

	function record(term, source) {
		term = normalizeTerm(term);
		if (!term || wasRecentlySent(term, source)) return false;
		if (sendNow(term)) return true;
		if (pending.length < 8) pending.push({ term: term, time: new Date().getTime() });
		scheduleDrain();
		return false;
	}

	function inspect(url, body) {
		var info = endpointInfo(url, body);
		return info && info.term ? record(info.term, info.source) : false;
	}

	function installFetch() {
		var original = window.fetch;
		if (typeof original !== 'function') return;
		try {
			window.fetch = function (input, init) {
				var url = typeof input === 'string' ? input : (input && input.url ? input.url : ''), body = init && init.body !== undefined ? init.body : (input && input.body !== undefined ? input.body : ''), result;
				try { result = original.apply(this, arguments); } catch (error) { throw error; }
				if (result && typeof result.then === 'function') {
					return result.then(function (response) {
						if (!response || response.ok !== false) inspect(url, body);
						return response;
					});
				}
				inspect(url, body);
				return result;
			};
		} catch (ignore) {}
	}

	function installXHR() {
		var constructor = window.XMLHttpRequest, prototype, originalOpen, originalSend;
		if (!constructor || !constructor.prototype) return;
		prototype = constructor.prototype;
		originalOpen = prototype.open;
		originalSend = prototype.send;
		if (typeof originalOpen !== 'function' || typeof originalSend !== 'function') return;
		try {
			prototype.open = function (method, url) {
				this._hitstepsSearchUrl = url || '';
				return originalOpen.apply(this, arguments);
			};
			prototype.send = function (body) {
				var request = this, handler = function () {
					var status = request.status;
					if (status === undefined || (status >= 200 && status < 400)) inspect(request._hitstepsSearchUrl || '', body);
				};
				if (typeof this.addEventListener === 'function') this.addEventListener('load', handler);
				else this.onload = handler;
				return originalSend.apply(this, arguments);
			};
		} catch (ignore) {}
	}

	installFetch();
	installXHR();
	/* A tiny public marker helps site owners and integration tests identify the
	 * adapter without exposing search terms or request data. */
	window.hitstepsWordPressSearch = { version: '5.98' };
})(window, document);
