<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use PHPUnit\Framework\TestCase;

use function implode;
use function strtoupper;

final class FollowedLinksTest extends TestCase
{
    private const REFUSED_EMBED = "│   ├── resource_request get 'app://self/embed'\n│   │   └── close resource_response\n│   │       ├── code: 500\n";

    public function testFollowsTheSelfAndNewLinksOfAChainThatEndsBelow400(): void
    {
        $stree = $this->chain(
            ['self:goItem', 'new:reviews', 'crawl:tree', 'self:doBuy'],
            $this->request('get', 'page://self/index', 200, self::REFUSED_EMBED)
            . $this->request('get', 'page://self/item', 200)
            . $this->request('get', 'app://self/reviews', 404)
            . $this->request('get', 'app://self/review?id=1', 200)
            . $this->request('post', 'page://self/item', 303)
            . $this->request('get', 'page://self/done', 200),
            $this->code(200),
        );

        $this->assertSame(['goItem', 'reviews', 'doBuy'], (new FollowedLinks())->rels($stree));
    }

    public function testAChainThatEndsAt400OrMoreFollowsNothing(): void
    {
        $stree = $this->chain(
            ['self:goPayment', 'self:doDeletePayment'],
            $this->request('get', 'page://self/payment-list', 200)
            . $this->request('get', 'page://self/payment?paymentId=nope', 404),
            $this->code(404),
        );

        $this->assertSame([], (new FollowedLinks())->rels($stree));
    }

    public function testAChainThatEndsInAnExceptionFollowsNothing(): void
    {
        $stree = $this->chain(
            ['self:goItem', 'self:goTop'],
            $this->request('get', 'page://self/index', 200),
            "    ├── exception.class: RuntimeException\n    ├── exception.message: boom\n",
        );

        $this->assertSame([], (new FollowedLinks())->rels($stree));
    }

    public function testReadsTheLinksOfEveryLinkRoot(): void
    {
        $seed = "resource_request post 'page://self/index'\n├── params.note: one\nresource_request two\n└── close resource_response\n";
        $stree = $seed
            . $this->chain(['self:goItem'], $this->request('get', 'page://self/index', 200) . $this->request('get', 'page://self/item', 200), $this->code(200))
            . $this->chain(['self:goCart'], $this->request('get', 'page://self/index', 401), $this->code(401))
            . $this->chain(['self:goTop'], $this->request('get', 'page://self/item', 200) . $this->request('get', 'page://self/index', 200), $this->code(200));

        $this->assertSame(['goItem', 'goTop'], (new FollowedLinks())->rels($stree));
        $this->assertSame([], (new FollowedLinks())->rels($seed));
    }

    /** @param list<string> $links */
    private function chain(array $links, string $requests, string $end): string
    {
        $stree = "link_request get 'page://self/index#link=" . implode(',', $links) . "'\n├── method: GET\n";
        foreach ($links as $i => $link) {
            $stree .= "├── links[{$i}]: {$link}\n";
        }

        return $stree . $requests . "└── close link_response\n" . $end . "    └── durationMs: [volatile]\n";
    }

    private function code(int $code): string
    {
        return "    ├── code: {$code}\n";
    }

    private function request(string $method, string $uri, int $code, string $embedded = ''): string
    {
        return "├── resource_request {$method} '{$uri}'\n│   ├── method: " . strtoupper($method) . "\n" . $embedded
            . "│   └── close resource_response\n│       ├── code: {$code}\n│       └── durationMs: [volatile]\n";
    }
}
