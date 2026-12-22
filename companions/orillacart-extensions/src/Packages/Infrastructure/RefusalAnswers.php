<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure;

use OrillaCart\Packages\Application\SiteWords;
use OrillaCart\Scripting\Domain\Refusal;
use OrillaCart\Shared\Http\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The extensions' own refusals as the answers of their routes: the status, the code and the words each says, in the
 * site's language, and what it says besides. The one place that knows both.
 */
final readonly class RefusalAnswers implements MiddlewareInterface
{
    public function __construct(private SiteWords $words) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Refusal $e) {
            throw new HttpException($e->status, $e->errorCode, $this->words->text($e->template, $e->values), $e->details, $e);
        }
    }
}
