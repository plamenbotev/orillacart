<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Application\Dto\ProductOffer;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductGallery;
use OrillaCart\Forms\Application\ShopForms;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Storefront\Application\StorefrontSettingsService;

/**
 * The form that puts a product in the cart, made of blocks (design 86): what the Add to cart block draws around the
 * blocks inside it, and what each of its parts draws. The product, the form and its protections are here; no
 * arrangement of the blocks changes them.
 */
final class BuyingForm
{
    /** What the script and the server need of the form: the editor locks them, and the form has them whatever happens. */
    public const string CHOICES = 'orillacart/product-choices';
    public const string PERSONALISATION = 'orillacart/product-personalisation';
    public const string BUTTON = 'orillacart/add-to-cart-button';
    public const string QUANTITY = 'orillacart/product-quantity';

    /** Where a form of its own stood among the blocks: a form inside another is none to a browser. */
    private const string OWN_FORM = '<!--orillacart-own-form-->';

    private ?ProductOffer $offer = null;
    /** @var array<string, true> */
    private array $drawn = [];
    private string $ownForm = '';

    public function __construct(
        private readonly ProductParts $parts,
        private readonly TemplateRenderer $templates,
        private readonly EmailSettingsRepository $emails,
        private readonly StorefrontSettingsService $storefront,
        private readonly AnalyticsEvents $analytics,
        private readonly ShopForms $forms,
        private readonly ProductContent $content,
    ) {}

    /**
     * The form around the blocks. On the product's own page it marks the product viewed (recently viewed,
     * analytics).
     *
     * @param \Closure(): string $draw draws the blocks inside
     */
    public function around(int $id, \Closure $draw): string
    {
        $offer = $this->parts->offer($id);
        if ($offer === null) {
            return '';
        }
        $ownPage = is_singular(ProductPostType::NAME) && get_queried_object_id() === $id;
        $before = [$this->offer, $this->drawn, $this->ownForm];
        [$this->offer, $this->drawn, $this->ownForm] = [$offer, [], ''];
        try {
            $inside = $this->complete($draw());

            return $this->templates->render('storefront/_add_to_cart.html.twig', [
                'offer' => $offer,
                'inside' => str_replace(self::OWN_FORM, '', $inside),
                'after' => str_contains($inside, self::OWN_FORM) ? $this->ownForm : '',
                'buyable' => $this->buyable($offer),
                'quantity' => $this->holds(self::QUANTITY, $inside),
                'variations' => $this->buyable($offer) ? $this->variations($offer) : [],
                'cart_url' => $this->parts->cartUrl(),
                'viewed' => $ownPage && $this->storefront->current()->recentlyViewed,
            ]) . ($ownPage ? $this->analytics->viewItem($id, $offer) : '');
        } finally {
            [$this->offer, $this->drawn, $this->ownForm] = $before;
        }
    }

    /**
     * One part of the form: once in a form, nothing outside one but the editor's preview.
     *
     * @param ?int $example the product of the editor's preview
     */
    public function part(string $name, ?int $example): string
    {
        $offer = $this->offer ?? ($example === null ? null : $this->parts->offer($example));
        if ($offer === null || !$this->buyable($offer) || isset($this->drawn[$name])) {
            return '';
        }
        $part = self::partOf($name);
        $html = $this->templates->render('storefront/_' . str_replace('-', '_', $part) . '.html.twig', [
            'offer' => $offer,
            'fields' => $name === self::PERSONALISATION ? $this->forms->productFields($offer->id, $this->content->termIds($offer->id)['categories']) : [],
        ]);
        if ($this->offer === null) {
            return $html;
        }
        $this->drawn[$name] = true;

        return PartOfPage::kept($part, $html);
    }

    /** Asks to hear when it is back; nothing while the shop does not send that email, or none of it is sold out. */
    public function backInStock(int $id): string
    {
        $offer = $this->parts->offer($id);
        if ($offer === null || !($offer->soldOut || array_any($offer->variations, static fn(OfferedVariation $variation): bool => $variation->soldOut)) || !$this->emails->load()->sends(EmailKind::BackInStock)) {
            return '';
        }
        $form = \sprintf('<div class="orillacart-product-back-in-stock" data-orillacart-for="%d">%s</div>', $id, $this->templates->render('storefront/_product_back_in_stock.html.twig', [
            'offer' => $offer,
            'email' => is_user_logged_in() ? wp_get_current_user()->user_email : '',
        ]));
        if ($this->offer === null) {
            return $form;
        }
        $this->ownForm = $form;

        return self::OWN_FORM;
    }

    private function buyable(ProductOffer $offer): bool
    {
        return ($offer->forSale || $offer->bundleChoices !== []) && $this->parts->cartUrl() !== null && !$offer->priceHidden;
    }

    /**
     * What nobody can buy the product without, put back where the blocks leave it out (an import, a script, a block
     * hidden in the editor): the questions over the rest, the button under it.
     */
    private function complete(string $inside): string
    {
        if ($this->offer === null || !$this->buyable($this->offer)) {
            return $inside;
        }
        $this->drawn = [];
        $missing = fn(string ...$names): string => implode('', array_map(static fn(string $name): string => new BlockContext()->inside(BlockMarkup::of($name)), array_filter($names, fn(string $name): bool => !$this->holds($name, $inside))));

        return $missing(self::CHOICES, self::PERSONALISATION) . $inside . $missing(self::BUTTON);
    }

    private function holds(string $name, string $html): bool
    {
        return PartOfPage::isIn(self::partOf($name), $html);
    }

    private static function partOf(string $name): string
    {
        return substr($name, \strlen('orillacart/'));
    }

    /**
     * Each variation for the script that shows the chosen one.
     *
     * @return list<array<string, mixed>>
     */
    private function variations(ProductOffer $offer): array
    {
        return array_map(fn(OfferedVariation $variation): array => [
            'id' => $variation->id,
            'option_ids' => $variation->optionIds,
            'sku' => $variation->sku,
            'for_sale' => $variation->forSale,
            'available' => $variation->available,
            'on_backorder' => $variation->onBackorder,
            'sold_out' => $variation->soldOut,
            'price' => $this->templates->render('storefront/_variation_price.html.twig', ['variation' => $variation]),
            'image' => ProductPictures::images([(int) get_post_thumbnail_id($variation->id)])[0] ?? null,
            'gallery' => ProductPictures::images(ProductGallery::of($variation->id)),
            'description' => wp_strip_all_tags((string) get_post_field('post_excerpt', $variation->id)),
        ], $offer->variations);
    }
}
