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
            $returned->url !== null => $this->onward($returned->url, $returned->status, $returned->hosts, $loggedIn),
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

    /** @param list<string> $hosts the add-on's own list of where it may go beside the site */
    private function onward(string $url, int $status, array $hosts, bool $loggedIn): ResponseInterface
    {
        $target = $this->targets->sameSite($url) ?? self::named($url, $hosts) ?? throw new \LogicException(\sprintf('A route sends its caller to the site itself, to a host it names or to one of WordPress\'s filter allowed_redirect_hosts, not to "%s".', $url));
        if ($loggedIn) {
            // A caller known by a nonce or a key is a script, which would follow it with their sign-in (PLAN 958).
            throw new HttpException(409, 'orillacart_addon_refused', 'This address sends a visitor on; it has no answer for a caller who is logged in.');
        }

        return $this->redirect->to($target, $status);
    }

    /**
     * The address over https on one of the hosts; null for any other, or one a browser may read as another.
     *
     * @param list<string> $hosts
     */
    private static function named(string $url, array $hosts): ?string
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return preg_match('/[\x00-\x20\x7f\\\\]/', $url) !== 1 && parse_url($url, \PHP_URL_SCHEME) === 'https' && \is_string($host) && \in_array(strtolower($host), array_map(strtolower(...), $hosts), true) ? $url : null;
    }
}
