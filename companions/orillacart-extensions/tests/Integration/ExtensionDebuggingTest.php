<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\ExtensionWork;

/**
 * Design 71: an extension's test or console run debugged, and its live runs captured, each left as a recording to
 * step through; every failure says where it happened, recorded or not.
 */
final class ExtensionDebuggingTest extends RestTestCase
{
    use ExtensionTablesInMySql;

    private const array FILES = [
        'main.ocs' => <<<'OCS'
            extension "dbg" { name: "Debugged" }
            settings { token: secret { label: "Token", goes_with: [] }, access_key: secret { label: "Access key", goes_with: [] }, pin: secret { label: "Terminal PIN", goes_with: [] } }

            fn total(items) {
              let sum = 0
              for item in items { sum = sum + price(item) }
              return sum
            }

            route GET "/price" { who: public } fn(request) {
              return { total: total([{ unit: 2, qty: num(request.query.qty ?? "1") }]) }
            }

            test "totals" fn() {
              assert total([{ unit: 2, qty: 3 }]) == 6
            }
            test "refuses big ones" fn() {
              assert total([{ unit: 9, qty: 1 }]) == 9, "nine"
            }

            fn greet(email) {
              log.info("mailed " ~ email)
              return email
            }

            fn bounce(email) { fail error("no mailbox for " ~ email) }

            fn leak() {
              log.warn("using " ~ settings.get("token"), { token: settings.get("token") })
              log.warn("signing in with Basic " ~ base64.encode("shop:" ~ settings.get("token")))
              fail error("refused with " ~ settings.get("token"))
            }
            route GET "/leak" { who: public } fn(request) { return leak() }
            OCS,
        'renew.ocs' => <<<'OCS'
            fn renew() {
              settings.set("access_key", "fresh-access-0042")
              log.warn("renewed to " ~ settings.get("access_key"))
              return "renewed"
            }
            route GET "/renew" { who: public } fn(request) { return { said: renew() } }

            fn use_key() {
              let key = settings.get("access_key")
              let pin = num(settings.get("pin"))
              return "used"
            }
            OCS,
        'price.ocs' => <<<'OCS'
            fn price(item) {
              let unit = item.unit
              debug(settings.get("token") ~ "-" ~ unit)
              if unit * item.qty > 8 { fail error("too much: " ~ unit * item.qty) }
              return unit * item.qty
            }
            OCS,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/dbg', nonce: true);
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'dbg', 'name' => 'Debugged', 'files' => self::FILES], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $saved = $this->request('PUT', '/addons/extensions/dbg/settings', ['settings' => ['token' => 'tok-secret-1']], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/dbg', nonce: true);
        parent::tearDown();
    }

    public function testATestDebuggedLeavesARecordingWithItsLinesStackAndNoSecret(): void
    {
        $answer = $this->request('POST', '/addons/extensions/dbg/test', ['debug' => 'refuses big ones'], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $tests = self::rows($this->data($answer), 'tests');
        $byName = array_column($tests, null, 'name');
        self::assertNull($byName['totals']['recording'], 'only the test asked for is recorded');
        $failed = $byName['refuses big ones'];
        self::assertSame([false, 'Failed with error: too much: 9', 'price.ocs', 4], [$failed['ok'], $failed['message'], $failed['file'], $failed['line']], 'an error says where it happened');
        self::assertSame([['fn' => 'price', 'file' => 'price.ocs', 'line' => 4], ['fn' => 'total', 'file' => 'main.ocs', 'line' => 6], ['fn' => 'test "refuses big ones"', 'file' => 'main.ocs', 'line' => 18]], $failed['stack']);

        $recording = $failed['recording'];
        self::assertIsArray($recording);
        self::assertIsInt($recording['id']);
        self::assertIsArray($recording['sources']);
        self::assertSame(['main.ocs', 'price.ocs', 'renew.ocs'], array_keys($recording['sources']));
        $steps = self::rows($recording, 'steps');
        $lines = array_values(array_filter($steps, static fn(array $s): bool => $s['k'] === 'line'));
        self::assertSame(['main.ocs', 18], [$lines[0]['file'], $lines[0]['line']], 'the test\'s own line first');
        self::assertContains(['price.ocs', 2], array_map(static fn(array $s): array => [$s['file'], $s['line']], $lines));
        $last = end($steps);
        self::assertIsArray($last);
        self::assertSame(['error', 'Failed with error: too much: 9', 'price.ocs', 4], [$last['k'], $last['message'], $last['file'], $last['line']]);

        // Kept, listed, opened and removed.
        $listed = $this->data($this->request('GET', '/addons/extensions/dbg/recordings'));
        $first = self::rows($listed, 'recordings')[0];
        self::assertSame([$recording['id'], 'test', 'test "refuses big ones"', 'error'], [$first['id'], $first['source'], $first['what'], $first['outcome']]);
        $opened = $this->data($this->request('GET', '/addons/extensions/dbg/recordings/' . $recording['id']));
        self::assertIsArray($opened);
        self::assertSame($steps, self::rows($opened, 'steps'));
        self::assertSame(200, $this->request('DELETE', '/addons/extensions/dbg/recordings/' . $recording['id'], nonce: true)->get_status());
        self::assertSame(404, $this->request('GET', '/addons/extensions/dbg/recordings/' . $recording['id'])->get_status());
    }

    public function testAnAgentDebugsATestSummedUp(): void
    {
        $answer = $this->request('POST', '/addons/extensions/dbg/debug', ['test' => 'refuses big ones'], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $summary = $this->data($answer);
        self::assertIsArray($summary);
        self::assertSame(['error', 'Failed with error: too much: 9', ['file' => 'price.ocs', 'line' => 4]], [$summary['outcome'], $summary['message'], $summary['ended_at']]);
        self::assertSame(9, (array) $summary['variables'] === [] ? null : ((array) $summary['variables'])['unit']);
        self::assertIsArray($summary['path']);
        self::assertSame('price.ocs:4', end($summary['path']));
        self::assertSame(404, $this->request('POST', '/addons/extensions/dbg/debug', ['test' => 'no such'], nonce: true)->get_status());
    }

    public function testAConsoleRunDebuggedAndTheRunsLogSaysWhere(): void
    {
        $answer = $this->request('POST', '/addons/extensions/dbg/run', ['function' => 'total', 'arguments' => [[['unit' => 5, 'qty' => 2]]], 'debug' => true], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $run = $this->data($answer);
        self::assertIsArray($run);
        self::assertFalse($run['ok']);
        self::assertSame([['fn' => 'price', 'file' => 'price.ocs', 'line' => 4], ['fn' => 'total', 'file' => 'main.ocs', 'line' => 6]], $run['stack']);
        self::assertSame('console: total', self::map($run['recording'])['what']);

        $runs = $this->data($this->request('GET', '/addons/extensions/dbg/runs'));
        self::assertSame('too much: 10 (at price.ocs:4 in price, from main.ocs:6 in total)', self::rows($runs, 'runs')[0]['message'], 'every failure in the log says where it happened');
    }

    /** PLAN 1006: a secret setting a run logs or puts in its error shows as dots in the run's log and the shop's. */
    public function testASecretARunLogsOrFailsWithIsNotWrittenAnywhere(): void
    {
        $this->expectOutputRegex('/^(?![\s\S]*(?:tok-secret-1|c2hvcDp0b2stc2VjcmV0LTE))[\s\S]*Extension dbg: using •••[\s\S]*failed \(route GET \/leak\): refused with •••/');
        self::assertSame(200, $this->request('POST', '/addons/extensions/dbg/enable', ['grant' => []], nonce: true)->get_status());

        $console = (string) wp_json_encode($this->data($this->request('POST', '/addons/extensions/dbg/run', ['function' => 'leak', 'arguments' => []], nonce: true)), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('refused with •••', $console, 'the console says what failed');
        self::readScriptedRoutes();
        $manager = get_current_user_id();
        wp_set_current_user(0);
        $this->request('GET', '/addons/x/dbg/leak');
        wp_set_current_user($manager);

        $runs = self::rows($this->data($this->request('GET', '/addons/extensions/dbg/runs')), 'runs');
        self::assertSame(['route GET /leak', 'console: leak'], \array_slice(array_column($runs, 'what'), 0, 2));
        $written = (string) wp_json_encode($runs, JSON_UNESCAPED_UNICODE) . $console;
        self::assertStringNotContainsString('tok-secret-1', $written);
        self::assertStringNotContainsString(base64_encode('shop:tok-secret-1'), $written, 'nor encoded (PLAN 1012)');
        self::assertStringContainsString('signing in with Basic •••', $written);
        self::assertStringContainsString('using •••', $written, 'the line is kept, the secret hidden');
    }

    /** A secret the run saves with settings.set is hidden in what the rest of the run writes, as the old one was. */
    public function testATokenARunRenewsIsHiddenInItsLaterLines(): void
    {
        $this->expectOutputRegex('/^(?![\s\S]*fresh-access-0042)[\s\S]*Extension dbg: renewed to •••/');
        self::assertSame(200, $this->request('POST', '/addons/extensions/dbg/enable', ['grant' => []], nonce: true)->get_status());

        self::readScriptedRoutes();
        $manager = get_current_user_id();
        wp_set_current_user(0);
        self::assertSame(200, $this->request('GET', '/addons/x/dbg/renew')->get_status());
        wp_set_current_user($manager);

        $runs = (string) wp_json_encode(self::rows($this->data($this->request('GET', '/addons/extensions/dbg/runs')), 'runs'), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('renewed to •••', $runs);
        self::assertStringNotContainsString('fresh-access-0042', $runs);
    }

    /**
     * A console run debugged hides what the running files hold secret, though an edit saved since renamed it; and
     * a secret read as a number (a PIN) is hidden as a number.
     */
    public function testARecordingHidesTheRunningFilesSecretsAndThoseReadAsNumbers(): void
    {
        $this->request('PUT', '/addons/extensions/dbg/settings', ['settings' => ['token' => 'tok-secret-1', 'access_key' => 'live-access-9876', 'pin' => '48213']], nonce: true);
        self::assertSame(200, $this->request('POST', '/addons/extensions/dbg/enable', ['grant' => []], nonce: true)->get_status());
        $edited = str_replace('access_key: secret { label: "Access key", goes_with: [] }', 'region: text { label: "Region" }', self::FILES['main.ocs']);
        self::assertSame(200, $this->request('PUT', '/addons/extensions/dbg/files/main.ocs', ['content' => $edited], nonce: true)->get_status());

        $answer = $this->request('POST', '/addons/extensions/dbg/run', ['function' => 'use_key', 'arguments' => [], 'debug' => true], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $recording = self::map(self::map($this->data($answer))['recording']);
        $kept = (string) wp_json_encode($this->data($this->request('GET', '/addons/extensions/dbg/recordings/' . self::text($recording['id']))));

        foreach ([(string) wp_json_encode($recording), $kept] as $written) {
            self::assertStringContainsString('"key"', $written, 'the variables are recorded');
            self::assertStringNotContainsString('live-access-9876', $written);
            self::assertStringNotContainsString('48213', $written);
        }
    }

    public function testARecordingIsGoneAfterItsDayWheneverItIsAskedFor(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $run = self::map($this->data($this->request('POST', '/addons/extensions/dbg/run', ['function' => 'greet', 'arguments' => ['a@example.com'], 'debug' => true], nonce: true)));
        $id = self::text(self::map($run['recording'])['id']);
        self::assertSame(200, $this->request('GET', '/addons/extensions/dbg/recordings/' . $id)->get_status());

        // No other recording was saved since and the day's task has not run: it is gone all the same (PLAN 881).
        $wpdb->query((string) $wpdb->prepare('UPDATE %i SET recorded_at = %s WHERE id = %d', $wpdb->prefix . 'orillacart_addon_extensions_extension_recordings', gmdate('Y-m-d H:i:s', time() - 25 * 3600), (int) $id));
        self::assertSame(404, $this->request('GET', '/addons/extensions/dbg/recordings/' . $id)->get_status());
        self::assertSame([], self::rows($this->data($this->request('GET', '/addons/extensions/dbg/recordings')), 'recordings'));
    }

    public function testWhatARunLeftOfAnErasedPersonIsForgotten(): void
    {
        $jobs = self::kernel()->container()->get(\OrillaCart\Jobs\Application\Jobs::class);
        self::assertInstanceOf(\OrillaCart\Jobs\Application\Jobs::class, $jobs);
        $shop = self::kernel()->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $shop);
        // The third address holds the erased one inside it, and is another person's.
        $before = $jobs->pending(RunAddOnWork::TYPE);
        foreach (['Erased.Person@example.com', 'stays@example.com', 'xerased.person@example.com'] as $email) {
            self::assertSame(200, $this->request('POST', '/addons/extensions/dbg/run', ['function' => 'bounce', 'arguments' => [$email], 'debug' => true], nonce: true)->get_status());
            $shop->jobs()->push(ExtensionWork::RUN, ['dbg', 'job remind', ['job', 'remind', 0], [['email' => $email]]], new \DateTimeImmutable('+1 day'), 'remind-' . $email);
        }
        self::assertSame($before + 3, $jobs->pending(RunAddOnWork::TYPE));
        // A record that refers to nobody and holds the email as a text, and a value kept by a key with it.
        $container = self::kernel()->container();
        $store = $container->get(\OrillaCart\Records\Application\ObjectStore::class);
        self::assertInstanceOf(\OrillaCart\Records\Application\ObjectStore::class, $store);
        $cache = new \OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseExtensionCache(new \OrillaCartExtensions\Packages\Infrastructure\Database\KeptValues($this->tables(), new \Symfony\Component\Clock\NativeClock()));
        [$theirs, $others] = self::saved($container, static fn(): array => [
            $store->create(\OrillaCart\Records\Domain\RecordOwner::plugin('extensions', 'dbg'), 'lead', ['email' => 'Erased.Person@example.com', 'note' => 'asked for a quote'], []),
            $store->create(\OrillaCart\Records\Domain\RecordOwner::plugin('extensions', 'dbg'), 'lead', ['email' => 'xerased.person@example.com'], []),
        ]);
        $cache->put('dbg', 'last-lead', ['to' => 'ERASED.PERSON@example.com'], 600);
        $cache->put('dbg', 'other-lead', ['to' => 'xerased.person@example.com'], 600);
        $cache->put('dbg', 'points:erased.person@example.com', 420, 600);
        $exporters = apply_filters('wp_privacy_personal_data_exporters', []);
        self::assertIsArray($exporters);
        $exporter = $exporters['orillacart'] ?? null;
        self::assertIsArray($exporter);
        self::assertIsCallable($exporter['callback']);
        $exported = (string) wp_json_encode($exporter['callback']('erased.person@example.com', 1));
        self::assertStringContainsString('asked for a quote', $exported, 'the export holds the record that holds their email');
        self::assertStringNotContainsString('xerased.person', $exported);

        self::assertStringContainsString('no mailbox for Erased.Person@example.com', (string) wp_json_encode($this->data($this->request('GET', '/addons/extensions/dbg/runs'))));

        // The email as the request for erasure gives it, in another case than the run wrote it.
        $tools = apply_filters('wp_privacy_personal_data_erasers', []);
        self::assertIsArray($tools);
        $tool = $tools['orillacart'] ?? null;
        self::assertIsArray($tool);
        self::assertIsCallable($tool['callback']);
        $tool['callback']('erased.person@example.com', 1);

        $runs = (string) wp_json_encode($this->data($this->request('GET', '/addons/extensions/dbg/runs')));
        $recordings = self::rows($this->data($this->request('GET', '/addons/extensions/dbg/recordings')), 'recordings');
        self::assertStringNotContainsString('for Erased.Person@example.com', $runs);
        self::assertStringContainsString('stays@example.com', $runs, 'another person\'s stay');
        self::assertStringContainsString('xerased.person@example.com', $runs, 'and so does what was kept of an address the erased one is only part of');
        self::assertCount(2, $recordings);
        self::assertNull($store->find(\OrillaCart\Records\Domain\RecordOwner::plugin('extensions', 'dbg'), 'lead', $theirs->id), 'the record that held their email is gone');
        self::assertNotNull($store->find(\OrillaCart\Records\Domain\RecordOwner::plugin('extensions', 'dbg'), 'lead', $others->id));
        self::assertNull($cache->get('dbg', 'last-lead'));
        self::assertNull($cache->get('dbg', 'points:erased.person@example.com'), 'a value kept under the email as its key');
        self::assertSame(['to' => 'xerased.person@example.com'], $cache->get('dbg', 'other-lead'));
        self::saved($container, static fn(): bool => $store->delete(\OrillaCart\Records\Domain\RecordOwner::plugin('extensions', 'dbg'), 'lead', $others->id));
        $cache->forget('dbg', 'other-lead');
        self::assertSame($before + 2, $jobs->pending(RunAddOnWork::TYPE));
        // An uninstall takes the extension's own jobs, not one of another's that names it in what it carries.
        $shop->jobs()->push(ExtensionWork::RUN, ['other', 'dbg', ['job', 'sync', 0], [['extension' => 'dbg', 'note' => '"extension":"dbg"']]], new \DateTimeImmutable('+1 day'), 'other-sync');
        self::assertSame(2, $shop->jobs()->forget(ExtensionWork::RUN, 'extension', 'dbg'));
        self::assertSame($before + 1, $jobs->pending(RunAddOnWork::TYPE));
        $shop->jobs()->cancel(ExtensionWork::RUN, 'other-sync');
    }

    public function testALiveCaptureRecordsTheNextRunsAndEnds(): void
    {
        // The run that fails is the extension's failure, logged as any is.
        $this->expectOutputRegex('/The extension "dbg" failed \(route GET \/price\): too much: 18/');
        self::assertSame(200, $this->request('POST', '/addons/extensions/dbg/enable', ['grant' => []], nonce: true)->get_status());
        $armed = $this->request('POST', '/addons/extensions/dbg/capture', ['what' => 'route', 'runs' => 2, 'minutes' => 5], nonce: true);
        self::assertSame(200, $armed->get_status(), (string) wp_json_encode($armed->get_data()));
        $capture = self::map(self::map($this->data($armed))['capture']);
        self::assertSame(['route', 2], [$capture['what'], $capture['left']]);

        self::readScriptedRoutes();
        $manager = get_current_user_id();
        wp_set_current_user(0);
        foreach (['2', '9', '3'] as $qty) {
            $this->request('GET', '/addons/x/dbg/price?qty=' . $qty);
        }
        wp_set_current_user($manager);

        $listed = $this->data($this->request('GET', '/addons/extensions/dbg/recordings'));
        $live = array_values(array_filter(self::rows($listed, 'recordings'), static fn(array $r): bool => $r['source'] === 'live'));
        self::assertSame([['route GET /price', 'error'], ['route GET /price', 'ok']], array_map(static fn(array $r): array => [$r['what'], $r['outcome']], $live), 'two runs, newest first; the third ran unrecorded');
        self::assertNull(self::map($listed)['capture'], 'used up, it ended by itself');
        // A live run reads the saved settings: the secret one never shows, even inside a text.
        $opened = $this->data($this->request('GET', '/addons/extensions/dbg/recordings/' . self::text($live[1]['id'])));
        $encoded = (string) wp_json_encode($opened);
        self::assertStringNotContainsString('tok-secret-1', $encoded);
        $marked = array_values(array_filter(self::rows($opened, 'steps'), static fn(array $s): bool => $s['k'] === 'debug'));
        self::assertSame('•••', $marked[0]['value'] ?? null);

        $this->request('POST', '/addons/extensions/dbg/capture', ['runs' => 1], nonce: true);
        self::assertSame(200, $this->request('DELETE', '/addons/extensions/dbg/capture', nonce: true)->get_status());
        $after = $this->data($this->request('GET', '/addons/extensions/dbg/recordings'));
        self::assertIsArray($after);
        self::assertNull($after['capture'], 'stopped');
    }

    /** @return array<string, mixed> */
    private static function map(mixed $data): array
    {
        self::assertIsArray($data);

        /** @var array<string, mixed> */
        return $data;
    }

    private static function text(mixed $value): string
    {
        self::assertTrue(\is_int($value) || \is_string($value));

        return (string) $value;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $data, string $key): array
    {
        self::assertIsArray($data);
        $rows = $data[$key] ?? null;
        self::assertIsArray($rows);

        /** @var list<array<string, mixed>> */
        return array_values($rows);
    }

}
