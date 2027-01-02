<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Assistant\Told;
use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\SavedSettings;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\SettingRules;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedProvider;
use OrillaCartExtensions\Packages\Application\Dto\ArchiveFile;
use OrillaCartExtensions\Packages\Application\Dto\ArchiveInstalled;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\FailureView;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageArchive;
use OrillaCartExtensions\Packages\Application\Dto\PackageDetails;
use OrillaCartExtensions\Packages\Application\Dto\PackageExport;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\Dto\PackageView;
use OrillaCartExtensions\Packages\Application\Dto\RunFunction;
use OrillaCartExtensions\Packages\Application\Dto\RunningPackages;
use OrillaCartExtensions\Packages\Application\Dto\RunResult;
use OrillaCartExtensions\Packages\Application\Dto\SavePackageSettings;
use OrillaCartExtensions\Packages\Application\Dto\ScriptLines;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageFile;
use OrillaCartExtensions\Packages\Domain\PackageFileExists;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Packages\Domain\PackageVersion;
use OrillaCartExtensions\Packages\Domain\PackageVersions;
use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Dto\Compiled;
use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\Engine;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\KeptForARun;
use OrillaCartExtensions\Scripting\Application\Recorder;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\Ast\Declaration;
use OrillaCartExtensions\Scripting\Domain\Ast\Str;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Catchable;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Extensions written in the script language: installing, writing their files, checking, enabling with granted
 * permissions, disabling, uninstalling, their settings, the console, and what is known of its failures.
 * Each change is saved in one transaction. What follows it outside the database (the files served on the web, the
 * translation plugin told) waits until it is saved, and a script's run is never inside one: it may call other sites.
 */
final readonly class PackageService
{
    private const string NOT_SAID = 'The extension does not say what it keeps of people, which the shop asks when one is erased. When it keeps nothing of anybody, add on person_erased nothing. When it does, add on person_erased fn(event) { … return true }, which forgets what it keeps of event.person.';

    /** Of one kept as enabled that is not what a manager enabled (PackageState::Unapproved). */
    public const string NOT_APPROVED = 'What the database holds of the extension is not what a manager enabled, so it does not run. That is so after an update from a version that did not check it, after the site was moved or copied or its security keys (salts) changed, and when somebody changed the database past the shop. Look through its files and what it asks for, then enable it again.';

    public function __construct(
        private PackageRepository $packages,
        private Scripts $scripts,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Transactions $transactions,
        private ?ExtensionStore $store = null,
        private ?PackageVersions $versions = null,
        private ?RunLog $runs = null,
        private ?PackageTranslations $translations = null,
        private ?ExtensionTranslations $words = null,
        private ?TemplateWords $templateWords = null,
        private ?PackageArchives $archives = null,
        private ?ExtensionAssets $assets = null,
        private ?Recordings $recordings = null,
        private ?Failures $failures = null,
        private ?ExtensionCache $cache = null,
        private ?Jobs $jobs = null,
        private ?ListedExtensions $listedExtensions = null,
        private ?SettingRules $settingRules = null,
        private ?SavedSettings $savedSettings = null,
        private ?PermissionWords $permissions = null,
        private ?ClaimedNames $names = null,
        private ?Shop $shop = null,
    ) {}

    /** @return list<PackageView> */
    public function all(): array
    {
        $failures = $this->failuresByExtension();

        return array_map(fn(Package $package): PackageView => PackageView::listed($package, $this->needsOf($package), $failures[$package->slug()] ?? []), $this->packages->all());
    }

    public function package(string $slug): PackageView
    {
        $package = $this->get($slug);

        return $this->view($package, $this->compile($package));
    }

    public function install(InstallPackage $command): PackageView
    {
        $package = $this->transactions->run(fn(): Package => $this->installed($command));
        $this->translations?->changed($package);

        return $this->view($package, $this->compile($package));
    }

    /** The new extension saved with its first version; inside the caller's transaction. */
    private function installed(InstallPackage $command): Package
    {
        if ($this->packages->find($command->id) !== null) {
            throw new PackageRuleViolation('There is an extension "%s" already.', 'orillacart_extension_exists', values: [$command->id]);
        }
        $package = new Package($command->id, $command->name, $this->clock->now());
        foreach ($command->files as $path => $content) {
            self::write($package, $path, $content, $this->clock->now());
        }
        $this->describeFrom($package, $this->compile($package));
        $this->packages->save($package);
        $this->versions?->keep($package, 'Installed', $this->clock->now(), $this->shop?->isByKey() === true);

        return $package;
    }

    /** A file of the extension's; an example is read first, and refused with what is wrong and where. */
    private static function write(Package $package, string $path, string $content, \DateTimeImmutable $at): PackageFile
    {
        try {
            Example::among([$path => $content]);
        } catch (ScriptError $e) {
            throw PackageRuleViolation::example($e);
        }

        return $package->write($path, $content, $at);
    }

    /**
     * @param bool $new true to make a new file: a path the extension has already is refused, its file kept
     *
     * @throws PackageFileExists for a new file at a path the extension has
     */
    public function writeFile(string $slug, string $path, string $content, bool $new = false): PackageView
    {
        [$package, $compiled, $saved, $changed] = $this->transactions->run(function () use ($slug, $path, $content, $new): array {
            $package = $this->get($slug);
            if ($new && $package->file($path) !== null) {
                throw new PackageFileExists($path);
            }
            $before = $package->file($path)?->content();
            $saved = self::write($package, $path, $content, $this->clock->now());
            $compiled = $this->compile($package);
            $this->describeFrom($package, $compiled);
            $this->packages->save($package);
            if ($before !== $content) {
                $this->versions?->keep($package, ($before === null ? 'Added ' : 'Saved ') . $path, $this->clock->now(), $this->shop?->isByKey() === true);
            }

            return [$package, $compiled, $saved, $before !== $content];
        });
        if ($changed) {
            $this->translations?->changed($package);
        }

        // The file saved, not the whole extension again: the screen has the others.
        return $this->view($package, $compiled, [$saved->path()]);
    }

    public function deleteFile(string $slug, string $path): PackageView
    {
        [$package, $compiled] = $this->transactions->run(function () use ($slug, $path): array {
            $package = $this->get($slug);
            $package->removeFile($path, $this->clock->now());
            // As a saved file does: what the files left declare (name, version) is the extension's from now.
            $compiled = $this->compile($package);
            $this->describeFrom($package, $compiled);
            $this->packages->save($package);
            $this->versions?->keep($package, 'Deleted ' . $path, $this->clock->now(), $this->shop?->isByKey() === true);

            return [$package, $compiled];
        });
        $this->translations?->changed($package);

        return $this->view($package, $compiled, []);
    }

    /** The static check as it stands: the view with its findings. */
    public function check(string $slug): PackageView
    {
        $package = $this->get($slug);

        return $this->view($package, $this->compile($package), []);
    }

    /**
     * Switches the extension on: the check must find no problem in its files, and the manager's grant must be what it declares it needs, no fewer and no more.
     * The compiled program is made now, so the first request that needs it finds it.
     *
     * @param bool $mayPublishHtml whether whoever enables it may publish HTML that runs as script for others
     *                             (WordPress's `unfiltered_html`): an extension with templates or browser files
     *                             does exactly that, so a shop manager without it drafts and tests such an
     *                             extension, and an administrator enables it
     */
    public function enable(string $slug, EnablePackage $command, bool $mayPublishHtml = false): PackageView
    {
        $package = $this->get($slug);
        // Checked and compiled before anybody waits for it.
        $compiled = $this->mustRun($package, $command, $mayPublishHtml);
        $manifest = $this->manifest($package);
        $package = $this->transactions->run(function () use ($manifest, $command, $compiled, $slug): Package {
            // The same files still: another request may have written one since they were read.
            $package = $this->packages->locked($slug) ?? throw new PackageNotFound($slug);
            $package->mustHaveFiles($command->filesDigest);
            $package->enable($manifest->needs(), $command->grant, $this->clock->now());
            // What failed was of the files it ran until now.
            $this->failures?->forgetExtension($slug);
            $this->describe($package, $compiled);
            $this->versions?->enabled($package);
            $waiting = $package->waitingTranslations();
            $package->holdTranslations([]);
            $this->packages->save($package);
            if ($waiting !== []) {
                $this->translations?->import($package, $waiting);
            }
            // An index the version adds covers the records made before it.
            $this->store?->of(ObjectDefinitions::declared($slug, $manifest))->index();

            return $package;
        });
        $this->translations?->changed($package);
        // What is served follows what runs: its files are written once it is saved, and a file the new files no
        // longer have, a script no longer granted, is taken down (PLAN 967, 978); what could not be is said in the
        // answer (PLAN 996).
        $filesNotRight = $this->assets?->publish($slug);
        $this->logger->info('The extension "{extension}" was enabled with the permissions {granted}.', ['extension' => $slug, 'granted' => $package->granted() === [] ? 'none' : implode(', ', $package->granted())]);

        return $this->view($package, $compiled, [], $filesNotRight);
    }

    /**
     * Refuses what enabling would refuse, before anybody is asked or anything changes.
     *
     * @throws PackageRuleViolation
     */
    private function mustRun(Package $package, EnablePackage $command, bool $mayPublishHtml): Compiled
    {
        $package->mustHaveFiles($command->filesDigest);
        $browser = $package->browserFiles();
        if ($browser !== [] && !$mayPublishHtml) {
            throw new PackageRuleViolation('The extension has templates or browser files (%s): they run as script for whoever views the page, so only a user who may publish raw HTML (an administrator; a super admin on a network) enables it.', 'orillacart_extension_needs_unfiltered_html', values: [implode(', ', \array_slice($browser, 0, 5))]);
        }
        $compiled = $this->compile($package);
        if (!$compiled->ok()) {
            throw new PackageRuleViolation('The extension does not compile: %s', 'orillacart_extension_does_not_compile', values: [implode('; ', $this->findings($package, $compiled))]);
        }
        if (KeptOfPeople::in($package->source()) === KeptOfPeople::NotSaid) {
            throw new PackageRuleViolation(self::NOT_SAID, 'orillacart_extension_does_not_say_what_it_keeps');
        }
        // Whatever else the check finds, as the screen has it: a file that is missing, a path the shop cannot answer.
        $problems = $this->findings($package, $compiled);
        if ($problems !== []) {
            throw new PackageRuleViolation('The extension has problems to mend before it is enabled: %s', 'orillacart_extension_has_problems', values: [implode('; ', $problems)]);
        }
        $manifest = $this->manifest($package);
        $package->mustBeGranted($manifest->needs(), $command->grant);
        $this->names?->mustBeFree($package->slug(), $manifest, $this->loaded());

        return $compiled;
    }

    public function disable(string $slug): PackageView
    {
        $package = $this->transactions->run(function () use ($slug): Package {
            $package = $this->get($slug);
            $package->disable($this->clock->now());
            $this->packages->save($package);

            return $package;
        });
        $filesNotRight = $this->assets?->publish($slug);

        return $this->view($package, $this->compile($package), [], $filesNotRight);
    }

    /**
     * What the extension keeps: the records of its own objects.
     *
     * @return list<array<string, mixed>>
     */
    public function records(string $slug): array
    {
        $this->get($slug);

        return $this->store?->of(new StorePart($slug, $slug))->all() ?? [];
    }

    /** Removes the extension, its files and its records; its compiled class is left to the cache's next clearing. */
    public function uninstall(string $slug): void
    {
        $this->transactions->run(function () use ($slug): void {
            $package = $this->get($slug);
            $this->store?->of(new StorePart($slug, $slug))->forget();
            $this->runs?->forgetExtension($slug);
            $this->failures?->forgetExtension($slug);
            $this->recordings?->forgetExtension($slug);
            $this->versions?->forget($package);
            $this->translations?->forget($package);
            $this->cache?->forgetExtension($slug);
            // Its jobs still waiting go with it: another extension installed under the id later is not handed them.
            $this->jobs?->forget(ExtensionWork::RUN, 'extension', $slug);
            $this->savedSettings?->forget(ScriptedProvider::holderOf($slug));
            $this->packages->remove($package);
        });
        // Gone from the database first: its files then go, whatever request publishes after.
        $this->assets?->publish($slug);
        $this->logger->info('The extension "{extension}" was uninstalled.', ['extension' => $slug]);
    }

    /**
     * `settings.set(key, value)` of the extension's own script: one setting, null to clear it. The secrets stay:
     * a manager's change to what a secret goes with forgets it, a script's note of its last run does not. Only this
     * setting is checked, against what the running files declare (read from their class, never compiled again),
     * and only it changes: another required setting a manager left empty is the manager's to fill, not a reason
     * to refuse the script's note (PLAN 1089).
     *
     * @throws PackageRuleViolation for a setting the running files do not declare, or a required one cleared
     */
    public function setSetting(string $slug, string $key, string|bool|null $value): void
    {
        $this->transactions->run(function () use ($slug, $key, $value): void {
            $package = $this->get($slug);
            $field = array_find($this->runningSettings($package), static fn(Setting $field): bool => $field->key === $key)
                ?? throw new PackageRuleViolation('"%1$s" is not a setting of %2$s.', 'orillacart_unknown_setting', values: [$key, $package->name()]);
            if ($value === null) {
                $value = \in_array($field->type, [Setting::BOOLEAN, Setting::SECRET], true) ? false : '';
            }
            $values = $this->accepted($package, [$field], [$key => $value], true);
            if ($values->missing([$field]) !== null) {
                throw new PackageRuleViolation('"%s" is required.', 'orillacart_extension_setting_required', values: [$field->label]);
            }
            $package->changeSettings(array_replace($package->settings(), [$key => $values->all()[$key]]), Debugging::declaredSecret([$field]), $this->clock->now());
            $this->packages->save($package);
        });
    }

    /**
     * The shop's rules for settings, on what was sent for the extension's.
     *
     * @param list<Setting>              $fields
     * @param array<string, string|bool> $sent
     */
    private function accepted(Package $package, array $fields, array $sent, bool $keepSecrets): Settings
    {
        try {
            return $this->settingRules()->accept($fields, new Settings($package->settings()), $sent, $package->name(), $keepSecrets);
        } catch (\InvalidArgumentException $e) {
            throw new PackageRuleViolation($e->getMessage(), 'orillacart_invalid_setting', $e);
        }
    }

    private function settingRules(): SettingRules
    {
        return $this->settingRules ?? throw new \LogicException('Settings are checked by the shop\'s rules, which this service was not given.');
    }

    /**
     * The settings the running files declare: from their class, which the run calling settings.set has loaded;
     * compiled only where it is not kept.
     *
     * @return list<Setting>
     */
    private function runningSettings(Package $package): array
    {
        $program = $this->scripts->stored($package->slug(), Scripts::checksum($package->runningSource()));

        return $program !== null ? self::heldSecret($package, PackageManifest::of($program)->settings()) : ($this->settingFields($package)[1] ?? []);
    }

    /**
     * What a save of these settings leaves of all the files declare, as the shop's rules have it: what was not sent
     * stays, and a secret goes when what it goes with changes. Both the save and the question before it are of this.
     *
     * @param array<array-key, mixed> $sent
     *
     * @return array{list<Setting>, array<string, string|bool>} the settings declared, and their values after it
     *
     * @throws PackageRuleViolation for a setting the extension does not declare, a required one left empty, or files
     *                              that do not compile
     */
    private function settingsAfter(Package $package, array $sent): array
    {
        [$fields, $running] = $this->settingFields($package)
            ?? throw new PackageRuleViolation('The extension does not compile, so nobody can tell what its settings are. Correct its files first.', 'orillacart_extension_does_not_compile');
        $given = [];
        foreach ($sent as $key => $value) {
            $given[(string) $key] = \is_bool($value) ? $value : (\is_scalar($value) ? (string) $value : '');
        }
        $values = $this->accepted($package, $fields, $given, false);
        $missing = $values->missing($running);
        if ($missing !== null) {
            throw new PackageRuleViolation('"%s" is required.', 'orillacart_extension_setting_required', values: [$missing->label]);
        }

        return [$fields, $values->all()];
    }

    /**
     * @throws PackageRuleViolation as settingsAfter() does
     */
    public function saveSettings(string $slug, SavePackageSettings $command): PackageView
    {
        $settings = $command->settings;
        $package = $this->transactions->run(function () use ($slug, $settings): Package {
            $package = $this->get($slug);
            [$fields, $values] = $this->settingsAfter($package, $settings);
            // What the files do not declare now stays: an edit under way may leave a setting out and bring it back.
            $package->changeSettings($values + $package->settings(), Debugging::declaredSecret($fields), $this->clock->now());
            $this->packages->save($package);

            return $package;
        });

        return $this->view($package, $this->compile($package), []);
    }

    /**
     * The console: runs one top-level function with the default budget. An enabled extension runs the
     * files a manager approved when enabling it, with what was granted then; a draft or a disabled one runs its
     * files as saved with nothing granted (no permissions, no hosts, no settings) and what it caches or sets kept for
     * the run alone, so an edit reaches nothing until a manager approves it by enabling. What it returns, or how it failed, and what the run used.
     */
    public function run(string $slug, RunFunction $command): RunResult
    {
        $package = $this->get($slug);
        [$source] = $this->consoleRun($slug);
        $compiled = $this->scripts->compile($source, $package->slug());
        if (!$compiled->ok()) {
            throw new PackageRuleViolation('The extension does not compile: %s', 'orillacart_extension_does_not_compile', values: [implode('; ', $this->findings($package, $compiled))]);
        }
        $scripts = self::approved($package) ? $package->runningScripts() : $package->savedScripts();
        $grant = $this->grantOf($package);
        // The recording hides what the running files hold secret, and what the saved ones do on top of it: an edit
        // that renames or retypes a secret leaves the running one's value secret.
        foreach (Debugging::secrets($package, $this->manifest($package)) as $secret) {
            $grant->secrets->learn($secret);
        }
        $recorder = $command->debug ? new Recorder($grant->secrets) : null;
        $script = $this->scripts->load($source, $package->slug(), RunSetup::granted($grant)->calling(self::approved($package) ? null : $this->keptForTheRun($package))->recordedBy($recorder));
        $method = 'fn_' . $command->function;
        if ($script->program()->arity($method) === null) {
            throw new PackageRuleViolation('The extension has no top-level function "%s".', 'orillacart_extension_no_function', values: [$command->function]);
        }
        $what = 'console: ' . $command->function;
        // What it ended with: the outcome, the message, and the answer's value, failure or stop.
        try {
            $result = $script->run($method, ...array_values($command->arguments));
            [$outcome, $message, $answer] = [ExtensionRun::OK, null, new RunResult(true, $grant->hiddenIn(Ops::plain($result)), null, null, [])];
        } catch (Catchable $e) {
            $value = $e->value();
            // What the console shows of the failure hides the extension's secrets as its log does (PLAN 1006).
            $value = ['message' => $grant->hidden($value['message']), 'data' => $grant->hiddenIn($value['data'])] + $value;
            $outcome = \is_string($value['kind'] ?? null) && \in_array($value['kind'], [ExtensionRun::REFUSED, ExtensionRun::UNAVAILABLE], true) ? $value['kind'] : ExtensionRun::ERROR;
            [$message, $answer] = [$grant->hidden($e->getMessage()), new RunResult(false, null, $value, null, [])];
        } catch (LimitReached $e) {
            // A limit the shop holds across runs ends a console run as it ends any other: unavailable for a while.
            $value = $e->value();
            $value['message'] = $grant->hidden($value['message']);
            [$outcome, $message, $answer] = [ExtensionRun::UNAVAILABLE, $value['message'], new RunResult(false, null, $value, null, [])];
        } catch (BudgetExceeded $e) {
            [$outcome, $message, $answer] = [ExtensionRun::STOPPED, $grant->hidden($e->getMessage()), new RunResult(false, null, null, $grant->hidden($e->getMessage()), [])];
        }
        $stack = $outcome !== ExtensionRun::OK ? $script->context()->stack() : [];
        // The run is over: what it did is recorded in a transaction of its own, the run itself in none, since a
        // script may call other sites.
        $recording = $this->transactions->run(function () use ($slug, $what, $outcome, $message, $scripts, $stack, $script, $recorder): ?array {
            $this->runs?->record($slug, $what, $outcome, $message === null || $outcome !== ExtensionRun::ERROR && $outcome !== ExtensionRun::STOPPED ? $message : Debugging::located($message, $scripts, $stack), $this->used($script), $this->clock->now());
            if ($recorder === null) {
                return null;
            }
            if ($message !== null && $outcome !== ExtensionRun::OK) {
                $recorder->failed($message, $stack[0]['line'] ?? 0, \count($stack));
            }
            $recording = Debugging::recording($recorder, $scripts, $what, $outcome, $message, $stack);
            $saved = new ExtensionRecording($slug, ExtensionRecording::CONSOLE, $what, $outcome, $message === null ? null : $recorder->clean($message), $recording, $this->clock->now());
            $this->recordings?->save($saved);

            return [$saved, $recording];
        });
        if ($recording !== null) {
            [$saved, $recording] = $recording;
            $recording = ['id' => $saved->id() === 0 ? null : $saved->id()] + $recording;
        }

        return new RunResult($answer->ok, $answer->result, $answer->failure, $answer->stopped, $this->used($script), Debugging::stack($scripts, $stack), $recording);
    }

    public function export(string $slug): PackageExport
    {
        $package = $this->get($slug);
        $files = [];
        foreach ($package->files() as $file) {
            $files[$file->path()] = $file->content();
        }

        return new PackageExport($package->slug(), $package->name(), $package->version(), $files, translations: $this->translations?->export($package) ?? []);
    }

    /**
     * An exported extension put in place: a new one, or, when $replace says so, the files of the installed one with
     * the same id. Nothing replaces an installed extension unasked: an id is only a name the files give
     * themselves, so a zip from someone else that names the same id would otherwise take over its settings,
     * records and jobs (PLAN 965). Replaced, it keeps running its old files, under its old name, until enabled
     * again, and its secrets are forgotten unless $keepSecrets says these are its own new files: the new code reads
     * them the moment it is enabled.
     *
     * @throws PackageAlreadyInstalled for an installed id that $replace does not name
     */
    public function import(PackageExport $export, bool $replace = false, bool $keepSecrets = false): PackageView
    {
        // A new extension, or the files replaced, with the translations given: all of it saved, or none.
        $package = $this->transactions->run(fn(): Package => $this->imported($export, $replace, $keepSecrets));
        $this->translations?->changed($package);

        return $this->view($package, $this->compile($package));
    }

    /** What import() saves; inside its transaction. */
    private function imported(PackageExport $export, bool $replace, bool $keepSecrets): Package
    {
        $package = $this->packages->find($export->id);
        if ($package !== null && !$replace) {
            throw new PackageAlreadyInstalled($export->id, $package->name());
        }
        if ($package === null) {
            $package = $this->installed(new InstallPackage($export->id, $export->name, $export->files));
            if ($export->translations !== []) {
                $this->translations?->import($package, $export->translations);
            }

            return $package;
        }
        Package::nameFrom($export->name);
        $now = $this->clock->now();
        $before = $this->settingFields($package) ?? [[], []];
        foreach ($package->files() as $file) {
            if (!isset($export->files[$file->path()])) {
                $package->removeFile($file->path(), $now);
            }
        }
        foreach ($export->files as $path => $content) {
            self::write($package, $path, $content, $now);
        }
        $compiled = $this->compile($package);
        if (!$keepSecrets) {
            $this->forgetSecrets($package, [...$before[0], ...$before[1], ...($this->settingFields($package, $compiled) ?? [[], []])[0]], $now);
        }
        $this->describeFrom($package, $compiled);
        // Shoppers read the words of the files that run: those that came with these wait with them.
        $waits = $package->state()->runs();
        $package->holdTranslations($waits ? $export->translations : []);
        $this->packages->save($package);
        $this->versions?->keep($package, 'Imported', $now, $this->shop?->isByKey() === true);
        if (!$waits) {
            $this->translations?->import($package, $export->translations);
        }

        return $package;
    }

    /**
     * Installs an extension from a zip of its files (design 58), as import() does: a new one as a draft, the files
     * of one with the same id replaced only when $replace says so. Its id and name are extension.json's, else the
     * `extension` block's.
     *
     * @throws PackageRuleViolation    for a zip that is refused, or names no extension
     * @throws PackageAlreadyInstalled for an installed extension's id that $replace does not name
     */
    public function installArchive(string $path, bool $replace = false, bool $keepSecrets = false, ?string $expected = null): ArchiveInstalled
    {
        $archive = $this->archives()->read($path);
        $export = self::exportIn($archive);
        $id = $export->id;
        if ($expected !== null && $id !== $expected) {
            throw new PackageRuleViolation('The zip is the extension "%1$s", not "%2$s": it replaces only the extension it names.', 'orillacart_extension_zip_other', values: [$id, $expected]);
        }

        return new ArchiveInstalled($this->import($export, $replace, $keepSecrets), $archive->skipped);
    }

    /**
     * The extension a zip holds, named by its extension.json, else by its `extension` block.
     *
     * @throws PackageRuleViolation for one that names none
     */
    private static function exportIn(PackageArchive $archive): PackageExport
    {
        $manifest = $archive->manifest ?? [];
        [$id, $name, $version] = [self::text($manifest['id'] ?? null), self::text($manifest['name'] ?? null), self::text($manifest['version'] ?? null)];
        if ($id === '') {
            [$id, $declaredName] = self::declared($archive->files);
            $name = $name !== '' ? $name : $declaredName;
        }
        if ($id === '') {
            throw new PackageRuleViolation('The zip names no extension: its scripts need an `extension "id" { name: "…" }` block, or the zip an extension.json with the id.', 'orillacart_extension_zip_unnamed');
        }

        return new PackageExport($id, $name !== '' ? $name : $id, $version, $archive->files, translations: PackageTranslations::given($manifest['translations'] ?? []));
    }

    /** The extension as a zip: its files and an extension.json with its id, name, version and translations. */
    public function archive(string $slug): ArchiveFile
    {
        $export = $this->export($slug);
        $version = preg_replace('/[^A-Za-z0-9._-]+/', '-', $export->version) ?? '';

        return new ArchiveFile($export->id . ($version === '' ? '' : '-' . $version) . '.zip', base64_encode($this->archives()->write($export)));
    }

    private function archives(): PackageArchives
    {
        return $this->archives ?? throw new PackageRuleViolation('Extensions cannot be read from zips here.', 'orillacart_extension_zip_unsupported');
    }

    /**
     * The id and the name the scripts' `extension` block gives; empty when they do not parse or have none.
     *
     * @param array<string, string> $files
     *
     * @return array{string, string}
     */
    private static function declared(array $files): array
    {
        $scripts = array_filter($files, static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY);
        try {
            $program = Parser::parse(implode("\n", $scripts) . "\n");
        } catch (SyntaxError) {
            return ['', ''];
        }
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'extension' && $declaration->name !== null) {
                $name = $declaration->props['name'] ?? null;

                return [$declaration->name, $name instanceof Str ? $name->value : ''];
            }
        }

        return ['', ''];
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? trim($value) : '';
    }

    /**
     * The extensions that run, each with its compiled class.
     *
     * @return list<LoadedPackage>
     */
    public function loaded(): array
    {
        return $this->start()->loaded;
    }

    /** What an extension that runs declares; null for one that does not. */
    public function runningManifest(string $extension): ?PackageManifest
    {
        return array_find($this->loaded(), static fn(LoadedPackage $loaded): bool => $loaded->slug === $extension)?->manifest;
    }

    /**
     * The enabled extensions as they start; one that no longer compiles (a host function went), or was enabled
     * before each had to say what it keeps of people and does not, is counted as failed, and named where the shop must not sell without it.
     */
    public function start(): RunningPackages
    {
        $loaded = [];
        $missed = [];
        foreach ($this->listed() as $entry) {
            $slug = $entry->slug;
            if ($entry->state === PackageState::Unapproved) {
                $this->couldNotStart($slug, self::NOT_APPROVED);
                if (OrderGuards::in($this->packages->find($slug)?->approvedSource() ?? '')) {
                    $missed[] = $slug;
                }
                continue;
            }
            if ($entry->state !== PackageState::Enabled) {
                continue;
            }
            $find = fn(): Package => $this->get($slug);
            // The program the list names, from the store; where the store has none (a new server, a cache emptied),
            // compiled from the row as ever.
            $program = $this->scripts->stored($slug, $entry->checksum);
            if ($program === null) {
                $package = $this->packages->find($slug);
                if ($package === null) {
                    continue;
                }
                if (!$package->state()->runs()) {
                    // Not what the list said of it: switched off since, or changed past the shop.
                    if ($package->state() === PackageState::Unapproved) {
                        $this->couldNotStart($slug, self::NOT_APPROVED);
                    }
                    if (OrderGuards::in($package->approvedSource() ?? '')) {
                        $missed[] = $slug;
                    }
                    continue;
                }
                try {
                    $program = $this->scripts->load($package->runningSource(), $slug, RunSetup::granted($this->grantOf($package)))->program();
                } catch (\InvalidArgumentException $e) {
                    $this->couldNotStart($slug, $e->getMessage());
                    if (OrderGuards::in($package->runningSource())) {
                        $missed[] = $slug;
                    }
                    continue;
                }
                $find = static fn(): Package => $package;
            }
            $manifest = PackageManifest::of($program);
            if (!$manifest->saysWhatItKeeps()) {
                $this->couldNotStart($slug, self::NOT_SAID);
                if (OrderGuards::in($find()->runningSource())) {
                    $missed[] = $slug;
                }
                continue;
            }
            $loaded[] = new LoadedPackage($slug, $entry->name, $entry->state, $program, $manifest, $find, $this->words);
        }

        return new RunningPackages($loaded, $missed);
    }

    /**
     * The installed extensions as the list has them (PLAN 1027), so that a start reads no row; from the rows where
     * nothing keeps a list.
     *
     * @return list<ListedExtension>
     */
    private function listed(): array
    {
        if ($this->listedExtensions !== null) {
            return $this->listedExtensions->listed();
        }
        $entries = array_map(static fn(Package $package): ListedExtension => new ListedExtension($package->slug(), $package->name(), $package->state(), Scripts::checksum($package->runningSource())), $this->packages->all());
        usort($entries, static fn(ListedExtension $a, ListedExtension $b): int => $a->slug <=> $b->slug);

        return $entries;
    }

    /**
     * A function of the extension failed in the shop: logged and kept for the owner to see, once a minute at most, as a
     * visitor who found what breaks it may send that over and over. It switches nothing off. Kept once the transaction
     * the run happened in ends, whatever its outcome (PLAN 1144): an order the failure made the shop refuse rolls back,
     * and what failed would go with it. Not in the extension's own test run, whose failures are the test's report
     * (ExtensionTestRun).
     *
     * @param string $what the function, in the script's words: "on order_paid"
     */
    public function failed(string $slug, string $what, string $problem): void
    {
        $this->countFailure($slug, $what, $problem, false);
    }

    /** The extension, or a part of it, could not start: no run says why, so its log is given one that does. */
    public function couldNotStart(string $slug, string $problem): void
    {
        $this->countFailure($slug, FailedFunction::START, $problem, true);
    }

    private function countFailure(string $slug, string $what, string $problem, bool $logsRun): void
    {
        if (ExtensionTestRun::underway()) {
            return;
        }
        $this->transactions->afterwards(function () use ($slug, $what, $problem, $logsRun): void {
            $now = $this->clock->now();
            if ($this->failures?->knownSince($slug, $what, $now->modify('-1 minute')) === true) {
                return;
            }
            $this->transactions->run(function () use ($slug, $what, $problem, $logsRun, $now): void {
                $this->failures?->record($slug, $what, $now);
                if ($logsRun) {
                    $this->runs?->record($slug, $what, ExtensionRun::ERROR, $problem, [], $now);
                }
            });
            $this->logger->warning('The extension "{extension}" failed ({what}): {problem}', ['extension' => $slug, 'what' => $what, 'problem' => $problem]);
        });
    }

    /** Whether an extension's schedule is due now; the run is recorded when it is. */
    public function scheduleDue(string $slug, string $key, int $seconds, \DateTimeImmutable $now): bool
    {
        return $this->transactions->run(function () use ($slug, $key, $seconds, $now): bool {
            $package = $this->packages->locked($slug);
            if ($package === null || !$package->scheduleDue($key, $seconds, $now)) {
                return false;
            }
            $this->packages->save($package);

            return true;
        });
    }

    /**
     * What replacing an installed extension's files would change, for the owner who is asked: each file added, changed
     * and removed, with a fingerprint of what it becomes. What the file says of itself stands on lines of its own, after
     * the shop's sentences, but its name. Null for an extension the shop does not have.
     *
     * @throws PackageRuleViolation for a name no extension may have: the replacing would be refused too
     */
    public function replaceSummary(string $slug, PackageExport $export): ?string
    {
        $package = $this->packages->find($slug);
        if ($package === null) {
            return null;
        }
        $was = [];
        foreach ($package->files() as $file) {
            $was[$file->path()] = $file->content();
        }
        $lines = [
            \sprintf('Replaces the files of the extension "%s" (%s) by those of "%s"%s. Its secrets are forgotten and are to be entered again. %s', $package->name(), $slug, Package::nameFrom($export->name), $export->version === '' ? '' : ' ' . Told::line($export->version, 40), $package->state() === PackageState::Enabled ? 'It keeps running its old files until it is enabled again.' : 'It is not running.'),
        ];
        foreach ($export->files as $path => $content) {
            if (($was[$path] ?? null) !== $content) {
                $lines[] = (isset($was[$path]) ? '- changed: ' : '- added: ') . Told::line((string) $path) . ' (' . substr(hash('sha256', $content), 0, 16) . ')';
            }
        }
        foreach (array_keys(array_diff_key($was, $export->files)) as $path) {
            $lines[] = '- removed: ' . $path;
        }
        if (\count($lines) === 1) {
            $lines[] = 'Its files are the same as now.';
        }
        $lines[] = 'The fingerprint of all its files together: ' . Package::digestOf($export->files);
        array_push($lines, ...self::wordLines($export->translations));

        return implode("\n", $lines);
    }

    /**
     * @param array<string, array<string, list<string>|string>> $translations
     *
     * @return list<string>
     */
    private static function wordLines(array $translations): array
    {
        $lines = [];
        foreach ($translations as $key => $byLocale) {
            foreach ($byLocale as $locale => $forms) {
                $lines[] = '- its word ' . Told::line($key, 80) . ' in ' . Told::line($locale, 20) . ': ' . Told::line(implode(' | ', \is_array($forms) ? $forms : [$forms]));
            }
        }

        return $lines;
    }

    /**
     * As replaceSummary(), of a zip as it lies on the disk.
     *
     * @throws PackageRuleViolation for a zip that is refused
     */
    public function archiveSummary(string $slug, string $path): ?string
    {
        return $this->replaceSummary($slug, self::exportIn($this->archives()->read($path)));
    }

    /**
     * What saving settings would change, from what each is to what it becomes; of a secret only that it changes, or
     * is forgotten since what it goes with does.
     *
     * @param array<array-key, mixed> $settings
     *
     * @throws PackageRuleViolation when saving them would be refused whatever the owner said
     */
    public function settingsSummary(string $slug, array $settings): ?string
    {
        $package = $this->packages->find($slug);
        if ($package === null) {
            return null;
        }
        [$fields, $after] = $this->settingsAfter($package, $settings);
        $before = $package->settings();
        $changed = [];
        $lines = [];
        $said = static fn(mixed $value): string => match (true) {
            \is_bool($value) => $value ? 'yes' : 'no',
            \is_scalar($value) && Told::line((string) $value) !== '' => Told::line((string) $value),
            default => 'none',
        };
        foreach ($fields as $setting) {
            $key = $setting->key;
            $asked = \array_key_exists($key, $settings);
            [$was, $is] = [$before[$key] ?? ($setting->type === Setting::BOOLEAN ? false : ''), $after[$key] ?? ''];
            if (!$asked && $was === $is) {
                continue;
            }
            $changed[] = $key;
            $lines[] = \sprintf('- %s (%s): ', Told::line($setting->label, 100), $key) . match (true) {
                $setting->type !== Setting::SECRET => $said($was) . ' → ' . $said($is),
                $is === $was => 'as it is',
                $is !== '' => 'a new value, not shown',
                $asked && $settings[$key] === false => 'cleared',
                default => 'forgotten, since a setting it goes with changes: it is to be typed again',
            };
        }

        // Which of them first: a long value cannot push another out of sight unnamed.
        return implode("\n", [\sprintf('Changes the settings of the extension "%s" (%s): %s.', $package->name(), $slug, $changed === [] ? 'none of them' : implode(', ', $changed)), ...$lines]);
    }

    /**
     * What enabling would switch on, in words, for the owner asked to say yes to an assistant's enable: the
     * permissions, the sites it may call, and each file with a fingerprint of its content. The yes is for this text:
     * a file changed, added or removed before the call runs, and the shop refuses it as changed since (PLAN 1003).
     * Null for an extension the shop does not have.
     *
     * @param bool $mayPublishHtml as enable() takes it
     *
     * @throws PackageRuleViolation when enabling would be refused whatever the owner said
     */
    public function enableSummary(string $slug, EnablePackage $command, bool $mayPublishHtml): ?string
    {
        $package = $this->packages->find($slug);
        if ($package === null) {
            return null;
        }
        $this->mustRun($package, $command, $mayPublishHtml);
        $grant = $command->grant;
        $manifest = $this->manifest($package);
        $hosts = $manifest->hosts();
        $headers = $manifest->headers();
        $said = $this->permissions?->of($grant, $hosts) ?? [];
        $lines = [
            \sprintf('Switches on the extension "%s" (%s): code of its own runs in the shop from then on, until it is switched off.', $package->name(), $slug),
            $grant === [] ? 'It asks for no permissions: it can read nothing of the shop, change no price and take no payment.' : 'You grant it these permissions:',
            ...array_map(static fn(string $permission): string => '- ' . $permission . (isset($said[$permission]) ? ': ' . $said[$permission] : ''), $grant),
            $hosts === [] ? 'It sends requests to no other site.' : 'It may send requests to: ' . implode(', ', $hosts) . '.',
            ...($hosts !== [] && array_intersect(['orders:read', 'customers:read', 'newsletter:read'], $grant) !== [] ? ['So it can send what it sees of your customers there.'] : []),
            ...($headers === [] ? [] : ['To check who sent a request, it also reads these headers: ' . implode(', ', $headers) . '.']),
            'It runs these files as they are now, which you can read in Shop → Settings → Extensions. If any of them changes before the call runs, the call does not run:',
        ];
        foreach ($package->files() as $file) {
            $lines[] = '- ' . $file->path() . ' (' . substr(hash('sha256', $file->content()), 0, 16) . ')';
        }
        $lines[] = 'The fingerprint of all of them together: ' . $command->filesDigest;
        if ($package->waitingTranslations() !== []) {
            array_push($lines, 'The translations that came with them take the place of the ones it has:', ...self::wordLines($package->waitingTranslations()));
        }

        return implode("\n", $lines);
    }

    /** What switching an extension off would take from the shop, for the owner who is asked. Null for one the shop does not have. */
    public function disableSummary(string $slug): ?string
    {
        $package = $this->packages->find($slug);
        if ($package === null) {
            return null;
        }
        $lines = [\sprintf('Switches off the extension "%s" (%s). Its files, settings and data stay, but nothing of it runs until it is enabled again.', $package->name(), $slug)];
        if ($package->state() === PackageState::Enabled) {
            $lines[] = 'What it does now stops at once.';
            if (KeptOfPeople::in($package->runningSource()) !== KeptOfPeople::Nothing) {
                $lines[] = 'It keeps something of your customers, which only it can erase: until it is on again or uninstalled, the shop erases nobody and lets no account be deleted.';
            }
            if (\in_array('payments:take', $package->granted(), true)) {
                $lines[] = 'Its ways to pay go from the checkout.';
            }
            if (\in_array('prices:change', $package->granted(), true)) {
                $lines[] = 'The prices, discounts and fees it sets go, so customers pay something else.';
            }
        }

        return implode("\n", $lines);
    }

    /** The extension's name; null for one the shop does not have. */
    public function nameOf(string $slug): ?string
    {
        return $this->packages->find($slug)?->name();
    }

    /** @return array<string, list<FailureView>> what of each extension failed lately, by its id */
    private function failuresByExtension(): array
    {
        $by = [];
        foreach ($this->failures?->since($this->clock->now()->modify('-' . Failures::KEPT_DAYS . ' days')) ?? [] as $failed) {
            $by[$failed->extension][] = FailureView::of($failed);
        }

        return $by;
    }

    /**
     * What a run of the extension is allowed: its granted permissions, the hosts the files it was enabled with
     * declared (a host added since waits for enabling again), its settings. One that is not enabled (a draft, a
     * disabled one) is allowed nothing: what its saved files declare was never approved.
     */
    public function grantOf(Package $package): Grant
    {
        if (!self::approved($package)) {
            return new Grant($package->slug());
        }
        $running = $package->runningSource();
        $manifest = $this->scripts->compile($running, $package->slug())->ok() ? PackageManifest::of($this->scripts->load($running, $package->slug())->program()) : null;

        return new Grant($package->slug(), $package->granted(), $manifest?->hosts() ?? [], $package->settings(), Debugging::secrets($package, $manifest), Debugging::secretKeys($package, $manifest));
    }

    private function get(string $slug): Package
    {
        return $this->packages->find($slug) ?? throw new PackageNotFound($slug);
    }

    /**
     * What a console run of the extension runs, and with what: the files a manager approved and what was granted
     * then for an enabled one; its files as saved with nothing granted for a draft or a disabled one.
     * The console and the shell (design 80) both run this way.
     *
     * @return array{string, Grant}
     */
    public function consoleRun(string $slug): array
    {
        $package = $this->get($slug);

        return [self::approved($package) ? $package->runningSource() : $package->source(), $this->grantOf($package)];
    }

    /** The host for files nobody approved: what the extension cached and its settings are not theirs to read or change. */
    private function keptForTheRun(Package $package): HostCatalog
    {
        [$settings] = $this->settingFields($package) ?? [[]];

        return $this->scripts->catalog()->with(KeptForARun::functions(array_column($settings, 'key')));
    }

    /** Whether a manager approved the files it runs. */
    private static function approved(Package $package): bool
    {
        return $package->state()->runs();
    }

    private function compile(Package $package): Compiled
    {
        return $this->scripts->compile($package->source(), $package->slug());
    }

    private function manifest(Package $package): PackageManifest
    {
        $script = $this->scripts->load($package->source(), $package->slug());

        return PackageManifest::of($script->program());
    }

    /** As describe(), of files that were saved: while others run, the shop shows the name of those, until these are enabled. */
    private function describeFrom(Package $package, Compiled $compiled): void
    {
        if (!$package->state()->runs()) {
            $this->describe($package, $compiled);
        }
    }

    /** The `extension` block names and versions the package, when it compiles. */
    private function describe(Package $package, Compiled $compiled): void
    {
        if (!$compiled->ok()) {
            return;
        }
        $manifest = $this->manifest($package);
        $package->describe($manifest->name(), $manifest->version(), $this->clock->now());
    }

    /**
     * Keeps of the saved settings only those that every declaration names as plain, not secret, and that were not
     * saved as one: a value no file declares, or one declared a secret by the old files or the new, goes. What the extension cached goes too:
     * a provider's token it kept there was got with those secrets, and the new code would read it with cache.get.
     *
     * @param list<Setting> $fields what the old files and the new declare
     */
    private function forgetSecrets(Package $package, array $fields, \DateTimeImmutable $now): void
    {
        $plain = [];
        $secret = [];
        foreach ($fields as $field) {
            if ($field->type === Setting::SECRET) {
                $secret[$field->key] = true;
            } else {
                $plain[$field->key] = true;
            }
        }
        $kept = array_filter($package->settings(), static fn(string $key): bool => isset($plain[$key]) && !isset($secret[$key]) && !\in_array($key, $package->secretSettings(), true), \ARRAY_FILTER_USE_KEY);
        if ($kept !== $package->settings()) {
            $package->changeSettings($kept, [], $now);
        }
        $this->cache?->forgetExtension($package->slug());
        // And what the shop keeps for the payment methods and couriers it brings.
        $this->savedSettings?->forget(ScriptedProvider::holderOf($package->slug()));
    }

    /** @return list<string> */
    private function needsOf(Package $package): array
    {
        return $this->compile($package)->ok() ? $this->manifest($package)->needs() : [];
    }

    /**
     * The settings a manager sets: those the files it runs declare, as they declare them, since what runs reads
     * them; then those only an edit since declares, to be set before it is enabled again. The required ones are
     * the running files'. For an extension that does not run, both are its files' as they are. Null when nothing
     * compiles.
     *
     * @param Compiled|null $compiled its files as they are, compiled
     *
     * @return array{list<Setting>, list<Setting>}|null every setting, and those of the files it runs
     */
    private function settingFields(Package $package, ?Compiled $compiled = null): ?array
    {
        $live = ($compiled ?? $this->compile($package))->ok() ? $this->manifest($package)->settings() : null;
        $source = $package->runningSource();
        if (!$package->state()->runs() || $source === $package->source() || !$this->scripts->compile($source, $package->slug())->ok()) {
            return $live === null ? null : [self::heldSecret($package, $live), self::heldSecret($package, $live)];
        }
        $running = PackageManifest::of($this->scripts->load($source, $package->slug())->program())->settings();
        $all = $running;
        $keys = array_map(static fn(Setting $setting): string => $setting->key, $running);
        foreach ($live ?? [] as $setting) {
            if (!\in_array($setting->key, $keys, true)) {
                $all[] = $setting;
            }
        }

        return [self::heldSecret($package, $all), self::heldSecret($package, $running)];
    }

    /**
     * The settings as declared, but one whose value was saved as a secret is one still, until it is cleared.
     *
     * @param list<Setting> $settings
     *
     * @return list<Setting>
     */
    private static function heldSecret(Package $package, array $settings): array
    {
        return array_map(static fn(Setting $setting): Setting => $setting->type !== Setting::SECRET && \in_array($setting->key, $package->secretSettings(), true)
            ? new Setting($setting->key, $setting->label, Setting::SECRET, $setting->required, $setting->help)
            : $setting, $settings);
    }

    /**
     * @param bool|list<string> $contents the files' contents: all, those of these paths, or none (the screen keeps
     *                                    what it read; a save sends back the file saved, not the whole extension)
     * @param list<string>|null $filesNotRight after an enable or a disable, its files on the web not made right
     */
    private function view(Package $package, Compiled $compiled, bool|array $contents = true, ?array $filesNotRight = null): PackageView
    {
        $settings = null;
        $needs = [];
        $routes = null;
        $hosts = null;
        $headers = null;
        if ($compiled->ok()) {
            $manifest = $this->manifest($package);
            $needs = $manifest->needs();
            $hosts = $manifest->hosts();
            $headers = $manifest->headers();
            $routes = [];
            foreach ($manifest->ofKind('route') as $declaration) {
                $routes[] = ['method' => strtoupper($declaration['words'][0] ?? 'GET'), 'path' => '/' . trim((string) $declaration['name'], '/'), 'who' => ScriptedRoutes::who($declaration)];
            }
        }
        $fields = $this->settingFields($package, $compiled);
        if ($fields !== null) {
            $safe = $this->settingRules()->shown($fields[0], new Settings($package->settings()));
            $shown = $this->words?->settings($package->slug(), ...$fields[0]) ?? $fields[0];
            $settings = array_map(static fn(Setting $setting): array => [
                'key' => $setting->key,
                'label' => $setting->label,
                'type' => $setting->type,
                'required' => $setting->required,
                'help' => $setting->help,
                'choices' => $setting->choices,
                'value' => $safe->values[$setting->key] ?? null,
                'set' => \in_array($setting->key, $safe->secrets, true),
            ], $shown);
        }

        return PackageView::shown($package, new PackageDetails($needs, $contents, $settings, $this->findings($package, $compiled), $routes, $filesNotRight, $hosts, $headers, $this->permissions?->of($needs, $hosts)), $this->failuresByExtension()[$package->slug()] ?? []);
    }

    /**
     * The versions kept of an extension, newest first.
     *
     * @return list<array{number: int, note: string, created_at: string, checksum: string, files: list<string>, current: bool}>
     */
    public function versions(string $slug): array
    {
        $package = $this->get($slug);

        return array_map(static fn(PackageVersion $version): array => [
            'number' => $version->number(),
            'note' => $version->note(),
            'created_at' => $version->createdAt()->format(\DATE_ATOM),
            'checksum' => $version->checksum(),
            'files' => array_keys($version->files()),
            'current' => $version->checksum() === $package->checksum() && array_keys($version->files()) === array_map(static fn(PackageFile $f): string => $f->path(), $package->files()) && !array_any($package->files(), static fn(PackageFile $f): bool => ($version->files()[$f->path()] ?? null) !== $f->content()),
        ], $this->versions?->of($package) ?? []);
    }

    /** Puts the files back as a version had them, and keeps that as the newest version. */
    public function restore(string $slug, int $number): PackageView
    {
        [$package, $compiled] = $this->transactions->run(function () use ($slug, $number): array {
            $package = $this->get($slug);
            $version = $this->versions?->find($package, $number) ?? throw new PackageRuleViolation('The extension has no version %d.', 'orillacart_extension_version_not_found', values: [$number]);
            $before = $package->checksum();
            $now = $this->clock->now();
            foreach ($package->files() as $file) {
                if (!isset($version->files()[$file->path()])) {
                    $package->removeFile($file->path(), $now);
                }
            }
            foreach ($version->files() as $path => $content) {
                self::write($package, $path, $content, $now);
            }
            $compiled = $this->compile($package);
            $this->describeFrom($package, $compiled);
            $this->packages->save($package);
            if ($package->checksum() !== $before) {
                $this->versions->keep($package, \sprintf('Restored version %d', $number), $now, $this->shop?->isByKey() === true);
            }

            return [$package, $compiled];
        });
        $this->translations?->changed($package);

        return $this->view($package, $compiled);
    }

    /**
     * The latest runs of an extension, newest first.
     *
     * @return list<array{at: string, what: string, outcome: string, message: ?string, used: array<string, int|float>, log: list<array{level: string, message: string}>}>
     */
    public function runs(string $slug, int $limit = 50): array
    {
        $this->get($slug);

        return array_map(static fn(ExtensionRun $run): array => [
            'at' => $run->ranAt()->format(\DATE_ATOM),
            'what' => $run->what(),
            'outcome' => $run->outcome(),
            'message' => $run->message(),
            'used' => array_filter($run->used(), static fn(mixed $value): bool => \is_int($value) || \is_float($value)),
            'log' => self::logLines($run->used()['log'] ?? []),
        ], $this->runs?->recent($slug, $limit) ?? []);
    }

    /**
     * @return list<array{level: string, message: string}>
     */
    private static function logLines(mixed $lines): array
    {
        $valid = [];
        foreach (\is_array($lines) ? $lines : [] as $line) {
            if (\is_array($line) && \is_string($line['level'] ?? null) && \is_string($line['message'] ?? null)) {
                $valid[] = ['level' => $line['level'], 'message' => $line['message']];
            }
        }

        return $valid;
    }

    /**
     * The static check over files that are not saved anywhere: what an editor asks as its user types. The scripts
     * (`.ocs`) are compiled as one source in the order given, as a package's are; each finding names its file.
     *
     * @param array<string, string> $files path → content
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    public function checkFiles(array $files, string $scope = 'draft'): array
    {
        $scripts = array_filter($files, static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY);

        return $this->problems($files, $scope, $this->scripts->compile(implode("\n", $scripts), 'check/' . $scope), array_any(array_keys($files), static fn(string $path): bool => str_starts_with($path, ExtensionAssets::FOLDER)));
    }

    /**
     * All that keeps an extension with these files from being enabled, each placed in its file: the one list, for the
     * editor as its user types, for the saved files and for enabling them.
     *
     * @param array<string, string> $files  path → content
     * @param bool                  $assets whether the files under assets/ are among them, so one that is missing is
     *                                      a problem: an editor may send the scripts and templates alone
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private function problems(array $files, string $extension, Compiled $compiled, bool $assets = true): array
    {
        $scripts = array_filter($files, static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY);
        $problems = [...self::locate($scripts, $compiled->findings), ...$this->templateFindings($files, $extension, $compiled)];
        if ($compiled->program === null) {
            return $problems;
        }
        $manifest = PackageManifest::of(Engine::program($compiled->program));

        return [
            ...$problems,
            ...self::peopleFindings($scripts),
            ...self::secretFindings($scripts, $manifest->settings()),
            ...self::routeFindings($scripts, $manifest->ofKind('route')),
            ...($assets ? self::fileFindings($scripts, $manifest, $files) : []),
        ];
    }

    /**
     * What stops the templates among the files reading, as the shop renders them, and the browser scripts' words being
     * looked up as it shows them.
     *
     * @param array<string, string> $files path → content
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private function templateFindings(array $files, string $extension, Compiled $compiled): array
    {
        $findings = [];
        // Which template shows in a frame is the script's to say: while it does not compile, none is held to a page's rules.
        $program = $compiled->program;
        $manifest = $program === null ? null : PackageManifest::of(Engine::program($program));
        $screens = $manifest === null ? null : self::screens($manifest, $files);
        $sites = Grant::embedsIn($manifest?->needs() ?? []);
        foreach ($files as $path => $content) {
            if (!Package::isTemplate($path)) {
                continue;
            }
            $problem = $this->templateWords?->problem($extension, $path, $content);
            if ($problem !== null) {
                $findings[] = ['file' => $path, 'line' => $problem['line'], 'column' => 1, 'message' => $problem['message']];
                continue;
            }
            // What the template's text would run in the browser (design 73): taken out as printed, so said here.
            foreach ($this->templateWords?->code($path, $content, $extension, $screens === null || isset($screens[$path]), $sites) ?? [] as $code) {
                $findings[] = ['file' => $path, 'line' => $code['line'], 'column' => 1, 'message' => $code['message']];
            }
        }

        $many = BrowserWords::tooMany(array_filter($files, static fn(string $path): bool => str_starts_with($path, ExtensionAssets::FOLDER) && str_ends_with($path, '.js'), \ARRAY_FILTER_USE_KEY));
        if ($many !== null) {
            $findings[] = ['column' => 1] + $many;
        }

        return $findings;
    }

    /**
     * The templates that show in a frame, with the partials they include, by path: an admin page's, and those of
     * what names `assets`.
     *
     * @param array<string, string> $files path → content
     *
     * @return array<string, true>
     */
    private static function screens(PackageManifest $manifest, array $files): array
    {
        $next = [];
        foreach ($manifest->all() as $declaration) {
            $template = $declaration['props']['template'] ?? null;
            if (\is_string($template) && ($declaration['kind'] === 'admin_page' || ShownViews::files($declaration) !== [])) {
                $next[] = $template;
            }
        }
        $screens = [];
        while (($name = array_pop($next)) !== null) {
            $path = 'templates/' . ltrim($name, '/');
            if (isset($screens[$path]) || !isset($files[$path])) {
                continue;
            }
            $screens[$path] = true;
            if (preg_match_all('/\{\{>\s*([^\s}]+)\s*\}\}/', $files[$path], $found) > 0) {
                array_push($next, ...$found[1]);
            }
        }

        return $screens;
    }

    /**
     * The findings with the file each is in: the scripts are compiled as one source, in path order.
     *
     * @return list<string>
     */
    private function findings(Package $package, Compiled $compiled): array
    {
        $files = [];
        foreach ($package->files() as $file) {
            $files[$file->path()] = $file->content();
        }

        return array_map(
            static fn(array $finding): string => \sprintf('%s%s (line %d, column %d)', $finding['file'] === '' ? '' : $finding['file'] . ': ', $finding['message'], $finding['line'], $finding['column']),
            $this->problems($files, $package->slug(), $compiled),
        );
    }

    /**
     * An extension that does not say what it keeps of people is not enabled: said while it is written.
     *
     * @param array<string, string> $scripts path → content
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private static function peopleFindings(array $scripts): array
    {
        if (KeptOfPeople::in(implode("\n", $scripts)) !== KeptOfPeople::NotSaid) {
            return [];
        }
        foreach ($scripts as $path => $content) {
            $extension = array_find(Parser::parse($content)->declarations, static fn(Declaration $declaration): bool => $declaration->kind === 'extension');
            if ($extension !== null) {
                return [['file' => $path, 'line' => $extension->line, 'column' => $extension->column, 'message' => self::NOT_SAID]];
            }
        }

        return [];
    }

    /**
     * A secret that names no `goes_with` goes with every other setting, so saving any of them (a tool changing
     * one number) forgets it until it is typed again: said where it is declared, for the author to name the
     * settings that say where it goes, or `[]` for one sent to the one host the needs name.
     *
     * @param array<string, string> $scripts path → content
     * @param list<Setting>         $settings
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private static function secretFindings(array $scripts, array $settings): array
    {
        if (\count($settings) < 2) {
            return [];
        }
        $findings = [];
        foreach ($settings as $setting) {
            if ($setting->type !== Setting::SECRET || $setting->goesWith !== null) {
                continue;
            }
            $at = self::place($scripts, '/^[ \t]*' . preg_quote($setting->key, '/') . '[ \t]*:[ \t]*secret\b/m');
            $findings[] = $at + ['column' => 1, 'message' => \sprintf('The secret "%s" names no goes_with, so it goes with every other setting: saving any of them forgets it until it is typed again. Name the settings that say where it goes or whose it is (goes_with: ["mode"]), or goes_with: [] for one sent only to the hosts the needs name', $setting->key)];
        }

        return $findings;
    }

    /**
     * A route's `cache` and `limit` where they do something (design 74): a cache keeps a visitor's answer from a
     * public GET; a limit counts a public route that changes something; and a path the shop cannot answer. Said where
     * the route is declared.
     *
     * @param array<string, string>      $scripts path → content
     * @param list<array<string, mixed>> $routes
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private static function routeFindings(array $scripts, array $routes): array
    {
        $findings = [];
        foreach ($routes as $route) {
            /** @var array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string} $route */
            $method = strtoupper($route['words'][0] ?? 'GET');
            $public = ScriptedRoutes::who($route) === 'public';
            $problems = [];
            if (\array_key_exists('cache', $route['props']) && ($method !== 'GET' || !$public || ScriptedRoutes::cacheOf($route) === 0)) {
                $problems[] = \sprintf('cache: seconds (1 to %d) keeps a visitor\'s answer from a public GET route; %s %s is not one, or the seconds are not', ScriptedRoutes::LONGEST_CACHE, $method, $route['name'] ?? '');
            }
            if (\array_key_exists('limit', $route['props']) && ($method === 'GET' || !ScriptedRoutes::open($route) || ScriptedRoutes::limitOf($route) === null)) {
                $problems[] = \sprintf('limit: n (1 to %d in 10 minutes) or limit: none counts each caller of a public or server route that changes something; %s %s is not one, or the limit is not', ScriptedRoutes::MOST_LIMIT, $method, $route['name'] ?? '');
            }
            if (!ScriptedRoutes::takes('/' . trim((string) $route['name'], '/'))) {
                $problems[] = \sprintf('The shop cannot answer the path "%s": it is of letters, digits, _, -, . and {names}, each name its own, up to 32 characters, beginning with a letter', $route['name'] ?? '');
            }
            if ($problems === []) {
                continue;
            }
            $at = self::place($scripts, '/\broute\s+' . preg_quote($method, '/') . '\s+"' . preg_quote((string) ($route['name'] ?? ''), '/') . '"/i');
            foreach ($problems as $problem) {
                $findings[] = $at + ['column' => 1, 'message' => $problem];
            }
        }

        return $findings;
    }

    /**
     * The files of its own a frame loads, as the declarations name them (what shows in one names `assets`, a block's
     * `editor`): each is a script or a stylesheet the package has under assets/, or the frame would load nothing.
     *
     * @param array<string, string> $scripts path → content
     * @param array<string, string> $files   every file of the package, path → content
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    private static function fileFindings(array $scripts, PackageManifest $manifest, array $files): array
    {
        $findings = [];
        $framed = array_map(static fn(string $kind): array => [$kind, 'assets', ['.js', '.css']], ['admin_page', 'page', 'slot', 'product_block', 'site_block']);
        foreach ([...$framed, ['site_block', 'editor', ['.js']]] as [$kind, $prop, $kinds]) {
            foreach ($manifest->ofKind($kind) as $declaration) {
                $named = $declaration['props'][$prop] ?? [];
                foreach (\is_array($named) ? $named : [$named] as $name) {
                    $name = \is_string($name) ? ltrim($name, '/') : '';
                    $fits = array_filter($kinds, static fn(string $end): bool => str_ends_with($name, $end)) !== [];
                    if ($fits && isset($files[ExtensionAssets::FOLDER . $name])) {
                        continue;
                    }
                    $at = self::place($scripts, '/\b' . $kind . '\s+"' . preg_quote((string) ($declaration['name'] ?? ''), '/') . '"/');
                    $findings[] = $at + ['column' => 1, 'message' => $fits
                        ? \sprintf('%s "%s" names %s "%s", a file the extension does not have: add %s%s', $kind, $declaration['name'] ?? '', $prop, $name, ExtensionAssets::FOLDER, $name)
                        : \sprintf('%s "%s": %s names a file under assets/ ending in %s, not "%s"', $kind, $declaration['name'] ?? '', $prop, implode(' or ', $kinds), $name)];
                }
            }
        }

        return $findings;
    }

    /**
     * Where the scripts first write what the pattern matches; no file where none does.
     *
     * @param array<string, string> $scripts path → content
     *
     * @return array{file: string, line: int}
     */
    private static function place(array $scripts, string $pattern): array
    {
        foreach ($scripts as $path => $content) {
            if (preg_match($pattern, $content, $match, \PREG_OFFSET_CAPTURE) === 1) {
                return ['file' => $path, 'line' => substr_count(substr($content, 0, $match[0][1]), "\n") + 1];
            }
        }

        return ['file' => '', 'line' => 1];
    }

    /**
     * Each finding placed in the file it is in, with the line counted from that file's start.
     *
     * @param array<string, string> $scripts path → content, in the order they were compiled
     * @param list<Finding>         $findings
     *
     * @return list<array{file: string, line: int, column: int, message: string}>
     */
    public static function locate(array $scripts, array $findings): array
    {
        $lines = new ScriptLines($scripts);

        return array_map(static fn(Finding $finding): array => $lines->at($finding->line) + ['column' => $finding->column, 'message' => $finding->message], $findings);
    }

    /** @return array<string, int|float> */
    private function used(CompiledScript $script): array
    {
        return $script->context()->used();
    }
}
