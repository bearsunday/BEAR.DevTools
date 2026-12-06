<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use BEAR\Dev\Http\Exception\LocalServerHostException;
use Koriym\PhpServer\PhpServer;

use function array_map;
use function fclose;
use function in_array;
use function sprintf;
use function stream_socket_get_name;
use function stream_socket_server;

/**
 * Allocates a unique free loopback host:port per owner and keeps built-in servers alive for this process.
 *
 * @internal
 */
final class LocalServerHost
{
    private const ATTEMPTS = 10;

    /** @var array<string, self> */
    private static array $taken = [];

    /** @var array<string, PhpServer> */
    private static array $servers = [];

    private function __construct(
        public readonly string $host,
    ) {
    }

    public static function for(string $owner): self
    {
        if (isset(self::$taken[$owner])) {
            return self::$taken[$owner];
        }

        $inUse = array_map(static fn (self $taken): string => $taken->host, self::$taken);
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            // Port 0 lets the OS pick a free port; it is released for the server to bind right after
            $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
            if ($socket === false) {
                throw new LocalServerHostException($error ?: 'Failed to open loopback socket');
            }

            $host = stream_socket_get_name($socket, false);
            fclose($socket);
            if ($host === false) {
                throw new LocalServerHostException('The loopback socket has no name');
            }

            // The OS may hand a released port out again, and another owner's server may not be up yet
            if (! in_array($host, $inUse, true)) {
                return self::$taken[$owner] = new self($host);
            }
        }

        throw new LocalServerHostException(
            sprintf('No loopback port for %s that this process has not given out already', $owner),
        );
    }

    /** Resolves `127.0.0.1:0` to a free loopback port and starts the server once per host and index. */
    public static function start(string $host, string $index): string
    {
        if ($host === '127.0.0.1:0') {
            $host = self::for($index)->host;
        }

        $id = $host . $index;
        if (! isset(self::$servers[$id])) {
            $server = new PhpServer($host, $index);
            $server->start();
            self::$servers[$id] = $server;
        }

        return $host;
    }
}
