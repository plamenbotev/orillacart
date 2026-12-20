<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Forms;

use OrillaCart\Forms\Domain\FormUpload;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1151: an order's files are deleted once the database keeps the order's deletion. Deleted at once, inside the
 * transaction, a deletion refused after them brought the rows back naming files that were gone. So with a file of a
 * product download.
 */
final class UploadsGoOnceKeptTest extends TestCase
{
    public function testAnOrdersFilesStayWhenItsDeletionRollsBack(): void
    {
        $shop = new TestShop();
        $file = tempnam(sys_get_temp_dir(), 'oc-upload');
        self::assertIsString($file);
        file_put_contents($file, 'a picture');
        $stored = $shop->files->store($file, 'a.png');
        $upload = new FormUpload('token', $stored->key, 'a.png', 'image/png', 9, $shop->clock->now());
        $upload->takenBy(7);
        $shop->transactions->run(static fn() => $shop->uploadRecords->save($upload));

        try {
            $shop->transactions->run(static function () use ($shop): never {
                $shop->uploads->forgetOrder(7);

                throw new \DomainException('The order cannot be deleted.');
            });
        } catch (\DomainException) {
        }

        self::assertNotNull($shop->files->path($stored->key), 'the file is there while a row names it');

        $shop->uploads->forgetOrder(7);

        self::assertNull($shop->files->path($stored->key), 'deleted once its deletion is kept');
        self::assertSame([], $shop->uploadRecords->ofOrder(7));
    }

    /** The same for a product's download no order needs: deleted with a product change that then rolls back. */
    public function testADownloadsFileStaysWhenItsRemovalRollsBack(): void
    {
        $shop = new TestShop();
        $file = tempnam(sys_get_temp_dir(), 'oc-download');
        self::assertIsString($file);
        file_put_contents($file, 'a book');
        $stored = $shop->files->store($file, 'book.pdf');

        try {
            $shop->transactions->run(static function () use ($shop, $stored): never {
                $shop->downloads->forgetFile($stored->key);

                throw new \DomainException('The product changed meanwhile.');
            });
        } catch (\DomainException) {
        }
        self::assertNotNull($shop->files->path($stored->key));

        $shop->transactions->run(static fn() => $shop->downloads->forgetFile($stored->key));
        self::assertNull($shop->files->path($stored->key));
    }
}
