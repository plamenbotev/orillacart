<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1149 and 1140: every change of a product's details runs in one of the shop's transactions, read inside it,
 * so a conflict is the shop's ChangedMeanwhile (409) and several steps are kept whole. The in-memory store refuses
 * a save outside one, as FlushInTransaction does.
 */
final class ProductChangesInTransactionsTest extends TestCase
{
    private TestShop $shop;
    private int $medium;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(11, 'Hoodie');
        $hoodie = $this->shop->products->save(11, new SaveProduct('40', weight: '0.4', attributes: [new SaveAttribute('Size', [new SaveOption('S'), new SaveOption('M')], required: true)]));
        $this->medium = $hoodie->attributes[0]->options[1]->id;
        $this->shop->content->add(20, 'Guide');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
    }

    public function testTheQuickEditsPriceIsSavedInATransaction(): void
    {
        $this->shop->products->changePrice(20, '9');

        self::assertSame('9', $this->shop->products->product(20)->price);
    }

    public function testAVariationIsAddedChangedAndRemovedInTransactions(): void
    {
        $variation = $this->shop->products->addVariation(11, new SaveVariation([$this->medium], '44'));
        $this->shop->products->changeVariation(11, $variation->id, new SaveVariation([$this->medium], '45'));
        self::assertSame('45', $this->shop->products->product(11)->variations[0]->price);

        $this->shop->products->removeVariation(11, $variation->id);

        self::assertSame([], $this->shop->products->product(11)->variations);
        self::assertFalse($this->shop->content->exists($variation->id), 'its post went with it');
    }

    public function testDownloadsAreAddedRenamedAndRemovedInTransactions(): void
    {
        $file = $this->shop->downloadFiles->add(20, new UploadDownload(TemporaryPrivateFiles::upload('%PDF guide'), 'guide.pdf'));
        $this->shop->downloadFiles->rename(20, $file->id, 'The guide.pdf');
        self::assertSame(['The guide.pdf'], array_map(static fn($download): string => $download->name, $this->shop->products->product(20)->downloads));

        $this->shop->downloadFiles->remove(20, $file->id);

        self::assertSame([], $this->shop->products->product(20)->downloads);
    }

    public function testACopyIsOneTransaction(): void
    {
        $this->shop->products->addVariation(11, new SaveVariation([$this->medium], '44'));
        $before = $this->shop->transactions->outermost;

        $this->shop->products->duplicate(11);

        self::assertSame(1, $this->shop->transactions->outermost - $before, 'the copy, its details and its variations are kept together, or none of them');
    }
}
