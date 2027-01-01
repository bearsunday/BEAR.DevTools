# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

BEAR.DevTools is a development package for the BEAR.Sunday PHP framework that provides essential debugging and testing utilities. This package is designed to be installed as a development dependency and provides visual debugging interfaces and HTTP testing capabilities.

## Core Components

### 1. Halo Module - Visual Resource Inspector

The Halo module creates a visual debugging interface around HTML representations of BEAR.Sunday resources. This concept is inspired by the Seaside Smalltalk web framework.

**Key Features:**
- Visual frames around rendered resources
- Resource metadata display (status, representation, interceptors)
- Direct links to resource class and template editors
- Performance profiling integration
- Real-time resource state inspection

**Usage:**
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

### 2. HttpResource Client - HTTP Testing Utility

HttpResource provides an HTTP client that automatically starts a built-in PHP server for testing BEAR.Sunday applications.

**Key Features:**
- Automatic local server startup using koriym/php-server
- Full HTTP method support (GET, POST, PUT, DELETE, PATCH)
- Comprehensive request/response logging
- Curl command logging for reproducible tests
- Throws `HttpRequestException` when no HTTP response arrives (connection refused, timeout) instead of returning a fake 200
- Throws `PhpErrorException` when the server logs a PHP warning, notice or fatal error while answering (deprecations are not reported)
- Integration with BEAR.Sunday resource objects

**Usage:**
```php
use BEAR\Dev\Http\HttpResource;

$resource = new HttpResource('127.0.0.1:8099', '/path/to/index.php', '/path/to/curl.log');
$ro = $resource->get('/users');
$ro = $resource->post('/users', ['name' => 'John', 'email' => 'john@example.com']);
```

## Architecture

### Dependencies
- **Core**: PHP 8.2+, BEAR.Sunday framework components (bear/resource, ray/di, ray/aop)
- **HTTP Server**: koriym/php-server for built-in server functionality
- **Testing**: phpunit/phpunit (require-dev, `^10.5 || ^11.5 || ^12.5 || ^13.4`); an application chooses its own PHPUnit, and `AbstractWorkflowTest` works with any of those versions
- **Profiling**: XHProf integration (optional, via require-dev)

### File Structure
```
src/
├── Halo/           # Visual debugging interface
│   ├── HaloModule.php
│   ├── HaloRenderer.php     # Wraps each rendered resource in the Halo frame (internal)
│   ├── TemplateLocator.php  # Finds the template of a resource for the editor link (internal)
│   └── halo.css, halo.js  # Inlined into <head>; style and switch only Halo's own elements
├── Html/           # Link header rendering and HTML link auditing
│   ├── LinkHeaderModule.php
│   ├── LinkHeaderRenderer.php # Sends the links of a resource as a Link header (internal)
│   ├── HtmlLinkAuditor.php  # Warns about Link header links the HTML has no link or form for (internal)
│   ├── HtmlAffordance.php   # The links and forms of an HTML page, with the fields each form sends (internal)
│   └── HtmlTagScanner.php   # Comment-aware tag scanner and attribute tokenizer (internal)
├── Http/           # HTTP testing utilities
│   ├── HttpResource.php
│   ├── CreateResponse.php   # Builds a ResourceObject from curl output (internal)
│   ├── CurlCommand.php      # The curl command a request is logged as, secret header values hidden (internal)
│   ├── HrefExtractor.php    # Resolves a link rel from HAL, semantic HTML or a Link header (internal)
│   ├── LinkFollower.php     # Follows the links of a `#link=` fragment over HTTP (internal)
│   ├── LocalServer.php      # Starts and keeps the built-in servers, and finds the PHP errors in their logs (internal)
│   ├── LocalServerHost.php  # Allocates a free loopback host:port (internal)
│   ├── MultipartForm.php    # multipart/form-data fields of a query that carries a file (internal)
│   ├── AbstractWorkflowTest.php
│   └── Exception/           # HalLinkNotFoundException, HttpRequestException, LocalServerHostException, PhpErrorException
├── Story/          # URI-driven link story testing and golden semantic log snapshots
│   ├── AbstractStoryTest.php  # Base test class with assertStory(), assertEnd(), and storyLog()
│   ├── StoryResource.php      # In-process ResourceInterface with a per-process Ray.Di tmp dir
│   ├── Exception/             # InvalidStoryNameException, StoryException
│   └── Internal/
│       ├── AlpsDiagrams.php       # The asd diagrams in the --alps directory, as URLs from the story pages (internal)
│       ├── AlpsProfile.php        # The titles, types and return states of the descriptors in alps.json (internal)
│       ├── DeclaredClasses.php    # Extracts declared class names from a PHP file via tokenizer (internal)
│       ├── FollowedLinks.php      # The rels of the link chains in a golden that end below 400 (internal)
│       ├── GoldenFiles.php        # Manages golden/received *.stree.txt files and log slugs (internal)
│       ├── GoldenTree.php         # Compares the tree of a story with its golden, also when the end is wrong (internal)
│       ├── HeadlessChrome.php     # Screenshots a page with headless Chrome for story-screens (internal)
│       ├── HtmlLogScreens.php     # The screens of an HTML log: HTML responses the story does not redirect from (internal)
│       ├── PageIdentity.php       # When two requests show one page of a Flow (internal)
│       ├── ScreenLog.php          # Copies the screenshots of a story next to its page and captions them (internal)
│       ├── ScreenLogRenderer.php  # Renders the Screen Log section of a story page (internal)
│       ├── screen-router.php      # Router story-screens serves a logged page and public/ with (internal)
│       ├── SourceUrl.php          # The --source-url link of the resource method a request runs (internal)
│       ├── StoryDocs.php          # Orchestrates docs/stories/index.md + <slug>.md generation (internal)
│       ├── StoryFlow.php          # The pages a story passes through, one Markdown line each (internal)
│       ├── StoryIndexRenderer.php # Renders docs/stories/index.md (internal)
│       ├── StoryLoader.php        # Loads Stories.php DataProvider metadata for story-docs (internal)
│       ├── StoryModule.php        # Wraps an app module with DeclaredMethodLinker and ResourceObservationModule (internal)
│       ├── StoryPageRenderer.php  # Renders per-story <slug>.md pages (internal)
│       └── StoryTree.php          # Pure stree renderer and stabilizer for flushed LogJson (internal)
├── DeclaredLinks.php        # The links a #[Link] declares and the requests they make (internal)
├── DeclaredMethodLinker.php # Linker a test binds: follows each link with its declared method
├── DevInvoker.php           # Development-specific resource invoker (internal)
├── LocationFollower.php     # Follows the Location of a 303 or 201, in process and over HTTP (internal)
├── QueryMerger.php          # Query parameter handling (internal)
├── Types.php                # Psalm type aliases
└── Uri.php                  # URI utilities (internal)

src-deprecated/     # Legacy components for backward compatibility
template/          # Test templates and examples
tests/            # Comprehensive test suite
```

## Integration with BEAR.Sunday

BEAR.DevTools integrates seamlessly with the BEAR.Sunday ecosystem:

1. **Resource-Oriented**: Works with BEAR.Sunday's resource-oriented architecture
2. **Dependency Injection**: Uses Ray.Di for dependency injection
3. **AOP Integration**: Leverages AOP interceptors for debugging
4. **HAL+JSON**: Supports hypermedia API development and testing
5. **Context-Aware**: Works with different application contexts (dev, test, etc.)

## Development Commands

### Testing
```bash
# Run all tests
./vendor/bin/phpunit

# Run tests with coverage
php -dzend_extension=xdebug.so ./vendor/bin/phpunit --coverage-text --coverage-html=build/coverage

# Run HTTP workflow tests specifically
./vendor/bin/phpunit tests/Http/WorkflowTest.php
```

### Code Quality
```bash
# Static analysis
./vendor/bin/phpstan analyse -c phpstan.neon
psalm --show-info=true

# Code style
./vendor/bin/phpcs --standard=./phpcs.xml src tests
./vendor/bin/phpcbf src tests  # Fix automatically
```

### Development Workflow

When working on this package:

1. **Testing HTTP Features**: Use the HttpResource class to test server startup and HTTP client functionality
2. **Halo Development**: Test visual debugging features in a BEAR.Sunday application context
3. **Dependency Updates**: Ensure compatibility with all supported BEAR.Sunday and PHPUnit versions
4. **XHProf Integration**: Test profiling features when XHProf extension is available

### Common Issues and Solutions

1. **Server Startup**: HttpResource automatically manages PHP server lifecycle using koriym/php-server
2. **Port Conflicts**: Use different ports for concurrent testing (default: varies by test)
3. **Log File Permissions**: Ensure write permissions for HTTP access log files
4. **XHProf Dependency**: XHProf is optional (require-dev) - tests should handle its absence gracefully

## Testing Patterns

### HTTP Workflow Testing
```php
class WorkflowTest extends TestCase
{
    protected ResourceInterface $resource;
    
    public function testUserCreationWorkflow(): void
    {
        // Test resource access
        $index = $this->resource->get('/');
        $this->assertSame(200, $index->code);
        
        // Follow HAL links
        $usersLink = json_decode((string) $index)->_links->users->href;
        $users = $this->resource->get($usersLink);
        
        // Test resource creation
        $postLink = json_decode((string) $users)->_links->{'create-user'}->href;
        $newUser = $this->resource->post($postLink, ['name' => 'Test User']);
        $this->assertSame(201, $newUser->code);
    }
}
```

## Best Practices

1. **Development Only**: This package should only be used in development/testing contexts
2. **Server Management**: HttpResource handles server lifecycle - don't manually manage PHP servers
3. **Log Files**: Configure appropriate locations for HTTP access logs
4. **Compatibility**: Maintain support for PHP 8.2+ and all current BEAR.Sunday versions
5. **XHProf Optional**: All profiling features should work without XHProf extension

## Release Process

When preparing releases:

1. Update CHANGELOG.md with version-specific changes
2. Ensure all tests pass with latest dependencies
3. Verify the CI matrix (PHP 8.2–8.5 and Windows) passes
4. Update documentation examples if API changes
5. Test XHProf integration when available