<?php
/**
 * Product edit screen: general info, main image and attributes (from the
 * schema).
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Meta_Boxes {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . SVPCX_POST_TYPE, array( $this, 'save' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( $this, 'apply_visibility' ), 10, 2 );
	}

	public function register_meta_boxes() {
		add_meta_box( 'svpcx_general_box', __( 'General information', 'svetix-product-compare-hub' ), array( $this, 'render_general_box' ), SVPCX_POST_TYPE, 'normal', 'high' );
		add_meta_box( 'svpcx_image_box', __( 'Product image', 'svetix-product-compare-hub' ), array( $this, 'render_image_box' ), SVPCX_POST_TYPE, 'normal', 'high' );
		add_meta_box( 'svpcx_specs_box', __( 'Attributes (spec sheet)', 'svetix-product-compare-hub' ), array( $this, 'render_specs_box' ), SVPCX_POST_TYPE, 'normal', 'high' );
	}

	private function nonce_field() {
		wp_nonce_field( 'svpcx_save_meta', 'svpcx_meta_nonce' );
	}

	public function render_general_box( $post ) {
		$this->nonce_field();
		$subtitle     = get_post_meta( $post->ID, '_svpcx_subtitle', true );
		$release_date = SVPCX_Render::get_release_date( $post->ID );
		$price        = SVPCX_Render::get_price( $post->ID );
		$is_visible   = ! in_array( $post->post_status, array( 'draft', 'pending', 'private' ), true );
		?>
		<p style="padding:10px 12px;background:#f3f4f9;border-radius:6px;">
			<label class="pcx-admin-label" style="display:inline-flex;align-items:center;gap:6px;">
				<input type="checkbox" id="svpcx_visible" name="svpcx_visible" value="1" <?php checked( $is_visible ); ?>>
				<strong><?php esc_html_e( 'Visible on the site (catalog, search and product page)', 'svetix-product-compare-hub' ); ?></strong>
			</label>
			<br><span class="description"><?php esc_html_e( 'Untick to hide this product without deleting it: it stays saved here and can be shown again at any time.', 'svetix-product-compare-hub' ); ?></span>
		</p>
		<p>
			<label class="pcx-admin-label" for="svpcx_subtitle"><?php esc_html_e( 'Short subtitle (shown under the product name)', 'svetix-product-compare-hub' ); ?></label>
			<input type="text" class="widefat" id="svpcx_subtitle" name="svpcx_subtitle" value="<?php echo esc_attr( $subtitle ); ?>" placeholder="<?php esc_attr_e( 'e.g. The lightest laptop of the range', 'svetix-product-compare-hub' ); ?>">
		</p>
		<p>
			<label class="pcx-admin-label" for="svpcx_release_date"><?php esc_html_e( 'Release date', 'svetix-product-compare-hub' ); ?></label>
			<input type="date" id="svpcx_release_date" name="svpcx_release_date" value="<?php echo esc_attr( $release_date ); ?>">
			<span class="description"><?php esc_html_e( 'Also drives the catalog order: newest products first. Products without a date are shown last.', 'svetix-product-compare-hub' ); ?></span>
		</p>
		<p>
			<label class="pcx-admin-label" for="svpcx_price"><?php esc_html_e( 'Price (optional)', 'svetix-product-compare-hub' ); ?></label>
			<input type="text" id="svpcx_price" name="svpcx_price" value="<?php echo esc_attr( $price ); ?>" placeholder="<?php esc_attr_e( 'e.g. 749 CHF', 'svetix-product-compare-hub' ); ?>">
			<span class="description"><?php esc_html_e( 'Free text. Leave empty to hide the price everywhere.', 'svetix-product-compare-hub' ); ?></span>
		</p>
		<p class="description"><?php esc_html_e( 'The main editor above holds the full description; the "Excerpt" field (below the editor) is the short text shown next to the image on the product page.', 'svetix-product-compare-hub' ); ?></p>
		<?php
	}

	public function render_image_box( $post ) {
		$main_image = SVPCX_Render::get_main_image( $post->ID );
		?>
		<div class="pcx-main-image-box">
			<p class="description" style="margin-top:0;"><?php esc_html_e( 'One picture per product, shown in the catalog grid, on the product page and in the comparison table. Leave it empty to use the WordPress featured image ("Main image" box in the sidebar) instead.', 'svetix-product-compare-hub' ); ?></p>
			<div class="pcx-image-thumbs" data-main-image-thumbs>
				<?php if ( $main_image ) : ?>
					<span class="pcx-image-thumb"><img src="<?php echo esc_url( $main_image, array( 'http', 'https', 'data' ) ); ?>" alt=""><i class="pcx-thumb-remove" data-remove-main-image>&times;</i></span>
				<?php endif; ?>
			</div>
			<p style="margin-bottom:0;"><button type="button" class="button pcx-pick-main-image"><?php esc_html_e( 'Choose image', 'svetix-product-compare-hub' ); ?></button></p>
			<input type="hidden" id="svpcx_cover_image" name="svpcx_cover_image" value="<?php echo esc_attr( $main_image ); ?>">
			<p class="description" style="margin:10px 0 0;"><?php esc_html_e( 'Colour variants with an image gallery per colour and a lightbox are available in the Pro edition.', 'svetix-product-compare-hub' ); ?></p>
		</div>
		<?php
	}

	public function render_specs_box( $post ) {
		$attrs  = SVPCX_Render::get_attrs( $post->ID );
		$groups = SVPCX_Schema::instance()->get_groups();
		?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: link to the Attributes page */
				esc_html__( 'The fields below come from %s: add, rename or remove attributes there and every product gets the new fields. Empty fields are simply not shown on the site.', 'svetix-product-compare-hub' ),
				'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-attributes' ) ) . '">' . esc_html__( 'Products > Attributes', 'svetix-product-compare-hub' ) . '</a>'
			);
			?>
		</p>
		<div class="pcx-admin-tabs">
			<?php foreach ( $groups as $group ) : ?>
				<?php if ( empty( $group['attributes'] ) ) { continue; } ?>
				<fieldset class="pcx-admin-fieldset">
					<legend><?php echo esc_html( SVPCX_Schema::label( $group['title'] ) ); ?></legend>
					<table class="form-table pcx-form-table"><tbody>
					<?php foreach ( $group['attributes'] as $attr ) :
						$key   = $attr['key'];
						$value = isset( $attrs[ $key ] ) ? $attrs[ $key ] : '';
						$id    = 'svpcx_attr_' . $key;
						$label = SVPCX_Schema::label( $attr['label'] ) . ( '' !== $attr['unit'] ? ' (' . $attr['unit'] . ')' : '' );
						?>
						<tr>
							<th><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td>
								<?php if ( 'yesno' === $attr['type'] ) : ?>
									<select id="<?php echo esc_attr( $id ); ?>" name="svpcx_attrs[<?php echo esc_attr( $key ); ?>]">
										<option value="" <?php selected( '', (string) $value ); ?>><?php esc_html_e( '— not specified —', 'svetix-product-compare-hub' ); ?></option>
										<option value="1" <?php selected( '1', (string) $value ); ?>><?php esc_html_e( 'Yes', 'svetix-product-compare-hub' ); ?></option>
										<option value="0" <?php selected( '0', (string) $value ); ?>><?php esc_html_e( 'No', 'svetix-product-compare-hub' ); ?></option>
									</select>
								<?php elseif ( 'longtext' === $attr['type'] ) : ?>
									<textarea class="widefat" rows="3" id="<?php echo esc_attr( $id ); ?>" name="svpcx_attrs[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $value ); ?></textarea>
								<?php elseif ( 'multi' === $attr['type'] ) : ?>
									<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>" name="svpcx_attrs[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( is_array( $value ) ? implode( ', ', $value ) : $value ); ?>" placeholder="<?php esc_attr_e( 'Several values separated by commas, e.g. 128, 256, 512', 'svetix-product-compare-hub' ); ?>">
								<?php else : ?>
									<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>" name="svpcx_attrs[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>">
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody></table>
				</fieldset>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['svpcx_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['svpcx_meta_nonce'] ) ), 'svpcx_save_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['svpcx_subtitle'] ) ) {
			update_post_meta( $post_id, '_svpcx_subtitle', sanitize_text_field( wp_unslash( $_POST['svpcx_subtitle'] ) ) );
		}
		if ( isset( $_POST['svpcx_price'] ) ) {
			update_post_meta( $post_id, '_svpcx_price', sanitize_text_field( wp_unslash( $_POST['svpcx_price'] ) ) );
		}
		if ( isset( $_POST['svpcx_release_date'] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_POST['svpcx_release_date'] ) );
			if ( '' === $raw ) {
				delete_post_meta( $post_id, '_svpcx_release_date' );
			} elseif ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				update_post_meta( $post_id, '_svpcx_release_date', $raw );
			}
		}

		if ( ! empty( $_POST['svpcx_cover_image'] ) ) {
			update_post_meta( $post_id, '_svpcx_cover_image', SVPCX_Render::sanitize_image_url( sanitize_text_field( wp_unslash( $_POST['svpcx_cover_image'] ) ) ) );
		} else {
			delete_post_meta( $post_id, '_svpcx_cover_image' );
		}

		$attrs_out = array();
		if ( ! empty( $_POST['svpcx_attrs'] ) && is_array( $_POST['svpcx_attrs'] ) ) {
			$schema = SVPCX_Schema::instance()->get_attributes();
			foreach ( map_deep( wp_unslash( $_POST['svpcx_attrs'] ), 'sanitize_textarea_field' ) as $key => $value ) {
				$key = sanitize_key( $key );
				if ( ! isset( $schema[ $key ] ) ) {
					continue;
				}
				$value = 'longtext' === $schema[ $key ]['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
				if ( '' === trim( $value ) ) {
					continue;
				}
				$attrs_out[ $key ] = $value;
			}
		}
		update_post_meta( $post_id, '_svpcx_attrs', $attrs_out );
		SVPCX_Schema::write_filter_index( $post_id, $attrs_out );
	}

	/**
	 * Maps the "Visible on the site" checkbox to publish/draft before the
	 * post is written (avoids a recursive wp_update_post() inside save_post).
	 */
	public function apply_visibility( $data, $postarr ) {
		if ( ! isset( $data['post_type'] ) || SVPCX_POST_TYPE !== $data['post_type'] ) {
			return $data;
		}
		if ( ! isset( $_POST['svpcx_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['svpcx_meta_nonce'] ) ), 'svpcx_save_meta' ) ) {
			return $data;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $data;
		}
		if ( in_array( $data['post_status'], array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			return $data;
		}
		if ( empty( $_POST['svpcx_visible'] ) ) {
			$data['post_status'] = 'draft';
		} elseif ( in_array( $data['post_status'], array( 'draft', 'pending', 'private' ), true ) ) {
			$data['post_status'] = 'publish';
		}
		return $data;
	}
}
