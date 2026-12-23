<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Forms\Application\Dto\GivenAnswer;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Forms\Application\ShopForms;
use OrillaCart\Shared\Domain\InvalidFields;

/**
 * What a product put in a cart is asked: the choices made, the answers to its forms, and its price with them.
 */
final readonly class ProductChoices
{
    public function __construct(
        private ShopForms $forms,
        private ProductContent $content,
        private ProductQuotes $quotes,
        private ProductTranslations $translations,
    ) {}

    /**
     * Whether the product is put in a cart only with choices made or questions answered (PLAN 1021): an option
     * that is no variation, a bundle's parts, a form's required question. Asked as adding asks, of a product added
     * with none (as the variation of these options, for one sold in variations), and nothing is changed.
     *
     * @param list<int> $optionIds
     *
     * @throws ProductNotFound
     */
    public function wantsChoices(int $productId, array $optionIds = []): bool
    {
        try {
            $this->asked(new AddToCart($productId, $optionIds));
        } catch (InvalidSelection|InvalidFields) {
            return true;
        }

        return false;
    }

    /**
     * What adding checks before the cart changes: the product added (from a translation's page, its original: the
     * line is the product's, design 51), the answers to its forms and its price with the choices made. Only the
     * questions the product's forms ask are read; files by the token their sender was given.
     *
     * @return array{AddToCart, list<GivenAnswer>, ItemQuote}
     *
     * @throws ProductNotFound
     * @throws InvalidSelection
     * @throws InvalidFields
     */
    public function asked(AddToCart $command): array
    {
        $command = new AddToCart(
            productId: $this->translations->original($command->productId),
            optionIds: $command->optionIds,
            quantity: $command->quantity,
            bundleChoices: $command->bundleChoices,
            personalisation: $command->personalisation,
        );
        // Before anything of it is read out: a draft, a private or a protected product is none to a shopper, by its
        // name, its options or its forms alike.
        if (!$this->content->isPublished($command->productId)) {
            throw new ProductNotFound($command->productId);
        }
        $answers = $this->forms->productAnswers($command->productId, $this->content->termIds($command->productId)['categories'], $command->personalisation);

        return [$command, $answers, $this->quotes->quote(new QuoteRequest($command->productId, $command->optionIds, bundleChoices: $command->bundleChoices, extra: (string) FieldAnswers::price($answers)))];
    }
}
