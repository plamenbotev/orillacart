<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * What a permission lets an extension do, for the owner who grants it: the one place it is said, for the window that
 * enables an extension and for the question an assistant's enable asks.
 */
final readonly class PermissionWords
{
    public function __construct(private SiteWords $words) {}

    /**
     * @param list<string>      $permissions as a grant names them: `orders:read`, `http`, `embed:video.example.com`
     * @param list<string>|null $hosts       the sites `http` lets it call
     *
     * @return array<string, string> the words by the permission; one the shop does not know has none
     */
    public function of(array $permissions, ?array $hosts): array
    {
        $said = [];
        foreach ($permissions as $permission) {
            $words = $this->said($permission, $hosts ?? []);
            if ($words !== null) {
                $said[$permission] = $words;
            }
        }

        return $said;
    }

    /** @param list<string> $hosts */
    private function said(string $permission, array $hosts): ?string
    {
        return match (true) {
            $permission === 'orders:read', $permission === 'customers:read' => $this->words->text('it sees customers’ names, emails and addresses; no check can stop an extension that sees them from passing them on, so grant this only to one you trust'),
            $permission === 'orders:write' => $this->words->text('it marks orders with labels of its own'),
            $permission === 'orders:create' => $this->words->text('it places real orders, which take stock, at any price it says, down to nothing, and may call them paid though no payment came: the goods and downloads then go out'),
            $permission === 'products:read' => $this->words->text('it reads your products, drafts included'),
            $permission === 'products:write' => $this->words->text('it makes products and changes any you have, those on sale included: their prices, stock and texts'),
            $permission === 'products:publish' => $this->words->text('it puts products on sale, takes them off sale and moves them to the trash'),
            $permission === 'customers:create' => $this->words->text('it makes customer accounts'),
            $permission === 'customers:group' => $this->words->text('it puts customers in and out of your customer groups, whose prices they then pay'),
            $permission === 'coupons:make' => $this->words->text('it makes coupon codes, which take money off orders'),
            $permission === 'newsletter:read' => $this->words->text('it sees who is on your newsletter, with their names and emails'),
            $permission === 'prices:change' => $this->words->text('it changes what customers pay: prices, discounts or fees, down to nothing'),
            $permission === 'payments:take' => $this->words->text('it takes customers’ payments, and says which orders are paid'),
            $permission === 'cart:read' => $this->words->text('it sees what shoppers have in their carts and hears of every change, with the customer’s number'),
            $permission === 'cart:change' => $this->words->text('it sees what shoppers have in their carts and hears of every change, and adds, changes and removes items in it at the shop’s prices, by itself too, without a click'),
            $permission === 'checkout:show' => $this->words->text('it shows parts of its own on the checkout, under its name; they cannot read what customers type into the shop’s form'),
            $permission === 'email:send' => $this->words->text('it sends emails from the shop’s address'),
            $permission === 'assets:serve' => $this->words->text('it runs scripts of its own in visitors’ browsers, in frames apart from the shop’s pages'),
            $permission === 'browser:keep' => $this->words->text('it keeps a few small values in a visitor’s browser, such as a choice they made, where your setting under the list of extensions allows it'),
            $permission === 'http' && $hosts !== [] => $this->words->text('it may send data to these sites, and no other: %s', [implode(', ', $hosts)]),
            $permission === 'http' => $this->words->text('it sends requests to other sites'),
            str_starts_with($permission, 'embed_forms:') => $this->words->text('the pages it shows of this site may also send forms and open windows, as a sign-in or a booking does'),
            str_starts_with($permission, 'embed:') => $this->words->text('it shows pages, pictures and videos of this site and links to it, in your shop and its emails; the site learns your visitors’ network addresses'),
            default => null,
        };
    }
}
