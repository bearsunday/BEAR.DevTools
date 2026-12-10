<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use PHPUnit\Framework\TestCase;

use function implode;
use function strtoupper;

final class FollowedLinksTest extends TestCase
{
    private const REFUSED_EMBED = "│   ├── resource_request get 'app://self/embed'\n│   │   └── close resource_response\n│   │       ├── code: 500\n";

    public function testFollowsEveryLinkOfAChainThatEndsBelow400(): void
    {
        $stree = $this->chain(
            ['self:goItem', 'new:reviews', 'self:doBuy'],
            $this->request('get', 'page://self/index', 200, self::REFUSED_EMBED)
            . $this->request('get', 'page://self/item', 200)
            . $this->request('get', 'app://self/reviews', 404)
            . $this->request('post', 'page://self/item', 303)
            . $this->request('get', 'page://self/done', 200),
            200,
        );

        $this->assertSame(['goItem', 'reviews', 'doBuy'], (new FollowedLinks())->rels($stree));
    }

    public function testStopsAtTheFirstResponseOf400OrMore(): void
    {
        $stree = $this->chain(
            ['self:goPayment', 'self:doDeletePayment'],
            $this->request('get', 'page://self/payment-list', 200)
            . $this->request('get', 'page://self/payment?paymentId=nope', 404),
            404,
        );

        $this->assertSame(['goPayment'], (new FollowedLinks())->rels($stree));
    }

    public function testTheGetOfALocationFollowsNoLink(): void
    {
        $stree = $this->chain(
            ['self:doSubmit', 'self:goDone', 'self:goTop'],
            $this->request('get', 'page://self/contact', 200, self::REFUSED_EMBED)
            . $this->request('post', 'page://self/contact', 303)
            . $this->request('get', 'page://self/thanks', 200)
            . $this->request('get', 'page://self/done', 403),
            403,
        );

        $this->assertSame(['doSubmit', 'goDone'], (new FollowedLinks())->rels($stree));
    }

    public function testARefusedStoryRequestFollowsNothing(): void
    {
        $stree = $this->chain(['self:goMypage'], $this->request('get', 'page://self/index', 401), 401);

        $this->assertSame([], (new FollowedLinks())->rels($stree));
    }

    public function testReadsTheLinksOfEveryLinkRoot(): void
    {
        $seed = "resource_request post 'page://self/index'\n├── params.note: one\nresource_request two\n└── close resource_response\n";
        $stree = $seed
            . $this->chain(['self:goItem'], $this->request('get', 'page://self/index', 200) . $this->request('get', 'page://self/item', 200), 200)
            . $this->chain(['self:goTop'], $this->request('get', 'page://self/item', 200) . $this->request('get', 'page://self/index', 200), 200);

        $this->assertSame(['goItem', 'goTop'], (new FollowedLinks())->rels($stree));
        $this->assertSame([], (new FollowedLinks())->rels($seed));
    }

    /** @param list<string> $links */
    private function chain(array $links, string $requests, int $code): string
    {
        $stree = "link_request get 'page://self/index#link=" . implode(',', $links) . "'\n├── method: GET\n";
        foreach ($links as $i => $link) {
            $stree .= "├── links[{$i}]: {$link}\n";
        }

        return $stree . $requests . "└── close link_response\n    ├── code: {$code}\n    └── durationMs: [volatile]\n";
    }

    private function request(string $method, string $uri, int $code, string $embedded = ''): string
    {
        return "├── resource_request {$method} '{$uri}'\n│   ├── method: " . strtoupper($method) . "\n" . $embedded
            . "│   └── close resource_response\n│       ├── code: {$code}\n│       └── durationMs: [volatile]\n";
    }
}
