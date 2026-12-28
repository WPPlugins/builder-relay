(function () {
	'use strict';

	var cfg = window.builderRelayAdmin || {};
	var root = cfg.root || '';
	var nonce = cfg.nonce || '';
	var i18n = cfg.i18n || {};
	var noticeEl = document.getElementById('builder-relay-notice');
	var libraryItems = [];
	var connectionById = {};
	var libraryQuery = '';
	var libraryFilter = 'all';
	var familyOrder = ['pages', 'gutenberg', 'elementor', 'beaver'];

	function t(key, fallback) {
		return i18n[key] || fallback || key;
	}

	function libraryType(item) {
		var adapter = item.adapter || 'gutenberg';
		var kind = item.type || '';
		if (!kind || kind === adapter) {
			return adapter;
		}
		return adapter + ' / ' + kind;
	}

	function needsManualImport(item) {
		var adapter = item.adapter || 'gutenberg';
		var kind = item.type || '';
		return 'pages' === adapter || ('beaver' === adapter && 'beaver_page' === kind);
	}

	function itemFamily(item) {
		if (needsManualImport(item)) {
			return 'pages';
		}
		var adapter = item.adapter || 'gutenberg';
		if (adapter === 'elementor' || adapter === 'beaver') {
			return adapter;
		}
		return 'gutenberg';
	}

	function familyLabel(family) {
		if (family === 'pages') {
			return t('familyPages');
		}
		if (family === 'elementor') {
			return t('familyElementor');
		}
		if (family === 'beaver') {
			return t('familyBeaver');
		}
		return t('familyGutenberg');
	}

	function kindLabel(item) {
		var adapter = item.adapter || 'gutenberg';
		var kind = (item.type || '').toLowerCase();
		if (adapter === 'elementor' && kind === 'page') {
			return t('kindElPage');
		}
		if (kind === 'wp_block') {
			return t('kindBlock');
		}
		if (kind === 'page') {
			return t('kindPage');
		}
		if (kind === 'section') {
			return t('kindSection');
		}
		if (kind === 'container') {
			return t('kindContainer');
		}
		if (kind === 'beaver_page') {
			return t('kindBeaverPage');
		}
		return libraryType(item);
	}

	function siteForItem(item) {
		var conn = connectionById[String(item.connection_id)] || {};
		return {
			id: item.connection_id || 0,
			name: conn.remote_name || conn.remote_url || t('unknownSite'),
			url: conn.remote_url || '',
		};
	}

	function itemTitle(item) {
		return item.title || item.slug || String(item.id || '');
	}

	function itemMatches(item) {
		var adapter = item.adapter || 'gutenberg';
		if (libraryFilter === 'pages' && !needsManualImport(item)) {
			return false;
		}
		if (libraryFilter !== 'all' && libraryFilter !== 'pages' && adapter !== libraryFilter) {
			return false;
		}
		var q = libraryQuery.trim().toLowerCase();
		if (!q) {
			return true;
		}
		var site = siteForItem(item);
		var hay = [itemTitle(item), kindLabel(item), familyLabel(itemFamily(item)), site.name, site.url].join(' ').toLowerCase();
		return hay.indexOf(q) !== -1;
	}

	function indexConnections(list) {
		connectionById = {};
		(list || []).forEach(function (row) {
			connectionById[String(row.id)] = row;
		});
	}

	function setLibraryFilter(next) {
		libraryFilter = next || 'all';
		document.querySelectorAll('[data-library-filter]').forEach(function (btn) {
			var on = btn.getAttribute('data-library-filter') === libraryFilter;
			btn.classList.toggle('button-primary', on);
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		renderLibrary();
	}

	function renderLibraryRows(items) {
		return items
			.map(function (item) {
				var action = needsManualImport(item)
					? '<button type="button" class="button" data-pull data-connection="' +
					  item.connection_id +
					  '" data-adapter="' +
					  escapeHtml(item.adapter || 'gutenberg') +
					  '" data-id="' +
					  item.id +
					  '">' +
					  escapeHtml(t('importItem')) +
					  '</button>'
					: '<span class="builder-relay-empty">' + escapeHtml(t('inLibrary')) + '</span>';
				return (
					'<tr><td>' +
					escapeHtml(itemTitle(item)) +
					'</td><td>' +
					escapeHtml(kindLabel(item)) +
					'</td><td>' +
					action +
					'</td></tr>'
				);
			})
			.join('');
	}

	function statChip(mod, count, label) {
		return (
			'<span class="builder-relay-stat ' +
			mod +
			'"><strong>' +
			escapeHtml(String(count)) +
			'</strong> ' +
			escapeHtml(label) +
			'</span>'
		);
	}

	function renderLibraryGroup(title, items) {
		if (!items.length) {
			return '';
		}
		return (
			'<section class="builder-relay-kind-group">' +
			'<h4 class="builder-relay-kind-title">' +
			escapeHtml(title) +
			' <span class="builder-relay-count">' +
			escapeHtml(String(items.length)) +
			'</span></h4>' +
			'<table class="builder-relay-table"><thead><tr><th>' +
			escapeHtml(t('titleCol')) +
			'</th><th>' +
			escapeHtml(t('typeCol')) +
			'</th><th></th></tr></thead><tbody>' +
			renderLibraryRows(items) +
			'</tbody></table></section>'
		);
	}

	function sprintf(template) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(template)
			.replace(/%(\d+)\$s/g, function (_, n) {
				return args[parseInt(n, 10) - 1] != null ? String(args[parseInt(n, 10) - 1]) : '';
			})
			.replace(/%s/g, function () {
				var val = args[i];
				i += 1;
				return val != null ? String(val) : '';
			});
	}

	function request(path, options) {
		options = options || {};
		var method = options.method || 'GET';
		var init = {
			method: method,
			headers: {
				Accept: 'application/json',
				'X-WP-Nonce': nonce,
			},
		};
		if (method !== 'GET' && method !== 'HEAD') {
			init.headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(options.body || {});
		}
		return fetch(root + path.replace(/^\//, ''), init).then(function (res) {
			return res.text().then(function (text) {
				var body = {};
				if (text) {
					try {
						body = JSON.parse(text);
					} catch (e) {
						throw new Error(
							res.ok ? t('badResponse', 'The site returned an unexpected response.') : t('requestFailed', 'Request failed.') + ' (' + res.status + ')'
						);
					}
				}
				if (!res.ok) {
					var err = new Error(body.message || t('requestFailed', 'Request failed.'));
					err.code = body.code;
					throw err;
				}
				return body;
			});
		});
	}

	function showNotice(message, type) {
		if (!noticeEl) {
			return;
		}
		noticeEl.hidden = !message;
		noticeEl.className = 'notice notice-' + (type || 'info') + ' inline';
		noticeEl.textContent = message || '';
		if (message) {
			noticeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}
	}

	function setBusy(button, busy, label) {
		if (!button) {
			return;
		}
		if (busy) {
			if (!button.getAttribute('data-label')) {
				button.setAttribute('data-label', button.textContent);
			}
			button.disabled = true;
			button.classList.add('is-busy');
			button.textContent = label || t('working', 'Working…');
			return;
		}
		button.disabled = false;
		button.classList.remove('is-busy');
		button.textContent = button.getAttribute('data-label') || button.textContent;
		button.removeAttribute('data-label');
	}

	function setRowStatus(button, message, ok) {
		if (!button) {
			return;
		}
		var cell = button.closest('td') || button.parentNode;
		var status = cell.querySelector('.builder-relay-row-status');
		if (!status) {
			status = document.createElement('span');
			status.className = 'builder-relay-row-status';
			cell.appendChild(status);
		}
		status.textContent = message;
		status.classList.toggle('is-ok', !!ok);
		status.classList.toggle('is-err', !ok);
	}

	function escapeHtml(value) {
		var div = document.createElement('div');
		div.textContent = value == null ? '' : String(value);
		return div.innerHTML;
	}

	function switchTab(id) {
		document.querySelectorAll('.builder-relay-tabs [data-tab]').forEach(function (btn) {
			var on = btn.getAttribute('data-tab') === id;
			btn.classList.toggle('button-primary', on);
			btn.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		document.querySelectorAll('.builder-relay-panel').forEach(function (panel) {
			panel.hidden = panel.getAttribute('data-panel') !== id;
		});
		if (id === 'activity') {
			loadActivity();
		}
		if (id === 'library') {
			loadLibrary();
		}
	}

	function renderConnections(list) {
		var el = document.getElementById('br-connections');
		if (!el) {
			return;
		}
		if (!list.length) {
			el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(t('emptyConnections')) + '</p>';
			return;
		}
		el.innerHTML =
			'<table class="builder-relay-table"><thead><tr><th>' +
			escapeHtml(t('siteCol')) +
			'</th><th>' +
			escapeHtml(t('directionCol')) +
			'</th><th>' +
			escapeHtml(t('statusCol')) +
			'</th><th></th></tr></thead><tbody>' +
			list
				.map(function (row) {
					return (
						'<tr>' +
						'<td><strong>' +
						escapeHtml(row.remote_name || row.remote_url) +
						'</strong><br /><span class="builder-relay-muted">' +
						escapeHtml(row.remote_url) +
						'</span></td>' +
						'<td>' +
						escapeHtml(row.direction) +
						'</td>' +
						'<td>' +
						escapeHtml(row.enabled ? t('active') : t('paused')) +
						(row.last_ok ? '<br /><span class="builder-relay-muted">' + escapeHtml(sprintf(t('lastOk'), row.last_ok)) + '</span>' : '') +
						'</td>' +
						'<td class="builder-relay-actions">' +
						'<button type="button" class="button" data-act="test" data-id="' +
						row.id +
						'">' +
						escapeHtml(t('test')) +
						'</button>' +
						'<button type="button" class="button" data-act="pause" data-id="' +
						row.id +
						'" data-enabled="' +
						(row.enabled ? '0' : '1') +
						'">' +
						escapeHtml(row.enabled ? t('pause') : t('resume')) +
						'</button>' +
						'<button type="button" class="button" data-act="reverse" data-id="' +
						row.id +
						'">' +
						escapeHtml(t('bothWays')) +
						'</button>' +
						'<button type="button" class="button" data-act="delete" data-id="' +
						row.id +
						'">' +
						escapeHtml(t('remove')) +
						'</button>' +
						'</td></tr>'
					);
				})
				.join('') +
			'</tbody></table>';
	}

	function loadStatus() {
		return request('status').then(function (data) {
			var el = document.getElementById('br-status');
			if (el) {
				el.innerHTML =
					'<strong>' +
					escapeHtml(data.site_name) +
					'</strong> · ' +
					escapeHtml(data.site_url) +
					'<br /><span class="builder-relay-muted">' +
					escapeHtml(sprintf(t('siteId'), data.site_uuid)) +
					'</span>';
			}
			var serve = document.getElementById('br-serve');
			var receive = document.getElementById('br-receive');
			var autoRefresh = document.getElementById('br-auto-refresh');
			if (serve && data.settings) {
				serve.checked = !!data.settings.serve_enabled;
			}
			if (receive && data.settings) {
				receive.checked = !!data.settings.receive_enabled;
			}
			if (autoRefresh && data.settings) {
				autoRefresh.checked = false !== data.settings.auto_refresh_enabled;
			}
		});
	}

	function loadConnections() {
		return request('connections').then(function (data) {
			var list = data.connections || [];
			indexConnections(list);
			renderConnections(list);
			if (libraryItems.length) {
				renderLibrary();
			}
		});
	}

	function loadLibrary() {
		var el = document.getElementById('br-library');
		if (!el) {
			return;
		}
		request('library')
			.then(function (data) {
				libraryItems = data.items || [];
				renderLibrary();
			})
			.catch(function (err) {
				libraryItems = [];
				var summaryEl = document.getElementById('br-library-summary');
				if (summaryEl) {
					summaryEl.hidden = true;
					summaryEl.textContent = '';
				}
				el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(err.message) + '</p>';
			});
	}

	function renderLibrary() {
		var el = document.getElementById('br-library');
		var summary = document.getElementById('br-library-summary');
		if (!el) {
			return;
		}

		if (!libraryItems.length) {
			if (summary) {
				summary.hidden = true;
				summary.textContent = '';
			}
			el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(t('emptyLibrary')) + '</p>';
			return;
		}

		var visible = libraryItems.filter(itemMatches);
		var sites = {};
		var siteOrder = [];
		visible.forEach(function (item) {
			var key = String(item.connection_id || 0);
			if (!sites[key]) {
				sites[key] = { site: siteForItem(item), items: [] };
				siteOrder.push(key);
			}
			sites[key].items.push(item);
		});

		var allSites = {};
		libraryItems.forEach(function (item) {
			allSites[String(item.connection_id || 0)] = true;
		});
		var pageCount = libraryItems.filter(needsManualImport).length;
		if (summary) {
			summary.hidden = false;
			summary.innerHTML =
				statChip('is-sites', Object.keys(allSites).length, t('summarySites')) +
				statChip('is-items', libraryItems.length, t('summaryItems')) +
				statChip('is-pages', pageCount, t('summaryPages')) +
				(visible.length !== libraryItems.length ? statChip('is-showing', visible.length, t('showingLabel')) : '');
		}

		if (!visible.length) {
			el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(t('noLibraryMatch')) + '</p>';
			return;
		}

		var manySites = siteOrder.length > 2;
		el.innerHTML = siteOrder
			.map(function (key, index) {
				var group = sites[key];
				var families = {};
				group.items.forEach(function (item) {
					var family = itemFamily(item);
					if (!families[family]) {
						families[family] = [];
					}
					families[family].push(item);
				});
				var body = familyOrder
					.map(function (family) {
						return renderLibraryGroup(familyLabel(family), families[family] || []);
					})
					.join('');
				var open = !manySites || libraryQuery !== '' || libraryFilter !== 'all' || index === 0;
				var siteId = parseInt(key, 10) || 0;
				var siteRefresh =
					siteId > 0
						? '<div class="builder-relay-site-actions"><button type="button" class="button" data-refresh-connection="' +
						  siteId +
						  '">' +
						  escapeHtml(t('refreshThisSite')) +
						  '</button></div>'
						: '';
				return (
					'<details class="builder-relay-site-group"' +
					(open ? ' open' : '') +
					'>' +
					'<summary class="builder-relay-site-summary"><span class="builder-relay-site-name">' +
					escapeHtml(group.site.name) +
					'</span>' +
					(group.site.url
						? '<span class="builder-relay-muted">' + escapeHtml(group.site.url) + '</span>'
						: '') +
					'<span class="builder-relay-count">' +
					escapeHtml(sprintf(t('itemCount'), group.items.length)) +
					'</span></summary>' +
					siteRefresh +
					body +
					'</details>'
				);
			})
			.join('');
	}

	function loadActivity() {
		var el = document.getElementById('br-activity');
		if (!el) {
			return;
		}
		request('activity')
			.then(function (data) {
				var logs = data.logs || [];
				if (!logs.length) {
					el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(t('emptyActivity')) + '</p>';
					return;
				}
				el.innerHTML =
					'<table class="builder-relay-table"><thead><tr><th>' +
					escapeHtml(t('whenCol')) +
					'</th><th>' +
					escapeHtml(t('levelCol')) +
					'</th><th>' +
					escapeHtml(t('messageCol')) +
					'</th></tr></thead><tbody>' +
					logs
						.map(function (row) {
							return (
								'<tr><td class="builder-relay-muted">' +
								escapeHtml(row.created_at) +
								'</td><td>' +
								escapeHtml(row.level) +
								'</td><td>' +
								escapeHtml(row.message) +
								'</td></tr>'
							);
						})
						.join('') +
					'</tbody></table>';
			})
			.catch(function (err) {
				el.innerHTML = '<p class="builder-relay-empty">' + escapeHtml(err.message) + '</p>';
			});
	}

	function downloadJson(filename, data) {
		var blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
		var url = URL.createObjectURL(blob);
		var a = document.createElement('a');
		a.href = url;
		a.download = filename;
		a.click();
		URL.revokeObjectURL(url);
	}

	document.querySelectorAll('.builder-relay-tabs [data-tab]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			switchTab(btn.getAttribute('data-tab'));
		});
	});

	var createBtn = document.getElementById('br-create-code');
	if (createBtn) {
		createBtn.addEventListener('click', function () {
			showNotice('');
			request('pairing', { method: 'POST' })
				.then(function (data) {
					var box = document.getElementById('br-pairing-result');
					box.hidden = false;
					box.innerHTML =
						'<p>' +
						escapeHtml(t('giveCode')) +
						'</p><p class="builder-relay-code builder-relay-code-lg">' +
						escapeHtml(data.code) +
						'</p><p class="builder-relay-muted">' +
						escapeHtml(sprintf(t('expiresIn'), Math.round((data.expires_in || 0) / 60), data.site_url)) +
						'</p><p><button type="button" class="button" id="br-copy-code" data-code="' +
						escapeHtml(data.code) +
						'">' +
						escapeHtml(t('copyCode')) +
						'</button></p>';
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				});
		});
	}

	document.addEventListener('click', function (event) {
		var copy = event.target.closest('#br-copy-code');
		if (copy) {
			if (navigator.clipboard) {
				navigator.clipboard.writeText(copy.getAttribute('data-code') || '');
			}
			showNotice(t('copied'), 'success');
		}

		var act = event.target.closest('[data-act]');
		if (act) {
			if (act.disabled) {
				return;
			}
			var id = act.getAttribute('data-id');
			var action = act.getAttribute('data-act');
			var promise;
			if (action === 'test') {
				setBusy(act, true, t('testing'));
				setRowStatus(act, t('pinging'), true);
				promise = request('connections/' + id + '/test', { method: 'POST' }).then(function (data) {
					var name = data.site_name || t('remoteSite');
					showNotice(sprintf(t('testOk'), name), 'success');
					setRowStatus(act, t('reachable'), true);
					return loadConnections();
				});
			} else if (action === 'pause') {
				setBusy(act, true, t('saving'));
				promise = request('connections/' + id + '/pause', {
					method: 'POST',
					body: { enabled: act.getAttribute('data-enabled') === '1' },
				}).then(function () {
					showNotice(t('updated'), 'success');
					return loadConnections();
				});
			} else if (action === 'reverse') {
				setBusy(act, true, t('updating'));
				promise = request('connections/' + id + '/reverse', { method: 'POST' }).then(function (data) {
					var extra = data.pairing && data.pairing.code ? sprintf(t('pairingExtra'), data.pairing.code) : '';
					showNotice((data.message || t('updated')) + extra, 'success');
					return loadConnections();
				});
			} else if (action === 'delete') {
				if (!window.confirm(t('confirmRemove'))) {
					return;
				}
				setBusy(act, true, t('removing'));
				promise = request('connections/' + id, { method: 'DELETE' }).then(function () {
					showNotice(t('removed'), 'success');
					return loadConnections();
				});
			}
			if (promise) {
				promise.catch(function (err) {
					showNotice(err.message, 'error');
					setRowStatus(act, err.message, false);
				}).then(function () {
					if (document.body.contains(act)) {
						setBusy(act, false);
					}
				});
			}
		}

		var filterBtn = event.target.closest('[data-library-filter]');
		if (filterBtn) {
			setLibraryFilter(filterBtn.getAttribute('data-library-filter'));
			return;
		}

		var siteRefresh = event.target.closest('[data-refresh-connection]');
		if (siteRefresh) {
			event.preventDefault();
			if (siteRefresh.disabled) {
				return;
			}
			setBusy(siteRefresh, true, t('working'));
			request('refresh', {
				method: 'POST',
				body: { connection_id: parseInt(siteRefresh.getAttribute('data-refresh-connection'), 10) || 0 },
			})
				.then(function (data) {
					return afterRefresh(data, siteRefresh);
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				})
				.then(function () {
					if (document.body.contains(siteRefresh)) {
						setBusy(siteRefresh, false);
					}
				});
			return;
		}

		var pull = event.target.closest('[data-pull]');
		if (pull) {
			request('pull', {
				method: 'POST',
				body: {
					connection_id: parseInt(pull.getAttribute('data-connection'), 10),
					adapter: pull.getAttribute('data-adapter'),
					source_id: parseInt(pull.getAttribute('data-id'), 10),
				},
			})
				.then(function (data) {
					showNotice(
						data.ok ? sprintf(t('imported'), data.success) : t('importErrors'),
						data.ok ? 'success' : 'warning'
					);
					if (data.ok) {
						pull.disabled = true;
						pull.textContent = t('importedPage');
					}
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				});
		}
	});

	var addBtn = document.getElementById('br-add-connection');
	if (addBtn) {
		addBtn.addEventListener('click', function () {
			showNotice('');
			request('connections', {
				method: 'POST',
				body: {
					remote_url: document.getElementById('br-remote-url').value,
					pairing_code: document.getElementById('br-pairing-code').value,
				},
			})
				.then(function () {
					showNotice(t('connected'), 'success');
					document.getElementById('br-pairing-code').value = '';
					return loadConnections();
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				});
		});
	}

	var searchInput = document.getElementById('br-library-search');
	if (searchInput) {
		searchInput.addEventListener('input', function () {
			libraryQuery = searchInput.value || '';
			renderLibrary();
		});
	}

	function drainAutoSync(button) {
		return request('auto-sync', { method: 'POST', body: {} }).then(function (status) {
			var remaining = status && status.remaining ? status.remaining : 0;
			if (remaining > 0) {
				showNotice(sprintf(t('syncingTemplates'), remaining), 'info');
				return drainAutoSync(button);
			}
			return status;
		});
	}

	function afterRefresh(data, button) {
		var count = (data.items || []).length;
		var pending = data.pending_sync || 0;
		showNotice(sprintf(t('libraryUpdated'), count), 'success');
		loadLibrary();
		if (pending < 1) {
			return Promise.resolve();
		}
		showNotice(sprintf(t('syncingTemplates'), pending), 'info');
		if (button) {
			setBusy(button, true, t('working'));
		}
		return drainAutoSync(button).then(function () {
			showNotice(t('templatesSynced') + ' ' + sprintf(t('libraryUpdated'), count), 'success');
			loadLibrary();
		});
	}

	var refreshBtn = document.getElementById('br-refresh');
	if (refreshBtn) {
		refreshBtn.addEventListener('click', function () {
			showNotice('');
			setBusy(refreshBtn, true, t('working'));
			request('refresh', { method: 'POST', body: { connection_id: 0 } })
				.then(function (data) {
					return afterRefresh(data, refreshBtn);
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				})
				.then(function () {
					setBusy(refreshBtn, false);
				});
		});
	}

	var saveBtn = document.getElementById('br-save-settings');
	if (saveBtn) {
		saveBtn.addEventListener('click', function () {
			request('settings', {
				method: 'POST',
				body: {
					serve_enabled: document.getElementById('br-serve').checked,
					receive_enabled: document.getElementById('br-receive').checked,
					auto_refresh_enabled: document.getElementById('br-auto-refresh')
						? document.getElementById('br-auto-refresh').checked
						: true,
				},
			})
				.then(function () {
					showNotice(t('settingsSaved'), 'success');
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				});
		});
	}

	var exportBtn = document.getElementById('br-export');
	if (exportBtn) {
		exportBtn.addEventListener('click', function () {
			var id = document.getElementById('br-export-id').value;
			request('export/' + encodeURIComponent(id))
				.then(function (data) {
					downloadJson('builder-relay-' + id + '.json', data);
					showNotice(t('exportReady'), 'success');
				})
				.catch(function (err) {
					showNotice(err.message, 'error');
				});
		});
	}

	var importBtn = document.getElementById('br-import');
	if (importBtn) {
		importBtn.addEventListener('click', function () {
			var input = document.getElementById('br-import-file');
			if (!input.files || !input.files[0]) {
				showNotice(t('chooseFile'), 'error');
				return;
			}
			input.files[0].text().then(function (text) {
				var body;
				try {
					body = JSON.parse(text);
				} catch (e) {
					showNotice(t('invalidJson'), 'error');
					return;
				}
				return request('import', { method: 'POST', body: body }).then(function (data) {
					showNotice(
						data.ok ? sprintf(t('imported'), data.success) : data.message || t('importFailed'),
						data.ok ? 'success' : 'error'
					);
				});
			}).catch(function (err) {
				showNotice(err.message, 'error');
			});
		});
	}

	Promise.all([loadStatus(), loadConnections()]).catch(function (err) {
		showNotice(err.message, 'error');
	});
})();
