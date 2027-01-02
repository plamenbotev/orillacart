<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Domain;

use OrillaCart\Shared\Domain\Text;

/** Why a page of the site cannot be one of the pages the law asks for. */
enum LegalPageFault
{
    /** The site uses it for something else: the products, the cart, checkout, the account or the blog. */
    case InUse;
    /** Buyers cannot read it, and publishing it would not let them: it asks for a password, or it is private. */
    case Closed;
    /** The sample page WordPress makes on a new site, never edited. */
    case Sample;
    /** The page to withdraw on has no form to withdraw with. */
    case NoForm;

    /** What is wrong, and what to do about it. */
    public function told(LegalPart $part): Text
    {
        return match ($this) {
            self::InUse => Text::of('The page chosen for "%s" is the shop\'s own (products, cart, checkout or account) or the blog\'s. Choose a page of its own.', $part->label()),
            self::Closed => Text::of('The page chosen for "%s" is private or asks for a password, so buyers cannot read it. Make it public in the page\'s editor, or choose another.', $part->label()),
            self::Sample => Text::of('The page chosen for "%s" is still the sample page WordPress made. Write it, or choose another.', $part->label()),
            self::NoForm => Text::of('The page chosen for "%s" has no form to withdraw with. Put the block "Withdraw from contract" on it.', $part->label()),
        };
    }
}
