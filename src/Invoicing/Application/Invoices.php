<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Application;

use OrillaCart\Invoicing\Application\Dto\InvoiceBuyer;
use OrillaCart\Invoicing\Application\Dto\InvoiceDocument;
use OrillaCart\Invoicing\Application\Dto\InvoiceSettingsView;
use OrillaCart\Invoicing\Application\Dto\InvoiceView;
use OrillaCart\Invoicing\Application\Dto\Seller;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Invoicing\Domain\Event\CreditNoteIssued;
use OrillaCart\Invoicing\Domain\Event\InvoiceIssued;
use OrillaCart\Invoicing\Domain\Invoice;
use OrillaCart\Invoicing\Domain\InvoiceKind;
use OrillaCart\Invoicing\Domain\InvoiceNotFound;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Invoicing\Domain\InvoiceSettings;
use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\Dto\TaxLineView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tax\Application\GoodsOrigin;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The shop's invoices: one for each order once it is paid, and a credit note for each refund. Each takes the
 * next number of its series in the transaction that pays or refunds the order, so the numbers have no gaps.
 */
final readonly class Invoices
{
    public function __construct(
        private InvoiceRepository $invoices,
        private InvoiceSettingsRepository $settings,
        private OrderService $orders,
        private InvoiceLinks $links,
        private ShopCalendar $calendar,
        private ClockInterface $clock,
        private InvoiceKeys $keys,
        private EventDispatcherInterface $events,
        private SettingsService $shop,
        private GoodsOrigin $origin,
    ) {}

    /**
     * The invoice of an order that was just paid, by its number; nothing when it has one, or for a test order,
     * which takes no number of the shop's series (design 62). Run it in the payment's transaction.
     *
     * @throws OrderNotFound
     */
    public function invoice(int $orderId): ?string
    {
        foreach ($this->invoices->ofOrder($orderId) as $issued) {
            if ($issued->kind() === InvoiceKind::Invoice) {
                return null;
            }
        }
        $order = $this->orders->inCustomerWords($orderId);
        if ($order->test) {
            return null;
        }

        return $this->issue($orderId, InvoiceKind::Invoice, Money::of($order->total), $order->currency, []);
    }

    /**
     * The credit note of money given back; none for a test order, which took no invoice (design 62). Run it in the
     * refund's transaction.
     *
     * @param list<array{line: int, quantity: int}>                       $lines
     * @param list<array{name: string, percent: string, amount: string}> $taxes the tax inside the amount, by rate
     *
     * @throws OrderNotFound
     */
    public function creditNote(int $orderId, string $amount, array $lines, array $taxes = []): ?string
    {
        $order = $this->orders->inCustomerWords($orderId);
        if ($order->test) {
            return null;
        }

        return $this->issue($orderId, InvoiceKind::CreditNote, Money::of($amount), $order->currency, $lines, $taxes);
    }

    /**
     * @return list<InvoiceView>
     *
     * @throws OrderNotFound
     */
    public function ofOrder(int $orderId): array
    {
        $this->orders->order($orderId);

        return array_map(fn(Invoice $invoice): InvoiceView => $this->view($invoice, $this->keys->issue($invoice->number())), $this->invoices->ofOrder($orderId));
    }

    /**
     * A printable document, for whoever holds a key of its link that still works (InvoiceKeys).
     *
     * @throws InvoiceNotFound also for a key that is not the document's, or expired
     */
    public function document(string $number, #[\SensitiveParameter] string $key): InvoiceDocument
    {
        $invoice = $this->invoices->findByNumber($number) ?? throw new InvoiceNotFound();
        if (!$this->keys->opens($invoice->number(), $key)) {
            throw new InvoiceNotFound();
        }

        return $this->documentOf($invoice, $key);
    }

    /**
     * A document by its number, for the shop's own work (sending it on); its link carries a new key.
     *
     * @throws InvoiceNotFound
     */
    public function issued(string $number): InvoiceDocument
    {
        $invoice = $this->invoices->findByNumber($number) ?? throw new InvoiceNotFound();

        return $this->documentOf($invoice, $this->keys->issue($invoice->number()));
    }

    /**
     * @throws InvoiceNotFound
     */
    private function documentOf(Invoice $invoice, string $key): InvoiceDocument
    {
        try {
            $order = $this->orders->inCustomerWords($invoice->orderId());
        } catch (OrderNotFound) {
            throw new InvoiceNotFound();
        }
        $corrects = null;
        if ($invoice->kind() === InvoiceKind::CreditNote) {
            foreach ($this->invoices->ofOrder($invoice->orderId()) as $issued) {
                if ($issued->kind() === InvoiceKind::Invoice) {
                    $corrects = $issued->number();
                }
            }
        }

        return new InvoiceDocument(
            $this->view($invoice, $key),
            $invoice->seller(),
            $order,
            $invoice->lines(),
            $corrects,
            $invoice->taxes(),
            self::inShopCurrency($order, $invoice->shopDecimals(), $invoice->kind() === InvoiceKind::CreditNote ? $invoice->taxes() : array_map(static fn(TaxLineView $tax): array => ['name' => $tax->name, 'percent' => $tax->percent, 'amount' => $tax->amount], $order->taxes)),
            // Billed to whom it was issued to: an erasure or a changed contact since leaves it as it was.
            InvoiceBuyer::fromStored($invoice->buyer()) ?? InvoiceBuyer::of($order),
            $invoice->decimals(),
        );
    }

    /**
     * A document's taxes in the shop's currency, at the order's exchange rate; null for one in the shop's currency.
     *
     * @param list<array{name: string, percent: string, amount: string}> $taxes
     *
     * @return array{currency: string, decimals: int, rate: string, taxes: list<array{name: string, percent: string, amount: string}>, total: string}|null
     */
    private static function inShopCurrency(OrderView $order, int $decimals, array $taxes): ?array
    {
        if ($order->shopCurrency === null || $order->exchangeRate === null) {
            return null;
        }
        $converted = array_map(static fn(array $tax): array => ['name' => $tax['name'], 'percent' => $tax['percent'], 'amount' => (string) Money::of($tax['amount'])->from($order->exchangeRate)->rounded($decimals)], $taxes);

        return [
            'currency' => $order->shopCurrency,
            'decimals' => $decimals,
            'rate' => $order->exchangeRate,
            'taxes' => $converted,
            'total' => (string) array_reduce($converted, static fn(Money $sum, array $tax): Money => $sum->add(Money::of($tax['amount'])), Money::zero()),
        ];
    }

    /**
     * The document of the order's invoice, or of a credit note, for the shop's own emails; null when it has none.
     *
     * @param string|null $number one of the order's documents of the kind, as a refund's credit note; null for its
     *                            latest
     */
    public function latest(int $orderId, InvoiceKind $kind, ?string $number = null): ?InvoiceDocument
    {
        $latest = null;
        foreach ($this->invoices->ofOrder($orderId) as $issued) {
            if ($issued->kind() === $kind && ($number === null || $issued->number() === $number)) {
                $latest = $issued;
            }
        }
        if ($latest === null) {
            return null;
        }

        return $this->documentOf($latest, $this->keys->issue($latest->number()));
    }

    /** The number of the order's latest document of the kind; null when it has none. */
    public function latestNumber(int $orderId, InvoiceKind $kind): ?string
    {
        $latest = null;
        foreach ($this->invoices->ofOrder($orderId) as $issued) {
            if ($issued->kind() === $kind) {
                $latest = $issued->number();
            }
        }

        return $latest;
    }

    public function settings(): InvoiceSettingsView
    {
        return InvoiceSettingsView::fromSettings($this->settings->load());
    }

    public function updateSettings(UpdateInvoiceSettings $command): InvoiceSettingsView
    {
        $settings = new InvoiceSettings(
            trim($command->legalName),
            trim($command->address),
            trim($command->vatNumber),
            trim($command->companyNumber),
            trim($command->bankDetails),
            trim($command->footer),
            $command->invoicePrefix,
            $command->creditNotePrefix,
            $command->yearly,
            $command->attachToEmails,
            $command->eInvoices,
            trim($command->phone),
            trim($command->email),
            trim($command->peppolId),
        );
        $this->settings->save($settings);

        return InvoiceSettingsView::fromSettings($settings);
    }

    /** Adds a line to the footer of invoices, such as why no VAT is charged, unless the footer says it already. */
    public function addFooterNote(string $note): InvoiceSettingsView
    {
        $current = $this->settings();
        if (str_contains($current->footer, trim($note))) {
            return $current;
        }

        return $this->updateSettings(UpdateInvoiceSettings::keeping($current)->withFooter(trim($current->footer . "\n" . trim($note))));
    }

    /** The bank account invoices give, the other invoice settings as they are. */
    public function changeBankDetails(string $details): InvoiceSettingsView
    {
        return $this->updateSettings(UpdateInvoiceSettings::keeping($this->settings())->withBankDetails($details));
    }

    /** The seller invoices name, the other invoice settings as they are. */
    public function changeSeller(Seller $seller): InvoiceSettingsView
    {
        return $this->updateSettings(UpdateInvoiceSettings::keeping($this->settings())->withSeller($seller));
    }

    /**
     * @param list<array{line: int, quantity: int}>                       $lines
     * @param list<array{name: string, percent: string, amount: string}> $taxes
     */
    private function issue(int $orderId, InvoiceKind $kind, Money $amount, string $currency, array $lines, array $taxes = []): string
    {
        $settings = $this->settings->load();
        $now = $this->clock->now();
        $year = $now->setTimezone($this->calendar->timezone())->format('Y');
        $counter = $this->invoices->lockedCounter($kind->value . ($settings->yearly ? ':' . $year : ''));
        $sequence = $counter->take();
        $this->invoices->saveCounter($counter);
        $number = $settings->prefix($kind) . ($settings->yearly ? $year . '-' : '') . str_pad((string) $sequence, 5, '0', \STR_PAD_LEFT);
        $order = $this->orders->order($orderId);
        $shop = $this->shop->current();
        // Goods that never were where the shop is are no export of its: the document keeps that, whatever the settings say later.
        $goodsFrom = $this->origin->acrossTheBorder();
        $decimals = self::decimals($kind, $order, $amount, $taxes, $shop->decimalsOf($currency));
        $this->invoices->save(new Invoice($orderId, $kind, $number, $amount, $currency, $settings->seller() + ($goodsFrom === null ? [] : ['goods_from' => $goodsFrom]), $now, $lines, $taxes, InvoiceBuyer::of($order)->stored(), $decimals, $shop->decimalsOf($order->shopCurrency ?? $currency)));
        $this->events->dispatch($kind === InvoiceKind::Invoice ? new InvoiceIssued($orderId, $number) : new CreditNoteIssued($orderId, $number));

        return $number;
    }

    /**
     * The decimals to write a document in: the shop's, or more where the order was charged in more, as one placed
     * before the shop went over to whole units. EN 16931 and the VAT directive ask for what was charged, in no fixed
     * number of decimals.
     *
     * @param list<array{name: string, percent: string, amount: string}> $taxes
     */
    private static function decimals(InvoiceKind $kind, OrderView $order, Money $amount, array $taxes, int $shops): int
    {
        $limit = new Currency($order->currency)->decimals();
        if ($shops >= $limit) {
            return $shops;
        }
        $charged = [$amount, Money::of($order->total), ...array_map(static fn(TaxLineView $tax): Money => Money::of($tax->amount), $order->taxes), ...array_map(static fn(array $tax): Money => Money::of($tax['amount']), $taxes)];
        $needed = max($shops, ...array_map(static fn(Money $sum): int => $sum->decimals(), $charged));
        if ($kind === InvoiceKind::Invoice) {
            // Two half units add to a whole. Only the invoice shows the prices of the original lines.
            foreach ([...$order->lines, ...$order->charges] as $line) {
                foreach ([$line->unitPrice, $line->total, $line->discount, $line->tax] as $value) {
                    $needed = max($needed, Money::of($value)->decimals());
                }
            }
            foreach ($order->discounts as $discount) {
                $needed = max($needed, Money::of($discount->amount)->decimals());
            }
        }

        // A half forint needs one digit to store, but the currency writes it as 0.50.
        return $needed > $shops ? $limit : $shops;
    }

    private function view(Invoice $invoice, string $key): InvoiceView
    {
        return new InvoiceView(
            $invoice->number(),
            $invoice->kind()->value,
            (string) $invoice->amount(),
            $invoice->currency(),
            $invoice->issuedAt()->format(\DATE_ATOM),
            $this->links->documentUrl($invoice->number(), $key),
            $this->settings->load()->eInvoices === InvoiceSettings::NO_EINVOICES ? null : $this->links->xmlUrl($invoice->number(), $key),
        );
    }
}
