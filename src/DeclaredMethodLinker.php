<?php

declare(strict_types=1);

namespace BEAR\Dev;

use BEAR\Resource\AbstractRequest;
use BEAR\Resource\Code;
use BEAR\Resource\Exception\LinkException;
use BEAR\Resource\FactoryInterface;
use BEAR\Resource\InvokerInterface;
use BEAR\Resource\LinkCrawlerInterface;
use BEAR\Resource\LinkerInterface;
use BEAR\Resource\LinkType;
use BEAR\Resource\Method;
use BEAR\Resource\ResourceObject;
use Override;
use Ray\Di\Di\Set;
use Ray\Di\ProviderInterface;

use function array_intersect_key;
use function array_keys;
use function implode;
use function sprintf;

/**
 * Follows the links of a request as a client does: each with the method its #[Link] declares, and the Location of a
 * 303 or a 201 with GET
 *
 * Bound for LinkerInterface in a test, in place of the resource client's linker, which follows every link with GET.
 * An #[Embed] src is followed the same way, so a link in it that is not GET runs.
 */
final class DeclaredMethodLinker implements LinkerInterface
{
    private DeclaredLinks $links;
    private bool $following = false;

    /** @param ProviderInterface<LinkCrawlerInterface> $linkCrawlerProvider */
    public function __construct(
        private readonly InvokerInterface $invoker,
        FactoryInterface $factory,
        #[Set(LinkCrawlerInterface::class)]
        private readonly ProviderInterface $linkCrawlerProvider,
    ) {
        $this->links = new DeclaredLinks($invoker, $factory);
    }

    #[Override]
    public function invoke(AbstractRequest $request): ResourceObject
    {
        if ($this->following) {
            // A link followed while a request is handled, as by #[Embed], is the server's: it shares $_FILES
            return $this->follow($request, []);
        }

        $files = $_FILES;
        $_FILES = [];
        $this->following = true;
        try {
            return $this->follow($request, $files);
        } finally {
            $_FILES = $files;
            $this->following = false;
        }
    }

    /** @param array<array-key, mixed> $files */
    private function follow(AbstractRequest $request, array $files): ResourceObject
    {
        $linkCrawler = $this->linkCrawlerProvider->get();
        $this->send($request, $files);
        [$current, $method] = $this->links->located(clone $request->resourceObject, $request->method);
        if ($current->code >= Code::BAD_REQUEST) {
            return $current;
        }

        foreach ($request->links as $link) {
            if ($link->type === LinkType::CRAWL_LINK) {
                $current = $this->links->crawl($link, $current, $method, $linkCrawler);

                continue;
            }

            $linkedRequest = $this->links->request($link, $current, $method);
            [$linked, $linkedMethod] = $this->links->located($this->send($linkedRequest, $files), $linkedRequest->method);
            if ($link->type === LinkType::SELF_LINK) {
                $current = $linked;
                if ($current->code >= Code::BAD_REQUEST) {
                    return $current;
                }

                // The next link is read from the method the linked resource was requested with
                $method = $linkedMethod;

                continue;
            }

            // new: the request above read the body as an array
            $body = (array) $current->body;
            $body[$link->key] = $linked->body;
            $current->body = $body;
        }

        return $current;
    }

    /**
     * A client sends its files once: $_FILES holds them for the first POST alone
     *
     * @param array<array-key, mixed> $files
     *
     * @throws LinkException
     */
    private function send(AbstractRequest $request, array &$files): ResourceObject
    {
        if ($request->method !== Method::POST || $files === []) {
            return $this->invoker->invoke($request);
        }

        $replaced = array_intersect_key($request->query, $files);
        if ($replaced !== []) {
            throw new LinkException(sprintf('POST %s sends %s, which a file of the same name would replace', (string) $request->resourceObject->uri, implode(', ', array_keys($replaced))), 500);
        }

        $_FILES = $files;
        $files = [];
        try {
            return $this->invoker->invoke($request);
        } finally {
            $_FILES = [];
        }
    }
}
