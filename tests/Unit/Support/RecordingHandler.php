<?php
/**
 * Test handler that records registrations.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Support;

use Bignall\WPFoundation\Plugin;
use Bignall\WPFoundation\Support\Registration;
use Bignall\WPFoundation\Support\RegistrationHandler;

/**
 * Records what it was asked to send.
 */
final class RecordingHandler implements RegistrationHandler {

	/**
	 * Sent registrations.
	 *
	 * @var list<Registration>
	 */
	public array $sent = array();

	public function __construct( private bool $result ) {}

	public function send( Registration $registration, Plugin $plugin ): bool {
		$this->sent[] = $registration;
		return $this->result;
	}
}
