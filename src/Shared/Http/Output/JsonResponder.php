<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Output;

use OrillaCart\Shared\Security\ShownRights;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Turns result and view DTOs into JSON responses. Entities never reach it: actions pass what a use case returned.
 */
final readonly class JsonResponder
{
    /**
     * A header that asks the REST bridge to keep the answer's JSON objects as objects, so that {} stays {} where a
     * protocol needs it (MCP). The bridge takes it off before the answer leaves.
     */
    public const string KEEP_OBJECTS = 'X-OrillaCart-Keep-Objects';

    /**
     * A header that names the rights the answer's views need (#[Shows]), for the kernel to refuse the answer to a
     * member of staff without them, whichever route made it. The kernel takes it off before the answer leaves.
     */
    public const string SHOWS = 'X-OrillaCart-Shows';

    public function __construct(
        private NormalizerInterface $normalizer,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    /**
     * @param object|list<object>|array<string, mixed>|null $data
     * @param list<string>                                  $groups serialization groups; empty means every property
     */
    public function ok(object|array|null $data, int $status = 200, array $groups = []): ResponseInterface
    {
        $context = $groups === [] ? [] : [AbstractNormalizer::GROUPS => $groups];

        $response = $this->json($this->normalizer->normalize($data, 'json', $context), $status);
        $rights = ShownRights::of($data);

        return $rights === [] ? $response : $response->withHeader(self::SHOWS, implode(',', $rights));
    }

    /**
     * A view as the answer's JSON holds it, for an error's details or a part of an answer written as given: the same
     * normalizing ok() does. It keeps the rights the view needs (#[Shows]), so the answer it goes into names them.
     *
     * @param object|list<object>|array<string, mixed> $data
     */
    public function normalized(object|array $data): NormalizedView
    {
        return new NormalizedView($this->normalizer->normalize($data, 'json'), ShownRights::of($data));
    }

    public function noContent(): ResponseInterface
    {
        return $this->responses->createResponse(204);
    }

    /**
     * The error shape WordPress uses for REST errors, so admin screens handle both alike. Its details are held to
     * the rights of the views in them as an answer is (PLAN 1165): the record that conflicted is a view too.
     *
     * @param array<string, mixed> $details
     */
    public function error(int $status, string $code, string $message, array $details = []): ResponseInterface
    {
        $response = $this->json(['code' => $code, 'message' => $message, 'data' => ['status' => $status] + $details], $status);
        $rights = ShownRights::of($details);

        return $rights === [] ? $response : $response->withHeader(self::SHOWS, implode(',', $rights));
    }

    /**
     * JSON written as given, without normalizing: an empty stdClass stays {}. The rights its views need are named as
     * ok() names them, those of the parts made with normalized() too (PLAN 1152).
     */
    public function exact(mixed $payload, int $status = 200): ResponseInterface
    {
        $response = $this->json($payload, $status)->withHeader(self::KEEP_OBJECTS, '1');
        $rights = ShownRights::of($payload);

        return $rights === [] ? $response : $response->withHeader(self::SHOWS, implode(',', $rights));
    }

    /**
     * The rights an answer named (SHOWS), for the middleware that holds the caller to them.
     *
     * @return list<string>
     */
    public static function shows(ResponseInterface $response): array
    {
        return array_values(array_filter(explode(',', $response->getHeaderLine(self::SHOWS)), static fn(string $right): bool => $right !== ''));
    }

    private function json(mixed $payload, int $status): ResponseInterface
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        return $this->responses->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withBody($this->streams->createStream($body));
    }
}
