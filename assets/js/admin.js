// Teak Drops admin screens. Loaded only on the plugin's own pages (Menu::enqueue).
(function () {
	'use strict';

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn();
		} else {
			document.addEventListener('DOMContentLoaded', fn);
		}
	}

	ready(function () {
		// Products to Sync: header checkbox selects every row.
		document.querySelectorAll('.ob-td-pick-all').forEach(function (all) {
			all.addEventListener('change', function () {
				document.querySelectorAll('.ob-td-pick').forEach(function (box) {
					box.checked = all.checked;
				});
			});
		});

		// Category tree: (un)checking a category cascades down to its subcategories, never up.
		document.querySelectorAll('.ob-td-cat-tree input[type=checkbox]').forEach(function (box) {
			box.addEventListener('change', function () {
				var li = box.closest('li');
				if (!li) {
					return;
				}
				li.querySelectorAll('ul input[type=checkbox]').forEach(function (child) {
					child.checked = box.checked;
				});
			});
		});

		// Destructive Connection actions (disconnect, reset, ...) ask first.
		document.querySelectorAll('form[data-ob-td-confirm]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				if (!window.confirm(form.getAttribute('data-ob-td-confirm'))) {
					event.preventDefault();
				}
			});
		});

		// Background taxonomy sync: reload until the job finishes.
		var reload = document.querySelector('[data-ob-td-reload]');
		if (reload) {
			var delay = parseInt(reload.getAttribute('data-ob-td-reload'), 10) || 10000;
			setTimeout(function () {
				window.location.reload();
			}, delay);
		}
	});
})();
