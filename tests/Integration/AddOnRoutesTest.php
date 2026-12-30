<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Extension\RoutingAddOn;

/**
 * The routes and the staff right of an add-on (design 84, PLAN 1297), through the site's REST server: the test site's
 * add-on registers them (RoutingAddOn).
 */
final class AddOnRoutesTest extends RestTestCase
{
    private const string RIGHT = 'orillacart_addon_test_bookings';

    /** @var list<string> */
    private array $roles = [];

    protected function tearDown(): void
    {
        foreach ($this->roles as $slug) {
            $user = get_user_by('login', 'orillacart_' . $slug);
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            remove_role($slug);
        }
        parent::tearDown();
    }

    /** The answer as the caller reads it: the shop keeps its empty objects apart from lists until it is JSON. */
    private static function sent(\WP_REST_Response $answer): mixed
    {
        return json_decode((string) wp_json_encode($answer->get_data()), true);
    }

    public function testAVisitorCallsWhatIsAnyonesWithinItsLimit(): void
    {
        $answer = $this->request('GET', '/addons/test-shop/notes/a%20b?page=2');

        self::assertSame(200, $answer->get_status());
        self::assertSame(['id' => 'a b', 'query' => ['page' => '2'], 'user' => null], self::sent($answer));
        $this->request('GET', '/addons/test-shop/notes/2');
        $this->request('GET', '/addons/test-shop/notes/3');
        self::assertSame(429, $this->request('GET', '/addons/test-shop/notes/4')->get_status(), 'the route says three');
    }

    public function testAVisitorsChangeNeedsTheShopsNonceAndIsCounted(): void
    {
        self::assertSame(403, $this->request('POST', '/addons/test-shop/notes', ['text' => 'Hi'])->get_status());

        $answer = $this->request('POST', '/addons/test-shop/notes', ['text' => 'Hi'], nonce: true);

        self::assertSame(['body' => ['text' => 'Hi'], 'raw' => '{"text":"Hi"}', 'type' => 'application/json'], self::sent($answer));
        $few = static fn(array $limits): array => ['addon_public' => [1, 600]] + $limits;
        add_filter('orillacart_rate_limits', $few);
        try {
            self::assertSame(429, $this->request('POST', '/addons/test-shop/notes', ['text' => 'Hi'], nonce: true)->get_status());
        } finally {
            remove_filter('orillacart_rate_limits', $few);
        }
    }

    public function testAnotherServerCallsWithoutANonceForNobodyAndIsCounted(): void
    {
        self::assertSame(['raw' => '{"event":"paid"}', 'user' => null], self::sent($this->request('POST', '/addons/test-shop/told', ['event' => 'paid'])));
        $this->actAs('administrator');
        self::assertSame(['raw' => '{"event":"paid"}', 'user' => null], self::sent($this->request('POST', '/addons/test-shop/told', ['event' => 'paid'], nonce: true)), 'whoever is logged in');
        self::assertSame(429, $this->request('POST', '/addons/test-shop/told', ['event' => 'paid'])->get_status());
    }

    public function testACustomersRouteTellsWhoTheyAre(): void
    {
        self::assertSame(401, $this->request('GET', '/addons/test-shop/mine')->get_status());
        $id = $this->actAs('subscriber');
        self::assertSame(['user' => $id], self::sent($this->request('GET', '/addons/test-shop/mine')));
    }

    public function testStaffCallWhatTheirRoleHoldsOfTheShopsRights(): void
    {
        $this->actAs('subscriber');
        self::assertSame(403, $this->request('GET', '/addons/test-shop/orders')->get_status());
        $this->actAs(ShopCapabilities::CATALOG_EDITOR);
        self::assertSame(403, $this->request('GET', '/addons/test-shop/orders')->get_status());
        $this->actAs(ShopCapabilities::ORDER_DESK);
        self::assertSame(200, $this->request('GET', '/addons/test-shop/orders')->get_status());
    }

    public function testAnAddOnsRightIsAFullManagersUntilTheOwnerGivesItToARole(): void
    {
        $cancel = fn(): int => $this->request('DELETE', '/addons/test-shop/bookings/7', nonce: true)->get_status();
        foreach ([[ShopCapabilities::ORDER_DESK, 403], [ShopCapabilities::SHOP_MANAGER, 204], ['administrator', 204]] as [$role, $status]) {
            $this->actAs($role);
            self::assertSame($status, $cancel(), $role);
        }

        $answer = $this->request('POST', '/staff-roles', ['name' => 'Front desk', 'rights' => [self::RIGHT]], nonce: true)->get_data();
        self::assertIsArray($answer);
        self::assertSame([['right' => self::RIGHT, 'name' => 'Bookings', 'covers' => 'Cancels test bookings.']], $answer['added']);
        self::assertIsArray($answer['roles']);
        $made = array_find($answer['roles'], static fn(mixed $role): bool => \is_array($role) && $role['name'] === 'Front desk');
        self::assertIsArray($made);
        self::assertIsString($made['slug']);
        $this->roles[] = $made['slug'];
        self::assertSame([self::RIGHT], $made['rights']);

        $this->actAs($made['slug']);
        self::assertSame(204, $cancel());
        self::assertTrue(current_user_can(Capability::STAFF), 'they work in the shop');
        self::assertFalse(current_user_can(Capability::VIEW_ORDERS), 'and hold nothing of the shop\'s');
        self::assertSame(403, $this->request('GET', '/staff-roles')->get_status());
    }

    public function testAFileATextAndARedirectAreSentAsTheyAre(): void
    {
        $file = $this->request('GET', '/addons/test-shop/files/2027/may%20days.csv');
        self::assertSame(200, $file->get_status());
        self::assertSame('text/csv; charset=utf-8', $file->get_headers()['Content-Type'] ?? null);
        self::assertStringStartsWith('attachment; filename="may_days.csv"', self::header($file, 'Content-Disposition'));
        self::assertSame("a;b\r\n", $this->served('/addons/test-shop/files/2027/may%20days.csv', $file));

        $text = $this->request('GET', '/addons/test-shop/challenge');
        self::assertSame('<token>', $this->served('/addons/test-shop/challenge', $text));
        self::assertSame('max-age=60', self::header($text, 'cache-control'));

        $onward = $this->request('GET', '/addons/test-shop/onward?to=' . rawurlencode(home_url('/shop/')));
        self::assertSame([303, home_url('/shop/')], [$onward->get_status(), self::header($onward, 'Location')]);
        [$elsewhere, $log] = self::withLog(fn(): \WP_REST_Response => $this->request('GET', '/addons/test-shop/onward?to=' . rawurlencode('https://evil.example/')));
        self::assertSame(500, $elsewhere->get_status());
        self::assertStringContainsString('evil.example', $log);
        $this->actAs('subscriber');
        self::assertSame(409, $this->request('GET', '/addons/test-shop/onward?to=/')->get_status(), 'a script would follow it as them');
    }

    public function testARouteTakesFilesAndPatternsAndMayBeMadeAtRunTime(): void
    {
        self::assertSame(['method' => 'GET'], self::sent($this->request('GET', '/addons/test-shop/run-time')));
        self::assertSame(404, $this->request('GET', '/addons/test-shop/moves/seven')->get_status());

        $this->actAs(ShopCapabilities::ORDER_DESK);
        self::assertSame(['id' => 7, 'read_only' => false], self::sent($this->request('GET', '/addons/test-shop/moves/7')));
        $path = tempnam(sys_get_temp_dir(), 'oc-test');
        self::assertIsString($path);
        file_put_contents($path, 'hello');
        try {
            $answer = $this->upload('/addons/test-shop/photos', $path, 'me.txt');
            self::assertSame([201, ['name' => 'me.txt', 'size' => 5, 'text' => 'hello']], [$answer->get_status(), self::sent($answer)]);
            self::assertSame(['name' => null, 'size' => null, 'text' => null], self::sent($this->upload('/addons/test-shop/photos', __FILE__, 'me.txt', genuine: false)), 'a path PHP did not receive is no file');
        } finally {
            unlink($path);
        }
    }

    private static function header(\WP_REST_Response $answer, string $name): string
    {
        $value = array_change_key_case($answer->get_headers())[strtolower($name)] ?? '';
        self::assertIsString($value);

        return $value;
    }

    /** What WordPress writes for the answer, once the headers are sent. */
    private function served(string $route, \WP_REST_Response $answer): string
    {
        $server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        ob_start();
        try {
            $served = apply_filters('rest_pre_serve_request', false, $answer, new \WP_REST_Request('GET', self::NAMESPACE . $route), rest_get_server());
        } finally {
            $body = (string) ob_get_clean();
            $_SERVER = $server;
        }
        self::assertTrue($served);

        return $body;
    }

    public function testARefusalIsShownAndAFailureIsLoggedAndNotShown(): void
    {
        $refused = $this->request('GET', '/addons/test-shop/refuses');
        self::assertSame(404, $refused->get_status());
        self::assertIsArray($refused->get_data());
        self::assertSame('There is no such note.', $refused->get_data()['message']);

        [$failed, $log] = self::withLog(fn(): \WP_REST_Response => $this->request('GET', '/addons/test-shop/fails'));
        self::assertSame(500, $failed->get_status());
        self::assertStringNotContainsString('calendar', (string) wp_json_encode($failed->get_data()));
        self::assertStringContainsString('The calendar did not answer.', $log);
        self::assertStringContainsString(basename(str_replace('\\', '/', RoutingAddOn::class)), $log . RoutingAddOn::class);
    }
}
