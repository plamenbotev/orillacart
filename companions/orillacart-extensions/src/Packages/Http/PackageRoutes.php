<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Told;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Assistant\ToolRefused;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageExport;
use OrillaCartExtensions\Packages\Application\Dto\SavePackageSettings;
use OrillaCartExtensions\Packages\Application\PackageArchives;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTranslations;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;

/**
 * The extensions themselves: listed, installed, replaced, switched on and off, set up, taken out and removed. An
 * import or a zip replaces an installed extension only through that extension's own address (PLAN 965).
 *
 * @phpstan-import-type Schema from Input
 */
final readonly class PackageRoutes
{
    private const string ID = Input::ID;

    /** An exported extension, as export gives it. */
    private const array EXPORTED = [
        'id' => ['description' => 'Not empty.', 'type' => 'string', 'minLength' => 1],
        'name' => ['description' => 'Not empty.', 'type' => 'string', 'minLength' => 1],
        'version' => ['type' => 'string', 'default' => ''],
        'files' => ['description' => 'By path.', 'type' => ['object', 'array'], 'additionalProperties' => ['type' => 'string']],
        'format' => ['type' => 'string', 'default' => 'orillacart-extension/1'],
        'translations' => ['description' => 'By word key, then locale: the word\'s forms as a list.', 'type' => ['object', 'array']],
    ];
    private const array IMPORT = ['type' => 'object', 'properties' => self::EXPORTED, 'required' => ['id', 'name'], 'additionalProperties' => false];
    private const array REPLACE = ['type' => 'object', 'properties' => ['extension' => Input::ID_RULE] + self::EXPORTED, 'required' => ['extension', 'id', 'name'], 'additionalProperties' => false];
    private const array INSTALL = [
        'type' => 'object',
        'properties' => [
            'id' => ['description' => 'Up to 40 lowercase letters, digits and underscores, starting with a letter.', 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_]{0,39}$'],
            'name' => ['description' => 'Not empty. At most 100 characters.', 'type' => 'string', 'minLength' => 1, 'maxLength' => InstallPackage::LONGEST_NAME],
            'files' => ['description' => 'By path.', 'type' => ['object', 'array'], 'additionalProperties' => ['type' => 'string']],
        ],
        'required' => ['id', 'name'],
        'additionalProperties' => false,
    ];
    private const array ENABLE = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'files_digest' => ['description' => 'The extension\'s files as they were shown: `files_digest` of GET /addons/extensions/{id}. Where a file changed since, the call is refused with 409 orillacart_extension_files_changed.', 'type' => 'string', 'pattern' => '^[0-9a-f]{64}$'],
            'grant' => ['description' => 'The permissions, as the extension needs them: "orders", "http", "embed:video.example.com".', 'type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['id', 'files_digest'],
        'additionalProperties' => false,
    ];
    private const array SETTINGS = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'settings' => ['description' => 'By key. One left out keeps its value; a secret sent empty keeps its value, false clears it.', 'type' => ['object', 'array'], 'additionalProperties' => ['type' => ['string', 'boolean']]],
        ],
        'required' => ['id'],
        'additionalProperties' => false,
    ];

    public function __construct(
        private PackageService $packages,
        private CallerRights $rights,
        private Answers $answers,
    ) {}

    #[Route('GET', '/extensions', Access::ViewExtensions, keys: true)]
    #[Tool('extensions_list', 'List packages', 'The extensions written in the script language, with where each stands; the files come with one extension.')]
    public function list(): Answer
    {
        return $this->answers->ok(fn(): mixed => ['extensions' => $this->packages->all()]);
    }

    #[Route('GET', '/extensions/{id}', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_show', 'Show package', 'One extension with its files, its settings as shown, what it needs, and the static check\'s findings.')]
    public function show(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->package($request->params['id']));
    }

    #[Route('POST', '/extensions', Access::Extensions, keys: true)]
    #[Tool('extensions_install', 'Install package', 'Installs a new extension as a draft: its id, name and files, or no files to write them one by one. It runs nothing until enabled.', self::INSTALL, unasked: 'a new extension as a draft; nothing runs until enabled, which asks')]
    public function install(Request $request): Answer
    {
        $input = $this->answers->input($request, self::INSTALL, ['id' => 'An id is up to 40 lowercase letters, digits and underscores, starting with a letter.']);

        return $this->answers->ok(fn(): mixed => $this->packages->install(new InstallPackage($input->text('id'), $input->text('name'), $input->texts('files'))), 201);
    }

    #[Route('POST', '/extensions/import', Access::Extensions, keys: true)]
    #[Tool('extensions_import', 'Import package', 'Puts an exported extension in place as a draft, when no extension has its id: the file as export gives it. An installed one with that id is replaced only by extensions_replace (POST /addons/extensions/{id}/import).', self::IMPORT, unasked: 'a new extension\'s files put in place as a draft; nothing runs until enabled, which asks, and an installed one is replaced only by extensions_replace, which asks')]
    public function import(Request $request): Answer
    {
        $export = $this->exported($request, self::IMPORT);

        return $this->answers->ok(fn(): mixed => $this->packages->import($export), 201);
    }

    #[Route('POST', '/extensions/{extension}/import', Access::Extensions, patterns: ['extension' => self::ID], keys: true)]
    #[Tool('extensions_replace', 'Replace extension', 'Replaces the files of the installed extension named by `extension` by an exported extension\'s. It keeps running its old files until enabled again. Its secrets, and what it cached, are forgotten unless keep_secrets=1 in the address says the files are its own new version.', self::REPLACE, describe: 'sayReplace', risk: AssistantTool::CHANGES)]
    public function replace(Request $request): Answer
    {
        $export = $this->exported($request, self::REPLACE);
        if ($export->id !== $request->params['extension']) {
            $this->answers->refuse('id', 'The file is the extension "%s": it replaces only the extension it names.', [$export->id]);
        }

        return $this->answers->ok(fn(): mixed => $this->packages->import($export, true, self::keepsSecrets($request)));
    }

    #[Route('POST', '/extensions/upload', Access::Extensions, keys: true)]
    #[Tool('extensions_upload', 'Upload package archive', 'Installs an extension from a zip of its files, sent as the form\'s field "file": the .ocs scripts, templates/….html and .md files, at the zip\'s root or in one folder, with an optional extension.json (the id, name, version and translations an export writes). It is a draft. An installed one with the zip\'s id is replaced only through POST /addons/extensions/{id}/upload. Answers the extension and the zip\'s files that are not an extension\'s, which were left out.', file: true, unasked: 'a new extension installed from a zip as a draft; nothing runs until enabled, which asks, and an installed one is replaced only through its own upload route, which asks')]
    public function upload(Request $request): Answer
    {
        $zip = $this->zip($request);

        return $this->answers->ok(fn(): mixed => $this->packages->installArchive($zip), 201);
    }

    #[Route('POST', '/extensions/{id}/upload', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_replace_from_zip', 'Replace extension from zip', 'Replaces the files of the installed extension with this id by those of a zip, sent as the form\'s field "file", as upload takes it. It keeps running its old files until enabled again. Its secrets, and what it cached, are forgotten unless keep_secrets=1 in the address says the files are its own new version. Answers the extension and the zip\'s files that are not an extension\'s, which were left out.', file: true, describe: 'sayReplaceFromZip', risk: AssistantTool::CHANGES)]
    public function replaceFromZip(Request $request): Answer
    {
        $zip = $this->zip($request);

        return $this->answers->ok(fn(): mixed => $this->packages->installArchive($zip, true, self::keepsSecrets($request), $request->params['id']));
    }

    #[Route('DELETE', '/extensions/{id}', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_uninstall', 'Uninstall package', 'Removes an extension with its files and settings. Export it first to keep a copy.', describe: 'sayUninstall', risk: AssistantTool::DELETING)]
    public function uninstall(Request $request): null
    {
        $this->answers->ok(fn() => $this->packages->uninstall($request->params['id']));

        return null;
    }

    /**
     * What uninstalling would remove, for the owner who is asked.
     *
     * @param array<string, mixed> $arguments
     */
    public function sayUninstall(array $arguments): ?string
    {
        $id = \is_string($arguments['id'] ?? null) ? $arguments['id'] : '';
        try {
            return \sprintf('Deletes the extension "%s" (%s) for good, with its files, its settings and what it keeps.', $this->packages->package($id)->name, $id);
        } catch (PackageNotFound) {
            return null;
        }
    }

    #[Route('POST', '/extensions/{id}/enable', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_enable', 'Enable package', 'Switches an extension on with the permissions granted, which must be the ones it declares it needs, no fewer and no more, and the `files_digest` extensions_get answers, which names the files the yes is for; it must compile. From then on its providers, routes and handlers run in the shop with those permissions, from the files as they are now until it is enabled again. One with templates or browser files (assets/) is enabled only by a user who may publish raw HTML (`unfiltered_html`: an administrator, a super admin on a network).', self::ENABLE, describe: 'sayEnable', risk: AssistantTool::CODE)]
    public function enable(Request $request): Answer
    {
        $input = $this->answers->input($request, self::ENABLE);
        $grant = array_values(array_filter($input->list('grant'), \is_string(...)));
        foreach ($grant as $at => $permission) {
            if (preg_match('/^(?:[a-z_]+(?::[a-z_]+)?\z|embed(?:_forms)?:' . ExtensionDeclarations::HOST . ')/', $permission) !== 1) {
                $this->answers->refuse("grant[{$at}]", 'This value is not valid.');
            }
        }

        return $this->answers->ok(fn(): mixed => $this->packages->enable($request->params['id'], new EnablePackage($input->text('files_digest'), $grant), $this->rights->holds('unfiltered_html')));
    }

    /**
     * What an assistant's enable would switch on: the owner's yes then covers the extension's files as they were when
     * asked, not only its id and permissions. A file changed between the yes and the call, and the call is refused as
     * changed since (PLAN 1003).
     *
     * @param array<string, mixed> $arguments
     */
    public function sayEnable(array $arguments): ?string
    {
        $grant = \is_array($arguments['grant'] ?? null) ? array_values(array_filter($arguments['grant'], \is_string(...))) : [];

        try {
            return \is_string($arguments['id'] ?? null) ? $this->packages->enableSummary($arguments['id'], new EnablePackage(\is_string($arguments['files_digest'] ?? null) ? $arguments['files_digest'] : '', $grant), $this->rights->holds('unfiltered_html')) : null;
        } catch (PackageRuleViolation $e) {
            throw new ToolRefused($e->getMessage());
        }
    }

    #[Route('POST', '/extensions/{id}/disable', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_disable', 'Disable package', 'Switches an extension off: its files, settings and data stay; nothing of it runs until enabled again.', describe: 'sayDisable', risk: AssistantTool::CHANGES)]
    public function disable(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->disable($request->params['id']));
    }

    /**
     * What an assistant's disable would stop, for the owner who is asked.
     *
     * @param array<string, mixed> $arguments
     */
    public function sayDisable(array $arguments): ?string
    {
        return \is_string($arguments['id'] ?? null) ? $this->packages->disableSummary($arguments['id']) : null;
    }

    #[Route('PUT', '/extensions/{id}/settings', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_save_settings', 'Save package settings', 'Saves the values of the settings an extension declares: those sent change, those left out stay; a secret sent empty keeps its value, false clears it.', self::SETTINGS, describe: 'saySettings', risk: AssistantTool::CHANGES)]
    public function saveSettings(Request $request): Answer
    {
        $settings = $this->answers->input($request, self::SETTINGS)->switches('settings');

        return $this->answers->ok(fn(): mixed => $this->packages->saveSettings($request->params['id'], new SavePackageSettings($settings)));
    }

    #[Route('GET', '/extensions/{id}/export', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_export', 'Export package', 'An extension as a file to keep or move: its id, name, version and files. Settings and permissions stay with the shop.')]
    public function export(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->export($request->params['id']));
    }

    #[Route('GET', '/extensions/{id}/archive', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_export_archive', 'Export package archive', 'An extension as a zip to keep, edit or install on another shop: its files, and an extension.json with its id, name, version and translations. The zip is base64, with its file name. Settings and permissions stay with the shop.')]
    public function archive(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->packages->archive($request->params['id']));
    }

    #[Route('GET', '/extensions/{id}/data', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_export_data', 'Export package data', 'The records an extension keeps (its objects), as JSON to keep before uninstalling it.')]
    public function data(Request $request): Answer
    {
        $id = $request->params['id'];

        return $this->answers->ok(fn(): array => ['extension' => $id, 'objects' => $this->packages->records($id)]);
    }

    /**
     * The files an assistant's replace would change, for the owner who is asked.
     *
     * @param array<string, mixed> $arguments
     */
    public function sayReplace(array $arguments): ?string
    {
        $text = static fn(string $name): string => \is_string($arguments[$name] ?? null) ? $arguments[$name] : '';
        $files = [];
        foreach (\is_array($arguments['files'] ?? null) ? $arguments['files'] : [] as $path => $content) {
            $files[(string) $path] = \is_string($content) ? $content : '';
        }

        try {
            return $this->packages->replaceSummary($text('extension'), new PackageExport($text('id'), $text('name'), $text('version'), $files, translations: PackageTranslations::given($arguments['translations'] ?? [])));
        } catch (PackageRuleViolation $e) {
            throw new ToolRefused($e->getMessage());
        }
    }

    /**
     * As sayReplace(), of the zip sent with the call.
     *
     * @param array<string, mixed> $arguments
     */
    public function sayReplaceFromZip(array $arguments): ?string
    {
        if (!\is_string($arguments['file_base64'] ?? null) || !\is_string($arguments['id'] ?? null) || $this->packages->nameOf($arguments['id']) === null) {
            return null;
        }
        $zip = Told::file($arguments['file_base64']) ?? throw new ToolRefused('file_base64 is not base64, or is empty.');
        $path = tempnam(sys_get_temp_dir(), 'orillacart-zip');
        if ($path === false) {
            throw new ToolRefused('The shop could not write the zip down to read it.');
        }
        try {
            file_put_contents($path, $zip);

            return $this->packages->archiveSummary($arguments['id'], $path);
        } catch (PackageRuleViolation $e) {
            throw new ToolRefused($e->getMessage());
        } finally {
            unlink($path);
        }
    }

    /**
     * What an assistant's saved settings would change, for the owner who is asked.
     *
     * @param array<string, mixed> $arguments
     */
    public function saySettings(array $arguments): ?string
    {
        try {
            return \is_string($arguments['id'] ?? null) ? $this->packages->settingsSummary($arguments['id'], \is_array($arguments['settings'] ?? null) ? $arguments['settings'] : []) : null;
        } catch (PackageRuleViolation $e) {
            throw new ToolRefused($e->getMessage());
        }
    }

    /** @param Schema $schema */
    private function exported(Request $request, array $schema): PackageExport
    {
        $input = $this->answers->input($request, $schema);

        return new PackageExport($input->text('id'), $input->text('name'), $input->text('version'), $input->texts('files'), $input->text('format'), PackageTranslations::given($input->map('translations')));
    }

    /** Where the zip that was sent lies. */
    private function zip(Request $request): string
    {
        $file = $request->files['file'] ?? null;
        if ($file === null) {
            $this->answers->refuse('file', 'Choose a zip of the extension; it may be larger than the server accepts.');
        }
        if ($file->size > PackageArchives::MAX_SIZE) {
            $this->answers->refuse('file', 'A zip is at most %d MB.', [intdiv(PackageArchives::MAX_SIZE, 1024 * 1024)]);
        }

        return $file->path;
    }

    /** Whether the replacing request says the files are the extension's own new version: `keep_secrets=1`, nothing else. */
    private static function keepsSecrets(Request $request): bool
    {
        return \in_array($request->query['keep_secrets'] ?? null, ['1', 'true'], true);
    }
}
