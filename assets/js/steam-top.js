(function () {
	'use strict';

	var cfg = window.steamTopConfig || {};
	var i18n = cfg.i18n || {};
	var restUrl = cfg.restUrl || '/wp-json/steam-top/v1/';
	function normalizeLocale(raw) {
		var parts = String(raw || 'ru_RU').trim().split(/[_-]+/).filter(Boolean);
		var candidates = [];
		if (parts.length >= 2) {
			candidates.push(parts[0] + '-' + parts[1]);
		}
		if (parts.length >= 1) {
			candidates.push(parts[0]);
		}
		candidates.push('en');

		for (var i = 0; i < candidates.length; i++) {
			try {
				if (window.Intl && typeof window.Intl.getCanonicalLocales === 'function') {
					var canonical = window.Intl.getCanonicalLocales(candidates[i]);
					if (canonical && canonical.length) {
						return canonical[0];
					}
				} else {
					return candidates[i];
				}
			} catch (e) {
				// Try next fallback candidate.
			}
		}
		return 'en';
	}

	var locale = normalizeLocale(cfg.locale || 'ru_RU');

	function compareNames(a, b) {
		try {
			return String(a || '').localeCompare(String(b || ''), locale);
		} catch (e) {
			return String(a || '').localeCompare(String(b || ''));
		}
	}

	function t(key, fallback) {
		return Object.prototype.hasOwnProperty.call(i18n, key) ? i18n[key] : (fallback || key);
	}

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function formatNum(num) {
		try {
			return Number(num).toLocaleString(locale);
		} catch (e) {
			return String(num);
		}
	}

	function formatDate(ts) {
		if (!ts || ts <= 0) {
			return '';
		}
		try {
			return new Date(ts * 1000).toLocaleDateString(locale, {
				year: 'numeric',
				month: 'short',
				day: 'numeric'
			});
		} catch (e) {
			return new Date(ts * 1000).toISOString().slice(0, 10);
		}
	}

	/* Inline crisp SVG icons */
	function svgDeck(status) {
		var mark = '';
		if (status === 3) {
			mark = '<path d="M9.5 12.2l1.8 1.8 3.6-3.8" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>';
		} else if (status === 2) {
			mark = '<circle cx="12" cy="9.2" r="1" fill="currentColor"/><path d="M12 11.4v3.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>';
		} else if (status === 1) {
			mark = '<path d="M9.8 9.8l4.4 4.4m0-4.4l-4.4 4.4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>';
		} else {
			mark = '<path d="M10.4 9.8a1.7 1.7 0 1 1 2.4 1.6c-.6.3-.8.6-.8 1.2m0 2.1h.01" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round"/>';
		}
		return (
			'<svg viewBox="0 0 24 24" aria-hidden="true">' +
			'<rect x="2" y="5.5" width="20" height="13" rx="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/>' +
			'<circle cx="5.8" cy="12" r="1.2" fill="currentColor"/>' +
			'<circle cx="18.2" cy="12" r="1.2" fill="currentColor"/>' +
			mark +
			'</svg>'
		);
	}

	function svgGamepad() {
		return (
			'<svg viewBox="0 0 24 24" aria-hidden="true">' +
			'<path d="M6.5 8h11a3.5 3.5 0 0 1 3.4 2.7l1 4.3a2.8 2.8 0 0 1-4.8 2.5L15 15.5H9l-2.1 2a2.8 2.8 0 0 1-4.8-2.5l1-4.3A3.5 3.5 0 0 1 6.5 8z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>' +
			'<path d="M7.5 10.5v3M6 12h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>' +
			'<circle cx="15.5" cy="11.2" r="1" fill="currentColor"/>' +
			'<circle cx="17.5" cy="12.8" r="1" fill="currentColor"/>' +
			'</svg>'
		);
	}

	function svgGlobe() {
		return (
			'<svg viewBox="0 0 24 24" aria-hidden="true">' +
			'<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/>' +
			'<path d="M3 12h18M12 3a13 13 0 0 1 0 18M12 3a13 13 0 0 0 0 18" fill="none" stroke="currentColor" stroke-width="1.5"/>' +
			'</svg>'
		);
	}

	function svgExternal() {
		return (
			'<svg viewBox="0 0 24 24" width="13" height="13" aria-hidden="true">' +
			'<path d="M14 4h6v6M10 14L20 4M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
			'</svg>'
		);
	}

	/* In-memory response cache per page load */
	var memCache = {};

	function initWidget(root) {
		var raw = root.getAttribute('data-config');
		var initial = {};
		try {
			initial = JSON.parse(raw || '{}');
		} catch (e) {
			initial = {};
		}

		var state = {
			view: initial.view || 'all',
			activeTab: initial.activeTab || (initial.view === 'discounts' ? 'discounts' : 'top'),
			region: initial.region || 'RU',
			chart: initial.chart || 'concurrent',
			limit: Number(initial.limit) || 100,
			perPage: Number(initial.perPage) || 24,
			shown: Number(initial.perPage) || 24,
			deckFilter: initial.deckFilter || 'all', // all | compatible | verified
			gamepadOnly: Boolean(initial.gamepadOnly),
			russianOnly: Boolean(initial.russianOnly),
			search: '',
			sort: initial.sort || 'default',
			loading: true,
			error: '',
			stale: false,
			games: []
		};

		function buildUrl() {
			var params = new URLSearchParams();
			params.set('region', state.region);
			params.set('limit', String(state.limit));
			var sep = restUrl.indexOf('?') === -1 ? '?' : '&';
			if (state.activeTab === 'top') {
				params.set('chart', state.chart);
				return restUrl + 'top' + sep + params.toString();
			}
			return restUrl + 'discounts' + sep + params.toString();
		}

		function loadData(force) {
			var url = buildUrl();
			state.shown = state.perPage;
			if (!force && memCache[url]) {
				state.loading = false;
				state.error = '';
				state.stale = Boolean(memCache[url].stale);
				state.games = Array.isArray(memCache[url].games) ? memCache[url].games : [];
				render();
				return;
			}

			state.loading = true;
			state.error = '';
			render();

			fetch(url, { credentials: 'same-origin' })
				.then(function (resp) {
					if (!resp.ok) {
						throw new Error('HTTP ' + resp.status);
					}
					return resp.json();
				})
				.then(function (data) {
					if (buildUrl() !== url) {
						return;
					}
					memCache[url] = data;
					state.loading = false;
					state.error = '';
					state.stale = Boolean(data && data.stale);
					state.games = Array.isArray(data && data.games) ? data.games : [];
					render();
				})
				.catch(function () {
					if (buildUrl() !== url) {
						return;
					}
					state.loading = false;
					state.error = t('errorLoad', 'Could not load data from Steam API.');
					state.games = [];
					render();
				});
		}

		function getFilteredSortedGames() {
			var q = state.search.trim().toLowerCase();
			var list = state.games.filter(function (g) {
				if (state.deckFilter === 'compatible' && Number(g.steam_deck) < 2) {
					return false;
				}
				if (state.deckFilter === 'verified' && Number(g.steam_deck) !== 3) {
					return false;
				}
				if (state.gamepadOnly && g.gamepad !== 'full' && g.gamepad !== 'partial') {
					return false;
				}
				if (state.russianOnly && !(g.russian && g.russian.supported)) {
					return false;
				}
				if (q && String(g.name || '').toLowerCase().indexOf(q) === -1) {
					return false;
				}
				return true;
			});

			var sort = state.sort;
			if (sort === 'default' || sort === 'popular') {
				return list;
			}

			list = list.slice();
			list.sort(function (a, b) {
				var pa, pb;
				switch (sort) {
					case 'discount_desc':
						return (Number(b.discount_pct) || 0) - (Number(a.discount_pct) || 0) || (Number(a.rank) || 999) - (Number(b.rank) || 999);
					case 'discount_asc':
						return (Number(a.discount_pct) || 0) - (Number(b.discount_pct) || 0) || (Number(a.rank) || 999) - (Number(b.rank) || 999);
					case 'price_asc':
						pa = Number(a.final_price_cents);
						pb = Number(b.final_price_cents);
						if (pa < 0) pa = Number.MAX_SAFE_INTEGER;
						if (pb < 0) pb = Number.MAX_SAFE_INTEGER;
						return pa - pb;
					case 'price_desc':
						pa = Number(a.final_price_cents);
						pb = Number(b.final_price_cents);
						if (pa < 0) pa = -1;
						if (pb < 0) pb = -1;
						return pb - pa;
					case 'release_desc':
						return (Number(b.release_timestamp) || 0) - (Number(a.release_timestamp) || 0);
					case 'release_asc':
						pa = Number(a.release_timestamp) || Number.MAX_SAFE_INTEGER;
						pb = Number(b.release_timestamp) || Number.MAX_SAFE_INTEGER;
						return pa - pb;
					case 'rating_desc':
						return (Number(b.review_percent) || 0) - (Number(a.review_percent) || 0) || (Number(b.review_count) || 0) - (Number(a.review_count) || 0);
					case 'name_asc':
						return compareNames(a.name, b.name);
					default:
						return 0;
				}
			});
			return list;
		}

		function renderDeckBadge(deck) {
			var cls = 'is-deck-unknown';
			var title = t('deckUnknown');
			var shortLabel = t('deckUnknownShort');
			if (deck === 3) {
				cls = 'is-deck-verified';
				title = t('deckVerified');
				shortLabel = t('deckVerifiedShort');
			} else if (deck === 2) {
				cls = 'is-deck-playable';
				title = t('deckPlayable');
				shortLabel = t('deckPlayableShort');
			} else if (deck === 1) {
				cls = 'is-deck-unsupported';
				title = t('deckUnsupported');
				shortLabel = t('deckUnsupShort');
			}
			return (
				'<span class="steamtop-badge ' + cls + '" title="' + escHtml(title) + '">' +
				svgDeck(deck) +
				'<span>' + escHtml(shortLabel) + '</span>' +
				'</span>'
			);
		}

		function renderGamepadBadge(gamepad) {
			var cls = 'is-muted';
			var title = t('gamepadNone');
			var shortLabel = t('gamepadNoneShort');
			if (gamepad === 'full') {
				cls = 'is-gamepad-full';
				title = t('gamepadFull');
				shortLabel = t('gamepadFullShort');
			} else if (gamepad === 'partial') {
				cls = 'is-gamepad-partial';
				title = t('gamepadPartial');
				shortLabel = t('gamepadPartShort');
			}
			return (
				'<span class="steamtop-badge ' + cls + '" title="' + escHtml(title) + '">' +
				svgGamepad() +
				'<span>' + escHtml(shortLabel) + '</span>' +
				'</span>'
			);
		}

		function renderRussianBadge(ru) {
			if (ru && ru.supported) {
				var title = t('ruInterface');
				var shortLabel = t('ruShort');
				if (ru.audio) {
					title = t('ruAudio');
					shortLabel = t('ruAudioShort');
				} else if (ru.subtitles) {
					title = t('ruSubtitles');
					shortLabel = t('ruSubShort');
				}
				return (
					'<span class="steamtop-badge is-ru-yes" title="' + escHtml(title) + '">' +
					svgGlobe() +
					'<span>' + escHtml(shortLabel) + '</span>' +
					'</span>'
				);
			}
			return (
				'<span class="steamtop-badge is-muted" title="' + escHtml(t('ruNone')) + '">' +
				svgGlobe() +
				'<span>' + escHtml(t('ruNoneShort')) + '</span>' +
				'</span>'
			);
		}

		function renderPrice(g) {
			if (g.region_unavailable) {
				return '<div class="steamtop-price-box"><span class="steamtop-price-na">' + escHtml(t('unavailableRegion')) + '</span></div>';
			}
			if (g.is_free || Number(g.final_price_cents) === 0) {
				return '<div class="steamtop-price-box"><span class="steamtop-price-free">' + escHtml(t('freeToPlay')) + '</span></div>';
			}
			if (g.formatted_price) {
				var orig = (Number(g.discount_pct) > 0 && g.formatted_original)
					? '<span class="steamtop-price-original">' + escHtml(g.formatted_original) + '</span>'
					: '';
				return (
					'<div class="steamtop-price-box">' +
					orig +
					'<span class="steamtop-price-final">' + escHtml(g.formatted_price) + '</span>' +
					'</div>'
				);
			}
			return '<div class="steamtop-price-box"><span class="steamtop-price-na">—</span></div>';
		}

		function renderCard(g) {
			var url = escHtml(g.store_url || ('https://store.steampowered.com/app/' + g.appid + '/'));
			var name = escHtml(g.name || ('App ' + g.appid));
			var img = escHtml(g.image || '');
			var rankHtml = (state.activeTab === 'top' && Number(g.rank) > 0)
				? '<span class="steamtop-rank-badge">#' + escHtml(g.rank) + '</span>'
				: '';
			var discHtml = Number(g.discount_pct) > 0
				? '<span class="steamtop-discount-pill">-' + escHtml(g.discount_pct) + '%</span>'
				: '';

			var stats = [];
			if (state.activeTab === 'top') {
				if (Number(g.concurrent_in_game) > 0) {
					stats.push('<span>' + escHtml(formatNum(g.concurrent_in_game)) + ' ' + escHtml(t('onlineNow')) + '</span>');
				}
				if (Number(g.peak_in_game) > 0) {
					stats.push('<span>' + escHtml(t('peakToday')) + ': ' + escHtml(formatNum(g.peak_in_game)) + '</span>');
				}
			}
			if (Number(g.review_percent) > 0) {
				var revClass = Number(g.review_percent) >= 70 ? 'steamtop-stat-positive' : '';
				stats.push('<span class="' + revClass + '">' + escHtml(g.review_percent) + '% ' + escHtml(t('reviewsPositive')) + '</span>');
			}
			var relStr = formatDate(g.release_timestamp);
			if (relStr) {
				stats.push('<span>' + escHtml(t('releaseLabel')) + ' ' + escHtml(relStr) + '</span>');
			}

			return (
				'<article class="steamtop-card">' +
					'<a class="steamtop-thumb-link" href="' + url + '" target="_blank" rel="noopener noreferrer">' +
						'<img src="' + img + '" alt="' + name + '" loading="lazy" decoding="async" />' +
						rankHtml +
						discHtml +
					'</a>' +
					'<div class="steamtop-card-body">' +
						'<h3 class="steamtop-title">' +
							'<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + name + '</a>' +
						'</h3>' +
						(stats.length ? '<div class="steamtop-stats">' + stats.join('') + '</div>' : '') +
						'<div class="steamtop-badges">' +
							renderDeckBadge(Number(g.steam_deck) || 0) +
							renderGamepadBadge(g.gamepad || 'none') +
							renderRussianBadge(g.russian) +
						'</div>' +
						'<div class="steamtop-card-footer">' +
							renderPrice(g) +
							'<a class="steamtop-steam-link" href="' + url + '" target="_blank" rel="noopener noreferrer">' +
								'<span>' + escHtml(t('openInSteam')) + '</span>' +
								svgExternal() +
							'</a>' +
						'</div>' +
					'</div>' +
				'</article>'
			);
		}

		function hasActiveFilters() {
			return state.deckFilter !== 'all' || state.gamepadOnly || state.russianOnly || state.search.trim() !== '' || state.sort !== 'default';
		}

		var shellReady = false;
		var isComposing = false;
		var headerEl = null;
		var resultsEl = null;
		var searchInputEl = null;
		var deckSelectEl = null;
		var sortSelectEl = null;
		var gamepadBtnEl = null;
		var russianBtnEl = null;

		function ensureShell() {
			if (shellReady) {
				return;
			}
			var sortOptions = [
				['default', t('sortDefault')],
				['discount_desc', t('sortDiscountDesc')],
				['discount_asc', t('sortDiscountAsc')],
				['price_asc', t('sortPriceAsc')],
				['price_desc', t('sortPriceDesc')],
				['release_desc', t('sortReleaseDesc')],
				['release_asc', t('sortReleaseAsc')],
				['rating_desc', t('sortRatingDesc')],
				['name_asc', t('sortNameAsc')]
			].map(function (opt) {
				return '<option value="' + escHtml(opt[0]) + '">' + escHtml(opt[1]) + '</option>';
			}).join('');

			var deckOptions = [
				['all', t('filterDeckAll')],
				['compatible', t('filterDeckCompat')],
				['verified', t('filterDeckVerified')]
			].map(function (opt) {
				return '<option value="' + escHtml(opt[0]) + '">' + escHtml(opt[1]) + '</option>';
			}).join('');

			root.innerHTML =
				'<div class="steamtop-header"></div>' +
				'<div class="steamtop-toolbar">' +
					'<input type="search" class="steamtop-search" placeholder="' + escHtml(t('searchPlaceholder')) + '" aria-label="' + escHtml(t('searchPlaceholder')) + '" />' +
					'<select class="steamtop-select" data-action="deck" aria-label="Steam Deck">' + deckOptions + '</select>' +
					'<button type="button" class="steamtop-filter-chip" data-action="gamepad" aria-pressed="false">' +
						svgGamepad() + '<span>' + escHtml(t('filterGamepad')) + '</span>' +
					'</button>' +
					'<button type="button" class="steamtop-filter-chip" data-action="russian" aria-pressed="false">' +
						svgGlobe() + '<span>' + escHtml(t('filterRussian')) + '</span>' +
					'</button>' +
					'<select class="steamtop-select" data-action="sort" aria-label="' + escHtml(t('sortLabel')) + '">' + sortOptions + '</select>' +
				'</div>' +
				'<div class="steamtop-results"></div>';

			headerEl = root.querySelector('.steamtop-header');
			resultsEl = root.querySelector('.steamtop-results');
			searchInputEl = root.querySelector('.steamtop-search');
			deckSelectEl = root.querySelector('[data-action="deck"]');
			sortSelectEl = root.querySelector('[data-action="sort"]');
			gamepadBtnEl = root.querySelector('[data-action="gamepad"]');
			russianBtnEl = root.querySelector('[data-action="russian"]');
			shellReady = true;
		}

		function renderResults() {
			ensureShell();
			var filtered = getFilteredSortedGames();
			var visible = filtered.slice(0, state.shown);

			var bodyHtml = '';
			if (state.loading) {
				bodyHtml =
					'<div class="steamtop-state-box">' +
						'<span class="steamtop-spinner" aria-hidden="true"></span>' +
						'<span>' + escHtml(t('loading')) + '</span>' +
					'</div>';
			} else if (state.error) {
				bodyHtml =
					'<div class="steamtop-state-box">' +
						'<p>' + escHtml(state.error) + '</p>' +
						'<button type="button" class="steamtop-btn-primary" data-action="retry">' + escHtml(t('retry')) + '</button>' +
					'</div>';
			} else if (filtered.length === 0) {
				bodyHtml =
					'<div class="steamtop-state-box">' +
						'<p>' + escHtml(t('noResults')) + '</p>' +
						(hasActiveFilters() ? '<button type="button" class="steamtop-btn-primary" data-action="reset">' + escHtml(t('resetFilters')) + '</button>' : '') +
					'</div>';
			} else {
				var cardsHtml = visible.map(renderCard).join('');
				var moreHtml = filtered.length > visible.length
					? '<div class="steamtop-more-wrap"><button type="button" class="steamtop-btn-primary" data-action="more">' + escHtml(t('loadMore')) + ' (' + escHtml(filtered.length - visible.length) + ')</button></div>'
					: '';
				bodyHtml = '<div class="steamtop-grid">' + cardsHtml + '</div>' + moreHtml;
			}

			var staleHtml = state.stale
				? '<div class="steamtop-notice">' + escHtml(t('staleNotice')) + '</div>'
				: '';

			var metaHtml = !state.loading && !state.error
				? '<div class="steamtop-meta-bar">' +
					'<span>' + escHtml(t('shownCount')) + ' ' + escHtml(visible.length) + ' ' + escHtml(t('ofWord')) + ' ' + escHtml(filtered.length) + '</span>' +
					(hasActiveFilters() ? '<button type="button" class="steamtop-reset-btn" data-action="reset">' + escHtml(t('resetFilters')) + '</button>' : '') +
				  '</div>'
				: '';

			resultsEl.innerHTML = staleHtml + metaHtml + bodyHtml;
		}

		function render() {
			ensureShell();

			var tabsHtml = '';
			if (state.view === 'all') {
				tabsHtml =
					'<div class="steamtop-tabs" role="tablist">' +
						'<button type="button" role="tab" class="steamtop-tab-btn ' + (state.activeTab === 'top' ? 'is-active' : '') + '" data-action="tab" data-value="top" aria-selected="' + (state.activeTab === 'top' ? 'true' : 'false') + '">' + escHtml(t('tabTop')) + '</button>' +
						'<button type="button" role="tab" class="steamtop-tab-btn ' + (state.activeTab === 'discounts' ? 'is-active' : '') + '" data-action="tab" data-value="discounts" aria-selected="' + (state.activeTab === 'discounts' ? 'true' : 'false') + '">' + escHtml(t('tabDiscounts')) + '</button>' +
					'</div>';
			}

			var chartSwitchHtml = '';
			if (state.activeTab === 'top') {
				chartSwitchHtml =
					'<div class="steamtop-segmented">' +
						'<button type="button" class="steamtop-seg-btn ' + (state.chart === 'concurrent' ? 'is-active' : '') + '" data-action="chart" data-value="concurrent">' + escHtml(t('chartConcurrent')) + '</button>' +
						'<button type="button" class="steamtop-seg-btn ' + (state.chart === 'most_played' ? 'is-active' : '') + '" data-action="chart" data-value="most_played">' + escHtml(t('chartMostPlayed')) + '</button>' +
					'</div>';
			}

			var regionSwitchHtml =
				'<div class="steamtop-segmented">' +
					'<button type="button" class="steamtop-seg-btn ' + (state.region === 'RU' ? 'is-active' : '') + '" data-action="region" data-value="RU">' + escHtml(t('regionRU')) + '</button>' +
					'<button type="button" class="steamtop-seg-btn ' + (state.region === 'KZ' ? 'is-active' : '') + '" data-action="region" data-value="KZ">' + escHtml(t('regionKZ')) + '</button>' +
				'</div>';

			headerEl.innerHTML =
				tabsHtml +
				'<div class="steamtop-switchers">' +
					chartSwitchHtml +
					regionSwitchHtml +
				'</div>';

			if (searchInputEl && !isComposing && searchInputEl.value !== state.search) {
				searchInputEl.value = state.search;
			}
			if (deckSelectEl) {
				deckSelectEl.value = state.deckFilter;
			}
			if (sortSelectEl) {
				sortSelectEl.value = state.sort;
			}
			if (gamepadBtnEl) {
				gamepadBtnEl.classList.toggle('is-active', state.gamepadOnly);
				gamepadBtnEl.setAttribute('aria-pressed', state.gamepadOnly ? 'true' : 'false');
			}
			if (russianBtnEl) {
				russianBtnEl.classList.toggle('is-active', state.russianOnly);
				russianBtnEl.setAttribute('aria-pressed', state.russianOnly ? 'true' : 'false');
			}

			renderResults();
		}

		root.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-action]');
			if (!btn || !root.contains(btn)) {
				return;
			}
			var action = btn.getAttribute('data-action');
			var value = btn.getAttribute('data-value');

			if (action === 'tab' && value && value !== state.activeTab) {
				state.activeTab = value;
				state.sort = 'default';
				loadData(false);
			} else if (action === 'region' && value && value !== state.region) {
				state.region = value;
				loadData(false);
			} else if (action === 'chart' && value && value !== state.chart) {
				state.chart = value;
				loadData(false);
			} else if (action === 'gamepad') {
				state.gamepadOnly = !state.gamepadOnly;
				state.shown = state.perPage;
				render();
			} else if (action === 'russian') {
				state.russianOnly = !state.russianOnly;
				state.shown = state.perPage;
				render();
			} else if (action === 'more') {
				state.shown += state.perPage;
				render();
			} else if (action === 'reset') {
				state.deckFilter = 'all';
				state.gamepadOnly = false;
				state.russianOnly = false;
				state.search = '';
				state.sort = 'default';
				state.shown = state.perPage;
				render();
			} else if (action === 'retry') {
				loadData(true);
			}
		});

		root.addEventListener('change', function (e) {
			var el = e.target.closest('[data-action]');
			if (!el || !root.contains(el)) {
				return;
			}
			var action = el.getAttribute('data-action');
			if (action === 'deck') {
				state.deckFilter = el.value;
				state.shown = state.perPage;
				render();
			} else if (action === 'sort') {
				state.sort = el.value;
				state.shown = state.perPage;
				render();
			}
		});

		root.addEventListener('compositionstart', function (e) {
			if (e.target && e.target.classList.contains('steamtop-search')) {
				isComposing = true;
			}
		});

		root.addEventListener('compositionend', function (e) {
			if (e.target && e.target.classList.contains('steamtop-search')) {
				isComposing = false;
				state.search = e.target.value;
				state.shown = state.perPage;
				renderResults();
			}
		});

		root.addEventListener('input', function (e) {
			if (e.target && e.target.classList.contains('steamtop-search')) {
				if (isComposing || e.isComposing) {
					return;
				}
				state.search = e.target.value;
				state.shown = state.perPage;
				renderResults();
			}
		});

		loadData(false);
	}

	function boot() {
		var nodes = document.querySelectorAll('.steamtop-app[data-config]');
		for (var i = 0; i < nodes.length; i++) {
			if (!nodes[i].getAttribute('data-steamtop-init')) {
				nodes[i].setAttribute('data-steamtop-init', '1');
				initWidget(nodes[i]);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
