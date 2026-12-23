<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;

/**
 * The customer's account made of blocks (design 86): what a visitor sees, what a customer does, and the section they
 * chose, each as the owner arranged it.
 */
final class AccountInBlocksTest extends RestTestCase
{
    private const string ARRANGED = '<!-- wp:orillacart/account -->'
        . '<!-- wp:orillacart/account-visitor --><!-- wp:paragraph --><p>Welcome back!</p><!-- /wp:paragraph --><!-- wp:orillacart/account-login /--><!-- /wp:orillacart/account-visitor -->'
        . '<!-- wp:orillacart/account-customer --><!-- wp:orillacart/account-sections -->'
        . '<!-- wp:orillacart/account-orders --><!-- wp:orillacart/account-address-book /--><!-- wp:orillacart/account-order-list /--><!-- /wp:orillacart/account-orders -->'
        . '<!-- wp:orillacart/account-order --><!-- wp:orillacart/account-order-heading /--><!-- wp:paragraph --><p>Questions? Call us.</p><!-- /wp:paragraph --><!-- wp:orillacart/order --><!-- wp:orillacart/order-items /--><!-- /wp:orillacart/order --><!-- /wp:orillacart/account-order -->'
        . '<!-- /wp:orillacart/account-sections --><!-- wp:orillacart/account-menu /--><!-- /wp:orillacart/account-customer -->'
        . '<!-- /wp:orillacart/account -->';

    protected function setUp(): void
    {
        parent::setUp();
        // WordPress's login form asks for it.
        $_SERVER['HTTP_HOST'] ??= 'localhost';
    }

    protected function tearDown(): void
    {
        $_GET = [];
        parent::tearDown();
    }

    public function testAVisitorSeesTheWaysInAndACustomerTheirSections(): void
    {
        wp_set_current_user(0);
        $visitor = do_blocks('<!-- wp:orillacart/account /-->');
        self::assertSame(['account-login', 'account-register', 'account-find-order'], \array_slice(self::parts($visitor), 0, 3));
        self::assertNotContains('account-menu', self::parts($visitor));

        $this->actAs(WordPressAccounts::ROLE);
        foreach (['orders' => 'account-order-list', 'downloads' => 'account-files', 'addresses' => 'account-address-book', 'emails' => 'account-email-choices', 'no-such' => 'account-order-list', 'assistants' => 'account-order-list'] as $section => $part) {
            $_GET = ['section' => $section];
            self::assertSame(['account-menu', $part], self::parts(do_blocks('<!-- wp:orillacart/account /-->')), $section);
        }
    }

    public function testTheOwnersArrangementShows(): void
    {
        wp_set_current_user(0);
        $visitor = do_blocks(self::ARRANGED);
        self::assertStringContainsString('Welcome back!', $visitor);
        self::assertSame(['account-login'], self::parts($visitor));

        $this->actAs(WordPressAccounts::ROLE);
        $customer = do_blocks(self::ARRANGED);
        self::assertStringNotContainsString('Welcome back!', $customer);
        self::assertSame(['account-address-book', 'account-order-list', 'account-menu'], self::parts($customer), 'a part goes in any section');

        $_GET = ['section' => 'emails'];
        self::assertSame(['account-email-choices', 'account-menu'], self::parts(do_blocks(self::ARRANGED)), 'a section the page does not hold is drawn as the shop has it');

        $_GET = ['order' => '999999'];
        $order = do_blocks(self::ARRANGED);
        self::assertStringContainsString('There is no such order in your account.', $order);
        self::assertStringContainsString('Questions? Call us.', $order);
        self::assertNotContains('order-items', self::parts($order));
    }

    public function testAPartShowsNothingToWhomItIsNotFor(): void
    {
        $both = '<!-- wp:orillacart/account-login /--><!-- wp:orillacart/account-order-list /-->';
        $this->actAs(WordPressAccounts::ROLE);
        self::assertSame('', do_blocks($both), 'outside the account');
        self::assertSame(['account-order-list'], self::parts(do_blocks("<!-- wp:orillacart/account --><!-- wp:orillacart/account-customer -->{$both}<!-- /wp:orillacart/account-customer --><!-- /wp:orillacart/account -->")));
        wp_set_current_user(0);
        self::assertSame(['account-login'], self::parts(do_blocks("<!-- wp:orillacart/account --><!-- wp:orillacart/account-visitor -->{$both}<!-- /wp:orillacart/account-visitor --><!-- /wp:orillacart/account -->")));
    }

    public function testTheEditorDrawsThePartsFromAnExample(): void
    {
        $this->actAs('administrator');
        foreach ([
            'login' => 'orillacart-login', 'register' => 'data-orillacart-register', 'find-order' => 'data-orillacart-find-order', 'menu' => 'Downloads', 'order-list' => '#1001',
            'order-heading' => 'Order #1001', 'files' => 'An example file', 'address-book' => 'Springfield', 'email-choices' => 'newsletter', 'assistant-list' => 'assistant.example',
            'tax-certificates' => 'EX-1001',
        ] as $part => $shown) {
            self::assertStringContainsString($shown, do_blocks("<!-- wp:orillacart/account-{$part} {\"preview\":true} /-->"), $part);
        }
    }

    /**
     * @return list<string>
     */
    private static function parts(string $html): array
    {
        preg_match_all('/data-orillacart-part="([a-z-]+)"/', $html, $found);

        return $found[1];
    }
}
