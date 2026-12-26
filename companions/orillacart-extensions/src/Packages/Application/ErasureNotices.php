<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `on person_erased`: before the shop erases a person, or their account is deleted, each extension is asked in turn, with
 * the email and the customer's id, and answers what it did: what it keeps of them, here or at a service outside, is its
 * to forget. One whose handler takes nothing keeps nothing: it is asked too, without a word of whom.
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
                $told = ScriptRunner::takes($loaded, $declaration['handler']) > 0;
                if ($told && !\in_array(self::NEEDS, $loaded->package->granted(), true)) {
                    $failed[] = $loaded->name;
                    continue;
                }
                try {
                    // The email shows as dots in the run's own log.
                    $this->runner->run($loaded, $declaration['handler'], $told ? [['event' => KeptOfPeople::EVENT, 'arguments' => [$email, $customerId], 'person' => $email]] : [], self::answer(...), new RunTerms(secrets: [$email]));
                } catch (HandlerFailed) {
                    $failed[] = $loaded->name;
                }
            }
        }

        return $failed;
    }

    /** Any other answer is a failure: nobody would know what became of the person. */
    private static function answer(mixed $answer): string
    {
        return match ($answer) {
            'erased', 'nothing' => $answer,
            default => throw new ScriptError('on person_erased says what it did: return "erased" once it forgot what it keeps of the person, or "nothing" when it keeps nothing'),
        };
    }
}
