<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Payment\Application\Dto\PaymentForm;
use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Payment\Infrastructure\WordPress\Hooks\PaymentFormPage;
use OrillaCart\Payment\Infrastructure\WordPress\TransientPaymentForms;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Tests\Fixtures\Payment\PaymentFormsContract;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;

/** The site's side, to the same contract as the tests' (InMemoryPaymentFormsTest), and the page that posts a form. */
final class TransientPaymentFormsTest extends PaymentFormsContract
{
    protected function forms(): PaymentForms
    {
        return new TransientPaymentForms();
    }

    public function testTheShopGivesNoAddressWhenWordPressCannotKeepTheForm(): void
    {
        global $_wp_using_ext_object_cache, $wp_object_cache;
        $previous = $wp_object_cache;
        $external = wp_using_ext_object_cache();
        try {
            wp_using_ext_object_cache(true);
            $wp_object_cache = new class extends \WP_Object_Cache {
                public function set(mixed $key, mixed $data, mixed $group = 'default', mixed $expire = 0): bool
                {
                    return false;
                }
            };
            $url = $this->forms()->keep(new PaymentForm('https://pay.example/', ['Amount' => '15']));
        } finally {
            $wp_object_cache = $previous;
            // WordPress can start with null. Passing null to the setter only reads the current flag.
            $_wp_using_ext_object_cache = $external;
        }
        self::assertNull($url);
    }

    public function testAnAddressWhoseFormIsGoneStillAnswersGone(): void
    {
        $forms = $this->forms();
        $url = $forms->keep(new PaymentForm('https://pay.example/', ['Amount' => '15']));
        self::assertNotNull($url);
        $token = ReadLink::value($url, PaymentForms::TOKEN);
        self::assertNotNull($token);
        self::assertTrue(delete_transient('orillacart_payform_' . IssuedTokens::digest($token)));
        $links = self::createStub(OrderLinks::class);
        $links->method('lookupUrl')->willReturn('https://shop.example/orders');
        $previous = $_GET;
        /** @param array<string, mixed> $args */
        $died = static fn(): \Closure => static function (string $message, string $title, array $args): never {
            throw new \RuntimeException($message, \is_int($args['response'] ?? null) ? $args['response'] : 0);
        };
        add_filter('wp_die_handler', $died);
        try {
            $_GET = [PaymentForms::TOKEN => $token];
            (new PaymentFormPage($forms, $links))();
            self::fail('The form is gone.');
        } catch (\RuntimeException $e) {
            self::assertSame(410, $e->getCode());
            self::assertStringContainsString('https://shop.example/orders', $e->getMessage());
        } finally {
            remove_filter('wp_die_handler', $died);
            $_GET = $previous;
        }
    }

    public function testThePagePostsEachValueAsItWasSigned(): void
    {
        $fields = ['Note' => 'a &amp; b "c" <script>alert(1)</script> \'d\'', 'submit' => 'x', 'Empty' => ''];
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . PaymentFormPage::html('https://pay.example/form?a=1&b=2', $fields), \LIBXML_NOERROR);

        $form = $document->querySelector('form');
        self::assertNotNull($form);
        self::assertSame(['post', 'https://pay.example/form?a=1&b=2'], [$form->getAttribute('method'), $form->getAttribute('action')]);
        $sent = [];
        foreach ($form->querySelectorAll('input') as $input) {
            $sent[(string) $input->getAttribute('name')] = $input->getAttribute('value');
        }
        self::assertSame($fields, $sent);
        self::assertCount(1, $document->querySelectorAll('script'), 'the page\'s own, none from a value');
        self::assertCount(1, $form->querySelectorAll('button'), 'for a browser without scripts');
    }
}
