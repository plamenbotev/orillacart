<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Checkout\FieldContext;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Forms\Application\Dto\AskedField;
use OrillaCart\Forms\Application\Dto\GivenAnswer;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Forms\Application\ShopForms;
use OrillaCart\Ordering\Application\Dto\OrderFieldView;
use OrillaCart\Shared\Domain\InvalidFields;
use OrillaCart\Shared\Extension\ClosedFailures;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Log\LoggerInterface;

/**
 * The questions checkout asks besides the shop's own: add-ons' fields, then the shop's checkout forms for the
 * products in the cart. Which the form shows, and the answers an order keeps. A shipping question is asked only of
 * an order that ships.
 */
final readonly class CheckoutFields
{
    public function __construct(
        private InstalledExtensions $extensions,
        private LoggerInterface $logger,
        private ExtensionFailures $failures,
        private ShopForms $forms,
        private FieldAnswers $answers,
        private ClosedFailures $closedFailures,
    ) {}

    /**
     * @param list<ItemQuote> $items what the order holds
     *
     * @return list<AskedField>
     */
    public function asked(array $items, bool $ships): array
    {
        return array_map(static fn(array $field): AskedField => $field[0], $this->fields($items, $ships));
    }

    /**
     * Checks the answers and gives them as the order keeps them: a choice by its label, a ticked box as "Yes"; a
     * question left unanswered is not kept.
     *
     * @param array<array-key, mixed> $answers by field id, as the form sent them
     * @param list<ItemQuote>         $items   what the order holds
     *
     * @return array{list<OrderFieldView>, array<string, array{label: string, answer: string}>} the answers, and those
     *         whose question or choice reads otherwise in the shop's own language (design 51), by field id
     *
     * @throws InvalidFields with each refused answer next to its field, as fields.vat_number
     */
    public function answers(array $answers, FieldContext $context, array $items, bool $ships): array
    {
        $addOns = [];
        $fields = [];
        foreach ($this->fields($items, $ships) as [$asked, $field]) {
            $fields[] = $asked;
            if ($field !== null) {
                $addOns[$asked->id] = $field;
            }
        }
        $given = $this->answers->check($fields, $answers, 'fields.', check: fn(AskedField $asked, string $answer): ?string => isset($addOns[$asked->id]) ? $this->check($addOns[$asked->id], $answer, $context) : null);

        $rows = array_map(static fn(GivenAnswer $answer): array => ['id' => $answer->id, 'label' => $answer->label, 'answer' => $answer->answer, 'value' => $answer->value, 'price' => $answer->price, 'upload_id' => $answer->uploadId], $given);
        $shop = [];
        foreach ($this->forms->shopWords($rows) ?? [] as $index => $words) {
            if ($words !== ['label' => $rows[$index]['label'], 'answer' => $rows[$index]['answer']]) {
                $shop[$rows[$index]['id']] = $words;
            }
        }

        return [array_map(static fn(GivenAnswer $answer): OrderFieldView => new OrderFieldView($answer->id, $answer->label, $answer->answer, $answer->value === $answer->answer ? null : $answer->value), $given), $shop];
    }

    /**
     * The answers an order kept, as the add-ons' order adjusters read them when it is priced again: what the form
     * sent. An order taken before 2026-12-20 kept only the words, as does an answer the shop corrected (PLAN 1130):
     * for an add-on's question still asked, a ticked box ("Yes") is "1" again and a choice's label its value. The
     * words stand for any other: a text, a question no longer asked, a shop form's, a label that reads otherwise now.
     *
     * @param list<OrderFieldView> $kept
     *
     * @return array<string, string> by field id
     */
    public function keptValues(array $kept): array
    {
        $values = [];
        $asked = null;
        foreach ($kept as $field) {
            if ($field->value !== null) {
                $values[$field->id] = $field->value;
                continue;
            }
            $asked ??= array_column(array_map(static fn(CheckoutField $field): array => [$field->id, $field], $this->extensions->checkoutFields()), 1, 0);
            $values[$field->id] = self::sent($asked[$field->id] ?? null, $field->answer);
        }

        return $values;
    }

    /** What the form sent for the words kept, told by the add-on's question; the words where they tell nothing. */
    private static function sent(?CheckoutField $field, string $words): string
    {
        if ($field?->kind === CheckoutField::CHECKBOX) {
            return $words === FieldAnswers::YES ? '1' : $words;
        }
        $value = $field?->kind === CheckoutField::CHOICE ? array_search($words, $field->choices, true) : false;

        return $value === false ? $words : (string) $value;
    }

    /**
     * Each field as asked, with the add-on's own when it is one.
     *
     * @param list<ItemQuote> $items
     *
     * @return list<array{AskedField, ?CheckoutField}>
     */
    private function fields(array $items, bool $ships): array
    {
        $fields = [];
        foreach ($this->extensions->checkoutFields() as $field) {
            $fields[] = [new AskedField(
                $field->id,
                $field->label,
                $field->kind,
                $field->required,
                $field->help,
                longest: $field->longest,
                choices: array_map(static fn(string $value, string $label): array => ['value' => $value, 'label' => $label, 'price' => null], array_map('strval', array_keys($field->choices)), array_values($field->choices)),
                section: $field->section,
            ), $field];
        }
        $products = array_map(static fn(ItemQuote $item): array => ['product_id' => $item->productId, 'category_ids' => $item->categoryIds], $items);
        foreach ($this->forms->checkoutFields($products) as $field) {
            $fields[] = [$field, null];
        }

        return array_values(array_filter($fields, static fn(array $field): bool => $ships || $field[0]->section !== CheckoutField::SHIPPING));
    }

    /**
     * What the add-on's own check says. One that fails is logged and the answer taken, noted on the order; one that
     * fails closed refuses the answer for now.
     */
    private function check(CheckoutField $field, string $answer, FieldContext $context): ?string
    {
        if ($field->check === null) {
            return null;
        }
        try {
            return $field->check->check($answer, $context);
        } catch (\Throwable $e) {
            $this->logger->error('The check of the checkout field {field} failed: {message}', ['field' => $field->id, 'message' => $e->getMessage(), 'exception' => $e]);
            if ($field->check instanceof FailsClosed) {
                $this->closedFailures->failed('checkout_field:' . $field->id, \sprintf('The check of the checkout field %s failed: no order with an answer to it can be placed until it answers. The log says why.', $field->id));

                return 'This answer cannot be checked right now. Try again in a moment.';
            }
            $this->failures->record(\sprintf('The check of the checkout field "%s" failed; the answer was taken unchecked.', $field->label), false);

            return null;
        }
    }

    /**
     * The answers as the order adjusters read them: text by field id, a checked box "1", an unchecked one absent.
     *
     * @param array<string, string|bool|int> $fields
     *
     * @return array<string, string>
     */
    public static function asText(array $fields): array
    {
        $text = [];
        foreach ($fields as $id => $answer) {
            if ($answer === false || $answer === '') {
                continue;
            }
            $text[(string) $id] = $answer === true ? '1' : (string) $answer;
        }

        return $text;
    }
}
