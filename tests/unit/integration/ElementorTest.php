<?php

declare(strict_types=1);

namespace Tests\Unit\integration;

use epiphyt\Embed_Privacy\data\Providers;
use epiphyt\Embed_Privacy\Embed_Privacy;
use epiphyt\Embed_Privacy\integration\Elementor;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Unit\helper\ManagesAssetFiles;

use function Brain\faker;
use function Brain\Monkey\Actions\has as hasAction;
use function Brain\Monkey\Filters\has as hasFilter;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Tests for the Elementor integration.
 *
 * Only the branches reachable without the Elementor plugin classes
 * (Elementor\Plugin) are covered here: hook registration, asset
 * registration, and the "not built with Elementor" guard paths.
 */
#[CoversClass(Elementor::class)]
final class ElementorTest extends MockeryTestCase
{
    use ManagesAssetFiles;

    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        stubTranslationFunctions();
    }

    /**
     * Expect the video title to be localized for the registered script.
     */
    private function expectLocalizedVideoTitle(): void
    {
        expect('wp_localize_script')->once()->with(
            'embed-privacy-elementor-video',
            'embedPrivacyElementor',
            ['videoTitle' => 'YouTube video']
        );
    }

    /**
     * Minified asset files guarded by register_assets().
     *
     * @return string[] Absolute asset paths
     */
    private function minAssets(): array
    {
        return [
            \EPI_EMBED_PRIVACY_BASE . 'assets/js/elementor-video.min.js',
            \EPI_EMBED_PRIVACY_BASE . 'assets/style/elementor.min.css',
        ];
    }

    public function testInitRegistersHooks(): void
    {
        Elementor::init();

        $this->assertNotFalse(
            hasAction('embed_privacy_print_assets', [Elementor::class, 'enqueue_assets'])
        );
        $this->assertNotFalse(
            hasAction('embed_privacy_register_assets', [Elementor::class, 'register_assets'])
        );
        $this->assertNotFalse(
            hasFilter('embed_privacy_overlay_replaced_content', [Elementor::class, 'replace_youtube'])
        );
    }

    public function testIsUsedReturnsFalseWhenPluginInactive(): void
    {
        // System::is_plugin_active() short-circuits the check
        stubs(['is_plugin_active' => false, 'get_queried_object_id' => 0]);

        $this->assertFalse(Elementor::is_used());
    }

    public function testEnqueueAssetsDoesNothingWhenNotUsed(): void
    {
        stubs(['is_plugin_active' => false, 'get_queried_object_id' => 0]);
        expect('wp_enqueue_script')->never();
        expect('wp_enqueue_style')->never();

        Elementor::enqueue_assets();
    }

    public function testRegisterAssetsUsesVersionConstantWhenNotDebug(): void
    {
        // assets exist on disk, so they are registered with the version constant
        $this->makeAssetsAvailable($this->minAssets());

        expect('wp_register_script')->once()->with(
            'embed-privacy-elementor-video',
            \EPI_EMBED_PRIVACY_URL . 'assets/js/elementor-video.min.js',
            [],
            \EMBED_PRIVACY_VERSION,
            ['strategy' => 'defer']
        );
        expect('wp_register_style')->once()->with(
            'embed-privacy-elementor',
            \EPI_EMBED_PRIVACY_URL . 'assets/style/elementor.min.css',
            [],
            \EMBED_PRIVACY_VERSION
        );
        $this->expectLocalizedVideoTitle();

        Elementor::register_assets(false, '.min');
    }

    public function testRegisterAssetsSkipsMissingAssets(): void
    {
        // assets are not available on disk, so nothing is registered (and no filemtime warning)
        $this->makeAssetsUnavailable($this->minAssets());

        expect('wp_register_script')->never();
        expect('wp_register_style')->never();
        expect('wp_localize_script')->never();

        Elementor::register_assets(false, '.min');
    }

    public function testRegisterAssetsUsesFilemtimeWhenDebug(): void
    {
        // build the non-minified files so file_exists() passes and filemtime() does not warn
        $this->makeAssetsAvailable([
            \EPI_EMBED_PRIVACY_BASE . 'assets/js/elementor-video.js',
            \EPI_EMBED_PRIVACY_BASE . 'assets/style/elementor.css',
        ]);
        $expectedJs = \filemtime(\EPI_EMBED_PRIVACY_BASE . 'assets/js/elementor-video.js');
        $expectedCss = \filemtime(\EPI_EMBED_PRIVACY_BASE . 'assets/style/elementor.css');
        expect('wp_register_script')->once()->with(
            'embed-privacy-elementor-video',
            \EPI_EMBED_PRIVACY_URL . 'assets/js/elementor-video.js',
            [],
            $expectedJs,
            ['strategy' => 'defer']
        );
        expect('wp_register_style')->once()->with(
            'embed-privacy-elementor',
            \EPI_EMBED_PRIVACY_URL . 'assets/style/elementor.css',
            [],
            $expectedCss
        );
        $this->expectLocalizedVideoTitle();

        Elementor::register_assets(true, '');
    }

    public function testReplaceYoutubeReturnsContentUnchangedWhenNotUsed(): void
    {
        // is_used() is false, so the content passes straight through
        stubs(['is_plugin_active' => false, 'get_queried_object_id' => 0]);

        $content = '<div>https://www.youtube.com/watch?v=abc</div>';

        $this->assertSame($content, Elementor::replace_youtube($content));
    }

    /**
     * Stub everything needed to render a YouTube overlay template.
     */
    private function stubYouTubeOverlay(): void
    {
        Embed_Privacy::$instance = null;
        Providers::$instance = null;

        stubEscapeFunctions();
        stubs([
            '_doing_it_wrong' => null,
            'get_current_blog_id' => 1,
            'get_locale' => 'en_US',
            'get_option' => false,
            'get_post' => null,
            'get_post_thumbnail_id' => 0,
            'get_the_ID' => 0,
            'get_transient' => false,
            'home_url' => 'https://www.example.com',
            'is_admin' => false,
            'sanitize_title' => static function ($title) {
                return \strtolower(\trim(\preg_replace('/[^a-z0-9]+/i', '-', (string) $title), '-'));
            },
            'set_transient' => true,
            'update_meta_cache' => null,
            'wp_generate_uuid4' => '00000000-0000-0000-0000-000000000000',
            'wp_json_encode' => static function ($data) {
                return \json_encode($data);
            },
            'wp_kses' => static function ($string) {
                return $string;
            },
            'wp_kses_post' => static function ($string) {
                return $string;
            },
            'wp_parse_args' => static function ($value, $default) {
                return \array_merge($default, (array) $value);
            },
            'wp_parse_url' => static function ($url, $component = -1) {
                return \parse_url((string) $url, $component);
            },
            'get_post_meta' => static function ($id, $key) {
                switch ($key) {
                    case 'is_system':
                        return 'yes';
                    case 'regex_default':
                        return '/(https?:)?\/\/(www\.)?(youtube\.com|youtu\.be)/';
                    case 'content_item_name':
                        return 'video';
                }

                return '';
            },
        ]);

        $provider = faker()->wp()->post([
            'ID' => 1,
            'post_content' => 'Watch our video.',
            'post_name' => 'youtube',
            'post_status' => 'publish',
            'post_title' => 'YouTube',
            'post_type' => 'epi_embed',
        ]);
        expect('get_posts')->andReturn([$provider]);
    }

    public function testYoutubeOverlayReplacesOnlyTheVideoElement(): void
    {
        $this->stubYouTubeOverlay();
        $before = '<div class="elementor-section"><p><img src="https://a.invalid/x&quot;onerror=alert(1)//" alt="pic"> %3Cb%3E</p>';
        $video = '<div class="elementor-widget-video" data-settings="{&quot;youtube_url&quot;:&quot;https:\/\/www.youtube.com\/watch?v=dQw4w9WgXcQ&quot;}">'
            . '<div class="elementor-wrapper"><div class="elementor-video"></div></div>'
            . '</div>';
        $after = '<p>after</p></div>';

        $method = new \ReflectionMethod(Elementor::class, 'get_youtube_overlay');
        $output = $method->invoke(null, $before . $video . $after);

        $this->assertStringStartsWith($before, $output);
        $this->assertStringEndsWith($after, $output);
        $this->assertSame(1, \substr_count($output, 'embed-privacy-container'));
        $this->assertStringNotContainsString('<div class="elementor-wrapper">', $output);
    }

    public function testYoutubeOverlayLeavesContentWithoutVideoUntouched(): void
    {
        $this->stubYouTubeOverlay();
        $content = '<div class="elementor-section"><div data-settings="{&quot;other&quot;:1}">e-youtube</div></div>';

        $method = new \ReflectionMethod(Elementor::class, 'get_youtube_overlay');

        $this->assertSame($content, $method->invoke(null, $content));
    }

    protected function tearDown(): void
    {
        $this->restoreAssetFiles();

        tearDown();
        parent::tearDown();
    }
}
