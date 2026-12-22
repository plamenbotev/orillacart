<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Staff\StaffRight;
use OrillaCart\Platform\WordPress\Extensions\AddedScreen;
use OrillaCart\Platform\WordPress\Extensions\RegisteredParts;
use OrillaCart\Shared\Security\Capability;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddedScreenTest extends TestCase
{
    private const string FILE = 'https://shop.example/wp-content/plugins/bookings/calendar.js';

    private RegisteredParts $parts;

    protected function setUp(): void
    {
        $this->parts = new RegisteredParts();
        $this->parts->staffRights['bookings_manage'] = new StaffRight('bookings_manage', 'Bookings', 'Moves appointments.');
    }

    public function testItAsksForTheRightItNames(): void
    {
        $asked = fn(Access|string $access): string => $this->added(new AdminScreen('bookings_calendar', 'Calendar', $access, self::FILE))->capability;

        self::assertSame(Capability::VIEW_ORDERS, $asked(Access::ViewOrders));
        self::assertSame(Capability::MANAGE_SHOP, $asked(Access::FullManager));
        self::assertSame(Capability::added('bookings_manage'), $asked('bookings_manage'));
        self::assertSame('orillacart-addon-bookings_calendar', $this->added(new AdminScreen('bookings_calendar', 'Calendar', Access::Orders, self::FILE))->slug());
    }

    #[DataProvider('notStaffs')]
    public function testOneThatIsNotForStaffIsRefused(Access|string $access): void
    {
        $this->expectException(\LogicException::class);
        $this->added(new AdminScreen('bookings_calendar', 'Calendar', $access, self::FILE));
    }

    /** @return iterable<string, array{Access|string}> */
    public static function notStaffs(): iterable
    {
        yield 'anyone' => [Access::Anyone];
        yield 'a customer' => [Access::Customer];
        yield 'a right nobody brought' => ['bookings_other'];
        yield 'a capability of WordPress' => ['read'];
        yield 'one of the shop\'s, as text' => ['view_orders'];
    }

    public function testASecondOfOneIdIsRefused(): void
    {
        $this->parts->screens['bookings_calendar'] = $this->added(new AdminScreen('bookings_calendar', 'Calendar', Access::Orders, self::FILE));

        $this->expectExceptionMessage('has the id of another (Calendar)');
        $this->added(new AdminScreen('bookings_calendar', 'Another', Access::Orders, self::FILE));
    }

    public function testOneWithoutATitleIsRefused(): void
    {
        $this->expectExceptionMessage('has no title to show');
        $this->added(new AdminScreen('bookings_calendar', ' ', Access::Orders, self::FILE));
    }

    #[DataProvider('ownFiles')]
    public function testItsFilesAreOnThisSite(string $url): void
    {
        self::assertSame($url, $this->added(new AdminScreen('bookings_calendar', 'Calendar', Access::Orders, $url, style: $url))->screen->script);
    }

    /** @return iterable<array{string}> */
    public static function ownFiles(): iterable
    {
        yield [self::FILE];
        yield ['http://SHOP.example:8888/wp-content/plugins/bookings/calendar.js?v=2&min=1'];
        yield ['/wp-content/plugins/bookings/calendar.js'];
    }

    #[DataProvider('otherFiles')]
    public function testAFileFromElsewhereIsRefused(string $url): void
    {
        foreach ([[$url, null], [self::FILE, $url]] as [$script, $style]) {
            try {
                $this->added(new AdminScreen('bookings_calendar', 'Calendar', Access::Orders, $script, style: $style));
                self::fail('It was taken.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('not an address on this site', $e->getMessage());
            }
        }
    }

    /** @return iterable<array{string}> */
    public static function otherFiles(): iterable
    {
        foreach (['', 'calendar.js', 'https://elsewhere.example/a.js', '//elsewhere.example/a.js', '/\\elsewhere.example/a.js', 'https://shop.example@elsewhere.example/a.js', 'https://shop.example\\@elsewhere.example/a.js', 'https://shop.example.elsewhere.example/a.js', 'https://shop.example', 'javascript:alert(1)//shop.example/', 'data:text/javascript,alert(1)', "/a.js\n", '/a.js" onload="x', "https:/\t/elsewhere.example/a.js"] as $url) {
            yield [$url];
        }
    }

    private function added(AdminScreen $screen): AddedScreen
    {
        return AddedScreen::of($screen, $this->parts, ['shop.example']);
    }
}
