<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Tests\Integration\RestTestCase;

/**
 * What an extension keeps of a person that the shop cannot find, by a reference or by their email, is the
 * extension's to give for the export (`personal_data`) and to forget when they are erased (`on person_erased`,
 * PLAN 899).
 */
final class ExtensionErasureNoticeTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "callers" { name: "Callers", language: 1, needs: { customers: read } }
        # Who called, by a key made of their email: no reference, and no email the shop could look for.
        object "caller" { fields: { key: text, phone: text }, index: [key] }

        fn key_of(email) { return email|lower|replace({ "@": " at " }) }

        personal_data fn(person) {
          return objects.caller.query({ where: { key: key_of(person.email) } })|map(fn(c) { return { phone: c.phone } })
        }

        on person_erased fn(event) {
          if event.person == "down@example.com" { fail unavailable("the service is down") }
          for c in objects.caller.query({ where: { key: key_of(event.person) } }) { objects.caller.delete(c.id) }
        }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/callers', nonce: true);
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'callers', 'name' => 'Callers', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $enabled = $this->request('POST', '/addons/extensions/callers/enable', ['grant' => ['customers:read']], nonce: true);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/callers', nonce: true);
        parent::tearDown();
    }

    public function testAnExtensionGivesAndForgetsWhatOnlyItKnowsOfAPerson(): void
    {
        $container = self::kernel()->container();
        $store = $container->get(ObjectStore::class);
        self::assertInstanceOf(ObjectStore::class, $store);
        [$theirs, $others] = self::saved($container, static fn(): array => [
            $store->create(RecordOwner::plugin('extensions', 'callers'), 'caller', ['key' => 'ann at example.com', 'phone' => '555 0100'], ['key']),
            $store->create(RecordOwner::plugin('extensions', 'callers'), 'caller', ['key' => 'bo at example.com', 'phone' => '555 0199'], ['key']),
        ]);

        $exported = (string) wp_json_encode(self::tool('wp_privacy_personal_data_exporters')('Ann@Example.com', 1));
        self::assertStringContainsString('555 0100', $exported, 'the export holds what the extension said it keeps of them');
        self::assertStringNotContainsString('555 0199', $exported);

        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);
        $before = $jobs->pending(RunAddOnWork::TYPE);
        self::tool('wp_privacy_personal_data_erasers')('Ann@Example.com', 1);
        self::assertNotNull($store->find(RecordOwner::plugin('extensions', 'callers'), 'caller', $theirs->id), 'the shop cannot find it: no reference, no email');
        self::assertSame($before + 1, $jobs->pending(RunAddOnWork::TYPE), 'the extension is told, in a job');

        $this->work();
        self::assertNull($store->find(RecordOwner::plugin('extensions', 'callers'), 'caller', $theirs->id), 'and forgets what it knows of them');
        self::assertNotNull($store->find(RecordOwner::plugin('extensions', 'callers'), 'caller', $others->id));
        self::assertSame(0, $jobs->pending(RunAddOnWork::TYPE));
    }

    public function testANoticeThatFailsForGoodIsNotKeptWithTheErasedEmail(): void
    {
        $this->expectOutputRegex('/extensions_tell_erased \(extension: callers, what: on person_erased\) failed and is not kept/');
        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);
        $before = $jobs->pending(RunAddOnWork::TYPE);
        self::tool('wp_privacy_personal_data_erasers')('down@example.com', 1);
        self::assertSame($before + 1, $jobs->pending(RunAddOnWork::TYPE));

        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        // Each attempt says the service is down; the wait between them is skipped here.
        for ($attempt = 0; $attempt < 6; ++$attempt) {
            $wpdb->query((string) $wpdb->prepare('UPDATE %i SET available_at = %s WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', gmdate('Y-m-d H:i:s', time() - 60), RunAddOnWork::TYPE));
            $this->work();
        }

        self::assertSame(0, $jobs->pending(RunAddOnWork::TYPE), 'let go at its last attempt');
        self::assertSame('0', (string) $wpdb->get_var((string) $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE payload LIKE %s', $wpdb->prefix . 'orillacart_failed_jobs', '%down@example.com%')), 'and not kept as failed, where its payload would hold the email');
    }

    public function testANoticeWhoseWorkerStoppedIsNotKeptEither(): void
    {
        self::tool('wp_privacy_personal_data_erasers')('ann@example.com', 1);
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        // Claimed more often than its attempts allow: the runner itself gives the job up, the handler never asked.
        $wpdb->query((string) $wpdb->prepare('UPDATE %i SET attempts = 9 WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', RunAddOnWork::TYPE));
        $this->work();

        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);
        self::assertSame(0, $jobs->pending(RunAddOnWork::TYPE));
        self::assertSame('0', (string) $wpdb->get_var((string) $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE payload LIKE %s', $wpdb->prefix . 'orillacart_failed_jobs', '%ann@example.com%')));
    }

    private function work(): void
    {
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work([RunAddOnWork::QUEUE], 100, 'test')->count() > 0);
    }

    /**
     * @param non-empty-string $filter
     *
     * @return callable(string, int): mixed
     */
    private static function tool(string $filter): callable
    {
        $tools = apply_filters($filter, []);
        self::assertIsArray($tools);
        $tool = $tools['orillacart'] ?? null;
        self::assertIsArray($tool);
        self::assertIsCallable($tool['callback']);

        return $tool['callback'];
    }

}
