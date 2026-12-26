<?php

declare(strict_types=1);

namespace OrillaCart\Forms\Application;

use OrillaCart\Forms\Application\Dto\AskedField;
use OrillaCart\Forms\Application\Dto\GivenAnswer;
use OrillaCart\Forms\Domain\FieldChoice;
use OrillaCart\Forms\Domain\FieldKind;
use OrillaCart\Forms\Domain\Form;
use OrillaCart\Forms\Domain\FormField;
use OrillaCart\Forms\Domain\FormPlacement;
use OrillaCart\Forms\Domain\FormRepository;
use OrillaCart\Shared\Domain\InvalidFields;

/**
 * The shop's forms where they are asked: a product's questions on its page and in the cart, and checkout's for the
 * products in the cart.
 */
final readonly class ShopForms
{
    public function __construct(
        private FormRepository $forms,
        private FieldAnswers $answers,
        private FormTexts $texts,
    ) {}

    /**
     * @param list<int> $categoryIds the product's, each with those above it
     *
     * @return list<AskedField>
     */
    public function productFields(int $productId, array $categoryIds): array
    {
        return $this->asked(FormPlacement::Product, static fn(Form $form): bool => $form->isFor($productId, $categoryIds));
    }

    /**
     * Checks the answers for one item. From the shopper, files are named by their token; from the cart ($kept), by
     * the id the cart kept.
     *
     * @param list<int> $categoryIds
     *
     * @return list<GivenAnswer>
     *
     * @throws InvalidFields as personalisation.<field id>
     */
    public function productAnswers(int $productId, array $categoryIds, mixed $sent, bool $kept = false): array
    {
        return $this->answers->check($this->productFields($productId, $categoryIds), $sent, 'personalisation.', $kept);
    }

    /**
     * The questions checkout asks for these products: a form is asked once when the cart holds any product it is for.
     *
     * @param list<array{product_id: int, category_ids: list<int>}> $items
     *
     * @return list<AskedField>
     */
    public function checkoutFields(array $items): array
    {
        return $this->asked(FormPlacement::Checkout, static function (Form $form) use ($items): bool {
            foreach ($items as $item) {
                if ($form->isFor($item['product_id'], $item['category_ids'])) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * The answers' questions and chosen choices in the shop's own words (design 51), where the shopper was asked in
     * another language: what the order keeps for the shop. Add-ons' questions, and what the shopper typed, stay.
     *
     * @param list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}> $answers
     *
     * @return list<array{label: string, answer: string}>|null null when every one reads the same
     */
    public function shopWords(array $answers): ?array
    {
        $forms = [];
        $words = [];
        foreach ($answers as $answer) {
            $own = ['label' => $answer['label'], 'answer' => $answer['answer']];
            if (preg_match('/^f(\d+)_([a-z][a-z0-9_]*)$/D', $answer['id'], $id) === 1) {
                $form = $forms[$id[1]] ??= $this->forms->find((int) $id[1]);
                foreach ($form?->fields() ?? [] as $field) {
                    if ($field->key !== $id[2]) {
                        continue;
                    }
                    $own['label'] = $field->label;
                    foreach ($field->kind === FieldKind::Choice ? $field->choices : [] as $choice) {
                        if ($choice->value === $answer['value']) {
                            $own['answer'] = $choice->label;
                        }
                    }
                }
            }
            $words[] = $own;
        }
        $same = array_map(static fn(array $answer): array => ['label' => $answer['label'], 'answer' => $answer['answer']], $answers);

        return $words === $same ? null : $words;
    }

    /**
     * @param \Closure(Form): bool $for
     *
     * @return list<AskedField>
     */
    private function asked(FormPlacement $placement, \Closure $for): array
    {
        $forms = array_values(array_filter($this->forms->active($placement), $for));
        // In the shopper's language; the answers keep the words they were asked in.
        $shown = $this->texts->shownFor($forms);
        $fields = [];
        foreach ($forms as $form) {
            array_push($fields, ...array_map(static fn(FormField $field): AskedField => self::field($form, FormTexts::shown($field, $shown[$form->id()] ?? [])), $form->fields()));
        }

        return $fields;
    }

    private static function field(Form $form, FormField $field): AskedField
    {
        return new AskedField(
            $form->fieldId($field->key),
            $field->label,
            $field->kind->value,
            $field->required,
            $field->help,
            $field->placeholder,
            $field->longest,
            array_map(static fn(FieldChoice $choice): array => ['value' => $choice->value, 'label' => $choice->label, 'price' => $choice->price], $field->choices),
            $field->display,
            $field->price,
            $field->min,
            $field->max,
            $field->whole,
            $field->section->value,
            $field->condition === null ? null : ['field' => $form->fieldId($field->condition->field), 'values' => $field->condition->values],
            $field->types,
            $field->largest,
            $field->pdfLinks,
        );
    }
}
