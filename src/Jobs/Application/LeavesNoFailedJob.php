<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\QueuedJob;

/**
 * A handler some of whose jobs are not kept when they fail: a failed job stays for weeks with its payload, for
 * the shop to read and run again, and such a job's payload is what the shop was asked to forget (the email of a
 * person erased). The runner lets it go and says in the log which job it was, without the payload.
 */
interface LeavesNoFailedJob
{
    public function leavesNoFailedJob(QueuedJob $job): bool;
}
