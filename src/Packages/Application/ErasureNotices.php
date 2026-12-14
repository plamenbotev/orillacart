<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Jobs\Application\Jobs;

/**
 * `on person_erased fn(event)`: after the shop erased a person, each extension that listens is told in a job of
 * its own, with the email and the customer's id: what it keeps of them that the shop cannot find (a phone number
 * in a text), and what it sent to a service outside, is its to forget. The job holds the erased email until the
 * handler ran; one that fails for good is not kept as failed (ExtensionJobHandler).
 */
final readonly class ErasureNotices
{
    public const string EVENT = 'person_erased';
    /** The handler is handed the person's email: the permission it takes (ScriptReference::handlerNeeds). */
    public const string NEEDS = 'customers:read';

    public function __construct(private PackageService $packages, private Jobs $jobs) {}

    public function tell(string $email, ?int $customerId): void
    {
        foreach ($this->packages->loaded() as $loaded) {
            if (!\in_array(self::NEEDS, $loaded->package->granted(), true)) {
                continue;
            }
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                if (($declaration['words'][0] ?? null) !== self::EVENT || $declaration['handler'] === null) {
                    continue;
                }
                $this->jobs->push(ExtensionJobHandler::TYPE, [
                    'extension' => $loaded->package->slug(),
                    ExtensionJobHandler::DECLARED => ExtensionJobHandler::declared($loaded->manifest, $declaration),
                    'arguments' => [['event' => self::EVENT, 'arguments' => [$email, $customerId], 'person' => $email]],
                    'what' => 'on ' . self::EVENT,
                    ExtensionJobHandler::ERASURE => true,
                ]);
            }
        }
    }
}
