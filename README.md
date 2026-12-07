# BEAR.DevTools

Development tools and utilities for BEAR.Sunday framework applications: URI-driven story testing with living Markdown reports, an HTTP resource client, and the Halo visual resource inspector.

[![Latest Stable Version](https://poser.pugx.org/bear/devtools/v/stable)](https://packagist.org/packages/bear/devtools)
[![Total Downloads](https://poser.pugx.org/bear/devtools/downloads)](https://packagist.org/packages/bear/devtools)
[![License](https://poser.pugx.org/bear/devtools/license)](https://packagist.org/packages/bear/devtools)

- [Documentation](https://bearsunday.github.io/BEAR.DevTools/)
- [Story Testing Guide](https://bearsunday.github.io/BEAR.DevTools/story-testing)
- [Live Sample Story Report](https://bearsunday.github.io/BEAR.DevTools/stories/)

## Installation

```bash
composer require --dev bear/devtools
```

## Features

### Story Testing

`AbstractStoryTest` runs URI-driven `#link=` stories once and executes the same definition across three layers:

1. **In-process (`StoryResource`)** — follows `#[Link]`-declared methods via `DeclaredMethodLinker`, records every step with `ResourceObservationModule`, and compares the rendered `Semantic Log` (`stree`) against tracked golden `.stree.txt` snapshots.
2. **API HTTP (`HttpResource::create()`)** — runs the same stories against a local PHP server over HAL `_links` or `Link` headers and captures per-story HTTP logs.
3. **HTML HTTP (`HttpResource::create()`)** — follows rendered HTML anchors (`<a rel>`) and forms (`<form rel>`) with cookies and hidden inputs preserved across the chain.

Define stories once in `tests/Story/Stories.php` (specify ALPS flow tag IDs rather than hardcoded URLs):

```php
<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Story;

final class Stories
{
    /** @return array<string, array{uri: string, code: int, path: string, body: array<string, mixed>, description?: string, flow?: string|list<string>}> */
    public static function followable(): array
    {
        return [
            'index follows goIndex link' => [
                'uri' => 'page://self/index#link=self:goIndex',
                'code' => 200,
                'path' => '/index',
                'body' => ['greeting' => 'Hello BEAR'],
                'description' => 'Starts at the index page and follows its goIndex link.',
                'flow' => 'flow-greeting',
            ],
        ];
    }
}
```

Run them in process with `StoryResource`, then extend the test class to run the exact same stories over API HTTP and HTML:

```php
use BEAR\Dev\Story\AbstractStoryTest;
use BEAR\Dev\Story\StoryResource;
use BEAR\Resource\ResourceInterface;
use PHPUnit\Framework\Attributes\DataProviderExternal;

class ResourceStoryTest extends AbstractStoryTest
{
    protected function newResource(): ResourceInterface
    {
        return StoryResource::create('MyVendor\MyProject', 'app', ['csrfToken']);
    }

    /** @param array<string, mixed> $body */
    #[DataProviderExternal(Stories::class, 'followable')]
    public function testStory(string $uri, int $code, string $path, array $body, mixed ...$meta): void
    {
        unset($meta);
        $this->assertStory($uri, $code, $path, $body);
    }
}
```

```php
use BEAR\Dev\Http\HttpResource;
use BEAR\Resource\ResourceInterface;

final class HttpStoryTest extends ResourceStoryTest
{
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(
            dirname(__DIR__) . '/Http/index.php',
            $this->storyLog(dirname(__DIR__) . '/Http/log/http'),
        );
    }
}
```

Point `HttpResource::create()` at an `html-app` entrypoint (`tests/Http/html-index.php`) with `$this->storyLog(dirname(__DIR__) . '/Http/log/html')` to exercise rendered HTML links and forms as well. Ready-to-copy templates are included under [`template/tests/Story/`](template/tests/Story/).

#### Approval Snapshots & Story Reports

When a golden snapshot is missing or differs, `assertStory()` writes the received `stree` output under `var/tmp/story-received/` and fails without mutating tracked files under `tests/Story/golden/`. Use the bundled CLIs to promote reviewed snapshots and generate a Markdown report (`docs/stories/index.md` + `<slug>.md`):

```bash
vendor/bin/story-accept           # promote all received snapshots
vendor/bin/story-accept goindex   # promote matching snapshots only

vendor/bin/story-report \
  --alps-url='https://example.github.io/app/alps.json.html?tag={flow}&tagOnly=1&label=title'
```

See the [Story Testing guide](https://bearsunday.github.io/BEAR.DevTools/story-testing) and the [live sample report](https://bearsunday.github.io/BEAR.DevTools/stories/) for full details on options, HTML stories, redaction, and GitHub Pages publishing.

---

### HttpResource Client - HTTP Testing Utility

`HttpResource` starts a built-in PHP server and provides an HTTP client interface for testing BEAR.Sunday applications. Use `HttpResource::create($index, $logPath, $headers)` to allocate a free loopback port automatically and avoid fixed port conflicts.

**Features:**
- Automatic local server startup on a free loopback port
- HTTP request/response logging (to STDERR, a single file, or per-test files)
- Full HTTP method support (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) and multipart uploads
- HAL link following with `href()` and `#link=` URI chains across HAL, HTML, and `Link` headers
- Browser-like cookie persistence across requests within one `HttpResource`

```php
use BEAR\Dev\Http\HttpResource;
use Koriym\FileUpload\FileUpload;

// Start the built-in server on an automatically allocated loopback port.
// The second argument is the log destination and is optional
// (defaults to 'php://stderr'):
//   - 'php://stderr'       : write logs to STDERR (default)
//   - '/path/to/file.log'  : write every request to a single file
//   - '/path/to/log'       : a directory; one '<test-name>.log' per test method
$resource = HttpResource::create('/path/to/public/index.php', __DIR__ . '/log');

// Make HTTP requests
$ro = $resource->get('/users');
assert($ro->code === 200);

$ro = $resource->post('/users', ['name' => 'John', 'email' => 'john@example.com']);
assert($ro->code === 201);

// A query that carries a Koriym\FileUpload\FileUpload is sent as multipart/form-data
$ro = $resource->post('/avatar', ['image' => FileUpload::fromFile(__DIR__ . '/avatar.png')]);
```

Pass default headers sent with every request as the third argument (or use `new HttpResource('127.0.0.1:8080', ...)` when you explicitly need a fixed host/port):

```php
$resource = HttpResource::create(
    '/path/to/public/index.php',
    __DIR__ . '/log',
    ['Sec-Fetch-Site' => 'same-origin'],
);
```

#### Following HAL links

`href()` follows a HAL `_links` relation from a response with a `GET` request:

```php
$index = $resource->get('/');
// {"_links": {"next": {"href": "/users"}}}

$users = $resource->href('next', [], $index);
assert($users->code === 200);
```

A `HalLinkNotFoundException` is thrown when the relation or its `href` is missing.

#### HTTP Access Log

Each request is logged with its equivalent `curl` command followed by the raw HTTP response:

```text
curl -s -i 'http://127.0.0.1:8080/users'

HTTP/1.1 200 OK
Content-Type: application/hal+json
...
```

---

### Halo Module - Resource Development Inspector

The Halo module provides a visual development interface that appears around HTML representations of resources, offering detailed information about the resource being rendered.

> **Note**: The Halo concept is inspired by the [Seaside](http://www.seaside.st/) Smalltalk web framework, which pioneered this approach to visual web development debugging.

**Features:**
- Resource status and metadata display
- Interceptor chain visualization
- Direct links to resource class and template editors
- Request/response analysis
- Performance profiling integration

```php
use BEAR\Dev\Halo\HaloModule;
use Ray\Di\AbstractModule;

class DevModule extends AbstractModule
{
    protected function configure(): void
    {
        $this->install(new HaloModule($this));
    }
}
```

---

### Workflow Testing (`AbstractWorkflowTest`)

For step-by-step rel-driven tests without golden snapshots, `AbstractWorkflowTest` provides the lower-level contract. Write the workflow once against `ResourceInterface`, then extend it and override only `newResource()` with `HttpResource::create()`.

```php
use BEAR\Dev\Http\AbstractWorkflowTest;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use MyVendor\MyProject\Injector;
use PHPUnit\Framework\Attributes\Depends;

use function assert;

class WorkflowTest extends AbstractWorkflowTest
{
    protected function newResource(): ResourceInterface
    {
        $resource = Injector::getInstance('app')->getInstance(ResourceInterface::class);
        assert($resource instanceof ResourceInterface);

        return $resource;
    }

    public function testIndex(): ResourceObject
    {
        $index = $this->resource->get('/index');
        $this->assertSame(200, $index->code);

        return $index;
    }

    #[Depends('testIndex')]
    public function testNext(ResourceObject $response): ResourceObject
    {
        return $this->follow($response, 'next');
    }
}
```

```php
use BEAR\Dev\Http\HttpResource;
use BEAR\Resource\ResourceInterface;
use MyVendor\MyProject\Hypermedia\WorkflowTest as Workflow;

class WorkflowTest extends Workflow
{
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(__DIR__ . '/index.php', __DIR__ . '/log');
    }
}
```

#### `#link=` Fragment Resolution & HTML Affordances

A request URI can carry the links to follow in a `#link=` fragment, as `bear/resource` reads it. By default, the resource client follows every link with `GET`; binding `DeclaredMethodLinker` follows each link with the method its `#[Link]` declares, plus the `Location` of a `303` or `201`:

```php
use BEAR\Dev\DeclaredMethodLinker;
use BEAR\Resource\LinkerInterface;

$this->bind(LinkerInterface::class)->to(DeclaredMethodLinker::class); // in the test context module
```

HTTP does not send a fragment, so `HttpResource` follows the links itself in the same way, allowing the same test to run in process and over HTTP:

```php
public function testCreateAndUpdate(): void
{
    // POST doCreate and follow its 201 Location, follow goForm, PUT doUpdate and follow its 303 Location
    $item = $this->resource->get('/form#link=self:doCreate?name=koriym,self:goForm,self:doUpdate?id=3');

    $this->assertSame(3, $this->bodyValue($item, 'id'));
}
```

`DeclaredMethodLinker` also follows the links of an `#[Embed]` src, so bind it only where a link that is not `GET` may run. A `new:` link adds its result to the body; over HTTP the view stays the server's response.

`HttpResource` resolves a rel and its method in HAL `_links`, then in HTML, then in the `Link` header (its `method` parameter):

- **HTML affordances**: `<a>`, `<area>`, and `<link>` are `GET`; `<form>` is `POST` when its `method` is `post` and `GET` otherwise, matching what `HtmlLinkAuditor` checks against `#[Link]` declarations. A form needs an `action`. HTML has no `PUT` or `DELETE`, so a non-`GET` `#[Link]` is a `POST` form; a `POST` carrying `_method` (as a field or action query parameter) throws `LinkException` and is reported by `HtmlLinkAuditor` as `method-override`.
- **Form submission**: A form is sent with its hidden inputs and first submit button (each with a `name` and without `disabled`); other controls such as text inputs are not sent, and an image button sends nothing. Requests go to the form's `action` and `method` (`formaction`, `formmethod`, `formenctype` on buttons are not read). Any CSRF token on the page goes with it, and the link query is overlaid on the fields as JSON. Controls outside the form referencing it via `form` are not sent; controls inside referencing another form are sent; `disabled` on an enclosing `<fieldset>` is ignored.
- **URI & parser scope**: A link query fills the query of the representation's `href`, not a variable already expanded into its path. Only the path and query go to the server (`page://self/item` and `//other.example/item` both request `/item`). Cookies persist across the requests of one `HttpResource`, and crawl links are not followed over HTTP. HTML is scanned for tags without a full DOM parser, so `<button>` or `<input>` text inside `<script>`, `<textarea>`, or `<template>` is read as a control.

## Requirements

- PHP 8.2 or higher
- `ext-curl`
- `ext-mbstring`
- `ext-tokenizer`
- BEAR.Sunday framework

## Development

This package includes comprehensive development tools:

- **Code Quality**: PHPStan, Psalm, PHP_CodeSniffer, PHPMD
- **Testing**: PHPUnit with coverage reporting
- **Profiling**: XHProf integration (optional)

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
