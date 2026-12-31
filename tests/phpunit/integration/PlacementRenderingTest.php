<?php
/**
 * Placement rendering: shortcode, block, template tags, automatic locations, caching compatibility.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tests\Integration;

use YourWordpressAd\Placements\Locations;
use YourWordpressAd\Targeting\Context;
use YourWordpressAd\Tests\TestCase;
use YourWordpressAd\Tracking\Token;

/**
 * @covers \YourWordpressAd\Placements\SlotRenderer
 * @covers \YourWordpressAd\Placements\Shortcode
 * @covers \YourWordpressAd\Placements\Locations
 * @covers \YourWordpressAd\Ads\AdRenderer
 * @covers \YourWordpressAd\Delivery\DeliveryService
 */
class PlacementRenderingTest extends TestCase {

	public function test_client_mode_outputs_cache_safe_placeholder(): void {
		$ad   = $this->ad();
		$p    = $this->placement( array( $ad['id'] ), array( 'slug' => 'sidebar-banner' ) );
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );

		$html = do_shortcode( '[yourwordpressad placement="sidebar-banner"]' );
		$this->assertStringContainsString( 'class="ywa-slot', $html );
		$this->assertStringContainsString( 'data-ywa-placement="' . $p['id'] . '"', $html );
		$this->assertStringContainsString( '&quot;post_id&quot;:' . $post, $html );
		$this->assertStringNotContainsString( 'data-ywa-token', $html, 'Cached HTML must not contain per-visitor tokens.' );
		$this->assertTrue( wp_script_is( 'ywa-front', 'enqueued' ) );

		$this->assertSame( $html, ywa_get_placement( 'sidebar-banner' ), 'Template tag and shortcode produce identical markup.' );
		$this->assertSame( $html, ywa_get_placement( $p['id'] ), 'Placements resolve by ID or slug.' );
	}

	public function test_unknown_or_inactive_placements_render_nothing(): void {
		$this->assertSame( '', do_shortcode( '[yourwordpressad placement="does-not-exist"]' ) );
		$p = $this->placement( array(), array( 'status' => 'inactive' ) );
		$this->assertSame( '', ywa_get_placement( $p['id'] ) );
	}

	public function test_server_mode_renders_ads_with_signed_tokens(): void {
		$this->settings( array( 'delivery_mode' => 'server' ) );
		$ad = $this->ad(
			array(
				'title'    => 'Server <b>ad</b>',
				'alt_text' => 'Alt "quoted"',
			)
		);
		$p  = $this->placement( array( $ad['id'] ) );
		$p2 = $this->placement( array( $ad['id'] ) );
		$this->go_to( home_url( '/' ) );

		$html = ywa_get_placement( $p['id'] );
		$this->assertStringContainsString( 'data-ywa-mode="server"', $html );
		$this->assertStringContainsString( 'data-ywa-ad="' . $ad['id'] . '"', $html );
		$this->assertStringContainsString( 'alt="Alt &quot;quoted&quot;"', $html );
		$this->assertStringContainsString( 'rel="sponsored noopener noreferrer"', $html );
		$this->assertMatchesRegularExpression( '/data-ywa-token="([^"]+)"/', $html );
		preg_match( '/data-ywa-token="([^"]+)"/', $html, $m );
		$token = Token::verify( $m[1] );
		$this->assertSame( $ad['id'], $token['ad_id'] );
		$this->assertSame( $p['id'], $token['placement_id'] );
		$this->assertStringContainsString( 'ywa/v1/click/', $html, 'Links go through the click tracker.' );

		// The same ad is not repeated in a second slot on the same page.
		$this->assertSame( '', ywa_get_placement( $p2['id'] ) );
	}

	public function test_text_html_and_responsive_markup(): void {
		$renderer = ywa()->renderer;
		$text     = $renderer->render(
			array(
				'id'              => 1,
				'type'            => 'text',
				'title'           => 'T',
				'headline'        => 'Buy <now>',
				'body'            => 'Body',
				'cta_text'        => 'Go',
				'display_url'     => '',
				'destination_url' => 'https://shop.example/x',
				'open_new_tab'    => false,
				'width'           => 0,
			),
			null
		);
		$this->assertStringContainsString( 'Buy &lt;now&gt;', $text );
		$this->assertStringContainsString( 'shop.example', $text );
		$this->assertStringNotContainsString( 'target="_blank"', $text );

		$html = $renderer->render(
			array(
				'id'              => 2,
				'type'            => 'html',
				'html'            => '<a href="{{click_url}}">x</a>',
				'destination_url' => 'https://example.com/',
				'open_new_tab'    => true,
				'width'           => 0,
			),
			'abc.0123456789abcdef012345'
		);
		$this->assertStringContainsString( 'ywa/v1/click/abc.0123456789abcdef012345', $html );

		$resp = $renderer->render(
			array(
				'id'               => 3,
				'type'             => 'responsive',
				'title'            => 'R',
				'alt_text'         => '',
				'image_url'        => 'https://example.com/d.png',
				'image_tablet_url' => 'https://example.com/t.png',
				'image_mobile_url' => 'https://example.com/m.png',
				'destination_url'  => 'https://example.com/',
				'open_new_tab'     => true,
				'width'            => 0,
			),
			null
		);
		$this->assertStringContainsString( '<picture>', $resp );
		$this->assertStringContainsString( 'max-width: 767px', $resp );
		$this->assertStringContainsString( 'max-width: 1023px', $resp );
	}

	public function test_between_content_insertion(): void {
		$content = '<p>1</p><p>2</p><p>3</p>';
		$this->assertSame( '<p>1</p><p>2</p>AD<p>3</p>', Locations::insert_after_paragraph( $content, 'AD', 2 ) );
		$this->assertSame( $content, Locations::insert_after_paragraph( $content, 'AD', 5 ), 'Short posts get no ad.' );
		$this->assertSame( $content, Locations::insert_after_paragraph( $content, '', 1 ) );
	}

	public function test_automatic_content_locations_on_single_posts(): void {
		$ad = $this->ad();
		$this->placement( array( $ad['id'] ), array( 'location' => 'before_content', 'name' => 'Before' ) );
		$this->placement( array( $ad['id'] ), array( 'location' => 'after_content', 'name' => 'After' ) );
		$this->placement(
			array( $ad['id'] ),
			array(
				'location'  => 'between_content',
				'paragraph' => 1,
				'name'      => 'Between',
			)
		);
		$post = self::factory()->post->create( array( 'post_content' => "<p>First</p>\n<p>Second</p>" ) );
		$this->go_to( get_permalink( $post ) );

		global $wp_query;
		$wp_query->the_post();
		$wp_query->in_the_loop = true;
		$html = apply_filters( 'the_content', get_post_field( 'post_content', $post ) );
		$wp_query->in_the_loop = false;

		$this->assertSame( 3, substr_count( $html, 'class="ywa-slot' ) );
		$this->assertStringStartsWith( '<div class="ywa-slot ywa-slot--before_content', $html );
		$this->assertMatchesRegularExpression( '#First</p>\s*<div class="ywa-slot ywa-slot--between_content#', $html );
		$this->assertStringEndsWith( '></div>', trim( $html ) );
	}

	public function test_content_locations_skip_archives_and_feeds(): void {
		$ad = $this->ad();
		$this->placement( array( $ad['id'] ), array( 'location' => 'after_content' ) );
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertStringNotContainsString( 'ywa-slot', apply_filters( 'the_content', '<p>x</p>' ) );
	}

	public function test_block_and_single_ad_shortcode(): void {
		$ad    = $this->ad();
		$p     = $this->placement( array( $ad['id'] ) );
		$block = ywa()->slots();
		$this->assertStringContainsString( 'data-ywa-ad="' . $ad['id'] . '"', do_shortcode( '[yourwordpressad ad="' . $ad['id'] . '" align="left"]' ) );
		$this->assertStringContainsString( 'ywa-align-left', do_shortcode( '[yourwordpressad ad="' . $ad['id'] . '" align="left"]' ) );
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'yourwordpressad/placement' ) );
		$html = render_block(
			array(
				'blockName'    => 'yourwordpressad/placement',
				'attrs'        => array( 'placementId' => $p['id'] ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
		$this->assertStringContainsString( 'data-ywa-placement="' . $p['id'] . '"', $html );
		$this->assertInstanceOf( \YourWordpressAd\Placements\SlotRenderer::class, $block );
	}

	/**
	 * A cached page is identical for every visitor, but the serve endpoint picks
	 * per-visitor ads (device, logged-in state, frequency caps).
	 */
	public function test_cached_page_still_gets_visitor_specific_ads(): void {
		$desktop = $this->ad( array( 'targeting' => array( 'devices' => array( 'desktop' ) ) ) );
		$mobile  = $this->ad( array( 'targeting' => array( 'devices' => array( 'mobile' ) ) ) );
		$p       = $this->placement( array( $desktop['id'], $mobile['id'] ) );
		$post    = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		$cached = ywa_get_placement( $p['id'] );
		preg_match( '/data-ywa-ctx="([^"]+)"/', $cached, $m );
		$ctx = json_decode( html_entity_decode( $m[1] ), true );

		$slots  = array(
			array(
				'key'       => 's0',
				'placement' => $p['id'],
				'ctx'       => $ctx,
			),
		);
		$result = ywa()->delivery->fill_many( $slots, new Context( array(), 'mobile' ) );
		$this->assertSame( array( $mobile['id'] ), $result['s0']['ads'] );
		$result = ywa()->delivery->fill_many( $slots, new Context( array(), 'desktop' ) );
		$this->assertSame( array( $desktop['id'] ), $result['s0']['ads'] );
		$this->assertSame( 0, $this->event_count(), 'Serving alone never records impressions.' );
	}
}
