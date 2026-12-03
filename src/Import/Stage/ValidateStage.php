<?php

namespace MigrateX\Import\Stage;

use MigrateX\Archive\Format;
use MigrateX\Database\ReplacementRules;
use MigrateX\Filesystem\Paths;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\Logger;

/**
 * Decides whether this archive can be restored here and works out what has to be
 * rewritten: URLs, filesystem paths and the table prefix.
 */
final class ValidateStage implements Stage {

	public function name(): string {
		return 'validate';
	}

	public function label(): string {
		return __( 'Checking compatibility…', 'migratex' );
	}

	public function weight(): int {
		return 1;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		$package = (array) $job->get( 'package', array() );

		if ( (int) ( $package['format'] ?? 0 ) < 1 || (int) $package['format'] > Format::VERSION ) {
			return StageResult::fail( 'om_format', __( 'This archive was made by a newer version of MigrateX. Update the plugin and try again.', 'migratex' ) );
		}

		if ( ! empty( $package['multisite'] ) || is_multisite() ) {
			return StageResult::fail( 'om_multisite', __( 'Multisite networks are not supported yet. Both the archive and this site must be single-site installs.', 'migratex' ) );
		}

		$src_prefix = (string) ( $package['db_prefix'] ?? '' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_]{1,40}$/', $src_prefix ) ) {
			return StageResult::fail( 'om_prefix', __( 'The archive reports an invalid database table prefix.', 'migratex' ) );
		}

		$staging = Paths::job( $job->id() ) . '/staging';
		if ( ! is_file( $staging . '/' . Format::DATABASE ) ) {
			return StageResult::fail( 'om_no_database', __( 'The archive contains no database.', 'migratex' ) );
		}

		$dst_prefix = (string) $wpdb->base_prefix;

		$job->set( 'src_prefix', $src_prefix );
		$job->set( 'dst_prefix', $dst_prefix );
		$job->set( 'charset', (string) ( $package['db_charset'] ?? '' ) );
		// The automatic address rules, and the ones the person typed before starting. One map, applied in one
		// pass by SerializedReplacer, longest search first (see ReplacementRules::merge()).
		$custom    = (array) $job->get( 'custom_replacements', array() );
		$automatic = $this->replacements( $package );
		$job->set( 'pairs', ReplacementRules::merge( $automatic, $custom ) );
		if ( $custom ) {
			Logger::log( $job->id(), sprintf( '[DB] %d custom find & replace rule(s) will be applied together with %d automatic address rule(s).', count( $custom ), count( $automatic ) ) );
			foreach ( ReplacementRules::warnings( $custom ) as $warning ) {
				Logger::log( $job->id(), '[DB] ' . $warning );
			}
		}

		if ( version_compare( (string) ( $package['wp_version'] ?? '0' ), get_bloginfo( 'version' ), '>' ) ) {
			Logger::log( $job->id(), sprintf( 'Archive is from WordPress %s; this site runs %s.', $package['wp_version'], get_bloginfo( 'version' ) ) );
		}

		return StageResult::next();
	}

	/**
	 * Search => replacement strings applied to every text value in the restored database.
	 *
	 * @param array<string,mixed> $package
	 * @return array<string,string>
	 */
	private function replacements( array $package ): array {
		$pairs = array();
		$add   = static function ( string $from, string $to ) use ( &$pairs ): void {
			if ( '' !== $from && $from !== $to ) {
				$pairs[ $from ] = $to;
			}
		};

		$scheme_less = static function ( string $url ): string {
			return (string) preg_replace( '#^https?:#i', '', $url );
		};

		$source = array(
			'home' => untrailingslashit( (string) ( $package['home_url'] ?? '' ) ),
			'site' => untrailingslashit( (string) ( $package['site_url'] ?? '' ) ),
		);
		$target = array(
			'home' => untrailingslashit( home_url() ),
			'site' => untrailingslashit( site_url() ),
		);

		foreach ( array( 'home', 'site' ) as $kind ) {
			$add( $source[ $kind ], $target[ $kind ] );
			// Protocol-relative references (//example.com/...) are common in themes and builders.
			$add( $scheme_less( $source[ $kind ] ), $scheme_less( $target[ $kind ] ) );
		}

		$add( untrailingslashit( (string) ( $package['content_dir'] ?? '' ) ), Paths::content() );
		$add( untrailingslashit( (string) ( $package['abspath'] ?? '' ) ), untrailingslashit( wp_normalize_path( ABSPATH ) ) );

		return (array) apply_filters( 'migratex_replacements', $pairs, $package );
	}
}
