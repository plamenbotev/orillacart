<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Customers\Application\FinishErasure;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\ExtensionWork;

/**
 * What an extension keeps of a person besides what names the customer or an order of theirs is the extension's to give
 * for the export (`personal_data`) and to forget when they are erased (`on person_erased`, PLAN 899, 1432).
 */
final class ExtensionErasureNoticeTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "callers" { name: "Callers", language: 1, needs: { customers: read } }
        # Who called, by a key made of their email: only the extension knows whose it is.
        object "caller" { fields: { key: text, phone: text }, index: [key] }

        fn key_of(email) { return email|lower|replace({ "@": " at " }) }

        personal_data fn(person) {
          if person.email == "down@example.com" { fail unavailable("the service is down") }
          return objects.caller.query({ where: { key: key_of(person.email) } })|map(fn(c) { return { phone: c.phone } })
        }

        on person_erased fn(event) {
          if event.person == "down@example.com" { fail unavailable("the service is down") }
          for c in objects.caller.query({ where: { key: key_of(event.person) } }) { objects.caller.delete(c.id) }
          jobs.forget("ring", { who: event.person })
          return true
        }

        job "ring" fn(payload) { return payload }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/callers', nonce: true);
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'callers', 'name' => 'Callers', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $enabled = $this->enableExtension('callers', ['customers:read']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/callers', nonce: true);
        // What an erasure that was refused left to be tried again.
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', FinishErasure::TYPE));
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

        self::assertTrue(self::erased('Ann@Example.com')['done'] ?? null);
        self::assertNull($store->find(RecordOwner::plugin('extensions', 'callers'), 'caller', $theirs->id), 'it forgets what it knows of them');
        self::assertNotNull($store->find(RecordOwner::plugin('extensions', 'callers'), 'caller', $others->id));
        self::assertSame(0, $this->jobs()->unfinished(FinishErasure::TYPE));
    }

    /** Code switched off never runs, so what it keeps could not be forgotten: the shop says so and erases nobody. */
    public function testWhileTheExtensionIsOffNobodyIsErasedAndNoAccountGoes(): void
    {
        self::assertSame(200, $this->request('POST', '/addons/extensions/callers/disable', nonce: true)->get_status());
        foreach (['wp_privacy_personal_data_erasers', 'wp_privacy_personal_data_exporters'] as $filter) {
            $answer = self::tool($filter)('ann@example.com', 1);
            self::assertInstanceOf(\WP_Error::class, $answer);
            self::assertStringContainsString('"Callers" keeps data of people and is not running', $answer->get_error_message());
        }

        // Its files say it keeps nothing any more, but it ran with those that kept something.
        self::assertSame(200, $this->request('PUT', '/addons/extensions/callers/files/main.ocs', ['content' => "extension \"callers\" { name: \"Callers\" }\non person_erased nothing\n"], nonce: true)->get_status());
        self::assertInstanceOf(\WP_Error::class, self::tool('wp_privacy_personal_data_erasers')('ann@example.com', 1));

        self::assertLessThan(300, $this->request('DELETE', '/addons/extensions/callers', nonce: true)->get_status());
        self::assertIsArray(self::tool('wp_privacy_personal_data_erasers')('ann@example.com', 1), 'gone with what it kept');
    }

    public function testAnAnswerThatSaysNothingOfThePersonIsTheExtensionsFailure(): void
    {
        $this->expectOutputRegex('/The extension "callers" failed \(on person_erased\): on person_erased did not say whether it is done/');
        self::assertSame(200, $this->request('PUT', '/addons/extensions/callers/files/main.ocs', ['content' => str_replace('return true', 'return event.arguments', self::SCRIPT)], nonce: true)->get_status());
        self::assertSame(200, $this->enableExtension('callers', ['customers:read'])->get_status());
        $answer = self::tool('wp_privacy_personal_data_erasers')('ann@example.com', 1);
        self::assertInstanceOf(\WP_Error::class, $answer, 'nobody knows what became of the person');
        self::assertStringContainsString('"Callers" could not erase', $answer->get_error_message());

        $runs = (string) wp_json_encode($this->data($this->request('GET', '/addons/extensions/callers/runs')));
        self::assertStringContainsString('did not say whether it is done', $runs);
        self::assertStringNotContainsString('ann@example.com', $runs);
    }

    /** PLAN 1442: the person is told that it is everything, so it is everything or nothing. */
    public function testWhileOneCannotSayWhatItKeepsNoExportIsMade(): void
    {
        $this->expectOutputRegex('/An export is not made: "Callers" did not say what it keeps of the person/');
        $answer = self::tool('wp_privacy_personal_data_exporters')('down@example.com', 1);
        self::assertInstanceOf(\WP_Error::class, $answer);
        self::assertStringContainsString('"Callers" could not say what it holds', $answer->get_error_message());
    }

    public function testTheHandlerTakesBackTheJobsThatNameThePerson(): void
    {
        $shop = self::kernel()->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $shop);
        foreach (['ann@example.com', 'bo@example.com'] as $who) {
            $shop->jobs()->push(ExtensionWork::RUN, ['callers', 'job ring', ['job', 'ring', 0], [['who' => $who, 'note' => 'call back']]], new \DateTimeImmutable('+1 day'), 'ring-' . $who);
        }
        self::erased('ann@example.com');

        self::assertFalse($shop->jobs()->cancel(ExtensionWork::RUN, 'ring-ann@example.com'), 'taken back');
        self::assertTrue($shop->jobs()->cancel(ExtensionWork::RUN, 'ring-bo@example.com'), 'another person\'s waits');
    }

    /** PLAN 1441: the shop's part waits for every extension's, and so does the account. */
    public function testWhileOneCannotForgetTheErasureStaysOpenAndItsJobFinishesItLater(): void
    {
        $this->expectOutputRegex('/An erasure is not done: "Callers" did not erase what it keeps of the person/');
        $user = wp_insert_user(['user_login' => 'down-1441', 'user_pass' => wp_generate_password(), 'user_email' => 'down@example.com']);
        self::assertIsInt($user);
        $answer = self::tool('wp_privacy_personal_data_erasers')('down@example.com', 1);
        self::assertInstanceOf(\WP_Error::class, $answer);
        self::assertStringContainsString('goes on trying by itself', $answer->get_error_message());
        self::assertSame(1, $this->jobs()->pending(FinishErasure::TYPE));

        $stopped = static fn(): \Closure => static function (string $message): never {
            throw new \RuntimeException($message);
        };
        add_filter('wp_die_handler', $stopped);
        try {
            do_action('delete_user', $user, null, get_userdata($user));
            self::fail('The account may go.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Callers', $e->getMessage());
        } finally {
            remove_filter('wp_die_handler', $stopped);
        }

        self::assertSame(200, $this->request('PUT', '/addons/extensions/callers/files/main.ocs', ['content' => str_replace('down@example.com', 'nobody@example.com', self::SCRIPT)], nonce: true)->get_status());
        self::assertSame(200, $this->enableExtension('callers', ['customers:read'])->get_status());
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('UPDATE %i SET available_at = %s WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', gmdate('Y-m-d H:i:s', time() - 60), FinishErasure::TYPE));
        $this->work();
        self::assertSame(0, $this->jobs()->unfinished(FinishErasure::TYPE), 'done, and their email is not kept');
        require_once ABSPATH . 'wp-admin/includes/user.php';
        self::assertTrue(wp_delete_user($user));
    }

    /** @return array<mixed> */
    private static function erased(string $email): array
    {
        $answer = self::tool('wp_privacy_personal_data_erasers')($email, 1);
        self::assertIsArray($answer, $answer instanceof \WP_Error ? $answer->get_error_message() : '');

        return $answer;
    }

    private function jobs(): Jobs
    {
        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);

        return $jobs;
    }

    private function work(): void
    {
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work([FinishErasure::queue()], 100, 'test')->count() > 0);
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
