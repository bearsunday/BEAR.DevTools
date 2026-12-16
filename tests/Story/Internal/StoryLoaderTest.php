<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\AbstractStoryTest;
use BEAR\Dev\Story\Exception\StoryException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use SplFileInfo;

use function array_keys;
use function array_slice;
use function bin2hex;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;
use function var_export;

final class StoryLoaderTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-loader-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if ($this->tempDir === '' || ! is_dir($this->tempDir)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->tempDir);
    }

    public function testLoadsValidStoriesWithDescriptionAndFlows(): void
    {
        $class = 'LoadedStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'create item' => [
                        'uri' => 'page://self/form#link=self:doCreate',
                        'code' => 200,
                        'path' => '/item',
                        'body' => ['id' => 5],
                        'description' => 'Creates a new item.',
                        'flow' => 'flow-create',
                    ],
                    'checkout chain' => [
                        'uri' => 'page://self/cart#link=self:doCheckout',
                        'code' => 200,
                        'path' => '/done',
                        'body' => [],
                        'flow' => ['flow-cart', 'flow-checkout'],
                    ],
                ];
            }
        PHP);

        $stories = StoryLoader::load($file);

        $this->assertArrayHasKey('create-item', $stories);
        $this->assertSame('Creates a new item.', $stories['create-item']['description']);
        $this->assertSame(['flow-create'], $stories['create-item']['flows']);
        $this->assertSame(['flow-cart', 'flow-checkout'], $stories['checkout-chain']['flows']);
    }

    public function testRejectsUnknownMetadataKeyTypo(): void
    {
        $class = 'TypoStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'bad meta' => [
                        'uri' => 'page://self/form',
                        'code' => 200,
                        'path' => '/form',
                        'body' => [],
                        'flwo' => 'flow-typo',
                    ],
                ];
            }
        PHP);

        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('Unknown story metadata key "flwo"');

        StoryLoader::load($file);
    }

    public function testLoadsStoryWithFiles(): void
    {
        $class = 'FilesStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'attach receipt' => [
                        'uri' => 'page://self/request#link=self:doAttach',
                        'code' => 200,
                        'path' => '/request',
                        'body' => [],
                        'files' => ['attachment' => 'tests/fixtures/receipt.pdf'],
                        'flow' => 'flow-attach',
                    ],
                ];
            }
        PHP);

        $stories = StoryLoader::load($file);

        $this->assertSame(['flow-attach'], $stories['attach-receipt']['flows']);
    }

    /** A row holds the arguments of assertStory(), so story-docs must read every one of them. */
    public function testLoadsEveryArgumentOfAssertStory(): void
    {
        $arguments = '';
        foreach (array_slice((new ReflectionMethod(AbstractStoryTest::class, 'assertStory'))->getParameters(), 3) as $param) {
            $arguments .= var_export($param->getName(), true) . ' => ' . var_export($param->getDefaultValue(), true) . ",\n";
        }

        $class = 'ArgumentStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<PHP
            public static function followable(): array
            {
                return [
                    'every argument' => [
                        'uri' => 'page://self/form#link=self:doPost',
                        'code' => 200,
                        'path' => '/form',
                        {$arguments}
                    ],
                ];
            }
        PHP);

        $this->assertArrayHasKey('every-argument', StoryLoader::load($file));
    }

    public function testLoadsNotes(): void
    {
        $class = 'NotesStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'guest adds to cart' => [
                        'uri' => 'page://self/cart#link=self:doAdd',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                        'notes' => ['role' => 'Guest', 'help' => '[Cart help](https://example.test/help/cart)'],
                    ],
                    'no notes' => [
                        'uri' => 'page://self/cart',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                    ],
                ];
            }
        PHP);

        $stories = StoryLoader::load($file);

        $this->assertSame(['role' => 'Guest', 'help' => '[Cart help](https://example.test/help/cart)'], $stories['guest-adds-to-cart']['notes']);
        $this->assertSame([], $stories['no-notes']['notes']);
    }

    /** @return array<string, array{string}> */
    public static function invalidNotes(): array
    {
        return [
            'a string' => ["'Guest'"],
            'a list' => ["['Guest']"],
            'a value that is not a string' => ["['retries' => 3]"],
            'a value on two lines' => ['[\'help\' => "one\ntwo"]'],
            'a value with a carriage return' => ['[\'help\' => "one\rtwo"]'],
        ];
    }

    #[DataProvider('invalidNotes')]
    public function testRejectsNotesThatAreNotOneLineStringsKeyedByName(string $notes): void
    {
        $class = 'BadNotesStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<PHP
            public static function followable(): array
            {
                return [
                    'bad notes' => [
                        'uri' => 'page://self/cart',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                        'notes' => {$notes},
                    ],
                ];
            }
        PHP);

        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('Story "bad notes" in BEAR\\Dev\\Story\\Fixture\\' . $class . '::followable must have notes as one-line string values keyed by name.');

        StoryLoader::load($file);
    }

    public function testRejectsWrongRequiredKeyOrder(): void
    {
        $class = 'BadOrderStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'bad order' => [
                        'code' => 200,
                        'uri' => 'page://self/form',
                        'path' => '/form',
                        'body' => [],
                    ],
                ];
            }
        PHP);

        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('must start with keys uri, code, path, body in order');

        StoryLoader::load($file);
    }

    public function testRejectsConflictingDuplicateStories(): void
    {
        $class = 'DupStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function first(): array
            {
                return [
                    'same story' => [
                        'uri' => 'page://self/a',
                        'code' => 200,
                        'path' => '/a',
                        'body' => [],
                    ],
                ];
            }

            public static function second(): array
            {
                return [
                    'same story' => [
                        'uri' => 'page://self/b',
                        'code' => 200,
                        'path' => '/b',
                        'body' => [],
                    ],
                ];
            }
        PHP);

        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('Conflicting duplicate story "same story"');

        StoryLoader::load($file);
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('Stories file not found');

        StoryLoader::load($this->tempDir . '/missing.php');
    }

    public function testIgnoresPrivateStaticAndPublicInstanceMethods(): void
    {
        $class = 'VisibilityStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'home' => [
                        'uri' => 'page://self/home',
                        'code' => 200,
                        'path' => '/home',
                        'body' => [],
                    ],
                ];
            }

            private static function helper(): array
            {
                return [
                    'private' => ['uri' => 'page://self/private', 'exception' => 'Bad'],
                ];
            }

            public function instanceMethod(): array
            {
                return [
                    'instance' => ['uri' => 'page://self/instance', 'exception' => 'Bad'],
                ];
            }
        PHP);

        $stories = StoryLoader::load($file);

        $this->assertSame(['home'], array_keys($stories));
    }

    public function testLoadsOnlySelectedProviderMethods(): void
    {
        $class = 'SelectiveStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [
                    'guest browse' => [
                        'uri' => 'page://self/products',
                        'code' => 200,
                        'path' => '/products',
                        'body' => [],
                    ],
                ];
            }

            public static function unfollowable(): array
            {
                return [
                    'missing link' => [
                        'uri' => 'page://self/index#link=self:missing',
                        'exception' => 'LinkRelException',
                    ],
                ];
            }
        PHP);

        $stories = StoryLoader::load($file, ['followable']);

        $this->assertSame(['guest-browse'], array_keys($stories));
    }

    public function testRejectsUnknownRequestedProviderMethod(): void
    {
        $class = 'MissingMethodStories_' . bin2hex(random_bytes(4));
        $file = $this->writeStoriesFile($class, <<<'PHP'
            public static function followable(): array
            {
                return [];
            }
        PHP);

        $this->expectException(StoryException::class);
        $this->expectExceptionMessage('Story provider method "nope" not found');

        StoryLoader::load($file, ['nope']);
    }

    private function writeStoriesFile(string $className, string $body): string
    {
        $file = $this->tempDir . '/' . $className . '.php';
        $code = "<?php\n\ndeclare(strict_types=1);\n\nnamespace BEAR\\Dev\\Story\\Fixture;\n\nfinal class {$className}\n{\n{$body}\n}\n";
        file_put_contents($file, $code);

        return $file;
    }
}
