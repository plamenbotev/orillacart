<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `on person_erased`: before the shop erases a person, or their account is deleted, each extension is asked in turn, with
 * the email and the customer's id, and answers whether it is done: what it keeps of them, here or at a service outside, is
 * its to forget. One that says it keeps nothing is not asked.
 */
final readonly class ErasureNotices
{
    /** The handler is handed the person's email: the permission it takes (ScriptReference::handlerNeeds). */
    public const string NEEDS = 'customers:read';

    public function __construct(private PackageService $packages, private ScriptRunner $runner) {}

    /** @return list<string> the names of those that did not forget; the others have, and find nothing when asked again */
    public function tell(string $email, ?int $customerId): array
    {
        $failed = [];
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($loaded->manifest->ofKind('on') as $declaration) {
                if (($declaration['words'][0] ?? null) !== KeptOfPeople::EVENT || $declaration['handler'] === null) {
                    continue;
                }
                if (!\in_array(self::NEEDS, $loaded->package->granted(), true)) {
                    $failed[] = $loaded->name;
                    continue;
                }
                try {
                    // The email shows as dots in the run's own log.
                    $this->runner->run($loaded, $declaration['handler'], [['event' => KeptOfPeople::EVENT, 'arguments' => [$email, $customerId], 'person' => $email]], self::answer(...), new RunTerms(secrets: [$email]));
                } catch (HandlerFailed) {
                    $failed[] = $loaded->name;
                }
            }
        }

        return $failed;
    }

    /** Only true is done. A handler that ends without an answer gives null, and nobody would know what became of the person. */
    private static function answer(mixed $answer): true
    {
        return match ($answer) {
            true => true,
            false => throw new ScriptError('on person_erased answered false: the extension did not forget the person'),
            default => throw new ScriptError('on person_erased did not say whether it is done: return true once the extension keeps nothing of the person any more'),
        };
    }
}
