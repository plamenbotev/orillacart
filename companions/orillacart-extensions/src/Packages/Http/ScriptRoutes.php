<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\AddOnEventReference;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Scripting\Application\ScriptGuide;

/** The script language for whoever writes in it: a check of files saved nowhere, the guide and the reference. */
final readonly class ScriptRoutes
{
    private const array CHECK = [
        'type' => 'object',
        'properties' => [
            'files' => ['description' => 'By path: what each holds.', 'type' => ['object', 'array']],
            'id' => ['description' => 'The extension they are of; its own functions and settings are known then.', 'type' => 'string'],
        ],
        'additionalProperties' => false,
    ];

    public function __construct(
        private PackageService $packages,
        private ScriptGuide $guide,
        private AddOnEventReference $reference,
        private Answers $answers,
    ) {}

    #[Route('POST', '/extensions/script-check', Access::Extensions, keys: true, changes: false)]
    #[Tool('extensions_check_script', 'Check script', 'Runs the static check over script files sent in the request, saved nowhere: an editor\'s check as its user types. Answers each finding with its file, line and column.', self::CHECK)]
    public function check(Request $request): Answer
    {
        $files = $request->body['files'] ?? null;
        $id = $request->body['id'] ?? null;
        $scope = \is_string($id) && preg_match('/^' . Input::ID . '\z/', $id) === 1 ? $id : 'draft';

        return $this->answers->ok(fn(): mixed => ['findings' => $this->packages->checkFiles(self::texts($files), $scope)]);
    }

    #[Route('GET', '/extensions/script-guide', Access::ViewExtensions, keys: true)]
    #[Tool('extensions_show_script_guide', 'Show script guide', 'The written guide to extension scripts, as Markdown, for whoever writes an extension; extensions_show_script_reference is the generated list beside it.')]
    public function guide(): Answer
    {
        return $this->answers->ok(fn(): mixed => ['markdown' => $this->guide->markdown()]);
    }

    #[Route('GET', '/extensions/script-reference', Access::ViewExtensions, keys: true)]
    #[Tool('extensions_show_script_reference', 'Show script reference', 'The script language\'s reference for whoever writes an extension: every host function with what it takes and needs, the filters and the tests.')]
    public function reference(): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->reference->reference());
    }

    /**
     * What an editor sends is checked as far as it can be read: anything that is no file is left out.
     *
     * @return array<string, string>
     */
    private static function texts(mixed $files): array
    {
        $texts = [];
        foreach (\is_array($files) ? $files : [] as $path => $content) {
            if (\is_string($path) && \is_string($content)) {
                $texts[$path] = $content;
            }
        }

        return $texts;
    }
}
