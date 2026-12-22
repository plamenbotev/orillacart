<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Geography\Domain\AddressFormat;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\View\TemplateNames;
use OrillaCart\Shared\WordPress\SlotContent;
use OrillaCart\Tax\Application\TaxCalculator;
use OrillaCart\Tax\Domain\TaxNumber;
use OrillaCart\Tax\Domain\TaxSettings;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * What templates need from WordPress and the shop: translation in the plugin's text domain, amounts in the
 * shop's currency with its decimals, dates in the site's time zone and format, addresses in their country's
 * layout, and the slots add-ons print into.
 *
 *     {{ __('Order #%s')|format(order.number) }}   {{ order.total|money(order.currency) }}   {{ order.placed_at|shop_date }}
 *     {{ order.billing|address_lines|join('<br>') }}   {{ slot('receipt_after', order.number) }}
 */
final class ShopExtension extends AbstractExtension
{
    /** The function `slot('name')` in an extension's override of a template is turned into: the page's slot. */
    public const string EXTENSION_SLOT = 'extensionslot';

    /** A global the storefront's environment sets: its slots are open to every template, an email's only to email_. */
    public const string STOREFRONT = '_orillacart_storefront';
    /**
     * What the shop gives each slot that is given something, as where it is in what the page was rendered with.
     * The shop's templates write the same (`slot('receipt_after', order.number)`); an extension's override writes
     * the name alone and the shop gives these, so the other extensions' slots are never handed an order or a
     * customer a template made up.
     */
    public const array GIVEN = [
        'account_after' => [['section'], ['me']],
        'email_after_order' => [['order', 'number'], ['for_shop']],
        'product_after_details' => [['offer', 'id']],
        'product_after_form' => [['offer', 'id']],
        'product_before_form' => [['offer', 'id']],
        'receipt_after' => [['order', 'number']],
    ];

    /** @var list<array{string, array<string, mixed>, int}> The renders under way, the innermost last: the template asked for and what it was given. */
    private array $renders = [];
    private int $floor = 0;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly GeographyService $geography,
        private readonly ?TaxCalculator $taxes = null,
        private readonly ?Currencies $currencies = null,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('__', static fn(string $text): string => \function_exists('__') ? __($text, 'orillacart') : $text),
            // {{ _x('Post', 'a verb') }}: words that mean something else elsewhere
            new TwigFunction('_x', static fn(string $text, string $context): string => \function_exists('_x') ? _x($text, $context, 'orillacart') : $text),
            // {{ _n('%d item', '%d items', count)|format(count) }}
            new TwigFunction('_n', static fn(string $single, string $plural, int $number): string => \function_exists('_n')
                ? _n($single, $plural, $number, 'orillacart')
                : ($number === 1 ? $single : $plural)),
            new TwigFunction('_nx', static fn(string $single, string $plural, int $number, string $context): string => \function_exists('_nx')
                ? _nx($single, $plural, $number, $context, 'orillacart')
                : ($number === 1 ? $single : $plural)),
            // {{ slot('product_after_form', product.id) }}: what add-ons print there (docs/extensions.md lists them)
            // Whether shop prices include tax, for the "incl. tax" next to them.
            new TwigFunction('prices_include_tax', fn(): bool => $this->taxes?->showsTax(false) ?? false),
            // {{ price_suffix(offer) }}: what follows a catalog price: the shop's text, or "incl. tax"
            new TwigFunction('price_suffix', $this->priceSuffix(...), ['is_safe' => ['html']]),
            // {{ tax_number_label(order.billing.country) }}: "ABN", "VAT number"
            new TwigFunction('tax_number_label', static fn(?string $country): string => \function_exists('__') ? __(TaxNumber::label($country ?? ''), 'orillacart') : TaxNumber::label($country ?? '')),
            new TwigFunction('slot', $this->slot(...), ['is_safe' => ['html'], 'is_variadic' => true, 'needs_environment' => true]),
            // What `slot('name')` in an extension's override becomes (the extensions companion's ExtensionWordsVisitor).
            new TwigFunction(self::EXTENSION_SLOT, $this->slotOfThePage(...), ['is_safe' => ['html'], 'needs_environment' => true]),
            // The currency switcher: {% for code in shop_currencies() %}, and the one the shopper is in.
            new TwigFunction('shop_currencies', fn(): array => $this->currencies?->codes() ?? [$this->settings->current()->currency]),
            new TwigFunction('shopper_currency', fn(): string => $this->currencies?->current() ?? $this->settings->current()->currency),
            // For an extension's template that calls one of its routes: {{ api_url('x/loyalty/points/use') }} is the
            // full URL under the shop's REST API; the call itself is window.orillacart.api's, which holds the nonce.
            new TwigFunction('api_url', static fn(string $path = ''): string => (\function_exists('rest_url') ? rtrim(rest_url('orillacart/v1'), '/') : '/wp-json/orillacart/v1') . ($path === '' ? '' : '/' . ltrim($path, '/'))),
            // {{ json_data(points) }}: data for a script, as a <script type="application/json"> no browser runs; the
            // JSON cannot close the tag (design 73).
            new TwigFunction('json_data', static fn(mixed $value): string => '<script type="application/json">' . (string) json_encode($value, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PRESERVE_ZERO_FRACTION) . '</script>', ['is_safe' => ['html']]),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('money', $this->money(...)),
            new TwigFilter('shop_date', $this->date(...)),
            // {{ order.delivery_date|shop_day }}: a day of the calendar, "Monday, 19 October 2026"
            new TwigFilter('shop_day', $this->day(...)),
            // {% for line in order.billing|address_lines %}
            new TwigFilter('address_lines', $this->addressLines(...)),
        ];
    }

    /**
     * A moment (as the API sends it) in the site's time zone and date format, with the time unless $withTime is false.
     */
    public function date(?string $moment, bool $withTime = true): string
    {
        $time = $moment === null ? false : strtotime($moment);
        if ($time === false) {
            return '';
        }
        if (!\function_exists('wp_date')) {
            return gmdate($withTime ? 'Y-m-d H:i' : 'Y-m-d', $time);
        }
        $format = get_option('date_format');
        $format = \is_string($format) && $format !== '' ? $format : 'Y-m-d';
        if ($withTime) {
            $clock = get_option('time_format');
            $format .= ' ' . (\is_string($clock) && $clock !== '' ? $clock : 'H:i');
        }

        return (string) wp_date($format, $time);
    }

    /**
     * A day of the calendar ("2026-10-19") with its weekday, in the site's language and date format: a day, not a
     * moment, so no time zone moves it.
     */
    public function day(?string $date): string
    {
        $day = $date === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if ($day === false) {
            return '';
        }
        if (!\function_exists('wp_date')) {
            return $day->format('l, Y-m-d');
        }
        $format = get_option('date_format');

        return (string) wp_date('l, ' . (\is_string($format) && $format !== '' ? $format : 'Y-m-d'), $day->getTimestamp(), new \DateTimeZone('UTC'));
    }

    /**
     * An amount in the shop's number format, with the currency's sign (or code) where the shop puts it. An amount
     * in another currency, such as an old order's, shows that currency's code.
     */
    /**
     * An amount in its currency: {{ order.total|money(order.currency) }}. Without a currency it is one of the shop's
     * prices, shown in the currency the shopper chose, converted as the shop set: {{ product.price|money }}.
     */
    public function money(string $amount, ?string $currency = null): string
    {
        $settings = $this->settings->current();
        $value = Money::of($amount);
        if ($currency === null && $this->currencies !== null) {
            $currency = $this->currencies->current();
            $value = $this->currencies->price($value, $currency);
        }
        $decimals = $currency === null || $currency === $settings->currency ? $settings->priceDecimals : new Currency($currency)->decimals();
        // Exact to the last decimal, never through a float; WordPress's locale chooses the separators.
        $fixed = $value->format($decimals);
        [$whole, $fraction] = explode('.', $fixed . '.');
        $negative = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');
        $locale = $GLOBALS['wp_locale'] ?? null;
        $format = $locale instanceof \WP_Locale ? $locale->number_format : [];
        $thousands = \is_string($format['thousands_sep'] ?? null) ? $format['thousands_sep'] : ',';
        $point = \is_string($format['decimal_point'] ?? null) ? $format['decimal_point'] : '.';
        $number = ($negative ? '-' : '') . strrev(implode(strrev($thousands), str_split(strrev($whole), 3))) . ($fraction === '' ? '' : $point . $fraction);
        $sign = $currency !== null && $currency !== $settings->currency
            ? $currency
            : ($settings->currencySign !== '' ? $settings->currencySign : $settings->currency);

        return CurrencyPosition::from($settings->currencyPosition)->place($number, $sign);
    }

    /**
     * What follows a catalog price (an offer or a variation, as ShownPrices showed it): the shop's text, with
     * {price_including_tax} and {price_excluding_tax} as amounts; without one, "incl. tax" when prices show with
     * tax, and "excl. tax" when the shop chose to show them without.
     *
     * @param array<string, mixed> $offer
     */
    public function priceSuffix(array $offer): string
    {
        if ($this->taxes === null) {
            return '';
        }
        $text = $this->taxes->priceSuffix();
        $withTax = $this->taxes->showsTax(false);
        $escape = static fn(string $text): string => htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        if ($text === '') {
            if ($withTax) {
                $text = \function_exists('__') ? __('incl. tax', 'orillacart') : 'incl. tax';
            } elseif ($this->taxes->shownInShop() === TaxSettings::WITHOUT_TAX) {
                $text = \function_exists('__') ? __('excl. tax', 'orillacart') : 'excl. tax';
            } else {
                return '';
            }

            return ' <small class="orillacart-price__tax">' . $escape($text) . '</small>';
        }
        $price = \is_string($offer['price'] ?? null) ? $offer['price'] : '0';
        $amount = fn(string $key): string => $escape($this->money(\is_string($offer[$key] ?? null) ? $offer[$key] : $price));

        return ' <small class="orillacart-price__tax">' . strtr($escape($text), [
            '{price_including_tax}' => $amount('price_with_tax'),
            '{price_excluding_tax}' => $amount('price_without_tax'),
        ]) . '</small>';
    }

    /**
     * Runs the action orillacart_<name> with the arguments and gives what its callbacks printed. Add-ons are
     * trusted code, like any plugin hooked into WordPress, so the output is not escaped. An email's template runs
     * in the sandbox, written by whoever edits emails in the admin: it reaches only the email_ slots, never the
     * shop's other actions (orillacart_order_paid and the like, which would act). On the storefront, where an
     * extension's template runs too, it reaches the slots there are (SlotContent::SLOTS) and nothing else.
     *
     * @param array<array-key, mixed> $arguments
     */
    public function slot(Environment $twig, string $name, array $arguments = []): string
    {
        if (($twig->getGlobals()[self::STOREFRONT] ?? false) !== true && $twig->hasExtension(SandboxExtension::class) && $twig->getExtension(SandboxExtension::class)->isSandboxed() && !str_starts_with($name, 'email_')) {
            throw new SecurityNotAllowedFunctionError(\sprintf('An email reaches only the email_ slots, not "%s".', $name), 'slot');
        }
        // The slots there are, and no other action of the shop: a template an extension wrote runs here too, and
        // orillacart_order_paid, orillacart_newsletter_unsubscribed or a scheduled task's hook would act, not print.
        if (!\in_array($name, SlotContent::SLOTS, true)) {
            throw new SecurityNotAllowedFunctionError(\sprintf('There is no slot "%s": the slots are %s.', $name, implode(', ', SlotContent::SLOTS)), 'slot');
        }
        // An extension's template took part in this render: it included the shop's own template, or extends it and
        // set `order` or `me` before the shop's template ran, or overrides it. What the template says the slot is
        // given could be made up, so the slot is given what the shop gave the page; where the page was given none
        // of it (a receipt's slot on the account page), and in a render the extension began, it prints nothing.
        $budget = $twig->hasExtension(TemplateBudgetExtension::class) ? $twig->getExtension(TemplateBudgetExtension::class) : null;
        if ($budget !== null && ($budget->inside() || $budget->nests() > $this->mark())) {
            $render = $this->render();
            if ($render === null) {
                return '';
            }
            // Given none of it: not one of the names the slot reads is in what the page was given. A name that
            // is there and empty (the account page of a visitor not logged in) is the page's own to give.
            if (array_filter(self::GIVEN[$name] ?? [], static fn(array $path): bool => \array_key_exists($path[0], $render)) === []) {
                return '';
            }
            $arguments = self::given($name, $render);
        }
        if (!\function_exists('do_action')) {
            return '';
        }
        $fill = static function () use ($name, $arguments): string {
            ob_start();
            try {
                do_action('orillacart_' . $name, ...array_values($arguments));
            } finally {
                $printed = (string) ob_get_clean();
            }

            return $printed;
        };

        return $budget === null ? $fill() : $budget->aside($fill);
    }

    /**
     * What the shop gave the page it is rendering, or null in a render an extension began.
     *
     * @return array<string, mixed>|null
     */
    private function render(): ?array
    {
        $render = $this->renders === [] ? null : $this->renders[\count($this->renders) - 1];

        return $render === null || str_starts_with($render[0], TemplateNames::PREFIX) ? null : $render[1];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<mixed>
     */
    private static function given(string $slot, array $context): array
    {
        return array_map(static fn(array $path): mixed => self::at($context, $path), self::GIVEN[$slot] ?? []);
    }

    /**
     * A render begins: the template the shop asked for, and what it gave it.
     *
     * @param array<string, mixed> $context
     */
    public function enter(string $template, array $context, int $nests = 0): void
    {
        $this->renders[] = [$template, $context, $nests];
    }

    /**
     * The render ends. The extensions' templates that rendered inside it (a slot's content, a block) were renders
     * of their own and took no part in the one around it; with no render left, the count starts from here.
     */
    public function leave(int $nests = 0): void
    {
        $left = array_pop($this->renders);
        $last = array_key_last($this->renders);
        if ($last === null) {
            $this->floor = $nests;
        } elseif ($left !== null) {
            $this->renders[$last][2] += $nests - $left[2];
        }
    }

    /** How many of the extensions' templates had rendered when this render began, those of renders inside it counted in. */
    private function mark(): int
    {
        $last = array_key_last($this->renders);

        return $last === null ? $this->floor : $this->renders[$last][2];
    }

    /**
     * The slot as an extension's override fills it: with what the shop gave the page, read from the render the
     * shop began and not from the template, which could have set `order` or `me` to anything. A render an
     * extension began (its route's, its block's, its own slot's template) is no page of the shop's: no slot there.
     */
    public function slotOfThePage(Environment $twig, string $name): string
    {
        $render = $this->render();
        if ($render === null) {
            throw new SecurityNotAllowedFunctionError(\sprintf('The slot "%s" is filled on the shop\'s own page, not in a template an extension renders.', $name), 'slot');
        }

        return $this->slot($twig, $name, self::given($name, $render));
    }

    /**
     * @param list<string> $path
     */
    private static function at(mixed $value, array $path): mixed
    {
        foreach ($path as $key) {
            $value = match (true) {
                \is_array($value) => $value[$key] ?? null,
                \is_object($value) => get_object_vars($value)[$key] ?? null,
                default => null,
            };
        }

        return $value;
    }

    /**
     * An address (as the API sends it) in the lines its country writes, with the country's and state's names.
     * The filter orillacart_address_format changes a country's layout.
     *
     * @param array<string, mixed>|object|null $address
     *
     * @return list<string>
     */
    public function addressLines(array|object|null $address): array
    {
        $parts = \is_object($address) ? get_object_vars($address) : ($address ?? []);
        $country = self::part($parts, 'country');
        $format = AddressFormat::of($country);
        if (\function_exists('apply_filters')) {
            $filtered = apply_filters('orillacart_address_format', $format, $country);
            $format = \is_string($filtered) && $filtered !== '' ? $filtered : $format;
        }
        $state = self::part($parts, 'state');

        return $this->geography->addressLines(new AddressData(
            self::part($parts, 'first_name', 'firstName'),
            self::part($parts, 'last_name', 'lastName'),
            self::part($parts, 'street'),
            self::part($parts, 'city'),
            self::part($parts, 'postcode'),
            $country,
            '',
            $state === '' ? null : $state,
        ), $format);
    }

    /**
     * The first of the keys the address has, as text.
     *
     * @param array<array-key, mixed> $parts
     */
    private static function part(array $parts, string ...$keys): string
    {
        foreach ($keys as $key) {
            if (isset($parts[$key]) && \is_scalar($parts[$key])) {
                return trim((string) $parts[$key]);
            }
        }

        return '';
    }
}
