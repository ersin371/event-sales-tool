(function () {
	'use strict';

	var config = JSON.parse(document.getElementById('config').textContent);
	var catalog = config.catalog;
	var KEY = 'event-angebot-' + config.user;
	var $ = function (id) { return document.getElementById(id); };
	var main = $('main');
	var euro = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });
	var number = new Intl.NumberFormat('de-DE');
	var money = function (cents) { return euro.format(cents / 100); };

	function el(tag, props, children) {
		var node = document.createElement(tag);
		Object.keys(props || {}).forEach(function (key) {
			if (key in node) { node[key] = props[key]; } else { node.setAttribute(key, props[key]); }
		});
		(children || []).forEach(function (child) { if (child) { node.append(child); } });
		return node;
	}

	/* ---------- Zustand ---------- */

	function fresh() {
		var uid = Array.from(crypto.getRandomValues(new Uint8Array(12)), function (n) { return n.toString(16).padStart(2, '0'); }).join('');
		return { uid: uid, step: 0, reached: 0, items: [], persons: '', date: '', time: '', occasion: '', customer: '', company: '', email: '', phone: '', note: '' };
	}
	// Der Entwurf übersteht ein Neuladen, zum Beispiel wenn iPadOS das Tool im Hintergrund beendet.
	function restore() {
		try {
			return Object.assign(fresh(), JSON.parse(localStorage.getItem(KEY)));
		} catch (e) {
			return fresh();
		}
	}
	function remember() {
		try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* Privatmodus: ohne Zwischenspeicher weiter */ }
	}
	function forget() {
		try { localStorage.removeItem(KEY); } catch (e) { /* siehe oben */ }
	}
	var state = restore();
	var message = '';

	function dropUnknownItems() {
		var known = [].concat.apply([], catalog.categories.map(function (c) { return c.items.map(function (i) { return i.id; }); }));
		state.items = state.items.filter(function (id) { return known.includes(id); });
	}
	dropUnknownItems();

	function persons() {
		var n = Number(state.persons);
		return Number.isInteger(n) && n >= 1 && n <= 10000 ? n : 0;
	}
	function chosen(category) {
		return category.items.filter(function (item) { return state.items.includes(item.id); });
	}
	function amount(category, item) { return item.price * (category.flat ? 1 : persons()); }
	// Steuer je Satz auf die Nettosumme dieses Satzes, gleiche Regel wie Money::taxes() auf dem Server.
	function totals() {
		var byRate = {};
		var add = function (rate, cents) { byRate[rate] = (byRate[rate] || 0) + cents; };
		add(catalog.base_tax, catalog.base);
		catalog.categories.forEach(function (category) {
			chosen(category).forEach(function (item) { add(category.tax, amount(category, item)); });
		});
		var rates = Object.keys(byRate).map(Number).filter(function (rate) { return byRate[rate]; }).sort(function (a, b) { return b - a; });
		var taxes = rates.map(function (rate) { return { rate: rate, amount: Math.floor((byRate[rate] * rate + 500) / 1000) }; });
		var net = rates.reduce(function (sum, rate) { return sum + byRate[rate]; }, 0);
		return { net: net, taxes: taxes, gross: taxes.reduce(function (sum, tax) { return sum + tax.amount; }, net) };
	}
	function today() {
		var d = new Date();
		return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
	}
	function showDate(ymd, weekday) {
		if (!ymd) { return ''; }
		var options = { day: '2-digit', month: '2-digit', year: 'numeric' };
		if (weekday) { options.weekday = 'long'; }
		return new Date(ymd + 'T12:00:00').toLocaleDateString('de-DE', options);
	}
	function people(n) { return number.format(n) + (n === 1 ? '\u00a0Person' : '\u00a0Personen'); }

	/* ---------- Kalender ---------- */

	var availability = { date: '', status: '' };
	var NOTICE = {
		loading: 'Kalender wird geprüft …',
		free: 'Dieser Termin ist frei.',
		busy: 'An diesem Tag ist bereits ein Event eingetragen.',
		unknown: 'Der Kalender ist gerade nicht erreichbar. Bitte den Termin selbst prüfen.'
	};
	function paintAvailability() {
		var node = $('availability');
		if (!node) { return; }
		var status = availability.date === state.date ? availability.status : '';
		// In der Übersicht zählt nur, was noch zu klären ist.
		if (node.dataset.quiet && (status === 'free' || status === 'loading')) { status = ''; }
		node.hidden = !status;
		node.className = 'availability ' + status;
		node.textContent = NOTICE[status] || '';
	}
	async function checkAvailability() {
		var date = state.date;
		if (!config.calendar || !date || date < today()) { availability = { date: '', status: '' }; paintAvailability(); return; }
		if (availability.date !== date) { availability = { date: date, status: 'loading' }; }
		paintAvailability();
		var status;
		try {
			status = (await (await call('/availability/' + date)).json()).status;
		} catch (e) {
			status = 'unknown';
		}
		if (state.date !== date) { return; }
		availability = { date: date, status: status };
		paintAvailability();
	}
	function availabilityNote(quiet) {
		var node = el('p', { id: 'availability', role: 'status', hidden: true });
		if (quiet) { node.dataset.quiet = '1'; }
		return node;
	}

	/* ---------- Schritte ---------- */

	function steps() {
		return [{ title: 'Event', draw: drawEvent, check: checkEvent }]
			.concat(catalog.categories.map(function (category) {
				return {
					title: category.name,
					draw: function () { return drawCategory(category); },
					check: function () {
						return category.required && !chosen(category).length ? { text: 'Bitte bei „' + category.name + '“ etwas auswählen.' } : null;
					}
				};
			}))
			.concat([
				{ title: 'Kunde', draw: drawCustomer, check: checkCustomer },
				{ title: 'Übersicht', draw: drawReview, check: function () { return null; } }
			]);
	}

	function field(label, key, props, hint) {
		var input = el(props && props.rows ? 'textarea' : 'input', Object.assign({ id: 'f-' + key, value: state[key], autocomplete: 'off', maxLength: 200 }, props));
		input.oninput = function () {
			state[key] = input.value;
			input.removeAttribute('aria-invalid');
			changed();
			if (key === 'date') { checkAvailability(); }
		};
		return el('div', { className: 'field' + (props && props.rows ? ' full' : '') }, [
			el('label', { htmlFor: input.id }, [label, hint ? el('small', { textContent: ' ' + hint }) : null]), input
		]);
	}

	function drawEvent() {
		var count = el('input', { id: 'f-persons', type: 'text', inputMode: 'numeric', maxLength: 5, value: state.persons, autocomplete: 'off' });
		var set = function (value) {
			state.persons = value;
			count.value = value;
			count.removeAttribute('aria-invalid');
			changed();
		};
		count.oninput = function () { set(count.value.replace(/\D/g, '')); };
		var step = function (by, symbol, label) {
			return el('button', {
				type: 'button', textContent: symbol, 'aria-label': label,
				onclick: function () { set(String(Math.min(10000, Math.max(1, persons() + by)))); }
			});
		};
		return [
			el('h1', { textContent: 'Wann und mit wie vielen Gästen feiern Sie?' }),
			el('p', { className: 'lead', textContent: 'Aus der Personenanzahl berechnen wir den Preis.' }),
			el('div', { className: 'fields' }, [
				field('Datum', 'date', { type: 'date', min: today() }),
				field('Uhrzeit', 'time', { type: 'time' }, 'optional'),
				availabilityNote(false),
				el('div', { className: 'field full' }, [
					el('label', { htmlFor: 'f-persons', textContent: 'Personenanzahl' }),
					el('div', { className: 'persons' }, [step(-10, '−10', '10 Personen weniger'), count, step(10, '+10', '10 Personen mehr')])
				]),
				(function () {
					var node = field('Anlass', 'occasion', { placeholder: 'z. B. Hochzeit oder Firmenfeier' }, 'optional');
					node.classList.add('full');
					return node;
				}())
			])
		];
	}
	function checkEvent() {
		if (!state.date) { return { text: 'Bitte ein Datum wählen.', key: 'date' }; }
		if (state.date < today()) { return { text: 'Das Datum liegt in der Vergangenheit.', key: 'date' }; }
		if (!persons()) { return { text: 'Bitte eine Personenanzahl zwischen 1 und 10.000 angeben.', key: 'persons' }; }
		return null;
	}

	function drawCategory(category) {
		var options = category.items.map(function (item) {
			var input = el('input', { type: category.multiple ? 'checkbox' : 'radio', name: category.id, value: item.id, checked: state.items.includes(item.id) });
			// Eine freiwillige Einzelauswahl lässt sich durch erneutes Antippen aufheben.
			var wasChecked = input.checked;
			input.onclick = function () {
				if (!category.multiple && !category.required && wasChecked) { input.checked = false; }
				var ids = category.items.map(function (i) { return i.id; });
				var now = Array.from(main.querySelectorAll('.option input:checked'), function (i) { return i.value; });
				state.items = state.items.filter(function (id) { return !ids.includes(id); }).concat(now);
				main.querySelectorAll('.option input').forEach(function (i) { i.dispatchEvent(new Event('ea-sync')); });
				changed();
			};
			input.addEventListener('ea-sync', function () { wasChecked = input.checked; });
			return el('label', { className: 'option' + (item.img ? ' with-image' : ''), lang: 'de' }, [
				item.img ? el('img', { src: item.img, alt: '' }) : null,
				el('span', { className: 'name', textContent: item.name }), input,
				item.desc ? el('span', { className: 'desc', textContent: item.desc }) : null,
				el('span', { className: 'price' }, [money(item.price) + ' ', el('span', { textContent: category.flat ? 'pauschal, netto' : 'pro Person, netto' })])
			]);
		});
		var lead = category.multiple ? 'Sie können mehreres auswählen.' : 'Bitte eine Auswahl treffen.';
		if (!category.required) { lead = category.multiple ? 'Sie können mehreres auswählen oder diesen Schritt überspringen.' : 'Eine Auswahl ist möglich. Sie können diesen Schritt auch überspringen.'; }
		return [
			el('h1', { textContent: category.name }),
			el('p', { className: 'lead', textContent: lead }),
			el('fieldset', { className: 'options', 'aria-label': category.name }, options)
		];
	}

	function drawCustomer() {
		return [
			el('h1', { textContent: 'Für wen ist das Angebot?' }),
			el('p', { className: 'lead', textContent: 'Diese Angaben stehen im PDF.' }),
			el('div', { className: 'fields' }, [
				field('Name', 'customer', { autocapitalize: 'words' }),
				field('Firma', 'company', { autocapitalize: 'words' }, 'optional'),
				field('E-Mail', 'email', { type: 'email', autocapitalize: 'none' }, 'optional'),
				field('Telefon', 'phone', { type: 'tel' }, 'optional'),
				field('Anmerkungen', 'note', { rows: 3, maxLength: 2000, placeholder: 'z. B. Allergien oder besondere Wünsche' }, 'optional')
			])
		];
	}
	function checkCustomer() {
		if (!state.customer.trim()) { return { text: 'Bitte den Namen des Kunden angeben.', key: 'customer' }; }
		if (state.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(state.email.trim())) { return { text: 'Bitte eine gültige E-Mail-Adresse angeben.', key: 'email' }; }
		return null;
	}

	function drawReview() {
		return [
			el('h1', { textContent: 'Passt alles so?' }),
			el('p', { className: 'lead', textContent: 'Zum Ändern oben auf den Schritt tippen.' }),
			availabilityNote(true),
			sheet(true)
		];
	}

	/* ---------- Angebotszettel ---------- */

	function sheet(full) {
		var n = persons();
		var facts = [showDate(state.date, true) + (state.date && state.time ? ', ' + state.time + ' Uhr' : ''), n ? people(n) : ''];
		if (full) { facts.push([state.customer, state.company].filter(Boolean).join(', ')); }
		var lines = [el('div', { className: 'line' }, [el('dt', { textContent: 'Grundpreis' }), el('dd', { textContent: money(catalog.base) })])];
		catalog.categories.forEach(function (category) {
			chosen(category).forEach(function (item) {
				lines.push(el('div', { className: 'line' }, [
					el('dt', { textContent: item.name }),
					el('dd', { textContent: n || category.flat ? money(amount(category, item)) : '–' }),
					el('dd', { className: 'calc', textContent: category.name + ', ' + (category.flat ? 'pauschal' : money(item.price) + (n ? ' × ' + number.format(n) : ' pro Person')) })
				]));
			});
		});
		var sum = totals();
		var taxRow = function (label, cents) { return el('p', { className: 'tax' }, [label, el('span', { textContent: money(cents) })]); };
		return el('div', { className: 'sheet' }, [
			el('h2', { textContent: state.occasion || 'Ihr Event' }),
			el('p', { className: 'facts', textContent: facts.filter(Boolean).join(' · ') || 'Noch kein Datum gewählt' }),
			el('dl', {}, lines),
			el('div', { className: 'taxes' }, [taxRow('Summe netto', sum.net)].concat(sum.taxes.map(function (tax) {
				return taxRow('+ ' + number.format(tax.rate / 10) + '\u00a0% MwSt.', tax.amount);
			}))),
			el('p', { className: 'sum' }, ['Brutto', el('strong', { textContent: money(sum.gross) })])
		]);
	}

	/* ---------- Anzeige ---------- */

	function changed() {
		message = '';
		var error = main.querySelector('.error');
		if (error) { error.remove(); }
		remember();
		side();
	}

	function side() {
		$('slip').replaceChildren(sheet(false));
		$('bar-total').replaceChildren('Gesamtpreis brutto', el('strong', { textContent: money(totals().gross) }));
	}

	function show(nodes, wizard) {
		main.replaceChildren.apply(main, nodes.filter(Boolean));
		$('steps').hidden = $('bar').hidden = !wizard;
		main.scrollTop = 0;
		main.focus({ preventScroll: true });
	}

	function render() {
		var all = steps();
		state.step = Math.min(state.step, all.length - 1);
		state.reached = Math.min(Math.max(state.reached, state.step), all.length - 1);
		var last = state.step === all.length - 1;
		$('sample').hidden = !config.warning;
		$('sample').textContent = config.warning;
		$('steps').replaceChildren.apply($('steps'), all.map(function (step, i) {
			var button = el('button', { type: 'button', textContent: step.title, disabled: i > state.reached, onclick: function () { go(i); } });
			if (i === state.step) { button.setAttribute('aria-current', 'step'); }
			return el('li', {}, [button]);
		}));
		$('layout').classList.toggle('wide', last);
		$('slip').hidden = last;
		$('bar').classList.toggle('with-total', last);
		$('back').style.visibility = state.step ? '' : 'hidden';
		$('next').textContent = last ? (config.test ? 'Test-PDF erstellen' : 'Angebot speichern') : 'Weiter';
		$('next').disabled = false;
		show(all[state.step].draw().concat(message ? [el('p', { className: 'error', role: 'alert', textContent: message })] : []), true);
		if (message) { main.querySelector('.error').scrollIntoView({ block: 'nearest' }); }
		side();
		if ($('availability')) { checkAvailability(); }
		var current = $('steps').querySelector('[aria-current]');
		$('steps').scrollLeft = current.offsetLeft - 80;
	}

	function fail(index, problem) {
		state.step = index;
		message = problem.text;
		render();
		var input = problem.key && $('f-' + problem.key);
		if (input) {
			input.setAttribute('aria-invalid', 'true');
			input.focus();
		}
	}

	// Vorwärts nur, wenn alle Schritte davor vollständig sind.
	function go(target) {
		var all = steps();
		for (var i = 0; i < target; i++) {
			var problem = all[i].check();
			if (problem) { fail(i, problem); return false; }
		}
		message = '';
		state.step = target;
		remember();
		render();
		return true;
	}

	/* ---------- Server ---------- */

	function Problem(text, code) { this.message = text; this.code = code; }

	async function call(path, body, retried) {
		var response;
		try {
			response = await fetch(config.api + path, {
				method: body ? 'POST' : 'GET',
				credentials: config.test ? 'omit' : 'same-origin',
				headers: Object.assign(config.test ? { 'X-EA-Test': config.test } : { 'X-WP-Nonce': config.nonce }, body ? { 'Content-Type': 'application/json' } : {}),
				body: body ? JSON.stringify(body) : undefined
			});
		} catch (e) {
			throw new Problem('Keine Verbindung. Die Eingaben bleiben erhalten, bitte gleich noch einmal versuchen.', 'offline');
		}
		if (response.ok) { return response; }
		var data = await response.json().catch(function () { return {}; });
		if (config.test && (response.status === 401 || response.status === 403)) {
			throw new Problem('Der Test-Link ist abgelaufen oder wurde abgeschaltet.', 'expired');
		}
		if ((response.status === 401 || response.status === 403) && !retried) {
			var again = await fetch(config.app + (config.app.includes('?') ? '&' : '?') + 'ea_nonce=1', { credentials: 'same-origin' }).catch(function () { return null; });
			if (again && again.ok) {
				config.nonce = (await again.json()).nonce;
				return call(path, body, true);
			}
			throw new Problem('Die Anmeldung ist abgelaufen. Bitte neu anmelden, die Eingaben bleiben erhalten.', 'login');
		}
		throw new Problem(String(data.code || '').startsWith('ea_') ? data.message : 'Das hat nicht geklappt. Bitte noch einmal versuchen.', data.code);
	}

	async function loadCatalog() {
		catalog = await (await call('/catalog')).json();
		dropUnknownItems();
	}

	async function save() {
		// Ein alter Entwurf kann inzwischen unvollständig sein.
		if (!go(steps().length - 1)) { return; }
		$('next').disabled = true;
		$('next').textContent = config.test ? 'Wird erstellt …' : 'Wird gespeichert …';
		try {
			var response = await call(config.test ? '/pdf' : '/quotes', Object.assign({}, state, { persons: persons(), total: totals().gross }));
			var quote = config.test ? {
				number: 'Testangebot', customer: state.company || state.customer, date: state.date, persons: persons(),
				total: totals().gross, filename: 'Testangebot.pdf', blob: await response.blob()
			} : await response.json();
			forget();
			state = fresh();
			await done(quote, true);
		} catch (error) {
			if (error.code === 'ea_changed') {
				try { await loadCatalog(); } catch (e) { error = e; }
			}
			if (!(error instanceof Problem)) { throw error; }
			message = error.message;
			render();
			if (error.code === 'login') { offerLogin(); }
		}
	}

	function offerLogin() {
		main.append(el('div', { className: 'actions' }, [el('button', { type: 'button', className: 'primary', textContent: 'Neu anmelden', onclick: function () { location.href = config.app; } })]));
	}

	/* ---------- PDF ---------- */

	async function done(quote, isNew) {
		var actions = el('div', { className: 'actions' }, [el('p', { textContent: 'PDF wird erstellt …' })]);
		$('layout').classList.add('wide');
		$('slip').hidden = true;
		show([
			el('h1', { textContent: config.test ? 'Das Testangebot ist fertig' : isNew ? 'Das Angebot ist gespeichert' : 'Angebot ' + quote.number }),
			el('p', { className: 'lead', textContent: [quote.number, quote.customer, showDate(quote.date), people(quote.persons), money(quote.total)].join(' · ') }),
			actions,
			el('div', { className: 'actions' }, [
				el('button', { type: 'button', className: 'secondary', textContent: 'Neues Angebot', onclick: start }),
				isNew ? null : el('button', { type: 'button', className: 'secondary', textContent: 'Zurück zur Liste', onclick: list })
			])
		], false);

		try {
			var blob = quote.blob || await (await call('/quotes/' + quote.id + '/pdf')).blob();
			var file = new File([blob], quote.filename, { type: 'application/pdf' });
			var url = URL.createObjectURL(file);
			var buttons = [el('a', { href: url, download: quote.filename, hidden: true })];
			var link = buttons[0];
			// Das Teilen-Menü des iPads bietet "In Dateien sichern", Mail, AirDrop und Drucken.
			if (navigator.canShare && navigator.canShare({ files: [file] })) {
				buttons.push(el('button', {
					type: 'button', className: 'primary', textContent: 'PDF sichern oder senden',
					onclick: function () { navigator.share({ files: [file] }).catch(function (e) { if (e.name !== 'AbortError') { link.click(); } }); }
				}));
			}
			buttons.push(el('button', { type: 'button', className: buttons.length > 1 ? 'secondary' : 'primary', textContent: 'PDF herunterladen', onclick: function () { link.click(); } }));
			actions.replaceChildren.apply(actions, buttons);
		} catch (error) {
			actions.replaceChildren(
				el('p', { className: 'error', role: 'alert', textContent: error instanceof Problem ? error.message : 'Das PDF konnte nicht erstellt werden.' }),
				el('button', { type: 'button', className: 'primary', textContent: 'PDF erneut laden', onclick: function () { done(quote, isNew); } })
			);
		}
	}

	async function list() {
		$('layout').classList.add('wide');
		$('slip').hidden = true;
		var back = el('div', { className: 'actions' }, [el('button', { type: 'button', className: 'secondary', textContent: 'Zurück zur Eingabe', onclick: render })]);
		var title = el('h1', { textContent: 'Gespeicherte Angebote' });
		show([title, el('p', { className: 'lead', textContent: 'Wird geladen …' }), back], false);
		try {
			var quotes = await (await call('/quotes')).json();
			show([title, quotes.length ? el('ul', { className: 'list' }, quotes.map(function (quote) {
				return el('li', {}, [
					el('div', {}, [el('strong', { textContent: quote.customer }), el('small', { textContent: [quote.number, 'Event am ' + showDate(quote.date), people(quote.persons)].join(' · ') })]),
					el('span', { className: 'amount', textContent: money(quote.total) }),
					el('button', { type: 'button', className: 'secondary', textContent: 'PDF', 'aria-label': 'PDF zu ' + quote.number, onclick: function () { done(quote, false); } })
				]);
			})) : el('p', { className: 'lead', textContent: 'Noch keine Angebote gespeichert.' }), back], false);
		} catch (error) {
			show([title, el('p', { className: 'error', role: 'alert', textContent: error.message }), back], false);
			if (error.code === 'login') { offerLogin(); }
		}
	}

	async function start() {
		forget();
		state = fresh();
		message = '';
		render();
		// Neue Preise übernehmen, ohne auf das Netz zu warten; der Server prüft beim Speichern ohnehin.
		var before = JSON.stringify(catalog);
		try { await loadCatalog(); } catch (e) { return; /* ohne Netz gilt die geladene Preisliste */ }
		if (JSON.stringify(catalog) !== before) { render(); }
	}

	$('next').onclick = function () { if (state.step === steps().length - 1) { save(); } else { go(state.step + 1); } };
	$('back').onclick = function () { message = ''; state.step--; remember(); render(); };
	if (!config.test) {
		$('show-list').onclick = list;
		$('logout').onclick = function () { forget(); location.href = config.logout; };
	}
	$('restart').onclick = function () {
		if (!(state.date || state.persons || state.items.length || state.customer) || window.confirm('Alle Eingaben löschen und neu beginnen?')) { start(); }
	};

	render();
}());
