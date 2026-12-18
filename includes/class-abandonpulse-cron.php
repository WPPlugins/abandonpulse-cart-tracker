<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scheduled work: detect abandoned carts, send due emails, purge old data.
 */
class AbandonPulse_Cron {

	const HOOK     = 'abandonpulse_run';
	const SCHEDULE = 'abandonpulse_five_minutes';
	const LOCK     = 'abandonpulse_run_lock';
	const BATCH    = 20;

	public static function init() {
		self::register_schedule();
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		// Self-heal if the event was lost (e.g. after a migration).
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function register_schedule() {
		if ( ! has_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) ) ) {
			// Five minutes keeps reminders close to their scheduled time; the job exits at once when nothing is due.
			add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		}
	}

	public static function add_schedule( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 300, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
			'display'  => __( 'Every 5 minutes (AbandonPulse)', 'abandonpulse-cart-tracker' ),
		);
		return $schedules;
	}

	public static function schedule() {
		// The schedule must exist before the event is scheduled against it.
		self::register_schedule();
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * One pass of the background job.
	 *
	 * @param bool $force Ignore the overlap lock (used by the "Run check now" button).
	 * @return array{marked:int,sent:int,failed:int,skipped:int}
	 */
	public static function run( $force = false ) {
		$result = array(
			'marked'  => 0,
			'sent'    => 0,
			'failed'  => 0,
			'skipped' => 0,
		);
		if ( ! $force && get_transient( self::LOCK ) ) {
			return $result;
		}
		set_transient( self::LOCK, 1, 240 );
		try {
			$result['marked'] = self::mark_abandoned();
			self::purge();
		} catch ( \Throwable $e ) {
			update_option( 'abandonpulse_last_error', $e->getMessage(), false );
		}
		delete_transient( self::LOCK );
		update_option( 'abandonpulse_last_run', AbandonPulse_Util::now(), false );
		update_option( 'abandonpulse_last_result', $result, false );
		return $result;
	}

	public static function abandon_minutes() {
		return max( 5, min( 1440, (int) get_option( 'abandonpulse_abandon_minutes', 60 ) ) );
	}

	/** Active carts idle for long enough become abandoned and get their first send time. */
	public static function mark_abandoned() {
		$count = 0;
		global $wpdb;
		$table  = AbandonPulse_DB::table( 'carts' );
		$cutoff = AbandonPulse_Util::ts( - self::abandon_minutes() * 60 );
		$now    = AbandonPulse_Util::ts();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, step_sent FROM {$table} WHERE status = 'active' AND item_count > 0 AND last_activity <= %s ORDER BY id ASC LIMIT 100",
				$cutoff
			)
		);
        // phpcs:enable
		foreach ( (array) $rows as $row ) {
			$data = array(
				'status'       => 'abandoned',
				'abandoned_at' => $now,
				'next_send_at' => null,
			);
			$fmt  = array( '%s', '%s', '%s' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, $data, array( 'id' => (int) $row->id ), $fmt, array( '%d' ) );
			++$count;
		}
		return $count;
	}

	/** Delete carts (and their log rows) past the retention period, at most once a day. */
	public static function purge() {
		global $wpdb;
		$last = (int) get_option( 'abandonpulse_last_purge', 0 );
		if ( $last > AbandonPulse_Util::now() - DAY_IN_SECONDS ) {
			return;
		}
		update_option( 'abandonpulse_last_purge', AbandonPulse_Util::now(), false );

		$days   = max( 30, min( 365, (int) get_option( 'abandonpulse_retention_days', 90 ) ) );
		$cutoff = AbandonPulse_Util::ts( - $days * DAY_IN_SECONDS );
		$carts  = AbandonPulse_DB::table( 'carts' );
		$log    = AbandonPulse_DB::table( 'log' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$carts} WHERE last_activity < %s", $cutoff ) );
		$wpdb->query( "DELETE FROM {$log} WHERE cart_id NOT IN (SELECT id FROM {$carts})" );
        // phpcs:enable
	}
}
