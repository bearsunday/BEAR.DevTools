---
title: Story Testing & Story Docs
description: URI-driven link story testing, approval-based golden snapshots, and Markdown Story Docs in BEAR.DevTools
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

Separate the links with commas. When a link takes a query, build it with `http_build_query()`, so that values with spaces, commas or non-ASCII characters stay intact:

```php
'uri' => 'page://self/#link=self:goProductList?' . http_build_query(['keyword' => 'サンプル 商品'])
    . ',self:goProduct?' . http_build_query(['productCode' => 'sample-001']),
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
    public function testStory(string $uri, int $code, string $path, array $body, mixed ...$meta): void
    {
        $this->assertStory($uri, $code, $path, $body, $meta['files'] ?? []);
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
            $this->storyLog(dirname(__DIR__) . '/Http/log/http'),
        );
    }
}
```

A story that uploads a file passes `files`, field name => path relative to the project root: `$this->assertStory($uri, $code, $path, $body, ['avatar' => 'tests/Fake/avatar.png'])`. In `Stories.php`, put it in the row (`'files' => ['avatar' => 'tests/Fake/avatar.png']`); `testStory()` takes it with `mixed ...$meta` and passes `$meta['files'] ?? []`. The file goes with the first link that posts, in `$_FILES` in process and as multipart over HTTP. A URI without `#link=` throws `StoryException`.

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
            $this->storyLog(dirname(__DIR__) . '/Http/log/html'),
            ['Sec-Fetch-Site' => 'same-origin'],
        );
    }

    /** @param array<string, mixed> $body */
    #[DataProviderExternal(Stories::class, 'followable')]
    public function testStory(string $uri, int $code, string $path, array $body, mixed ...$meta): void
    {
        unset($body); // HTML responses leave $ro->body empty and put the rendered HTML in $ro->view.
        $this->assertStory($uri, $code, $path, files: $meta['files'] ?? []);
    }
}
```

In HTML representations, `HttpResource` follows `<a>`, `<area>`, and `<link>` with `GET`, and `<form>` with `POST` (sending hidden inputs — such as CSRF tokens — and the first submit button, while keeping cookies across the chain). Forms that override the method with `_method` (for `PUT` or `DELETE`) are refused with `LinkException`. To inspect the rendered HTML of the end page, call `$ro = $this->resource()->get($uri)`, `$this->assertEnd($ro, $code, $path)`, and assert against `(string) $ro->view`.

## HTTP Logs (API & HTML)

Pass `$this->storyLog(dirname(__DIR__) . '/Http/log/http')` (and `/Http/log/html` for HTML tests) to `HttpResource::create()` so every story writes its own `<slug>.log` file matching `tests/Story/golden/<slug>.stree.txt`. Each HTTP log contains every step's reproducible `curl` command and the full raw HTTP response (status, headers, `Location`, `Set-Cookie`, and HAL or HTML body):

```text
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

Credential headers (`Authorization`, `Cookie`, `X-Auth-Token`, etc.) are masked in the logged `curl` command. Together with the in-process `.stree.txt` approved semantic log snapshot, this gives both humans and AI agents two complementary views of every story:

- **Inside (`tests/Story/golden/*.stree.txt`)** — resource calls, parameters, domain transitions, and internal status codes (`Semantic Log`).
- **On the wire (`tests/Http/log/http/*.log`, `tests/Http/log/html/*.log`)** — exact `curl` commands, HTTP headers, redirects, cookies, and rendered HAL/HTML payloads (`HTTP Log (API)` and `HTTP Log (HTML)`).

## Story Docs (`vendor/bin/story-docs`)

Generate self-contained Markdown Story Docs (`docs/stories/index.md` + `docs/stories/<slug>.md`) that combine each story's metadata (`description`, `flow`, `notes`), optional ALPS diagram links, images and inline embed, approved Semantic Log snapshot (`stree`), full HTTP logs (API and HTML), and screenshots of the HTML pages. See the [live sample Story Docs](stories/index.md) generated from `template/tests/Story/`.

```bash
vendor/bin/phpunit tests/Story/
vendor/bin/story-docs \
  --alps-url='https://example.github.io/app/alps.html?tag={flow}&tagOnly=1&label=title' \
  --alps-embed
```

> **Public data boundary:** Because HTTP logs include full raw responses (`Set-Cookie`, HTML hidden inputs, etc.) and story URIs may include query strings, publish generated Story Docs to GitHub Pages only when tests run against public or synthetic fixtures. For runs containing sensitive data, keep the generated docs as a private CI artifact instead.

A flow is one user story: one actor reaching for one goal, named by a `flow-*` tag in the ALPS profile. Tag the transitions the actor passes on the way to the goal, including where the attempt fails; success and failure of the same goal are one flow, written as separate rows with the same `flow`. A row walks all of a flow or part of it and names every flow it walks; leave `flow` out of a row whose transitions belong to no flow. A tag that groups transitions by feature area is not a flow; give it another prefix, such as `feature-*`. The `story-docs` index lists each row under every flow it names, and the rows that name none at the end. Not to be confused with the Flow column of the index and story pages, which lists the pages one row passes through.

In `Stories.php`, specify only the ALPS flow tag ID (`'flow' => 'flow-checkout'` or a list of tags) and optional `'description'` — never hardcode ALPS URLs in tests. Legacy `'alps'` row keys are accepted for compatibility but ignored by `story-docs`; always use `--alps-url` to generate ALPS diagram links. On PHPUnit 11.5–13.5, accept extra metadata keys with `testStory(..., mixed ...$meta)`; on PHPUnit 10.5, declare explicit optional parameters (e.g. `string $description = '', string|array $flow = []`) to avoid variadic DataProvider deprecations. PHPUnit 10.5 passes the row values by position, so a row that sets `flow` must also set `description` before it:

```php
'checkout' => [
    'uri' => 'page://self/cart#link=self:doCheckout',
    'code' => 200,
    'path' => '/complete',
    'body' => ['status' => 'ordered'],
    'description' => 'Completes checkout from the cart.',
    'flow' => 'flow-checkout',
    'notes' => [
        'role' => 'Member',
        'help' => '[Checkout help](https://example.com/help/checkout)',
    ],
],
```

`'notes'` holds anything else a reader of the story page should know, such as the role the story runs as or a help page. It maps names to one-line Markdown strings, and `story-docs` lists them under **Notes** below the description. The test does not check them. When `testStory()` declares the metadata parameters explicitly instead of `...$meta`, also declare `array $notes = []` after `$flow`; otherwise a row with `notes` fails with "Unknown named parameter $notes". On PHPUnit 10.5, also set `description` and `flow` before `notes`. For a row with `files`, declare `array $files = []` after `$notes` and pass it to `assertStory()`; on PHPUnit 10.5, also set `description`, `flow` and `notes` before `files`.

When a `Stories` class also defines non-story DataProviders (such as error or upload fixtures), select the story provider method(s) explicitly with `--method=followable` (or comma-separated `--method=followable,persisted`).

| Option | Default | Description |
|---|---|---|
| `--out=<dir>` | `<projectRoot>/docs/stories` | Output directory for `index.md` and `<slug>.md` |
| `--stories=<file>` | `<projectRoot>/tests/Story/Stories.php` (if present) | DataProvider file supplying titles, `description`, `flow`, and `notes` |
| `--method=<name[,name]>` | *(all public static zero-arg methods)* | Explicit provider method(s) to load from `--stories` |
| `--golden=<dir>` | `<projectRoot>/tests/Story/golden` | Approved Semantic Log (`.stree.txt`) directory |
| `--http-log=<dir>` | `<projectRoot>/tests/Http/log/http` | Per-story API HTTP `.log` directory |
| `--html-log=<dir>` | `<projectRoot>/tests/Http/log/html` | Per-story HTML HTTP `.log` directory |
| `--screen-log=<dir>` | `<projectRoot>/tests/Http/log/screen` | Screenshots taken by `story-screens`, shown at the bottom of each story page (see below) |
| `--alps=<dir>` | `<projectRoot>` | Directory of `alps.svg`, `alps.html` and `alps.<flow>.svg`, shown as images, and of `alps.json`, which captions the screens and lists the transitions no story follows (see below) |
| `--alps-url=<template>` | *(none)* | ALPS diagram URL template with required `{flow}` placeholder |
| `--alps-embed` | *(off)* | Embed a filtered ALPS diagram `<iframe>` (`embed=1`) on each story page in place of the images (requires `--alps-url`) |
| `--source-url=<template>` | *(none)* | Link each page under **Flow** on a story page to its resource method, with `{path}` or `{file}` and optional `{line}` |

`--source-url` links each page to the method of its request, or of the last one when the story requests the page several times in a row, e.g. `onPost` when the story posts a form there. `{path}` is the file that declares the method, relative to the project root, `{file}` is its absolute path, and `{line}` is the line of the method. When the class has no such method, or gets it from `vendor/` or from outside the project, they point to the class instead:

```bash
vendor/bin/story-docs --source-url='https://github.com/acme/app/blob/main/{path}#L{line}'
vendor/bin/story-docs --source-url='phpstorm://open?file={file}&line={line}'
vendor/bin/story-docs --source-url='vscode://file/{file}:{line}'
```

The class of a page is `<namespace>Resource\<Scheme>\<Path>` for a `psr-4` namespace of `composer.json`. A page stays plain text when no such class exists or when another app served it (a host other than `self`). Editor links carry the absolute paths of your machine and github.com drops them, so keep the docs they are in local.

When using `--alps-embed` on GitHub Pages with an `asd` diagram that supports `?embed=1`, add the following listener to your layout (e.g. `docs/_layouts/default.html`) so embedded frames resize automatically to each diagram's height:

```html
<script>
addEventListener('message', (e) => {
  if (e.data?.type !== 'diagramResized' || typeof e.data.height !== 'number') return;
  for (const frame of document.querySelectorAll('iframe')) {
    if (frame.contentWindow === e.source) frame.style.height = e.data.height + 'px';
  }
});
</script>
```

`story-docs` shows the diagrams it finds in `--alps=<dir>` (by default the project root) as images, which github.com shows too, while it shows the `<iframe>` of `--alps-embed` as text:

- `alps.svg` at the top of `index.md`, linked to `alps.html` when it is there
- `alps.<flow>.svg` on the story pages of that flow, linked to its `--alps-url` page when given, unless `--alps-embed` embeds the diagram instead

github.com fits the images to the page; a layout of your own needs `img { max-width: 100%; height: auto; }` for that.

`asd` writes `alps.html` and `alps.svg` next to `alps.json`. The diagram of a flow needs `asd` 2.4 or later and its own name:

```bash
asd alps.json
asd -f svg alps.json
asd -f svg --tag flow-checkout -o alps.flow-checkout.svg alps.json
vendor/bin/story-docs --alps-url='https://example.github.io/app/alps.html?tag={flow}&tagOnly=1'
```

With `alps.json` there, the index ends with Unfollowed Transitions: the `safe`, `unsafe` and `idempotent` descriptors that no approved snapshot follows. Each `#link=` request follows its `self:` and `new:` links only when it ends at a response below 400; one that ends at 400 or more or in an exception follows none, and neither does a row without a snapshot.

`index.md` is plain GFM, so column widths come from your layout. To fit the index of a `--alps-url` run to the screen with a wider Story column and to shade the flow rows, add:

```css
.markdown-body table:has(a[title="ALPS Diagram"]) { display: table; table-layout: fixed; }
.markdown-body table:has(a[title="ALPS Diagram"]) th:first-child { width: 60%; }
.markdown-body table:has(a[title="ALPS Diagram"]) tr:has(> td:first-child > strong:first-child) { background: #f6f8fa; }
```

### Screen Log (`vendor/bin/story-screens`)

`vendor/bin/story-screens` takes a screenshot of each screen in the HTML logs with headless Chrome, and `story-docs` stacks them under **Screen Log** at the bottom of each story page, so that a reader can follow the screens a story passes through and what it achieves:

```bash
vendor/bin/phpunit tests/Story/
vendor/bin/story-screens
vendor/bin/story-docs
```

A screen is an HTML response that the story does not leave by following its `Location`. `story-screens` serves each logged page at its own URL, together with the files in `public/`, so that the pages get their CSS, fonts and images; it does not run the application. It writes `tests/Http/log/screen/<slug>/01.webp`, `02.webp`, … at 1280×900. `story-docs` copies them to `docs/stories/screens/<slug>/`.

Each screen is captioned with the `id` and `title` of the ALPS state it shows, and each step between two screens with the `id` of the link the story followed and its `title`. The states and titles are read from `alps.json` in `--alps=<dir>`, and each `id` it describes links to its descriptor in `alps.html` when that is there too. A screen whose state is not found is captioned with its path, and `story-docs` says so when there is no `alps.json`.

`story-screens` uses the Chrome of `CHROME_PATH`, else Google Chrome or Chromium where it is usually installed or on the `PATH`. Without Chrome it takes nothing and says so. When a story has a different number of screens than screenshots, `story-docs` leaves the Screen Log out of that page and says so. It cannot tell when the screens changed but their number did not, so run `story-screens` again whenever the HTML logs change.

| Option | Default | Description |
|---|---|---|
| `--html-log=<dir>` | `<projectRoot>/tests/Http/log/html` | Per-story HTML HTTP `.log` directory |
| `--screen-log=<dir>` | `<projectRoot>/tests/Http/log/screen` | Where to write `<slug>/<nn>.webp` |
| `--public=<dir>` | `<projectRoot>/public` | Directory served for the CSS, images and scripts of the pages |

## Golden Snapshots & `story-accept`

### Why Approval Testing (`story-accept`)?

When `newResource()` returns a `StoryResource`, `assertStory()` compares the rendered `stree` tree against the tracked golden file under `tests/Story/golden/<slug>.stree.txt`.

Instead of using an environment variable such as `UPDATE_GOLDEN=1` to mutate tracked files during a test run, BEAR.DevTools follows the **Approval Testing** workflow:

1. **Tests never modify tracked golden files.** On a missing golden or mismatch, PHPUnit writes the actual tree to `var/tmp/story-received/<slug>.stree.txt` and fails.
2. **No environment-variable branching in test code.** Tests stay deterministic and pure in local and CI runs.
3. **Explicit review before promotion.** You inspect the received snapshot (or diff) and promote only what you intend to accept with `vendor/bin/story-accept`.

When the story ends with another code, path or body than its row says, the failure shows that first and then how the tree differs from the golden. No received file is written for it, and one left by an earlier run is removed, so `story-accept` does not promote a story that ends wrong.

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
- `storyLog($dir)` — returns `<dir>/<slug>.log` (creating `<dir>` if needed) so `HttpResource::create()` writes one wire log file per story matching its golden `<slug>.stree.txt`.
- `projectRoot()` — walks up from the test file to the nearest `composer.json` by default; override if your test resides outside the project tree.
