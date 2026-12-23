<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Tax\Application\ExemptionCertificates;

/**
 * The customer's tax exemption certificates, and the form to send one.
 */
final readonly class AccountTaxCertificatesBlock extends CustomerPartBlock
{
    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private ExemptionCertificates $certificates,
        private GeographyService $geography,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-tax-certificates';
    }

    protected function read(): array
    {
        return ['exemptions' => $this->certificates->mine($this->account->customer()->id ?? 0), 'accepts_certificates' => $this->certificates->accepts(), 'exemption_states' => $this->geography->states('US')];
    }

    protected function sample(): array
    {
        return ['exemptions' => [['certificate' => 'EX-1001', 'regions' => ['US-CA'], 'expires_on' => null, 'status' => 'approved', 'refusal' => null]], 'accepts_certificates' => true, 'exemption_states' => $this->geography->states('US')];
    }
}
