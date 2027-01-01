# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0.html),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed
- When the code, the path or the body of a story is not the expected one, `assertStory()` with a `StoryResource` also shows how its tree differs from the golden, so the failure names the step that went wrong. It leaves no received file then, because `story-accept` would accept the wrong story.
- `story-docs` reads `alps.json` and its diagrams from the project root by default. A project that keeps them in `docs/` passes `--alps=docs`.

## [1.12.0] - 2026-12-17

### Changed
- Accepts `bear/event-sourcing` ^0.5 as well as ^0.4. In 0.5, `DevObservationModule` takes the installing context module, `new DevObservationModule($dir, $this)`; an application that installs it should require `bear/event-sourcing` itself, `^0.4` to keep the old constructor.

## [1.11.1] - 2026-12-17

### Fixed
- `story-docs` reads a story row that has `files`. It stopped with `Unknown story metadata key "files"`.
- The templates in `template/tests/Story/` pass the row's `files` to `assertStory()`. A test copied from them needs the same change to send the file.

## [1.11.0] - 2026-12-17

### Added
- `assertStory()` takes a `files` argument (field name => file path, relative to the project root), so a story can follow a link that uploads a file. The file goes with the first link that posts: in `$_FILES` in process, as multipart over HTTP.

### Fixed
- The package archive leaves out the `xhprof_html` symlink. It pointed into the dev-only `xhprof/xhprof`, so an installed copy was a broken link that stopped a phar build of the app. A source install (`--prefer-source`) still has the link.

## [1.10.0] - 2026-12-15

### Changed
- A `#link=` chain over HTTP finds the rel of a `text/html` response only in its HTML, not in its `Link` header. A story that passed only through the `Link` header now fails: add the link or form to the page, or walk the story through the page that shows it.
- `HttpResource` throws `PhpErrorException` when the server logs a PHP warning, notice or fatal error while answering a request; deprecations are not reported. A test that passed with such an error in the response now fails until the error is fixed.
- Requires koriym/php-server 1.3.
- Allows koriym/semantic-logger 0.12 (`^0.11.1 || ^0.12`).

## [1.9.0] - 2026-12-11

### Added
- `vendor/bin/story-docs` ends the index with the transitions of `alps.json` that no approved snapshot follows.

## [1.8.1] - 2026-12-10

### Changed
- `vendor/bin/story-screens` writes the screenshots as WebP (`<nn>.webp`), about a tenth of the size of PNG.

## [1.8.0] - 2026-12-10

### Added
- `vendor/bin/story-docs` shows the ALPS diagrams in `docs/` as images: `alps.svg` at the top of the index, linked to `alps.html`, and `alps.<flow>.svg` on the story pages of each flow. `--alps=<dir>` reads them from another directory.
- A story row in `Stories.php` accepts `notes`, a map of names to one-line Markdown strings, which `vendor/bin/story-docs` lists on the story page. If `testStory()` declares the metadata parameters explicitly instead of `...$meta`, add `array $notes = []` after `$flow`.
- `vendor/bin/story-screens` takes a screenshot of each screen in the HTML logs with headless Chrome, and `vendor/bin/story-docs` shows them at the bottom of each story page, captioned with their ALPS states and the links between them; each one that `alps.json` describes links to its descriptor in `alps.html`. Without Chrome it takes nothing; set `CHROME_PATH` when Chrome is not found.

### Fixed
- Requires koriym/php-server 1.2. With an older version, the built-in server that `HttpResource` and `vendor/bin/story-screens` start stops answering after several hundred requests (about 40 screenshots).

## [1.7.0] - 2026-12-08

### Added
- Story testing: list stories in a `Stories` DataProvider and extend `AbstractStoryTest`. `assertStory()` follows the `#link=` links of a URI and compares its Semantic Log with an approved golden snapshot in `tests/Story/golden/`; the same stories run in process with `StoryResource` and over HTTP with `HttpResource`.
- `vendor/bin/story-accept` promotes reviewed snapshots into `tests/Story/golden/`.
- `vendor/bin/story-docs` generates Markdown Story Docs (`docs/stories/`) from the stories, golden snapshots and HTTP logs. `--alps-url` links each flow to its ALPS diagram, `--alps-embed` embeds the diagram on each story page, and `--source-url` links each page of a flow to its resource method on GitHub or in an editor.
- `HttpResource::create()` starts a built-in server on a free port, and `AbstractStoryTest::storyLog()` gives each story its own HTTP log file.

### Changed
- Requires ext-mbstring, ext-tokenizer, bear/package (moved from require-dev), bear/event-sourcing, koriym/semantic-logger and ray/di 2.19.
- Marked `DevInvoker`, `QueryMerger`, `Uri`, `Halo\HaloRenderer`, `Halo\TemplateLocator`, `Html\HtmlAffordance`, `Html\HtmlLinkAuditor`, `Html\LinkHeaderRenderer`, `Html\ErrorLogHtmlLinkAuditLogger`, `Http\CreateResponse` and `Http\HrefExtractor` as `@internal`; applications use them through `HaloModule`, `LinkHeaderModule` and `HttpResource`.

### Fixed
- Halo puts its frame right after a `<body>` tag that has attributes, such as `<body class="...">`.
- `HaloModule` accepts a module that is already built, such as `new HaloModule(new AppModule())`.
- Halo no longer loads Bootstrap, jQuery or glyphicons from a CDN; its own inline CSS styles only the Halo frame and toolbar, so the page keeps its own styles.

## [1.6.1] - 2026-12-01

### Fixed
- `HttpResource` lets the query argument win over the query of the URI, as the resource client does in process.
- `HttpResource` sends the name and value of a form's first submit button with the form, as a browser does on Enter, so a `_method` on that button throws `LinkException` and `HtmlLinkAuditor` reports it as `method-override`.

## [1.6.0] - 2026-11-27

### Added
- `DeclaredMethodLinker`: bind it for `LinkerInterface` in a test to follow `#link=` links with the method each `#[Link]` declares, and the `Location` of a 303 or 201.
- `HttpResource` follows `#link=` links over HTTP, so one workflow test runs in process and against a server. It keeps cookies between requests, takes headers to send with every request, and sends a `FileUpload` as multipart.

### Changed
- Requires bear/resource 1.37.
- `HtmlLinkAuditor` expects a `#[Link]` that is not GET to be a POST form and reports a `_method` override; an existing audit may report new findings.
- `HttpResource` rejects a path that does not start with a single `/`.

## [1.5.0] - 2026-11-11

### Fixed
- `HtmlLinkAuditor` reported every link as `target-missing` when the HTML contained more than one `<a>`/`<area>`/`<link>`/`<form>` tag
- `HtmlLinkAuditor` could not read single-quoted or unquoted attribute values (e.g. `class='goNext'`)
- `CreateResponse` split header lines at the last `": "` instead of the first, corrupting values such as `Link: </next>; title="Step: 2"`. Headers without a space after the colon or with an empty value are now kept instead of dropped
- `HtmlLinkAuditor` and `HrefExtractor` read `data-href` (or any `*-href`/`*-class`/`*-rel`) as the real attribute, and treated links inside HTML comments as rendered affordances. Comments and tags are now scanned in one pass (new internal `HtmlTagScanner`) following the HTML tokenizer (`<!-->`, `<!--->`, `--!>` and unclosed comments), so a `<!--` or `>` inside a quoted attribute value no longer hides the rest of the page or truncates the tag
- `HtmlLinkAuditor` and `HrefExtractor` read `href=`/`class=`/`rel=` text inside another attribute's value (e.g. `title="see href=/x"`), and `:href`/`xlink:href`, as the real attribute. Attributes are now tokenized into a name/value map following the HTML tokenizer (first duplicate wins, a quote inside an unquoted value is part of the value)
- `CreateResponse` read an interim `HTTP/1.1 100 Continue` as the final status; interim 1xx responses are now skipped, and `HttpResource` no longer sends `Expect: 100-continue`
- `DevInvoker` restarted the XHProf profile on every embedded request, cutting the outer profile short, and left XHProf enabled when a resource threw. Only the outermost request is profiled now, timing headers are set even when the resource throws, and a failure to save the profile is logged with `error_log()` instead of replacing the request's result
- `HttpResource` crashed (fatal error, or `ValueError` on PHP 8.4+) while building the logged curl command when the request body or URL was longer than the platform command line limit (about 8 KB on Windows, 1 MiB on macOS), because `escapeshellarg()` rejects such arguments; arguments over 8000 bytes are now logged as their size instead
- `HaloRenderer` returned the view without the dev tools CSS/JS (only `$ro->view` had them), and printed the resource URI, State tab, file paths and profile id without HTML escaping. Interceptors are now listed for every method, not only `onGet`

### Changed
- `HttpResource` throws the new `BEAR\Dev\Http\Exception\HttpRequestException` when no HTTP response arrives (connection refused, timeout) instead of returning a fake `200` response (also when the output has no HTTP status line), and sets a 10 s connect timeout. There is no total timeout, so a slow response or a server paused in a debugger is still waited for
- devtools no longer requires PHPUnit; an application chooses its own PHPUnit version, and `AbstractWorkflowTest` works with PHPUnit 10.5 to 13.4. An application that got PHPUnit only through devtools adds `phpunit/phpunit` to its own `require-dev`
- Raises the `ray/aop` and `ray/di` floors to 2.18, which `bear/resource` 1.31 already required; what an application resolves does not change

## [1.4.0] - 2026-06-15

### Added
- `AbstractWorkflowTest::linkHref()` resolves a HAL/Resource link relation to a URI without issuing a request, for unsafe transitions (POST/PUT/DELETE) that must choose the HTTP method explicitly
- `AbstractWorkflowTest::bodyString()` returns a body value asserted to be a string

### Changed
- Replaced the `WorkflowTestTrait` trait with the `AbstractWorkflowTest` base class. A concrete workflow test now extends `AbstractWorkflowTest` and writes the scenario once against `ResourceInterface`; an HTTP workflow test extends that concrete test and overrides only `newResource()`, proving the same rel-driven scenario across in-process and HTTP transports
- Moved `phpunit/phpunit` from `require-dev` to `require`, since the package ships `AbstractWorkflowTest` as a public test base class

### Fixed
- `HrefExtractor` now `preg_quote()`s relation/attribute names before building patterns, corrects attribute and `Link` header value extraction, and relaxes the `preg_match_all` result check so multiple link elements are scanned

### BC Break
- `WorkflowTestTrait` (added in 1.3.0) has been removed. Replace `use BEAR\Dev\Http\WorkflowTestTrait;` with `extends BEAR\Dev\Http\AbstractWorkflowTest`. The helper method set is unchanged, plus the new `linkHref()` and `bodyString()`

## [1.3.0] - 2026-06-06

### Added
- `HttpResource::href()` follows a HAL `_links` relation with a `GET` request, throwing `HalLinkNotFoundException` when the relation or its `href` is missing
- `AbstractWorkflowTest` for transport-agnostic hypermedia workflow tests (`follow()`, `linkHref()`, `followLocation()`, `bodyValue()`, `bodyString()`, `header()`); the same scenario can run in-process and over HTTP by overriding `newResource()`
- Per-test HTTP access logs: pass a log directory to `HttpResource` to write one `<test-name>.log` per test method
- PHP 8.5 support

### Changed
- Raised the minimum PHP version to 8.2
- Bumped the `bear/resource` requirement to `^1.31`
- Keep `phpunit/phpunit` in `require`, since the package ships `AbstractWorkflowTest` as a public test base class
- Modernized the codebase for PHP 8.2+ (constructor property promotion, readonly properties)
- Moved `src-deprecated/` from autoload to autoload-dev

### Fixed
- Harden `HrefExtractor` attribute parsing and semantic HTML link discovery

### Removed
- Unused dependencies: `ext-filter`, `psr/log`, `symfony/process`

## [1.2.2] - 2025-12-30

### Changed
- `HttpResource` now uses the native cURL extension instead of shell `exec()`, fixing payloads that contain shell metacharacters

### Added
- `ext-curl` requirement

## [1.2.1] - 2025-08-09

### Added
- Support for aura/sql v6 for PHP 8.4 compatibility

### Changed
- Moved `xhprof/xhprof` from `require` to `require-dev` to make profiling optional for consuming projects
- Keep `ext-xhprof` as suggest for performance profiling extension

### Fixed
- HttpResource class loading issues with aura/sql dependency resolution
