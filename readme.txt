=== Steam Top & Discounts ===
Tags: steam, games, discounts, steam deck, top 100
Requires at least: 6.3
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Official Steam Top-100 charts and current regional discounts (Russia and Kazakhstan) with Steam Deck, gamepad, and Russian language badges.

== Description ==

Displays official Steam Top-100 charts and current Steam store discounts for Russia (RUB) and Kazakhstan (KZT) directly via public Steam Web APIs (no API key required).

* Official Steam Top-100 (Playing Now & Weekly Most Played).
* Current Steam discounts for Russia (RU) and Kazakhstan (KZ) with instant region switcher.
* Steam Deck compatibility icon (Verified, Playable, Unsupported, Unknown) on every game.
* Gamepad support badge (Full, Partial, None) and Russian language badge (Voice, Subtitles, Interface).
* Direct links to the Steam store page opening in a new tab.
* Filters: Steam Deck compatible only (or Verified only), gamepad support only, Russian language only, and live search.
* Sorting: by popularity/rank, discount %, price (low/high), release date (newest/oldest), user reviews, and name.
* Transient caching with stale-cache fallback and Russian, English, and Chinese (Simplified) localization.

Author: Горшков Сергей Владимирович — https://nookbat.ru/

== Installation ==

1. Upload the zip in Plugins -> Add New -> Upload Plugin and activate it.
2. Add `[steam_top]`, `[steam_top_games]`, or `[steam_discounts]` to any page or post.
3. Optional: configure defaults and cache lifetime under Settings -> Steam Top.

== Changelog ==

= 0.1.1 =
* Fixes: fallback metadata lookup for region-restricted Top-100 titles (e.g. Cyberpunk 2077 in RU), persistent object-cache transient invalidation, IME-safe search input, and BCP 47 locale normalization for alphabetical sorting.

= 0.1.0 =
* First release: official Steam Top-100, RU/KZ discounts, Steam Deck/gamepad/Russian badges, filters, sorting, REST API, and RU/EN/ZH localization.
