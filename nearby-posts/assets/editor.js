( function () {
	'use strict';

	var box = document.querySelector( '.wpgc-box' );
	if ( ! box || ! window.L ) {
		return;
	}

	var config = window.wpgcEditor;
	var el = function ( id ) {
		return document.getElementById( 'wpgc-' + id );
	};
	var query = el( 'query' );
	var latInput = el( 'lat' );
	var lngInput = el( 'lng' );
	var label = el( 'address' );
	var status = el( 'status' );
	var marker = null;
	var request = 0;
	var autoLabel = ''; // The label Find filled in, if any.

	var map = L.map( el( 'map' ), { scrollWheelZoom: false } ).setView( [ 20, 0 ], 1 );
	L.tileLayer( config.tileUrl, {
		maxZoom: 19,
		attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors'
	} ).addTo( map );

	// The box can be resized or opened after the map is built.
	if ( window.ResizeObserver ) {
		new ResizeObserver( function () {
			map.invalidateSize();
		} ).observe( el( 'map' ) );
	}

	var icon = L.icon( {
		iconUrl: config.imageUrl + 'marker-icon.png',
		iconRetinaUrl: config.imageUrl + 'marker-icon-2x.png',
		iconSize: [ 25, 41 ],
		iconAnchor: [ 12, 41 ]
	} );

	function say( message, isWarning ) {
		status.textContent = message;
		status.className = isWarning ? 'wpgc-warning' : '';
	}

	function valid( lat, lng ) {
		return isFinite( lat ) && isFinite( lng ) && Math.abs( lat ) <= 90 && Math.abs( lng ) <= 180;
	}

	function showPin( lat, lng, recentre ) {
		if ( marker ) {
			marker.setLatLng( [ lat, lng ] );
		} else {
			marker = L.marker( [ lat, lng ], { draggable: true, icon: icon } ).addTo( map );
			marker.on( 'dragend', function () {
				place( marker.getLatLng() );
			} );
		}
		if ( recentre ) {
			map.setView( [ lat, lng ], 16 );
		}
	}

	function setFields( lat, lng ) {
		latInput.value = Number( lat.toFixed( 7 ) );
		lngInput.value = Number( lng.toFixed( 7 ) );
	}

	function place( point ) {
		point = point.wrap();
		request++;
		setFields( point.lat, point.lng );
		showPin( point.lat, point.lng, false );
		say( config.text.placed );
	}

	function removePin() {
		if ( marker ) {
			map.removeLayer( marker );
			marker = null;
		}
	}

	function fromFields() {
		if ( '' === latInput.value.trim() || '' === lngInput.value.trim() ) {
			removePin();
			return;
		}
		var lat = Number( latInput.value );
		var lng = Number( lngInput.value );
		if ( ! valid( lat, lng ) ) {
			removePin();
			say( config.text.badCoords, true );
			return;
		}
		showPin( lat, lng, true );
		say( config.text.placed );
	}

	function find() {
		var text = query.value.trim();
		if ( ! text ) {
			return;
		}

		// "45.5, -122.6" needs no lookup.
		var match = text.match( /^\(?\s*(-?\d+(?:\.\d+)?)\s*[,\s]\s*(-?\d+(?:\.\d+)?)\s*\)?$/ );
		if ( match ) {
			var lat = Number( match[ 1 ] );
			var lng = Number( match[ 2 ] );
			if ( ! valid( lat, lng ) ) {
				say( config.text.badCoords, true );
				return;
			}
			request++;
			setFields( lat, lng );
			showPin( lat, lng, true );
			say( config.text.placed );
			return;
		}

		var mine = ++request;
		var body = new URLSearchParams( {
			action: 'wpgc_geocode',
			post_id: box.dataset.post,
			nonce: box.dataset.lookup,
			query: text
		} );
		say( config.text.searching );

		fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( reply ) {
				if ( mine !== request ) {
					return; // A newer action replaced this lookup.
				}
				if ( ! reply.success ) {
					var data = reply.data || {};
					say( 'wpgc_not_found' === data.code ? config.text.notFound : ( data.message || config.text.failed ), true );
					return;
				}
				setFields( reply.data.lat, reply.data.lng );
				showPin( reply.data.lat, reply.data.lng, true );
				// Never overwrite a label the editor wrote.
				if ( '' === label.value || label.value === autoLabel ) {
					autoLabel = label.value = text.slice( 0, 255 );
				}
				say( config.text.found.replace( '%s', reply.data.label ) );
			} )
			.catch( function () {
				if ( mine === request ) {
					say( config.text.failed, true );
				}
			} );
	}

	el( 'find' ).addEventListener( 'click', find );
	query.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault(); // Do not submit the post.
			find();
		}
	} );
	query.addEventListener( 'input', function () {
		say( query.value.trim() ? config.text.pressFind : '' );
	} );
	latInput.addEventListener( 'change', fromFields );
	lngInput.addEventListener( 'change', fromFields );
	map.on( 'click', function ( event ) {
		place( event.latlng );
	} );
	el( 'remove' ).addEventListener( 'click', function () {
		request++;
		latInput.value = lngInput.value = label.value = query.value = '';
		removePin();
		map.setView( [ 20, 0 ], 1 );
		say( config.text.removed );
	} );

	if ( latInput.value && lngInput.value ) {
		showPin( Number( latInput.value ), Number( lngInput.value ), true );
	}
}() );
