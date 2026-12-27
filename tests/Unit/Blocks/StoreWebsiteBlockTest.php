<?php
/**
 * Store website block unit tests.
 *
 * @package The_Another_Blocks_For_Dokan
 */

namespace The_Another\Plugin\Blocks_For_Dokan\Blocks\Tests\Unit\Blocks;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;

/**
 * Store website block test class.
 */
class StoreWebsiteBlockTest extends TestCase {

	/**
	 * Set up test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		\The_Another\Plugin\Blocks_For_Dokan\Renderers\Vendor_Renderer::flush_vendor_data();
		Functions\when( 'get_block_wrapper_attributes' )->justReturn( 'class="tanbfd--vendor-store-website"' );
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
		if ( ! defined( 'THE_ANOTHER_BLOCKS_FOR_DOKAN_PLUGIN_URL' ) ) {
			define( 'THE_ANOTHER_BLOCKS_FOR_DOKAN_PLUGIN_URL', 'http://example.org/wp-content/plugins/the-another-blocks-for-dokan/' );
		}
		if ( ! defined( 'THE_ANOTHER_BLOCKS_FOR_DOKAN_VERSION' ) ) {
			define( 'THE_ANOTHER_BLOCKS_FOR_DOKAN_VERSION', '1.1.3' );
		}
		Functions\when( 'wp_script_is' )->justReturn( false );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'esc_attr' )->alias( fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
		Functions\when( 'esc_html' )->alias( fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
		require_once THE_ANOTHER_BLOCKS_FOR_DOKAN_PLUGIN_DIR . 'blocks/vendor-store-website/render.php';
	}

	/**
	 * Tear down test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	/**
	 * Turn analytics on; optionally replace the tracking data.
	 *
	 * @param array<string, string>|null $override Data the tracking filter returns, or null to keep the default.
	 * @return void
	 */
	private function stub_filters( ?array $override ): void {
		Functions\when( 'apply_filters' )->alias(
			function ( string $hook, $value ) use ( $override ) {
				if ( 'the_another_blocks_for_dokan_analytics_enabled' === $hook ) {
					return true;
				}
				return null === $override ? $value : $override;
			}
		);
	}

	/**
	 * Render the block for a vendor with the given website.
	 *
	 * @param string $website Website URL.
	 * @return string HTML.
	 */
	private function render( string $website ): string {
		$block          = Mockery::mock( 'WP_Block' );
		$block->context = array(
			'dokan/vendor' => array(
				'id'         => 7,
				'website'    => $website,
				'store_name' => 'Acme "Auctions"',
			),
		);
		return tanbfd_render_vendor_store_website_block(
			array(
				'showIcon'     => false,
				'openInNewTab' => true,
				'showLabel'    => false,
			),
			'',
			$block
		);
	}

	/**
	 * Filter off: plain link, no form.
	 *
	 * @return void
	 */
	public function test_filter_off_renders_plain_link(): void {
		Functions\expect( 'wp_enqueue_script' )->never();
		$output = $this->render( 'https://acme.example.com/?a=1' );

		$this->assertStringContainsString( '<a href="https://acme.example.com/?a=1" target="_blank" rel="noopener noreferrer">', $output );
		$this->assertStringNotContainsString( '<form', $output );
		$this->assertStringNotContainsString( 'data-aucteeno-outbound', $output );
	}

	/**
	 * Filter on: GET form with data attributes, escaped values.
	 *
	 * @return void
	 */
	public function test_filter_on_renders_tracked_form(): void {
		$this->stub_filters( null );
		Functions\expect( 'wp_enqueue_script' )->once()->with( 'tanbfd-vendor-store-website-view' );

		$output = $this->render( 'https://acme.example.com/shop?ref=gag&tag[]=x&q=a"b' );

		$this->assertStringContainsString( '<form class="tanbfd--vendor-store-website__form" method="get" action="https://acme.example.com/shop" target="_blank" rel="noopener noreferrer"', $output );
		$this->assertStringContainsString( ' data-aucteeno-outbound="1" data-link-kind="seller" data-seller-name="Acme &quot;Auctions&quot;"', $output );
		$this->assertStringContainsString( '<input type="hidden" name="ref" value="gag">', $output );
		$this->assertStringContainsString( '<input type="hidden" name="tag[0]" value="x">', $output );
		$this->assertStringContainsString( '<input type="hidden" name="q" value="a&quot;b">', $output );
		$this->assertStringNotContainsString( '<a href', $output );
	}

	/**
	 * Empty tracking values are not rendered.
	 *
	 * @return void
	 */
	public function test_empty_tracking_values_are_not_rendered(): void {
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		$this->stub_filters(
            array(
				'seller_id'   => '',
				'seller_name' => '',
            )
        );

		$output = $this->render( 'https://acme.example.com/' );

		$this->assertStringContainsString( 'data-aucteeno-outbound="1"', $output );
		$this->assertStringNotContainsString( 'data-seller-id', $output );
		$this->assertStringNotContainsString( 'data-seller-name', $output );
	}

	/**
	 * The tracked form follows the openInNewTab setting.
	 *
	 * @return void
	 */
	public function test_tracked_form_honours_open_in_new_tab_off(): void {
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		$this->stub_filters( null );
		$block          = Mockery::mock( 'WP_Block' );
		$block->context = array(
			'dokan/vendor' => array(
				'id'      => 7,
				'website' => 'https://acme.example.com/',
			),
		);

		$output = tanbfd_render_vendor_store_website_block( array( 'openInNewTab' => false ), '', $block );

		$this->assertStringContainsString( '<form', $output );
		$this->assertStringNotContainsString( 'target="_blank"', $output );
	}
}
