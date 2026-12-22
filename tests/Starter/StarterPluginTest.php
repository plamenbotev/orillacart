<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Starter;

use Acme\Bookings\Plugin as Bookings;
use Acme\Bookings\Upkeep;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\WordPress\Extensions\AddedScreen;
use OrillaCart\Platform\WordPress\Extensions\AddOnStores;
use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Tests\Integration\AtOnce;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCart\Tests\Integration\SiteWiring;

/** The starter plugin (examples/orillacart-bookings, PLAN 1304) on the shop, loaded as WordPress loads a plugin. */
final class StarterPluginTest extends RestTestCase
{
    private const string ROUTES = '/addons/acme-bookings';
    private const string EMAIL = 'ada.bookings@example.com';

    private int $product = 0;
    private ?int $kept = null;
    private string $day = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->day = current_datetime()->modify('+9 days')->format('Y-m-d');
        $this->actAs('administrator');
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'A sitting', 'post_status' => 'publish']);
        self::assertIsInt($product);
        $this->product = $product;
        self::assertSame(200, $this->request('PUT', "/products/{$product}", ['price' => '10', 'type' => 'virtual'], nonce: true)->get_status());
    }

    protected function tearDown(): void
    {
        $this->actAs('administrator');
        $this->request('DELETE', '/test-data', nonce: true);
        if ($this->kept !== null) {
            // The shop lets nobody delete a paid order of a customer's.
            $wpdb = self::db();
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_invoices WHERE order_id = {$this->kept}");
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_orders WHERE id = {$this->kept}");
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_addon_acmebookings_slots WHERE order_id = {$this->kept}");
        }
        wp_delete_post($this->product, true);
        $this->work();
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        // Its table was made as WordPress loaded, before the suite kept the site as it was: gone once all is put back.
        register_shutdown_function(static function (): void {
            $wpdb = self::db();
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}orillacart_addon_" . Bookings::NAME . '_slots');
            foreach ([AddOnStores::OPTION, AddOnTables::OPTION] as $option) {
                $kept = get_option($option);
                update_option($option, array_diff_key(\is_array($kept) ? $kept : [], [Bookings::NAME => true]));
            }
        });
    }

    public function testATimeIsBookedOnceAndFreeAgainOnceCancelled(): void
    {
        $order = $this->order();
        $free = $this->times();
        self::assertCount(8, $free);
        self::assertStringStartsWith($this->day . 'T09:00:00', $free[0]);

        $booked = $this->book($order, $free[0], 'By the window');
        self::assertSame(201, $booked->get_status(), (string) wp_json_encode($booked->get_data()));
        self::assertSame(['order' => $order, 'starts_at' => $free[0], 'note' => 'By the window'], array_diff_key($this->data($booked), ['id' => 0]));
        self::assertSame(\array_slice($free, 1), $this->times());
        self::assertSame(409, $this->book($order, $free[0])->get_status(), 'taken');
        self::assertSame(409, $this->book($order, $this->day . 'T03:00:00+00:00')->get_status(), 'no hour of the shop\'s');
        self::assertSame(422, $this->book($order, 'soon')->get_status());
        self::assertSame([$this->data($booked)], $this->coming());

        $id = $this->data($booked)['id'];
        self::assertIsInt($id);
        self::assertSame(204, $this->request('DELETE', self::ROUTES . "/appointments/{$id}", nonce: true)->get_status());
        self::assertSame(404, $this->request('DELETE', self::ROUTES . "/appointments/{$id}", nonce: true)->get_status());
        self::assertSame($free, $this->times());
    }

    public function testTwoWhoTakeOneTimeAtOnceAreOneBooking(): void
    {
        $one = $this->order();
        $time = $this->times()[2];
        $user = get_current_user_id();
        $ask = AtOnce::request('POST', self::ROUTES . '/appointments', ['order' => $one, 'starts_at' => $time], user: $user);

        $answers = AtOnce::together($ask, $ask, $ask);

        $statuses = array_column($answers, 'status');
        sort($statuses);
        self::assertSame([201, 409, 409], $statuses, (string) wp_json_encode($answers));
        self::assertCount(1, $this->coming());
    }

    public function testACustomerBooksWithTheirOwnPaidOrderAndSeesNoList(): void
    {
        $order = $this->order();
        $unpaid = $this->order(paid: false);
        $time = $this->times()[0];
        self::assertSame(409, $this->book($unpaid, $time)->get_status());

        wp_set_current_user(0);
        self::assertSame(401, $this->book($order, $time)->get_status());
        $this->actAs('subscriber');
        self::assertSame(404, $this->book($order, $time)->get_status(), 'another\'s order');
        foreach (['subscriber', ShopCapabilities::ORDER_DESK] as $role) {
            $this->actAs($role);
            self::assertSame(403, $this->request('GET', self::ROUTES . '/appointments')->get_status(), $role);
        }
    }

    public function testTheCustomerIsRemindedADayBefore(): void
    {
        $order = $this->order(test: false);
        self::assertSame(201, $this->book($order, $this->times()[1])->get_status());
        $this->sentMail();
        $this->work();
        self::assertSame([], $this->reminders(), 'it is not the day');

        $this->makeDue();
        $this->work();

        self::assertCount(1, $this->reminders());
        self::assertStringContainsString('We look forward to seeing you', $this->reminders()[0]);
    }

    public function testWhatIsBookedGoesWithARefundedOrder(): void
    {
        $order = $this->order();
        $free = $this->times();
        self::assertSame(201, $this->book($order, $free[3])->get_status());

        $refund = $this->request('POST', "/orders/{$order}/refunds", ['amount' => $this->data($this->request('GET', "/orders/{$order}"))['total'], 'outside' => true], nonce: true);
        self::assertLessThan(300, $refund->get_status(), (string) wp_json_encode($refund->get_data()));
        $this->work();

        self::assertSame($free, $this->times());
        self::assertSame([], $this->coming());
    }

    public function testAnErasedPersonLeavesNoSlotTaken(): void
    {
        $order = $this->order();
        $free = $this->times();
        self::assertSame(201, $this->book($order, $free[3])->get_status());
        $container = self::kernel()->container();
        $data = $container->get(\OrillaCart\Customers\Application\PersonalData::class);
        self::assertInstanceOf(\OrillaCart\Customers\Application\PersonalData::class, $data);
        $exported = (string) wp_json_encode($data->export(self::EMAIL, 1));
        self::assertStringContainsString($this->day, $exported);

        $data->erase(self::EMAIL, 1);

        self::assertSame($free, $this->times());
        self::assertSame([], $this->coming());
    }

    public function testItsScreenAndItsRightAreInTheShop(): void
    {
        $extensions = SiteWiring::get(WordPressExtensions::class);

        self::assertContains('acme_bookings', array_map(static fn(AddedScreen $added): string => $added->screen->id, $extensions->adminScreens()));
        self::assertTrue(array_any(array_keys($extensions->schedules()), static fn(string $key): bool => str_contains($key, Upkeep::class)));
        self::assertTrue(current_user_can('orillacart_addon_' . Bookings::RIGHT));
    }

    /** @return list<string> */
    private function times(): array
    {
        return array_values(array_filter($this->data($this->request('GET', self::ROUTES . '/times/' . $this->day)), \is_string(...)));
    }

    private function book(int $order, string $time, string $note = ''): \WP_REST_Response
    {
        return $this->request('POST', self::ROUTES . '/appointments', ['order' => $order, 'starts_at' => $time] + ($note === '' ? [] : ['note' => $note]), nonce: true);
    }

    /** @return array<mixed> */
    private function coming(): array
    {
        $list = $this->data($this->request('GET', self::ROUTES . '/appointments'))['appointments'] ?? null;
        self::assertIsArray($list);

        return $list;
    }

    /** @return list<string> */
    private function reminders(): array
    {
        return array_column(array_filter($this->sentMail(), static fn(array $mail): bool => $mail['subject'] === 'Your appointment'), 'message');
    }

    private function work(): void
    {
        $runner = SiteWiring::get(JobRunner::class);
        while ($runner->work([RunAddOnWork::QUEUE], 100, 'test')->count() > 0);
    }

    private function makeDue(): void
    {
        $wpdb = self::db();
        // A booking a test before this one left goes too: its job finds nothing and does nothing.
        self::assertGreaterThan(0, $wpdb->query("UPDATE {$wpdb->prefix}orillacart_jobs SET available_at = '2020-01-01 00:00:00' WHERE queue = '" . RunAddOnWork::QUEUE . "' AND payload LIKE '%" . Upkeep::REMIND . "%'"));
    }

    private function order(bool $paid = true, bool $test = true): int
    {
        $billing = ['first_name' => 'Ada', 'last_name' => 'Buyer', 'street' => '1 Main St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'];
        $placed = $this->request('POST', '/orders', ['email' => self::EMAIL, 'billing' => $billing, 'items' => [['product_id' => $this->product, 'quantity' => 1]], 'paid' => $paid, 'test' => $test], nonce: true);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $number = $this->data($placed)['number'];
        self::assertIsInt($number);

        $this->kept = $test ? $this->kept : $number;

        return $number;
    }

    private static function db(): \wpdb
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }
}
