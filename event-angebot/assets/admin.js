(function () {
	'use strict';

	function el(tag, props, children) {
		var node = Object.assign(document.createElement(tag), props || {});
		(children || []).forEach(function (child) { node.append(child); });
		return node;
	}

	function pickImage(title, done) {
		var frame = wp.media({ title: title, multiple: false, library: { type: ['image/png', 'image/jpeg', 'image/webp'] } });
		frame.on('select', function () { done(frame.state().get('selection').first().toJSON()); });
		frame.open();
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
		var taxSelect = function (object, key, label) {
			var select = el('select', { ariaLabel: label }, [[200, '20 %'], [130, '13 %'], [100, '10 %'], [49, '4,9 %'], [0, '0 %']].map(function (rate) {
				return el('option', { value: rate[0], textContent: rate[1] + ' MwSt.' });
			}));
			select.value = object[key];
			select.onchange = function () { object[key] = Number(select.value); dirty = true; };
			return select;
		};
		document.getElementById('ea-base-tax').append(taxSelect(data, 'base_tax', 'Steuersatz für den Grundpreis'));

		var picture = function (item) {
			var cell = el('td', { className: 'ea-image' });
			var paint = function () {
				var name = item.name || 'Eintrag';
				cell.replaceChildren(el('button', {
					type: 'button', className: 'button', title: 'Bild auswählen', ariaLabel: 'Bild für ' + name + ' auswählen',
					onclick: function () {
						pickImage('Bild auswählen', function (file) {
							item.image = file.id;
							item.thumb = (file.sizes && file.sizes.thumbnail || file).url;
							dirty = true;
							paint();
						});
					}
				}, [item.image ? el('img', { src: item.thumb, alt: '' }) : 'Bild']));
				if (item.image) {
					cell.append(el('button', {
						type: 'button', className: 'button-link button-link-delete', textContent: 'Entfernen', ariaLabel: 'Bild von ' + name + ' entfernen',
						onclick: function () { item.image = 0; item.thumb = ''; dirty = true; paint(); }
					}));
				}
			};
			paint();
			return cell;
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

		var pricing = function (cat) {
			var select = el('select', { ariaLabel: 'Berechnung' }, [
				el('option', { value: '', textContent: 'Preis pro Person' }),
				el('option', { value: '1', textContent: 'Pauschalpreis' })
			]);
			select.value = cat.flat ? '1' : '';
			select.onchange = function () { cat.flat = !!select.value; dirty = true; draw(); };
			return select;
		};
		var draw = function () {
			list.replaceChildren.apply(list, data.categories.map(function (cat, c) {
				var body = el('tbody', {}, cat.items.map(function (item, i) {
					return el('tr', {}, [
						picture(item),
						el('td', {}, [bound(item, 'name', { ariaLabel: 'Bezeichnung' })]),
						el('td', {}, [bound(item, 'desc', { ariaLabel: 'Beschreibung' })]),
						el('td', {}, [el('span', { className: 'ea-euro' }, [bound(item, 'price', { inputMode: 'decimal', ariaLabel: 'Preis netto' }), ' €'])]),
						el('td', {}, [check(item, 'active')]),
						el('td', { className: 'ea-tools' }, tools(cat.items, i, item.name || 'Eintrag'))
					]);
				}));
				var head = el('thead', {}, [el('tr', {}, ['Bild', 'Bezeichnung', 'Beschreibung', cat.flat ? 'Pauschalpreis' : 'Preis pro Person', 'Aktiv', ''].map(function (text) {
					return el('th', { textContent: text });
				}))]);
				return el('div', { className: 'ea-card' }, [
					el('div', { className: 'ea-cat-head' }, [
						bound(cat, 'name', { ariaLabel: 'Name der Kategorie' }),
						pricing(cat),
						taxSelect(cat, 'tax', 'Steuersatz'),
						check(cat, 'multiple', 'Mehrere wählbar'),
						check(cat, 'required', 'Auswahl ist Pflicht'),
						el('span', { className: 'ea-tools' }, tools(data.categories, c, cat.name || 'Kategorie', 'Kategorie „' + cat.name + '“ mit allen Einträgen löschen?'))
					]),
					el('table', {}, [head, body]),
					el('p', {}, [el('button', {
						type: 'button', className: 'button', textContent: 'Eintrag hinzufügen',
						onclick: function () {
							cat.items.push({ id: '', name: '', desc: '', price: '', image: 0, active: true });
							dirty = true;
							draw();
							var rows = list.children[c].querySelectorAll('tbody tr');
							rows[rows.length - 1].querySelector('input[type="text"]').focus();
						}
					})])
				]);
			}));
		};
		draw();

		document.getElementById('ea-add-category').onclick = function () {
			data.categories.push({ id: '', name: '', flat: false, tax: 200, multiple: false, required: false, items: [{ id: '', name: '', desc: '', price: '', image: 0, active: true }] });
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

	/* ---------- Test-Link ---------- */
	var copy = document.getElementById('ea-test-copy');
	if (copy) {
		copy.onclick = function () {
			var field = document.getElementById('ea-test-url');
			field.select();
			var old = function () { if (!document.execCommand('copy')) { throw new Error(); } };
			// Ohne HTTPS oder Berechtigung fehlt navigator.clipboard, dann der alte Weg.
			(navigator.clipboard ? navigator.clipboard.writeText(field.value).catch(old) : Promise.resolve().then(old)).then(
				function () { copy.textContent = 'Kopiert'; },
				function () { copy.textContent = 'Bitte den markierten Link selbst kopieren'; }
			);
		};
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
			pickImage('Logo auswählen', function (file) { set(file.id, file.url); });
		};
	}
}());
