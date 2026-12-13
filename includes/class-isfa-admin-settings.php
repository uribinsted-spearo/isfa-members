<?php
/**
 * Admin menu and settings screen.
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

/**
 * The "חברי עמותה" menu and its settings page.
 */
final class ISFA_Admin_Settings {

	const MENU_SLUG = 'isfa-members';
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hooks in.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Adds the menu.
	 */
	public function add_menu() {
		add_menu_page( 'חברי עמותה', 'חברי עמותה', self::CAPABILITY, self::MENU_SLUG, array( $this, 'render_settings' ), 'dashicons-groups', 56 );
		add_submenu_page( self::MENU_SLUG, 'הגדרות', 'הגדרות', self::CAPABILITY, self::MENU_SLUG, array( $this, 'render_settings' ) );
	}

	/**
	 * Registers the options.
	 */
	public function register_settings() {
		register_setting(
			'isfa_members_settings',
			ISFA_Membership::OPTION_PRODUCT_IDS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_ids' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Turns "12, 34" into array( 12, 34 ).
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public function sanitize_ids( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}

	/**
	 * Renders the settings page.
	 */
	public function render_settings() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$ids = ISFA_Membership::product_ids();
		?>
		<div class="wrap">
			<h1>חברי עמותה – הגדרות</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'isfa_members_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="isfa-product-ids">מוצרי דמי חבר</label></th>
						<td>
							<input type="text" class="regular-text" id="isfa-product-ids" name="<?php echo esc_attr( ISFA_Membership::OPTION_PRODUCT_IDS ); ?>" value="<?php echo esc_attr( implode( ', ', $ids ) ); ?>" dir="ltr" />
							<p class="description">מזהי המוצרים (ID) של דמי החבר, מופרדים בפסיק. הזמנה ששולמה עם אחד מהם מאריכה את החברות ב-12 חודשים.</p>
							<?php if ( $ids ) : ?>
								<ul>
									<?php foreach ( $ids as $id ) : ?>
										<?php $product = wc_get_product( $id ); ?>
										<li><?php echo esc_html( $id . ' – ' . ( $product ? $product->get_name() : 'מוצר לא נמצא' ) ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( 'שמירה' ); ?>
			</form>
			<p>שליחת הודעות (ManyChat / מייל): <strong><?php echo ISFA_MEMBERS_SEND_ENABLED ? 'פעילה' : 'כבויה'; ?></strong></p>
		</div>
		<?php
	}
}
