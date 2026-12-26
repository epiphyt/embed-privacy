<?php

declare(strict_types=1);

namespace Tests\Unit\data;

use epiphyt\Embed_Privacy\data\HTML_Elements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HTML_Elements::class)]
final class HtmlElementsTest extends TestCase
{
    public function testGetReturnsElementsWithOffsetsInOrder(): void
    {
        $content = '<p>a</p><IFRAME src="x"></IFRAME><p>b</p><embed src="y">';

        $elements = HTML_Elements::get($content, ['embed', 'iframe']);

        $this->assertSame([
            [
                'html' => '<IFRAME src="x"></IFRAME>',
                'offset' => 8,
                'start_tag' => '<IFRAME src="x">',
                'tag' => 'iframe',
            ],
            [
                'html' => '<embed src="y">',
                'offset' => 41,
                'start_tag' => '<embed src="y">',
                'tag' => 'embed',
            ],
        ], $elements);
    }

    public function testGetIncludesSuperfluousEndTagOfVoidElements(): void
    {
        $elements = HTML_Elements::get('<embed src="y"> </embed><p>a</p>', ['embed']);

        $this->assertSame('<embed src="y"> </embed>', $elements[0]['html']);
    }

    public function testGetIgnoresElementsInCommentsScriptsStylesAndTextareas(): void
    {
        $content = '<!-- <iframe></iframe> --><script>"<iframe>"</script>'
            . '<style>/* <iframe> */</style><textarea><iframe></textarea>';

        $this->assertSame([], HTML_Elements::get($content, ['iframe']));
    }

    public function testGetReturnsRequestedScriptElements(): void
    {
        $script = '<script>var markup = "<div></div>";</script>';
        $content = '<p>a</p>' . $script . '<style>p{}</style><div>b</div>';

        $elements = HTML_Elements::get($content, ['div', 'script']);

        $this->assertCount(2, $elements);
        $this->assertSame($script, $elements[0]['html']);
        $this->assertSame('<div>b</div>', $elements[1]['html']);
    }

    public function testGetDoesNotMatchTagsWithSamePrefix(): void
    {
        $this->assertSame([], HTML_Elements::get('<divider></divider><embedded>', ['div', 'embed']));
    }

    public function testGetHandlesQuotedGreaterThanInAttributes(): void
    {
        $elements = HTML_Elements::get('<iframe title="a > b" src="x"></iframe>', ['iframe']);

        $this->assertSame('<iframe title="a > b" src="x"></iframe>', $elements[0]['html']);
    }

    public function testGetMatchesNestedElementsBalanced(): void
    {
        $outer = '<div class="a"><div><div>x</div></div><!-- </div> --></div>';

        $elements = HTML_Elements::get($outer . '<div>after</div>', ['div']);

        $this->assertCount(4, $elements);
        $this->assertSame($outer, $elements[0]['html']);
        $this->assertSame('<div>after</div>', $elements[3]['html']);
    }

    public function testGetTreatsIframeContentAsText(): void
    {
        $elements = HTML_Elements::get('<iframe><div></iframe><p>a</p><div>b</div>', ['div', 'iframe']);

        $this->assertCount(2, $elements);
        $this->assertSame('<iframe><div></iframe>', $elements[0]['html']);
        $this->assertSame('<div>b</div>', $elements[1]['html']);
    }

    public function testGetExtendsUnclosedElementsToTheEnd(): void
    {
        $elements = HTML_Elements::get('<p>a</p><iframe src="x"><p>b</p>', ['iframe']);

        $this->assertSame('<iframe src="x"><p>b</p>', $elements[0]['html']);
    }

    public function testGetIgnoresInvalidTagNames(): void
    {
        $this->assertSame([], HTML_Elements::get('<iframe></iframe>', ['ifr|ame', '']));
    }

    public function testGetDomElementReturnsParsedElement(): void
    {
        $element = HTML_Elements::get_dom_element('<iframe title="Ünïcödé &amp; more" src="x"></iframe>', 'iframe');

        $this->assertInstanceOf(\DOMElement::class, $element);
        $this->assertSame('Ünïcödé & more', $element->getAttribute('title'));
    }

    public function testGetDomElementReadsAttributesFromStartTag(): void
    {
        $elements = HTML_Elements::get('<div class="a" data-x="1"><div>b</div></div>', ['div']);
        $element = HTML_Elements::get_dom_element($elements[0]['start_tag'], 'div');

        $this->assertInstanceOf(\DOMElement::class, $element);
        $this->assertSame('a', $element->getAttribute('class'));
        $this->assertSame('1', $element->getAttribute('data-x'));
    }

    public function testGetDomElementReturnsNullForMissingTag(): void
    {
        $this->assertNull(HTML_Elements::get_dom_element('<p>a</p>', 'iframe'));
    }

    public function testGetSkippedRangesReturnsCommentsAndRawTextElements(): void
    {
        $parts = ['<p>a</p>', '<!-- <script> -->', '<div>', '<script type="a>b">"</div>"</script>', '</div>', '<textarea><b></textarea>', '<style>x'];
        $content = \implode('', $parts);

        $ranges = \array_map(
            static fn (array $range): string => \substr($content, $range['start'], $range['end'] - $range['start']),
            HTML_Elements::get_skipped_ranges($content)
        );

        $this->assertSame([$parts[1], $parts[3], $parts[5], $parts[6]], $ranges);
        $this->assertSame([], HTML_Elements::get_skipped_ranges('<p>text</p>'));
    }

    public function testReplaceOnlyReplacesGivenElements(): void
    {
        $content = '<p class=\'x\'>a&quot;b %22</p><iframe src="1"></iframe><p>c</p><iframe src="2"></iframe>';
        $elements = HTML_Elements::get($content, ['iframe']);
        $replacements = [];

        foreach ($elements as $element) {
            $replacements[] = $element + ['replace' => '[' . $element['offset'] . ']'];
        }

        $this->assertSame(
            '<p class=\'x\'>a&quot;b %22</p>[29]<p>c</p>[62]',
            HTML_Elements::replace($content, $replacements)
        );
    }
}
