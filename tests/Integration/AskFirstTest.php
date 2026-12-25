<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Shared\WordPress\AskFirst;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\CartFromReminder;
use PHPUnit\Framework\TestCase;

/**
 * A page that asks before a link is used goes on only for a post from the shop's own page (PLAN 1215): the cart
 * reminder's page took a post from any site, so another site could bring back a cart of its choosing unasked.
 */
final class AskFirstTest extends TestCase
{
    private const string FIELD = 'orillacart_test_answer';

    /** @var array<mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = [$this->server, [], []];
    }

    public function testOnlyAPostFromTheShopsOwnPageConfirms(): void
    {
        $home = (string) wp_parse_url(home_url('/'), \PHP_URL_SCHEME) . '://' . (string) wp_parse_url(home_url('/'), \PHP_URL_HOST);
        $port = wp_parse_url(home_url('/'), \PHP_URL_PORT);
        $home .= \is_int($port) ? ':' . $port : '';

        self::assertFalse($this->answered('GET', [self::FIELD => '1'], ['HTTP_SEC_FETCH_SITE' => 'same-origin']), 'a link opened is no answer');
        self::assertFalse($this->answered('POST', [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']), 'a post without the button');
        self::assertTrue($this->answered('POST', [self::FIELD => '1'], ['HTTP_SEC_FETCH_SITE' => 'same-origin']));
        self::assertFalse($this->answered('POST', [self::FIELD => '1'], ['HTTP_SEC_FETCH_SITE' => 'cross-site']), 'another site posted it');
        self::assertFalse($this->answered('POST', [self::FIELD => '1'], ['HTTP_SEC_FETCH_SITE' => 'same-site']), 'a neighbour on the same domain is another site');
        // A browser that does not say Sec-Fetch-Site is judged by its Origin.
        self::assertTrue($this->answered('POST', [self::FIELD => '1'], ['HTTP_ORIGIN' => $home]));
        self::assertFalse($this->answered('POST', [self::FIELD => '1'], ['HTTP_ORIGIN' => 'https://evil.example']));
        self::assertFalse($this->answered('POST', [self::FIELD => '1'], []), 'one that says neither is asked again');
    }

    public function testTheCartReminderAsksAgainForAnotherSitesPost(): void
    {
        $hook = SiteWiring::get(CartLinks::class);
        self::assertInstanceOf(CartFromReminder::class, $hook);
        $died = static fn(): \Closure => static function (mixed $message, mixed $title = '', mixed $arguments = []): never {
            throw new \DomainException((\is_array($arguments) && \is_int($arguments['response'] ?? null) ? $arguments['response'] : 500) . ' ' . (\is_string($message) ? $message : ''));
        };
        $redirect = static function (string $location): string {
            // Going on redirects to the cart: the test stops it here instead.
            if ($location !== '') {
                throw new \RuntimeException('went on');
            }

            return $location;
        };
        add_filter('wp_die_handler', $died);
        add_filter('wp_redirect', $redirect);
        $open = function (array $server) use ($hook): string {
            $_GET = [CartFromReminder::RECOVER => str_repeat('a', 64)];
            $_POST = [CartFromReminder::CONFIRM => '1'];
            $_SERVER = $this->server;
            unset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN']);
            // As a browser opens it: the link's own address, which going on redirects to without the code.
            $_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/cart/?' . CartFromReminder::RECOVER . '=' . str_repeat('a', 64)] + $server + $_SERVER;
            try {
                $hook();
            } catch (\DomainException $asked) {
                return $asked->getMessage();
            } catch (\RuntimeException $on) {
                return $on->getMessage();
            }

            return 'nothing';
        };
        try {
            $asked = $open(['HTTP_SEC_FETCH_SITE' => 'cross-site']);
            self::assertStringStartsWith('200 ', $asked, 'another site\'s post is asked again, not taken');
            self::assertStringContainsString('Bring back my cart', $asked);
            self::assertStringStartsWith('200 ', $open([]), 'a post that says not where it came from is asked again');
            self::assertSame('went on', $open(['HTTP_SEC_FETCH_SITE' => 'same-origin']), 'the button on the shop\'s own page goes on');
        } finally {
            remove_filter('wp_die_handler', $died);
            remove_filter('wp_redirect', $redirect);
        }
    }

    /** A link another site can open: it puts nothing in the cart until the visitor says so. */
    public function testACouponInALinkAsksToo(): void
    {
        $hook = SiteWiring::get(CartLinks::class);
        self::assertInstanceOf(CartFromReminder::class, $hook);
        $died = static fn(): \Closure => static function (mixed $message): never {
            throw new \DomainException(\is_string($message) ? $message : '');
        };
        add_filter('wp_die_handler', $died);
        $_GET = [CartFromReminder::COUPON => 'spring<b>'];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/cart/?' . CartFromReminder::COUPON . '=spring'] + $_SERVER;
        try {
            $hook();
            self::fail('used without asking');
        } catch (\DomainException $asked) {
            self::assertStringContainsString('Use the coupon', $asked->getMessage());
            self::assertStringNotContainsString('spring', $asked->getMessage(), 'the page says nothing the link wrote');
        } finally {
            remove_filter('wp_die_handler', $died);
        }
    }

    /**
     * @param array<string, string> $post
     * @param array<string, string> $headers
     */
    private function answered(string $method, array $post, array $headers): bool
    {
        $_SERVER = $this->server;
        unset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN']);
        $_SERVER = ['REQUEST_METHOD' => $method] + $headers + $_SERVER;
        $_POST = $post;

        return AskFirst::confirmed(self::FIELD);
    }
}
