<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** An email to edit: what it says, what it starts as, and what its pieces may show. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailContentView
{
    /**
     * @param list<EmailValueView>  $values       what its texts may name, as {order_number}
     * @param list<EmailValueView>  $places       where its buttons and pictures may go, beside an address
     * @param list<EmailPartView>   $parts        what the shop can draw in it
     * @param list<string>          $needsParts   the parts put back at its end where they are missing
     * @param list<string>          $needsPlaces  the places a button to which is put back
     * @param list<string>          $needsValues  the values said at its end where no text names them
     * @param list<EmailWords>      $translations its texts in the site's other languages, as the shop wrote them
     * @param list<EmailWords>      $provided     the plugin's own words in those languages, for the texts it starts with
     */
    public function __construct(
        public string $name,
        public string $kind,
        public bool $edited,
        public ?string $updatedAt,
        public EmailLayoutView $layout,
        public EmailLayoutView $default,
        public array $values,
        public array $places,
        public array $parts,
        public array $needsParts,
        public array $needsPlaces,
        public array $needsValues,
        public array $translations,
        public array $provided,
        /** What an extension calls its email; null for the shop's own. */
        public ?string $title = null,
    ) {}
}
