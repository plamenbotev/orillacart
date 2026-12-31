<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Domain;

use OrillaCart\Shared\Domain\Text;

/** What a page the law asks for is about, by its name in the settings. */
enum LegalPart: string
{
    case Terms = 'terms';
    case Withdrawal = 'withdrawal';
    case WithdrawalForm = 'withdrawal_form';
    case Delivery = 'delivery';
    case LegalNotice = 'legal_notice';

    public function label(): Text
    {
        return match ($this) {
            self::Terms => Text::of('Terms of sale'),
            self::Withdrawal => Text::of('Right of withdrawal'),
            self::WithdrawalForm => Text::of('Withdraw from contract'),
            self::Delivery => Text::of('Shipping and payment'),
            self::LegalNotice => Text::of('Legal notice'),
        };
    }
}
