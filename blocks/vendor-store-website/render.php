<?php
/**
 * Store website block render function.
 *
 * @package The_Another_Blocks_For_Dokan
 * @since 1.0.4
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store website block render function.
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @param string               $content    Block content.
 * @param WP_Block             $block      Block instance.
 * @return string Rendered HTML.
 */
function tanbfd_render_vendor_store_website_block( array $attributes, string $content, WP_Block $block ): string {
	$vendor = \The_Another\Plugin\Blocks_For_Dokan\Renderers\Vendor_Renderer::resolve_vendor_from_context(
		$block->context['dokan/vendor'] ?? null,
		array(
			'website'    => 'website',
			'store_name' => 'shop_name',
		)
	);

	if ( empty( $vendor ) || empty( $vendor['id'] ) ) {
		return '';
	}

	$website = isset( $vendor['website'] ) ? (string) $vendor['website'] : '';
	if ( '' === $website ) {
		return '';
	}

	$show_icon       = ! empty( $attributes['showIcon'] );
	$open_in_new_tab = ! empty( $attributes['openInNewTab'] );
	$show_label      = ! empty( $attributes['showLabel'] );
	$label_text      = isset( $attributes['label'] ) ? (string) $attributes['label'] : '';

	$display_url = preg_replace( '#^https?://#', '', $website );
	$display_url = rtrim( $display_url, '/' );

	$wrapper_attributes = get_block_wrapper_attributes(
		array(
			'class' => 'tanbfd--vendor-store-website',
		)
	);

	$link_attrs = '';
	if ( $open_in_new_tab ) {
		$link_attrs = ' target="_blank" rel="noopener noreferrer"';
	}

	/**
	 * Whether the website link reports a GA4 outbound_click. Off by default so
	 * output stays unchanged unless a site plugin opts in.
	 *
	 * @param bool $enabled Whether analytics output is enabled.
	 */
	$analytics_enabled = (bool) apply_filters( 'the_another_blocks_for_dokan_analytics_enabled', false );
	$tracked_form      = $analytics_enabled ? tanbfd_vendor_store_website_form_parts( $website, $vendor ) : null;

	if ( null !== $tracked_form ) {
		tanbfd_vendor_store_website_enqueue_view_script();
	}

	ob_start();
	?>
	<div <?php echo wp_kses_post( $wrapper_attributes ); ?>>
		<dl>
			<?php if ( $show_label && '' !== $label_text ) : ?>
				<dt class="tanbfd--vendor-store-website__label"><?php echo esc_html( $label_text ); ?></dt>
			<?php endif; ?>
			<dd class="tanbfd--vendor-store-website__value">
				<?php if ( $show_icon ) : ?>
					<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
				<?php endif; ?>
				<?php if ( null !== $tracked_form ) : ?>
					<form class="tanbfd--vendor-store-website__form" method="get" action="<?php echo esc_url( $tracked_form['action'] ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static safe attributes constructed above. ?><?php echo $tracked_form['data_attrs']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?>>
						<?php echo $tracked_form['hidden_inputs']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?>
						<button type="submit" class="tanbfd--vendor-store-website__link"><?php echo esc_html( $display_url ); ?></button>
					</form>
				<?php else : ?>
					<a href="<?php echo esc_url( $website ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static safe attributes constructed above. ?>>
						<?php echo esc_html( $display_url ); ?>
					</a>
				<?php endif; ?>
			</dd>
		</dl>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Build the parts of the tracked GET form for a website URL.
 *
 * The action is the URL without its query string; each query pair becomes a
 * hidden input, so the browser rebuilds the same URL on submit.
 *
 * @param string               $website Website URL.
 * @param array<string, mixed> $vendor  Resolved vendor (id, store_name).
 * @return array{action: string, data_attrs: string, hidden_inputs: string}|null Null when the URL has no usable host.
 */
function tanbfd_vendor_store_website_form_parts( string $website, array $vendor ): ?array {
	$parts = wp_parse_url( $website );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return null;
	}

	$query  = isset( $parts['query'] ) ? (string) $parts['query'] : '';
	$action = preg_replace( '/[?#].*$/', '', $website );

	$hidden_inputs = '';
	if ( '' !== $query ) {
		$pairs = array();
		parse_str( $query, $pairs );
		$flat = array();
		tanbfd_vendor_store_website_flatten_query( $pairs, '', $flat );
		foreach ( $flat as $name => $value ) {
			$hidden_inputs .= sprintf(
				'<input type="hidden" name="%s" value="%s">',
				esc_attr( (string) $name ),
				esc_attr( (string) $value )
			);
		}
	}

	$vendor_id = (int) ( $vendor['id'] ?? 0 );
	$data      = array(
		'seller_id'   => '',
		'seller_name' => (string) ( $vendor['store_name'] ?? '' ),
	);

	/**
	 * Filters the tracking data attached to the vendor website link.
	 *
	 * @param array<string, string> $data      Keys: seller_id (empty by default; supply a Nexus hashid, never a WordPress user ID), seller_name. Empty values are not rendered.
	 * @param int                   $vendor_id Dokan vendor (user) ID.
	 */
	$data = (array) apply_filters( 'the_another_blocks_for_dokan_outbound_tracking_data', $data, $vendor_id );

	$data_attrs = ' data-aucteeno-outbound="1" data-link-kind="seller"';
	foreach ( array(
		'seller_id'   => 'data-seller-id',
		'seller_name' => 'data-seller-name',
	) as $key => $attribute ) {
		$value = isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
		if ( '' !== $value ) {
			$data_attrs .= ' ' . $attribute . '="' . esc_attr( $value ) . '"';
		}
	}

	return array(
		'action'        => $action,
		'data_attrs'    => $data_attrs,
		'hidden_inputs' => $hidden_inputs,
	);
}

/**
 * Flatten parsed query arrays into name => value pairs (a[b]=c style names).
 *
 * @param array<string, mixed>  $pairs  Parsed query.
 * @param string                $prefix Name prefix.
 * @param array<string, string> $flat   Output, by reference.
 * @return void
 */
function tanbfd_vendor_store_website_flatten_query( array $pairs, string $prefix, array &$flat ): void {
	foreach ( $pairs as $key => $value ) {
		$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
		if ( is_array( $value ) ) {
			tanbfd_vendor_store_website_flatten_query( $value, $name, $flat );
		} else {
			$flat[ $name ] = (string) $value;
		}
	}
}

/**
 * Register and enqueue the outbound tracking view script (only when a tracked form renders).
 *
 * @return void
 */
function tanbfd_vendor_store_website_enqueue_view_script(): void {
	$handle = 'tanbfd-vendor-store-website-view';
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		$asset_file = THE_ANOTHER_BLOCKS_FOR_DOKAN_PLUGIN_DIR . 'dist/vendor-store-website-view.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array();
		wp_register_script(
			$handle,
			THE_ANOTHER_BLOCKS_FOR_DOKAN_PLUGIN_URL . 'dist/vendor-store-website-view.js',
			$asset['dependencies'] ?? array(),
			$asset['version'] ?? THE_ANOTHER_BLOCKS_FOR_DOKAN_VERSION,
			array( 'in_footer' => true )
		);
	}
	wp_enqueue_script( $handle );
}
