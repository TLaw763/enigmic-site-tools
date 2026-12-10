<?php
/**
 * Dev only (mounted by dev/docker-compose.yml): inside the containers, localhost:8081/8082
 * are not the other sites. Send requests to the compose service names instead, with the Host
 * header the site expects so WordPress doesn't redirect.
 */
const ENIGMIC_DEV_HOSTS = [
	'localhost:8081' => 'source',
	'localhost:8082' => 'dest',
];

add_filter(
	'enigmic_request_url',
	static function ( string $url ): string {
		foreach ( ENIGMIC_DEV_HOSTS as $public => $internal ) {
			$url = str_replace( "//$public", "//$internal", $url );
		}
		return $url;
	}
);

add_filter(
	'http_request_args',
	static function ( array $args, string $url ): array {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$map  = array_flip( ENIGMIC_DEV_HOSTS );
		if ( isset( $map[ $host ] ) ) {
			$args['headers']['Host'] = $map[ $host ];
		}
		return $args;
	},
	10,
	2
);
