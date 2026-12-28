(function () {
	'use strict';

	var cfg = window.builderRelayCloud || {};
	var root = cfg.root || '';
	var nonce = cfg.nonce || '';
	var appUrl = cfg.appUrl || '';
	var i18n = cfg.i18n || {};

	function t(key, fallback) {
		return i18n[key] || fallback || key;
	}

	function sprintf(template, value) {
		return String(template).replace('%s', value != null ? String(value) : '');
	}

	function request(path, options) {
		options = options || {};
		var init = {
			method: options.method || 'GET',
			headers: { 'X-WP-Nonce': nonce },
			credentials: 'same-origin',
		};
		if (options.body) {
			init.headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(options.body);
		}
		return fetch(root + path, init).then(function (res) {
			return res.json().then(function (body) {
				if (!res.ok) {
					throw new Error(body.message || t('requestFailed', 'Request failed.'));
				}
				return body;
			});
		});
	}

	function setText(id, text, hidden) {
		var el = document.getElementById(id);
		if (!el) {
			return;
		}
		el.textContent = text || '';
		el.hidden = !!hidden;
	}

	function setHidden(id, hidden) {
		var el = document.getElementById(id);
		if (el) {
			el.hidden = !!hidden;
		}
	}

	function setBadge(text, state) {
		var badge = document.getElementById('br-cloud-status-badge');
		if (!badge) {
			return;
		}
		badge.textContent = text;
		badge.className = 'builder-relay-status-' + state;
	}

	function setMyAccountHref(url) {
		var link = document.getElementById('br-cloud-my-account');
		if (!link || !url) {
			return;
		}
		link.href = url;
	}

	function openPairingTab(url) {
		if (!url) {
			return;
		}
		var win = window.open(url, '_blank', 'noopener,noreferrer');
		if (!win) {
			// Popup blocked — the visible button still works.
			return;
		}
	}

	function renderStatus(data) {
		var plan = document.getElementById('br-cloud-plan');
		var connect = document.getElementById('br-cloud-connect');
		var disconnect = document.getElementById('br-cloud-disconnect');
		var badge = document.getElementById('br-cloud-status-badge');
		if (!badge) {
			return;
		}

		if (data.app_url) {
			appUrl = data.app_url;
			setMyAccountHref(appUrl);
		}

		if (data.connected) {
			setBadge(t('connected'), 'ok');
			var who = data.account_email || data.store_name || '';
			setText('br-cloud-account-line', who ? sprintf(t('connectedAs'), who) : t('connected'), false);
			if (plan) {
				var ents = data.entitlements || {};
				var label = data.plan_label || '';
				var max = ents.max_connections != null ? ents.max_connections : ents.max_site_pairs;
				var parts = [];
				if (label) {
					parts.push(sprintf(t('plan'), label));
				}
				if (max != null && max !== '') {
					parts.push(sprintf(t('sitePairs'), max));
				}
				if (ents.max_servers != null && ents.max_servers !== '') {
					parts.push(sprintf(t('maxServers', 'Servers: %s'), ents.max_servers));
				}
				if (ents.max_clients != null && ents.max_clients !== '') {
					parts.push(sprintf(t('maxClients', 'Clients: %s'), ents.max_clients));
				}
				plan.hidden = !parts.length;
				plan.textContent = parts.join(' · ');
			}
			setHidden('br-cloud-my-account', false);
			setHidden('br-cloud-connected-panel', false);
			setHidden('br-cloud-disconnected-panel', true);
			if (data.sync_error || data.event_error) {
				var cloudErr = [];
				if (data.sync_error) {
					cloudErr.push(data.sync_error);
				}
				if (data.event_error) {
					cloudErr.push(data.event_error);
				}
				setText('br-cloud-status', cloudErr.join(' '), false);
			} else {
				setHidden('br-cloud-status', true);
			}
			if (connect) {
				connect.hidden = true;
			}
			if (disconnect) {
				disconnect.hidden = false;
			}
		} else {
			setBadge(t('notConnected'), 'off');
			setText(
				'br-cloud-account-line',
				data.mock ? t('notConnectedMock') : t('notConnectedHint'),
				false
			);
			if (plan) {
				plan.hidden = true;
			}
			setHidden('br-cloud-my-account', true);
			setHidden('br-cloud-connected-panel', true);
			setHidden('br-cloud-disconnected-panel', false);
			if (connect) {
				connect.hidden = false;
			}
			if (disconnect) {
				disconnect.hidden = true;
			}
		}
	}

	function showPairing(data) {
		var box = document.getElementById('br-cloud-pairing');
		if (!box) {
			return;
		}
		box.hidden = false;
		var url = data.pairing_url || '';
		var code = data.pairing_code || '';
		var openLabel = t('openCloud', 'Open Builder Relay Cloud');
		box.innerHTML =
			'<p>' +
			t('polling') +
			'</p>' +
			(url
				? '<p><a class="button button-primary" id="br-cloud-open-pairing" href="' +
				  url +
				  '" target="_blank" rel="noopener noreferrer">' +
				  openLabel +
				  '</a></p>'
				: '') +
			(code ? '<p class="builder-relay-code">' + code + '</p>' : '');
		if (url) {
			openPairingTab(url);
		}
		return data.pairing_id;
	}

	function poll(pairingId, tries) {
		tries = tries || 0;
		return request('cloud/pairing/' + encodeURIComponent(pairingId)).then(function (data) {
			if (data.connected) {
				var box = document.getElementById('br-cloud-pairing');
				if (box) {
					box.hidden = true;
				}
				return request('cloud/status').then(renderStatus);
			}
			if (tries > 90) {
				throw new Error(t('polling'));
			}
			return new Promise(function (resolve) {
				setTimeout(function () {
					resolve(poll(pairingId, tries + 1));
				}, 2000);
			});
		});
	}

	var consentBox = document.getElementById('br-cloud-consent');
	var connectBtn = document.getElementById('br-cloud-connect');

	function syncConnectEnabled() {
		if (!connectBtn) {
			return;
		}
		connectBtn.disabled = !consentBox || !consentBox.checked;
	}

	if (consentBox) {
		consentBox.addEventListener('change', syncConnectEnabled);
		syncConnectEnabled();
	}

	if (connectBtn) {
		connectBtn.addEventListener('click', function () {
			if (!consentBox || !consentBox.checked) {
				setText('br-cloud-status', t('consentRequired'), false);
				return;
			}
			connectBtn.disabled = true;
			connectBtn.textContent = t('connecting');
			request('cloud/connect', { method: 'POST', body: { consent: true } })
				.then(function (data) {
					var id = showPairing(data);
					if (!id) {
						throw new Error(t('requestFailed', 'Request failed.'));
					}
					return poll(id);
				})
				.catch(function (err) {
					setText('br-cloud-status', err.message, false);
				})
				.then(function () {
					connectBtn.textContent = t('connect');
					syncConnectEnabled();
				});
		});
	}

	var disconnectBtn = document.getElementById('br-cloud-disconnect');
	if (disconnectBtn) {
		disconnectBtn.addEventListener('click', function () {
			request('cloud/disconnect', { method: 'POST' })
				.then(function () {
					if (consentBox) {
						consentBox.checked = false;
					}
					syncConnectEnabled();
					setText('br-cloud-status', t('disconnected'), false);
					return request('cloud/status').then(renderStatus);
				})
				.catch(function (err) {
					setText('br-cloud-status', err.message, false);
				});
		});
	}

	var resyncBtn = document.getElementById('br-cloud-resync');
	if (resyncBtn) {
		resyncBtn.addEventListener('click', function () {
			resyncBtn.disabled = true;
			request('cloud/resync', { method: 'POST' })
				.then(function () {
					setText('br-cloud-status', t('resyncOk', 'Cloud pairs were applied.'), false);
				})
				.catch(function (err) {
					setText('br-cloud-status', err.message, false);
				})
				.then(function () {
					resyncBtn.disabled = false;
				});
		});
	}

	if (document.getElementById('builder-relay-cloud')) {
		if (appUrl) {
			setMyAccountHref(appUrl);
		}
		request('cloud/status').then(renderStatus).catch(function (err) {
			setText('br-cloud-status', err.message, false);
		});
	}
})();
