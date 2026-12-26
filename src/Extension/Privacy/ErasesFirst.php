<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * A holder that has something to forget which the shop's transaction cannot hold, as what a service elsewhere keeps of
 * the person. It is asked first, before the shop erases anything of its own. Since version 55.
 */
interface ErasesFirst extends HoldsPersonalData
{
    /**
     * Outside any transaction, so it may call another server. What throws ends the erasure: the shop keeps its part, and
     * asks again later. So it may be called again for a person already forgotten here, and then has nothing to do.
     *
     * @throws NotErased to say which part did not forget; any other names the add-on
     */
    public function eraseFirst(string $email, ?int $customerId): void;
}
