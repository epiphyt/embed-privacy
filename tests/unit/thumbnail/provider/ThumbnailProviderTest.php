<?php

declare(strict_types=1);

namespace Tests\Unit\thumbnail\provider;

use epiphyt\Embed_Privacy\thumbnail\provider\Thumbnail_Provider;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubs;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Concrete fixture to exercise the abstract base provider via late static binding.
 */
final class FixtureThumbnailProvider extends Thumbnail_Provider
{
    public static $domains = [
        'example.com',
        'test.org',
    ];

    public static $name = 'fixture';

    /**
     * Expose the protected image download for testing.
     */
    public static function download(string $image_url, string $thumbnail_path): bool
    {
        return self::download_image($image_url, $thumbnail_path);
    }
}

#[CoversClass(Thumbnail_Provider::class)]
final class ThumbnailProviderTest extends MockeryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        \Brain\Monkey\Functions\when('wp_parse_url')->alias('parse_url');
        stubs([
            'wp_get_upload_dir' => [
                'error' => false,
                'basedir' => '/var/www/uploads',
                'baseurl' => 'https://www.example.com/uploads',
            ],
            'wp_mkdir_p' => true,
        ]);
    }

    public function testIsProviderEmbedMatchesConfiguredDomain(): void
    {
        $this->assertTrue(
            FixtureThumbnailProvider::is_provider_embed('https://www.example.com/watch?v=1')
        );
        $this->assertTrue(
            FixtureThumbnailProvider::is_provider_embed('https://test.org/x')
        );
    }

    public function testIsProviderEmbedRejectsUnknownDomain(): void
    {
        $this->assertFalse(
            FixtureThumbnailProvider::is_provider_embed('https://www.youtube.com/watch?v=1')
        );
    }

    public function testIsProviderEmbedIsFalseWhenNoDomainsConfigured(): void
    {
        // the abstract base declares an empty $domains list
        $this->assertFalse(
            Thumbnail_Provider::is_provider_embed('https://www.example.com/')
        );
    }

    public function testIsProviderEmbedMatchesHostOnly(): void
    {
        // the domain anywhere else in the URL doesn't count
        $this->assertFalse(FixtureThumbnailProvider::is_provider_embed('https://evil.example/example.com'));
        $this->assertFalse(FixtureThumbnailProvider::is_provider_embed('https://evil.example/?url=https://example.com/'));
        $this->assertFalse(FixtureThumbnailProvider::is_provider_embed('https://notexample.com/'));
        $this->assertFalse(FixtureThumbnailProvider::is_provider_embed('https://example.com.evil.example/'));
        $this->assertFalse(FixtureThumbnailProvider::is_provider_embed('example.com'));
        $this->assertTrue(FixtureThumbnailProvider::is_provider_embed('https://WWW.Example.com./x'));
        $this->assertTrue(FixtureThumbnailProvider::is_provider_embed('//example.com/x'));
    }

    public function testIsValidIdAcceptsSafeIds(): void
    {
        $this->assertTrue(Thumbnail_Provider::is_valid_id('dQw4w9WgXcQ'));
        $this->assertTrue(Thumbnail_Provider::is_valid_id('a-b_C9'));
        $this->assertTrue(Thumbnail_Provider::is_valid_id(123456));
    }

    public function testIsValidIdRejectsUnsafeIds(): void
    {
        $this->assertFalse(Thumbnail_Provider::is_valid_id('a);position:fixed;--x:('));
        $this->assertFalse(Thumbnail_Provider::is_valid_id('x.php'));
        $this->assertFalse(Thumbnail_Provider::is_valid_id('../x'));
        $this->assertFalse(Thumbnail_Provider::is_valid_id("x\n"));
        $this->assertFalse(Thumbnail_Provider::is_valid_id(''));
        $this->assertFalse(Thumbnail_Provider::is_valid_id(null));
        $this->assertFalse(Thumbnail_Provider::is_valid_id(['x']));
    }

    public function testDownloadImageRejectsEmptyUrl(): void
    {
        expect('download_url')->never();

        $this->assertFalse(FixtureThumbnailProvider::download('', '/var/www/uploads/x.jpg'));
    }

    public function testDownloadImageReturnsFalseOnDownloadError(): void
    {
        require_once \dirname(__DIR__, 3) . '/helper/WpErrorStub.php';
        expect('download_url')->once()->andReturn(new \WP_Error('http_request_failed'));
        when('is_wp_error')->justReturn(true);
        expect('wp_get_image_mime')->never();

        $this->assertFalse(FixtureThumbnailProvider::download('https://example.com/x.jpg', '/var/www/uploads/x.jpg'));
    }

    public function testDownloadImageDeletesFileThatIsNoImage(): void
    {
        $filesystem = Mockery::mock();
        $filesystem->shouldNotReceive('move');
        $GLOBALS['wp_filesystem'] = $filesystem;

        expect('download_url')->once()->with('https://example.com/x.jpg')->andReturn('/tmp/download.tmp');
        when('is_wp_error')->justReturn(false);
        expect('wp_get_image_mime')->once()->with('/tmp/download.tmp')->andReturn(false);
        expect('wp_delete_file')->once()->with('/tmp/download.tmp');

        $this->assertFalse(FixtureThumbnailProvider::download('https://example.com/x.jpg', '/var/www/uploads/x.jpg'));

        unset($GLOBALS['wp_filesystem']);
    }

    public function testDownloadImageMovesImage(): void
    {
        $filesystem = Mockery::mock();
        $filesystem->shouldReceive('move')->once()->with('/tmp/download.tmp', '/var/www/uploads/x.jpg')->andReturn(true);
        $GLOBALS['wp_filesystem'] = $filesystem;

        expect('download_url')->once()->andReturn('/tmp/download.tmp');
        when('is_wp_error')->justReturn(false);
        expect('wp_get_image_mime')->once()->andReturn('image/webp');
        expect('wp_delete_file')->never();

        $this->assertTrue(FixtureThumbnailProvider::download('https://example.com/x.jpg', '/var/www/uploads/x.jpg'));

        unset($GLOBALS['wp_filesystem']);
    }

    public function testDownloadImageDeletesFileIfMoveFails(): void
    {
        $filesystem = Mockery::mock();
        $filesystem->shouldReceive('move')->once()->andReturn(false);
        $GLOBALS['wp_filesystem'] = $filesystem;

        expect('download_url')->once()->andReturn('/tmp/download.tmp');
        when('is_wp_error')->justReturn(false);
        expect('wp_get_image_mime')->once()->andReturn('image/jpeg');
        expect('wp_delete_file')->once()->with('/tmp/download.tmp');

        $this->assertFalse(FixtureThumbnailProvider::download('https://example.com/x.jpg', '/var/www/uploads/x.jpg'));

        unset($GLOBALS['wp_filesystem']);
    }

    public function testGetPathAppendsFilenameToBaseDirectory(): void
    {
        $this->assertSame(
            '/var/www/uploads/embed-privacy/thumbnails/fixture-1-hqdefault.jpg',
            FixtureThumbnailProvider::get_path('fixture-1-hqdefault.jpg')
        );
    }

    public function testGetUrlAppendsFilenameToBaseUrl(): void
    {
        $this->assertSame(
            'https://www.example.com/uploads/embed-privacy/thumbnails/fixture-1-hqdefault.jpg',
            FixtureThumbnailProvider::get_url('fixture-1-hqdefault.jpg')
        );
    }

    public function testGetTitleDefaultsToEmptyString(): void
    {
        $this->assertSame('', Thumbnail_Provider::get_title());
    }

    public function testDefaultStubsReturnNull(): void
    {
        // the base implementations are intentionally empty no-ops
        $this->assertNull(FixtureThumbnailProvider::get((object) [], 'https://www.example.com/'));
        $this->assertNull(FixtureThumbnailProvider::get_id('https://www.example.com/'));
        $this->assertNull(FixtureThumbnailProvider::save('1', 'https://www.example.com/'));
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }
}
