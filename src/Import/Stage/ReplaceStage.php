<?php

namespace MigrateX\Import\Stage;

use MigrateX\Database\Connection;
use MigrateX\Database\Keyset;
use MigrateX\Database\PrefixMigrator;
use MigrateX\Database\ReplacementRules;
use MigrateX\Database\SerializedReplacer;
use MigrateX\Database\Sql;
use MigrateX\Database\TableInfo;
use MigrateX\Database\TempTables;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\Logger;

/**
 * Rewrites the restored data for its new home, inside the scratch tables.
 *
 *  1. Table-prefix keys (roles, capabilities) if the prefix changed.
 *  2. Source URLs and paths to this site's, in every text column, without breaking
 *     PHP serialized strings (see SerializedReplacer).
 *  3. siteurl and home set explicitly to this site's addresses.
 *
 * Only rows that actually contain a search string are fetched: MySQL filters with
 * INSTR() and the keyset cursor walks just the matches.
 *
 * Re-running a batch is harmless unless a replacement contains its own search string
 * (for example http://a.test -> http://a.test/blog), in which case a batch repeated
 * after a hard crash would expand twice. Batches are short and committed
 * immediately, so the window is the few milliseconds between UPDATE and save.
 *
 * Cursor:
 *   ready   tables have been listed
 *   tables  [{t: scratch table, key: [..], cols: [..]}]
 *   i       index of the table being processed
 *   after   primary key of the last row handled in that table
 */
final class ReplaceStage implements Stage {

	private const BATCH_ROWS = 100;

	public function name(): string {
		return 'replace';
	}

	public function label(): string {
		return __( 'Updating addresses…', 'migratex' );
	}

	public function weight(): int {
		return 12;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		$conn = new Connection( $wpdb, (string) $job->get( 'charset', '' ) );
		$conn->prepareSession();
		$info     = new TableInfo( $wpdb );
		$src      = (string) $job->get( 'src_prefix' );
		$dst      = (string) $job->get( 'dst_prefix' );
		$replacer = new SerializedReplacer( (array) $job->get( 'pairs', array() ) );

		if ( ! $job->cursor( 'ready' ) ) {
			$error = PrefixMigrator::migrate( $conn, $src, $dst, TempTables::TMP . $dst . 'options', TempTables::TMP . $dst . 'usermeta' );
			if ( null !== $error ) {
				return StageResult::fail( 'om_prefix', $error );
			}

			$job->setCursor( 'tables', $replacer->isEmpty() ? array() : $this->plan( $info, (array) $job->get( 'tmp_tables', array() ), $dst ) );
			$job->setCursor( 'i', 0 );
			$job->setCursor( 'after', array() );
			$job->setCursor( 'ready', true );
			$budget->commit();
		}

		$plan  = (array) $job->cursor( 'tables', array() );
		$index = (int) $job->cursor( 'i', 0 );
		$after = (array) $job->cursor( 'after', array() );

		while ( $index < count( $plan ) && ! $budget->exhausted() ) {
			$entry = $plan[ $index ];
			$rows  = $this->fetch( $conn, $info, $replacer, $entry, $after );
			$count = count( $rows );
			$last  = $count ? array_intersect_key( end( $rows ), array_flip( $entry['key'] ) ) : array();

			// Each row is handed over and dropped from the batch, so a 10 MB value is not kept alive by
			// the batch while its replacement is being built.
			for ( $n = 0; $n < $count; $n++ ) {
				$row        = $rows[ $n ];
				$rows[ $n ] = null;
				$error      = $this->updateRow( $conn, $info, $replacer, $entry, $row );
				if ( null !== $error ) {
					return StageResult::fail( 'om_replace', $error );
				}
			}
			unset( $row );

			if ( $count < self::BATCH_ROWS ) {
				++$index;
				$after = array();
			} else {
				$after = $last;
			}

			$job->setCursor( 'i', $index );
			$job->setCursor( 'after', $after );
			$job->setStageProgress( min( 0.95, $index / max( 1, count( $plan ) ) ) );
			$job->setDetail(
				array(
					'table'        => $plan[ min( $index, count( $plan ) - 1 ) ]['t'] ?? '',
					'tables_done'  => $index,
					'tables_total' => count( $plan ),
				)
			);
			$budget->commit();
			$budget->unit();
		}

		if ( $index < count( $plan ) ) {
			return StageResult::more();
		}

		$custom = (array) $job->get( 'custom_replacements', array() );
		if ( $custom ) {
			Logger::log( $job->id(), sprintf( '[DB] Applied %d custom find & replace rule(s) across %d tables', count( $custom ), count( $plan ) ) );
		}

		if ( $replacer->unparsableCount() > 0 ) {
			Logger::log( $job->id(), sprintf( '%d serialized value(s) could not be parsed and were left unchanged.', $replacer->unparsableCount() ) );
		}

		return $this->pinSiteAddress( $conn, $dst );
	}

	/**
	 * Which tables need scanning and which of their columns can hold text.
	 *
	 * @param string[] $tables
	 * @return array<int,array{t:string,key:string[],cols:string[]}>
	 */
	private function plan( TableInfo $info, array $tables, string $dst ): array {
		$plan = array();

		foreach ( $tables as $table ) {
			$key = $info->primaryKey( $table );
			if ( ! $key ) {
				continue; // Without a primary key a row cannot be addressed for an UPDATE.
			}

			$cols = array();
			foreach ( $info->columns( $table ) as $column ) {
				if ( $column['generated'] || ! Sql::isTextType( $column['type'] ) || in_array( $column['name'], $key, true ) ) {
					continue;
				}
				// Columns that name things (option and meta keys, post types, logins...) are never rewritten.
				if ( ReplacementRules::isProtectedColumn( $column['name'] ) ) {
					continue;
				}
				// A post's GUID is its permanent identifier, not a link, and must not change.
				if ( 'guid' === $column['name'] && TempTables::TMP . $dst . 'posts' === $table ) {
					continue;
				}
				$cols[] = $column['name'];
			}

			if ( $cols ) {
				$plan[] = array(
					't'    => $table,
					'key'  => $key,
					'cols' => $cols,
				);
			}
		}

		return $plan;
	}

	/**
	 * @param array{t:string,key:string[],cols:string[]} $entry
	 * @param array<string,string>                      $after
	 * @return array<int,array<string,string|null>>
	 */
	private function fetch( Connection $conn, TableInfo $info, SerializedReplacer $replacer, array $entry, array $after ): array {
		$conditions = array();
		foreach ( $entry['cols'] as $column ) {
			foreach ( $replacer->needles() as $needle ) {
				$conditions[] = 'INSTR(' . Sql::ident( $column ) . ',' . Sql::quote( $needle ) . ') > 0';
			}
		}

		$select = array_merge( $entry['key'], $entry['cols'] );
		$sql    = 'SELECT ' . implode( ',', array_map( array( Sql::class, 'ident' ), $select ) ) . ' FROM ' . Sql::ident( $entry['t'] ) . ' WHERE ';
		$sql   .= $after ? Keyset::after( $info, $entry['t'], $entry['key'], $after ) . ' AND ' : '';
		$sql   .= '(' . implode( ' OR ', $conditions ) . ')';
		$sql   .= ' ORDER BY ' . implode( ',', array_map( array( Sql::class, 'ident' ), $entry['key'] ) ) . ' LIMIT ' . self::BATCH_ROWS;

		$rows = $conn->select( $sql );
		if ( null === $rows ) {
			throw new \RuntimeException( esc_html( $conn->error() ) );
		}

		return $rows;
	}

	/**
	 * @param array{t:string,key:string[],cols:string[]} $entry
	 * @param array<string,string|null>                 $row   Emptied column by column as values are replaced.
	 * @return string|null Error message.
	 */
	private function updateRow( Connection $conn, TableInfo $info, SerializedReplacer $replacer, array $entry, array &$row ): ?string {
		// The statement is built in place, value by value. Joining a list of "col = 'value'" pieces
		// and then the statement around it holds a huge value three or four times over.
		$sql     = 'UPDATE ' . Sql::ident( $entry['t'] ) . ' SET ';
		$changed = false;

		foreach ( $entry['cols'] as $column ) {
			if ( null === $row[ $column ] ) {
				continue;
			}
			$new = $replacer->replace( (string) $row[ $column ] );
			if ( $new === $row[ $column ] ) {
				$row[ $column ] = null;
				continue;
			}
			$row[ $column ] = null;

			$sql .= ( $changed ? ',' : '' ) . Sql::ident( $column ) . ' = ';
			Sql::appendQuoted( $sql, $new );
			$changed = true;
			unset( $new );
		}

		if ( ! $changed ) {
			return null;
		}

		$key_values = array_intersect_key( $row, array_flip( $entry['key'] ) );
		$sql       .= ' WHERE ' . Keyset::equals( $info, $entry['t'], $entry['key'], array_map( 'strval', $key_values ) );

		return $conn->exec( $sql ) ? null : $conn->error();
	}

	/**
	 * Replacement can miss an address that was stored in an unusual form, and these
	 * two options decide where the whole site lives, so they are set outright.
	 */
	private function pinSiteAddress( Connection $conn, string $dst ): StageResult {
		$table = Sql::ident( TempTables::TMP . $dst . 'options' );

		foreach ( array(
			'home'    => untrailingslashit( home_url() ),
			'siteurl' => untrailingslashit( site_url() ),
		) as $option => $value ) {
			$sql = sprintf( 'UPDATE %s SET option_value = %s WHERE option_name = %s', $table, Sql::quote( $value ), Sql::quote( $option ) );
			if ( ! $conn->exec( $sql ) ) {
				return StageResult::fail( 'om_replace', $conn->error() );
			}
		}

		return StageResult::next();
	}
}
