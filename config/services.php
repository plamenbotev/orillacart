<?php

declare(strict_types=1);

use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Agents\Application\AgentCatalog;
use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\AgentErrors;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\AgentLinkSettings;
use OrillaCart\Agents\Application\IdempotentAnswers;
use OrillaCart\Agents\Application\LinkCodes;
use OrillaCart\Agents\Application\LinkEndpoints;
use OrillaCart\Agents\Application\PlatformProfiles;
use OrillaCart\Agents\Application\SigningKeyStore;
use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Agents\Domain\AgentLinkRepository;
use OrillaCart\Agents\Infrastructure\Doctrine\DbalAgentActivityLog;
use OrillaCart\Agents\Infrastructure\Doctrine\DoctrineAgentCheckoutRepository;
use OrillaCart\Agents\Infrastructure\Doctrine\DoctrineAgentLinkRepository;
use OrillaCart\Agents\Infrastructure\WordPress\AgentCheckoutPrefills;
use OrillaCart\Agents\Infrastructure\WordPress\DatabaseIdempotentAnswers;
use OrillaCart\Agents\Infrastructure\WordPress\DatabaseUsedSignatures;
use OrillaCart\Agents\Infrastructure\WordPress\HttpPlatformProfiles;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentCommerceSwitch;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentErrors;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentLinkSettings;
use OrillaCart\Agents\Infrastructure\WordPress\OptionSigningKeyStore;
use OrillaCart\Agents\Infrastructure\WordPress\ShopAgentCatalog;
use OrillaCart\Agents\Infrastructure\WordPress\TransientLinkCodes;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Assistant\Application\AssistantContext;
use OrillaCart\Assistant\Application\AssistantRequests;
use OrillaCart\Assistant\Application\CallDescriptions;
use OrillaCart\Assistant\Application\RequestStates;
use OrillaCart\Assistant\Application\RouteTools;
use OrillaCart\Assistant\Application\ToolSources;
use OrillaCart\Assistant\Infrastructure\TaggedCallDescriptions;
use OrillaCart\Assistant\Infrastructure\TaggedToolSources;
use OrillaCart\Assistant\Infrastructure\WordPress\SignedRequestStates;
use OrillaCart\Assistant\Infrastructure\WordPress\WordPressAssistantContext;
use OrillaCart\Assistant\Infrastructure\WordPress\WordPressAssistantRequests;
use OrillaCart\Audit\Application\RequestApiKey;
use OrillaCart\Audit\Domain\ChangeRecordRepository;
use OrillaCart\Audit\Domain\LoggedProblemRepository;
use OrillaCart\Audit\Infrastructure\Doctrine\DoctrineChangeRecordRepository;
use OrillaCart\Audit\Infrastructure\Doctrine\DoctrineLoggedProblemRepository;
use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Infrastructure\Doctrine\DoctrineAbandonedCartRepository;
use OrillaCart\Cart\Infrastructure\Doctrine\DoctrineCartRepository;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Application\ShippingClasses;
use OrillaCart\Catalog\Application\ShopperGroups;
use OrillaCart\Catalog\Application\ShopperPricing;
use OrillaCart\Catalog\Application\TaxGroups;
use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductSearch;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineAttributeSetRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrinePriceHistoryRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrinePriceRuleRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineProductRepository;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductSearch;
use OrillaCart\Checkout\Application\CheckoutPrefills;
use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Coupons\Infrastructure\Doctrine\DoctrineCouponRepository;
use OrillaCart\Coupons\Infrastructure\Doctrine\DoctrineRedemptionRepository;
use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Application\CustomerOrders;
use OrillaCart\Customers\Application\WishlistSetting;
use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Customers\Domain\PendingAccountRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrineCustomerGroupRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrineCustomerNoteRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrinePendingAccountRepository;
use OrillaCart\Customers\Infrastructure\GroupsOfShoppers;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Exchange\Application\ColumnNames;
use OrillaCart\Exchange\Domain\ExportChoices;
use OrillaCart\Exchange\Domain\ProductImportRepository;
use OrillaCart\Exchange\Infrastructure\Doctrine\DoctrineProductImports;
use OrillaCart\Exchange\Infrastructure\WordPress\OptionExportChoices;
use OrillaCart\Exchange\Infrastructure\WordPress\TranslatedColumnNames;
use OrillaCart\Extension\Registry;
use OrillaCart\Forms\Application\TemporaryUploads;
use OrillaCart\Forms\Domain\FormRepository;
use OrillaCart\Forms\Domain\FormUploadRepository;
use OrillaCart\Forms\Domain\UploadInspector;
use OrillaCart\Forms\Infrastructure\Doctrine\DoctrineFormRepository;
use OrillaCart\Forms\Infrastructure\Doctrine\DoctrineFormUploadRepository;
use OrillaCart\Forms\Infrastructure\SafeUploadInspector;
use OrillaCart\Forms\Infrastructure\WordPress\SiteTemporaryUploads;
use OrillaCart\Geography\Domain\CountryRepository;
use OrillaCart\Geography\Infrastructure\Doctrine\DoctrineCountryRepository;
use OrillaCart\GiftCards\Application\GiftCardMail;
use OrillaCart\GiftCards\Application\GiftCardService;
use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\GiftCards\Domain\GiftCardSettingsRepository;
use OrillaCart\GiftCards\Infrastructure\Doctrine\DoctrineGiftCardRepository;
use OrillaCart\GiftCards\Infrastructure\WordPress\OptionGiftCardSettingsRepository;
use OrillaCart\Integrations\Application\AuthorizationCodes;
use OrillaCart\Integrations\Application\ClientDocuments;
use OrillaCart\Integrations\Application\OAuthEndpoints;
use OrillaCart\Integrations\Application\ViewNormalizer;
use OrillaCart\Integrations\Application\WebhookSender;
use OrillaCart\Integrations\Application\WebhookTopics;
use OrillaCart\Integrations\Domain\ApiKeyRepository;
use OrillaCart\Integrations\Domain\OAuthClientRepository;
use OrillaCart\Integrations\Domain\OAuthTokenRepository;
use OrillaCart\Integrations\Domain\WebhookRepository;
use OrillaCart\Integrations\Infrastructure\Doctrine\DoctrineApiKeyRepository;
use OrillaCart\Integrations\Infrastructure\Doctrine\DoctrineOAuthClientRepository;
use OrillaCart\Integrations\Infrastructure\Doctrine\DoctrineOAuthTokenRepository;
use OrillaCart\Integrations\Infrastructure\Doctrine\DoctrineWebhookRepository;
use OrillaCart\Integrations\Infrastructure\SerializerViewNormalizer;
use OrillaCart\Integrations\Infrastructure\WordPress\ApiKeyRequest;
use OrillaCart\Integrations\Infrastructure\WordPress\KeyReadOnlyRequest;
use OrillaCart\Integrations\Infrastructure\WordPress\TransientAuthorizationCodes;
use OrillaCart\Integrations\Infrastructure\WordPress\WordPressClientDocuments;
use OrillaCart\Integrations\Infrastructure\WordPress\WordPressOAuthEndpoints;
use OrillaCart\Integrations\Infrastructure\WordPress\WordPressWebhookSender;
use OrillaCart\Integrations\Infrastructure\WordPress\WordPressWebhookTopics;
use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockLevelRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockMovements;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockroomRepository;
use OrillaCart\Invoicing\Application\InvoiceLinks;
use OrillaCart\Invoicing\Application\ShopEmail;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use OrillaCart\Invoicing\Infrastructure\Doctrine\DoctrineInvoiceRepository;
use OrillaCart\Invoicing\Infrastructure\WordPress\OptionInvoiceSettingsRepository;
use OrillaCart\Invoicing\Infrastructure\WordPress\WordPressInvoiceLinks;
use OrillaCart\Jobs\Application\Hold;
use OrillaCart\Jobs\Application\JobContext;
use OrillaCart\Jobs\Application\JobHandlers;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Application\JobSites;
use OrillaCart\Jobs\Application\SiteTurnFailed;
use OrillaCart\Jobs\Application\WorkerRegistry;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\LocatedJobHandlers;
use OrillaCart\Jobs\Infrastructure\WordPress\TableWorkerRegistry;
use OrillaCart\Jobs\Infrastructure\WordPress\WordPressJobContext;
use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Newsletter\Infrastructure\Doctrine\DoctrineSubscriberRepository;
use OrillaCart\Newsletter\Infrastructure\WordPress\OptionNewsletterSettingsRepository;
use OrillaCart\Notifications\Application\AccountEmails;
use OrillaCart\Notifications\Application\EmailWriter;
use OrillaCart\Notifications\Application\ExemptionEmails;
use OrillaCart\Notifications\Application\GiftCardEmails;
use OrillaCart\Notifications\Application\GuardedMailer;
use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Notifications\Application\Site;
use OrillaCart\Notifications\Application\Undeliverable;
use OrillaCart\Notifications\Domain\AlertedStock;
use OrillaCart\Notifications\Domain\BackInStockRequests;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineBackInStockRequests;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineEmailTemplates;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineQueuedMails;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineSentEmails;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionAlertedStock;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailSettingsRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\WordPressMailer;
use OrillaCart\Notifications\Infrastructure\WordPress\WordPressSite;
use OrillaCart\Notifications\Infrastructure\WordPress\WordPressUndeliverable;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Ordering\Application\OrderCustomers;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderLookups;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Domain\DownloadGrantRepository;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineDownloadGrantRepository;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineOrderRepository;
use OrillaCart\Ordering\Infrastructure\TaggedOrderLookups;
use OrillaCart\Packages\Application\AnonymousCaller;
use OrillaCart\Packages\Application\AssetFiles;
use OrillaCart\Packages\Application\Captures;
use OrillaCart\Packages\Application\ExtensionFields;
use OrillaCart\Packages\Application\ExtensionFrames;
use OrillaCart\Packages\Application\Host\JobFunctions;
use OrillaCart\Packages\Application\ObjectStore;
use OrillaCart\Packages\Application\PackageArchives;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\PackageTemplates;
use OrillaCart\Packages\Application\PluginTemplates;
use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Packages\Application\RolledBackCaches;
use OrillaCart\Packages\Application\RolledBackTests;
use OrillaCart\Packages\Application\RouteAnswers;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Application\TemplateWords;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageStates;
use OrillaCart\Packages\Domain\PackageVersions;
use OrillaCart\Packages\Http\ScriptedRouteAction;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrineObjectStore;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrinePackageRepository;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrinePackageTemplates;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrinePackageVersions;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrineRecordings;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrineRunLog;
use OrillaCart\Packages\Infrastructure\WordPress\OptionCaptures;
use OrillaCart\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressAnonymousCaller;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRedirectTargets;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRolledBackCaches;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRouteAnswers;
use OrillaCart\Packages\Infrastructure\ZipPackageArchives;
use OrillaCart\Payment\Application\Gateway\BankTransfer;
use OrillaCart\Payment\Application\Gateway\CashOnDelivery;
use OrillaCart\Payment\Application\Gateway\Cheque;
use OrillaCart\Payment\Application\PaymentUrls;
use OrillaCart\Payment\Application\PayPal\PayPalApi;
use OrillaCart\Payment\Application\PayPal\PayPalGateway;
use OrillaCart\Payment\Application\StoreCredit;
use OrillaCart\Payment\Application\Stripe\StripeApi;
use OrillaCart\Payment\Application\Stripe\StripeGateway;
use OrillaCart\Payment\Application\Stripe\StripeRefused;
use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineNotifiedEvents;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentMethodRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Payment\Infrastructure\PayPal\WordPressPayPalApi;
use OrillaCart\Payment\Infrastructure\Stripe\WordPressStripeApi;
use OrillaCart\Payment\Infrastructure\WordPress\RestPaymentUrls;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Doctrine\DoctrineKeptClaims;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\MigrationsFactory;
use OrillaCart\Platform\Doctrine\ReopenedEntityManager;
use OrillaCart\Platform\Health\HealthStatusReport;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Sample\SampleProducts;
use OrillaCart\Platform\Scripting\PluginScriptGuide;
use OrillaCart\Platform\Scripting\ShopTimeClock;
use OrillaCart\Platform\Security\SealedValues;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\Serialization\ValidatorFactory;
use OrillaCart\Platform\Settings\OptionSettingsArchive;
use OrillaCart\Platform\Twig\EmailTemplateEditing;
use OrillaCart\Platform\Twig\EmailTwig;
use OrillaCart\Platform\Twig\PluginTemplateFiles;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Platform\Twig\TwigRenderer;
use OrillaCart\Platform\Twig\TwigTemplateWords;
use OrillaCart\Platform\WordPress\AfterResponse\ShutdownWork;
use OrillaCart\Platform\WordPress\Extensions\OptionClosedFailures;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensionFrames;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Files\LocalPrivateFiles;
use OrillaCart\Platform\WordPress\Files\WebServerFileDelivery;
use OrillaCart\Platform\WordPress\Languages\RequestLanguage;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Platform\WordPress\Logging\DoctrineProblemRows;
use OrillaCart\Platform\WordPress\Logging\ProblemRows;
use OrillaCart\Platform\WordPress\Logging\ShopLogger;
use OrillaCart\Platform\WordPress\NetworkJobSites;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Platform\WordPress\WordPressIntegration;
use OrillaCart\Platform\WordPress\WordPressLanguages;
use OrillaCart\Platform\WordPress\WordPressShopManagers;
use OrillaCart\Platform\WordPress\WordPressUserNames;
use OrillaCart\Reports\Application\HomeCache;
use OrillaCart\Reports\Application\ReportQueries;
use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Application\StoppedExtensions;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportQueries;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportStore;
use OrillaCart\Reports\Infrastructure\WordPress\TransientHomeCache;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Returns\Infrastructure\Doctrine\DoctrineReturnRepository;
use OrillaCart\Reviews\Domain\ReviewSettingsRepository;
use OrillaCart\Reviews\Domain\ReviewStore;
use OrillaCart\Reviews\Infrastructure\WordPress\CommentReviewStore;
use OrillaCart\Reviews\Infrastructure\WordPress\OptionReviewSettingsRepository;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Application\Host\TimeFunctions;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\ScriptGuide;
use OrillaCart\Scripting\Application\ScriptTests;
use OrillaCart\Scripting\Application\TestIsolation;
use OrillaCart\Search\Application\CatalogSearch;
use OrillaCart\Search\Application\CategoryTranslations;
use OrillaCart\Search\Application\DocumentBuilder;
use OrillaCart\Search\Application\FacetSource;
use OrillaCart\Search\Application\ProductTexts;
use OrillaCart\Search\Application\SearchFilters;
use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Search\Application\SearchServer;
use OrillaCart\Search\Domain\CategoryFiltersRepository;
use OrillaCart\Search\Domain\EngineSettingsRepository;
use OrillaCart\Search\Domain\SearchFilterRepository;
use OrillaCart\Search\Infrastructure\Doctrine\DoctrineCategoryFiltersRepository;
use OrillaCart\Search\Infrastructure\Doctrine\DoctrineSearchFilterRepository;
use OrillaCart\Search\Infrastructure\EngineCatalogSearch;
use OrillaCart\Search\Infrastructure\EngineSearchIndex;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchServer;
use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;
use OrillaCart\Search\Infrastructure\WordPress\WordPressCategoryTranslations;
use OrillaCart\Search\Infrastructure\WordPress\WordPressProductTexts;
use OrillaCart\Settings\Application\CurrencyChoice;
use OrillaCart\Settings\Application\SampleData;
use OrillaCart\Settings\Application\SettingsArchive;
use OrillaCart\Settings\Application\SetupState;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Settings\Application\StatusReport;
use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Settings\Domain\OpeningRepository;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionCurrencySettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionLegalSettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionOpeningRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSetupState;
use OrillaCart\Settings\Infrastructure\WordPress\SiteCalendar;
use OrillaCart\Setup\Application\ReadinessChecks;
use OrillaCart\Setup\Application\SetupAnswersRepository;
use OrillaCart\Setup\Application\SetupSteps;
use OrillaCart\Setup\Infrastructure\TaggedReadinessChecks;
use OrillaCart\Setup\Infrastructure\TaggedSetupSteps;
use OrillaCart\Setup\Infrastructure\WordPress\OptionSetupAnswers;
use OrillaCart\Shared\Extension\ClosedFailures;
use OrillaCart\Shared\Extension\ExtensionFieldValues;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Files\FileDelivery;
use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Shared\Http\RedirectTargets;
use OrillaCart\Shared\Http\Routing\ActionDispatcher;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\I18n\AskedLanguage;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Lifecycle\AfterResponse;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Privacy\ErasesPersonalData;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use OrillaCart\Shared\Security\Secrets;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Shared\Users\ShopManagers;
use OrillaCart\Shared\Users\StaffRoles;
use OrillaCart\Shared\Users\StaffRoleStore;
use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Shared\View\EditedTemplates;
use OrillaCart\Shared\View\TemplateEditing;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shipping\Application\DeliveryBookings;
use OrillaCart\Shipping\Application\RateCache;
use OrillaCart\Shipping\Application\ShippingClassService;
use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DbalDeliveryBookings;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineCarrierRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineConsignmentRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineShippingClassRepository;
use OrillaCart\Shipping\Infrastructure\WordPress\TransientRateCache;
use OrillaCart\Storefront\Application\FreeShippingHtml;
use OrillaCart\Storefront\Application\LinkedAssistants;
use OrillaCart\Storefront\Application\ProductCardsHtml;
use OrillaCart\Storefront\Application\PromotionsHtml;
use OrillaCart\Storefront\Domain\ShopPagesRepository;
use OrillaCart\Storefront\Domain\StorefrontSettingsRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\CartFromReminder;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ShopperCurrency;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionShopPagesRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionStorefrontSettingsRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\RenderedFreeShipping;
use OrillaCart\Storefront\Infrastructure\WordPress\RenderedProductCards;
use OrillaCart\Storefront\Infrastructure\WordPress\RenderedPromotions;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontAccountLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontOrderLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontWishlistSetting;
use OrillaCart\Tax\Application\ExemptionMail;
use OrillaCart\Tax\Application\TaxGroupService;
use OrillaCart\Tax\Application\TaxQuoteCache;
use OrillaCart\Tax\Application\VatRegistry;
use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tax\Domain\NexusThresholdsRepository;
use OrillaCart\Tax\Domain\TaxExemptionRepository;
use OrillaCart\Tax\Domain\TaxGroupRepository;
use OrillaCart\Tax\Domain\TaxRefundReports;
use OrillaCart\Tax\Domain\TaxSettingsRepository;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxExemptionRepository;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxGroupRepository;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxRefundReports;
use OrillaCart\Tax\Infrastructure\WordPress\OptionImportRegistrationsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionNexusThresholdsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionTaxSettingsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\TransientTaxQuoteCache;
use OrillaCart\Tax\Infrastructure\WordPress\ViesVatRegistry;
use OrillaCart\Translations\Domain\TranslationRepository;
use OrillaCart\Translations\Infrastructure\Doctrine\DbalTranslationRepository;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    // Every class is a service unless it is data: entities, value objects and events (Domain), DTOs,
    // attributes, exceptions and route values.
    $services->load('OrillaCart\\', '../src/')
        ->exclude([
            '../src/*/Domain/',
            '../src/*/Application/Dto/',
            '../src/Extension/',
            '../src/Platform/Kernel.php',
            '../src/Platform/PluginContext.php',
            '../src/Platform/DependencyInjection/',
            '../src/Platform/WordPress/Plugin.php',
            '../src/Platform/Doctrine/DatabaseConfig.php',
            '../src/Platform/Doctrine/{TablePrefixListener,TablePrefixMigrationFactory}.php',
            '../src/Platform/Doctrine/StrictMysqli/',
            '../src/Shared/Http/HttpException.php',
            '../src/Shared/Http/Routing/{Route,RouteDefinition}.php',
            '../src/Shared/Security/',
            '../src/Shared/WordPress/AsHook.php',
            '../src/Search/Infrastructure/Doctrine/SqlParams.php',
            '../src/Shared/Persistence/FullTextQuery.php',
            '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession}.php',
            '../src/Exchange/Application/JsonFile.php',
            '../src/Shared/Files/CsvFile.php',
            '../src/Packages/Application/Adapters/',
            // The shell's session and its helpers are made when the shell opens, for that one session.
            '../src/Platform/Shell/{ShopShell,ShellServices,ScriptLineCommand,ShellConfiguration,ServiceNames}.php',
        ]);

    // Application services are each area's API: other areas, WordPress hooks and WP-CLI commands call them.
    $services->load('OrillaCart\\', '../src/*/Application/')
        ->exclude(['../src/*/Application/Dto/', '../src/Exchange/Application/JsonFile.php', '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession}.php', '../src/Packages/Application/Adapters/', '../src/Payment/Application/PayPal/PayPalWebhookSignature.php', '../src/Agents/Application/{Ucp,UcpError}.php', '../src/Packages/Application/PackageAlreadyInstalled.php'])
        ->public();
    // The host functions scripts may call: every tagged namespace, gathered once.
    // Every module's eraser, for Customers and Ordering to call when a privacy request erases someone.
    $services->set(PersonalDataErasers::class)->args([tagged_iterator(ErasesPersonalData::TAG)]);
    $services->set(OrderPayments::class)->args(['$givenBack' => tagged_iterator(GivenBackOnClosing::TAG)])->public();
    $services->set(HostCatalog::class)->args(['$namespaces' => tagged_iterator(HostNamespace::TAG)])->public();
    $services->set(DocumentBuilder::class)->args(['$sources' => tagged_iterator(FacetSource::TAG)])->public();
    $services->set(SearchFilters::class)->args(['$sources' => tagged_iterator(FacetSource::TAG)]);
    // The one action behind every scripted route (design 56): named by ScriptedRoutes, not by a #[Route].
    $services->set(ScriptedRouteAction::class)->tag(ActionDispatcher::ROUTE_TAG);
    // Made per shopper by PriceResolver, not a service.
    $services->remove(ShopperPricing::class);
    // Made per batch by the JobRunner, not services.
    $services->remove(JobProgress::class);
    $services->remove(Hold::class);
    $services->remove(SiteTurnFailed::class);
    // Refusals of a save that read stale data, not services.
    $services->remove(\OrillaCart\Catalog\Application\ProductChangedMeanwhile::class);
    $services->remove(\OrillaCart\Inventory\Application\StockChangedMeanwhile::class);
    $services->remove(StripeRefused::class);
    $services->remove(\OrillaCart\Payment\Application\PayPal\PayPalRefused::class);

    // The shop's own payment gateways, in this order; add-ons register theirs after them (WordPressExtensions).
    $services->set(CashOnDelivery::class)->tag(WordPressExtensions::GATEWAY_TAG, ['priority' => 40]);
    $services->set(BankTransfer::class)->tag(WordPressExtensions::GATEWAY_TAG, ['priority' => 30]);
    $services->set(Cheque::class)->tag(WordPressExtensions::GATEWAY_TAG, ['priority' => 20]);
    $services->set(StripeGateway::class)->tag(WordPressExtensions::GATEWAY_TAG, ['priority' => 15]);
    $services->set(PayPalGateway::class)->tag(WordPressExtensions::GATEWAY_TAG, ['priority' => 10]);
    $services->alias(ReadOnlyRequest::class, KeyReadOnlyRequest::class);
    $services->alias(RolledBackCaches::class, WordPressRolledBackCaches::class);
    $services->alias(TestIsolation::class, RolledBackTests::class)->public();
    $services->alias(InstalledExtensions::class, WordPressExtensions::class);
    $services->alias(ClosedFailures::class, OptionClosedFailures::class);
    $services->alias(ScriptGuide::class, PluginScriptGuide::class);
    $services->alias(Registry::class, WordPressExtensions::class);
    $services->alias(PayPalApi::class, WordPressPayPalApi::class);
    $services->alias(StripeApi::class, WordPressStripeApi::class);
    // Which Stripe account each secret key is of, asked once per key (PLAN 1125).
    $services->alias(\OrillaCart\Payment\Application\Stripe\StripeAccounts::class, \OrillaCart\Payment\Infrastructure\Stripe\WordPressStripeAccounts::class);
    $services->alias(PaymentUrls::class, RestPaymentUrls::class);

    // Known only at runtime: set by the Kernel after the container is built.
    $services->set(PluginContext::class)->synthetic();

    // Filled from #[Route] and #[AsHook] attributes by RoutePass and HookPass.
    $services->set(RouteCollection::class)->args(['$routes' => []]);
    // Filled from the routes by RoutePass.
    $services->set(RouteTools::class)->args(['$tools' => []])->public();
    $services->alias(ToolSources::class, TaggedToolSources::class);
    $services->alias(CallDescriptions::class, TaggedCallDescriptions::class);
    $services->alias(AssistantContext::class, WordPressAssistantContext::class);
    $services->alias(AssistantRequests::class, WordPressAssistantRequests::class);
    $services->alias(RequestStates::class, SignedRequestStates::class);

    // Repositories: the domain declares the interface, infrastructure decides where data lives.
    $services->alias(SettingsRepository::class, OptionSettingsRepository::class);
    $services->alias(CountryRepository::class, DoctrineCountryRepository::class);
    $services->alias(TaxGroupRepository::class, DoctrineTaxGroupRepository::class);
    $services->alias(TaxSettingsRepository::class, OptionTaxSettingsRepository::class);
    $services->alias(NexusThresholdsRepository::class, OptionNexusThresholdsRepository::class);
    $services->alias(ImportRegistrationsRepository::class, OptionImportRegistrationsRepository::class);
    $services->alias(TaxQuoteCache::class, TransientTaxQuoteCache::class);
    $services->alias(HomeCache::class, TransientHomeCache::class);
    $services->alias(TaxExemptionRepository::class, DoctrineTaxExemptionRepository::class);
    $services->alias(TaxRefundReports::class, DoctrineTaxRefundReports::class);
    $services->alias(ProductRepository::class, DoctrineProductRepository::class);
    $services->alias(AttributeSetRepository::class, DoctrineAttributeSetRepository::class);
    $services->alias(FormRepository::class, DoctrineFormRepository::class);
    $services->alias(PackageRepository::class, DoctrinePackageRepository::class);
    $services->alias(\OrillaCart\Packages\Application\RunningExtensions::class, \OrillaCart\Packages\Infrastructure\WordPress\OptionRunningExtensions::class);
    $services->alias(\OrillaCart\Packages\Application\ListedExtensions::class, DoctrinePackageRepository::class);
    $services->alias(\OrillaCart\Shared\Persistence\OnceKept::class, \OrillaCart\Platform\Doctrine\AfterCommit::class);
    $services->alias(PackageStates::class, DoctrinePackageRepository::class);
    $services->alias(PackageTemplates::class, DoctrinePackageTemplates::class);
    $services->alias(TemplateWords::class, TwigTemplateWords::class);
    $services->alias(AssetFiles::class, UploadedAssetFiles::class);
    $services->alias(ExtensionFrames::class, WordPressExtensionFrames::class);
    $services->alias(RouteAnswers::class, WordPressRouteAnswers::class);
    $services->alias(AnonymousCaller::class, WordPressAnonymousCaller::class);
    $services->alias(AgentCheckoutRepository::class, DoctrineAgentCheckoutRepository::class);
    $services->alias(AgentCommerceSwitch::class, OptionAgentCommerceSwitch::class);
    $services->alias(SigningKeyStore::class, OptionSigningKeyStore::class);
    $services->alias(AgentActivityLog::class, DbalAgentActivityLog::class);
    $services->alias(AgentErrors::class, OptionAgentErrors::class);
    $services->alias(AgentLinkSettings::class, OptionAgentLinkSettings::class);
    $services->alias(LinkCodes::class, TransientLinkCodes::class);
    $services->alias(LinkEndpoints::class, WordPressAgentEndpoints::class);
    $services->alias(AgentLinkRepository::class, DoctrineAgentLinkRepository::class);
    $services->alias(LinkedAssistants::class, AgentLinks::class);
    $services->alias(AgentEndpoints::class, WordPressAgentEndpoints::class);
    $services->alias(PlatformProfiles::class, HttpPlatformProfiles::class);
    $services->alias(IdempotentAnswers::class, DatabaseIdempotentAnswers::class);
    $services->alias(UsedSignatures::class, DatabaseUsedSignatures::class);
    $services->alias(AgentCatalog::class, ShopAgentCatalog::class);
    $services->alias(CheckoutPrefills::class, AgentCheckoutPrefills::class);
    $services->alias(RedirectTargets::class, WordPressRedirectTargets::class);
    $services->alias(PackageArchives::class, ZipPackageArchives::class);
    $services->alias(ObjectStore::class, DoctrineObjectStore::class)->public();
    $services->alias(PackageVersions::class, DoctrinePackageVersions::class);
    $services->alias(RunLog::class, DoctrineRunLog::class);
    $services->alias(Recordings::class, DoctrineRecordings::class);
    $services->alias(Captures::class, OptionCaptures::class);
    $services->alias(PluginTemplates::class, PluginTemplateFiles::class);
    $services->alias(TranslationRepository::class, DbalTranslationRepository::class);
    $services->alias(FormUploadRepository::class, DoctrineFormUploadRepository::class);
    $services->alias(UploadInspector::class, SafeUploadInspector::class);
    $services->alias(TemporaryUploads::class, SiteTemporaryUploads::class);
    $services->alias(ProductContent::class, WordPressProductContent::class);
    $services->alias(ProductSearch::class, WordPressProductSearch::class);
    $services->alias(ReportStore::class, DbalReportStore::class);
    $services->alias(ReportQueries::class, DbalReportQueries::class);
    $services->alias(ShopCalendar::class, SiteCalendar::class);
    $services->alias(StockroomRepository::class, DoctrineStockroomRepository::class);
    $services->alias(StockLevelRepository::class, DoctrineStockLevelRepository::class);
    $services->alias(StockMovementRepository::class, DoctrineStockMovements::class);
    $services->alias(UserNames::class, WordPressUserNames::class);
    $services->alias(ShopManagers::class, WordPressShopManagers::class);
    $services->alias(StaffRoles::class, WordPressStaffRoles::class);
    $services->alias(StaffRoleStore::class, WordPressStaffRoles::class);
    $services->alias(BackInStockRequests::class, DoctrineBackInStockRequests::class);
    $services->alias(CarrierRepository::class, DoctrineCarrierRepository::class);
    $services->alias(DeliveryBookings::class, DbalDeliveryBookings::class);
    $services->alias(ShippingClassRepository::class, DoctrineShippingClassRepository::class);
    $services->alias(PaymentMethodRepository::class, DoctrinePaymentMethodRepository::class);
    $services->alias(PaymentRepository::class, DoctrinePaymentRepository::class);
    $services->alias(RefundRepository::class, DoctrineRefundRepository::class);
    $services->alias(NotifiedEvents::class, DoctrineNotifiedEvents::class);
    $services->alias(OrderRepository::class, DoctrineOrderRepository::class);
    $services->alias(CartRepository::class, DoctrineCartRepository::class);
    $services->alias(OrderLinks::class, StorefrontOrderLinks::class);
    $services->alias(ShopPagesRepository::class, OptionShopPagesRepository::class);
    $services->alias(DownloadGrantRepository::class, DoctrineDownloadGrantRepository::class);
    $services->alias(EmailSettingsRepository::class, OptionEmailSettingsRepository::class);
    $services->alias(SentEmails::class, DoctrineSentEmails::class);
    $services->alias(QueuedMails::class, DoctrineQueuedMails::class);
    $services->alias(AlertedStock::class, OptionAlertedStock::class);
    $services->alias(ExportChoices::class, OptionExportChoices::class);
    $services->alias(ColumnNames::class, TranslatedColumnNames::class);
    $services->alias(ProductPosts::class, WordPressProductPosts::class);
    $services->alias(CartLinks::class, CartFromReminder::class);
    $services->alias(AbandonedCartRepository::class, DoctrineAbandonedCartRepository::class);
    $services->alias(ProductImportRepository::class, DoctrineProductImports::class);
    $services->alias(EmailTemplateRepository::class, DoctrineEmailTemplates::class);
    $services->alias(EditedTemplates::class, DoctrineEmailTemplates::class);
    $services->alias(VatRegistry::class, ViesVatRegistry::class);
    $services->alias(PriceHistoryRepository::class, DoctrinePriceHistoryRepository::class);
    $services->alias(InvoiceRepository::class, DoctrineInvoiceRepository::class);
    $services->alias(InvoiceSettingsRepository::class, OptionInvoiceSettingsRepository::class);
    $services->alias(InvoiceLinks::class, WordPressInvoiceLinks::class);
    // The shop's emails go through the guard (design 62), which hands the rest to WordPress's mail.
    $services->set(GuardedMailer::class)->arg('$mailer', service(WordPressMailer::class));
    $services->alias(Undeliverable::class, WordPressUndeliverable::class);
    // Sent inside a transaction, an email is queued with it and sent once it is kept (design 79, PLAN 1072).
    $services->set(OutboxMailer::class)->arg('$mailer', service(GuardedMailer::class));
    $services->set(SendQueuedEmail::class)->arg('$mailer', service(GuardedMailer::class));
    $services->alias(Mailer::class, OutboxMailer::class);
    $services->alias(Site::class, WordPressSite::class);
    $services->alias(Accounts::class, WordPressAccounts::class);
    $services->alias(CustomerSettingsRepository::class, OptionCustomerSettingsRepository::class);
    $services->alias(SearchFilterRepository::class, DoctrineSearchFilterRepository::class);
    $services->alias(CategoryFiltersRepository::class, DoctrineCategoryFiltersRepository::class);
    $services->alias(ProductTexts::class, WordPressProductTexts::class);
    $services->alias(RateCache::class, TransientRateCache::class);
    $services->alias(\OrillaCart\Packages\Application\ExtensionCache::class, \OrillaCart\Packages\Infrastructure\WordPress\TransientExtensionCache::class);
    $services->alias(ConsignmentRepository::class, DoctrineConsignmentRepository::class);
    $services->alias(ReturnRepository::class, DoctrineReturnRepository::class);
    $services->alias(CouponRepository::class, DoctrineCouponRepository::class);
    $services->alias(CustomerGroupRepository::class, DoctrineCustomerGroupRepository::class);
    $services->alias(CustomerNoteRepository::class, DoctrineCustomerNoteRepository::class);
    $services->alias(SubscriberRepository::class, DoctrineSubscriberRepository::class);
    $services->alias(NewsletterSettingsRepository::class, OptionNewsletterSettingsRepository::class);
    $services->alias(ReviewSettingsRepository::class, OptionReviewSettingsRepository::class);
    $services->alias(ReviewStore::class, CommentReviewStore::class);
    $services->alias(StorefrontSettingsRepository::class, OptionStorefrontSettingsRepository::class);
    $services->alias(LegalSettingsRepository::class, OptionLegalSettingsRepository::class);
    $services->alias(OpeningRepository::class, OptionOpeningRepository::class);
    $services->alias(ProductCardsHtml::class, RenderedProductCards::class);
    $services->alias(FreeShippingHtml::class, RenderedFreeShipping::class);
    $services->alias(PromotionsHtml::class, RenderedPromotions::class);
    $services->alias(StatusReport::class, HealthStatusReport::class);
    $services->alias(SettingsArchive::class, OptionSettingsArchive::class);
    $services->alias(SampleData::class, SampleProducts::class);
    $services->alias(SetupState::class, OptionSetupState::class);
    $services->alias(SetupAnswersRepository::class, OptionSetupAnswers::class);
    $services->alias(SetupSteps::class, TaggedSetupSteps::class);
    $services->alias(ReadinessChecks::class, TaggedReadinessChecks::class);
    $services->alias(ChangeRecordRepository::class, DoctrineChangeRecordRepository::class);
    $services->alias(LoggedProblemRepository::class, DoctrineLoggedProblemRepository::class);
    $services->alias(ApiKeyRepository::class, DoctrineApiKeyRepository::class);
    $services->alias(OAuthClientRepository::class, DoctrineOAuthClientRepository::class);
    $services->alias(OAuthTokenRepository::class, DoctrineOAuthTokenRepository::class);
    $services->alias(AuthorizationCodes::class, TransientAuthorizationCodes::class);
    $services->alias(ClientDocuments::class, WordPressClientDocuments::class);
    $services->alias(OAuthEndpoints::class, WordPressOAuthEndpoints::class);
    $services->alias(WebhookRepository::class, DoctrineWebhookRepository::class);
    $services->alias(WebhookSender::class, WordPressWebhookSender::class);
    $services->alias(WebhookTopics::class, WordPressWebhookTopics::class);
    $services->alias(ViewNormalizer::class, SerializerViewNormalizer::class);
    $services->alias(PendingAccountRepository::class, DoctrinePendingAccountRepository::class);
    $services->alias(AccountMail::class, AccountEmails::class);
    $services->alias(ExemptionMail::class, ExemptionEmails::class);
    $services->alias(GiftCardRepository::class, DoctrineGiftCardRepository::class);
    $services->alias(CurrencySettingsRepository::class, OptionCurrencySettingsRepository::class);
    $services->alias(CurrencyChoice::class, ShopperCurrency::class);
    $services->alias(GiftCardSettingsRepository::class, OptionGiftCardSettingsRepository::class);
    $services->alias(GiftCardMail::class, GiftCardEmails::class);
    $services->alias(AccountLinks::class, StorefrontAccountLinks::class);
    $services->alias(WishlistSetting::class, StorefrontWishlistSetting::class);
    $services->alias(CustomerOrders::class, OrderCustomers::class);
    $services->alias(StoreCredit::class, GiftCardService::class);
    $services->alias(ExtensionFieldValues::class, ExtensionFields::class);
    $services->alias(ShopEmail::class, EmailWriter::class);
    $services->alias(RequestApiKey::class, ApiKeyRequest::class);
    $services->alias(StoppedExtensions::class, PackageService::class);
    $services->alias(TaxGroups::class, TaxGroupService::class);
    $services->alias(ShippingClasses::class, ShippingClassService::class);
    $services->alias(\OrillaCart\Returns\Application\WithdrawalLinks::class, \OrillaCart\Storefront\Infrastructure\WordPress\StorefrontWithdrawalLinks::class);
    $services->alias(\OrillaCart\Checkout\Application\EmailConfirmationLinks::class, \OrillaCart\Storefront\Infrastructure\WordPress\StorefrontEmailConfirmationLinks::class);
    $services->alias(\OrillaCart\Checkout\Application\ConfirmedEmails::class, \OrillaCart\Checkout\Infrastructure\WordPress\TransientConfirmedEmails::class);
    $services->alias(\OrillaCart\Checkout\Application\ShopperLocks::class, \OrillaCart\Checkout\Infrastructure\WordPress\DatabaseShopperLocks::class);
    $services->alias(PriceRuleRepository::class, DoctrinePriceRuleRepository::class);
    $services->alias(ShopperGroups::class, GroupsOfShoppers::class);
    $services->alias(RedemptionRepository::class, DoctrineRedemptionRepository::class);

    // The search engine the shop chose: its database (MySQL FULLTEXT) or OpenSearch.
    $services->alias(CatalogSearch::class, EngineCatalogSearch::class)->public();
    $services->alias(SearchIndex::class, EngineSearchIndex::class)->public();
    $services->alias(CategoryTranslations::class, WordPressCategoryTranslations::class);
    $services->alias(SearchServer::class, OpenSearchServer::class);
    $services->alias(EngineSettingsRepository::class, OptionEngineSettingsRepository::class);

    // Background jobs: one queue for every area's work, run by WP-Cron, the end of requests and workers.
    $services->alias(JobQueue::class, DbalJobQueue::class);
    $services->alias(JobHandlers::class, LocatedJobHandlers::class);
    $services->alias(OrderLookups::class, TaggedOrderLookups::class);
    $services->alias(WorkerRegistry::class, TableWorkerRegistry::class);
    $services->alias(JobSites::class, NetworkJobSites::class);
    $services->alias(\OrillaCart\Shared\WordPress\OtherShops::class, \OrillaCart\Platform\WordPress\NetworkShops::class);

    // Public: integration tests run their own writes through it, as the code does (design 79).
    $services->alias(Transactions::class, DoctrineTransactions::class)->public();
    $services->alias(KeptClaims::class, DoctrineKeptClaims::class);
    // Public for the integration tests, which forget what earlier tests loaded as a new request would.
    $services->alias(LoadedEntities::class, DoctrineLoadedEntities::class)->public();
    $services->alias(AfterResponse::class, ShutdownWork::class);
    $services->set(Signatures::class)->factory([SiteSignatures::class, 'create']);
    $services->set(Secrets::class)->factory([SiteSignatures::class, 'createSecrets']);
    $services->alias(Languages::class, WordPressLanguages::class);
    $services->alias(ContentLanguages::class, WordPressContentLanguages::class);
    $services->alias(AskedLanguage::class, RequestLanguage::class);
    $services->alias(JobContext::class, WordPressJobContext::class);
    $services->alias(PrivateFiles::class, LocalPrivateFiles::class);
    $services->alias(FileDelivery::class, WebServerFileDelivery::class);

    // Time (PSR-20): use cases ask the clock, so tests can fix "now".
    $services->set(ClockInterface::class, NativeClock::class);
    // What scripts read as the time is in the shop's timezone (PLAN 851): time.*, a job's "at", a test's "now",
    // and the dates of the extensions' records and fields, read in the shop's zone when they name none (PLAN 1087).
    $services->set(ShopTimeClock::class)->args(['$clock' => service(ClockInterface::class)]);
    foreach ([TimeFunctions::class, JobFunctions::class, ScriptTests::class] as $reader) {
        $services->set($reader)->arg('$clock', service(ShopTimeClock::class));
    }
    foreach ([\OrillaCart\Packages\Application\Host\ObjectFunctions::class, ExtensionFields::class] as $reader) {
        $services->get($reader)->arg('$clock', service(ShopTimeClock::class));
    }

    // Database
    $services->set(DatabaseConfig::class)
        ->factory([DatabaseConfig::class, 'fromWordPress']);
    // Opened again after a failed flush closed it (PLAN 1065).
    $services->set(ReopenedEntityManager::class)
        ->factory([service(EntityManagerFactory::class), 'create'])
        ->lazy();
    $services->alias(EntityManagerInterface::class, ReopenedEntityManager::class);
    $services->set(DependencyFactory::class)
        ->factory([service(MigrationsFactory::class), 'create']);

    // PSR-7 and PSR-17
    $services->set(Psr17Factory::class);
    $services->alias(ResponseFactoryInterface::class, Psr17Factory::class);
    $services->alias(ServerRequestFactoryInterface::class, Psr17Factory::class);
    $services->alias(StreamFactoryInterface::class, Psr17Factory::class);
    $services->alias(UriFactoryInterface::class, Psr17Factory::class);
    $services->alias(UploadedFileFactoryInterface::class, Psr17Factory::class);

    // Serialization and validation
    $services->set(Serializer::class)
        ->factory([service(SerializerFactory::class), 'create'])
        ->lazy();
    $services->alias(SerializerInterface::class, Serializer::class);
    $services->alias(NormalizerInterface::class, Serializer::class);
    $services->alias(DenormalizerInterface::class, Serializer::class);
    $services->set(NameConverterInterface::class)
        ->factory([service(SerializerFactory::class), 'nameConverter']);
    $services->set(ValidatorInterface::class)
        ->factory([service(ValidatorFactory::class), 'create'])
        ->lazy();

    // Events (PSR-14); listeners come from #[AsEventListener] and EventSubscriberInterface.
    $services->set('event_dispatcher', EventDispatcher::class);
    $services->alias(Psr\EventDispatcher\EventDispatcherInterface::class, 'event_dispatcher');

    // Logging (PSR-3): debug.log, and the problems the shop manager reads (Shop → Status)
    // Public for Plugin::boot(), which reports a broken contract of the code there on a live shop (Contract).
    $services->alias(LoggerInterface::class, ShopLogger::class)->public();
    // Asked for when the problems are written: the database's own services log through the logger (PLAN 1172).
    $services->get(ShopLogger::class)->arg('$rows', service_closure(ProblemRows::class));
    $services->alias(ProblemRows::class, DoctrineProblemRows::class);

    // Storefront templates
    $services->set(Environment::class)
        ->factory([service(TwigFactory::class), 'create'])
        ->lazy();
    // Email templates: the shop's edits before the files, always sandboxed
    $services->set('orillacart.email_twig', Environment::class)
        ->factory([service(EmailTwig::class), 'create'])
        ->lazy();
    $services->set('orillacart.email_templates', TwigRenderer::class)
        ->arg('$twig', service('orillacart.email_twig'));
    $services->get(EmailWriter::class)->arg('$templates', service('orillacart.email_templates'));
    $services->get(EmailTemplateEditing::class)->arg('$twig', service('orillacart.email_twig'));
    // Built when first asked for: the package service needs what needs these functions.
    $services->get(\OrillaCart\Packages\Application\Host\ExtensionFunctions::class)->arg('$packages', service_closure(PackageService::class));
    $services->alias(TemplateEditing::class, EmailTemplateEditing::class);
    $services->alias(TemplateRenderer::class, TwigRenderer::class)->public();
    $services->alias(Translations::class, GettextTranslations::class);

    // Entry points used by the WordPress bootstrap and WP-CLI
    $services->set(WordPressIntegration::class)->public();
    $services->set(PluginLifecycle::class)->public();
    $services->set(DatabaseMigrator::class)->public();
    $services->set(SealedValues::class)->public();
};
