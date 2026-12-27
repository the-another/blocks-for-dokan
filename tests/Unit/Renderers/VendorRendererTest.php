<?php
/**
 * Vendor Renderer tests.
 *
 * @package The_Another_Blocks_For_Dokan
 * @since 1.0.3
 */

namespace The_Another\Plugin\Blocks_For_Dokan\Tests\Unit\Renderers;

use The_Another\Plugin\Blocks_For_Dokan\Renderers\Vendor_Renderer;
use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;

/**
 * Tests for the Vendor_Renderer class.
 */
class VendorRendererTest extends TestCase {

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Vendor_Renderer::flush_vendor_data();

		// Stub functions that Context_Detector uses.
		Functions\when( 'get_query_var' )->justReturn( '' );
		Functions\when( 'get_user_by' )->justReturn( false );
		Functions\when( 'get_post_type' )->justReturn( '' );
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);

		// Mock dokan() to return an object with a get_store_info method that exists
		// but returns nothing useful (so Context_Detector won't find a vendor).
		$vendor_manager = Mockery::mock();
		$vendor_manager->shouldReceive( 'get' )->andReturn( null );
		$dokan         = Mockery::mock();
		$dokan->vendor = $vendor_manager;
		Functions\when( 'dokan' )->justReturn( $dokan );
	}

	/**
	 * Tear down test fixtures.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	/**
	 * Stub a seller whose shop is loaded through dokan()->vendor->get().
	 *
	 * @param int $expected_loads How often the vendor may be loaded.
	 */
	private function stub_seller( int $expected_loads ): void {
		$vendor = Mockery::mock();
		$vendor->shouldReceive( 'get_shop_info' )->andReturn( array() );
		$vendor->shouldReceive( 'get_shop_name' )->andReturn( 'Test Store' );
		$vendor->shouldReceive( 'show_email' )->andReturn( false );
		foreach ( array( 'get_shop_url', 'get_avatar', 'get_banner', 'get_phone', 'get_email', 'get_rating', 'get_social_profiles', 'is_featured' ) as $method ) {
			$vendor->shouldReceive( $method )->andReturn( '' );
		}
		$manager = Mockery::mock();
		$manager->shouldReceive( 'get' )->times( $expected_loads )->andReturn( $vendor );
		$dokan         = Mockery::mock();
		$dokan->vendor = $manager;
		Functions\when( 'dokan' )->justReturn( $dokan );
		Functions\when( 'dokan_is_user_seller' )->justReturn( true );
		Functions\when( 'dokan_get_seller_short_address' )->justReturn( '' );
		Functions\when( 'dokan_get_store_info' )->justReturn( array() );
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_userdata' )->justReturn( false );
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	/**
	 * A second call for the same vendor reuses the first result.
	 */
	public function test_get_vendor_data_loads_a_vendor_once(): void {
		$this->stub_seller( 1 );

		$first  = Vendor_Renderer::get_vendor_data( 7 );
		$second = Vendor_Renderer::get_vendor_data( 7 );

		$this->assertSame( 'Test Store', $first['shop_name'] );
		$this->assertSame( $first, $second );
	}

	/**
	 * Different vendors are remembered separately.
	 */
	public function test_get_vendor_data_keeps_vendors_apart(): void {
		$this->stub_seller( 2 );

		$this->assertSame( 7, Vendor_Renderer::get_vendor_data( 7 )['id'] );
		$this->assertSame( 8, Vendor_Renderer::get_vendor_data( 8 )['id'] );
		$this->assertSame( 7, Vendor_Renderer::get_vendor_data( 7 )['id'] );
	}

	/**
	 * A user change later in the same request is picked up.
	 */
	public function test_get_vendor_data_reloads_after_a_user_change(): void {
		$this->stub_seller( 2 );
		$hooked = array();
		Functions\when( 'add_action' )->alias(
			function ( $hook, $callback ) use ( &$hooked ) {
				$hooked[ $hook ] = $callback;
			}
		);

		Vendor_Renderer::get_vendor_data( 7 );
		foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta', 'clean_user_cache', 'clean_comment_cache' ) as $hook ) {
			$this->assertArrayHasKey( $hook, $hooked );
		}
		call_user_func( $hooked['updated_user_meta'] );
		Vendor_Renderer::get_vendor_data( 7 );
	}

	/**
	 * Test resolve_vendor_from_context returns context vendor when valid.
	 */
	public function test_resolve_vendor_from_context_returns_context_vendor(): void {
		$vendor = array(
			'id'         => 42,
			'store_name' => 'Test Store',
			'shop_url'   => 'https://example.com/store/test',
		);

		$result = Vendor_Renderer::resolve_vendor_from_context( $vendor );

		$this->assertSame( 42, $result['id'] );
		$this->assertSame( 'Test Store', $result['store_name'] );
		$this->assertSame( 'https://example.com/store/test', $result['shop_url'] );
	}

	/**
	 * Test resolve_vendor_from_context returns null when context is null and no page context.
	 */
	public function test_resolve_vendor_from_context_returns_null_when_empty(): void {
		$result = Vendor_Renderer::resolve_vendor_from_context( null );

		$this->assertNull( $result );
	}

	/**
	 * Test resolve_vendor_from_context returns null when context has empty id.
	 */
	public function test_resolve_vendor_from_context_returns_null_for_empty_id(): void {
		$vendor = array(
			'id' => 0,
		);

		$result = Vendor_Renderer::resolve_vendor_from_context( $vendor );

		$this->assertNull( $result );
	}

	/**
	 * Test resolve_vendor_from_context ignores fields param when context vendor is valid.
	 */
	public function test_resolve_vendor_from_context_ignores_fields_when_context_valid(): void {
		$vendor = array(
			'id'    => 42,
			'phone' => '555-1234',
		);

		$result = Vendor_Renderer::resolve_vendor_from_context(
			$vendor,
			array( 'phone' => 'phone' )
		);

		// Should return context vendor as-is, not rebuild from fields.
		$this->assertSame( 42, $result['id'] );
		$this->assertSame( '555-1234', $result['phone'] );
	}
}
