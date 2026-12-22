<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTranslations;

/** What an extension is made of: its files with their check and their versions, and its words' translations. */
final readonly class PackageFileRoutes
{
    private const string ID = Input::ID;

    private const array WRITE = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'path' => ['type' => 'string', 'pattern' => '^(?:.+)$'],
            'content' => ['type' => 'string', 'default' => ''],
            'new' => ['description' => 'True to make a new file: a path the extension has already is refused, its file kept.', 'type' => 'boolean', 'default' => false],
        ],
        'required' => ['id', 'path'],
        'additionalProperties' => false,
    ];
    private const array TRANSLATIONS = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'translations' => ['description' => 'By word key, then locale (de_DE): the word\'s forms as a list, as many as the language has for a plural, or a string for a word without one. A language left out keeps its translation, an empty form removes it.', 'type' => ['object', 'array']],
        ],
        'required' => ['id'],
        'additionalProperties' => false,
    ];

    public function __construct(
        private PackageService $packages,
        private PackageTranslations $translations,
        private Answers $answers,
    ) {}

    #[Route('POST', '/extensions/{id}/check', Access::Extensions, patterns: ['id' => self::ID], keys: true, changes: false)]
    #[Tool('extensions_check', 'Check package', 'Runs the static check over an extension\'s files: syntax, unknown names and functions, arities, permissions it uses but did not declare. Changes nothing.')]
    public function check(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->check($request->params['id']));
    }

    #[Route('PUT', '/extensions/{id}/files/{path}', Access::Extensions, patterns: ['id' => self::ID, 'path' => '.+'], keys: true)]
    #[Tool('extensions_write_file', 'Write package file', 'Writes one file of an extension (a script ending in .ocs, or a template under templates/), making it when it is not there. Sent with `new: true` it only makes one: a path the extension has already is refused with 409 orillacart_extension_file_exists, and that file is kept. An enabled extension keeps running its old files until it is enabled again; the answer\'s findings are the static check of the new ones. What is written reaches no one until a manager enables it, which asks, so the assistant does not ask for each file (an import replaces them all unasked too); every write is kept as a version.', self::WRITE, unasked: 'one file of an extension, kept as a version; nothing runs until enabled, which asks')]
    public function write(Request $request): Answer
    {
        $input = $this->answers->input($request, self::WRITE);

        return $this->answers->ok(fn(): mixed => $this->packages->writeFile($request->params['id'], $request->params['path'], $input->text('content'), $input->flag('new')));
    }

    #[Route('DELETE', '/extensions/{id}/files/{path}', Access::Extensions, patterns: ['id' => self::ID, 'path' => '.+'], keys: true)]
    #[Tool('extensions_delete_file', 'Delete package file', 'Removes one file of an extension; the files before are kept as a version, and an enabled extension runs its old files until enabled again.', unasked: 'one file of an extension removed, kept in its versions to restore; nothing runs until enabled, which asks')]
    public function delete(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->deleteFile($request->params['id'], $request->params['path']));
    }

    #[Route('GET', '/extensions/{id}/versions', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_list_versions', 'List package versions', 'The versions kept of an extension\'s files, newest first: one for every save, delete, import and restore, with a note of what changed and whether it is what the files are now.')]
    public function versions(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => ['versions' => $this->packages->versions($request->params['id'])]);
    }

    #[Route('POST', '/extensions/{id}/versions/{number}/restore', Access::Extensions, patterns: ['id' => self::ID, 'number' => '\d+'], keys: true)]
    #[Tool('extensions_restore_version', 'Restore package version', 'Puts an extension\'s files back as a kept version had them; that becomes the newest version. An enabled extension keeps running what it was enabled with until enabled again.', unasked: 'an extension\'s files put back as a kept version had them; an enabled one runs its old files until enabled again, which asks')]
    public function restore(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->restore($request->params['id'], (int) $request->params['number']));
    }

    #[Route('GET', '/extensions/{id}/translations', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_show_translations', 'Show package translations', 'The words an extension shows people and their translations: each word with its key, its plural and context, where it stands in the extension, and its forms in each of the site\'s other languages; the languages with how many plural forms each has. Words come from the declarations (labels, names, help) and the scripts\' and templates\' __(), _x(), _n() and _nx() calls. On a site in one language there are no languages to translate into.')]
    public function translations(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->translations->show($request->params['id']));
    }

    #[Route('PUT', '/extensions/{id}/translations', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_save_translations', 'Save package translations', 'Saves translations of an extension\'s words, by the word\'s key (from its translations) and the locale: a plural\'s forms as a list, as many as the language has, a word without one as a string. The words and languages not sent keep theirs; an empty form removes it. Answers the words and translations as they are now.', self::TRANSLATIONS, unasked: 'translations of an extension\'s words, as the shop\'s own are saved with their objects')]
    public function translate(Request $request): Answer
    {
        $input = $this->answers->input($request, self::TRANSLATIONS);

        return $this->answers->ok(fn(): mixed => $this->translations->save($request->params['id'], PackageTranslations::given($input->map('translations'))));
    }
}
