<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Security;

/**
 * Whether what runs now answers a call the shopper's own page made to change something (CsrfMiddleware::FROM_PAGE):
 * only then may an add-on's code act on the browser's cart (PLAN 1332). Closed for everything else, a job, a page being
 * drawn, a key's call, and closed again when the call is answered.
 */
final class PageCall
{
    private bool $open = false;

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function during(bool $fromPage, \Closure $work): mixed
    {
        $before = $this->open;
        $this->open = $fromPage;
        try {
            return $work();
        } finally {
            $this->open = $before;
        }
    }

    public function isOpen(): bool
    {
        return $this->open;
    }
}
