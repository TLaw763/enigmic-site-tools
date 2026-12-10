<?php
// Prints "sha1  path" for every file under wp-content/uploads (sorted), for comparing sites.
$root = WP_CONTENT_DIR . '/uploads';
$out  = [];
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$out[] = sha1_file( $f->getPathname() ) . '  ' . substr( $f->getPathname(), strlen( $root ) + 1 );
}
sort( $out );
echo implode( "\n", $out ), "\n";
