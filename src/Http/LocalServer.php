<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use BEAR\Dev\Http\Exception\PhpErrorException;
use Koriym\PhpServer\PhpServer;

use function clearstatcache;
use function file_get_contents;
use function filesize;
use function implode;
use function preg_match_all;

use const PHP_EOL;

/**
 * A built-in server this process started and keeps alive, and the PHP errors in its log
 *
 * @internal
 */
final class LocalServer
{
    /** PHP errors go to the server log, where failOnPhpErrorsSince() looks for them */
    private const LOG_PHP_ERRORS = ['log_errors' => '1', 'error_log' => ''];

    /** The start of a server log line: the worker's pid with PHP_CLI_SERVER_WORKERS, then the asctime() timestamp */
    private const LOG_LINE = '(?:\[\d+\] )?\[[A-Z][a-z]{2} [A-Z][a-z]{2} [ \d]\d \d{2}:\d{2}:\d{2} \d{4}\] ';

    /** A warning, notice or fatal error the server logs, up to the next log line; deprecations are left out */
    private const PHP_ERROR = '/^' . self::LOG_LINE . '(PHP (?:Fatal error|Recoverable fatal error|Parse error|Warning|Notice):  [^\r\n]*+(?:[\r\n]++(?!' . self::LOG_LINE . ')[^\r\n]++)*+)/m';

    /** @var array<string, self> */
    private static array $servers = [];

    private function __construct(
        public readonly string $host,
        private readonly PhpServer $server,
    ) {
    }

    /** Resolves `127.0.0.1:0` to a free loopback port and starts the server once per host and index. */
    public static function start(string $host, string $index): self
    {
        if ($host === '127.0.0.1:0') {
            $host = LocalServerHost::for($index)->host;
        }

        $id = $host . $index;
        if (! isset(self::$servers[$id])) {
            $server = new PhpServer($host, $index, ini: self::LOG_PHP_ERRORS);
            $server->start();
            self::$servers[$id] = new self($host, $server);
        }

        return self::$servers[$id];
    }

    public function logSize(): int
    {
        $logFile = $this->server->getLogFile();
        clearstatcache(true, $logFile);

        return (int) filesize($logFile);
    }

    /** @throws PhpErrorException When the log has grown past $logSize with a PHP error; the message starts with $request. */
    public function failOnPhpErrorsSince(int $logSize, string $request): void
    {
        $log = (string) file_get_contents($this->server->getLogFile(), false, null, $logSize);
        preg_match_all(self::PHP_ERROR, $log, $matches);
        if ($matches[1] !== []) {
            throw new PhpErrorException(implode(PHP_EOL, [$request, ...$matches[1]]));
        }
    }
}
