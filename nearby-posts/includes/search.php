<?php
/**
 * Radius search.
 *
 * @package Nearby_Posts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Find public posts within a radius of a point, nearest first.
 *
 * A bounding box narrows the rows in the database, then the great-circle
 * distance is worked out here, so no database trig functions are needed.
 *
 * @param float  $lat    Centre latitude.
 * @param float  $lng    Centre longitude.
 * @param float  $radius Radius in the given units.
 * @param string $units  'mi' or 'km'.
 * @return array[] Keys post_id, lat, lng, address, distance.
 */
function wpgc_find_nearby( $lat, $lng, $radius, $units = 'mi' ) {
	global $wpdb;

	$earth = 'km' === $units ? 6371.0 : 3958.8;
	$angle = $radius / $earth;
	$delta = rad2deg( $angle );
	$types = wpgc_get_settings()['post_types'];

	$where  = array( "p.post_status = 'publish'", "p.post_password = ''" );
	$where[] = 'p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
	$values = $types;

	$where[]  = 'l.lat BETWEEN %f AND %f';
	$values[] = $lat - $delta;
	$values[] = $lat + $delta;

	// Longitude limits do not apply when the circle reaches a pole.
	if ( abs( $lat ) + $delta < 90 ) {
		$span = rad2deg( asin( min( 1, sin( $angle ) / cos( deg2rad( $lat ) ) ) ) );
		$west = $lng - $span;
		$east = $lng + $span;

		if ( $west < -180 ) {
			$where[]  = '(l.lng >= %f OR l.lng <= %f)';
			$values[] = $west + 360;
			$values[] = $east;
		} elseif ( $east > 180 ) {
			$where[]  = '(l.lng >= %f OR l.lng <= %f)';
			$values[] = $west;
			$values[] = $east - 360;
		} else {
			$where[]  = 'l.lng BETWEEN %f AND %f';
			$values[] = $west;
			$values[] = $east;
		}
	}

	$sql    = 'SELECT l.post_id, l.lat, l.lng, l.address FROM %i l INNER JOIN %i p ON p.ID = l.post_id WHERE ' . implode( ' AND ', $where );
	$values = array_merge( array( wpgc_table(), $wpdb->posts ), $values );

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only fixed text and placeholders are concatenated.
	$rows  = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
	$found = array();

	foreach ( (array) $rows as $row ) {
		$a = sin( deg2rad( $row['lat'] - $lat ) / 2 ) ** 2
			+ cos( deg2rad( $lat ) ) * cos( deg2rad( (float) $row['lat'] ) ) * sin( deg2rad( $row['lng'] - $lng ) / 2 ) ** 2;

		$distance = 2 * $earth * asin( min( 1, sqrt( $a ) ) );

		if ( $distance <= $radius ) {
			$found[] = array(
				'post_id'  => (int) $row['post_id'],
				'lat'      => (float) $row['lat'],
				'lng'      => (float) $row['lng'],
				'address'  => $row['address'],
				'distance' => $distance,
			);
		}
	}

	usort(
		$found,
		function ( $a, $b ) {
			return $a['distance'] <=> $b['distance'];
		}
	);

	return $found;
}
