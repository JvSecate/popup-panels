<?php
/**
 * Plugin Name: Popup Panels
 * Description: Adds a popup panel content type with drawer and modal layouts, a link shortcode and shared open and close behavior.
 * Version: 1.2.1
 * Author: Jv Secate
 * Text Domain: popup-panels
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POPUP_PANELS_VERSION', '1.2.1' );
define( 'POPUP_PANELS_DIR', plugin_dir_path( __FILE__ ) );
define( 'POPUP_PANELS_URL', plugin_dir_url( __FILE__ ) );

if ( ! function_exists( 'popup_panels_target' ) ) {
	/**
	 * Return a stable target/id for a formatted text popup panel.
	 */
	function popup_panels_target( $post_id ) {
		$target = get_post_meta( $post_id, '_popup_panel_target', true );
		if ( ! $target ) {
			$post   = get_post( $post_id );
			$target = $post && ! empty( $post->post_name ) ? $post->post_name : 'popup-' . $post_id;
		}

		$target = sanitize_title( $target );

		return $target ? $target : 'popup-' . absint( $post_id );
	}
}

add_action( 'init', function () {
	load_plugin_textdomain(
		'popup-panels',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);
} );

add_action( 'init', 'popup_panels_register_post_type' );
add_action( 'admin_menu', 'popup_panels_expected_menu' );
add_action( 'add_meta_boxes', 'popup_panels_add_meta_boxes' );
add_action( 'save_post_popup_panel', 'popup_panels_save_post' );
add_action( 'save_post_product', 'popup_panels_save_product' );
add_action( 'admin_enqueue_scripts', 'popup_panels_admin_assets' );
add_action( 'wp_enqueue_scripts', 'popup_panels_enqueue_assets' );
add_action( 'wp_footer', 'popup_panels_render_custom_popups', 6 );
add_shortcode( 'popup_panel_link', 'popup_panel_link_shortcode' );

function popup_panels_asset_version( $relative_path ) {
	$path = POPUP_PANELS_DIR . ltrim( $relative_path, '/' );

	return file_exists( $path ) ? POPUP_PANELS_VERSION . '-' . filemtime( $path ) : POPUP_PANELS_VERSION;
}

function popup_panels_register_post_type() {
	register_post_type(
		'popup_panel',
		[
			'labels'       => [
				'name'          => __( 'Popup panels', 'popup-panels' ),
				'singular_name' => __( 'Popup panel', 'popup-panels' ),
				'add_new_item'  => __( 'Add New Popup panel', 'popup-panels' ),
				'edit_item'     => __( 'Edit Popup panel', 'popup-panels' ),
				'new_item'      => __( 'New Popup panel', 'popup-panels' ),
				'view_item'     => __( 'View Popup panel', 'popup-panels' ),
				'menu_name'     => __( 'Popup panels', 'popup-panels' ),
			],
			'public'       => false,
			'show_ui'      => true,
			'menu_icon'    => 'dashicons-format-aside',
			'supports'     => [ 'title', 'editor', 'page-attributes' ],
			'show_in_rest' => true,
		]
	);
}

/**
 * Return the popups the active theme (or another plugin) expects, as target => name.
 *
 * Declare them with: add_filter( 'popup_panels_expected', fn( $list ) => $list + [ 'target' => 'Name' ] );
 */
function popup_panels_expected() {
	$expected = [];
	foreach ( (array) apply_filters( 'popup_panels_expected', [] ) as $target => $name ) {
		$target = sanitize_title( $target );
		if ( $target ) {
			$expected[ $target ] = (string) $name;
		}
	}

	return $expected;
}

function popup_panels_expected_menu() {
	add_submenu_page(
		'edit.php?post_type=popup_panel',
		__( 'Expected popups', 'popup-panels' ),
		__( 'Expected popups', 'popup-panels' ),
		'edit_posts',
		'popup-panels-expected',
		'popup_panels_expected_page'
	);
}

function popup_panels_expected_page() {
	// Same selection and order as the front end, so the listed popup is the one that opens.
	$published = [];
	$other     = [];
	foreach ( get_posts( [ 'post_type' => 'popup_panel', 'post_status' => [ 'publish', 'draft', 'pending', 'future', 'private' ], 'posts_per_page' => -1, 'orderby' => [ 'menu_order' => 'ASC', 'date' => 'ASC' ] ] ) as $panel ) {
		$target = popup_panels_target( $panel->ID );
		if ( 'publish' === $panel->post_status ) {
			$published += [ $target => $panel->ID ];
		} else {
			$other += [ $target => $panel->ID ];
		}
	}

	$expected = popup_panels_expected();

	echo '<div class="wrap"><h1>' . esc_html__( 'Expected popups', 'popup-panels' ) . '</h1>';

	if ( ! $expected ) {
		echo '<p>' . esc_html__( 'The active theme declares no popups.', 'popup-panels' ) . '</p></div>';
		return;
	}

	echo '<p>' . esc_html__( 'Popups the active theme links to. A popup exists when a published popup panel uses the same target.', 'popup-panels' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th>' . esc_html__( 'Popup', 'popup-panels' ) . '</th>';
	echo '<th>' . esc_html__( 'Popup target', 'popup-panels' ) . '</th>';
	echo '<th>' . esc_html__( 'Status', 'popup-panels' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $expected as $target => $name ) {
		if ( isset( $published[ $target ] ) ) {
			$id     = $published[ $target ];
			$status = __( 'Created', 'popup-panels' );
		} elseif ( isset( $other[ $target ] ) ) {
			$id     = $other[ $target ];
			$status = __( 'Not published', 'popup-panels' );
		} else {
			$id     = 0;
			$status = __( 'Missing', 'popup-panels' );
		}

		$link   = $id ? get_edit_post_link( $id ) : '';
		$status = $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $status ) . '</a>' : esc_html( $status );

		echo '<tr><td>' . esc_html( $name ) . '</td><td><code>' . esc_html( $target ) . '</code></td><td>' . $status . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	echo '</tbody></table></div>';
}

function popup_panels_add_meta_boxes() {
	add_meta_box(
		'popup_panel_fields',
		__( 'Popup settings', 'popup-panels' ),
		'popup_panels_metabox',
		'popup_panel',
		'side'
	);
	add_meta_box(
		'popup_panel_product',
		__( 'Product popups', 'popup-panels' ),
		'popup_panels_product_metabox',
		'product',
		'normal'
	);
}

/**
 * Return the attachment ID of a valid image, or 0.
 */
function popup_panels_image_id( $value ) {
	$id = absint( $value );

	return $id && wp_attachment_is_image( $id ) ? $id : 0;
}

/**
 * Print an image picker (hidden ID input, preview and buttons).
 */
function popup_panels_image_picker( $name, $image_id ) {
	$image_id = popup_panels_image_id( $image_id );
	$preview  = $image_id ? wp_get_attachment_image( $image_id, 'medium' ) : '';
	?>
	<div class="popup-panels-media">
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $image_id ? $image_id : '' ); ?>" data-popup-media-input>
		<div class="popup-panels-media__preview" data-popup-media-preview><?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<button type="button" class="button" data-popup-media-select data-title="<?php echo esc_attr__( 'Select image', 'popup-panels' ); ?>" data-button="<?php echo esc_attr__( 'Use image', 'popup-panels' ); ?>"><?php esc_html_e( 'Select image', 'popup-panels' ); ?></button>
		<button type="button" class="button-link" data-popup-media-remove<?php echo $image_id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove image', 'popup-panels' ); ?></button>
	</div>
	<?php
}

/**
 * Print one product popup row.
 *
 * @param string $name_prefix Field name prefix, e.g. popup_panels_product[0].
 * @param array  $row         Saved row values.
 * @param array  $options     Popup target => title.
 */
function popup_panels_product_row( $name_prefix, array $row, array $options ) {
	$target = isset( $row['target'] ) ? $row['target'] : '';
	?>
	<div class="popup-panels-row" data-popup-row>
		<p>
			<label><strong><?php esc_html_e( 'Popup', 'popup-panels' ); ?></strong><br>
			<select name="<?php echo esc_attr( $name_prefix ); ?>[target]">
				<option value=""><?php esc_html_e( 'Select a popup', 'popup-panels' ); ?></option>
				<?php foreach ( $options as $value => $title ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $target, $value ); ?>><?php echo esc_html( $title . ' (' . $value . ')' ); ?></option>
				<?php endforeach; ?>
			</select></label>
		</p>
		<p><strong><?php esc_html_e( 'Image', 'popup-panels' ); ?></strong></p>
		<?php popup_panels_image_picker( $name_prefix . '[image]', isset( $row['image'] ) ? $row['image'] : 0 ); ?>
		<p>
			<label><strong><?php esc_html_e( 'Content', 'popup-panels' ); ?></strong><br>
			<textarea name="<?php echo esc_attr( $name_prefix ); ?>[content]" rows="5" style="width:100%"><?php echo esc_textarea( isset( $row['content'] ) ? $row['content'] : '' ); ?></textarea></label>
		</p>
		<p><button type="button" class="button-link button-link-delete" data-popup-row-remove><?php esc_html_e( 'Remove popup', 'popup-panels' ); ?></button></p>
	</div>
	<?php
}

function popup_panels_product_metabox( $post ) {
	wp_nonce_field( 'popup_panels_product_save', 'popup_panels_product_nonce' );

	$options = [];
	foreach ( get_posts( [ 'post_type' => 'popup_panel', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ] ) as $panel ) {
		$options[ popup_panels_target( $panel->ID ) ] = get_the_title( $panel );
	}

	$rows = get_post_meta( $post->ID, '_popup_panel_product_overrides', true );
	$rows = is_array( $rows ) ? array_values( $rows ) : [];

	echo '<p class="description">' . esc_html__( 'Replace the image and content of a popup on this product only. The popup title and layout stay as set in the popup itself.', 'popup-panels' ) . '</p>';

	if ( ! $options ) {
		echo '<p>' . esc_html__( 'Create a popup panel first.', 'popup-panels' ) . '</p>';
		return;
	}

	echo '<div class="popup-panels-rows" data-popup-rows>';
	foreach ( $rows as $index => $row ) {
		popup_panels_product_row( 'popup_panels_product[' . (int) $index . ']', (array) $row, $options );
	}
	echo '</div>';

	echo '<template data-popup-row-template>';
	popup_panels_product_row( 'popup_panels_product[__INDEX__]', [], $options );
	echo '</template>';

	echo '<p><button type="button" class="button" data-popup-row-add>' . esc_html__( 'Add product popup', 'popup-panels' ) . '</button></p>';
}

function popup_panels_save_product( $post_id ) {
	if ( ! isset( $_POST['popup_panels_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['popup_panels_product_nonce'] ) ), 'popup_panels_product_save' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$rows = [];
	$raw  = isset( $_POST['popup_panels_product'] ) && is_array( $_POST['popup_panels_product'] ) ? wp_unslash( $_POST['popup_panels_product'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$target = isset( $row['target'] ) ? sanitize_title( $row['target'] ) : '';
		$image  = isset( $row['image'] ) ? popup_panels_image_id( $row['image'] ) : 0;
		$text   = isset( $row['content'] ) ? trim( wp_kses_post( $row['content'] ) ) : '';
		if ( '' === $target || ( ! $image && '' === $text ) || isset( $rows[ $target ] ) ) {
			continue;
		}
		$rows[ $target ] = [
			'target'  => $target,
			'image'   => $image,
			'content' => $text,
		];
	}

	if ( $rows ) {
		update_post_meta( $post_id, '_popup_panel_product_overrides', array_values( $rows ) );
	} else {
		delete_post_meta( $post_id, '_popup_panel_product_overrides' );
	}
}

/**
 * Return product-specific popup content keyed by target for the current product page.
 */
function popup_panels_current_product_overrides() {
	if ( ! is_singular( 'product' ) ) {
		return [];
	}

	$rows = get_post_meta( get_queried_object_id(), '_popup_panel_product_overrides', true );
	$map  = [];
	foreach ( is_array( $rows ) ? $rows : [] as $row ) {
		if ( ! empty( $row['target'] ) ) {
			$map[ $row['target'] ] = $row;
		}
	}

	return $map;
}

function popup_panels_admin_assets( $hook ) {
	if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, [ 'popup_panel', 'product' ], true ) ) {
		return;
	}

	wp_enqueue_media();
	wp_enqueue_style( 'popup-panels-admin', POPUP_PANELS_URL . 'assets/popup-panels-admin.css', [], popup_panels_asset_version( 'assets/popup-panels-admin.css' ) );
	wp_enqueue_script( 'popup-panels-admin', POPUP_PANELS_URL . 'assets/popup-panels-admin.js', [], popup_panels_asset_version( 'assets/popup-panels-admin.js' ), true );
}

function popup_panels_field( $post_id, $key, $label, $type = 'text', $placeholder = '' ) {
	$value = get_post_meta( $post_id, $key, true );
	printf( '<p><label><strong>%s</strong><br>', esc_html( $label ) );
	if ( 'textarea' === $type ) {
		printf(
			'<textarea name="%1$s" rows="3" style="width:100%%" placeholder="%3$s">%2$s</textarea>',
			esc_attr( $key ),
			esc_textarea( $value ),
			esc_attr( $placeholder )
		);
	} else {
		printf(
			'<input type="%4$s" name="%1$s" value="%2$s" style="width:100%%" placeholder="%3$s">',
			esc_attr( $key ),
			esc_attr( $value ),
			esc_attr( $placeholder ),
			esc_attr( $type )
		);
	}
	echo '</label></p>';
}

function popup_panels_select_field( $post_id, $key, $label, array $options, $help_text = '' ) {
	$value = get_post_meta( $post_id, $key, true );
	if ( ! in_array( $value, array_keys( $options ), true ) ) {
		$value = array_key_first( $options );
	}

	echo '<p><label><strong>' . esc_html( $label ) . '</strong><br>';
	echo '<select name="' . esc_attr( $key ) . '" style="width:100%">';

	foreach ( $options as $option_value => $option_label ) {
		echo '<option value="' . esc_attr( $option_value ) . '"' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
	}

	echo '</select>';

	if ( $help_text ) {
		echo '<br><span class="description">' . esc_html( $help_text ) . '</span>';
	}

	echo '</label></p>';
}

/**
 * Return the page whose content the popup shows, or 0 for the popup's own content.
 *
 * The choice saved on the popup wins. Until one is saved, the theme may set a default:
 * add_filter( 'popup_panels_source_page', fn( $page_id, $target ) => $page_id, 10, 2 );
 */
function popup_panels_source_page( $post_id ) {
	$saved = get_post_meta( $post_id, '_popup_panel_source_page', true );

	return '' !== $saved ? absint( $saved ) : absint( apply_filters( 'popup_panels_source_page', 0, popup_panels_target( $post_id ) ) );
}

/**
 * Render a published page's content as its own template would, or '' when it cannot be shown.
 */
function popup_panels_page_content( $page_id ) {
	$page = $page_id ? get_post( $page_id ) : null;
	if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password ) {
		return '';
	}

	// Rendering the page runs every block and shortcode, and the popup sits in the footer of every
	// front-end request, so the HTML is kept per page revision and refreshed every few hours.
	$cache_key = 'popup_panels_page_' . $page->ID . '_' . md5( POPUP_PANELS_VERSION . $page->post_modified_gmt );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return (string) $cached;
	}

	$previous        = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $page;
	setup_postdata( $page );
	$html            = apply_filters( 'the_content', $page->post_content );
	$GLOBALS['post'] = $previous;
	if ( $previous ) {
		setup_postdata( $previous );
	}

	set_transient( $cache_key, $html, 6 * HOUR_IN_SECONDS );

	return $html;
}

function popup_panels_metabox( $post ) {
	wp_nonce_field( 'popup_panels_save', 'popup_panels_nonce' );
	popup_panels_field( $post->ID, '_popup_panel_target', __( 'Popup target', 'popup-panels' ), 'text', 'instructions, size-guide, warranty' );
	popup_panels_select_field(
		$post->ID,
		'_popup_panel_layout',
		__( 'Popup layout', 'popup-panels' ),
		[
			'drawer' => __( 'Drawer', 'popup-panels' ),
			'modal'  => __( 'Classic popup', 'popup-panels' ),
		],
		__( 'Drawer slides in from the right. Classic popup appears centered.', 'popup-panels' )
	);
	echo '<p><label><strong>' . esc_html__( 'Content from page', 'popup-panels' ) . '</strong><br>';
	wp_dropdown_pages(
		[
			'name'              => '_popup_panel_source_page',
			'selected'          => popup_panels_source_page( $post->ID ),
			'show_option_none'  => esc_html__( 'Popup content', 'popup-panels' ),
			'option_none_value' => '0',
		]
	);
	echo '</label></p>';
	echo '<p><strong>' . esc_html__( 'Popup image', 'popup-panels' ) . '</strong><br>';
	popup_panels_image_picker( '_popup_panel_image', get_post_meta( $post->ID, '_popup_panel_image', true ) );
	echo '<span class="description">' . esc_html__( 'Shown above the content. With no content, the popup shows only the image.', 'popup-panels' ) . '</span></p>';
	$target = popup_panels_target( $post->ID );
	echo '<p style="padding:10px 12px;background:#f6f7f7;border-left:4px solid #2271b1;">';
	echo '<strong>' . esc_html__( 'Link trigger:', 'popup-panels' ) . '</strong><br>';
	$label  = str_replace( [ '"', '[', ']' ], '', wp_strip_all_tags( get_the_title( $post ) ) );
	echo '<code>' . esc_html( '[popup_panel_link target="' . $target . '" label="' . $label . '"]' ) . '</code><br>';
	echo '<span class="description">' . esc_html__( 'Use this shortcode in a product description, page, or post. Any link to #target or element with data-popup-target also opens this panel.', 'popup-panels' ) . '</span>';
	echo '</p>';
}

function popup_panels_save_post( $post_id ) {
	if ( ! isset( $_POST['popup_panels_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['popup_panels_nonce'] ) ), 'popup_panels_save' ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['_popup_panel_target'] ) ) {
		$target = sanitize_title( wp_unslash( $_POST['_popup_panel_target'] ) );
		if ( '' === $target ) {
			delete_post_meta( $post_id, '_popup_panel_target' );
		} else {
			update_post_meta( $post_id, '_popup_panel_target', $target );
		}
	}

	if ( isset( $_POST['_popup_panel_layout'] ) ) {
		$layout = sanitize_key( wp_unslash( $_POST['_popup_panel_layout'] ) );
		if ( ! in_array( $layout, [ 'drawer', 'modal' ], true ) ) {
			$layout = 'drawer';
		}
		update_post_meta( $post_id, '_popup_panel_layout', $layout );
	}

	if ( isset( $_POST['_popup_panel_source_page'] ) ) {
		update_post_meta( $post_id, '_popup_panel_source_page', absint( $_POST['_popup_panel_source_page'] ) );
	}

	if ( isset( $_POST['_popup_panel_image'] ) ) {
		$image = popup_panels_image_id( wp_unslash( $_POST['_popup_panel_image'] ) );
		if ( $image ) {
			update_post_meta( $post_id, '_popup_panel_image', $image );
		} else {
			delete_post_meta( $post_id, '_popup_panel_image' );
		}
	}
}

function popup_panels_render_custom_popups() {
	$panels = get_posts(
		[
			'post_type'      => 'popup_panel',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => [ 'menu_order' => 'ASC', 'date' => 'ASC' ],
		]
	);

	if ( ! $panels ) {
		return;
	}

	$rendered  = [];
	$overrides = popup_panels_current_product_overrides();

	foreach ( $panels as $panel_post ) {
		$target = popup_panels_target( $panel_post->ID );
		$layout = get_post_meta( $panel_post->ID, '_popup_panel_layout', true );
		$layout = in_array( $layout, [ 'drawer', 'modal' ], true ) ? $layout : 'drawer';

		// Targets must be unique; the first panel (by menu order) wins.
		if ( ! $target || isset( $rendered[ $target ] ) ) {
			continue;
		}
		$rendered[ $target ] = true;
		$title_id            = 'popup-panel-title-' . $panel_post->ID;
		$image_id            = popup_panels_image_id( get_post_meta( $panel_post->ID, '_popup_panel_image', true ) );
		$content             = $panel_post->post_content;

		$page_html = '';

		// A product-specific entry replaces the popup image and content on that product.
		if ( ! isset( $overrides[ $target ] ) ) {
			$page_html = popup_panels_page_content( popup_panels_source_page( $panel_post->ID ) );
		} else {
			$image_id = popup_panels_image_id( $overrides[ $target ]['image'] ?? 0 );
			$content  = (string) ( $overrides[ $target ]['content'] ?? '' );
		}

		$image_only = $image_id && '' === $page_html && '' === trim( wp_strip_all_tags( $content ) );
		// A page with its own main heading replaces the popup title visually.
		$titled_page = false !== strpos( $page_html, '<h1' );
		?>
		<div class="popup-panel popup-panel--<?php echo esc_attr( $layout ); ?><?php echo $image_only ? ' popup-panel--image-only' : ''; ?><?php echo $titled_page ? ' popup-panel--titled-page' : ''; ?>" data-popup-panel="<?php echo esc_attr( $target ); ?>" aria-hidden="true">
			<div class="popup-panel__backdrop" data-popup-close aria-hidden="true"></div>
			<aside class="popup-panel__panel" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $title_id ); ?>" tabindex="-1">
				<button class="popup-panel__close" type="button" data-popup-close aria-label="<?php echo esc_attr__( 'Close', 'popup-panels' ); ?>">&times;</button>
				<h2 class="popup-panel__title" id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( get_the_title( $panel_post ) ); ?></h2>
				<div class="popup-panel__content">
					<?php if ( $image_id ) : ?>
						<div class="popup-panel__image"><?php echo wp_get_attachment_image( $image_id, 'large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
					<?php echo '' !== $page_html ? $page_html : apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</aside>
		</div>
		<?php
	}
}

function popup_panel_link_shortcode( $atts ) {
	$atts = shortcode_atts(
		[
			'target' => '',
			'label'  => __( 'Open information', 'popup-panels' ),
			'class'  => 'popup-panel-link',
		],
		$atts,
		'popup_panel_link'
	);

	$target = sanitize_title( $atts['target'] );

	if ( ! $target ) {
		return '';
	}

	return sprintf(
		'<a href="#%1$s" class="%2$s" data-popup-target="%1$s">%3$s</a>',
		esc_attr( $target ),
		esc_attr( $atts['class'] ),
		esc_html( $atts['label'] )
	);
}

function popup_panels_enqueue_assets() {
	wp_enqueue_style(
		'popup-panels',
		POPUP_PANELS_URL . 'assets/popup-panels.css',
		[],
		popup_panels_asset_version( 'assets/popup-panels.css' )
	);

	wp_enqueue_script(
		'popup-panels',
		POPUP_PANELS_URL . 'assets/popup-panels.js',
		[],
		popup_panels_asset_version( 'assets/popup-panels.js' ),
		true
	);
}
