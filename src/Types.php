<?php

declare(strict_types=1);

namespace BEAR\Dev;

use BEAR\Resource\ResourceObject;
use CURLFile;

/**
 * Type definitions for BEAR.DevTools
 *
 * @phpcs:disable SlevomatCodingStandard.Commenting.DocCommentSpacing
 *
 * @psalm-type MultipartFields = array<string, string|CURLFile>
 * @psalm-type FlowPage = array{path: string, uri: string|null, method: string|null}
 * @psalm-type FlowRoute = array{start: list<FlowPage>, middle: list<FlowPage>, end: list<FlowPage>, code: int|null}
 * @psalm-type StoryNotes = array<string, string>
 * @psalm-type AlpsDescriptor = array{title: string|null, rt: string|null, type: string|null}
 * @psalm-type LinkedRels = array<string, non-empty-list<string>>
 * @psalm-type LoggedRequest = array{method: string, path: string, ro: ResourceObject}
 * @psalm-type LoggedScreen = array{file: string, path: string, code: int, html: string, rel: string|null}
 * @psalm-type ScreenFigure = array{src: string, width: int, path: string, state: string|null, title: string|null, stateHref: string|null, code: int, rel: string|null, relTitle: string|null, relHref: string|null}
 */
final class Types
{
    /**
     * @codeCoverageIgnore
     * @psalm-pure
     */
    private function __construct()
    {
    }
}
