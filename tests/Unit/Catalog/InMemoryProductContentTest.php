<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\Catalog\ProductContentContract;

/** The tests' product posts, to the same contract as WordPress's (WordPressProductContentTest). */
final class InMemoryProductContentTest extends ProductContentContract
{
    private InMemoryProductContent $content;
    /** Posts and terms are numbered as WordPress numbers them: one after another. */
    private int $next = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->content = new InMemoryProductContent();
    }

    protected function content(): ProductContent
    {
        return $this->content;
    }

    protected function post(string $title, string $status = 'publish'): int
    {
        $id = $this->next++;
        $this->content->add($id, $title, $status === 'publish');

        return $id;
    }

    protected function category(string $name, ?int $parent = null): int
    {
        $id = $this->next++;
        if ($parent !== null) {
            $this->content->parents[$id] = $parent;
        }

        return $id;
    }

    protected function brand(string $name): int
    {
        return $this->next++;
    }

    protected function identify(int $productId, string $barcode, string $partNumber): void
    {
        $this->content->identifiers[$productId] = ['barcode' => $barcode, 'partNumber' => $partNumber];
    }

    protected function file(int $productId, array $categories, array $brands): void
    {
        $this->content->terms[$productId] = ['categories' => $categories, 'brands' => $brands];
    }
}
