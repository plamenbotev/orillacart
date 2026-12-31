<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Dto\PaymentForm;
use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the forms sent to payment providers does, the site's and the tests' alike: each form has an
 * address of its own nobody can guess, and comes back by it with its fields as they were, in their order.
 */
abstract class PaymentFormsContract extends TestCase
{
    abstract protected function forms(): PaymentForms;

    public function testAFormComesBackByItsAddressAsItWas(): void
    {
        $forms = $this->forms();
        $fields = ['Zeta' => '10.33', 'alpha' => "Ünï \"quoted\" & <b> 'x' \\ back", 'Empty' => ''];

        $url = $forms->keep(new PaymentForm('https://pay.example/form?a=1&b=2', $fields));

        self::assertNotNull($url);
        ReadLink::assertWhole($url);
        $kept = $forms->find((string) ReadLink::value($url, PaymentForms::TOKEN));
        self::assertSame(['https://pay.example/form?a=1&b=2', $fields], [$kept?->action, $kept?->fields]);
    }

    public function testEachFormHasAnAddressOfItsOwn(): void
    {
        $forms = $this->forms();
        $form = new PaymentForm('https://pay.example/', ['a' => '1']);
        $first = $forms->keep($form);
        $second = $forms->keep($form);
        self::assertNotNull($first);
        self::assertNotNull($second);
        $token = (string) ReadLink::value($first, PaymentForms::TOKEN);

        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        self::assertNotSame($token, ReadLink::value($second, PaymentForms::TOKEN));
        self::assertNull($forms->find(str_repeat('0', 64)));
        self::assertNull($forms->find(''));
        self::assertNull($forms->find($token . "\n"));
    }
}
