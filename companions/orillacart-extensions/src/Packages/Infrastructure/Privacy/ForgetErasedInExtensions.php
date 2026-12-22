<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Privacy;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Packages\Application\ErasureNotices;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Packages\Application\ExtensionJobHandler;
use OrillaCart\Packages\Application\ObjectStore;
use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * What the extensions' runs left of a person erased, apart from their records and fields (ExtensionPersonalData):
 * the runs whose message or logged lines hold their email, the recordings that do, the extensions' jobs with it
 * in their payload, the records and fields that hold it as a text and refer to nobody, and what was kept by a key
 * with it. The address is matched whole (HeldEmail). A run, a recording or a job that names them only by an id
 * stays: the runs for as long as the shop keeps its history, a recording a day, a job until it ran.
 */
final class ForgetErasedInExtensions implements ErasesPersonalData
{
    /** @var array<string, true> The emails forgotten in this request: an erasure names the same one for every order of the person. */
    private array $forgotten = [];
    private ?int $customerId = null;

    public function __construct(
        private readonly RunLog $runs,
        private readonly Recordings $recordings,
        private readonly Jobs $jobs,
        private readonly ObjectStore $objects,
        private readonly ExtensionCache $cache,
        private readonly PackageRepository $packages,
        private readonly ErasureNotices $notices,
    ) {}

    public function erasedPerson(string $email): void
    {
        $this->forget($email, $this->customerId);
        $this->customerId = null;
    }

    /** A customer's email is what erasedPerson is given, next: the id is kept for what the extensions are told. */
    public function erasedCustomer(int $customerId): void
    {
        $this->customerId = $customerId;
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->forget($email, null);
    }

    private function forget(string $email, ?int $customerId): void
    {
        $key = mb_strtolower(trim($email));
        if ($key === '' || isset($this->forgotten[$key])) {
            return;
        }
        $this->forgotten[$key] = true;
        $this->runs->forgetMentioning($email);
        $this->recordings->forgetMentioning($email);
        $this->jobs->forgetMentioning(ExtensionJobHandler::TYPE, $email);
        $this->objects->forgetHoldingEmail($email);
        foreach ($this->packages->all() as $package) {
            $this->cache->forgetMentioning($package->slug(), $email);
        }
        // Last, so the job that tells them is not one of the jobs just forgotten: what only an extension knows of
        // the person, and what it sent to a service outside, is its to forget (`on person_erased`).
        $this->notices->tell($email, $customerId);
    }
}
