<?php
/**
 * Optional registration and a support box for the plugin's own admin screens.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Support;

use Bignall\WPFoundation\Plugin;
use Throwable;

/**
 * A box on the plugin's own admin screens that asks for support and, optionally, offers free
 * registration. It follows the WordPress.org plugin guidelines:
 *
 * - Nothing in the plugin depends on registering. Registration is an offer, not a gate.
 * - Nothing leaves the site until the user submits the form, and the form says what is sent.
 * - Marketing email needs its own unticked checkbox.
 * - The box is only on the plugin's own screens, and each user can hide it for good.
 *
 *     Plugin::create( __FILE__ )
 *         ->support(
 *             Support::make( 'https://example.com/support/' )
 *                 ->author( 'Acme' )
 *                 ->registration(
 *                     new RemoteRegistrationHandler( 'https://example.com/wp-json/acme/v1/register' ),
 *                     perks: array( __( 'Priority email support', 'acme' ), __( 'Early access to betas', 'acme' ) ),
 *                     privacyUrl: 'https://example.com/privacy/'
 *                 )
 *                 ->group( 'acme' )
 *                 ->screens( 'acme_item_page_acme-tools' )
 *         );
 *
 * The box shows by itself on the plugin's settings pages (`Plugin::settingsPage()`) and on any
 * screen passed to `screens()`. To place it yourself, echo `render()`.
 */
final class Support {

	private const MAX_NAME_LENGTH = 100;

	private ?RegistrationHandler $handler = null;

	/**
	 * What registering gets the user.
	 *
	 * @var list<string>
	 */
	private array $perks = array();

	private string $privacyUrl = '';

	private string $author = '';

	private string $group = '';

	/**
	 * Screen ids the box shows on, besides the plugin's settings pages.
	 *
	 * @var list<string>
	 */
	private array $screens = array();

	private bool $footer = true;

	private bool $confirmByEmail = false;

	private ?string $reviewUrl = null;

	private string $heading = '';

	private string $text = '';

	private string $capability = 'manage_options';

	private bool $stylesAdded = false;

	/**
	 * Constructor.
	 *
	 * @param string $supportUrl The page where people can pay to support you.
	 */
	private function __construct( private string $supportUrl ) {}

	/**
	 * Start describing the support box.
	 *
	 * @param string $supportUrl The page where people can pay to support you. `?plugin={slug}` is
	 *                           added, so you can see which plugin sent them.
	 */
	public static function make( string $supportUrl ): self {
		return new self( $supportUrl );
	}

	/**
	 * Offer free registration in the box.
	 *
	 * @param RegistrationHandler $handler    Delivers each registration.
	 * @param array<string>       $perks      What registering gets the user, one short line each.
	 * @param string              $privacyUrl Your privacy policy.
	 * @param bool                $confirmByEmail Whether the receiving end emails people a link to
	 *                                            confirm (double opt-in). The box then tells them
	 *                                            to look for it.
	 */
	public function registration( RegistrationHandler $handler, array $perks = array(), string $privacyUrl = '', bool $confirmByEmail = false ): self {
		$this->handler        = $handler;
		$this->perks          = array_values( $perks );
		$this->privacyUrl     = $privacyUrl;
		$this->confirmByEmail = $confirmByEmail;
		return $this;
	}

	/**
	 * Who registrations go to and who is being supported, as the user should see it, e.g.
	 * "RB Creative Solutions".
	 *
	 * @param string $name Name.
	 */
	public function author( string $name ): self {
		$this->author = $name;
		return $this;
	}

	/**
	 * Share one registration between plugins. Plugins with the same group read and write the
	 * same record, so someone who registered in one isn't asked again in the others.
	 *
	 * @param string $group Group name, e.g. your company name.
	 */
	public function group( string $group ): self {
		$this->group = $group;
		return $this;
	}

	/**
	 * Show the box on these admin screens too (screen ids, as `get_current_screen()->id` gives them).
	 *
	 * @param string ...$screenIds Screen ids.
	 */
	public function screens( string ...$screenIds ): self {
		$this->screens = array_values( array_unique( array_merge( $this->screens, $screenIds ) ) );
		return $this;
	}

	/**
	 * Leave the admin footer alone. By default, on the plugin's own screens it thanks the user and
	 * links to the support page and the review form.
	 */
	public function withoutFooter(): self {
		$this->footer = false;
		return $this;
	}

	/**
	 * Where "leave a review" goes. Defaults to the plugin's review form on WordPress.org; pass ''
	 * for no review link.
	 *
	 * @param string $url URL.
	 */
	public function reviewUrl( string $url ): self {
		$this->reviewUrl = $url;
		return $this;
	}

	/**
	 * Replace the box's heading and sentence.
	 *
	 * @param string $heading Heading.
	 * @param string $text    Sentence under it.
	 */
	public function withText( string $heading, string $text ): self {
		$this->heading = $heading;
		$this->text    = $text;
		return $this;
	}

	/**
	 * Who sees the box and may register. Default `manage_options`.
	 *
	 * @param string $capability Capability.
	 */
	public function capability( string $capability ): self {
		$this->capability = $capability;
		return $this;
	}

	// ---------------------------------------------------------------------
	// State.
	// ---------------------------------------------------------------------

	/**
	 * Whether the box offers registration.
	 */
	public function offersRegistration(): bool {
		return null !== $this->handler;
	}

	/**
	 * The option holding the registration: shared by the group, or the plugin's own.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function optionName( Plugin $plugin ): string {
		return '' !== $this->group
			? 'wp_foundation_registration_' . sanitize_key( $this->group )
			: $plugin->optionName( 'registration' );
	}

	/**
	 * The stored registration, or null when nobody has registered on this site.
	 *
	 * @param Plugin $plugin The plugin.
	 * @return array{email: string, name: string, marketing: bool, plugin: string, registered_at: int}|null
	 */
	public function registered( Plugin $plugin ): ?array {
		$record = get_option( $this->optionName( $plugin ), null );
		if ( ! is_array( $record ) || ! isset( $record['email'] ) || '' === $record['email'] ) {
			return null;
		}

		return array(
			'email'         => (string) $record['email'],
			'name'          => (string) ( $record['name'] ?? '' ),
			'marketing'     => (bool) ( $record['marketing'] ?? false ),
			'plugin'        => (string) ( $record['plugin'] ?? '' ),
			'registered_at' => (int) ( $record['registered_at'] ?? 0 ),
		);
	}

	/**
	 * Forget the registration on this site. It doesn't unsubscribe anyone: every email carries
	 * its own unsubscribe link.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function forget( Plugin $plugin ): void {
		delete_option( $this->optionName( $plugin ) );
	}

	/**
	 * User meta key recording that a user hid the box.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function dismissedKey( Plugin $plugin ): string {
		return $plugin->optionName( 'support_dismissed' );
	}

	/**
	 * Whether a user hid the box.
	 *
	 * @param Plugin $plugin The plugin.
	 * @param int    $userId User id.
	 */
	public function isDismissed( Plugin $plugin, int $userId ): bool {
		return $userId > 0 && (bool) get_user_meta( $userId, $this->dismissedKey( $plugin ), true );
	}

	/**
	 * The support page, tagged with the plugin's slug.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function supportUrl( Plugin $plugin ): string {
		return add_query_arg( 'plugin', rawurlencode( $plugin->slug() ), $this->supportUrl );
	}

	/**
	 * Where "leave a review" goes, or '' for none.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function reviewLink( Plugin $plugin ): string {
		return $this->reviewUrl ?? 'https://wordpress.org/support/plugin/' . rawurlencode( $plugin->slug() ) . '/reviews/#new-post';
	}

	/**
	 * Whether a screen belongs to the plugin: one of its settings pages, or one passed to `screens()`.
	 *
	 * @param Plugin $plugin   The plugin.
	 * @param string $screenId Screen id.
	 */
	public function isOwnScreen( Plugin $plugin, string $screenId ): bool {
		if ( '' === $screenId ) {
			return false;
		}
		if ( in_array( $screenId, $this->screens, true ) ) {
			return true;
		}
		foreach ( $plugin->settingsPageList() as $page ) {
			if ( '' !== $page->hook() && $page->hook() === $screenId ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * `admin-post.php` action names.
	 *
	 * @param Plugin $plugin The plugin.
	 * @param string $what   'register', 'dismiss', 'show' or 'forget'.
	 */
	public function action( Plugin $plugin, string $what ): string {
		return "{$plugin->prefix()}_support_{$what}";
	}

	// ---------------------------------------------------------------------
	// WordPress hooks.
	// ---------------------------------------------------------------------

	/**
	 * Hook into WordPress. Called by `Plugin::boot()`.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function register( Plugin $plugin ): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action(
			'admin_post_' . $this->action( $plugin, 'register' ),
			function () use ( $plugin ): void {
				$this->handleRegisterRequest( $plugin );
			}
		);
		add_action(
			'admin_post_' . $this->action( $plugin, 'dismiss' ),
			function () use ( $plugin ): void {
				$this->handleDismissRequest( $plugin );
			}
		);
		add_action(
			'admin_post_' . $this->action( $plugin, 'show' ),
			function () use ( $plugin ): void {
				$this->handleShowRequest( $plugin );
			}
		);
		add_action(
			'admin_post_' . $this->action( $plugin, 'forget' ),
			function () use ( $plugin ): void {
				$this->handleForgetRequest( $plugin );
			}
		);
		add_action(
			'admin_enqueue_scripts',
			function () use ( $plugin ): void {
				if ( $this->shouldShow( $plugin, self::currentScreenId() ) ) {
					$this->addStyles( $plugin );
				}
			}
		);
		add_action(
			'all_admin_notices',
			function () use ( $plugin ): void {
				if ( $this->shouldShow( $plugin, self::currentScreenId() ) ) {
					echo $this->render( $plugin ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
				}
			}
		);

		if ( $this->footer ) {
			add_filter(
				'admin_footer_text',
				function ( $text ) use ( $plugin ) {
					return $this->isOwnScreen( $plugin, self::currentScreenId() ) && current_user_can( $this->capability )
						? $this->footerText( $plugin )
						: $text;
				}
			);
		}
	}

	/**
	 * Whether to print the box on a screen: one of the plugin's own, for a user who may see it and
	 * hasn't hidden it.
	 *
	 * @param Plugin $plugin   The plugin.
	 * @param string $screenId Screen id.
	 */
	public function shouldShow( Plugin $plugin, string $screenId ): bool {
		$show = $this->isOwnScreen( $plugin, $screenId )
			&& current_user_can( $this->capability )
			&& ! $this->isDismissed( $plugin, get_current_user_id() );

		/**
		 * Filters whether to show the support box.
		 *
		 * @param bool   $show     Whether to show it.
		 * @param string $screenId Screen id.
		 * @param Plugin $plugin   The plugin.
		 */
		return (bool) apply_filters( "{$plugin->prefix()}_show_support_box", $show, $screenId, $plugin );
	}

	/**
	 * Check and act on a submitted registration form, then go back to the page it came from.
	 *
	 * @internal Hooked to `admin_post_{prefix}_support_register`.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function handleRegisterRequest( Plugin $plugin ): void {
		check_admin_referer( $this->action( $plugin, 'register' ) );
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-foundation' ), 403 );
		}

		$input = isset( $_POST['wpf_support'] ) && is_array( $_POST['wpf_support'] ) ? wp_unslash( $_POST['wpf_support'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in buildRegistration().
		$this->process( $plugin, (array) $input );

		self::goBack();
	}

	/**
	 * Hide the box for the current user, then go back to the page it was on.
	 *
	 * @internal Hooked to `admin_post_{prefix}_support_dismiss`.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function handleDismissRequest( Plugin $plugin ): void {
		check_admin_referer( $this->action( $plugin, 'dismiss' ) );
		$this->dismiss( $plugin, get_current_user_id() );
		self::goBack();
	}

	/**
	 * Show the box again for the current user, then go back to the page it was on.
	 *
	 * @internal Hooked to `admin_post_{prefix}_support_show`.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function handleShowRequest( Plugin $plugin ): void {
		check_admin_referer( $this->action( $plugin, 'show' ) );
		$this->undismiss( $plugin, get_current_user_id() );
		self::goBack();
	}

	/**
	 * Forget the registration on this site so the form shows again, then go back to the page it
	 * was on. For a mistyped address, or to register with a different one.
	 *
	 * @internal Hooked to `admin_post_{prefix}_support_forget`.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function handleForgetRequest( Plugin $plugin ): void {
		check_admin_referer( $this->action( $plugin, 'forget' ) );
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-foundation' ), 403 );
		}
		$this->forget( $plugin );
		self::goBack();
	}

	/**
	 * Show the box again for a user who hid it.
	 *
	 * @param Plugin $plugin The plugin.
	 * @param int    $userId User id.
	 */
	public function undismiss( Plugin $plugin, int $userId ): void {
		if ( $userId > 0 ) {
			delete_user_meta( $userId, $this->dismissedKey( $plugin ) );
		}
	}

	/**
	 * Hide the box for a user.
	 *
	 * @param Plugin $plugin The plugin.
	 * @param int    $userId User id.
	 */
	public function dismiss( Plugin $plugin, int $userId ): void {
		if ( $userId > 0 ) {
			update_user_meta( $userId, $this->dismissedKey( $plugin ), time() );
		}
	}

	/**
	 * Validate a submitted form, deliver it, store it and tell the user how it went.
	 *
	 * @param Plugin               $plugin The plugin.
	 * @param array<string, mixed> $input  Unslashed form fields: name, email, marketing.
	 * @return bool Whether the user is now registered.
	 */
	public function process( Plugin $plugin, array $input ): bool {
		if ( null === $this->handler ) {
			return false;
		}

		$registration = $this->buildRegistration( $plugin, $input );
		if ( null === $registration ) {
			$plugin->notices()->flash( 'error', __( 'Please enter a valid email address to register.', 'wp-foundation' ) );
			return false;
		}

		try {
			$sent = $this->handler->send( $registration, $plugin );
		} catch ( Throwable $e ) {
			$sent = false;
		}

		if ( ! $sent ) {
			$plugin->notices()->flash( 'error', __( "Your registration couldn't be sent. Nothing was saved; please try again later.", 'wp-foundation' ) );
			return false;
		}

		update_option(
			$this->optionName( $plugin ),
			array(
				'email'         => $registration->email,
				'name'          => $registration->name,
				'marketing'     => $registration->marketing,
				'plugin'        => $registration->plugin,
				'registered_at' => $registration->registeredAt,
			),
			false
		);

		$plugin->notices()->flash(
			'success',
			$this->confirmByEmail
				/* translators: %s: the email address they registered with. */
				? sprintf( __( 'Thanks for registering! To finish, click the link in the email just sent to %s. If it isn’t there in a few minutes, check your spam folder.', 'wp-foundation' ), $registration->email )
				: __( 'Thanks for registering!', 'wp-foundation' )
		);

		/**
		 * Fires after a user registers.
		 *
		 * @param Registration $registration Registration.
		 * @param Plugin       $plugin       The plugin.
		 */
		do_action( "{$plugin->prefix()}_registered", $registration, $plugin );

		return true;
	}

	/**
	 * Build a registration from form fields.
	 *
	 * @param Plugin               $plugin The plugin.
	 * @param array<string, mixed> $input  Unslashed form fields: name, email, marketing.
	 * @return Registration|null Null when the email address is missing or invalid.
	 */
	public function buildRegistration( Plugin $plugin, array $input ): ?Registration {
		$email = isset( $input['email'] ) && is_scalar( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return null;
		}

		$name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '';

		return new Registration(
			email: $email,
			name: mb_substr( $name, 0, self::MAX_NAME_LENGTH ),
			marketing: isset( $input['marketing'] ) && '1' === (string) $input['marketing'],
			plugin: $plugin->slug(),
			pluginVersion: $plugin->currentVersion(),
			siteUrl: home_url(),
			wpVersion: (string) get_bloginfo( 'version' ),
			locale: get_locale(),
			registeredAt: time(),
		);
	}

	// ---------------------------------------------------------------------
	// Output.
	// ---------------------------------------------------------------------

	/**
	 * The box's HTML. Print it yourself to place it somewhere other than the top of the screen.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function render( Plugin $plugin ): string {
		$this->addStyles( $plugin );

		$name       = $this->pluginName( $plugin );
		$registered = $this->registered( $plugin );
		$heading    = '' !== $this->heading
			? $this->heading
			/* translators: %s: plugin name. */
			: sprintf( __( '%s is free', 'wp-foundation' ), $name );
		$text = '' !== $this->text
			? $this->text
			: __( 'If it saves you time, you can help keep it going.', 'wp-foundation' );

		$html  = '<div class="wpf-support" role="region" aria-label="' . esc_attr( $heading ) . '">';
		$html .= '<div class="wpf-support__main">';
		$html .= '<h2 class="wpf-support__heading">' . esc_html( $heading ) . '</h2>';
		$html .= '<p class="wpf-support__text">' . esc_html( $text ) . '</p>';
		$html .= '<p><a class="button button-primary" href="' . esc_url( $this->supportUrl( $plugin ) ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'Support development', 'wp-foundation' ) . '</a></p>';
		$html .= '</div>';

		if ( $this->offersRegistration() ) {
			$html .= null === $registered ? $this->registrationForm( $plugin ) : $this->thanks( $plugin, $registered );
		}

		$html .= '<p class="wpf-support__hide"><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $this->action( $plugin, 'dismiss' ) ), $this->action( $plugin, 'dismiss' ) ) ) . '">'
			. esc_html__( 'Hide this', 'wp-foundation' ) . '</a></p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * The admin footer line: thanks, support and review links, and a way back to the box for a
	 * user who hid it.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	public function footerText( Plugin $plugin ): string {
		$text = $this->footerThanks( $plugin );

		if ( $this->isDismissed( $plugin, get_current_user_id() ) ) {
			$action = $this->action( $plugin, 'show' );
			$text  .= ' <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action ) ) . '">'
				. esc_html__( 'Show the support box', 'wp-foundation' ) . '</a>';
		}

		return $text;
	}

	/**
	 * The footer's thanks, support and review links.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	private function footerThanks( Plugin $plugin ): string {
		$support = '<a href="' . esc_url( $this->supportUrl( $plugin ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'support its development', 'wp-foundation' ) . '</a>';
		$review  = $this->reviewLink( $plugin );

		if ( '' === $review ) {
			/* translators: 1: plugin name, 2: "support its development" link. */
			return sprintf( esc_html__( 'Thanks for using %1$s. You can %2$s.', 'wp-foundation' ), esc_html( $this->pluginName( $plugin ) ), $support );
		}

		$reviewLink = '<a href="' . esc_url( $review ) . '" target="_blank" rel="noopener">' . esc_html__( 'leave a review', 'wp-foundation' ) . '</a>';

		/* translators: 1: plugin name, 2: "support its development" link, 3: "leave a review" link. */
		return sprintf( esc_html__( 'Thanks for using %1$s. You can %2$s or %3$s.', 'wp-foundation' ), esc_html( $this->pluginName( $plugin ) ), $support, $reviewLink );
	}

	/**
	 * The registration form.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	private function registrationForm( Plugin $plugin ): string {
		$action = $this->action( $plugin, 'register' );
		$author = '' !== $this->author ? $this->author : __( 'the developer', 'wp-foundation' );
		$id     = sanitize_html_class( $plugin->prefix() ) . '-support';

		$html  = '<form class="wpf-support__register" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<h3 class="wpf-support__subheading">' . esc_html__( 'Register for free', 'wp-foundation' ) . '</h3>';

		if ( array() !== $this->perks ) {
			$html .= '<ul class="wpf-support__perks">';
			foreach ( $this->perks as $perk ) {
				$html .= '<li>' . esc_html( $perk ) . '</li>';
			}
			$html .= '</ul>';
		}

		$html .= '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		$html .= wp_nonce_field( $action, '_wpnonce', true, false );

		$html .= '<p class="wpf-support__field"><label for="' . esc_attr( $id ) . '-name">' . esc_html__( 'Name (optional)', 'wp-foundation' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $id ) . '-name" name="wpf_support[name]" autocomplete="name" maxlength="' . self::MAX_NAME_LENGTH . '"></p>';
		$html .= '<p class="wpf-support__field"><label for="' . esc_attr( $id ) . '-email">' . esc_html__( 'Email', 'wp-foundation' ) . '</label>'
			. '<input type="email" id="' . esc_attr( $id ) . '-email" name="wpf_support[email]" autocomplete="email" required></p>';

		$html .= '<p class="wpf-support__consent"><label><input type="checkbox" name="wpf_support[marketing]" value="1"> '
			/* translators: %s: who sends the email, e.g. a company name. */
			. esc_html( sprintf( __( 'Also send me regular tips and news from %s.', 'wp-foundation' ), $author ) )
			. '</label></p>';

		/* translators: %s: who sends the email, e.g. a company name. */
		$privacy = esc_html( sprintf( __( 'Registering means %s will occasionally email you about updates to their plugins. Unsubscribe any time.', 'wp-foundation' ), $author ) ) . ' ';
		/* translators: %s: who receives the registration, e.g. a company name. */
		$privacy .= esc_html( sprintf( __( 'Registering sends your name, email address, site address, plugin version, WordPress version and language to %s.', 'wp-foundation' ), $author ) );
		if ( '' !== $this->privacyUrl ) {
			$privacy .= ' <a href="' . esc_url( $this->privacyUrl ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'wp-foundation' ) . '</a>';
		}
		$html .= '<p class="wpf-support__privacy">' . $privacy . '</p>';

		$html .= '<p><button type="submit" class="button">' . esc_html__( 'Register', 'wp-foundation' ) . '</button></p>';
		$html .= '</form>';

		return $html;
	}

	/**
	 * Shown instead of the form once registered.
	 *
	 * @param Plugin                                                                                  $plugin     The plugin.
	 * @param array{email: string, name: string, marketing: bool, plugin: string, registered_at: int} $registered Stored registration.
	 */
	private function thanks( Plugin $plugin, array $registered ): string {
		$message = '' !== $registered['name']
			/* translators: %s: the registered user's name. */
			? sprintf( __( 'Thanks for registering, %s.', 'wp-foundation' ), $registered['name'] )
			: __( 'Thanks for registering.', 'wp-foundation' );

		$html = '<div class="wpf-support__register wpf-support__register--done"><p>' . esc_html( $message ) . '</p>';
		if ( $this->confirmByEmail ) {
			/* translators: %s: the email address they registered with. */
			$html .= '<p>' . esc_html( sprintf( __( 'If you haven’t yet, confirm your registration with the link emailed to %s. Can’t find it? Check your spam folder.', 'wp-foundation' ), $registered['email'] ) ) . '</p>';
		}

		$forget = $this->action( $plugin, 'forget' );
		$html  .= '<p class="wpf-support__forget"><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $forget ), $forget ) ) . '">'
			. esc_html__( 'Wrong address? Register with a different email', 'wp-foundation' ) . '</a></p>';

		return $html . '</div>';
	}

	/**
	 * The plugin's name from its header, falling back to its slug.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	private function pluginName( Plugin $plugin ): string {
		$headers = get_file_data( $plugin->file(), array( 'Name' => 'Plugin Name' ), 'plugin' );
		$name    = isset( $headers['Name'] ) ? trim( (string) $headers['Name'] ) : '';
		return '' !== $name ? $name : $plugin->slug();
	}

	/**
	 * Add the box's styles, inlined so they work wherever the library is installed or prefixed.
	 *
	 * @param Plugin $plugin The plugin.
	 */
	private function addStyles( Plugin $plugin ): void {
		if ( $this->stylesAdded || ! function_exists( 'wp_add_inline_style' ) ) {
			return;
		}
		$this->stylesAdded = true;

		$path = __DIR__ . '/assets/support.css';
		$css  = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( false === $css || '' === $css ) {
			return;
		}

		$handle = "{$plugin->slug()}-support";
		wp_register_style( $handle, false, array(), $plugin->currentVersion() );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}

	/**
	 * The current admin screen's id, or ''.
	 */
	private static function currentScreenId(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return null !== $screen ? (string) $screen->id : '';
	}

	/**
	 * Redirect to the page the request came from, or the dashboard.
	 */
	private static function goBack(): void {
		$back = wp_get_referer();
		wp_safe_redirect( false !== $back ? $back : admin_url() );
		exit;
	}
}
