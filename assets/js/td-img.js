// Fade-in for Teak Drops storefront images (Details::img()).
// Images are visible by default; the hidden-until-loaded state only applies once
// this script adds the `td-js` class, so visitors without JavaScript still see them.
(function () {
	'use strict';

	var LOADED = 'td-img--loaded';

	function markLoaded(img) {
		img.classList.add(LOADED);
	}

	function watch(img) {
		if (img.dataset.tdImg) {
			return;
		}
		img.dataset.tdImg = '1';
		if (img.complete) {
			markLoaded(img);
			return;
		}
		img.addEventListener('load', function () { markLoaded(img); }, { once: true });
		img.addEventListener('error', function () { markLoaded(img); }, { once: true });
	}

	function scan() {
		document.querySelectorAll('img.td-img').forEach(watch);
	}

	// Mark images that already finished before hiding the rest, so nothing flashes.
	scan();
	document.documentElement.classList.add('td-js');

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', scan);
	}
})();
