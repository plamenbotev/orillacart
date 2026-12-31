<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Shared\Domain\Text;

/** What a product lacks of what the EU's product safety rules ask an offer to show (design 96). */
enum SafetyLack: string
{
    case Maker = 'maker';
    case OneMaker = 'one_maker';
    case Responsible = 'responsible';
    case Picture = 'picture';
    case Translation = 'translation';

    public function label(): Text
    {
        return match ($this) {
            self::Maker => Text::of('No maker is named for it.'),
            self::OneMaker => Text::of('Its brands or categories name different makers: choose one on the product.'),
            self::Responsible => Text::of('Its maker is outside the EU and names no responsible person there.'),
            self::Picture => Text::of('It has no picture.'),
            self::Translation => Text::of('Its warnings are not translated into every language it is sold in.'),
        };
    }
}
