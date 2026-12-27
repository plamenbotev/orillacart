<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Payment\Infrastructure\WordPress\Hooks\PaymentFormPage;
use OrillaCart\Payment\Infrastructure\WordPress\TransientPaymentForms;
use OrillaCart\Tests\Fixtures\Payment\PaymentFormsContract;

/** The site's side, to the same contract as the tests' (InMemoryPaymentFormsTest), and the page that posts a form. */
final class TransientPaymentFormsTest extends PaymentFormsContract
{
    protected function forms(): PaymentForms
    {
        return new TransientPaymentForms();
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
