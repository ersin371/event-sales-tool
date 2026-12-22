(function () {
	'use strict';

	function el(tag, props, children) {
		var node = Object.assign(document.createElement(tag), props || {});
		(children || []).forEach(function (child) { node.append(child); });
		return node;
	}

	/* ---------- Preisliste ---------- */
	var form = document.getElementById('ea-prices');
	if (form) {
		var data = JSON.parse(document.getElementById('ea-catalog').textContent);
		var list = document.getElementById('ea-categories');
		var base = document.getElementById('ea-base');
		var error = form.querySelector('.ea-error');
		var dirty = false;
		base.value = data.base;
		base.oninput = function () { data.base = base.value; base.classList.remove('ea-invalid'); dirty = true; };

		var bound = function (object, key, props) {
			var input = el('input', Object.assign({ type: 'text', value: object[key] || '' }, props));
			input.oninput = function () { object[key] = input.value; input.classList.remove('ea-invalid'); dirty = true; };
			return input;
		};
		var check = function (object, key, label) {
			var input = el('input', { type: 'checkbox', checked: !!object[key] });
			input.onchange = function () { object[key] = input.checked; dirty = true; };
			if (!label) { input.ariaLabel = 'Aktiv'; return input; }
			return el('label', {}, [input, ' ' + label]);
		};
		var tools = function (array, index, name, question) {
			var move = function (by, symbol, label) {
				return el('button', {
					type: 'button', className: 'button', textContent: symbol, title: label, ariaLabel: name + ' ' + label,
					disabled: !array[index + by],
					onclick: function () {
						array.splice(index + by, 0, array.splice(index, 1)[0]);
						dirty = true;
						draw();
					}
				});
			};
			return [
				move(-1, '↑', 'nach oben'), ' ', move(1, '↓', 'nach unten'),
				el('button', {
					type: 'button', className: 'button-link button-link-delete', textContent: 'Löschen', ariaLabel: name + ' löschen',
					onclick: function () {
						if (question && !window.confirm(question)) { return; }
						array.splice(index, 1);
						dirty = true;
						draw();
					}
				})
			];
		};

		var draw = function () {
			list.replaceChildren.apply(list, data.categories.map(function (cat, c) {
				var body = el('tbody', {}, cat.items.map(function (item, i) {
					return el('tr', {}, [
						el('td', {}, [bound(item, 'name', { ariaLabel: 'Bezeichnung' })]),
						el('td', {}, [bound(item, 'desc', { ariaLabel: 'Beschreibung' })]),
						el('td', {}, [el('span', { className: 'ea-euro' }, [bound(item, 'price', { inputMode: 'decimal', ariaLabel: 'Preis pro Person' }), ' €'])]),
						el('td', {}, [check(item, 'active')]),
						el('td', { className: 'ea-tools' }, tools(cat.items, i, item.name || 'Eintrag'))
					]);
				}));
				var head = el('thead', {}, [el('tr', {}, ['Bezeichnung', 'Beschreibung', 'Preis pro Person', 'Aktiv', ''].map(function (text) {
					return el('th', { textContent: text });
				}))]);
				return el('div', { className: 'ea-card' }, [
					el('div', { className: 'ea-cat-head' }, [
						bound(cat, 'name', { ariaLabel: 'Name der Kategorie' }),
						check(cat, 'multiple', 'Mehrere wählbar'),
						check(cat, 'required', 'Auswahl ist Pflicht'),
						el('span', { className: 'ea-tools' }, tools(data.categories, c, cat.name || 'Kategorie', 'Kategorie „' + cat.name + '“ mit allen Einträgen löschen?'))
					]),
					el('table', {}, [head, body]),
					el('p', {}, [el('button', {
						type: 'button', className: 'button', textContent: 'Eintrag hinzufügen',
						onclick: function () {
							cat.items.push({ id: '', name: '', desc: '', price: '', active: true });
							dirty = true;
							draw();
							var rows = list.children[c].querySelectorAll('tbody tr');
							rows[rows.length - 1].querySelector('input').focus();
						}
					})])
				]);
			}));
		};
		draw();

		document.getElementById('ea-add-category').onclick = function () {
			data.categories.push({ id: '', name: '', multiple: false, required: false, items: [{ id: '', name: '', desc: '', price: '', active: true }] });
			dirty = true;
			draw();
			list.lastElementChild.querySelector('input').focus();
		};

		// Gleiche Regeln wie Money::parse() auf dem Server.
		var validPrice = function (text) {
			text = text.replace(/[\s€]/g, '');
			return /^(\d{1,7}|\d{1,3}(\.\d{3}){1,2})(,\d{1,2})?$/.test(text) || /^\d{1,7}\.\d{1,2}$/.test(text);
		};
		form.onsubmit = function (event) {
			var bad = Array.prototype.filter.call(form.querySelectorAll('input[type="text"]'), function (input) {
				var ok = input.inputMode === 'decimal' ? validPrice(input.value) : input.ariaLabel === 'Beschreibung' || input.value.trim();
				input.classList.toggle('ea-invalid', !ok);
				return !ok;
			});
			error.hidden = !bad.length;
			if (bad.length) {
				event.preventDefault();
				error.textContent = 'Bitte die rot markierten Felder ausfüllen. Preise zum Beispiel als 24,50 eingeben.';
				bad[0].focus();
				return;
			}
			form.elements.catalog.value = JSON.stringify(data);
			dirty = false;
		};
		window.addEventListener('beforeunload', function (event) {
			if (dirty) { event.preventDefault(); }
		});
	}

	/* ---------- Logo ---------- */
	var logo = document.getElementById('ea-logo');
	if (logo) {
		var image = logo.querySelector('img');
		var field = logo.querySelector('input');
		var clear = logo.querySelector('[data-clear]');
		var set = function (id, url) {
			field.value = id;
			image.src = url;
			image.hidden = clear.hidden = !id;
		};
		clear.onclick = function () { set(0, ''); };
		logo.querySelector('[data-pick]').onclick = function () {
			var frame = wp.media({ title: 'Logo auswählen', multiple: false, library: { type: ['image/png', 'image/jpeg'] } });
			frame.on('select', function () {
				var file = frame.state().get('selection').first().toJSON();
				set(file.id, file.url);
			});
			frame.open();
		};
	}
}());
