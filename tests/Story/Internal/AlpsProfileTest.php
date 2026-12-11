<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use PHPUnit\Framework\TestCase;

use function file_put_contents;
use function json_encode;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const JSON_THROW_ON_ERROR;

final class AlpsProfileTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'alps');
        file_put_contents($this->file, json_encode([
            'alps' => [
                'descriptor' => [
                    [
                        'id' => 'Top',
                        'title' => 'Top page',
                        'descriptor' => [
                            ['href' => '#goContact'],
                            ['id' => 'goContact', 'type' => 'safe', 'rt' => '#Contact', 'title' => 'See the contact form'],
                        ],
                    ],
                    ['id' => 'Contact', 'title' => 'Contact form'],
                    ['id' => 'doSubmit', 'type' => 'unsafe', 'rt' => 'Done'],
                    ['id' => 'doUpdate', 'type' => 'idempotent'],
                    ['id' => 'Contact', 'title' => 'Shadowed'],
                    ['id' => '123', 'type' => 'safe'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testTitlesOfNestedDescriptors(): void
    {
        $alps = new AlpsProfile($this->file);

        $this->assertSame('Top page', $alps->title('Top'));
        $this->assertSame('See the contact form', $alps->title('goContact'));
        $this->assertSame('Contact form', $alps->title('Contact'));
        $this->assertNull($alps->title('doSubmit'));
        $this->assertNull($alps->title('unknown'));
    }

    public function testDescribesTheIdsOfItsDescriptors(): void
    {
        $alps = new AlpsProfile($this->file);

        $this->assertTrue($alps->describes('Top'));
        $this->assertTrue($alps->describes('goContact'));
        $this->assertTrue($alps->describes('doSubmit'));
        $this->assertFalse($alps->describes('Done'));
    }

    public function testReturnStateIsTheRtWithoutItsHash(): void
    {
        $alps = new AlpsProfile($this->file);

        $this->assertSame('Contact', $alps->returnState('goContact'));
        $this->assertSame('Done', $alps->returnState('doSubmit'));
        $this->assertNull($alps->returnState('Top'));
    }

    public function testTransitionsAreTheSafeUnsafeAndIdempotentDescriptors(): void
    {
        $this->assertSame(['goContact', 'doSubmit', 'doUpdate', '123'], (new AlpsProfile($this->file))->transitions());
    }

    public function testMissingProfileHasNoDescriptors(): void
    {
        $alps = new AlpsProfile($this->file . '.missing');

        $this->assertFalse($alps->describes('Top'));
        $this->assertNull($alps->title('Top'));
        $this->assertNull($alps->returnState('goContact'));
        $this->assertSame([], $alps->transitions());
    }
}
