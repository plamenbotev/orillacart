<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\UploadedFile;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\PageCall;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The one action behind every add-on's route. Not a #[Route]: AddOnRoutes gives the routes at run time and names this
 * action for each. The kernel checked who calls before it; what the add-on throws past its refusals is logged and
 * answered as any error of the shop's.
 */
final readonly class CallAddOnRoute implements RequestHandlerInterface
{
    /** A route that says its own limit, counted alone. */
    private const string GUARD = 'addon_route';
    private const int LIMIT_SECONDS = 600;

    public function __construct(
        private AddOnRoutes $routes,
        private RateLimiter $limits,
        private Authorization $authorization,
        private AddOnAnswers $answers,
        private ReadOnlyRequest $scope,
        private PageCall $page,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $definition = RouteDefinition::fromRequest($request);
        $route = $this->routes->behind($definition) ?? throw HttpException::notFound();
        // A server's call acts for nobody, whatever cookie or key came with it.
        $userId = $definition->signed ? null : $this->authorization->userId();
        if ($route->limit !== null) {
            $wait = $this->limits->hit(self::GUARD, $route->key() . '|' . CallerKeys::caller($userId, $request->getServerParams()), [$route->limit, self::LIMIT_SECONDS]);
            if ($wait !== null) {
                throw HttpException::tooMany($wait);
            }
        }
        $params = array_filter(PathParameter::all($request, $definition), \is_string(...));
        foreach ($definition->requirements as $name => $pattern) {
            // WordPress matched the path as it was sent; what the add-on is given is decoded, and may hold more.
            if (preg_match('#^(?:' . $pattern . ')\z#', $params[$name] ?? '') !== 1) {
                throw HttpException::notFound();
            }
        }
        $files = self::files($request);
        $body = $request->getParsedBody();
        $headers = [];
        foreach (array_keys($request->getHeaders()) as $name) {
            $headers[strtolower((string) $name)] = $request->getHeaderLine((string) $name);
        }
        try {
            $asked = new Request(
                $request->getMethod(),
                $params,
                $request->getQueryParams(),
                \is_array($body) ? $body : [],
                (string) $request->getBody(),
                $headers,
                $userId,
                $files,
                $this->scope->readOnly(),
            );
            // The shopper's cart is open to it only when their own page asked.
            $answer = $this->page->during($request->getAttribute(CsrfMiddleware::FROM_PAGE) === true, static fn(): mixed => ($route->answer)($asked));
        } catch (Refused $e) {
            // In the shop's own shape, a 429 with its Retry-After (ErrorMiddleware).
            throw new HttpException($e->status, $e->errorCode, $e->getMessage(), $e->details, $e);
        }

        return $this->answers->of($answer, $userId !== null);
    }

    /**
     * The files that arrived whole. An empty field of the form is no file; one that broke off is refused here.
     *
     * @return array<string, UploadedFile>
     */
    private static function files(ServerRequestInterface $request): array
    {
        $files = [];
        foreach ($request->getUploadedFiles() as $field => $file) {
            if (!$file instanceof UploadedFileInterface || $file->getError() === \UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $path = $file->getError() === \UPLOAD_ERR_OK ? $file->getStream()->getMetadata('uri') : null;
            if (!\is_string($path)) {
                throw HttpException::invalidInput([['field' => (string) $field, 'message' => 'The file did not arrive whole; it may be larger than the server accepts.']]);
            }
            $files[(string) $field] = new UploadedFile($file->getClientFilename() ?? '', $path, (int) $file->getSize());
        }

        return $files;
    }
}
