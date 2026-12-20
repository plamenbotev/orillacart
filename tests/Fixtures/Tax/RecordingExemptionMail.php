<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Tax\Application\Dto\TaxExemptionView;
use OrillaCart\Tax\Application\ExemptionMail;
use OrillaCart\Tests\Fixtures\SentWithTransactions;

final class RecordingExemptionMail implements ExemptionMail
{
    use SentWithTransactions;

    /** @var list<array{kind: string, to: string, certificate: string, status: string}> */
    public array $sent = [];

    public function received(TaxExemptionView $exemption, string $customerName, string $customerEmail): void
    {
        if (!$this->sends(EmailKind::ExemptionReceived)) {
            return;
        }
        $this->whenSent(function () use ($exemption): void {
            $this->sent[] = ['kind' => 'received', 'to' => 'shop', 'certificate' => $exemption->certificate, 'status' => $exemption->status];
        });
    }

    public function reviewed(TaxExemptionView $exemption, string $email, string $firstName): void
    {
        if (!$this->sends(EmailKind::ExemptionReviewed)) {
            return;
        }
        $this->whenSent(function () use ($email, $exemption): void {
            $this->sent[] = ['kind' => 'reviewed', 'to' => $email, 'certificate' => $exemption->certificate, 'status' => $exemption->status];
        });
    }

    public function expiring(TaxExemptionView $exemption, string $email, string $firstName): void
    {
        if (!$this->sends(EmailKind::ExemptionExpiring)) {
            return;
        }
        $this->whenSent(function () use ($email, $exemption): void {
            $this->sent[] = ['kind' => 'expiring', 'to' => $email, 'certificate' => $exemption->certificate, 'status' => $exemption->status];
        });
    }
}
