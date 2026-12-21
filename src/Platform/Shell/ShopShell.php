<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use OrillaCart\Scripting\Application\ScriptSession;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * `$shop` at the shell's prompt (design 80): the shop's REST API as the shell's user, work in a transaction, and
 * the script language. What PHP typed at the prompt does past these goes through none of the shop's safeguards.
 */
final readonly class ShopShell
{
    public function __construct(private Transactions $transactions, private ScriptSession $session) {}

    /**
     * A call of the shop's REST API, as the admin screens make it, with the rights of the shell's user.
     *
     *     $shop->rest('GET', '/orders', ['status' => 'processing'])
     *     $shop->rest('PUT', '/orders/1042/status', ['status' => 'completed'])
     *
     * @param array<string, mixed> $parameters the query of a GET, the body of the others
     *
     * @return array{status: int, data: mixed}
     */
    public function rest(string $method, string $path, array $parameters = []): array
    {
        $request = new \WP_REST_Request(strtoupper($method), '/orillacart/v1/' . ltrim($path, '/'));
        if (strtoupper($method) === 'GET') {
            $request->set_query_params($parameters);
        } else {
            // The nonce the admin screens send for the shell's user: the shell is someone at the terminal, and the
            // route checks the rest (rights, validation, the change log) as it would for them.
            $request->set_header(CsrfMiddleware::HEADER, wp_create_nonce(Route::REST_NONCE));
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($parameters));
        }
        $response = rest_ensure_response(rest_do_request($request));
        $data = rest_get_server()->response_to_data($response, false);

        return ['status' => $response->get_status(), 'data' => json_decode((string) wp_json_encode($data), true)];
    }

    /**
     * Runs work in a transaction of the shop, as every change of the plugin does: all of it is kept, or none.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed
    {
        return $this->transactions->run($work);
    }

    /** A line of OrillaScript in the shell's session, as `ocs <line>` runs it: its value, as PHP data. */
    public function ocs(string $line): mixed
    {
        return Ops::plain($this->session->run($line));
    }

    public function __toString(): string
    {
        return '$shop->rest(method, path, parameters), $shop->run(fn() => …), $shop->ocs(line); `ocs <line>`; $em (Doctrine), $wpdb';
    }
}
