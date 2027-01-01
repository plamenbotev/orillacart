<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * A handler whose waiting jobs stay when the person they name is erased: they carry the erasure out, as at a mailing
 * list, or a right the person used, as a withdrawal. Those of every other type that names people are taken back.
 */
interface KeptAtErasure extends NamesPeople {}
