(function () {
	'use strict';

	function setAuthMode(root, mode) {
		var panels = root.querySelectorAll('[data-hs-auth-panel]');
		var tabs = root.querySelectorAll('[data-hs-auth-tab]');
		var index;

		for (index = 0; index < panels.length; index++) {
			panels[index].hidden = panels[index].getAttribute('data-hs-auth-panel') !== mode;
		}

		for (index = 0; index < tabs.length; index++) {
			var active = tabs[index].getAttribute('data-hs-auth-tab') === mode;
			tabs[index].setAttribute('aria-selected', active ? 'true' : 'false');
			tabs[index].setAttribute('tabindex', active ? '0' : '-1');
			tabs[index].className = tabs[index].className.replace(/\s*is-active/g, '') + (active ? ' is-active' : '');
		}
	}

	function initializeAuthSwitch(root) {
		var tabs = root.querySelectorAll('[data-hs-auth-tab]');
		var index;

		for (index = 0; index < tabs.length; index++) {
			tabs[index].onclick = function () {
				setAuthMode(root, this.getAttribute('data-hs-auth-tab'));
			};
			tabs[index].onkeydown = function (event) {
				var current = 0;
				var target = 0;
				var key = event.key || event.keyCode;
				var tabIndex;

				for (tabIndex = 0; tabIndex < tabs.length; tabIndex++) {
					if (tabs[tabIndex] === this) {
						current = tabIndex;
						break;
					}
				}

				if (key === 'ArrowLeft' || key === 'ArrowUp' || key === 37 || key === 38) {
					target = current === 0 ? tabs.length - 1 : current - 1;
				} else if (key === 'ArrowRight' || key === 'ArrowDown' || key === 39 || key === 40) {
					target = current === tabs.length - 1 ? 0 : current + 1;
				} else if (key === 'Home' || key === 36) {
					target = 0;
				} else if (key === 'End' || key === 35) {
					target = tabs.length - 1;
				} else {
					return;
				}

				event.preventDefault();
				setAuthMode(root, tabs[target].getAttribute('data-hs-auth-tab'));
				tabs[target].focus();
			};
		}
	}

	function moveAdminNotices(page) {
		var destination = page.querySelector('.hs-notices');
		var notices;
		var index;

		if (!destination) {
			return;
		}

		notices = page.querySelectorAll(
			'.hs-hero .notice, .hs-hero .updated, .hs-hero .error, .hs-hero .update-nag, ' +
			'.hs-shell > .notice, .hs-shell > .updated, .hs-shell > .error, .hs-shell > .update-nag, ' +
			'.hitsteps-admin-page > .notice, .hitsteps-admin-page > .updated, .hitsteps-admin-page > .error, .hitsteps-admin-page > .update-nag'
		);

		for (index = 0; index < notices.length; index++) {
			destination.appendChild(notices[index]);
		}
	}

	function initializeNoticePlacement(page) {
		moveAdminNotices(page);
		window.setTimeout(function () {
			moveAdminNotices(page);
		}, 0);

		if (window.MutationObserver) {
			new window.MutationObserver(function () {
				moveAdminNotices(page);
			}).observe(page, { childList: true, subtree: true });
		}
	}

	function initialize() {
		var switches = document.querySelectorAll('[data-hs-auth-switch]');
		var page = document.querySelector('.hitsteps-admin-page');
		var index;

		if (page) {
			initializeNoticePlacement(page);
		}

		for (index = 0; index < switches.length; index++) {
			initializeAuthSwitch(switches[index]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initialize);
	} else {
		initialize();
	}
}());
