<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Middleware;

use OrillaCart\Shared\Domain\Conflict;
use OrillaCart\Shared\Domain\InvalidFields;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\RouteAccess;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Contention;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Outermost middleware: turns every exception into a response. Messages of unexpected
 * errors are logged, never shown, so internals do not leak to visitors.
 */
final readonly class ErrorMiddleware implements MiddlewareInterface
{
    public function __construct(
        private JsonResponder $responder,
        private LoggerInterface $logger,
        private Translations $translations,
        private RouteAccess $access,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (\Throwable $e) {
            return $this->shown($request, $this->answer($request, $e));
        }
    }

    /**
     * An error thrown past the route's checks is held to the rights of the views in its details as an answer is
     * (PLAN 1165): refused to a member of staff without them, as AuthorizationMiddleware refuses an answer. A
     * request that reached no route is refused such details whoever asks.
     */
    private function shown(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$response->hasHeader(JsonResponder::SHOWS)) {
            return $response;
        }
        $route = $request->getAttribute(RouteDefinition::ATTRIBUTE);
        try {
            if (!$route instanceof RouteDefinition) {
                throw HttpException::missingRight();
            }
            $this->access->checkShown($route, $request->getMethod(), JsonResponder::shows($response), $response->getStatusCode());
        } catch (HttpException $refused) {
            return $this->responder->error($refused->status, $refused->errorCode, $this->translations->text($refused->text));
        }

        return $response->withoutHeader(JsonResponder::SHOWS);
    }

    /** The error's answer, by what was thrown: thrown again here, so the most particular kind is caught first. */
    private function answer(ServerRequestInterface $request, \Throwable $thrown): ResponseInterface
    {
        try {
            throw $thrown;
        } catch (HttpException $e) {
            $details = $e->details;
            if (isset($details['violations']) && \is_array($details['violations'])) {
                /** @var list<array{field: string, message: string|Text}> $violations */
                $violations = $details['violations'];
                $details['violations'] = $this->violations($violations);
            }

            $response = $this->responder->error($e->status, $e->errorCode, $this->translations->text($e->text), $details);

            // How long a caller turned away waits, as HTTP says it, for clients that read the header only.
            return \is_int($details['retry_after'] ?? null) ? $response->withHeader('Retry-After', (string) $details['retry_after']) : $response;
        } catch (NotFound $e) {
            return $this->responder->error(404, $e->errorCode, $this->translations->text($e->text));
        } catch (ChangedMeanwhile|Contention $e) {
            // Saving would have undone someone else's change (design 79), or the database gave the work up for
            // another's on the same rows: nothing was saved, ask again (PLAN 1227).
            return $this->responder->error(409, $e->errorCode, $this->translations->text($e->text));
        } catch (Conflict $e) {
            // What the change would make is there already, and is kept.
            return $this->responder->error(409, $e->errorCode, $this->translations->text($e->text), $e->details());
        } catch (InvalidFields $e) {
            return $this->responder->error(422, $e->errorCode, $this->translations->text($e->text), ['violations' => $this->violations($e->violations)]);
        } catch (RuleViolation $e) {
            return $this->responder->error(422, $e->errorCode, $this->translations->text($e->text));
        } catch (\Throwable $e) {
            $this->logger->error('Unhandled {exception} on {method} {path}: {message}', [
                'exception' => $e,
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
                'message' => $e->getMessage(),
            ]);

            return $this->responder->error(500, 'orillacart_internal_error', $this->translations->text('Something went wrong. The error has been logged.'));
        }
    }

    /**
     * Words of the shop's rules are translated; a validation message is already (RequestMapper).
     *
     * @param list<array{field: string, message: string|Text}> $violations
     *
     * @return list<array{field: string, message: string}>
     */
    private function violations(array $violations): array
    {
        return array_map(fn(array $violation): array => ['field' => $violation['field'], 'message' => $violation['message'] instanceof Text ? $this->translations->text($violation['message']) : $violation['message']], $violations);
    }
}
