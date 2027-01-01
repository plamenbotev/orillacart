<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;

/**
 * Takes back the work of a job that did not succeed (DoneInATransaction), with what becomes of the job.
 *
 * @internal for JobRunner
 */
final class NotDone extends \RuntimeException
{
    /** @param JobOutcome|null $outcome null when the job is another worker's by now */
    public function __construct(public readonly ?JobOutcome $outcome)
    {
        parent::__construct('The job was not done.');
    }
}
