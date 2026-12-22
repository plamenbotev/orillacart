<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Input;

use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Reads the {placeholders} of the matched route. The route's requirements already checked their format;
 * a missing value means the action and its route disagree.
 */
final class PathParameter
{
    /** @return array<string, ?string> every placeholder of the route, decoded, for a route whose own the shop does not know */
    public static function all(ServerRequestInterface $request, RouteDefinition $route): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $route->path, $names);
        // A request the shop built itself, for the assistant, has its values as they are.
        $plain = $request->getAttribute(CsrfMiddleware::CHECKED) === true;
        $all = [];
        foreach ($names[1] as $name) {
            $value = $request->getAttribute($name);
            $all[$name] = \is_scalar($value) ? ($plain ? (string) $value : rawurldecode((string) $value)) : null;
        }

        return $all;
    }

    public static function string(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getAttribute($name);

        return \is_string($value) && $value !== '' ? $value : throw new \LogicException(\sprintf('The route has no "%s" placeholder.', $name));
    }

    /**
     * @return positive-int
     */
    public static function id(ServerRequestInterface $request, string $name = 'id'): int
    {
        $value = self::string($request, $name);
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return \is_int($id) && $id > 0 ? $id : throw HttpException::notFound();
    }
}
