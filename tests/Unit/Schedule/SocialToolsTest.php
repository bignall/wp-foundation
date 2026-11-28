<?php
/**
 * Rotation, Webhook signing and DailyJob tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Schedule;

use Bignall\WPFoundation\Content\Rotation;
use Bignall\WPFoundation\Http\Webhook;
use Bignall\WPFoundation\Schedule\DailyJob;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

final class SocialToolsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'DAY_IN_SECONDS' ) ) {
			define( 'DAY_IN_SECONDS', 86400 );
		}
		if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
			define( 'MINUTE_IN_SECONDS', 60 );
		}
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'America/Los_Angeles' ) );
	}

	public function test_rotation_prefers_never_shared_then_oldest(): void {
		$now = 1_800_000_000;
		$this->assertSame( 2, Rotation::pick( array( 1, 2, 3 ), array( 1 => $now - 5 * 86400 ), 30, $now ) );
		$shared = array(
			1 => $now - 40 * 86400,
			2 => $now - 60 * 86400,
			3 => $now - 2 * 86400,
		);
		$this->assertSame( 2, Rotation::pick( array( 1, 2, 3 ), $shared, 30, $now ) );
		$this->assertNull( Rotation::pick( array( 3 ), $shared, 30, $now ) );
		$this->assertNull( Rotation::pick( array(), array(), 30, $now ) );
	}

	public function test_webhook_signature_round_trip(): void {
		$sig = 'sha256=' . Webhook::sign( '{"a":1}', 'secret' );
		$this->assertTrue( Webhook::verify( '{"a":1}', $sig, 'secret' ) );
		$this->assertFalse( Webhook::verify( '{"a":2}', $sig, 'secret' ) );
		$this->assertFalse( Webhook::verify( '{"a":1}', $sig, '' ) );
	}

	public function test_daily_job_is_due_once_after_its_time(): void {
		$job = new DailyJob( 'acme_daily', static fn (): string => '09:00', static function (): void {} );
		// 2027-01-15 08:30 and 09:30 in Los Angeles.
		$before = ( new \DateTimeImmutable( '2027-01-15 08:30', new \DateTimeZone( 'America/Los_Angeles' ) ) )->getTimestamp();
		$after  = $before + 3600;
		$this->assertNull( $job->due( $before ) );
		$this->assertSame( '2027-01-15', $job->due( $after ) );
		$this->options['acme_daily_last'] = '2027-01-15';
		$this->assertNull( $job->due( $after ) );
	}

	public function test_daily_job_bad_time_falls_back_to_nine(): void {
		$job  = new DailyJob( 'acme_daily', static fn (): string => 'soon', static function (): void {} );
		$nine = ( new \DateTimeImmutable( '2027-01-15 09:05', new \DateTimeZone( 'America/Los_Angeles' ) ) )->getTimestamp();
		$this->assertSame( '2027-01-15', $job->due( $nine ) );
		$this->assertNull( $job->due( $nine - 600 ) );
	}
}
