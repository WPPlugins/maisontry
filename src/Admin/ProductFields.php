<?php
/**
 * "MaisonTry" tab in Product data, and a try-on image per variation.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Admin;

use TryOnMe\Catalog;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

final class ProductFields {

	const NONCE_ACTION    = 'tryonme_save_product';
	const NONCE_FIELD     = 'tryonme_product_nonce';
	const VARIATION_FIELD = 'tryonme_variation_nonce';

	public function register() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * @param string $hook Admin page hook.
	 */
	public function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}
		wp_enqueue_media();
		// Tab icon (Dashicons "visibility") instead of WooCommerce's default wrench.
		wp_add_inline_style( 'woocommerce_admin_styles', '#woocommerce-product-data ul.wc-tabs li.tryonme_options a::before{content:"\f177";}' );
		wp_enqueue_script( 'tryonme-product', TRYONME_URL . 'assets/admin-product.js', array( 'jquery' ), TRYONME_VERSION, true );
		wp_localize_script(
			'tryonme-product',
			'tryonmeProduct',
			array(
				'title'  => __( 'Choose the image to try on', 'maisontry' ),
				'button' => __( 'Use this image', 'maisontry' ),
			)
		);
	}

	/**
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function tab( $tabs ) {
		$tabs['tryonme'] = array(
			'label'    => __( 'MaisonTry', 'maisontry' ),
			'target'   => 'tryonme_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Image picker markup (shared by product and variations).
	 *
	 * @param string $name          Input name.
	 * @param int    $attachment_id Current attachment ID.
	 * @param string $id            Input ID.
	 */
	private function image_picker( $name, $attachment_id, $id ) {
		$preview = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
		?>
		<span class="tryonme-image-picker">
			<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $attachment_id ? (string) $attachment_id : '' ); ?>" />
			<img src="<?php echo esc_url( $preview ? $preview : '' ); ?>" alt="" width="60" height="60" style="object-fit:cover;vertical-align:middle;<?php echo $preview ? '' : 'display:none;'; ?>" />
			<button type="button" class="button tryonme-pick"><?php esc_html_e( 'Choose image', 'maisontry' ); ?></button>
			<button type="button" class="button-link tryonme-clear" <?php echo $preview ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Remove', 'maisontry' ); ?></button>
		</span>
		<?php
	}

	public function panel() {
		global $product_object;
		$product  = $product_object instanceof \WC_Product ? $product_object : null;
		$enabled  = $product ? (string) $product->get_meta( Catalog::META_ENABLED ) : '';
		$category = $product ? (string) $product->get_meta( Catalog::META_CATEGORY ) : '';
		$image    = $product ? (int) $product->get_meta( Catalog::META_IMAGE ) : 0;
		$inherit  = $product ? Catalog::category( $product ) : null;
		$labels   = SettingsPage::category_labels();
		?>
		<div id="tryonme_product_data" class="panel woocommerce_options_panel hidden">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false ); ?>
			<div class="options_group">
				<?php
				woocommerce_wp_select(
					array(
						'id'      => 'tryonme_enabled',
						'label'   => __( 'Try it on button', 'maisontry' ),
						'value'   => $enabled,
						'options' => array(
							''    => __( 'Automatic (from category)', 'maisontry' ),
							'yes' => __( 'Show', 'maisontry' ),
							'no'  => __( 'Hide', 'maisontry' ),
						),
					)
				);
				$category_options = array( '' => $inherit ? sprintf( /* translators: %s: category label */ __( 'From category: %s', 'maisontry' ), $labels[ $inherit ] ) : __( 'From category (not set)', 'maisontry' ) );
				foreach ( Settings::CATEGORIES as $value ) {
					$category_options[ $value ] = $labels[ $value ];
				}
				woocommerce_wp_select(
					array(
						'id'          => 'tryonme_category',
						'label'       => __( 'Type of item', 'maisontry' ),
						'value'       => $category,
						'options'     => $category_options,
						'desc_tip'    => true,
						'description' => __( 'Tells the fitting room how this item is worn.', 'maisontry' ),
					)
				);
				?>
				<p class="form-field">
					<label for="tryonme_image_id"><?php esc_html_e( 'Image to try on', 'maisontry' ); ?></label>
					<?php $this->image_picker( 'tryonme_image_id', $image, 'tryonme_image_id' ); ?>
					<span class="description" style="display:block;clear:both;"><?php esc_html_e( 'Optional. A flat-lay or plain-background photo of just the item works best. Defaults to the main product image.', 'maisontry' ); ?></span>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Saved with the product, after checking the panel's nonce and the user's capability.
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public function save_product( $product ) {
		if (
			! isset( $_POST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'edit_post', $product->get_id() )
		) {
			return;
		}
		$enabled  = isset( $_POST['tryonme_enabled'] ) ? sanitize_key( wp_unslash( $_POST['tryonme_enabled'] ) ) : '';
		$category = isset( $_POST['tryonme_category'] ) ? sanitize_key( wp_unslash( $_POST['tryonme_category'] ) ) : '';
		$image    = isset( $_POST['tryonme_image_id'] ) ? absint( $_POST['tryonme_image_id'] ) : 0;
		$product->update_meta_data( Catalog::META_ENABLED, in_array( $enabled, array( 'yes', 'no' ), true ) ? $enabled : '' );
		$product->update_meta_data( Catalog::META_CATEGORY, in_array( $category, Settings::CATEGORIES, true ) ? $category : '' );
		$product->update_meta_data( Catalog::META_IMAGE, $image ? $image : '' );
	}

	/**
	 * @param int      $loop           Variation index.
	 * @param array    $variation_data Unused.
	 * @param \WP_Post $variation      Variation post.
	 */
	public function variation_field( $loop, $variation_data, $variation ) {
		$image = (int) get_post_meta( $variation->ID, Catalog::META_IMAGE, true );
		?>
		<p class="form-row form-row-full">
			<input type="hidden" name="<?php echo esc_attr( self::VARIATION_FIELD . '[' . (int) $loop . ']' ); ?>" value="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>" />
			<label><?php esc_html_e( 'MaisonTry: image to try on (optional)', 'maisontry' ); ?></label><br />
			<?php $this->image_picker( 'tryonme_variation_image[' . (int) $loop . ']', $image, 'tryonme_variation_image_' . (int) $loop ); ?>
		</p>
		<?php
	}

	/**
	 * @param int $variation_id Variation ID.
	 * @param int $loop         Variation index.
	 */
	public function save_variation( $variation_id, $loop ) {
		if (
			! isset( $_POST[ self::VARIATION_FIELD ][ $loop ] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::VARIATION_FIELD ][ $loop ] ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'edit_post', $variation_id )
		) {
			return;
		}
		$image     = isset( $_POST['tryonme_variation_image'][ $loop ] ) ? absint( $_POST['tryonme_variation_image'][ $loop ] ) : 0;
		$variation = wc_get_product( $variation_id );
		if ( $variation ) {
			$variation->update_meta_data( Catalog::META_IMAGE, $image ? $image : '' );
			$variation->save_meta_data();
		}
	}
}
