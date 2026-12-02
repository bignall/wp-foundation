<?php
/**
 * Registration handler contract.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Support;

use Bignall\WPFoundation\Plugin;

/**
 * Delivers a registration, for example to your own endpoint or an email platform. Implement this
 * to send registrations somewhere `RemoteRegistrationHandler` can't.
 */
interface RegistrationHandler {

	/**
	 * Deliver a registration. The registration is only stored on the site when this returns true.
	 * Exceptions are caught and treated as a failure.
	 *
	 * @param Registration $registration Registration.
	 * @param Plugin       $plugin       The plugin.
	 * @return bool Whether it was delivered.
	 */
	public function send( Registration $registration, Plugin $plugin ): bool;
}
