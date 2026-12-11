# Nearby Posts

A WordPress plugin that adds locations to posts and lets visitors find the ones near them, with every match pinned on a map. It uses OpenStreetMap out of the box, with no account or key, or Google Maps with your own keys.

Requires WordPress 6.4+ and PHP 7.4+.

## Features

- A Location box on the post screen: enter GPS coordinates or an address, and drag the pin to correct it.
- Visitor search by address or current location, within a chosen radius.
- Results as a list or a grid of photo cards, nearest first, with directions links.
- A map, address, coordinates and directions link on each post.

## Installation

1. Zip the `nearby-posts` folder. The ZIP of the whole repository that GitHub offers won't install.
2. In WordPress, go to **Plugins > Add New > Upload Plugin**, upload the zip and activate it.
3. Look over **Settings > Nearby Posts**.
4. Edit a post, add its location and save.
5. Add the **Nearby search** block, or the `[wpgc_search]` shortcode, to a page.

Use `[wpgc_map]` to choose where a post's map appears. Add `details="no"` to leave out the address and coordinates.

## Using Google Maps (optional)

OpenStreetMap works with no setup. To use Google Maps instead, set up the following in [Google Cloud](https://console.cloud.google.com/google/maps-apis), where billing must be enabled:

- A **browser key** for the Maps JavaScript API, restricted to your website address. Visitors can see this key, so the restriction matters.
- A **server key** for the Geocoding API, restricted to your server, with a daily quota.
- A **map ID**, created under Map Management.

Then go to **Settings > Nearby Posts**, set **Map service** to **Google Maps** and enter all three. Visitors keep seeing OpenStreetMap until both keys are saved, and the post editor always uses OpenStreetMap. Google may charge you for use.

## External services and privacy

The plugin sends data to OpenStreetMap, or to Google Maps if you choose it, to look up addresses and draw maps. See the [plugin readme](nearby-posts/readme.txt) for what is sent and when.

## Licence

[GPL-3.0-or-later](nearby-posts/LICENSE). The bundled [Leaflet](https://github.com/Leaflet/Leaflet) (BSD-2-Clause) and [Leaflet.markercluster](https://github.com/Leaflet/Leaflet.markercluster) (MIT) keep their own licences.
