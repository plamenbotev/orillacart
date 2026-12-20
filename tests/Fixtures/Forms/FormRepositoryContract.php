<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Forms;

use OrillaCart\Forms\Domain\FieldKind;
use OrillaCart\Forms\Domain\Form;
use OrillaCart\Forms\Domain\FormField;
use OrillaCart\Forms\Domain\FormPlacement;
use OrillaCart\Forms\Domain\FormRepository;
use OrillaCart\Forms\Domain\FormScope;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's forms does, MySQL's and the tests' alike (PLAN 1160): the forms in their order
 * (then as they came), those switched on for a place apart, each with its questions and the products it is for,
 * and every change in one of the shop's transactions.
 */
abstract class FormRepositoryContract extends TestCase
{
    /** Names no shop gives, so a test on a site with forms of its own sees only its own. */
    protected const string PREFIX = 'Contract form ';

    abstract protected function forms(): FormRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testTheFormsAreInTheirOrderAndThoseSwitchedOnArePerPlace(): void
    {
        $engraving = $this->saved(self::PREFIX . 'Engraving', FormPlacement::Product, 2);
        $gift = $this->saved(self::PREFIX . 'Gift note', FormPlacement::Product, 1);
        $purchase = $this->saved(self::PREFIX . 'Purchase order', FormPlacement::Checkout, 1);
        $off = $this->saved(self::PREFIX . 'Retired', FormPlacement::Product, 0, false);
        $wrap = $this->saved(self::PREFIX . 'Wrapping', FormPlacement::Product, 1);
        $this->forget();
        $forms = $this->forms();

        self::assertSame([$off, $gift, $purchase, $wrap, $engraving], $this->own($forms->all()), 'by position, then in the order they came');
        self::assertSame([$gift, $wrap, $engraving], $this->own($forms->active(FormPlacement::Product)), 'switched on, of the place');
        self::assertSame([$purchase], $this->own($forms->active(FormPlacement::Checkout)));
    }

    public function testAFormKeepsItsQuestionsAndWhatItIsFor(): void
    {
        $form = new Form(self::PREFIX . 'Engraving', FormPlacement::Product);
        $form->aimAt(FormScope::Products, [], [11, 12]);
        $form->replaceFields([new FormField('text', 'Your text', FieldKind::Text, true, longest: 20, price: '2.50'), new FormField('when', 'Ready by', FieldKind::Date)]);
        $id = $this->savedForm($form);
        $this->forget();
        $forms = $this->forms();

        $found = self::kept($forms->find($id));
        self::assertSame([self::PREFIX . 'Engraving', FormPlacement::Product, FormScope::Products, [11, 12], []], [$found->name(), $found->placement(), $found->scope(), $found->productIds(), $found->categoryIds()]);
        self::assertEquals($form->fields(), $found->fields(), 'every question as it was asked');
        self::assertNull($forms->find($id + 1_000_000));

        $found->rename(self::PREFIX . 'Engraved text');
        $found->activate(false);
        $found->aimAt(FormScope::Categories, [5], []);
        $this->inTransaction(static fn() => $forms->save($found));
        $this->forget();
        $found = self::kept($forms->find($id));
        self::assertSame([self::PREFIX . 'Engraved text', false, FormScope::Categories, [5], []], [$found->name(), $found->isActive(), $found->scope(), $found->categoryIds(), $found->productIds()]);

        $this->inTransaction(static fn() => $forms->remove($found));
        $this->forget();
        self::assertNull($forms->find($id));
    }

    /** A form is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $forms = $this->forms();
        $id = $this->saved(self::PREFIX . 'Kept', FormPlacement::Checkout, 0);
        $kept = self::kept($forms->find($id));
        $refused = 0;
        foreach ([static fn() => $forms->save(new Form(self::PREFIX . 'Outside', FormPlacement::Checkout)), static fn() => $forms->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertSame([$id], $this->own($this->forms()->all()), 'the refused save kept nothing, the refused remove took nothing away');
    }

    /** @return int the form's id */
    private function saved(string $name, FormPlacement $placement, int $position, bool $active = true): int
    {
        $form = new Form($name, $placement);
        $form->moveTo($position);
        $form->activate($active);

        return $this->savedForm($form);
    }

    private function savedForm(Form $form): int
    {
        $forms = $this->forms();
        $this->inTransaction(static fn() => $forms->save($form));

        return $form->id();
    }

    /**
     * @param list<Form> $forms
     *
     * @return list<int> the ids of the test's own, in the order given
     */
    private function own(array $forms): array
    {
        return array_values(array_map(static fn(Form $form): int => $form->id(), array_filter($forms, static fn(Form $form): bool => str_starts_with($form->name(), self::PREFIX))));
    }

    private static function kept(?Form $found): Form
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
