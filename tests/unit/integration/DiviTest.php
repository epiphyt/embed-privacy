<?php

declare(strict_types=1);

namespace Tests\Unit\integration;

use epiphyt\Embed_Privacy\integration\Divi;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function Brain\Monkey\Actions\has as hasAction;
use function Brain\Monkey\Filters\has as hasFilter;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Tests for the Divi integration.
 *
 * Covers hook registration, the wp_kses allow-list transform, asset
 * (de-)registration around dynamic content, and the guard branches of
 * replace_google_maps(). The full Google Maps replacement path depends on
 * Divi's ET_Builder_Module_Map class and is not exercised.
 */
#[CoversClass(Divi::class)]
final class DiviTest extends MockeryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
    }

    /**
     * Stub wp_get_theme() so Theme::is() sees the given theme name.
     */
    private function stubTheme(string $name): void
    {
        $theme = Mockery::mock();
        $theme->shouldReceive('get')->with('Name')->andReturn($name);
        $theme->shouldReceive('get')->with('Template')->andReturn($name);
        when('wp_get_theme')->justReturn($theme);
    }

    public function testInitRegistersHooks(): void
    {
        (new Divi())->init();

        $this->assertNotFalse(
            hasAction('embed_privacy_register_assets', [Divi::class, 'register_assets'])
        );
        $this->assertNotFalse(
            hasFilter('embed_privacy_print_assets', [Divi::class, 'enqueue_assets'])
        );
        $this->assertNotFalse(
            hasFilter('et_builder_resolve_dynamic_content', [Divi::class, 'add_dynamic_content_filter'])
        );
        $this->assertNotFalse(
            hasFilter('et_builder_resolve_dynamic_content', [Divi::class, 'remove_dynamic_content_filter'])
        );
        $this->assertNotFalse(
            hasFilter('et_module_process_display_conditions', [Divi::class, 'replace_google_maps'])
        );
    }

    /**
     * Stub the functions used to protect overlay markup.
     */
    private function stubProtectionFunctions(): void
    {
        when('wp_kses_normalize_entities')->returnArg();
        when('wp_generate_uuid4')->alias(static fn (): string => \uniqid('', true));
    }

    public function testAddDynamicContentFilterRegistersProtectionFiltersAndReturnsContent(): void
    {
        $result = Divi::add_dynamic_content_filter('the content');

        $this->assertSame('the content', $result);
        $this->assertNotFalse(
            hasFilter('embed_privacy_template_markup', [Divi::class, 'register_overlay_markup'])
        );
        $this->assertNotFalse(
            hasFilter('pre_kses', [Divi::class, 'protect_overlay_markup'])
        );
        $this->assertNotFalse(
            hasFilter('embed_privacy_overlay_embed_html', [Divi::class, 'sanitize_embed_html'])
        );
        $this->assertFalse(
            hasFilter('wp_kses_allowed_html', [Divi::class, 'allow_script_in_post'])
        );

        Divi::remove_dynamic_content_filter('');

        $this->assertFalse(
            hasFilter('embed_privacy_overlay_embed_html', [Divi::class, 'sanitize_embed_html'])
        );
    }

    public function testRemoveDynamicContentFilterReturnsContent(): void
    {
        // remove_filter is intercepted by Brain Monkey; only the return matters here
        $this->assertSame('the content', Divi::remove_dynamic_content_filter('the content'));
    }

    public function testGeneratedOverlayMarkupIsProtectedAndRestored(): void
    {
        $this->stubProtectionFunctions();
        $overlay = '<div class="embed-privacy-container"><input type="checkbox"><script>var _oembed_1 = \'\';</script></div>';

        Divi::add_dynamic_content_filter('');
        $this->assertSame($overlay, Divi::register_overlay_markup($overlay, null, []));

        $protected = Divi::protect_overlay_markup('<p>before</p>' . $overlay . '<p>after</p>');

        // nothing of the overlay is left for wp_kses() to remove
        $this->assertStringNotContainsString('<script>', $protected);
        $this->assertStringNotContainsString('<input', $protected);
        $this->assertMatchesRegularExpression('/^<p>before<\/p>embed-privacy-placeholder-[a-f0-9]{32}<p>after<\/p>$/', $protected);

        $this->assertSame('<p>before</p>' . $overlay . '<p>after</p>', Divi::remove_dynamic_content_filter($protected));
    }

    public function testForeignMarkupIsNotProtected(): void
    {
        $this->stubProtectionFunctions();
        $overlay = '<div class="embed-privacy-container"><script>var _oembed_1 = \'\';</script></div>';
        $foreign = '<div class="embed-privacy-container"><script>alert(1)</script></div>';

        Divi::add_dynamic_content_filter('');
        Divi::register_overlay_markup($overlay, null, []);

        // markup not generated by Embed Privacy stays subject to wp_kses()
        $this->assertSame($foreign, Divi::protect_overlay_markup($foreign));
        $this->assertSame($foreign, Divi::remove_dynamic_content_filter($foreign));
    }

    public function testOverlayMarkupWithStrippedNewlinesIsProtected(): void
    {
        $this->stubProtectionFunctions();
        $overlay = '<div class="embed-privacy-container">' . \PHP_EOL . '<script>var _oembed_1 = \'\';</script>' . \PHP_EOL . '</div>';
        $stripped_overlay = \str_replace(\PHP_EOL, '', $overlay);

        Divi::add_dynamic_content_filter('');
        Divi::register_overlay_markup($overlay, null, ['strip_newlines' => true]);

        $protected = Divi::protect_overlay_markup($stripped_overlay);

        $this->assertStringNotContainsString('<script>', $protected);
        $this->assertSame($stripped_overlay, Divi::remove_dynamic_content_filter($protected));
    }

    public function testNestedDynamicContentIsRestoredWithOutermostContent(): void
    {
        $this->stubProtectionFunctions();
        $overlay = '<div class="embed-privacy-container"><script>var _oembed_1 = \'\';</script></div>';

        Divi::add_dynamic_content_filter('');
        Divi::add_dynamic_content_filter('');
        Divi::register_overlay_markup($overlay, null, []);

        $protected = Divi::protect_overlay_markup($overlay);

        // the inner content may still pass the outer wp_kses_post()
        $this->assertSame($protected, Divi::remove_dynamic_content_filter($protected));
        $this->assertSame($overlay, Divi::remove_dynamic_content_filter($protected));
    }

    public function testProtectOverlayMarkupWithoutRegisteredMarkupReturnsContent(): void
    {
        $this->assertSame('<script>alert(1)</script>', Divi::protect_overlay_markup('<script>alert(1)</script>'));
    }

    public function testSanitizeEmbedHtmlAllowsOnlyEmbeddingElementsAdditionally(): void
    {
        when('wp_kses_allowed_html')->justReturn(['div' => ['title' => true]]);
        expect('wp_kses')->once()->andReturnUsing(function (string $html, array $allowed_html): string {
            $this->assertSame(['div', 'embed', 'iframe'], \array_keys($allowed_html));
            $this->assertArrayHasKey('src', $allowed_html['iframe']);
            $this->assertArrayNotHasKey('srcdoc', $allowed_html['iframe']);
            // placeholders must not be created inside of a stored embed
            $this->assertFalse(hasFilter('pre_kses', [Divi::class, 'protect_overlay_markup']));

            return 'sanitized ' . $html;
        });

        Divi::add_dynamic_content_filter('');

        $this->assertSame('sanitized <div></div>', Divi::sanitize_embed_html('<div></div>'));
        // the protection is active again afterwards
        $this->assertNotFalse(hasFilter('pre_kses', [Divi::class, 'protect_overlay_markup']));

        Divi::remove_dynamic_content_filter('');
    }

    public function testSanitizeEmbedHtmlResolvesPlaceholdersBeforeSanitizing(): void
    {
        $this->stubProtectionFunctions();
        when('wp_kses_allowed_html')->justReturn([]);
        when('wp_kses')->alias('strip_tags');
        $overlay = '<div class="embed-privacy-container"><script>var a;</script></div>';

        Divi::add_dynamic_content_filter('');
        Divi::register_overlay_markup($overlay, null, []);
        $stored = Divi::sanitize_embed_html(Divi::protect_overlay_markup('a' . $overlay));

        // otherwise, the overlay would be restored inside the script of another one
        $this->assertSame('avar a;', $stored);
        $this->assertSame($stored, Divi::remove_dynamic_content_filter($stored));
    }

    public function testAllowScriptInPostIsDeprecatedAndAllowsNothing(): void
    {
        expect('_doing_it_wrong')->once();
        when('esc_html__')->returnArg();

        $allowed_html = ['div' => true];

        $this->assertSame($allowed_html, Divi::allow_script_in_post($allowed_html, 'post'));
    }

    public function testEnqueueAssetsWhenDiviActive(): void
    {
        $this->stubTheme('Divi');
        expect('wp_enqueue_script')->once()->with('embed-privacy-divi');
        expect('wp_enqueue_style')->once()->with('embed-privacy-divi');

        Divi::enqueue_assets();
    }

    public function testEnqueueAssetsSkippedForOtherTheme(): void
    {
        $this->stubTheme('Twenty Twenty-Four');
        expect('wp_enqueue_script')->never();
        expect('wp_enqueue_style')->never();

        Divi::enqueue_assets();
    }

    public function testRegisterAssetsUsesVersionConstantWhenNotDebug(): void
    {
        expect('wp_register_script')->once()->with(
            'embed-privacy-divi',
            \EPI_EMBED_PRIVACY_URL . 'assets/js/divi.min.js',
            ['jquery'],
            \EMBED_PRIVACY_VERSION,
            ['strategy' => 'defer']
        );
        expect('wp_register_style')->once()->with(
            'embed-privacy-divi',
            \EPI_EMBED_PRIVACY_URL . 'assets/style/divi.min.css',
            [],
            \EMBED_PRIVACY_VERSION
        );

        Divi::register_assets(false, '.min');
    }

    public function testReplaceGoogleMapsReturnsOutputForBuilderData(): void
    {
        // the render_as_builder_data render method returns early, before any module check
        $this->assertSame(
            'output',
            Divi::replace_google_maps('output', 'render_as_builder_data', null)
        );
    }

    public function testReplaceGoogleMapsReturnsOutputForNonMapModule(): void
    {
        // a module that is not an ET_Builder_Module_Map is ignored
        $module = new \stdClass();

        $this->assertSame(
            'output',
            Divi::replace_google_maps('output', 'render', $module)
        );
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }
}
