<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Records\Application\Plugin\PluginStore;
use OrillaCart\Records\Application\RecordFieldWriting;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Records\InMemoryObjectStore;
use OrillaCartExtensions\Packages\Application\ExtensionFields;
use OrillaCartExtensions\Packages\Application\ExtensionRecords;
use OrillaCartExtensions\Packages\Application\ExtensionStore;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** What the extensions keep, over the shop's store as a plugin has it: orders 71 and 72, product 12, one customer. */
final class ScriptStoreShop
{
    public readonly InMemoryAccounts $accounts;
    public readonly ImmediateTransactions $transactions;
    public readonly int $customer;
    private readonly InMemoryObjectStore $kept;
    public readonly ExtensionStore $store;
    public readonly ExtensionFields $fields;
    public readonly ObjectDefinitions $definitions;
    public readonly ExtensionRecords $records;

    /** With one extension on, of this script. */
    public static function running(string $slug, string $script, ClockInterface $clock): self
    {
        $at = $clock->now();
        $package = new Package($slug, ucfirst($slug), $at);
        $package->write('main.ocs', $script, $at);
        $package->enable([], [], $at);
        $repository = new InMemoryPackageRepository();
        $repository->save($package);
        $catalog = HostCatalog::of(new Builtins()->functions());

        return new self(new PackageService($repository, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $clock, new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make()), $clock);
    }

    public function __construct(PackageService $packages, ClockInterface $clock)
    {
        $this->accounts = new InMemoryAccounts();
        $this->customer = $this->accounts->add('ada@example.com');
        $this->transactions = new ImmediateTransactions();
        $this->kept = new InMemoryObjectStore($clock);
        $this->kept->transactions = $this->transactions;
        $this->kept->shop = ['order' => [71, 72], 'product' => [12]];
        $words = new FakeSiteWords();
        $this->fields = new ExtensionFields($packages, $clock, $words);
        $this->store = new ExtensionStore(new OwnPlugin(), $words, static fn(): PackageService => $packages, fn(): ExtensionFields => $this->fields);
        // As the registry does when the extensions register.
        new \ReflectionProperty(ExtensionStore::class, 'store')->setValue($this->store, $this->plugin(new StorePart('extensions', 'Extensions')));
        $this->definitions = new ObjectDefinitions($packages);
        $this->records = new ExtensionRecords($this->store, $this->definitions, $this->transactions, $clock);
    }

    /** What a plugin of this name keeps in the same shop. */
    public function plugin(StorePart $declared): Store
    {
        return new PluginStore(RecordOwner::plugin($declared->name), $declared, $this->kept, new RecordFieldWriting($this->kept, $this->accounts, $this->transactions, static fn(): never => throw new \LogicException('No field here filters the catalogue.'), new EventDispatcher()), $this->accounts, $this->transactions);
    }
}
