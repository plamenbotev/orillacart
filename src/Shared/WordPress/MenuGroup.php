<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * The menu entries of the shop's screens (design 52): each AdminPage joins one, and a group with several pages shows
 * them as tabs. What is about products has its entries in WordPress's Products menu (design 88), the rest in the Shop
 * menu. Hidden pages have no entry and are reached by their links, such as the setup.
 */
enum MenuGroup: string
{
    case Home = 'home';
    case Orders = 'orders';
    case Customers = 'customers';
    case Marketing = 'marketing';
    case Reports = 'reports';
    case Settings = 'settings';
    case System = 'system';
    case Stock = 'stock';
    case PriceRules = 'price-rules';
    case Makers = 'makers';
    case Attributes = 'attributes';
    case Exchange = 'exchange';
    case Hidden = 'hidden';

    /** Whether its entry is in the Products menu, after the categories and tags, and not in the Shop menu. */
    public function isAboutProducts(): bool
    {
        return match ($this) {
            self::Stock, self::PriceRules, self::Makers, self::Attributes, self::Exchange => true,
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Home => __('Home', 'orillacart'),
            self::Orders => __('Orders', 'orillacart'),
            self::Customers => __('Customers', 'orillacart'),
            self::Marketing => __('Marketing', 'orillacart'),
            self::Reports => __('Reports', 'orillacart'),
            self::Settings => __('Settings', 'orillacart'),
            self::System => __('System', 'orillacart'),
            self::Stock => __('Stock', 'orillacart'),
            self::PriceRules => __('Price rules', 'orillacart'),
            self::Makers => __('Makers', 'orillacart'),
            self::Attributes => __('Attributes and filters', 'orillacart'),
            self::Exchange => __('Import and export', 'orillacart'),
            self::Hidden => '',
        };
    }

    /** Where in the menu; Hidden last, and never shown. */
    public function order(): int
    {
        return match ($this) {
            self::Home => 0,
            self::Orders => 10,
            self::Customers => 20,
            self::Marketing => 40,
            self::Reports => 50,
            self::Settings => 60,
            self::System => 70,
            self::Stock => 100,
            self::PriceRules => 110,
            self::Makers => 115,
            self::Attributes => 120,
            self::Exchange => 130,
            self::Hidden => 1000,
        };
    }
}
