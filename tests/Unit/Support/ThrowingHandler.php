<?php
/**
 * Test handler that throws.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Support;

use Bignall\WPFoundation\Plugin;
use Bignall\WPFoundation\Support\Registration;
use Bignall\WPFoundation\Support\RegistrationHandler;
use RuntimeException;

/**
 * Always fails loudly.
 */
final class ThrowingHandler implements RegistrationHandler {

	public function send( Registration $registration, Plugin $plugin ): bool {
		throw new RuntimeException( 'Endpoint down' );
	}
}
