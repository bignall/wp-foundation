<?php
/**
 * Runs a task once a day at a set time (site timezone), without relying on WP-Cron running on
 * time: every request checks cheaply whether today's run is due, and if so hands it to WP-Cron to
 * run in the background (so no visitor waits for it). An hourly check catches quiet sites.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Schedule;

/**
 * A once-a-day job:
 *
 *     $job = new DailyJob( 'acme_daily', fn () => '09:00', fn ( string $day ) => Acme::post() );
 *     $job->register();
 *     Plugin::create( __FILE__ )->cron( $job->checkHook(), 'hourly' ); // the backup check.
 *
 * The task runs at most once per day (a lock stops two requests running it together). It's
 * recorded as done before it runs, so a task that fails isn't repeated all day: retry inside the
 * task if you need to.
 */
final class DailyJob {

	/**
	 * Returns the time of day, "HH:MM".
	 *
	 * @var callable(): string
	 */
	private $time;

	/**
	 * The task. Receives the day it runs for, "Y-m-d".
	 *
	 * @var callable(string): void
	 */
	private $task;

	/**
	 * @param string   $name Unique name, used for hooks and options ("acme_daily").
	 * @param callable $time Returns the time of day, "HH:MM".
	 * @param callable $task The task; receives the day ("Y-m-d").
	 */
	public function __construct( private string $name, callable $time, callable $task ) {
		$this->time = $time;
		$this->task = $task;
	}

	/** Hook the checks and the run. */
	public function register(): void {
		add_action( 'init', array( $this, 'maybeQueue' ), 99 );
		add_action( $this->checkHook(), array( $this, 'maybeQueue' ) );
		add_action( $this->runHook(), array( $this, 'run' ) );
	}

	/** Hourly WP-Cron hook for the backup check (schedule it with Plugin::cron()). */
	public function checkHook(): string {
		return $this->name . '_check';
	}

	/** Single-event hook the run is queued on. */
	public function runHook(): string {
		return $this->name . '_run';
	}

	/** Option holding the last day the task ran ("Y-m-d"). */
	public function lastOption(): string {
		return $this->name . '_last';
	}

	/** The last day the task ran, or ''. */
	public function lastDay(): string {
		return (string) get_option( $this->lastOption(), '' );
	}

	/**
	 * Today's date if the time has passed and it hasn't run today, else null.
	 *
	 * @param int|null $now Unix time (for tests).
	 */
	public function due( ?int $now = null ): ?string {
		$now  = new \DateTimeImmutable( '@' . ( $now ?? time() ) );
		$now  = $now->setTimezone( wp_timezone() );
		$day  = $now->format( 'Y-m-d' );
		$time = (string) ( $this->time )();
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			$time = '09:00';
		}
		if ( $now->format( 'H:i' ) < $time || $this->lastDay() === $day ) {
			return null;
		}
		return $day;
	}

	/** When due, queue the run on WP-Cron (once). */
	public function maybeQueue(): void {
		if ( null !== $this->due() && ! wp_next_scheduled( $this->runHook() ) ) {
			wp_schedule_single_event( time(), $this->runHook() );
		}
	}

	/** Run the task if it's due. */
	public function run(): void {
		$lock  = $this->name . '_lock';
		$taken = get_option( $lock );
		if ( false !== $taken && (int) $taken < time() - 10 * MINUTE_IN_SECONDS ) {
			delete_option( $lock );
		}
		if ( ! add_option( $lock, time(), '', false ) ) {
			return;
		}
		try {
			$day = $this->due();
			if ( null === $day ) {
				return;
			}
			update_option( $this->lastOption(), $day, true );
			( $this->task )( $day );
		} finally {
			delete_option( $lock );
		}
	}

	/** Forget the last run, so it runs again today once due (for "run now" buttons and tests). */
	public function reset(): void {
		delete_option( $this->lastOption() );
	}
}
