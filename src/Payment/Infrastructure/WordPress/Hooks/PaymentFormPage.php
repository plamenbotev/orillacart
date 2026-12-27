<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\WordPress\Hooks;

use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\AskFirst;

/**
 * The page that takes a customer to a provider which wants a form posted (?orillacart_payment_form=its token). It
 * posts the form by itself, and has a button for a browser without scripts. Opening it changes nothing in the shop.
 */
#[AsHook('template_redirect', priority: 0)]
final readonly class PaymentFormPage
{
    public function __construct(
        private PaymentForms $forms,
        private OrderLinks $links,
    ) {}

    public function __invoke(): void
    {
        $token = $_GET[PaymentForms::TOKEN] ?? null;
        if (!\is_string($token)) {
            return;
        }
        AskFirst::protect();
        $form = $this->forms->find($token);
        if ($form === null) {
            wp_die(
                \sprintf('<p>%s</p><p><a href="%s">%s</a></p>', esc_html__('This page to pay is no longer open. Open your order and choose to pay again.', 'orillacart'), esc_url($this->links->lookupUrl()), esc_html__('Find your order', 'orillacart')),
                esc_html__('Payment', 'orillacart'),
                ['response' => 410],
            );
        }
        if (!headers_sent()) {
            // The provider may ask which shop sent the customer: it is told the shop, never this page's address.
            header('Referrer-Policy: strict-origin');
        }
        wp_die(self::html($form->action, $form->fields), esc_html__('Payment', 'orillacart'), ['response' => 200]);
    }

    /** @param array<string, string> $fields */
    public static function html(string $action, array $fields): string
    {
        $inputs = '';
        foreach ($fields as $name => $value) {
            $inputs .= \sprintf('<input type="hidden" name="%s" value="%s">', esc_attr($name), self::exact($value));
        }

        // Called on the prototype: a field named "submit" would stand in the way of the form's own.
        return \sprintf(
            '<p>%s</p><form id="orillacart-payment-form" method="post" accept-charset="utf-8" action="%s">%s<p><button type="submit" class="button">%s</button></p></form>%s',
            /* translators: %s: the payment provider's site, such as www.mypos.com */
            esc_html(\sprintf(__('You pay at %s.', 'orillacart'), (string) wp_parse_url($action, \PHP_URL_HOST))),
            esc_url($action, ['https']),
            $inputs,
            esc_html__('Continue to payment', 'orillacart'),
            wp_get_inline_script_tag("HTMLFormElement.prototype.submit.call(document.getElementById('orillacart-payment-form'));"),
        );
    }

    /** The value as it is, once the browser reads it: esc_attr() leaves "&amp;" as it stands, and the provider would check another text than was signed. */
    private static function exact(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8', true);
    }
}
