<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function explode;
use function fclose;
use function filesize;
use function getenv;
use function is_dir;
use function is_executable;
use function is_file;
use function is_string;
use function microtime;
use function mkdir;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function usleep;

use const DIRECTORY_SEPARATOR;
use const PATH_SEPARATOR;
use const PHP_OS_FAMILY;

/**
 * Takes a screenshot of a page in headless Chrome
 *
 * @internal
 */
final class HeadlessChrome
{
    private const CHROME_PATH = 'CHROME_PATH';
    private const APPS = [
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        '/Applications/Chromium.app/Contents/MacOS/Chromium',
        'C:\Program Files\Google\Chrome\Application\chrome.exe',
        'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
    ];
    private const COMMANDS = ['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'];
    private const WINDOW_SIZE = '1280,900';

    /** Chrome can hang on a page instead of exiting */
    private const TIMEOUT_SECONDS = 30.0;

    public function __construct(
        private readonly string $binary,
        private readonly string $workDir,
    ) {
    }

    /** The Chrome of CHROME_PATH when it is set, else the first one installed in a known place or on the PATH */
    public static function find(string $workDir): self|null
    {
        $chromePath = getenv(self::CHROME_PATH);
        if (is_string($chromePath) && $chromePath !== '') {
            return is_executable($chromePath) ? new self($chromePath, $workDir) : null;
        }

        $binaries = self::APPS;
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            foreach (self::COMMANDS as $command) {
                $binaries[] = $dir . DIRECTORY_SEPARATOR . $command;
            }
        }

        foreach ($binaries as $binary) {
            if (is_file($binary) && is_executable($binary)) {
                return new self($binary, $workDir);
            }
        }

        return null;
    }

    /** Whether Chrome wrote the screenshot; it exits with 0 even when it did not */
    public function screenshot(string $url, string $file): bool
    {
        if (! is_dir($this->workDir)) {
            mkdir($this->workDir, 0700, true);
        }

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [
                $this->binary,
                '--headless=new',
                '--disable-gpu',
                '--hide-scrollbars',
                '--user-data-dir=' . $this->workDir . '/profile',
                '--window-size=' . self::WINDOW_SIZE,
                '--screenshot=' . $file,
                $url,
            ],
            [0 => ['pipe', 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
        );
        if ($process === false) {
            return false;
        }

        fclose($pipes[0]);
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;
        while (proc_get_status($process)['running'] && microtime(true) < $deadline) {
            usleep(50_000);
        }

        if (proc_get_status($process)['running']) {
            proc_terminate($process);
        }

        proc_close($process);

        return is_file($file) && filesize($file) > 0;
    }
}
