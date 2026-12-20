<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Search;

use OrillaCart\Search\Application\ProductTexts;
use OrillaCart\Tests\Fixtures\Search\FixedProductTexts;
use OrillaCart\Tests\Fixtures\Search\ProductPost;
use OrillaCart\Tests\Fixtures\Search\ProductTextsContract;

/** The tests' products' words, to the same contract as the site's (WordPressProductTextsTest). */
final class FixedProductTextsTest extends ProductTextsContract
{
    private FixedProductTexts $texts;
    private int $lastId = 0;

    protected function setUp(): void
    {
        $this->texts = new FixedProductTexts();
    }

    protected function productTexts(): ProductTexts
    {
        return $this->texts;
    }

    protected function post(ProductPost $post): int
    {
        $this->texts->put(++$this->lastId, $post);

        return $this->lastId;
    }
}
