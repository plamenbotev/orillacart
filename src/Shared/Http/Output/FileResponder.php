<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Output;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** Answers that are no JSON: a plain text, or a file for the browser to save. */
final readonly class FileResponder
{
    /** A header that asks the REST bridge to send the body as it is, not as JSON. The bridge takes it off before the answer leaves. */
    public const string AS_IS = 'X-OrillaCart-As-Is';

    /** The kinds a file is sent as, by the end of its name; any other is bytes. None is a page or a script. */
    private const array TYPES = [
        'csv' => 'text/csv; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8',
        'ics' => 'text/calendar; charset=utf-8',
        'json' => 'application/json',
        'xml' => 'application/xml',
        'pdf' => 'application/pdf',
        'zip' => 'application/zip',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    public function text(string $text, int $status = 200): ResponseInterface
    {
        return $this->asIs($text, $status, ['Content-Type' => self::TYPES['txt'], 'X-Content-Type-Options' => 'nosniff']);
    }

    public function file(string $contents, string $name): ResponseInterface
    {
        return $this->asIs($contents, 200, self::headers($name, self::TYPES[strtolower(pathinfo($name, \PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    }

    /**
     * What the browser is told of a file: its type, to save it, never to sniff or run it.
     *
     * @return array<string, string>
     */
    public static function headers(string $name, string $type): array
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);

        return [
            'Content-Type' => $type,
            'Content-Disposition' => \sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $ascii === '' ? 'file' : $ascii, rawurlencode($name)),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
    }

    /** @param array<string, string> $headers */
    private function asIs(string $body, int $status, array $headers): ResponseInterface
    {
        $response = $this->responses->createResponse($status)->withHeader(self::AS_IS, '1')->withBody($this->streams->createStream($body));
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
