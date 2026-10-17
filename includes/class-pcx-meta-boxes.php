<?php
/**
 * Product edit screen: general info, attributes (from the schema), colors
 * with image galleries and highlights.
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
		add_meta_box( 'svpcx_colors_box', __( 'Colors / variants and image gallery', 'svetix-product-compare-hub' ), array( $this, 'render_colors_box' ), SVPCX_POST_TYPE, 'normal', 'high' );
		add_meta_box( 'svpcx_specs_box', __( 'Attributes (spec sheet)', 'svetix-product-compare-hub' ), array( $this, 'render_specs_box' ), SVPCX_POST_TYPE, 'normal', 'high' );
		add_meta_box( 'svpcx_special_box', __( 'Highlights (one per line)', 'svetix-product-compare-hub' ), array( $this, 'render_special_box' ), SVPCX_POST_TYPE, 'side', 'default' );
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

	public function render_colors_box( $post ) {
		$colors      = SVPCX_Render::get_colors( $post->ID );
		$cover_image = SVPCX_Render::get_cover_image( $post->ID );
		?>
		<div class="pcx-cover-image-box" style="padding:10px 12px;background:#f3f4f9;border-radius:6px;margin-bottom:14px;">
			<p style="margin-top:0;"><strong><?php esc_html_e( 'Main catalog image (optional)', 'svetix-product-compare-hub' ); ?></strong></p>
			<p class="description"><?php esc_html_e( 'If set, this image (not tied to any color) is always used in the catalog grid and in the comparison table instead of the first image of the first color below. The product page with the color switcher is not affected.', 'svetix-product-compare-hub' ); ?></p>
			<div class="pcx-color-thumbs" data-cover-thumbs>
				<?php if ( $cover_image ) : ?>
					<span class="pcx-color-thumb"><img src="<?php echo esc_url( $cover_image, array( 'http', 'https', 'data' ) ); ?>" alt=""><i class="pcx-thumb-remove" data-remove-cover-image>&times;</i></span>
				<?php endif; ?>
			</div>
			<p style="margin-bottom:0;"><button type="button" class="button pcx-manage-cover-image"><?php esc_html_e( 'Choose image', 'svetix-product-compare-hub' ); ?></button></p>
			<input type="hidden" id="svpcx_cover_image" name="svpcx_cover_image" value="<?php echo esc_attr( $cover_image ); ?>">
		</div>
		<div id="pcx-colors-repeater" data-index="<?php echo (int) count( $colors ); ?>">
			<p class="description"><?php esc_html_e( 'Add every color (or variant) with its hex code and gallery images. The first image of each color is the main image shown when that color is selected. Products without colors simply use the main image / featured image.', 'svetix-product-compare-hub' ); ?></p>
			<div class="pcx-color-rows">
				<?php foreach ( $colors as $i => $color ) : ?>
					<?php $this->render_color_row( $i, $color ); ?>
				<?php endforeach; ?>
			</div>
			<button type="button" class="button" id="pcx-add-color"><?php esc_html_e( '+ Add color', 'svetix-product-compare-hub' ); ?></button>
		</div>
		<script type="text/html" id="tmpl-pcx-color-row">
			<?php $this->render_color_row( '__INDEX__', array( 'name' => '', 'hex' => '#7C3AED', 'images' => array() ) ); ?>
		</script>
		<?php
	}

	private function render_color_row( $i, $color ) {
		$name   = isset( $color['name'] ) ? $color['name'] : '';
		$hex    = isset( $color['hex'] ) ? $color['hex'] : '#7C3AED';
		$images = isset( $color['images'] ) ? $color['images'] : array();
		?>
		<div class="pcx-color-row" data-row>
			<div class="pcx-color-row-main">
				<input type="text" name="svpcx_colors[<?php echo esc_attr( $i ); ?>][name]" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( 'Color name, e.g. Midnight Blue', 'svetix-product-compare-hub' ); ?>" class="pcx-color-name">
				<input type="text" name="svpcx_colors[<?php echo esc_attr( $i ); ?>][hex]" value="<?php echo esc_attr( $hex ); ?>" class="pcx-color-hex-picker">
				<button type="button" class="button pcx-manage-images"><?php esc_html_e( 'Manage images', 'svetix-product-compare-hub' ); ?></button>
				<button type="button" class="button-link pcx-remove-color" aria-label="<?php esc_attr_e( 'Remove color', 'svetix-product-compare-hub' ); ?>">&times;</button>
			</div>
			<div class="pcx-color-thumbs" data-thumbs>
				<?php foreach ( (array) $images as $url ) : ?>
					<span class="pcx-color-thumb"><img src="<?php echo esc_url( $url, array( 'http', 'https', 'data' ) ); ?>" alt=""><i class="pcx-thumb-remove" data-remove-thumb>&times;</i></span>
				<?php endforeach; ?>
			</div>
			<input type="hidden" class="pcx-color-images-json" name="svpcx_colors[<?php echo esc_attr( $i ); ?>][images_json]" value="<?php echo esc_attr( wp_json_encode( array_values( (array) $images ) ) ); ?>">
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
					<legend><?php echo esc_html( SVPCX_I18n::t( $group['title'] ) ); ?></legend>
					<table class="form-table pcx-form-table"><tbody>
					<?php foreach ( $group['attributes'] as $attr ) :
						$key   = $attr['key'];
						$value = isset( $attrs[ $key ] ) ? $attrs[ $key ] : '';
						$id    = 'svpcx_attr_' . $key;
						$label = SVPCX_I18n::t( $attr['label'] ) . ( '' !== $attr['unit'] ? ' (' . $attr['unit'] . ')' : '' );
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

	public function render_special_box( $post ) {
		$special = SVPCX_Render::get_special_features( $post->ID );
		?>
		<textarea class="widefat" rows="6" name="svpcx_special" placeholder="<?php esc_attr_e( "e.g.\nFoldable design\n2-year warranty included\nMade from recycled aluminium", 'svetix-product-compare-hub' ); ?>"><?php echo esc_textarea( implode( "\n", $special ) ); ?></textarea>
		<p class="description"><?php esc_html_e( 'One highlight per line. Shown as a list at the end of the spec sheet.', 'svetix-product-compare-hub' ); ?></p>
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

		$colors_out = array();
		if ( ! empty( $_POST['svpcx_colors'] ) && is_array( $_POST['svpcx_colors'] ) ) {
			foreach ( map_deep( wp_unslash( $_POST['svpcx_colors'] ), 'sanitize_text_field' ) as $row ) {
				$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
				if ( '' === $name ) {
					continue;
				}
				$hex    = isset( $row['hex'] ) ? sanitize_hex_color( $row['hex'] ) : '';
				$images = array();
				if ( ! empty( $row['images_json'] ) ) {
					$decoded = json_decode( wp_kses( (string) $row['images_json'], array() ), true );
					if ( is_array( $decoded ) ) {
						$images = array_values( array_filter( array_map( array( 'SVPCX_Render', 'sanitize_image_url' ), $decoded ) ) );
					}
				}
				$colors_out[] = array(
					'name'   => $name,
					'slug'   => sanitize_title( $name ),
					'hex'    => $hex ? $hex : '#7C3AED',
					'images' => $images,
				);
			}
		}
		update_post_meta( $post_id, '_svpcx_colors', $colors_out );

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

		if ( isset( $_POST['svpcx_special'] ) ) {
			$lines = preg_split( '/[\r\n]+/', sanitize_textarea_field( wp_unslash( $_POST['svpcx_special'] ) ) );
			$lines = array_filter( array_map( 'sanitize_text_field', $lines ) );
			update_post_meta( $post_id, '_svpcx_special', array_values( $lines ) );
		}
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
