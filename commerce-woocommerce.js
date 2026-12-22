(function (window, document) {
	'use strict';

	/*
	 * WooCommerce browser Commerce adapter (5.98).
	 *
	 * Woo's Store API is the canonical cart read for Blocks and current
	 * WooCommerce. Classic themes still emit jQuery cart events, so those are
	 * used as a prompt to refresh the same Store API snapshot. The snapshot is
	 * kept in sessionStorage only as a diff cursor; no customer or checkout
	 * fields are stored or sent here.
	 */
	var config = window.hitstepsWooCommerce || {};
	var storageNamespace = boundedId(config.storageNamespace, 64);
	var storageSuffix = storageNamespace ? '_' + storageNamespace : '';
	var cartStorageKey = '_HS_woo_cart_v1' + storageSuffix;
	var cartReferenceKey = '_HS_woo_cart_reference_v1' + storageSuffix;
	var checkoutReferenceKey = '_HS_woo_checkout_reference_v1' + storageSuffix;
	var completedCheckoutKey = '_HS_woo_completed_checkout_v1' + storageSuffix;
	var purchaseStoragePrefix = '_HS_woo_purchase_' + (storageNamespace ? storageNamespace + '_' : '');
	var snapshot = null;
	var syncing = false;
	var syncAgain = false;
	var started = false;
	var cartViewed = false;
	var listViewed = false;
	var productViewed = false;
	var selectedVariation = null;
	var checkoutStarted = false;
	var checkoutSteps = {};
	var explicitAdds = {};
	var explicitRemoves = {};
	var originalFetch = null;
	var syncTimer = null;
	var lastStoreSignature = '';

	function trim(value) {
		return value === null || value === undefined ? '' : String(value).replace(/^\s+|\s+$/g, '');
	}

	function boundedText(value, maximum) {
		value = trim(value).replace(/[\u0000-\u001f\u007f-\u009f]/g, '');
		if (!value || /(?:https?:\/\/|www\.|mailto:|tel:)/i.test(value) || /\S+@\S+/.test(value)) return '';
		var out = '', bytes = 0, i, character, size;
		for (i = 0; i < value.length; i++) {
			character = value.charAt(i);
			if (/[\ud800-\udbff]/.test(character) && i + 1 < value.length && /[\udc00-\udfff]/.test(value.charAt(i + 1))) character += value.charAt(++i);
			try { size = unescape(encodeURIComponent(character)).length; } catch (ignore) { continue; }
			if (bytes + size > maximum) break;
			out += character; bytes += size;
		}
		return out;
	}

	function boundedId(value, maximum) {
		value = trim(value);
		if (!value || value.length > maximum || !/^[#A-Za-z0-9][#A-Za-z0-9._:/#-]*$/.test(value)) return '';
		return value;
	}

	function storageGet(key) {
		try { return window.sessionStorage.getItem(key) || ''; } catch (ignore) { return ''; }
	}

	function storageSet(key, value) {
		try { window.sessionStorage.setItem(key, value); } catch (ignore) {}
	}

	function randomReference(prefix) {
		var random = '', bytes, i;
		try {
			if (window.crypto && window.crypto.getRandomValues) {
				bytes = new Uint8Array(12);
				window.crypto.getRandomValues(bytes);
				for (i = 0; i < bytes.length; i++) random += ('0' + bytes[i].toString(16)).slice(-2);
			}
		} catch (ignore) {}
		if (!random) random = String(new Date().getTime()) + '_' + Math.random().toString(36).substr(2);
		return prefix + '_' + random.substr(0, 64);
	}

	function cartReference() {
		var value = boundedId(storageGet(cartReferenceKey), 191);
		if (!value) {
			value = randomReference('woo_cart');
			storageSet(cartReferenceKey, value);
		}
		return value;
	}

	function checkoutReference() {
		// Use Woo's session-bound reference for both behavior and order linkage.
		// An independent browser reference cannot match the provider snapshot.
		var configured = window.hitstepsCommerceWoo || {};
		var field = document.getElementById ? document.getElementById('_hs_commerce_checkout_ref') : null;
		var serverReference = boundedId(configured.checkoutReference || (field && field.value), 191);
		if (serverReference) {
			storageSet(checkoutReferenceKey, serverReference);
			return serverReference;
		}
		var value = boundedId(storageGet(checkoutReferenceKey), 191);
		if (!value) {
			value = randomReference('woo_checkout');
			storageSet(checkoutReferenceKey, value);
		}
		return value;
	}

	function resetJourney() {
		storageSet('_HS_commerce_journey_v1', randomReference('journey'));
		storageSet(cartReferenceKey, randomReference('woo_cart'));
		storageSet(cartStorageKey, '');
		snapshot = null;
		if (window.hitstepsWooCommerceBridge && typeof window.hitstepsWooCommerceBridge.refreshCheckoutLinkage === 'function') window.hitstepsWooCommerceBridge.refreshCheckoutLinkage();
	}

	function prepareCheckoutJourney() {
		if (!config.isCheckout || config.isOrderReceived) return;
		var previous = boundedId(storageGet(checkoutReferenceKey), 191), current = checkoutReference();
		if (previous && current !== previous && storageGet(completedCheckoutKey) !== previous) resetJourney();
	}

	function tracker() {
		return window.hitsteps && typeof window.hitsteps === 'object' ? window.hitsteps : null;
	}

	function decimalFromMinor(value, minor) {
		var digits = trim(value), places = parseInt(minor, 10), whole, fraction;
		if (!/^\d+$/.test(digits) || isNaN(places) || places < 0 || places > 6) return '';
		if (places === 0) return digits.replace(/^0+(?=\d)/, '');
		while (digits.length <= places) digits = '0' + digits;
		whole = digits.substr(0, digits.length - places).replace(/^0+(?=\d)/, '');
		fraction = digits.substr(digits.length - places).replace(/0+$/, '');
		return whole + (fraction ? '.' + fraction : '');
	}

	function amountFromPrices(prices, field) {
		var raw = prices && prices.raw_prices && prices.raw_prices[field];
		if (raw !== undefined && raw !== null) return decimalFromMinor(raw, prices.raw_prices.precision);
		return prices ? decimalFromMinor(prices[field], prices.currency_minor_unit) : '';
	}

	function amountFromTotals(totals, field) {
		return totals ? decimalFromMinor(totals[field], totals.currency_minor_unit) : '';
	}

	function catalogProduct(productId) {
		var configured = config.product;
		if (configured && String(configured.product_id) === String(productId)) return configured;
		return null;
	}

	function normalizeProduct(raw, quantityOverride) {
		var source = raw || {}, productId = boundedId(source.product_id !== undefined ? source.product_id : source.id, 191);
		var name = boundedText(source.name, 255), item, quantity, currency, unit, total, catalog, variantValue;
		var identity = source.extensions && source.extensions['hitsteps-commerce'];
		if (identity && boundedId(identity.product_id, 191)) productId = boundedId(identity.product_id, 191);
		if (!productId || !name) {
			catalog = catalogProduct(productId);
			if (catalog) {
				if (!name) name = boundedText(catalog.name, 255);
				if (!productId) productId = boundedId(catalog.product_id, 191);
			}
		}
		if (!productId || !name) return null;
		item = { product_id: productId, name: name };
		variantValue = source.variant_id !== undefined && source.variant_id !== null ? source.variant_id : (source.variation_id !== undefined && source.variation_id !== null ? source.variation_id : source.variationId);
		if (identity && boundedId(identity.variant_id, 191)) variantValue = identity.variant_id;
		if (variantValue !== undefined && variantValue !== null) {
			var variant = boundedId(variantValue, 191);
			if (variant) item.variant_id = variant;
		}
		if (source.sku !== undefined && source.sku !== null) {
			var sku = boundedId(source.sku, 128);
			if (sku && /^[A-Za-z0-9]/.test(sku)) item.sku = sku;
		}
		if (source.category !== undefined && source.category !== null) {
			var category = boundedText(source.category, 255);
			if (category) item.category = category;
		}
		if (!item.category && Array.isArray(source.categories)) {
			var categoryNames = [], categoryEntry, categoryName;
			for (var categoryIndex = 0; categoryIndex < source.categories.length && categoryNames.length < 3; categoryIndex++) {
				categoryEntry = source.categories[categoryIndex] || {};
				categoryName = boundedText(categoryEntry.name !== undefined ? categoryEntry.name : categoryEntry, 80);
				if (categoryName) categoryNames.push(categoryName);
			}
			if (categoryNames.length) item.category = boundedText(categoryNames.join(' / '), 255);
		}
		if (!item.sku && catalog && catalog.sku) {
			var catalogSku = boundedId(catalog.sku, 128);
			if (catalogSku && /^[A-Za-z0-9]/.test(catalogSku)) item.sku = catalogSku;
		}
		if (!item.category && catalog && catalog.category) item.category = boundedText(catalog.category, 255) || undefined;
		quantity = quantityOverride !== undefined ? quantityOverride : source.quantity;
		quantity = trim(quantity === undefined || quantity === null ? '1' : quantity);
		if (/^(?:0|0\.0+)$/.test(quantity) || !/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/.test(quantity)) quantity = '1';
		item.quantity = quantity;
		currency = boundedText(source.currency || (source.prices && source.prices.currency_code) || config.currency, 3).toUpperCase();
		if (/^[A-Z]{3}$/.test(currency)) {
			unit = source.unit_amount !== undefined ? trim(source.unit_amount) : amountFromPrices(source.prices, 'price');
			total = source.line_total !== undefined ? trim(source.line_total) : amountFromTotals(source.totals, 'line_total');
			if (/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/.test(unit)) {
				item.currency = currency;
				item.unit_amount = unit;
				if (/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/.test(total)) item.line_total = total;
			}
		}
		return item;
	}

	function itemKey(raw, item) {
		var key = boundedId(raw && raw.key, 191);
		return key || item.product_id + ':' + (item.variant_id || '0');
	}

	function itemIdentity(item) {
		return item ? item.product_id + ':' + (item.variant_id || '0') : '';
	}

	function markExplicit(map, item) {
		var identity = itemIdentity(item), now = new Date().getTime(), key;
		for (key in map) {
			if (Object.prototype.hasOwnProperty.call(map, key) && Number(map[key]) < now) delete map[key];
		}
		if (identity) map[identity] = now + 5000;
	}

	function explicitPending(map, item) {
		var identity = itemIdentity(item), expires = identity ? Number(map[identity]) : 0;
		if (expires >= new Date().getTime()) return true;
		if (identity) delete map[identity];
		return false;
	}

	function snapshotFromCart(data) {
		var rows = data && Array.isArray(data.items) ? data.items : [], out = { items: [], map: {} }, i, item, key;
		for (i = 0; i < rows.length && i < 50; i++) {
			item = normalizeProduct(rows[i]);
			if (!item) continue;
			key = itemKey(rows[i], item);
			if (out.map[key]) continue;
			out.map[key] = { item: item, quantity: item.quantity };
			out.items.push({ key: key, item: item });
		}
		return out;
	}

	function loadStoredSnapshot() {
		var value = storageGet(cartStorageKey), parsed, out = { items: [], map: {} }, i, row, item, key;
		if (!value) return null;
		try { parsed = JSON.parse(value); } catch (ignore) { return null; }
		if (!Array.isArray(parsed)) return null;
		for (i = 0; i < parsed.length && i < 50; i++) {
			row = parsed[i] || {};
			item = normalizeProduct(row.item || row);
			key = boundedId(row.key, 191);
			if (!item || !key || out.map[key]) continue;
			out.map[key] = { item: item, quantity: item.quantity };
			out.items.push({ key: key, item: item });
		}
		return out;
	}

	function storeSnapshot(value) {
		var rows = [], i;
		if (!value || !Array.isArray(value.items)) return;
		for (i = 0; i < value.items.length && i < 50; i++) rows.push({ key: value.items[i].key, item: value.items[i].item });
		try { storageSet(cartStorageKey, JSON.stringify(rows)); } catch (ignore) {}
	}

	function fallbackAction(kind, items) {
		var hs = tracker(), item = items && items[0], action, value;
		if (!hs || typeof hs.trackAction !== 'function' || !item) return false;
		action = {
			view: 'woocommerce_cart_viewed', add: 'woocommerce_cart_item_added',
			remove: 'woocommerce_cart_item_removed', quantity: 'woocommerce_cart_quantity_changed',
			product: 'woocommerce_product_viewed', list: 'woocommerce_product_list_viewed',
			checkout: 'woocommerce_checkout_started', payment: 'woocommerce_payment_submitted',
			purchase: 'woocommerce_purchase_signal'
		}[kind] || '';
		value = item.name + (item.quantity ? ' x' + item.quantity : '');
		if (!action) return false;
		try { return hs.trackAction(action, value.substr(0, 255)) === true; } catch (ignore) { return false; }
	}

	/* Keep cart state as three bounded scalar Dimensions. Product identity and
	 * line details remain in the typed Commerce item payload; a comma-separated
	 * product list would be high-cardinality, mutable, and capped by the
	 * Dimension value limit. The count is total units (not line count), capped
	 * at 999999. The value bucket uses the store currency's client-reported
	 * line totals and is deliberately marked unavailable when any line lacks a
	 * usable total; it is not an authoritative revenue value. */
	function setCartDimensions(items) {
		var hs = tracker(), hasItems = !!(items && items.length), count = 0, total = 0, totalKnown = hasItems, i, item, quantity, lineTotal, bucket, value;
		if (!hs || typeof hs.setDimension !== 'function') return false;
		if (hasItems) {
			for (i = 0; i < items.length; i++) {
				item = items[i] || {};
				quantity = parseFloat(trim(item.quantity));
				if (!isFinite(quantity) || quantity < 0) quantity = 0;
				count += quantity;
				if (count >= 999999) { count = 999999; }
				lineTotal = trim(item.line_total);
				if (!/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/.test(lineTotal)) totalKnown = false;
				else if (totalKnown) {
					total += parseFloat(lineTotal);
					if (!isFinite(total)) totalKnown = false;
				}
			}
			value = Math.round(count * 1000000) / 1000000;
			value = String(value).replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
			bucket = !totalKnown ? 'unavailable' : (total < 50 ? '0-50' : (total < 100 ? '50-100' : (total < 250 ? '100-250' : '250+')));
		} else {
			value = '0';
			bucket = 'empty';
		}
		hs.setDimension('cart_has_items', hasItems ? 'true' : 'false');
		hs.setDimension('cart_item_count', value);
		hs.setDimension('cart_value_bucket', bucket);
		return true;
	}

	function cartOnlyTracker(hs) {
		return !!(hs && typeof hs.commerceCartOnlyEnabled === 'function' && hs.commerceCartOnlyEnabled() === true);
	}

	function sendCart(kind, items) {
		var hs = tracker(), result = false;
		if (!items || !items.length) return false;
		if (cartOnlyTracker(hs)) {
			if (kind !== 'add' || typeof hs.trackAddedToCart !== 'function') return false;
			try { result = hs.trackAddedToCart({ reference: cartReference() }, items); } catch (ignore) { result = false; }
			return !!result;
		}
		if (hs && typeof hs.trackCartChange === 'function') {
			try { result = hs.trackCartChange(kind, { reference: cartReference() }, items); } catch (ignore) { result = false; }
			return !!result;
		}
		return fallbackAction(kind, items);
	}

	function sendProduct(item) {
		var hs = tracker(), result = false;
		if (!item || cartOnlyTracker(hs)) return false;
		if (hs && typeof hs.trackProductView === 'function') {
			try { result = hs.trackProductView(item); } catch (ignore) { result = false; }
			return !!result;
		}
		return fallbackAction('product', [item]);
	}

	function sendList(items) {
		var hs = tracker(), result = false, listReference = boundedId(config.listReference, 191), listName = boundedText(config.listName, 255);
		if (!items || !items.length || !listReference || cartOnlyTracker(hs)) return false;
		if (hs && typeof hs.trackItemListView === 'function') {
			try { result = hs.trackItemListView({ reference: listReference, name: listName || undefined }, items); } catch (ignore) { result = false; }
			return !!result;
		}
		return fallbackAction('list', [items[0]]);
	}

	function sendCheckout(step, items) {
		var hs = tracker(), result = false, ref = checkoutReference();
		if (cartOnlyTracker(hs)) return false;
		if (hs && typeof hs.trackCheckoutStep === 'function') {
			try { result = hs.trackCheckoutStep(step, { reference: ref }, items || []); } catch (ignore) { result = false; }
			return !!result;
		}
		return step === 'start' ? fallbackAction('checkout', items || []) : false;
	}

	function sendPurchase(reference, journeyReference, completedCheckout, checkoutComplete) {
		var hs = tracker(), result = false, alreadySent;
		if (cartOnlyTracker(hs)) return false;
		reference = boundedId(reference, 191);
		if (!reference) return false;
		alreadySent = !!storageGet(purchaseStoragePrefix + reference);
		if (!alreadySent && hs && typeof hs.trackPurchaseSignal === 'function') {
			try { result = hs.trackPurchaseSignal(reference, boundedId(journeyReference, 96) || undefined); } catch (ignore) { result = false; }
		} else if (!alreadySent) result = fallbackAction('purchase', [{ name: reference, quantity: '1' }]);
		if (result || alreadySent) {
			if (result) storageSet(purchaseStoragePrefix + reference, '1');
			completedCheckout = boundedId(completedCheckout, 191);
			// A previous order's thank-you reload must not reset a newer cart.
			if (checkoutComplete === true && completedCheckout && storageGet(checkoutReferenceKey) === completedCheckout && storageGet(completedCheckoutKey) !== completedCheckout) {
				storageSet(completedCheckoutKey, completedCheckout);
				resetJourney();
			}
		}
		return !!result;
	}

	function emitDiff(previous, current) {
		var added = [], removed = [], quantity = [], consumedAdds = {}, consumedRemoves = {}, identity, i, row, old, currentRow;
		if (!previous) return;
		for (i = 0; i < current.items.length; i++) {
			row = current.items[i]; old = previous.map[row.key];
			if (!old) {
				identity = itemIdentity(row.item);
				if (explicitPending(explicitAdds, row.item)) consumedAdds[identity] = true; else added.push(row.item);
			} else if (String(old.quantity) !== String(row.item.quantity)) {
				identity = itemIdentity(row.item);
				if (explicitPending(explicitAdds, row.item)) consumedAdds[identity] = true; else quantity.push(row.item);
			}
		}
		for (i = 0; i < previous.items.length; i++) {
			row = previous.items[i]; currentRow = current.map[row.key];
			if (!currentRow) {
				identity = itemIdentity(row.item);
				if (explicitPending(explicitRemoves, row.item)) consumedRemoves[identity] = true; else removed.push(row.item);
			}
		}
		for (identity in consumedAdds) if (Object.prototype.hasOwnProperty.call(consumedAdds, identity)) delete explicitAdds[identity];
		for (identity in consumedRemoves) if (Object.prototype.hasOwnProperty.call(consumedRemoves, identity)) delete explicitRemoves[identity];
		if (added.length) sendCart('add', added);
		if (!cartOnlyTracker(tracker())) {
			if (removed.length) sendCart('remove', removed);
			if (quantity.length) sendCart('quantity', quantity);
		}
	}

	function fetchCart(done) {
		var endpoint = trim(config.cartEndpoint);
		if (!endpoint || typeof window.fetch !== 'function') { done(null); return; }
		window.fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (response) {
			if (!response || !response.ok) throw new Error('cart_fetch_failed');
			return response.json();
		}).then(function (data) { done(data); }).catch(function () { done(null); });
	}

	function syncCart(reason) {
		if (syncing) { syncAgain = true; return; }
		syncing = true;
		fetchCart(function (data) {
			var current, previous, urlAdd, i, row;
			syncing = false;
		if (data) {
			current = snapshotFromCart(data);
			previous = snapshot || loadStoredSnapshot();
			setCartDimensions(current.items.map(function (entry) { return entry.item; }));
			emitDiff(previous, current);
				if (!previous) {
					urlAdd = boundedId((function () {
						var match = /(?:^|[?&])add-to-cart=([^&#]+)/.exec(String(window.location.href));
						if (!match) return '';
						try { return decodeURIComponent(match[1]); } catch (ignore) { return ''; }
					}()), 191);
					if (urlAdd) for (i = 0; i < current.items.length; i++) {
						row = current.items[i];
						if (row.item.product_id === urlAdd) { sendCart('add', [row.item]); break; }
					}
				}
				snapshot = current;
				storeSnapshot(current);
				if (config.isCart && !cartViewed && current.items.length) {
					cartViewed = sendCart('view', current.items.map(function (entry) { return entry.item; }));
				}
			}
			if (syncAgain) { syncAgain = false; window.setTimeout(function () { syncCart('queued'); }, 50); }
		});
	}

	function scheduleSync(reason) {
		if (syncTimer) window.clearTimeout(syncTimer);
		syncTimer = window.setTimeout(function () {
			syncTimer = null;
			syncCart(reason);
		}, reason === 'initial' ? 200 : 80);
	}

	function productFromButton(button) {
		var node = button, id = '', variantId = '', cartItemKey = '', href = '', quantity = '1', name = '', item, configured, key, match, snapshotRow, title;
		if (!node) return null;
		try {
			id = node.getAttribute('data-product_id') || node.getAttribute('data-product-id') || '';
			if (!id && node.dataset) id = node.dataset.product_id || node.dataset.productId || '';
			variantId = node.getAttribute('data-variation_id') || node.getAttribute('data-variation-id') || '';
			if (!variantId && node.dataset) variantId = node.dataset.variation_id || node.dataset.variationId || '';
			cartItemKey = node.getAttribute('data-cart_item_key') || node.getAttribute('data-cart-item-key') || '';
			if (!cartItemKey && node.dataset) cartItemKey = node.dataset.cart_item_key || node.dataset.cartItemKey || '';
			if (!cartItemKey) {
				href = node.getAttribute('href') || '';
				match = /(?:[?&])remove_item=([^&#]+)/.exec(href);
				if (match) try { cartItemKey = decodeURIComponent(match[1]); } catch (ignoreDecode) { cartItemKey = ''; }
			}
			quantity = node.getAttribute('data-quantity') || node.getAttribute('value') || '1';
		} catch (ignore) {}
		cartItemKey = boundedId(cartItemKey, 191);
		if (cartItemKey && snapshot && snapshot.map && Object.prototype.hasOwnProperty.call(snapshot.map, cartItemKey)) {
			snapshotRow = snapshot.map[cartItemKey];
			if (snapshotRow && snapshotRow.item) {
				configured = {};
				for (key in snapshotRow.item) if (Object.prototype.hasOwnProperty.call(snapshotRow.item, key)) configured[key] = snapshotRow.item[key];
				item = normalizeProduct(configured, configured.quantity || quantity);
				if (item) return item;
			}
		}
		item = catalogProduct(id);
		if (selectedVariation && selectedVariation.product_id === String(id) && selectedVariation.variant_id === String(variantId)) item = selectedVariation;
		if (item) {
			configured = {};
			for (key in item) if (Object.prototype.hasOwnProperty.call(item, key)) configured[key] = item[key];
			if (variantId) configured.variant_id = variantId;
			delete configured.line_total;
			item = normalizeProduct(configured, quantity);
			if (item) return item;
		}
		try {
			title = node.closest ? node.closest('li.product, article.product, .wc-block-grid__product, .type-product') : null;
			if (title) {
				title = title.querySelector('.woocommerce-loop-product__title, .wc-block-grid__product-title, .wp-block-post-title, h2, h3');
				name = title ? boundedText(title.textContent, 255) : '';
			}
		} catch (ignore) {}
		return normalizeProduct({ id: id, variant_id: variantId, name: name }, quantity);
	}

	function variationItem(variation) {
		var base = config.product, item;
		if (!base || !variation) return null;
		item = {};
		for (var key in base) if (Object.prototype.hasOwnProperty.call(base, key)) item[key] = base[key];
		if (variation.variation_id) item.variant_id = String(variation.variation_id);
		if (variation.display_price !== undefined) { item.unit_amount = String(variation.display_price); item.line_total = item.unit_amount; }
		if (variation.currency) item.currency = String(variation.currency);
		return normalizeProduct(item, '1');
	}

	function bindClassicEvents() {
		var $ = window.jQuery;
		if (!$ || !document.body || !$.fn || !$.fn.on) return;
		$(document.body).on('added_to_cart', function (event, fragments, hash, button) {
			var item = productFromButton(button && button[0] ? button[0] : button);
			if (item && sendCart('add', [item])) markExplicit(explicitAdds, item);
			scheduleSync('added_to_cart');
		});
		$(document.body).on('removed_from_cart', function (event, fragments, hash, button) {
			var item = productFromButton(button && button[0] ? button[0] : button);
			if (item && sendCart('remove', [item])) markExplicit(explicitRemoves, item);
			scheduleSync('removed_from_cart');
		});
		$(document.body).on('updated_wc_div updated_cart_totals wc_fragments_refreshed updated_checkout', function () { scheduleSync('woo_updated'); });
		$(document).on('found_variation', 'form.variations_form', function (event, variation) {
			var item = variationItem(variation);
			selectedVariation = item;
			if (item) sendProduct(item);
		});
	}

	function bindStoreApiEvents() {
		if (typeof window.fetch === 'function' && !originalFetch) {
			originalFetch = window.fetch;
			window.fetch = function () {
				var args = arguments, requestUrl = '', requestMethod = 'GET', restRoute;
				try {
					requestUrl = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
					requestMethod = (args[1] && args[1].method) || (args[0] && args[0].method) || 'GET';
					// Plain-permalink WordPress uses an encoded rest_route query.
					restRoute = /(?:[?&])rest_route=([^&#]+)/.exec(requestUrl);
					if (restRoute) requestUrl = decodeURIComponent(restRoute[1]);
				} catch (ignore) {}
				return originalFetch.apply(this, args).then(function (response) {
					if (!/^(?:GET|HEAD)$/i.test(String(requestMethod)) && /\/wc\/store\/v[0-9]+\/cart(?:\/|\?|$)/i.test(requestUrl)) scheduleSync('store_api');
					return response;
				});
			};
		}
		try {
			if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function') {
				window.wp.data.subscribe(function () {
					var select = window.wp.data.select('wc/store/cart'), data = select && typeof select.getCartData === 'function' ? select.getCartData() : null;
					var rows = data && Array.isArray(data.items) ? data.items : [], signature = '', i, row, key;
					for (i = 0; i < rows.length && i < 50; i++) {
						row = rows[i] || {};
						key = boundedId(row.key, 191) || boundedId(row.id, 191) || '';
						signature += key + ':' + trim(row.quantity === undefined ? '' : row.quantity) + ';';
					}
					if (signature !== lastStoreSignature) {
						lastStoreSignature = signature;
						if (data && data.items) scheduleSync('store_subscription');
					}
				});
			}
		} catch (ignore) {}
	}

	function discoverListItems() {
		var cards = document.querySelectorAll ? document.querySelectorAll('li.product, article.product, .wc-block-grid__product, .wp-block-post.type-product') : [], items = [], i, card, link, id, name, item;
		for (i = 0; i < cards.length && items.length < 50; i++) {
			card = cards[i]; link = card.querySelector ? card.querySelector('a[data-product_id], a[data-product-id], a[href*="/product/"]') : null;
			id = link ? (link.getAttribute('data-product_id') || link.getAttribute('data-product-id') || '') : '';
			name = card.querySelector ? card.querySelector('.woocommerce-loop-product__title, .wc-block-grid__product-title, .wp-block-post-title, h2, h3') : null;
			name = name ? boundedText(name.textContent, 255) : '';
			item = normalizeProduct({ id: id, name: name }, '1');
			if (item) items.push(item);
		}
		return items;
	}

	function loadList() {
		var endpoint = trim(config.productsEndpoint), hasConfiguredList = Array.isArray(config.listProducts), configured = hasConfiguredList ? config.listProducts : [], items = [], item, i, url, separator;
		if (!config.isProductList || listViewed) return;
		for (i = 0; i < configured.length && items.length < 50; i++) {
			item = normalizeProduct(configured[i], '1');
			if (item) items.push(item);
		}
		if (hasConfiguredList) {
			if (items.length) listViewed = sendList(items);
			return;
		}
		if (endpoint && typeof window.fetch === 'function') {
			separator = endpoint.indexOf('?') >= 0 ? '&' : '?';
			url = endpoint + separator + 'per_page=50&orderby=menu_order&order=asc';
			window.fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (response) { return response.ok ? response.json() : null; }).then(function (data) {
				var products = data && Array.isArray(data) ? data : [], items = [], i, item, product;
				for (i = 0; i < products.length && items.length < 50; i++) {
					product = products[i];
					item = normalizeProduct({
						id: product.id, name: product.name, sku: product.sku,
						category: product.categories && product.categories.length ? product.categories.map(function (entry) { return entry.name; }).join(' / ') : '',
						prices: product.prices, quantity: '1'
					}, '1');
					if (item) items.push(item);
				}
				if (!items.length) items = discoverListItems();
				if (items.length && sendList(items)) listViewed = true;
			}).catch(function () { var items = discoverListItems(); if (items.length && sendList(items)) listViewed = true; });
		} else {
			var items = discoverListItems();
			if (items.length && sendList(items)) listViewed = true;
		}
	}

	function bindCheckout() {
		var form = document.querySelector ? document.querySelector('form.woocommerce-checkout, .wc-block-checkout') : null;
		if (!config.isCheckout || config.isOrderReceived) return;
		window.hitstepsWooCommerceBridge.checkoutStep = function (step) {
			var key = String(step || '');
			if (!key || checkoutSteps[key]) return false;
			var sent = sendCheckout(key, snapshot ? snapshot.items.map(function (entry) { return entry.item; }) : []);
			if (sent) checkoutSteps[key] = true;
			return sent;
		};
		window.setTimeout(function () {
			if (!checkoutStarted) {
				checkoutStarted = sendCheckout('start', snapshot ? snapshot.items.map(function (entry) { return entry.item; }) : []);
				checkoutSteps.start = checkoutStarted;
			}
		}, 1200);
		if (form && form.addEventListener) {
			form.addEventListener('change', function (event) {
				var target = event.target || {}, name = trim(target.name || target.id).toLowerCase();
				if (/billing_(email|first_name|last_name)|shipping_(first_name|last_name)/.test(name)) window.hitstepsWooCommerceBridge.checkoutStep('contact');
				else if (/address|city|state|postcode|country/.test(name)) window.hitstepsWooCommerceBridge.checkoutStep('address');
				else if (/shipping_method|shipping/.test(name)) window.hitstepsWooCommerceBridge.checkoutStep('shipping');
				else if (/payment_method|payment/.test(name)) window.hitstepsWooCommerceBridge.checkoutStep('payment');
			});
			form.addEventListener('submit', function () { window.hitstepsWooCommerceBridge.checkoutStep('payment'); });
			form.addEventListener('click', function (event) {
				var target = event.target, button = target && target.closest ? target.closest('.wc-block-components-checkout-place-order-button') : null;
				if (button && !button.disabled) window.hitstepsWooCommerceBridge.checkoutStep('payment');
			}, true);
		}
	}

	function bindThankyou() {
		if (config.isOrderReceived && window.hitstepsWooCommerceThankyou && window.hitstepsWooCommerceThankyou.orderReference) {
			window.setTimeout(function () {
				var order = window.hitstepsWooCommerceThankyou;
				sendPurchase(order.orderReference, order.journeyReference, order.checkoutReference, order.checkoutComplete);
			}, 1400);
		}
	}

	function startWhenTrackerReady(attempt) {
		var hs = tracker();
		if (started) return;
		if (!hs || (typeof hs.trackCartChange !== 'function' && typeof hs.trackAction !== 'function')) {
			if (attempt < 120) window.setTimeout(function () { startWhenTrackerReady(attempt + 1); }, 250);
			return;
		}
		started = true;
		prepareCheckoutJourney();
		bindClassicEvents();
		bindStoreApiEvents();
		// Woo empties the cart after placing an order; this is not a removal.
		if (!config.isOrderReceived) syncCart('initial');
		if (config.isProduct && config.product && !productViewed) { productViewed = sendProduct(normalizeProduct(config.product, '1')); }
		loadList();
		bindCheckout();
		bindThankyou();
	}

	window.hitstepsWooCommerceBridge = window.hitstepsWooCommerceBridge || {};
	window.hitstepsWooCommerceBridge.syncCart = function () { scheduleSync('manual'); };
	window.hitstepsWooCommerceBridge.cartReference = cartReference;
	window.hitstepsWooCommerceBridge.checkoutReference = checkoutReference;
	startWhenTrackerReady(0);
}(window, document));
