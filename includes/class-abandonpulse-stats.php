<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Numbers for the dashboard.
 */
class AbandonPulse_Stats {

	public static function summary( $days ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$since = AbandonPulse_Util::ts( - $days * DAY_IN_SECONDS );
		$carts = AbandonPulse_DB::table( 'carts' );
		$log   = AbandonPulse_DB::table( 'log' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$captured  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$carts} WHERE created_at >= %s", $since ) );
		$abandoned = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS c, COALESCE(SUM(total),0) AS v FROM {$carts} WHERE abandoned_at >= %s", $since ) );
		$sent      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE result = 'sent' AND sent_at >= %s", $since ) );
		$recovered = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS c, COALESCE(SUM(recovered_total),0) AS v FROM {$carts} WHERE status = 'recovered' AND recovered_at >= %s", $since ) );
		$bought    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS c, COALESCE(SUM(total),0) AS v FROM {$carts} WHERE status = 'converted' AND abandoned_at >= %s", $since ) );
		$by_step   = $wpdb->get_results( $wpdb->prepare( "SELECT step, COUNT(*) AS c FROM {$log} WHERE result = 'sent' AND sent_at >= %s GROUP BY step ORDER BY step ASC", $since ) );
        // phpcs:enable

		$abandoned_count = $abandoned ? (int) $abandoned->c : 0;
		$recovered_count = $recovered ? (int) $recovered->c : 0;
		$rate            = $abandoned_count > 0 ? min( 100, round( $recovered_count / $abandoned_count * 100, 1 ) ) : 0;

		$steps = array();
		foreach ( (array) $by_step as $row ) {
			$steps[ (int) $row->step ] = (int) $row->c;
		}

		return array(
			'days'            => $days,
			'captured'        => $captured,
			'abandoned'       => $abandoned_count,
			'abandoned_value' => $abandoned ? (float) $abandoned->v : 0.0,
			'emails_sent'     => $sent,
			'recovered'       => $recovered_count,
			'recovered_value' => $recovered ? (float) $recovered->v : 0.0,
			'rate'            => $rate,
			'by_step'         => $steps,
			'purchased'       => $bought ? (int) $bought->c : 0,
			'purchased_value' => $bought ? (float) $bought->v : 0.0,
		);
	}

	/**
	 * A page of carts for the table.
	 *
	 * @return array{rows:array,total:int}
	 */
	public static function carts( $status, $search, $per_page, $paged ) {
		global $wpdb;
		$table = AbandonPulse_DB::table( 'carts' );
		$where = array( '1=1' );
		$args  = array();
		if ( '' !== $status && array_key_exists( $status, AbandonPulse_Util::statuses() ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		if ( '' !== $search ) {
			$where[] = 'email LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$where_sql = implode( ' AND ', $where );
		$offset    = max( 0, ( (int) $paged - 1 ) * (int) $per_page );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );

		$list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY last_activity DESC, id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $args, array( (int) $per_page, $offset ) ) ) );
        // phpcs:enable

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}
}
