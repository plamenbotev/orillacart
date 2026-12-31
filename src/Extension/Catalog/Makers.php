<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/**
 * Who makes the shop's products and who answers for them in the EU, as the EU's product safety rules ask every offer
 * to show. The product pages show a maker's name, address and contact to everyone. Since version 73.
 */
interface Makers
{
    /** @return list<MakerSummary> by name */
    public function all(): array;

    /** @throws \InvalidArgumentException without a name, address, country or contact, or for a value the shop cannot take */
    public function add(MakerDraft $maker): MakerSummary;

    /** @throws \InvalidArgumentException for no such maker, or a value the shop cannot take */
    public function change(int $id, MakerDraft $changes): MakerSummary;
}
