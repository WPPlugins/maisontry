<?php
/**
 * Products list: a "Try on" column, plus the MaisonTry settings in quick edit and bulk edit.
 *
 * @package TryOnMe
 */

namespace TryOnMe\Admin;

use TryOnMe\Catalog;
use TryOnMe\Settings;

defined( 'ABSPATH' ) || exit;

final class ProductList {

	const COLUMN       = 'tryonme';
	const NONCE_ACTION = 'tryonme_list_edit';
	const NONCE_FIELD  = 'tryonme_list_nonce';

	public function register() {
		add_filter( 'manage_edit-product_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'woocommerce_product_quick_edit_end', array( $this, 'quick_edit_fields' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( $this, 'quick_edit_save' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( $this, 'bulk_edit_fields' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( $this, 'bulk_edit_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * @param string $hook Admin page hook.
	 */
	public function assets( $hook ) {
		$screen = get_current_screen();
		if ( 'edit.php' !== $hook || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		wp_add_inline_style(
			'woocommerce_admin_styles',
			'table.wp-list-table .column-tryonme{width:7em}' .
			'.tryonme-col{white-space:nowrap}' .
			'.tryonme-col.is-on::before{content:"";display:inline-block;width:6px;height:6px;border-radius:50%;background:#1c1a17;margin:0 6px 1px 0;vertical-align:middle}' .
			'.tryonme-col.is-off{color:#8a8278}'
		);
		wp_enqueue_script( 'tryonme-list', TRYONME_URL . 'assets/admin-list.js', array( 'jquery', 'inline-edit-post' ), TRYONME_VERSION, true );
	}

	/**
	 * Adds the column after the product categories.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'product_cat' === $key ) {
				$out[ self::COLUMN ] = __( 'Try on', 'maisontry' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Try on', 'maisontry' );
		}
		return $out;
	}

	/** @return array<string,string> */
	private static function short_labels() {
		return array(
			'top'       => __( 'Top', 'maisontry' ),
			'bottom'    => __( 'Bottom', 'maisontry' ),
			'full'      => __( 'Full outfit', 'maisontry' ),
			'eastern'   => __( 'Eastern', 'maisontry' ),
			'outerwear' => __( 'Outerwear', 'maisontry' ),
			'footwear'  => __( 'Shoes', 'maisontry' ),
			'accessory' => __( 'Accessory', 'maisontry' ),
		);
	}

	/**
	 * Why the button doesn't show, in the merchant's words.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function off_reason( $product ) {
		if ( ! Settings::get( 'enabled' ) ) {
			return __( 'The Try it on button is switched off in WooCommerce → MaisonTry.', 'maisontry' );
		}
		if ( 'no' === $product->get_meta( Catalog::META_ENABLED ) ) {
			return __( 'Hidden for this product.', 'maisontry' );
		}
		if ( ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return __( 'Only simple and variable products can be tried on.', 'maisontry' );
		}
		if ( null === Catalog::category( $product ) ) {
			return __( 'No item type. Map its category in WooCommerce → MaisonTry, or set a type on the product.', 'maisontry' );
		}
		return __( 'No product image to try on.', 'maisontry' );
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 */
	public function column( $column, $post_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		if ( Catalog::enabled( $product ) ) {
			$labels = self::short_labels();
			$type   = (string) Catalog::category( $product );
			printf(
				'<span class="tryonme-col is-on" title="%1$s">%2$s</span>',
				esc_attr__( 'Shows the Try it on button.', 'maisontry' ),
				esc_html( isset( $labels[ $type ] ) ? $labels[ $type ] : $type )
			);
		} else {
			printf(
				'<span class="tryonme-col is-off" title="%1$s"><span aria-hidden="true">—</span><span class="screen-reader-text">%2$s</span></span>',
				esc_attr( self::off_reason( $product ) ),
				esc_html( self::off_reason( $product ) )
			);
		}
		// Current values for quick edit (read by assets/admin-list.js).
		printf(
			'<span class="hidden" id="tryonme_inline_%1$d" data-enabled="%2$s" data-category="%3$s"></span>',
			(int) $post_id,
			esc_attr( (string) $product->get_meta( Catalog::META_ENABLED ) ),
			esc_attr( (string) $product->get_meta( Catalog::META_CATEGORY ) )
		);
	}

	/**
	 * A labelled select in WooCommerce's quick/bulk edit layout.
	 *
	 * @param string               $label   Label.
	 * @param string               $name    Field name.
	 * @param array<string,string> $options Value => label.
	 */
	private static function select( $label, $name, array $options ) {
		?>
		<label class="alignleft">
			<span class="title"><?php echo esc_html( $label ); ?></span>
			<span class="input-text-wrap">
				<select class="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<?php foreach ( $options as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			</span>
		</label>
		<?php
	}

	/** @return array<string,string> */
	private static function type_options() {
		$labels  = SettingsPage::category_labels();
		$options = array();
		foreach ( Settings::CATEGORIES as $value ) {
			$options[ $value ] = $labels[ $value ];
		}
		return $options;
	}

	/** Nonce for the MaisonTry fields in quick edit and bulk edit (no id: the row is cloned). */
	private static function nonce_input() {
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::NONCE_FIELD ), esc_attr( wp_create_nonce( self::NONCE_ACTION ) ) );
	}

	public function quick_edit_fields() {
		?>
		<br class="clear" />
		<h4><?php esc_html_e( 'MaisonTry', 'maisontry' ); ?></h4>
		<?php
		self::nonce_input();
		self::select(
			__( 'Button', 'maisontry' ),
			'tryonme_enabled',
			array(
				''    => __( 'Automatic (from category)', 'maisontry' ),
				'yes' => __( 'Show', 'maisontry' ),
				'no'  => __( 'Hide', 'maisontry' ),
			)
		);
		self::select(
			__( 'Item type', 'maisontry' ),
			'tryonme_category',
			array( '' => __( 'From category', 'maisontry' ) ) + self::type_options()
		);
	}

	/**
	 * Quick edit save, after checking the MaisonTry nonce and the user's capability.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function quick_edit_save( $product ) {
		if (
			! isset( $_REQUEST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'edit_post', $product->get_id() )
			|| ! isset( $_REQUEST['tryonme_enabled'], $_REQUEST['tryonme_category'] )
		) {
			return;
		}
		$enabled  = sanitize_key( wp_unslash( $_REQUEST['tryonme_enabled'] ) );
		$category = sanitize_key( wp_unslash( $_REQUEST['tryonme_category'] ) );
		$this->apply( $product, $enabled, $category );
	}

	public function bulk_edit_fields() {
		?>
		<br class="clear" />
		<h4><?php esc_html_e( 'MaisonTry', 'maisontry' ); ?></h4>
		<?php
		self::nonce_input();
		self::select(
			__( 'Button', 'maisontry' ),
			'tryonme_bulk_enabled',
			array(
				''     => __( '— No change —', 'maisontry' ),
				'auto' => __( 'Automatic (from category)', 'maisontry' ),
				'yes'  => __( 'Show', 'maisontry' ),
				'no'   => __( 'Hide', 'maisontry' ),
			)
		);
		self::select(
			__( 'Item type', 'maisontry' ),
			'tryonme_bulk_category',
			array(
				''        => __( '— No change —', 'maisontry' ),
				'inherit' => __( 'From category', 'maisontry' ),
			) + self::type_options()
		);
	}

	/**
	 * Bulk edit save, after checking the MaisonTry nonce and the user's capability.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function bulk_edit_save( $product ) {
		if (
			! isset( $_REQUEST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'edit_post', $product->get_id() )
		) {
			return;
		}
		$enabled  = isset( $_REQUEST['tryonme_bulk_enabled'] ) ? sanitize_key( wp_unslash( $_REQUEST['tryonme_bulk_enabled'] ) ) : '';
		$category = isset( $_REQUEST['tryonme_bulk_category'] ) ? sanitize_key( wp_unslash( $_REQUEST['tryonme_bulk_category'] ) ) : '';
		if ( '' === $enabled && '' === $category ) {
			return;
		}
		$this->apply(
			$product,
			'' === $enabled ? null : ( 'auto' === $enabled ? '' : $enabled ),
			'' === $category ? null : ( 'inherit' === $category ? '' : $category )
		);
	}

	/**
	 * Saves the values (null = leave as is). Saving the product queues a catalogue sync.
	 *
	 * @param \WC_Product $product  Product.
	 * @param string|null $enabled  '', 'yes' or 'no'.
	 * @param string|null $category '' or a garment category.
	 */
	private function apply( $product, $enabled, $category ) {
		if ( null !== $enabled ) {
			$product->update_meta_data( Catalog::META_ENABLED, in_array( $enabled, array( 'yes', 'no' ), true ) ? $enabled : '' );
		}
		if ( null !== $category ) {
			$product->update_meta_data( Catalog::META_CATEGORY, in_array( $category, Settings::CATEGORIES, true ) ? $category : '' );
		}
		$product->save();
	}
}
