<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Notifications\Application\CartReminders;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineKeptClaims;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Security\WordPressCsrfProtection;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Reports\Domain\SoldOrder;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportStore;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use OrillaCart\Shared\Persistence\ClaimPrefix;

/**
 * Requests sent to the shop at the same moment (PLAN 737): each runs in a PHP process of its own, with WordPress
 * loaded and a database connection of its own, as two servers' requests do. A test that changes rows between two
 * steps of one request shows what the second step reads; only requests that truly overlap show what the locks and
 * the database's own rules do.
 *
 * together() starts a process per request, waits until every one has loaded WordPress and stands at a gate (a
 * database lock this process holds), then opens the gate: they run within a millisecond of each other. What a
 * process may be asked to do is the list here (a request to a route, claiming a cart, sending a cart's reminder,
 * writing the reports' facts of orders, taking a kept claim),
 * not whatever a test names. Mail is caught in each process and comes back with its answer. What the requests
 * wrote is in the site's database, which the class's tables are put back from (KeptDatabase).
 *
 * @phpstan-type RequestJob array{what: 'request', method: string, route: string, body: array<string, mixed>, cart: ?string, user: int, headers: array<string, string>, nonce: bool, paypal: bool}
 * @phpstan-type ClaimJob array{what: 'claim', token: string, customer: int}
 * @phpstan-type RemindJob array{what: 'remind', abandoned: int}
 * @phpstan-type FactsJob array{what: 'facts', orders: list<array{int, string, string, bool}>}
 * @phpstan-type KeptJob array{what: 'kept', key: string, until: int, now: int}
 * @phpstan-type Job RequestJob|ClaimJob|RemindJob|FactsJob|KeptJob
 * @phpstan-type Answer array{status: int, data: mixed, mails: list<string>, log: string}
 */
final class AtOnce
{
    /** Before a process's answer on its last line: WordPress or a plugin may have printed lines of their own. */
    private const string MARK = 'orillacart-at-once:';
    private const int WAIT_SECONDS = 60;

    /**
     * A request to one of the plugin's routes, as a browser sends it (with the nonce) or as another program does.
     *
     * @param array<string, mixed>  $body
     * @param ?string               $cart    the visitor's cart cookie
     * @param int                   $user    who is signed in; 0 for a visitor
     * @param array<string, string> $headers
     * @param bool                  $paypal  PayPal's API is played in the process: each payment it opens gets a
     *                                       reference of its own and stays open, never paid
     *
     * @return RequestJob
     */
    public static function request(string $method, string $route, array $body = [], ?string $cart = null, int $user = 0, array $headers = [], bool $nonce = true, bool $paypal = false): array
    {
        return ['what' => 'request', 'method' => $method, 'route' => $route, 'body' => $body, 'cart' => $cart, 'user' => $user, 'headers' => $headers, 'nonce' => $nonce, 'paypal' => $paypal];
    }

    /**
     * A customer who signed in takes the visitor's cart; the answer's data is the cart's new token, or null.
     *
     * @return ClaimJob
     */
    public static function claim(string $token, int $customer): array
    {
        return ['what' => 'claim', 'token' => $token, 'customer' => $customer];
    }

    /**
     * A worker sends the reminder of a cart left at checkout.
     *
     * @return RemindJob
     */
    public static function remind(int $abandoned): array
    {
        return ['what' => 'remind', 'abandoned' => $abandoned];
    }

    /**
     * A worker writes the reports' facts of orders, as the projection does: each an order's number, when it was
     * placed (UTC, Y-m-d H:i:s), its customer's key and whether it is paid, in euros.
     *
     * @param list<array{int, string, string, bool}> $orders
     *
     * @return FactsJob
     */
    public static function facts(array $orders): array
    {
        return ['what' => 'facts', 'orders' => $orders];
    }

    /**
     * A request takes a one-time claim (KeptClaims, ClaimPrefix::Once) until the moment; the answer's data is whether
     * it was this one that took it.
     *
     * @return KeptJob
     */
    public static function keptClaim(string $key, int $until, int $now): array
    {
        return ['what' => 'kept', 'key' => $key, 'until' => $until, 'now' => $now];
    }

    /**
     * Runs the jobs at the same moment and gives each one's answer, in their order. A request's status is the
     * response's; the other jobs answer 200. A job that threw answers 0, with the exception in its data. The log is
     * what the process wrote of errors, which a request that answered 500 explains there.
     *
     * @param Job ...$jobs
     *
     * @return list<Answer>
     */
    public static function together(array ...$jobs): array
    {
        $wpdb = self::wpdb();
        $gate = 'orillacart_at_once_' . bin2hex(random_bytes(8));
        if ($wpdb->get_var((string) $wpdb->prepare('SELECT GET_LOCK(%s, 0)', $gate)) !== '1') {
            throw new \RuntimeException('The gate could not be closed.');
        }
        $running = [];
        try {
            foreach ($jobs as $job) {
                $errors = tmpfile();
                \assert($errors !== false);
                $process = proc_open([\PHP_BINARY, __DIR__ . '/at-once-request.php', $gate], [['pipe', 'r'], ['pipe', 'w'], $errors], $pipes, \dirname(__DIR__, 2));
                if ($process === false) {
                    throw new \RuntimeException('A process for a request could not be started.');
                }
                fwrite($pipes[0], (string) json_encode($job, \JSON_THROW_ON_ERROR));
                fclose($pipes[0]);
                stream_set_timeout($pipes[1], self::WAIT_SECONDS);
                $running[] = ['process' => $process, 'out' => $pipes[1], 'errors' => $errors];
            }
            // Every one loaded and at the gate, before it opens: a process still loading WordPress would come late.
            foreach ($running as $request) {
                do {
                    $line = fgets($request['out']);
                } while ($line !== false && trim($line) !== self::MARK . 'ready');
                if ($line === false) {
                    throw new \RuntimeException('A request never came to the gate: ' . self::said($request['errors']));
                }
            }
        } finally {
            $wpdb->query((string) $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $gate));
            if (\count($running) !== \count($jobs)) {
                foreach ($running as $request) {
                    fclose($request['out']);
                    proc_close($request['process']);
                }
            }
        }

        $answers = [];
        foreach ($running as $request) {
            $printed = (string) stream_get_contents($request['out']);
            fclose($request['out']);
            proc_close($request['process']);
            $at = strrpos($printed, self::MARK);
            $answer = $at === false ? null : json_decode(substr($printed, $at + \strlen(self::MARK)), true);
            if (!\is_array($answer) || !\is_int($answer['status'] ?? null) || !\array_key_exists('data', $answer) || !\is_array($answer['mails'] ?? null)) {
                throw new \RuntimeException('A request gave no answer: ' . $printed . self::said($request['errors']));
            }
            $answers[] = ['status' => $answer['status'], 'data' => $answer['data'], 'mails' => array_values(array_filter($answer['mails'], \is_string(...))), 'log' => self::said($request['errors'])];
        }
        // What the requests wrote, this process reads anew.
        wp_cache_flush();

        return $answers;
    }

    /**
     * One of the processes (at-once-request.php): waits at the gate, does its job, prints its answer.
     */
    public static function serve(string $gate, string $job): int
    {
        $mails = [];
        add_filter('pre_wp_mail', static function (mixed $short, mixed $mail) use (&$mails): bool {
            $to = \is_array($mail) ? ($mail['to'] ?? '') : '';
            $mails[] = \is_array($to) ? implode(', ', array_filter($to, \is_string(...))) : (\is_string($to) ? $to : '');

            return true;
        }, 10, 2);
        // As in RestTestCase: the tests' example.com addresses are mailed, to the catcher above.
        add_filter('orillacart_undeliverable_address', '__return_false');

        $wpdb = self::wpdb();
        fwrite(\STDOUT, "\n" . self::MARK . "ready\n");
        $wpdb->get_var((string) $wpdb->prepare('SELECT GET_LOCK(%s, %d)', $gate, self::WAIT_SECONDS));
        $wpdb->query((string) $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $gate));

        try {
            /** @var Job $decoded */
            $decoded = json_decode($job, true, flags: \JSON_THROW_ON_ERROR);
            [$status, $data] = self::answer($decoded);
        } catch (\Throwable $e) {
            [$status, $data] = [0, $e::class . ': ' . $e->getMessage()];
        }
        fwrite(\STDOUT, "\n" . self::MARK . (string) wp_json_encode(['status' => $status, 'data' => $data, 'mails' => $mails]) . "\n");

        return 0;
    }

    /**
     * @param Job $job
     *
     * @return array{int, mixed}
     */
    private static function answer(array $job): array
    {
        $container = new Kernel(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->container();
        switch ($job['what']) {
            case 'claim':
                $claims = $container->get(CartChanges::class);
                \assert($claims instanceof CartChanges);

                return [200, $claims->claim(new CartOwner($job['token'], $job['customer']))];
            case 'remind':
                $reminders = $container->get(CartReminders::class);
                \assert($reminders instanceof CartReminders);
                $reminders->send($job['abandoned']);

                return [200, null];
            case 'facts':
                $entityManager = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
                new DbalReportStore(new ReportTables($entityManager), new DoctrineTransactions($entityManager, new AfterCommit()))->replace(array_column($job['orders'], 0), array_map(static function (array $order): OrderFacts {
                    $placed = new \DateTimeImmutable($order[1], new \DateTimeZone('UTC'));

                    return new OrderFacts(new SoldOrder($order[0], $placed->setTime(0, 0), $placed, $order[3], 'processing', 'EUR', $order[2], null, 'At once', 'BG', 'Bank transfer', '', 1, '10', '0', '0', '0', '10'));
                }, $job['orders']));

                return [200, null];
            case 'kept':
                $entityManager = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();

                return [200, new DoctrineKeptClaims($entityManager, new DoctrineTransactions($entityManager, new AfterCommit()))->claim(ClaimPrefix::Once, $job['key'], $job['until'], $job['now'])];
            case 'request':
                wp_set_current_user($job['user']);
                if ($job['cart'] !== null) {
                    $_COOKIE[CartCookie::NAME] = $job['cart'];
                }
                if ($job['paypal']) {
                    add_filter('pre_http_request', self::payPal(...), 10, 3);
                }
                $request = new \WP_REST_Request($job['method'], '/orillacart/v1' . $job['route']);
                foreach ($job['headers'] as $name => $value) {
                    $request->set_header($name, $value);
                }
                if ($job['method'] !== 'GET') {
                    $request->set_header('Content-Type', 'application/json');
                    $request->set_body((string) wp_json_encode($job['body'] === [] ? new \stdClass() : $job['body']));
                }
                if ($job['nonce']) {
                    $request->set_header('X-WP-Nonce', wp_create_nonce(WordPressCsrfProtection::action('wp_rest')));
                }
                $response = rest_do_request($request);

                return [$response->get_status(), json_decode((string) wp_json_encode($response->get_data()), true)];
        }
    }

    /**
     * PayPal, for the process's calls to its API: every order it is asked to open gets an id of its own, and an
     * order asked about is open still, approved by nobody.
     *
     * @param array<array-key, mixed> $args
     */
    private static function payPal(mixed $preempt, array $args, string $url): mixed
    {
        if (!str_starts_with($url, 'https://api-m.sandbox.paypal.com/')) {
            return $preempt;
        }
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $id = 'PAY-' . bin2hex(random_bytes(6));
        $answer = match (true) {
            $path === '/v1/oauth2/token' => ['access_token' => 'TOKEN-' . bin2hex(random_bytes(4)), 'expires_in' => 3600],
            $path === '/v2/checkout/orders' => ['id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=' . $id]]],
            str_starts_with($path, '/v2/checkout/orders/PAY-') && ($args['method'] ?? 'GET') === 'GET' => ['id' => basename($path), 'status' => 'PAYER_ACTION_REQUIRED'],
            default => null,
        };

        return ['headers' => [], 'body' => (string) wp_json_encode($answer ?? ['name' => 'NOT_FOUND']), 'response' => ['code' => $answer === null ? 404 : 200, 'message' => ''], 'cookies' => [], 'filename' => null];
    }

    /** @param resource $errors */
    private static function said(mixed $errors): string
    {
        rewind($errors);

        return (string) stream_get_contents($errors);
    }

    private static function wpdb(): \wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        \assert($wpdb instanceof \wpdb);

        return $wpdb;
    }
}
