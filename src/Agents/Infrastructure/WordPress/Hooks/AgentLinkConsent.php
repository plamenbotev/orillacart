<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress\Hooks;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\Dto\LinkRequest;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Integrations\Domain\OAuthError;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Where a buyer says whether a platform's agents may shop here as them (design 76): the authorization endpoint
 * of account linking, a page of the storefront. The buyer logs in first, as WordPress asks, and comes back. The
 * platform is named by its host, which the owner allowed; what it calls itself is shown as its own word. The
 * answer is a form with a nonce, posted to the same address; shown in no frame.
 *
 * An error about the platform or its address is shown here; one about the request goes back to the platform,
 * whose address is one a platform on the owner's list registered.
 */
#[AsHook('template_redirect', priority: 0)]
final readonly class AgentLinkConsent
{
    public const string ACTION = 'orillacart_agent_link';

    /** The OAuth parameters the page carries through to the answer. */
    private const array PARAMETERS = ['response_type', 'client_id', 'redirect_uri', 'state', 'scope', 'code_challenge', 'code_challenge_method'];

    public function __construct(
        private AgentLinks $links,
        private WordPressAgentEndpoints $endpoints,
    ) {}

    public function __invoke(): void
    {
        if (($_GET[WordPressAgentEndpoints::LINK] ?? null) !== '1') {
            return;
        }
        nocache_headers();
        if (!headers_sent()) {
            header('Referrer-Policy: no-referrer');
            header('X-Robots-Tag: noindex');
            // Shown in no frame of another site's, where a click could be led onto the button.
            header('X-Frame-Options: DENY');
            header("Content-Security-Policy: frame-ancestors 'none'");
        }
        if (!$this->links->on()) {
            wp_die(esc_html__('This shop does not link accounts to assistants.', 'orillacart'), '', ['response' => 404]);
        }
        $answering = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $parameters = self::parameters(wp_unslash($answering ? $_POST : $_GET));
        if (!is_user_logged_in()) {
            if ($answering) {
                wp_die(esc_html__('You are logged out. Go back to the assistant and start linking again.', 'orillacart'), '', ['response' => 403]);
            }
            // Written anew from the parameters the page knows, not the address as it came.
            wp_safe_redirect(wp_login_url(add_query_arg(array_map(rawurlencode(...), $parameters), $this->endpoints->authorization())));
            exit;
        }
        try {
            $request = $this->links->authorization($parameters);
        } catch (OAuthError $e) {
            $back = $this->links->refusal($e);
            if ($back === null) {
                wp_die(esc_html__('This assistant cannot be linked to an account at this shop: the shop does not know it, or it asked in a way the shop does not accept.', 'orillacart'), '', ['response' => 400]);
            }
            wp_redirect($back, 303);
            exit;
        }
        $user = get_current_user_id();
        if (!$this->links->linkable($user)) {
            wp_die(esc_html__('An account that manages this shop cannot be linked to a shopper\'s assistant. Log in with a customer account.', 'orillacart'), '', ['response' => 403]);
        }
        if (!$answering) {
            $this->ask($request, $parameters);
        }
        $nonce = $_POST['_wpnonce'] ?? null;
        if (!\is_string($nonce) || wp_verify_nonce($nonce, self::ACTION) === false) {
            wp_die(esc_html__('This page was open too long. Go back to the assistant and start linking again.', 'orillacart'), '', ['response' => 403]);
        }
        wp_redirect(($_POST['decision'] ?? null) === 'allow' ? $this->links->approve($request, $user) : $this->links->deny($request), 303);
        exit;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function ask(LinkRequest $request, array $parameters): never
    {
        $may = [];
        if (array_intersect([AgentLinks::CART, AgentLinks::CHECKOUT], $request->scopes) !== []) {
            $may[] = __('Prepare carts and checkouts as you, with your prices and your saved addresses. You still check the order and pay at the shop.', 'orillacart');
        }
        if (\in_array(AgentLinks::ORDERS, $request->scopes, true)) {
            $may[] = __('Read the orders you placed at this shop.', 'orillacart');
        }
        // Where the answer goes: a site by its host; an app on this device by its scheme, which decides what opens.
        $scheme = strtolower((string) wp_parse_url($request->redirectUri, \PHP_URL_SCHEME));
        $host = (string) wp_parse_url($request->redirectUri, \PHP_URL_HOST);
        $back = \in_array($scheme, ['https', 'http'], true) && preg_match('/^[a-z0-9.-]+$/i', $host) === 1 ? strtolower($host) : $scheme . '://';
        $fields = wp_nonce_field(self::ACTION, '_wpnonce', false, false);
        foreach ($parameters as $name => $value) {
            $fields .= \sprintf('<input type="hidden" name="%s" value="%s">', esc_attr($name), esc_attr($value));
        }
        $page = \sprintf(
            '<h1>%s</h1><p>%s</p><p><small>%s</small></p><p>%s</p><ul>%s</ul><p>%s</p><p>%s</p><form method="post" action="%s">%s<p><button type="submit" name="decision" value="allow" class="button button-primary">%s</button> <button type="submit" name="decision" value="deny" class="button">%s</button></p></form>',
            esc_html__('Link your account', 'orillacart'),
            \sprintf(
                /* translators: 1: a web address's host, 2: the shop's name, 3: the customer's name */
                esc_html__('%1$s asks to shop at %2$s as you, %3$s.', 'orillacart'),
                '<strong>' . esc_html($request->platform) . '</strong>',
                esc_html(get_bloginfo('name')),
                esc_html(wp_get_current_user()->display_name),
            ),
            esc_html(\sprintf(/* translators: %s: the name an app gives itself */ __('It calls itself “%s”. Allow it only if you just started linking it yourself, in the assistant you mean.', 'orillacart'), $request->name)),
            esc_html__('It will be able to:', 'orillacart'),
            implode('', array_map(static fn(string $line): string => '<li>' . esc_html($line) . '</li>', $may)),
            esc_html__('It cannot change your account or see your password. You can unlink it at any time on your account page.', 'orillacart'),
            esc_html(\sprintf(/* translators: %s: a web address's host, or an app's own scheme */ __('After you answer, you go back to: %s', 'orillacart'), $back)),
            esc_url($this->endpoints->authorization()),
            $fields,
            esc_html__('Allow', 'orillacart'),
            esc_html__('Not now', 'orillacart'),
        );
        wp_die($page, esc_html__('Link your account', 'orillacart'), ['response' => 200]);
    }

    /**
     * The OAuth parameters of a request, as text.
     *
     * @return array<string, string>
     */
    private static function parameters(mixed $source): array
    {
        $parameters = [];
        foreach (self::PARAMETERS as $name) {
            $value = \is_array($source) ? ($source[$name] ?? null) : null;
            if (\is_string($value) && \strlen($value) <= 2000) {
                $parameters[$name] = $value;
            }
        }

        return $parameters;
    }
}
