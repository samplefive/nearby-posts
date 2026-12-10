=== Nearby Posts ===
Contributors: samplefive
Tags: map, geolocation, location, nearby, store locator
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Add locations to posts and let visitors find the ones near them, with every match pinned on a map.

== Description ==

Give your posts a place, then let visitors search for what is nearby. It uses OpenStreetMap out of the box, with no account or key, or Google Maps with your own keys.

**For editors**

* A Location box on the post screen, in both the block and classic editors.
* Enter GPS coordinates, or type an address and press Find.
* Drag the pin or click the map to correct the position.
* A warning when an address cannot be found.

**For visitors**

* Search by address or with "Use my location", within a chosen radius.
* A map of every match, with crowded pins grouped and counted.
* Results as a list or a grid of photo cards, nearest first, with directions links.
* A map, address, coordinates and directions link on each post.

**Adding it to your site**

* Search: the "Nearby search" block, or the `[wpgc_search]` shortcode.
* A post's own map appears under the post. To choose the spot, use `[wpgc_map]`. Add `details="no"` to leave out the address and coordinates.

Choose the post types, default radius, radius choices, miles or kilometres, layout and map service under Settings > Nearby Posts.

== External services ==

This plugin relies on outside services to look up addresses and draw maps. Nothing is sent anywhere until someone uses a feature that needs it.

**OpenStreetMap Nominatim** (address lookup)
Used when an editor presses Find, and, in OpenStreetMap mode, when a visitor searches by address. It receives the address typed, your site's address and language, and your server's IP address. Answers are cached on your site.
[Usage policy](https://operations.osmfoundation.org/policies/nominatim/) and [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

The public service has limited capacity: at most one request a second, no autocomplete, and access can be withdrawn. You are responsible for following its policy. You can point the plugin at another Nominatim-compatible service on the settings page.

**OpenStreetMap tiles** (map images)
Loaded by the browser of anyone viewing a map in OpenStreetMap mode, and in the post editor. The tile server receives their IP address, browser details, your site's address and which part of the map they view.
[Tile usage policy](https://operations.osmfoundation.org/policies/tiles/) and [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy). The tile address can be changed on the settings page.

**Google Maps Platform** (only if you choose Google Maps and enter both keys)
The visitor's browser loads Google's Maps JavaScript API when a map is shown, sending Google their IP address, browser details and your site's address. When a visitor searches by address, your server sends that address to the Geocoding API. Google may charge you for this use. The post editor still uses OpenStreetMap.
[Terms](https://cloud.google.com/maps-platform/terms) and [privacy policy](https://policies.google.com/privacy).

**Directions links** open Google Maps with the destination's coordinates, only when a visitor clicks one.

== Privacy ==

"Use my location" asks the visitor's browser for their position, rounds it to about 100 metres and puts it in the search page's address. The plugin does not save it. To limit abuse of address lookup, a keyed hash of a visitor's IP address is kept for one minute.

== Installation ==

1. Upload the plugin and activate it.
2. Look over Settings > Nearby Posts.
3. Edit a post, add its location in the Location box and save.
4. Add the "Nearby search" block to a page.

For Google Maps, create a browser key restricted to your website (Maps JavaScript API), a server key restricted to your server (Geocoding API) and a map ID, then enter them on the settings page.

== Frequently Asked Questions ==

= Do I need a Google account? =

No. OpenStreetMap is the default and needs no key.

= Why does the editor use OpenStreetMap when Google Maps is chosen? =

Google's terms limit how its lookup results may be stored and shown. Saved locations come from OpenStreetMap or from coordinates you type, so they stay usable with either map.

= What happens to my locations if I delete the plugin? =

They are kept, unless you tick "Delete all saved locations and settings" first.

= Visitors see "Too many searches" =

Each visitor may make 20 new address lookups a minute. If your site sits behind a proxy that makes all visitors look the same, raise the number with the `wpgc_lookup_limit` filter.

== Source code ==

The bundled libraries are minified. Their sources:

* [Leaflet 1.9.4](https://github.com/Leaflet/Leaflet), BSD 2-Clause licence.
* [Leaflet.markercluster 2.0.0](https://github.com/Leaflet/Leaflet.markercluster), MIT licence.

== Changelog ==

= 0.5.0 =
* First version prepared for public release.
