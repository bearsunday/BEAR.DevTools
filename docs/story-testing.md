---
title: Story Testing & story-accept
description: URI-driven link story testing and approval-based golden snapshot workflow in BEAR.DevTools
---

# Story Testing

Story testing verifies an application's hypermedia flows from a single URI (`#link=type:rel?query`), asserting both the final state (status code, path, body) and the full semantic log tree (`stree`) recorded along the way.

Ready-to-copy templates are included under [`template/tests/Story/`](https://github.com/bearsunday/BEAR.DevTools/tree/master/template/tests/Story).

## Writing Stories Once, Running Everywhere

Define each story once in `tests/Story/Stories.php`:

```php
<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Story;

/** @psalm-type Story = array{uri: string, code: int, path: string, body: array<string, mixed>} */
final class Stories
{
    /** @return array<string, Story> */
    public static function followable(): array
    {
        return [
            'index follows goIndex link' => [
                'uri' => 'page://self/index#link=self:goIndex',
                'code' => 200,
                'path' => '/index',
                'body' => ['greeting' => 'Hello BEAR'],
            ],
        ];
    }
}
```

Run the stories in process with `StoryResource` (which follows `#[Link]`-declared methods and records every step into a `SemanticLogger`):

```php
<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Story;

use BEAR\Dev\Story\AbstractStoryTest;
use BEAR\Dev\Story\StoryResource;
use BEAR\Resource\ResourceInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;

class ResourceStoryTest extends AbstractStoryTest
{
    #[Override]
    protected function newResource(): ResourceInterface
    {
        return StoryResource::create('MyVendor\MyProject');
    }

    /** @param array<string, mixed> $body */
    #[DataProviderExternal(Stories::class, 'followable')]
    public function testStory(string $uri, int $code, string $path, array $body): void
    {
        $this->assertStory($uri, $code, $path, $body);
    }
}
```

Extend `ResourceStoryTest` and override only `newResource()` with `HttpResource::create()` to run the exact same stories over HTTP (using HAL `_links`, HTML anchors/forms, or `Link` headers, on an automatically allocated free loopback port):

```php
<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Resource\ResourceInterface;
use Override;

use function dirname;

final class HttpStoryTest extends ResourceStoryTest
{
    #[Override]
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(
            dirname(__DIR__) . '/Http/index.php',
            dirname(__DIR__) . '/Http/log',
        );
    }
}
```

## Running Stories over HTML

The same stories can also follow HTML anchors (`<a rel="...">`) and forms (`<form action="..." method="post" rel="...">`) by pointing `HttpResource::create()` at an `html-app` entrypoint (`tests/Http/html-index.php`):

```php
<?php

declare(strict_types=1);

use MyVendor\MyProject\Bootstrap;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
exit((new Bootstrap())('html-app', $GLOBALS, $_SERVER));
```

```php
<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Dev\Story\AbstractStoryTest;
use BEAR\Resource\ResourceInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;

use function dirname;

final class HtmlStoryTest extends AbstractStoryTest
{
    #[Override]
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(
            dirname(__DIR__) . '/Http/html-index.php',
            dirname(__DIR__) . '/Http/log',
            ['Sec-Fetch-Site' => 'same-origin'],
        );
    }

    /** @param array<string, mixed> $body */
    #[DataProviderExternal(Stories::class, 'followable')]
    public function testStory(string $uri, int $code, string $path, array $body): void
    {
        unset($body); // HTML responses leave $ro->body empty and put the rendered HTML in $ro->view.
        $this->assertStory($uri, $code, $path);
    }
}
```

In HTML representations, `HttpResource` follows `<a>`, `<area>`, and `<link>` with `GET`, and `<form>` with `POST` (sending hidden inputs — such as CSRF tokens — and the first submit button, while keeping cookies across the chain). Forms that override the method with `_method` (for `PUT` or `DELETE`) are refused with `LinkException`. To inspect the rendered HTML of the end page, call `$ro = $this->resource()->get($uri)`, `$this->assertEnd($ro, $code, $path)`, and assert against `(string) $ro->view`.

## HTTP & HTML Request Logs

When `HttpResource::create($index, $logDir)` is given a directory (such as `tests/Http/log`), every HTTP and HTML story run writes a dedicated `<test-name>.log` file containing each step's reproducible `curl` command and the full raw HTTP response (status, headers, `Location`, `Set-Cookie`, and HAL or HTML body):

```http
curl -s -i 'http://127.0.0.1:57215/form'

HTTP/1.1 200 OK
Host: 127.0.0.1:57215
Content-Type: application/hal+json

{
    "page": "form",
    "_links": {
        "self": { "href": "/form" },
        "doCreate": { "href": "/item", "method": "post" }
    }
}
```

Credential headers (`Authorization`, `Cookie`, `X-Auth-Token`, etc.) are masked in the logged `curl` command. Together with the in-process `.stree.txt` golden tree, this gives both humans and AI agents two complementary views of every story:

- **Inside (`tests/Story/golden/*.stree.txt`)** — resource calls, parameters, domain transitions, and internal status codes.
- **On the wire (`tests/Http/log/*.log`)** — exact `curl` commands, HTTP headers, redirects, cookies, and rendered HAL/HTML payloads.

## Golden Snapshots & `story-accept`

### Why Approval Testing (`story-accept`)?

When `newResource()` returns a `StoryResource`, `assertStory()` compares the rendered `stree` tree against the tracked golden file under `tests/Story/golden/<slug>.stree.txt`.

Instead of using an environment variable such as `UPDATE_GOLDEN=1` to mutate tracked files during a test run, BEAR.DevTools follows the **Approval Testing** workflow:

1. **Tests never modify tracked golden files.** On a missing golden or mismatch, PHPUnit writes the actual tree to `var/tmp/story-received/<slug>.stree.txt` and fails.
2. **No environment-variable branching in test code.** Tests stay deterministic and pure in local and CI runs.
3. **Explicit review before promotion.** You inspect the received snapshot (or diff) and promote only what you intend to accept with `vendor/bin/story-accept`.

### Workflow

```bash
# 1. Run story tests; new or changed trees are written to var/tmp/story-received/
vendor/bin/phpunit tests/Story/ResourceStoryTest.php

# 2. Review the received snapshot
cat var/tmp/story-received/index-follows-goindex-link.stree.txt

# 3. Promote reviewed snapshots into tests/Story/golden/
vendor/bin/story-accept

# Or promote only matching stories (substring match against raw name or slug)
vendor/bin/story-accept goindex

# 4. Re-run tests to confirm green
vendor/bin/phpunit tests/Story/
```

### `story-accept` CLI Reference

```text
Usage: story-accept [--golden=<dir>] [--received=<dir>] [filter]
```

| Option / Argument | Default | Description |
|---|---|---|
| `--golden=<dir>` | `<projectRoot>/tests/Story/golden` | Destination directory for approved `*.stree.txt` files |
| `--received=<dir>` | `<projectRoot>/var/tmp/story-received` | Source directory written by failed story assertions |
| `[filter]` | *(all)* | Optional substring filter (matches either raw text or normalized slug) |
| `-h`, `--help` | — | Print usage and documentation link |

Exit codes:

- `0` — Matching snapshots were promoted, or `receivedDir` has nothing pending (when no filter is given).
- `1` — A `[filter]` was provided but matched no received snapshot, or an unknown option was passed.

You can add a Composer script shortcut in your project's `composer.json`:

```json
{
    "scripts": {
        "story:accept": "./vendor/bin/story-accept"
    }
}
```

## Stabilization & Redaction

To keep golden snapshots stable across machines and edits:

- Project root paths (POSIX and Windows) are replaced with `<root>`.
- Source throw line numbers (`line: 42`) are replaced with `line: [line]`.
- Generated Ray.Di null-binding class suffixes are replaced with `<Null>`.
- Volatile fields such as `durationMs` are masked by `stree` snapshot mode.
- Pass parameter names as the third argument to `StoryResource::create($appName, $context, ['csrfToken'])` (or second argument to `new StoryResource($module, ['csrfToken'])`) to redact application-specific sensitive parameters as `[FILTERED]`.

## Additional Hooks on `AbstractStoryTest`

- `resource()` — returns the lazily created `ResourceInterface` for the current test method.
- `resetResource()` — clears the cached instance so the next call to `resource()` invokes `newResource()` again (useful when switching signed-in actors mid-test).
- `assertEnd($ro, $code, $path, $body = [])` — verifies the end state of a `ResourceObject` obtained outside `get($uri)` (such as multipart uploads via `$this->resource()->post(...)`). Dot-notation keys in `$body` traverse both nested arrays and `stdClass` objects.
- `projectRoot()` — walks up from the test file to the nearest `composer.json` by default; override if your test resides outside the project tree.
