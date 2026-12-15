<?php
/**
 * Send N orders for the same slot at the same moment. Prints JSON: {accepted, full, other}.
 *
 * Usage: php concurrent.php <base-url> <nonce> <slot> <item-id> <n>
 *
 * @package RestaurantMenu
 */

[ , $base, $nonce, $slot, $item, $n ] = $argv;
$mh      = curl_multi_init();
$handles = array();
for ( $i = 0; $i < (int) $n; $i++ ) {
	$ch = curl_init( rtrim( $base, '/' ) . '/wp-json/restaurant-menu/v1/orders' );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => array( 'Content-Type: application/json', "X-WP-Nonce: $nonce" ),
			CURLOPT_POSTFIELDS     => json_encode(
				array(
					'items' => array( array( 'id' => (int) $item, 'qty' => 1 ) ),
					'slot'  => $slot,
					'name'  => "Customer $i",
					'phone' => '5550100' . str_pad( (string) $i, 3, '0', STR_PAD_LEFT ),
				)
			),
			CURLOPT_TIMEOUT        => 60,
		)
	);
	curl_multi_add_handle( $mh, $ch );
	$handles[] = $ch;
}
do {
	$status = curl_multi_exec( $mh, $running );
	if ( $running ) {
		curl_multi_select( $mh );
	}
} while ( $running && CURLM_OK === $status );
$counts = array( 'accepted' => 0, 'full' => 0, 'other' => 0, 'samples' => array() );
foreach ( $handles as $ch ) {
	$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	if ( 201 === $code ) {
		++$counts['accepted'];
	} elseif ( 409 === $code ) {
		++$counts['full'];
	} else {
		++$counts['other'];
		if ( count( $counts['samples'] ) < 3 ) {
			$counts['samples'][] = $code . ' ' . substr( (string) curl_multi_getcontent( $ch ), 0, 200 );
		}
	}
}
echo json_encode( $counts );
