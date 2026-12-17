<?php
/**
 * WooCommerce → MaisonTry settings page.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Admin;

use TryOnMe\Api\Client;
use TryOnMe\Settings;
use TryOnMe\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

/**
 * Connect / disconnect, account status, button placement and category mapping.
 *
 * Connect flow: "Connect your store" → portal (sign up / log in, pick the account) →
 * back here with a one-time code → swapped for keys → the API verifies this site.
 */
final class SettingsPage {

	const SLUG       = 'tryonme';
	const CAPABILITY = 'manage_woocommerce';

	/** @var Client */
	private $api;

	public function __construct( Client $api ) {
		$this->api = $api;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_connect_return' ) );
		add_action( 'admin_post_tryonme_connect', array( $this, 'start_connect' ) );
		add_action( 'admin_post_tryonme_connect_code', array( $this, 'connect_with_code' ) );
		add_action( 'admin_post_tryonme_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_tryonme_save', array( $this, 'save' ) );
		add_action( 'admin_post_tryonme_sync_all', array( $this, 'sync_all' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TRYONME_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'MaisonTry', 'maisontry' ),
			__( 'MaisonTry', 'maisontry' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * @param string[] $links Plugin row links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'maisontry' ) . '</a>' );
		return $links;
	}

	/**
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'tryonme-admin', TRYONME_URL . 'assets/admin.css', array(), TRYONME_VERSION );
	}

	/**
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect back to the settings page with a notice.
	 *
	 * @param string $type    success|error.
	 * @param string $message Message.
	 */
	private function back( $type, $message ) {
		set_transient( 'tryonme_notice_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Stops unless the user can manage WooCommerce. Each form handler then checks its nonce. */
	private function require_capability() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'maisontry' ), 403 );
		}
	}

	// ----------------------------------------------------------------- connect

	/** Send the merchant to the portal to approve the connection. */
	public function start_connect() {
		$this->require_capability();
		check_admin_referer( 'tryonme_connect' );
		$state = wp_generate_password( 32, false );
		set_transient( 'tryonme_connect_state_' . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array(
				'platform' => 'woocommerce',
				'site_url' => rawurlencode( home_url() ),
				'name'     => rawurlencode( get_bloginfo( 'name' ) ),
				'return'   => rawurlencode(
					self::url(
						array(
							'tryonme_return' => 1,
							'_tryonme_nonce' => wp_create_nonce( 'tryonme_connect_return' ),
						)
					)
				),
				'state'    => $state,
			),
			Settings::portal_url() . '/connect'
		);
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the portal is an external site by design.
		exit;
	}

	/**
	 * Portal sends the merchant back here with ?tryonme_return=1&_tryonme_nonce=…&code=…&state=…
	 * Checked three ways: the user's capability, the nonce made in start_connect(), and the
	 * one-time state value stored for this user.
	 */
	public function handle_connect_return() {
		if ( ! isset( $_GET['tryonme_return'] ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$valid    = isset( $_GET['_tryonme_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_tryonme_nonce'] ) ), 'tryonme_connect_return' );
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$code     = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state    = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$expected = get_transient( 'tryonme_connect_state_' . get_current_user_id() );
		if ( self::SLUG !== $page ) {
			return;
		}
		delete_transient( 'tryonme_connect_state_' . get_current_user_id() );
		if ( ! $valid || ! $expected || ! hash_equals( (string) $expected, $state ) ) {
			$this->back( 'error', __( 'The connection request expired. Please click "Connect your store" again.', 'maisontry' ) );
		}
		$this->finish_connect( $code );
	}

	/** Fallback: paste a connect code from the MaisonTry dashboard. */
	public function connect_with_code() {
		$this->require_capability();
		check_admin_referer( 'tryonme_connect_code' );
		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$this->finish_connect( $code );
	}

	/**
	 * @param string $code One-time connect code.
	 */
	private function finish_connect( $code ) {
		if ( '' === $code ) {
			$this->back( 'error', __( 'No connection code was received.', 'maisontry' ) );
		}
		$res = $this->api->connect( $code );
		if ( ! $res['ok'] || empty( $res['data']['secret_key'] ) ) {
			/* translators: %s: error message from the MaisonTry service. */
			$this->back( 'error', sprintf( __( 'Could not connect: %s', 'maisontry' ), $res['error'] ) );
		}
		Settings::save_keys( $res['data']['site_id'], $res['data']['publishable_key'], $res['data']['secret_key'] );

		$verify = $this->api->verify();
		Settings::update( array( 'verified' => (bool) $verify['ok'] ) );
		ProductSync::schedule_all();
		delete_transient( 'tryonme_status' );

		if ( ! $verify['ok'] ) {
			/* translators: %s: error message. */
			$this->back( 'error', sprintf( __( 'Connected, but we could not confirm your store address yet (%s). The button will work once it is confirmed. Use "Check connection".', 'maisontry' ), $verify['error'] ) );
		}
		$this->back( 'success', __( 'Your store is connected. Products are syncing in the background.', 'maisontry' ) );
	}

	public function disconnect() {
		$this->require_capability();
		check_admin_referer( 'tryonme_disconnect' );
		Settings::disconnect();
		$this->back( 'success', __( 'Disconnected. The Try it on button is no longer shown.', 'maisontry' ) );
	}

	public function sync_all() {
		$this->require_capability();
		check_admin_referer( 'tryonme_sync_all' );
		if ( isset( $_POST['verify'] ) ) {
			$verify = $this->api->verify();
			Settings::update( array( 'verified' => (bool) $verify['ok'] ) );
			delete_transient( 'tryonme_status' );
			if ( ! $verify['ok'] ) {
				/* translators: %s: error message. */
				$this->back( 'error', sprintf( __( 'Could not confirm your store address: %s', 'maisontry' ), $verify['error'] ) );
			}
		}
		ProductSync::schedule_all();
		$this->back( 'success', __( 'Connection checked. Products are syncing in the background.', 'maisontry' ) );
	}

	// -------------------------------------------------------------------- save

	public function save() {
		$this->require_capability();
		check_admin_referer( 'tryonme_save' );
		$placement = isset( $_POST['placement'] ) ? sanitize_key( wp_unslash( $_POST['placement'] ) ) : '';
		$map       = array();
		$raw_map   = isset( $_POST['category_map'] ) && is_array( $_POST['category_map'] ) ? wp_unslash( $_POST['category_map'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value sanitised below.
		foreach ( $raw_map as $term_id => $category ) {
			$category = sanitize_key( $category );
			if ( in_array( $category, Settings::CATEGORIES, true ) ) {
				$map[ absint( $term_id ) ] = $category;
			}
		}
		Settings::update(
			array(
				'enabled'      => ! empty( $_POST['enabled'] ),
				'placement'    => in_array( $placement, Settings::PLACEMENTS, true ) ? $placement : 'after_add_to_cart',
				'category_map' => $map,
			)
		);
		ProductSync::schedule_all();
		$this->back( 'success', __( 'Settings saved.', 'maisontry' ) );
	}

	// ------------------------------------------------------------------ render

	/** @return array|null Account status from the API, cached for 5 minutes. */
	private function status() {
		$cached = get_transient( 'tryonme_status' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = $this->api->status();
		if ( ! $res['ok'] ) {
			return null;
		}
		set_transient( 'tryonme_status', $res['data'], 5 * MINUTE_IN_SECONDS );
		return $res['data'];
	}

	/** @return array<string,string> */
	public static function category_labels() {
		return array(
			''          => __( '— No try-on —', 'maisontry' ),
			'top'       => __( 'Tops (shirts, polos, knitwear)', 'maisontry' ),
			'bottom'    => __( 'Bottoms (trousers, jeans, skirts)', 'maisontry' ),
			'full'      => __( 'Dresses & full outfits', 'maisontry' ),
			'eastern'   => __( 'Eastern wear (kurta, shalwar kameez, abaya)', 'maisontry' ),
			'outerwear' => __( 'Jackets & coats', 'maisontry' ),
			'footwear'  => __( 'Shoes', 'maisontry' ),
			'accessory' => __( 'Accessories (bags, watches)', 'maisontry' ),
		);
	}

	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$notice = get_transient( 'tryonme_notice_' . get_current_user_id() );
		delete_transient( 'tryonme_notice_' . get_current_user_id() );
		$settings  = Settings::all();
		$connected = Settings::is_connected();
		$status    = $connected ? $this->status() : null;
		$terms     = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		require TRYONME_DIR . 'src/Admin/views/settings.php';
	}
}
