<?php
/**
 * Settings page markup.
 *
 * @package TryOnMe
 *
 * @var array|false       $notice    [type, message] or false.
 * @var array             $settings  Settings::all().
 * @var bool              $connected Whether keys are saved.
 * @var array|null        $status    Account status from the API.
 * @var \WP_Term[]|object $terms     Product categories.
 */

use TryOnMe\Admin\SettingsPage;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from SettingsPage::render(), so these are local variables.

$labels     = SettingsPage::category_labels();
$placements = array(
	'after_add_to_cart'  => __( 'Below the Add to cart button (recommended)', 'maisontry' ),
	'before_add_to_cart' => __( 'Above the Add to cart button', 'maisontry' ),
	'after_summary'      => __( 'After the product summary', 'maisontry' ),
	'manual'             => __( 'Only where I add the block or [tryonme_button] shortcode', 'maisontry' ),
);
$portal     = Settings::portal_url();
?>
<div class="wrap tryonme">
	<header class="tryonme-header">
		<svg width="28" height="28" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="square" stroke-linejoin="round" aria-hidden="true"><path d="M9 26V12.5a7 7 0 0 1 14 0V26"/><path d="M19.5 10.5v5" stroke-width="1.25"/><path d="M5 26h22"/></svg>
		<h1><?php esc_html_e( 'MaisonTry', 'maisontry' ); ?></h1>
		<span class="tryonme-tagline"><?php esc_html_e( 'Virtual fitting room', 'maisontry' ); ?></span>
	</header>

	<?php if ( $notice ) : ?>
		<div class="notice notice-<?php echo 'error' === $notice[0] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $connected ) : ?>
		<section class="tryonme-card tryonme-connect">
			<h2><?php esc_html_e( 'Connect your store', 'maisontry' ); ?></h2>
			<p class="tryonme-muted"><?php esc_html_e( 'Shoppers see your products on themselves before they buy. Connect this store to your MaisonTry account to add the "Try it on" button to your product pages. New accounts start with free trial looks.', 'maisontry' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'tryonme_connect' ); ?>
				<input type="hidden" name="action" value="tryonme_connect" />
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Connect your store', 'maisontry' ); ?></button>
			</form>
			<details class="tryonme-manual">
				<summary><?php esc_html_e( 'Have a connection code?', 'maisontry' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'tryonme_connect_code' ); ?>
					<input type="hidden" name="action" value="tryonme_connect_code" />
					<label for="tryonme-code" class="screen-reader-text"><?php esc_html_e( 'Connection code', 'maisontry' ); ?></label>
					<input id="tryonme-code" type="text" name="code" class="regular-text" placeholder="cc_…" autocomplete="off" required />
					<button type="submit" class="button"><?php esc_html_e( 'Connect', 'maisontry' ); ?></button>
				</form>
			</details>
		</section>
	<?php else : ?>
		<section class="tryonme-card">
			<div class="tryonme-card-head">
				<h2><?php esc_html_e( 'Account', 'maisontry' ); ?></h2>
				<?php if ( $settings['verified'] ) : ?>
					<span class="tryonme-pill tryonme-pill-ok"><?php esc_html_e( 'Connected', 'maisontry' ); ?></span>
				<?php else : ?>
					<span class="tryonme-pill tryonme-pill-warn"><?php esc_html_e( 'Store address not confirmed', 'maisontry' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $status ) : ?>
				<dl class="tryonme-stats">
					<div><dt><?php esc_html_e( 'Plan', 'maisontry' ); ?></dt><dd><?php echo esc_html( ucfirst( (string) $status['organization']['plan'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Credits left', 'maisontry' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $status['credits']['balance'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Looks (30 days)', 'maisontry' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $status['usage_30d']['looks'] ) ); ?></dd></div>
				</dl>
				<?php if ( (int) $status['credits']['balance'] <= 0 ) : ?>
					<p class="tryonme-alert"><?php esc_html_e( 'You are out of credits, so the Try it on button is hidden. Top up to bring it back.', 'maisontry' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p class="tryonme-alert"><?php esc_html_e( 'We could not reach MaisonTry just now. Your settings are safe; please try again shortly.', 'maisontry' ); ?></p>
			<?php endif; ?>
			<p class="tryonme-actions">
				<a class="button button-primary" href="<?php echo esc_url( $portal ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open dashboard', 'maisontry' ); ?></a>
				<a class="button" href="<?php echo esc_url( $portal . '/billing' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy credits', 'maisontry' ); ?></a>
			</p>
			<div class="tryonme-inline-forms">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'tryonme_sync_all' ); ?>
					<input type="hidden" name="action" value="tryonme_sync_all" />
					<input type="hidden" name="verify" value="1" />
					<button type="submit" class="button-link"><?php esc_html_e( 'Check connection & sync products', 'maisontry' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect this store? The Try it on button will be removed from your product pages.', 'maisontry' ) ); ?>');">
					<?php wp_nonce_field( 'tryonme_disconnect' ); ?>
					<input type="hidden" name="action" value="tryonme_disconnect" />
					<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Disconnect', 'maisontry' ); ?></button>
				</form>
			</div>
		</section>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tryonme-card">
		<?php wp_nonce_field( 'tryonme_save' ); ?>
		<input type="hidden" name="action" value="tryonme_save" />
		<h2><?php esc_html_e( 'Storefront', 'maisontry' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Try it on button', 'maisontry' ); ?></th>
				<td>
					<label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> /> <?php esc_html_e( 'Show the button on product pages', 'maisontry' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tryonme-placement"><?php esc_html_e( 'Position', 'maisontry' ); ?></label></th>
				<td>
					<select id="tryonme-placement" name="placement">
						<?php foreach ( $placements as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['placement'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'The button copies your theme’s Add to cart style. Colours, wording and languages are set in your MaisonTry dashboard.', 'maisontry' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Which products can be tried on', 'maisontry' ); ?></h2>
		<p class="tryonme-muted"><?php esc_html_e( 'Choose what kind of clothing each category holds. Products inherit this from their category (or a parent category); you can override it on any product under Product data → MaisonTry.', 'maisontry' ); ?></p>
		<?php if ( empty( $terms ) || is_wp_error( $terms ) ) : ?>
			<p><?php esc_html_e( 'You have no product categories yet.', 'maisontry' ); ?></p>
		<?php else : ?>
			<table class="widefat striped tryonme-map">
				<thead><tr><th><?php esc_html_e( 'Product category', 'maisontry' ); ?></th><th><?php esc_html_e( 'Try-on type', 'maisontry' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $terms as $category ) : ?>
						<?php $current = isset( $settings['category_map'][ $category->term_id ] ) ? $settings['category_map'][ $category->term_id ] : ''; ?>
						<tr>
							<td>
								<label for="tryonme-cat-<?php echo esc_attr( $category->term_id ); ?>">
									<?php echo esc_html( ( $category->parent ? '— ' : '' ) . $category->name ); ?>
								</label>
								<span class="tryonme-muted">(<?php echo esc_html( number_format_i18n( (int) $category->count ) ); ?>)</span>
							</td>
							<td>
								<select id="tryonme-cat-<?php echo esc_attr( $category->term_id ); ?>" name="category_map[<?php echo esc_attr( $category->term_id ); ?>]">
									<?php foreach ( $labels as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php submit_button( __( 'Save settings', 'maisontry' ) ); ?>
	</form>

	<p class="tryonme-footnote">
		<?php
		printf(
			/* translators: 1: privacy policy link. */
			esc_html__( 'Shopper photos are processed by MaisonTry and deleted within 24 hours. %1$s', 'maisontry' ),
			'<a href="https://maisontry.com/legal/privacy" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'maisontry' ) . '</a>'
		);
		?>
	</p>
</div>
