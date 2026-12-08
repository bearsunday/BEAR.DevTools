<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use BEAR\Dev\Http\Exception\HttpRequestException;
use BEAR\Resource\NullResourceObject;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Uri;

use function array_pop;
use function array_shift;
use function count;
use function end;
use function implode;
use function json_decode;
use function preg_match;
use function sprintf;

use const PHP_EOL;

/**
 * Create ResourceObject from curl output
 *
 * @internal
 */
final class CreateResponse
{
    /** @param array<string> $output */
    public function __invoke(Uri $uri, array $output): ResourceObject
    {
        $headers = $body = [];
        $status = $this->finalStatusLine($uri, $output);

        do {
            $line = array_shift($output);
            if ($line === null) {
                break;
            }

            $headers[] = $line;
        } while ($line !== '');

        do {
            $line = array_shift($output);
            if ($line === null) {
                break;
            }

            $body[] = $line;
        } while (true);

        $ro = new NullResourceObject();
        $ro->uri = $uri;
        $ro->code = $this->getCode($status);
        $ro->headers = $this->getHeaders($headers);
        $view = $this->getJsonView($body);
        $ro->body = (array) json_decode($view ?: '{}');
        $ro->view = $view;

        return $ro;
    }

    /**
     * Shift the output up to the final status line and return it.
     *
     * Interim 1xx responses (e.g. "100 Continue") are skipped; their blank line precedes the final status line.
     * 101 Switching Protocols is final for this connection, so it is kept.
     *
     * @param array<string> $output
     */
    private function finalStatusLine(Uri $uri, array &$output): string
    {
        $status = (string) array_shift($output);
        while (preg_match('#^HTTP/\S+\s+1(?!01\b)\d\d\b#', $status) === 1) {
            do {
                $line = array_shift($output);
            } while ($line !== null && $line !== '');

            $status = (string) array_shift($output);
        }

        if (preg_match('#^HTTP/\S+\s+\d{3}\b#', $status) !== 1) {
            throw new HttpRequestException(sprintf('%s: no HTTP status line in the response', (string) $uri));
        }

        return $status;
    }

    private function getCode(string $status): int
    {
        preg_match('#^HTTP/\S+\s+(\d{3})#', $status, $match);

        return (int) ($match[1] ?? 0);
    }

    /**
     * @param array<string> $headers
     *
     * @return array<string, string>
     */
    private function getHeaders(array $headers): array
    {
        $keyedHeader = [];
        array_pop($headers);
        foreach ($headers as $header) {
            if (preg_match('/^([^:]+):\s*(.*)$/', $header, $matched) !== 1) {
                // Skip malformed headers
                continue;
            }

            $keyedHeader[$matched[1]] = $matched[2];
        }

        return $keyedHeader;
    }

    /** @param array<string> $body */
    private function getJsonView(array $body): string
    {
        if (count($body) > 0 && end($body) === '') {
            array_pop($body);
        }

        $result = implode(PHP_EOL, $body);

        // If the result is empty, return a default JSON with method information
        if ($result === '') {
            return '{"method": "onGet"}';
        }

        return $result;
    }
}
