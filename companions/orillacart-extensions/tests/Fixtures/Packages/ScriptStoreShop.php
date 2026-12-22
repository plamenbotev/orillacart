<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Packages;

use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Packages\Application\ExtensionFields;
use OrillaCart\Packages\Application\ExtensionRecords;
use OrillaCart\Packages\Application\ExtensionStore;
use OrillaCart\Packages\Application\ObjectDefinitions;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Platform\OwnPlugin;
use OrillaCart\Records\Application\Plugin\PluginStore;
use OrillaCart\Records\Application\RecordFieldWriting;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Records\InMemoryObjectStore;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;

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
        $this->store = new ExtensionStore(new FixedExtensions(), new OwnPlugin(), $words, static fn(): PackageService => $packages, fn(): ExtensionFields => $this->fields);
        // As the registry does when the extensions register.
        new \ReflectionProperty(ExtensionStore::class, 'store')->setValue($this->store, $this->plugin(new StorePart('extensions', 'Extensions')));
        $this->definitions = new ObjectDefinitions($packages);
        $this->records = new ExtensionRecords($this->store, $this->definitions, $this->transactions, $clock);
    }

    /** What a plugin of this name keeps in the same shop. */
    public function plugin(StorePart $declared): Store
    {
        return new PluginStore(RecordOwner::plugin($declared->name), $declared, $this->kept, new RecordFieldWriting($this->kept, $this->accounts, $this->transactions, static fn(): never => throw new \LogicException('No field here filters the catalogue.')), $this->accounts, $this->transactions);
    }
}
