<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\SavedSettings;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Payment\Application\PaymentMethodService;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Application\CarrierService;

/** Forgets what the shop keeps for the gateways, couriers and mailing lists an add-on brought for another. */
final readonly class AddOnSavedSettings implements SavedSettings
{
    public function __construct(
        private PaymentMethodService $payments,
        private CarrierService $carriers,
        private Newsletter $newsletter,
        private Transactions $transactions,
    ) {}

    public function forget(string $holder): void
    {
        if ($holder === '') {
            throw new \LogicException('The settings of the shop\'s own gateways have no holder, and are not forgotten so.');
        }
        $this->transactions->run(function () use ($holder): void {
            $this->payments->forgetSettingsOf($holder);
            $this->carriers->forgetSettingsOf($holder);
            $this->newsletter->forgetListsOf($holder);
        });
    }
}
