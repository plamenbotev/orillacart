<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Application\RedirectTargets;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/** `respond`: what a route answers with. A page's handler returns a map instead, the data for its template. */
final readonly class RespondFunctions implements HostNamespace
{
    public function __construct(private RedirectTargets $targets, private Views $views) {}

    public function functions(): array
    {
        return [
            new HostFunction('respond.json', static fn(Context $c, mixed $data, mixed $status = 200): ScriptResponse => ScriptResponse::json(self::answered($c, $data), self::status($status, 200, 299)), 1, 2, 'respond.json(data, status?): the data as JSON', writes: false),
            new HostFunction('respond.html', fn(Context $c, mixed $template, mixed $data = [], mixed $status = 200): ScriptResponse => $this->html($c, Values::text($template), $data, self::status($status, 200, 299)), 1, 3, 'respond.html(template, data?, status?): one of the extension\'s templates rendered with the data; a route answers it as JSON { html }', writes: false),
            new HostFunction('respond.redirect', fn(Context $c, mixed $url, mixed $status = 302): ScriptResponse => new ScriptResponse(ScriptResponse::REDIRECT, self::redirectStatus($status), null, null, $this->target($c, Values::text($url))), 1, 2, 'respond.redirect(url, status?): send a visitor (301, 302, 303, 307 or 308; 302 when not said) to a path or address of the site, or to a host the extension declared under needs.http; a signed-in caller gets 409', writes: false),
            new HostFunction('respond.error', static fn(Context $c, mixed $status, mixed $message): ScriptResponse => new ScriptResponse(ScriptResponse::ERROR, self::status($status, 400, 599), null, null, null, Values::text($message)), 2, 2, 'respond.error(status, message): refuse the request with a status of 400 to 599 and a message', writes: false),
        ];
    }

    /** One of the extension's templates rendered in the run, so the run's budget holds it (design 83). */
    private function html(Context $c, string $template, mixed $data, int $status): ScriptResponse
    {
        $plain = ScriptResponse::json(self::answered($c, $data))->data;

        return new ScriptResponse(ScriptResponse::HTML, $status, $plain, $this->views->render($c->grant->extension, $template, $data ?? [], $c));
    }

    /**
     * The data of an answer, as plain values: the run stops when it, or the JSON the shop will write of it, would
     * take more than the room it has left (PLAN 1161). The JSON is written after the run, where nothing counts it.
     */
    private static function answered(Context $c, mixed $data): mixed
    {
        $room = $c->room();
        Ops::jsonFits($data, $room);

        return Ops::plain($data, $room);
    }

    /** A status that redirects: 304, 305 and 306 send no one anywhere. */
    private static function redirectStatus(mixed $status): int
    {
        $code = Ops::integer($status);
        if (!\in_array($code, [301, 302, 303, 307, 308], true)) {
            throw new ScriptError(\sprintf('A redirect is 301, 302, 303, 307 or 308, not %s', Values::text($status)));
        }

        return $code;
    }

    /** A redirect goes to the site itself, or over https to a host the extension declared: never anywhere a link says. */
    private function target(Context $c, string $url): string
    {
        $same = $this->targets->sameSite($url);
        if ($same !== null) {
            return $same;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (preg_match('/[\x00-\x20\\\\]/', $url) !== 1 && parse_url($url, PHP_URL_SCHEME) === 'https' && \is_string($host) && \in_array(strtolower($host), array_map(strtolower(...), $c->grant->hosts), true)) {
            return $url;
        }

        throw new ScriptError(\sprintf('A redirect goes to the site or to a host declared in needs.http, not %s', \is_string($host) ? $host : $url));
    }

    private static function status(mixed $status, int $least, int $most): int
    {
        $code = Ops::integer($status);
        if ($code < $least || $code > $most) {
            throw new ScriptError(\sprintf('A status here is %d to %d, not %d', $least, $most, $code));
        }

        return $code;
    }
}
