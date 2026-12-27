<?php
/**
 * Vendor data renderer.
 *
 * @package The_Another_Blocks_For_Dokan
 * @since 1.0.0
 */

namespace The_Another\Plugin\Blocks_For_Dokan\Renderers;

/**
 * Vendor renderer class.
 */
class Vendor_Renderer {

	/**
	 * Vendor data already built in this request, keyed by vendor ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $vendor_data = array();

	/**
	 * Get vendor data for rendering.
	 *
	 * Built once per vendor per request: a product page asks for the same vendor
	 * from several blocks.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return array<string, mixed>|null Vendor data or null if not found.
	 */
	public static function get_vendor_data( int $vendor_id ): ?array {
		if ( isset( self::$vendor_data[ $vendor_id ] ) ) {
			return self::$vendor_data[ $vendor_id ];
		}

		$data = self::build_vendor_data( $vendor_id );
		if ( null !== $data ) {
			self::flush_on_change();
			self::$vendor_data[ $vendor_id ] = $data;
		}

		return $data;
	}

	/**
	 * Forget vendor data built earlier in this request.
	 *
	 * @return void
	 */
	public static function flush_vendor_data(): void {
		self::$vendor_data = array();
	}

	/**
	 * Flush when a vendor's profile or reviews change later in the request.
	 *
	 * WordPress ignores a repeated registration of the same callback.
	 *
	 * @return void
	 */
	private static function flush_on_change(): void {
		foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta', 'clean_user_cache', 'clean_comment_cache' ) as $hook ) {
			add_action( $hook, array( self::class, 'flush_vendor_data' ), 10, 0 );
		}
	}

	/**
	 * Read vendor data from Dokan.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return array<string, mixed>|null Vendor data or null if not found.
	 */
	private static function build_vendor_data( int $vendor_id ): ?array {
		if ( ! $vendor_id || ! dokan_is_user_seller( $vendor_id ) ) {
			return null;
		}

		$vendor = dokan()->vendor->get( $vendor_id );
		if ( ! $vendor ) {
			return null;
		}

		$store_info = $vendor->get_shop_info();

		return array(
			'id'              => $vendor_id,
			'shop_name'       => $vendor->get_shop_name(),
			'shop_url'        => $vendor->get_shop_url(),
			'website'         => self::get_vendor_website( $vendor_id ),
			'description'     => self::get_vendor_description( $vendor_id ),
			'avatar'          => $vendor->get_avatar(),
			'banner'          => $vendor->get_banner(),
			'phone'           => $vendor->get_phone(),
			'email'           => $vendor->show_email() ? $vendor->get_email() : '',
			'address'         => dokan_get_seller_short_address( $vendor_id, false ),
			'rating'          => $vendor->get_rating(),
			'social_profiles' => $vendor->get_social_profiles(),
			'store_info'      => $store_info,
			'is_featured'     => $vendor->is_featured(),
		);
	}

	/**
	 * Get vendor external website URL.
	 *
	 * Reads the `dokan_store_url` user_meta written by integrations such as
	 * aucteeno-nexus when syncing remote seller data. Falls back to the WP
	 * `user_url` column when not set, which is also populated by the same
	 * integration. Returns an empty string when neither is configured.
	 *
	 * @param int $vendor_id Vendor user ID.
	 * @return string External website URL or empty string.
	 */
	public static function get_vendor_website( int $vendor_id ): string {
		if ( $vendor_id <= 0 ) {
			return '';
		}

		$website = (string) get_user_meta( $vendor_id, 'dokan_store_url', true );
		if ( '' === $website ) {
			$user    = get_userdata( $vendor_id );
			$website = $user instanceof \WP_User ? (string) $user->user_url : '';
		}

		return $website;
	}

	/**
	 * Get vendor store description text.
	 *
	 * Reads the `dokan_store_description` user_meta written by integrations
	 * such as aucteeno-nexus. Returns an empty string when not configured.
	 *
	 * @param int $vendor_id Vendor user ID.
	 * @return string Description text (may contain HTML) or empty string.
	 */
	public static function get_vendor_description( int $vendor_id ): string {
		if ( $vendor_id <= 0 ) {
			return '';
		}

		return (string) get_user_meta( $vendor_id, 'dokan_store_description', true );
	}

	/**
	 * Get vendor store URL.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return string Store URL or empty string.
	 */
	public static function get_store_url( int $vendor_id ): string {
		if ( ! $vendor_id || ! dokan_is_user_seller( $vendor_id ) ) {
			return '';
		}

		$vendor = dokan()->vendor->get( $vendor_id );
		if ( ! $vendor ) {
			return '';
		}

		return esc_url( $vendor->get_shop_url() );
	}

	/**
	 * Check if vendor info field is hidden.
	 *
	 * @param string $field Field name (address, phone, email).
	 * @return bool True if hidden, false otherwise.
	 */
	public static function is_vendor_info_hidden( string $field ): bool {
		return dokan_is_vendor_info_hidden( $field );
	}

	/**
	 * Get readable seller rating HTML.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return string Rating HTML.
	 */
	public static function get_seller_rating_html( int $vendor_id ): string {
		if ( ! $vendor_id || ! dokan_is_user_seller( $vendor_id ) ) {
			return '';
		}

		return dokan_get_readable_seller_rating( $vendor_id );
	}

	/**
	 * Check if store is open.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return bool True if store is open.
	 */
	public static function is_store_open( int $vendor_id ): bool {
		if ( ! function_exists( 'dokan_is_store_open' ) ) {
			return true; // Default to open if function doesn't exist.
		}

		return dokan_is_store_open( $vendor_id );
	}

	/**
	 * Compute store open/closed status from context data without a DB query.
	 *
	 * Replicates the logic of dokan_is_store_open() using pre-fetched
	 * store_open_close data from $vendor->to_array().
	 *
	 * @param array<string, mixed> $store_open_close Store open/close data from vendor context.
	 * @param int                  $vendor_id        Vendor ID for filter compatibility.
	 * @return bool True if store is open.
	 */
	public static function is_store_open_from_context( array $store_open_close, int $vendor_id ): bool {
		if ( empty( $store_open_close['enabled'] ) || empty( $store_open_close['time'] ) ) {
			return false;
		}

		$dokan_store_times = $store_open_close['time'];

		$current_time = dokan_current_datetime();
		$today        = strtolower( $current_time->format( 'l' ) );

		// Check if status is closed.
		if ( empty( $dokan_store_times[ $today ] ) || ( isset( $dokan_store_times[ $today ]['status'] ) && 'close' === $dokan_store_times[ $today ]['status'] ) ) {
			return apply_filters( 'dokan_is_store_open', false, $today, $dokan_store_times, $vendor_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dokan core filter for compatibility.
		}

		// Get store opening time.
		$opening_times = ! empty( $dokan_store_times[ $today ]['opening_time'] ) ? $dokan_store_times[ $today ]['opening_time'] : '';
		$opening_time  = ! empty( $opening_times ) && is_array( $opening_times ) ? $opening_times[0] : $opening_times;
		$opening_time  = ! empty( $opening_time ) ? $current_time->modify( $opening_time ) : false;

		// Get closing time.
		$closing_times = ! empty( $dokan_store_times[ $today ]['closing_time'] ) ? $dokan_store_times[ $today ]['closing_time'] : '';
		$closing_time  = ! empty( $closing_times ) && is_array( $closing_times ) ? $closing_times[0] : $closing_times;
		$closing_time  = ! empty( $closing_time ) ? $current_time->modify( $closing_time ) : false;

		if ( empty( $opening_time ) || empty( $closing_time ) ) {
			return apply_filters( 'dokan_is_store_open', false, $today, $dokan_store_times, $vendor_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dokan core filter for compatibility.
		}

		$store_open = $opening_time <= $current_time && $closing_time >= $current_time;

		return apply_filters( 'dokan_is_store_open', $store_open, $today, $dokan_store_times, $vendor_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dokan core filter for compatibility.
	}

	/**
	 * Resolve vendor data from block context, falling back to page context detection.
	 *
	 * Use this in render callbacks to avoid repeating the context-then-detect pattern.
	 *
	 * @param array<string, mixed>|null $context_vendor The vendor from $block->context['dokan/vendor'], or null.
	 * @param array<string, string>     $fields         Map of context keys to Vendor_Renderer data keys to include
	 *                                                  when falling back to get_vendor_data(). Always includes 'id'.
	 *                                                  Example: [ 'store_name' => 'shop_name', 'shop_url' => 'shop_url' ].
	 * @return array<string, mixed>|null Vendor array with at least 'id', or null if no vendor found.
	 */
	public static function resolve_vendor_from_context( ?array $context_vendor, array $fields = array() ): ?array {
		// If context already has valid vendor data, return it directly.
		if ( ! empty( $context_vendor ) && ! empty( $context_vendor['id'] ) ) {
			return $context_vendor;
		}

		// Fall back to detecting vendor from page context.
		$vendor_id = tanbfd_get_vendor_id();

		if ( $vendor_id <= 0 ) {
			return null;
		}

		$vendor_data = self::get_vendor_data( $vendor_id );
		if ( ! $vendor_data ) {
			return null;
		}

		// Build a minimal vendor array with requested fields.
		$vendor = array( 'id' => $vendor_data['id'] );
		foreach ( $fields as $context_key => $data_key ) {
			$vendor[ $context_key ] = $vendor_data[ $data_key ] ?? null;
		}

		return $vendor;
	}
}
