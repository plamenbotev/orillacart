<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\FileResponder;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Output\RedirectResponder;
use OrillaCart\Shared\Http\RedirectTargets;
use Psr\Http\Message\ResponseInterface;

/** What an add-on's route returned, as the shop's answer. */
final readonly class AddOnAnswers
{
    public function __construct(
        private JsonResponder $json,
        private FileResponder $files,
        private RedirectResponder $redirect,
        private RedirectTargets $targets,
    ) {}

    /** @param bool $loggedIn whether the caller is */
    public function of(mixed $returned, bool $loggedIn): ResponseInterface
    {
        if (!$returned instanceof Answer) {
            return $returned === null ? $this->json->noContent() : $this->json->exact($returned);
        }
        $response = match (true) {
            $returned->url !== null => $this->onward($returned->url, $returned->status, $loggedIn),
            $returned->fileName !== null => $this->files->file((string) $returned->text, $returned->fileName),
            $returned->text !== null => $this->files->text($returned->text, $returned->status),
            $returned->status === 204 => $this->json->noContent(),
            default => $this->json->exact($returned->data, $returned->status),
        };
        foreach ($returned->headers as $name => $value) {
            // An answer made for someone logged in is not for a cache to give to others.
            if ($name !== 'cache-control' || !$loggedIn) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }

    private function onward(string $url, int $status, bool $loggedIn): ResponseInterface
    {
        $target = $this->targets->sameSite($url) ?? throw new \LogicException(\sprintf('A route sends its caller to the site itself or to a host of WordPress\'s filter allowed_redirect_hosts, not to "%s".', $url));
        if ($loggedIn) {
            // A caller known by a nonce or a key is a script, which would follow it with their sign-in (PLAN 958).
            throw new HttpException(409, 'orillacart_addon_refused', 'This address sends a visitor on; it has no answer for a caller who is logged in.');
        }

        return $this->redirect->to($target, $status);
    }
}
