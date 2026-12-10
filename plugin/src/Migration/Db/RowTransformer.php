<?php

namespace Enigmic\SiteTools\Migration\Db;

/**
 * Per-row rewrite while importing: search & replace, table-prefix renames, and rows that
 * must not come across from the source. Pure (no WordPress).
 */
final class RowTransformer {

	/** Options never imported: caches, host-specific, and this plugin's own source-side state. */
	private const SKIP_OPTIONS = '/^(?:_transient_|_site_transient_|wpe_|_wpe|wpengine|enigmic_|rewrite_rules$)/';

	/** Columns never rewritten. */
	private const SKIP_COLUMNS = [
		'posts' => [ 'guid' ],
		'users' => [ 'user_pass' ],
	];

	public int $skipped = 0;

	public function __construct(
		private Replacer $replacer,
		private string $source_prefix,
		private string $dest_prefix
	) {}

	public function replacer(): Replacer {
		return $this->replacer;
	}

	/**
	 * @param list<string>                                     $columns
	 * @param list<string|null|array{b: string}>               $row Binary values arrive as ['b' => raw bytes].
	 * @return list<string|null|array{b: string}>|null Null to skip the row.
	 */
	public function transform( string $suffix, array $columns, array $row ): ?array {
		$named = array_combine( $columns, $row );

		if ( 'options' === $suffix && isset( $named['option_name'] ) && is_string( $named['option_name'] ) ) {
			if ( preg_match( self::SKIP_OPTIONS, $named['option_name'] ) ) {
				++$this->skipped;
				return null;
			}
			$named['option_name'] = $this->prefixed( $named['option_name'] );
		}

		if ( 'usermeta' === $suffix && isset( $named['meta_key'] ) && is_string( $named['meta_key'] ) ) {
			$named['meta_key'] = $this->prefixed( $named['meta_key'] );
		}

		$skip = self::SKIP_COLUMNS[ $suffix ] ?? [];
		foreach ( $named as $column => $value ) {
			if ( is_string( $value ) && ! in_array( $column, $skip, true ) ) {
				$named[ $column ] = $this->replacer->replace( $value );
			}
		}

		return array_values( $named );
	}

	/**
	 * wp_user_roles, wp_capabilities, wp_user_level... keyed by the table prefix.
	 */
	private function prefixed( string $key ): string {
		if ( $this->source_prefix !== $this->dest_prefix && str_starts_with( $key, $this->source_prefix ) ) {
			return $this->dest_prefix . substr( $key, strlen( $this->source_prefix ) );
		}
		return $key;
	}
}
