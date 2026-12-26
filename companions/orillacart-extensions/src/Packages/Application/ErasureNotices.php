<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Background\Jobs;

/**
 * `on person_erased`: when the shop erases a person, or their account is deleted, each extension is told in a job of its
 * own, with the email and the customer's id: what it keeps of them, here or at a service outside, is its to forget. One
 * whose handler takes nothing keeps nothing: it is asked too, without a word of whom. The job holds the erased email
 * until the handler ran; one that fails for good is not kept as failed (ExtensionWork).
 */
final readonly class ErasureNotices
{
    /** The handler is handed the person's email: the permission it takes (ScriptReference::handlerNeeds). */
    public const string NEEDS = 'customers:read';

    public function __construct(private PackageService $packages, private Jobs $jobs) {}

    public function tell(string $email, ?int $customerId): void
    {
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                if (($declaration['words'][0] ?? null) !== KeptOfPeople::EVENT || $declaration['handler'] === null) {
                    continue;
                }
                $told = ScriptRunner::takes($loaded, $declaration['handler']) > 0;
                if ($told && !\in_array(self::NEEDS, $loaded->package->granted(), true)) {
                    continue;
                }
                $this->jobs->push(ExtensionWork::ERASED, ExtensionWork::given($loaded, $declaration, 'on ' . KeptOfPeople::EVENT, $told ? [['event' => KeptOfPeople::EVENT, 'arguments' => [$email, $customerId], 'person' => $email]] : []));
            }
        }
    }
}
