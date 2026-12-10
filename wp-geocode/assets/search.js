( function () {
	'use strict';

	function setUpForm( form ) {
		var button = form.querySelector( '.wpgc-locate' );
		var status = form.querySelector( '.wpgc-form-status' );
		var query = form.elements.wpgc_q;
		var lat = form.elements.wpgc_lat;
		var lng = form.elements.wpgc_lng;

		// A typed address replaces a previously detected location.
		query.addEventListener( 'input', function () {
			lat.value = lng.value = '';
		} );

		if ( ! navigator.geolocation || ! window.isSecureContext ) {
			return;
		}

		button.hidden = false;
		button.addEventListener( 'click', function () {
			status.textContent = button.dataset.working;
			navigator.geolocation.getCurrentPosition(
				function ( position ) {
					// About 100 m: enough to search, without putting an exact position in the address bar.
					lat.value = position.coords.latitude.toFixed( 3 );
					lng.value = position.coords.longitude.toFixed( 3 );
					query.value = '';
					status.textContent = '';
					form.requestSubmit();
				},
				function () {
					status.textContent = button.dataset.failed;
				},
				{ timeout: 10000, maximumAge: 60000 }
			);
		} );
	}

	// Built with DOM methods so titles are never treated as HTML.
	function popup( pin, directions ) {
		var box = document.createElement( 'div' );
		box.className = 'wpgc-popup';

		function add( tag, parent ) {
			return parent.appendChild( document.createElement( tag ) );
		}

		var title = add( 'a', box );
		title.className = 'wpgc-popup-title';
		title.href = pin.url;
		title.textContent = pin.title;
		if ( pin.thumb ) {
			var image = add( 'img', box );
			image.src = pin.thumb;
			image.alt = '';
		}
		add( 'span', box ).textContent = pin.distance;
		var link = add( 'a', box );
		link.href = pin.directions;
		link.target = '_blank';
		link.rel = 'noopener noreferrer';
		link.textContent = directions;

		return box;
	}

	function setUpLeaflet( results, data ) {
		var map = L.map( results.querySelector( '.wpgc-map' ), { scrollWheelZoom: false, maxZoom: 19 } );
		var group = L.markerClusterGroup( { showCoverageOnHover: false } );
		var icon = L.icon( {
			iconUrl: data.imageUrl + 'marker-icon.png',
			iconRetinaUrl: data.imageUrl + 'marker-icon-2x.png',
			iconSize: [ 25, 41 ],
			iconAnchor: [ 12, 41 ],
			popupAnchor: [ 0, -36 ]
		} );

		L.tileLayer( data.tileUrl, {
			maxZoom: 19,
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors'
		} ).addTo( map );

		// A single post's map has no searched point.
		if ( ! data.centre ) {
			var only = data.pins[ 0 ];
			L.marker( [ only.lat, only.lng ], { icon: icon, title: only.title } ).addTo( map );
			map.setView( [ only.lat, only.lng ], 15 );
			return;
		}

		var points = data.pins.map( function ( pin ) {
			group.addLayer( L.marker( [ pin.lat, pin.lng ], { icon: icon, title: pin.title } ).bindPopup( popup( pin, data.directions ), { autoPanPaddingTopLeft: [ 50, 10 ] } ) );
			return [ pin.lat, pin.lng ];
		} );

		// The searched point, drawn differently from the results.
		L.circleMarker( data.centre, { radius: 7, color: '#fff', weight: 2, fillColor: '#1d6fd6', fillOpacity: 1 } ).addTo( map );
		points.push( data.centre );

		map.fitBounds( points, { padding: [ 40, 40 ], maxZoom: 15 } );
		map.addLayer( group );
	}

	// Reuse Google's script if another plugin already added it; loading it twice breaks both.
	function loadGoogle( key ) {
		return new Promise( function ( resolve, reject ) {
			var waited = 0;
			function check() {
				if ( window.google && google.maps && google.maps.importLibrary ) {
					resolve();
				} else if ( ( waited += 100 ) > 10000 ) {
					reject();
				} else {
					setTimeout( check, 100 );
				}
			}
			if ( ! ( window.google && google.maps ) && ! document.querySelector( 'script[src*="maps.googleapis.com/maps/api/js"]' ) ) {
				var script = document.createElement( 'script' );
				script.src = 'https://maps.googleapis.com/maps/api/js?loading=async&key=' + encodeURIComponent( key );
				script.async = true;
				script.onerror = reject;
				document.head.appendChild( script );
			}
			check();
		} );
	}

	// Position in screen pixels at a zoom level, for deciding which pins overlap.
	function toPixel( pin, zoom ) {
		var scale = 256 * Math.pow( 2, zoom );
		var sin = Math.max( -0.9999, Math.min( 0.9999, Math.sin( pin.lat * Math.PI / 180 ) ) );
		return {
			x: ( pin.lng + 180 ) / 360 * scale,
			y: ( 0.5 - Math.log( ( 1 + sin ) / ( 1 - sin ) ) / ( 4 * Math.PI ) ) * scale
		};
	}

	function groupPins( pins, zoom ) {
		var groups = [];
		pins.forEach( function ( pin ) {
			var at = toPixel( pin, zoom );
			var near = groups.find( function ( group ) {
				return Math.abs( group.at.x - at.x ) < 40 && Math.abs( group.at.y - at.y ) < 40;
			} );
			if ( near ) {
				near.pins.push( pin );
			} else {
				groups.push( { at: at, pins: [ pin ] } );
			}
		} );
		return groups;
	}

	function setUpGoogle( results, data ) {
		var canvas = results.querySelector( '.wpgc-map' );
		var maxZoom = 19;

		function failed() {
			canvas.hidden = true;
		}

		loadGoogle( data.googleKey ).then( function () {
			return Promise.all( [ google.maps.importLibrary( 'maps' ), google.maps.importLibrary( 'marker' ) ] );
		} ).then( function ( libraries ) {
			var Marker = libraries[ 1 ].AdvancedMarkerElement;
			if ( ! data.centre ) {
				var only = { lat: data.pins[ 0 ].lat, lng: data.pins[ 0 ].lng };
				new Marker( { map: new libraries[ 0 ].Map( canvas, { center: only, zoom: 15, mapId: data.mapId } ), position: only, title: data.pins[ 0 ].title } );
				return;
			}

			var centre = { lat: data.centre[ 0 ], lng: data.centre[ 1 ] };
			var map = new libraries[ 0 ].Map( canvas, { center: centre, zoom: 12, maxZoom: maxZoom, mapId: data.mapId } );
			// keepClear() does the panning, so Google's own is turned off.
			var info = new libraries[ 0 ].InfoWindow( { disableAutoPan: true } );
			var markers = [];

			function addMarker( position, title, content, onClick ) {
				var options = { map: map, position: position, title: title, gmpClickable: !! onClick };
				if ( content ) {
					options.content = content;
				}
				var marker = new Marker( options );
				if ( onClick ) {
					marker.addEventListener( 'gmp-click', function () {
						onClick( marker );
					} );
				}
				return marker;
			}

			function open( marker, content ) {
				// Google keeps a header row for its close button. Putting a single
				// place's name there avoids an empty band above it.
				if ( info.setHeaderContent ) {
					info.setHeaderContent( content.classList.contains( 'wpgc-popup' ) ? content.querySelector( '.wpgc-popup-title' ) : null );
				}
				info.setContent( content );
				// The popup is still settling when it first appears, and grows again when
				// its photo arrives, so check more than once.
				google.maps.event.addListenerOnce( info, 'domready', function () {
					setTimeout( keepClear, 50 );
					setTimeout( keepClear, 450 );
				} );
				content.querySelectorAll( 'img' ).forEach( function ( image ) {
					image.addEventListener( 'load', function () {
						setTimeout( keepClear, 50 );
					}, { once: true } );
				} );
				info.open( { map: map, anchor: marker } );
			}

			// Pan so the popup is clear of the buttons along the top of the map. On
			// a narrow map, such as a phone's, centre it as well.
			function keepClear() {
				var bubble = canvas.querySelector( '.gm-style-iw-c' );
				if ( ! bubble ) {
					return;
				}
				var area = canvas.getBoundingClientRect();
				var box = bubble.getBoundingClientRect();
				var left = box.left - area.left;
				var top = box.top - area.top;
				var buttons = 60;
				var pinHeight = 45;
				var wantLeft, wantTop;

				if ( area.width < 600 ) {
					wantLeft = ( area.width - box.width ) / 2;
					wantTop = Math.max( buttons, ( area.height - box.height - pinHeight ) / 2 );
				} else {
					wantLeft = Math.max( 10, Math.min( left, area.width - box.width - 10 ) );
					wantTop = Math.max( buttons, Math.min( top, area.height - box.height - pinHeight ) );
				}

				var dx = Math.round( left - wantLeft );
				var dy = Math.round( top - wantTop );
				if ( Math.abs( dx ) < 2 && Math.abs( dy ) < 2 ) {
					return;
				}

				// Move at once rather than with panBy's animation, so that a later
				// check measures where the popup really is.
				var projection = map.getProjection();
				var centre = projection.fromLatLngToPoint( map.getCenter() );
				var scale = Math.pow( 2, map.getZoom() );
				map.moveCamera( {
					center: projection.fromPointToLatLng( new google.maps.Point( centre.x + dx / scale, centre.y + dy / scale ) )
				} );
			}

			function boundsOf( pins ) {
				var bounds = new google.maps.LatLngBounds();
				pins.forEach( function ( pin ) {
					bounds.extend( { lat: pin.lat, lng: pin.lng } );
				} );
				return bounds;
			}

			function groupMarker( pins ) {
				var badge = document.createElement( 'div' );
				badge.className = 'wpgc-group';
				badge.textContent = pins.length;
				var bounds = boundsOf( pins );

				return addMarker( bounds.getCenter(), data.group.replace( '%s', pins.length ), badge, function ( marker ) {
					// Zooming cannot separate pins at one spot, so list them instead.
					if ( groupPins( pins, maxZoom ).length > 1 ) {
						map.fitBounds( bounds, 60 );
						return;
					}
					var list = document.createElement( 'div' );
					pins.forEach( function ( pin ) {
						list.appendChild( popup( pin, data.directions ) );
					} );
					open( marker, list );
				} );
			}

			function draw() {
				markers.forEach( function ( marker ) {
					marker.map = null;
				} );
				markers = [];
				info.close();

				groupPins( data.pins, map.getZoom() ).forEach( function ( group ) {
					if ( 1 === group.pins.length ) {
						var pin = group.pins[ 0 ];
						markers.push( addMarker( { lat: pin.lat, lng: pin.lng }, pin.title, null, function ( marker ) {
							open( marker, popup( pin, data.directions ) );
						} ) );
					} else {
						markers.push( groupMarker( group.pins ) );
					}
				} );
			}

			var dot = document.createElement( 'div' );
			dot.className = 'wpgc-centre';
			addMarker( centre, '', dot );

			var bounds = boundsOf( data.pins );
			bounds.extend( centre );
			map.fitBounds( bounds, 40 );

			google.maps.event.addListenerOnce( map, 'idle', function () {
				if ( map.getZoom() > 15 ) {
					map.setZoom( 15 );
				}
				draw();
				map.addListener( 'zoom_changed', draw );
			} );
		} ).catch( failed );
	}

	function start() {
		document.querySelectorAll( 'form.wpgc-search' ).forEach( setUpForm );
		document.querySelectorAll( '.wpgc-results' ).forEach( function ( results ) {
			var json = results.querySelector( '.wpgc-map-data' );
			if ( ! json ) {
				return;
			}
			var data = JSON.parse( json.textContent );
			if ( 'google' === data.provider ) {
				setUpGoogle( results, data );
			} else if ( window.L && L.markerClusterGroup ) {
				setUpLeaflet( results, data );
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
