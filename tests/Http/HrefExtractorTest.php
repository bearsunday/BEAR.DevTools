<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use BEAR\Dev\Html\LinkHeader;
use BEAR\Resource\NullResourceObject;
use PHPUnit\Framework\TestCase;

use function array_map;

final class HrefExtractorTest extends TestCase
{
    public function testSemanticHtmlHref(): void
    {
        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $this->ro('<a href="/next" class="goNext">Next</a>')));
    }

    public function testDataAttributeIsNotHref(): void
    {
        $ro = $this->ro('<a data-href="/wrong" href="/next" class="goNext">Next</a>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testCommentedOutLinkIsIgnored(): void
    {
        $ro = $this->ro('<!-- <a href="/old" class="goNext">Old</a> --><a href="/next" class="goNext">Next</a>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testLinkAfterEarlyClosedCommentIsFound(): void
    {
        $ro = $this->ro('<!--><a href="/next" class="goNext">N</a><!-- --><a href="/old" class="goNext">Old</a>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testLinkInsideUnclosedCommentIsIgnored(): void
    {
        $ro = $this->ro('<a href="/next" class="goNext">Next</a><!-- <a href="/old" class="goNext">Old</a>');
        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));

        $this->assertNull((new HrefExtractor())->href('goNext', $this->ro('<!-- <a href="/old" class="goNext">Old</a>')));
    }

    public function testSingleQuotedRelAttribute(): void
    {
        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $this->ro("<link rel='goNext' href='/next'>")));
    }

    public function testCommentOpenerInsideAttributeValueIsNotComment(): void
    {
        $ro = $this->ro('<div title="<!--"><a href="/next" class="goNext">Next</a></div>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testNameInsideAnotherAttributeValueIsIgnored(): void
    {
        $ro = $this->ro('<a title="href=/x" href="/next" class="goNext">Next</a>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testPrefixedHrefIsNotHref(): void
    {
        $ro = $this->ro('<a :href="url" xlink:href="/x" href="/next" class="goNext">Next</a>');

        $this->assertSame('/next', (new HrefExtractor())->href('goNext', $ro));
    }

    public function testPrefixedHrefAloneIsNotHref(): void
    {
        $this->assertNull((new HrefExtractor())->href('goNext', $this->ro('<a xlink:href="/wrong" class="goNext">Next</a>')));
    }

    public function testQuoteInsideUnquotedValue(): void
    {
        $this->assertSame('/next"x', (new HrefExtractor())->href('goNext', $this->ro('<a href=/next"x class=goNext>N</a>')));
    }

    public function testHalLinkCarriesItsMethod(): void
    {
        $ro = $this->ro('');
        $ro->body = ['_links' => ['doCreate' => ['href' => '/item', 'method' => 'post']]];
        $link = (new HrefExtractor())->link('doCreate', $ro);

        $this->assertSame(['/item', 'post'], [$link?->href, $link?->method]);
    }

    public function testLinkHeaderCarriesItsMethod(): void
    {
        $ro = $this->ro('<p>no link</p>');
        $ro->headers = ['Link' => '</next>; rel="goNext", </item>; rel="doCreate"; method="post"'];
        $link = (new HrefExtractor())->link('doCreate', $ro);

        $this->assertSame(['/item', 'post'], [$link?->href, $link?->method]);
    }

    public function testAnHtmlResponseIsFollowedOnlyThroughItsHtml(): void
    {
        $ro = $this->ro('<a href="/next" class="goNext">Next</a>');
        $ro->headers = [
            'content-type' => 'Text/HTML; charset=utf-8',
            'Link' => '</header>; rel="goNext", </list>; rel="goList", </item>; rel="doCreate"; method="post"',
        ];
        $extractor = new HrefExtractor();

        $this->assertSame('/next', $extractor->link('goNext', $ro)?->href);
        $this->assertNull($extractor->link('goList', $ro));
        $this->assertNull($extractor->link('doCreate', $ro));
    }

    /** `AbstractWorkflowTest::linkHref()` reads the target of an unsafe link of an HTML page from its `Link` header */
    public function testHrefOfAnHtmlResponseReadsItsLinkHeader(): void
    {
        $ro = $this->ro('<form class="doCreate" method="post" action="/item"></form>');
        $ro->headers = ['Content-Type' => 'text/html', 'Link' => '</item>; rel="doCreate"; method="post"'];

        $this->assertSame('/item', (new HrefExtractor())->href('doCreate', $ro));
    }

    public function testAJsonResponseIsFollowedThroughItsLinkHeader(): void
    {
        $ro = $this->ro('{"id": 1}');
        $ro->headers = ['Content-Type' => 'application/json', 'Link' => '</item>; rel="doCreate"; method="post"'];
        $link = (new HrefExtractor())->link('doCreate', $ro);

        $this->assertSame(['/item', 'post'], [$link?->href, $link?->method]);
    }

    public function testLinkHeadersAreEachLinkWithItsRelAsWritten(): void
    {
        $ro = $this->ro('<p>no link</p>');
        $ro->headers = ['link' => '</next>; rel="goNext", </items{?page}>; rel="goItems goList", </item>; rel="doCreate"; method="post", </x>'];
        $links = array_map(
            static fn (LinkHeader $link): array => [$link->rel, $link->href, $link->method],
            (new HrefExtractor())->linkHeaders($ro),
        );

        $this->assertSame([['goNext', '/next', 'get'], ['goItems goList', '/items{?page}', 'get'], ['doCreate', '/item', 'post']], $links);
    }

    public function testHtmlFormIsReadBeforeLinkHeader(): void
    {
        $ro = $this->ro('<form class="doCreate" method="post" action="/item"><input name="name"></form>');
        $ro->headers = ['Link' => '</header>; rel="doCreate"'];
        $link = (new HrefExtractor())->link('doCreate', $ro);

        $this->assertSame(['/item', 'post'], [$link?->href, $link?->method]);
    }

    public function testHrefSkipsTheFormThatLinkReads(): void
    {
        $ro = $this->ro('<form rel="doCheckout" method="post" action="/shopping/checkout?mode=complete"></form>');
        $ro->headers = ['Link' => '</shopping/checkout>; rel="doCheckout"; method="post"'];
        $extractor = new HrefExtractor();

        $this->assertSame('/shopping/checkout', $extractor->href('doCheckout', $ro));
        $this->assertSame('/shopping/checkout?mode=complete', $extractor->link('doCheckout', $ro)?->href);
    }

    public function testHiddenInputsAreThoseOfTheFormTheLinkIsReadFrom(): void
    {
        $ro = $this->ro(
            '<form class="doCreate" method="post" action="/item">'
            . '<input type="hidden" name="csrfToken" value="t1"><input type="text" name="title" value="typed">'
            . '<input type="hidden" name="off" value="x" disabled>'
            . '</form><input type="hidden" name="outside" value="x">',
        );

        $this->assertSame(['csrfToken' => 't1'], (new HrefExtractor())->hidden('doCreate', $ro));
    }

    public function testTheFirstSubmitButtonOfTheFormIsSentWithIt(): void
    {
        $ro = $this->ro(
            '<button name="outside" value="x">Outside</button>'
            . '<form class="doSave" method="post" action="/item">'
            . '<button type="button" name="preview" value="1">Preview</button><button type="reset" name="clear">Clear</button>'
            . '<button name="action" value="save">Save</button><input type="submit" name="action" value="publish">'
            . '</form>',
        );

        $this->assertSame(['action' => 'save'], (new HrefExtractor())->hidden('doSave', $ro));
    }

    public function testAFormWhoseFirstSubmitButtonSendsNothingSendsNoButton(): void
    {
        $ro = $this->ro(
            '<form class="doSave" method="post" action="/item">'
            . '<button name="action" value="save" disabled>Save</button><button name="action" value="publish">Publish</button>'
            . '</form>',
        );

        $this->assertSame([], (new HrefExtractor())->hidden('doSave', $ro));
    }

    private function ro(string $view): NullResourceObject
    {
        $ro = new NullResourceObject();
        $ro->body = [];
        $ro->view = $view;

        return $ro;
    }
}
