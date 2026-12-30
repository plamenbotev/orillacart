<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Shop;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Locale;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use OrillaCart\Shared\View\MoneyText;

/** The shop's facts as add-ons ask for them, each from its owner in the shop (design 84, PLAN 1309). */
final readonly class AddOnShop implements Shop
{
    public function __construct(
        private SettingsService $settings,
        private Currencies $currencies,
        private ContentLanguages $content,
        private Languages $languages,
        private MoneyText $money,
        private ReadOnlyRequest $request,
    ) {}

    public function currency(): string
    {
        return $this->settings->current()->currency;
    }

    public function decimals(?string $currency = null): int
    {
        return self::checked(fn(): int => $this->settings->current()->decimalsOf($currency ?? $this->currency()));
    }

    public function shopperCurrency(): string
    {
        return $this->currencies->current();
    }

    public function language(): string
    {
        return $this->content->current()->locale ?? $this->languages->current();
    }

    public function inLanguage(string $language, \Closure $work): mixed
    {
        return $this->languages->in(Locale::asked($language), $work);
    }

    public function money(string $amount, ?string $currency = null): string
    {
        return self::checked(fn(): string => $this->money->text(Money::of($amount), $currency === null ? null : new Currency($currency)->code));
    }

    public function historyDays(): int
    {
        return $this->settings->current()->historyDays;
    }

    public function catalogVersion(): string
    {
        return (string) IndexChanges::generation();
    }

    public function isReadOnly(): bool
    {
        return $this->request->readOnly();
    }

    public function isByKey(): bool
    {
        return $this->request->byKey();
    }

    /**
     * @template T
     *
     * @param \Closure(): T $read
     * @param-immediately-invoked-callable $read
     *
     * @return T
     */
    private static function checked(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (RuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }
}
