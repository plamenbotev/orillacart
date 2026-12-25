<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\FailureMailSetting;

/** The owner's choice whether the shop writes to them when an extension fails, on the Extensions screen. */
final readonly class FailureMailRoutes
{
    private const array CHOICE = [
        'type' => 'object',
        'properties' => ['send' => ['description' => 'Whether to write to the site\'s address, at most once a day for each extension.', 'type' => 'boolean']],
        'required' => ['send'],
        'additionalProperties' => false,
    ];

    public function __construct(private FailureMailSetting $setting, private Answers $answers) {}

    /** Whether the shop writes to the owner when an extension fails. */
    #[Route('GET', '/extensions/failure-mail', Access::ViewExtensions)]
    public function show(): Answer
    {
        return $this->answers->ok(fn(): mixed => ['send' => $this->setting->wanted()]);
    }

    /** Chooses whether the shop writes to the owner when an extension fails. */
    #[Route('PUT', '/extensions/failure-mail', Access::Extensions)]
    public function save(Request $request): Answer
    {
        $send = $this->answers->input($request, self::CHOICE)->flag('send');

        return $this->answers->ok(function () use ($send): mixed {
            $this->setting->want($send);

            return ['send' => $send];
        });
    }
}
