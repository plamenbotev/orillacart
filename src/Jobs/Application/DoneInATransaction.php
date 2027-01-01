<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * A handler that changes the shop's database and nothing outside it: its work and the job's end are kept in one
 * transaction, so the job is done once, whatever becomes of its worker. A mail it sends is queued with that transaction
 * (OutboxMailer). It asks no other server anything.
 */
interface DoneInATransaction {}
