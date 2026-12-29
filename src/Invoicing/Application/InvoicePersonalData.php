<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Application;

use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Invoicing\Application\Dto\InvoiceBuyer;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Ordering\Application\OrderService;

/**
 * The invoices and credit notes of a person's orders, with whom each was issued to. An erasure leaves them as they
 * are: an issued document is kept for the books.
 */
final readonly class InvoicePersonalData implements PersonalDataSource
{
    /** More orders than a person has. */
    private const int MOST_ORDERS = 100_000;

    public function __construct(private InvoiceRepository $invoices, private OrderService $orders) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $items = [];
        foreach ($this->orders->idsOfPerson($email, $customerId, self::MOST_ORDERS) as $orderId) {
            foreach ($this->invoices->ofOrder($orderId) as $invoice) {
                $buyer = InvoiceBuyer::fromStored($invoice->buyer());
                $items[] = ['group' => 'orillacart-invoices', 'label' => 'Invoices', 'id' => 'orillacart-invoice-' . $invoice->number(), 'data' => array_values(array_filter([
                    ['name' => 'Invoice', 'value' => $invoice->number()],
                    ['name' => 'Issued', 'value' => $invoice->issuedAt()->format(\DATE_ATOM)],
                    $buyer === null ? null : ['name' => 'Issued to', 'value' => $buyer->billing->oneLine()],
                    $buyer === null ? null : ['name' => 'Email', 'value' => $buyer->email],
                ]))];
            }
        }

        return $items;
    }
}
