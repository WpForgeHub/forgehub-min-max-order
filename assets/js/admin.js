(function () {
	'use strict';

	function bindRepeater(buttonId, listId, templateId) {
		var addBtn = document.getElementById(buttonId);
		var listEl = document.getElementById(listId);
		var tplEl = document.getElementById(templateId);

		if (!addBtn || !listEl || !tplEl) {
			return;
		}

		addBtn.addEventListener('click', function () {
			var nextIdx = listEl.querySelectorAll('.wpfh-mmo-rule-row').length + Date.now();
			var html = tplEl.innerHTML.replace(/__IDX__/g, String(nextIdx));
			var wrapper = document.createElement('div');
			wrapper.innerHTML = html.trim();
			if (wrapper.firstElementChild) {
				listEl.appendChild(wrapper.firstElementChild);
			}
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		bindRepeater('wpfh-mmo-add-product-rule', 'wpfh-mmo-product-rules', 'wpfh-mmo-product-rule-tpl');
		bindRepeater('wpfh-mmo-add-category-rule', 'wpfh-mmo-category-rules', 'wpfh-mmo-category-rule-tpl');
		bindRepeater('wpfh-mmo-add-role-rule', 'wpfh-mmo-role-rules', 'wpfh-mmo-role-rule-tpl');

		document.addEventListener('click', function (event) {
			var btn = event.target.closest('.wpfh-mmo-remove-row');
			if (!btn) {
				return;
			}
			var row = btn.closest('.wpfh-mmo-rule-row');
			if (row && row.parentNode) {
				row.parentNode.removeChild(row);
			}
		});
	});
})();
