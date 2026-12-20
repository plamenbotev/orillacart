<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress\Hooks;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Cart\Application\CartJoins;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Shared\Http\SiteCookies;
use OrillaCart\Shared\I18n\AskedLanguage;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ShopperCurrency;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;

/**
 * A session's continue_url (design 75): gives its cart to this browser and opens the shop's checkout, filled with
 * the buyer and address the agent gave (AgentCheckoutPrefills), for the buyer to review and pay. It works while the
 * session is open and as often as it is opened: the agent goes on changing the same cart, and a link preview that
 * opens it takes nothing from the buyer. Once the buyer logged in with the cart, it is their account's: the link
 * opens their checkout and gives the browser nothing. A link that is not the session's, or a session that is over,
 * opens the shop.
 */
#[AsHook('template_redirect', priority: 0)]
final readonly class AgentHandover
{
    public function __construct(
        private AgentCheckouts $checkouts,
        private WordPressAgentEndpoints $endpoints,
        private ShopLinks $links,
        private ShopperCurrency $currency,
        private CartJoins $carts,
        private Shopper $shopper,
        private AskedLanguage $language,
    ) {}

    /**
     * The shop's checkout in the language the buyer reads, when the agent said one the shop has (PLAN 1177): the
     * page's translation, through the shop's translation plugin. Otherwise the shop's own.
     */
    public function checkoutUrl(string $id): string
    {
        return $this->inLanguageOf($id, fn(): string => $this->links->pages()['checkout'] ?? home_url('/'));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function inLanguageOf(string $id, \Closure $work): mixed
    {
        $code = $this->checkouts->languageOf($id);

        return $code === null ? $work() : $this->language->in($code, $work);
    }

    /** The field of the button that takes the cart. */
    public const string CONFIRM = 'orillacart_take_cart';

    /** The page that asks before the cart is taken: one button, posting back to the same address. */
    private function ask(): never
    {
        header('X-Robots-Tag: noindex');
        $form = \sprintf(
            '<p>%s</p><form method="post"><input type="hidden" name="%s" value="1"><p><button type="submit" class="button">%s</button></p></form>',
            esc_html__('An assistant prepared a cart for you at this shop. Opening it adds its items to the cart in this browser. At checkout, check the items, the name and the delivery address before you pay: they are what the assistant gave.', 'orillacart'),
            esc_attr(self::CONFIRM),
            esc_html__('Open the cart', 'orillacart'),
        );
        // Shown in no frame of another site's, where a click could be led onto the button.
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");
        wp_die($form, esc_html__('A cart prepared for you', 'orillacart'), ['response' => 200]);
    }

    /**
     * Whether the buyer pressed the button on the shop's own page: a form posted from this site. Another site's
     * page can post the same field (the request needs no cookie, so none protects it), and whoever made the
     * session would have the cart opened unasked; the browser says where a post comes from, and one that says
     * neither is asked again.
     */
    private static function confirmed(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST[self::CONFIRM] ?? null) !== '1') {
            return false;
        }
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        if (\is_string($site)) {
            return $site === 'same-origin';
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $home = wp_parse_url(home_url('/'));
        $from = \is_string($origin) ? wp_parse_url($origin) : false;
        if (!\is_array($home) || !\is_array($from)) {
            return false;
        }
        $part = static fn(array $url, string $key): string => \is_scalar($url[$key] ?? null) ? strtolower((string) $url[$key]) : '';

        return $part($from, 'scheme') === $part($home, 'scheme') && $part($from, 'host') === $part($home, 'host') && $part($from, 'port') === $part($home, 'port');
    }

    public function __invoke(): void
    {
        $id = $_GET[WordPressAgentEndpoints::SESSION] ?? null;
        $signature = $_GET[WordPressAgentEndpoints::SIGNATURE] ?? null;
        if (!\is_string($id) || !\is_string($signature)) {
            return;
        }
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        $verified = $this->endpoints->verify($id, $signature);
        // The buyer is asked first, with a button that posts back: the link is whoever made the session's to send,
        // with an address of their choosing in it, and opening it changes the cart this browser holds.
        // A browser that holds the cart already is not asked again.
        $token = $verified ? $this->checkouts->handover($id) : null;
        if ($token !== null && ($_COOKIE[CartOwner::COOKIE] ?? null) !== $token && !self::confirmed()) {
            // Asked in the language the buyer reads, where the shop has it.
            $this->inLanguageOf($id, fn(): never => $this->ask());
        }
        if ($token === null && $verified && $this->checkouts->isWithBuyer($id)) {
            // The buyer logged in with the cart: it is their account's, which their checkout opens with.
            wp_safe_redirect($this->checkoutUrl($id), 303);
            exit;
        }
        if ($token === null) {
            wp_safe_redirect(home_url('/'), 303);
            exit;
        }
        // A browser that holds a filled cart of its own keeps it, with the agent's items added (PLAN 667), as a
        // reminder's link does; any other is given the agent's cart.
        $this->checkouts->handed($id);
        if (!$this->carts->joinTo($token, $this->shopper->cart())) {
            SiteCookies::send(CartOwner::COOKIE, $token, CartRetention::keepSeconds());
        }
        // The checkout shows the prices the agent showed: in the currency it priced the session in.
        $currency = $this->checkouts->currencyOf($id);
        if ($currency !== null) {
            $this->currency->keep($currency);
        }
        // And in the language the agent answered the buyer in.
        wp_safe_redirect($this->checkoutUrl($id), 303);
        exit;
    }
}
