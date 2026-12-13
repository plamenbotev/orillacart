<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Privacy;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Packages\Application\ExtensionJobHandler;
use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * What the extensions' runs left of a person erased, apart from their records and fields (ExtensionPersonalData):
 * the runs whose message or logged lines hold their email, the recordings that do, and the extensions' jobs still
 * waiting with it in their payload. A run, a recording or a job that names them only by an id stays: the runs for
 * as long as the shop keeps its history, a recording a day, a job until it ran.
 */
final readonly class ForgetErasedInExtensions implements ErasesPersonalData
{
    public function __construct(
        private RunLog $runs,
        private Recordings $recordings,
        private Jobs $jobs,
    ) {}

    public function erasedPerson(string $email): void
    {
        $this->forget($email);
    }

    /** A customer's email is what erasedPerson is given. */
    public function erasedCustomer(int $customerId): void {}

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->forget($email);
    }

    private function forget(string $email): void
    {
        $this->runs->forgetMentioning($email);
        $this->recordings->forgetMentioning($email);
        $this->jobs->forgetMentioning(ExtensionJobHandler::TYPE, $email);
    }
}
