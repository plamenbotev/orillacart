<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Cart\Application\AbandonedCartPersonalData;
use OrillaCart\Cart\Application\AbandonedCarts;
use OrillaCart\Cart\Application\CartAdding;
use OrillaCart\Cart\Application\CartAddOnLines;
use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\CartClearing;
use OrillaCart\Cart\Application\CartCodes;
use OrillaCart\Cart\Application\CartContacts;
use OrillaCart\Cart\Application\CartJoins;
use OrillaCart\Cart\Application\CartLineChanges;
use OrillaCart\Cart\Application\CartPlacing;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\CartRules;
use OrillaCart\Cart\Application\CartViews;
use OrillaCart\Cart\Application\ProductChoices;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Infrastructure\Events\ForgetDeletedCustomers as ForgetDeletedCarts;
use OrillaCart\Catalog\Application\AttributeNames;
use OrillaCart\Catalog\Application\AttributeTexts;
use OrillaCart\Catalog\Application\AttributeTranslations;
use OrillaCart\Catalog\Application\DownloadService;
use OrillaCart\Catalog\Application\LowStock;
use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Catalog\Application\OptionTranslations;
use OrillaCart\Catalog\Application\PriceHistory;
use OrillaCart\Catalog\Application\PriceResolver;
use OrillaCart\Catalog\Application\PriceRules;
use OrillaCart\Catalog\Application\ProductAttributePackages;
use OrillaCart\Catalog\Application\ProductCustoms;
use OrillaCart\Catalog\Application\ProductFinder;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Catalog\Application\ProductSafety;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Application\ShopCatalog;
use OrillaCart\Catalog\Application\StockItemNames;
use OrillaCart\Catalog\Domain\Event\DownloadRemoved;
use OrillaCart\Catalog\Domain\Event\ProductChanged;
use OrillaCart\Catalog\Infrastructure\Events\ConvertMeasures as ConvertProductMeasures;
use OrillaCart\Catalog\Infrastructure\Events\RecordPriceChanges;
use OrillaCart\Checkout\Application\AddressChecks;
use OrillaCart\Checkout\Application\AddressRules;
use OrillaCart\Checkout\Application\CheckoutAccounts;
use OrillaCart\Checkout\Application\CheckoutCart;
use OrillaCart\Checkout\Application\CheckoutCodes;
use OrillaCart\Checkout\Application\CheckoutEstimates;
use OrillaCart\Checkout\Application\CheckoutFields;
use OrillaCart\Checkout\Application\CheckoutPayment;
use OrillaCart\Checkout\Application\CheckoutQuestions;
use OrillaCart\Checkout\Application\CheckoutShipping;
use OrillaCart\Checkout\Application\CheckoutSummary;
use OrillaCart\Checkout\Application\EmailConfirmations;
use OrillaCart\Checkout\Application\ExtensionPriceChanges;
use OrillaCart\Checkout\Application\GiftCardPlans;
use OrillaCart\Checkout\Application\GivenItems;
use OrillaCart\Checkout\Application\ManualOrders;
use OrillaCart\Checkout\Application\MinimumOrder;
use OrillaCart\Checkout\Application\NewOrders;
use OrillaCart\Checkout\Application\OrderChecks;
use OrillaCart\Checkout\Application\OrderEditing;
use OrillaCart\Checkout\Application\OrderFees;
use OrillaCart\Checkout\Application\OrderPaymentStart;
use OrillaCart\Checkout\Application\OrderPlacement;
use OrillaCart\Checkout\Application\OrderPricing;
use OrillaCart\Checkout\Application\OrderRecording;
use OrillaCart\Checkout\Application\PayNow;
use OrillaCart\Checkout\Application\PlacedAddresses;
use OrillaCart\Checkout\Application\PricedOrderLines;
use OrillaCart\Checkout\Application\PromotionProgress;
use OrillaCart\Checkout\Application\Reorder;
use OrillaCart\Checkout\Application\SeenPrices;
use OrillaCart\Checkout\Application\ShownPrices;
use OrillaCart\Checkout\Application\SummaryPrices;
use OrillaCart\Checkout\Application\UnpaidOrderLimit;
use OrillaCart\Checkout\Infrastructure\Events\KeepGivenItems;
use OrillaCart\Coupons\Application\CouponOrders;
use OrillaCart\Coupons\Application\CouponPackages;
use OrillaCart\Coupons\Application\CouponService;
use OrillaCart\Coupons\Application\CouponsOfClosedOrders;
use OrillaCart\Coupons\Application\CouponTranslations;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\EarnedItems;
use OrillaCart\Coupons\Application\Promotions;
use OrillaCart\Coupons\Infrastructure\Events\ForgetErasedCustomers as ForgetErasedRedemptions;
use OrillaCart\Coupons\Infrastructure\Events\ReleaseCouponUses;
use OrillaCart\Customers\Application\CustomerGroups;
use OrillaCart\Customers\Application\CustomerNotes;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Customers\Domain\Event\CustomerDeleted;
use OrillaCart\Customers\Domain\Event\CustomerErased;
use OrillaCart\Customers\Domain\Event\PersonErased;
use OrillaCart\Customers\Infrastructure\GroupsOfShoppers;
use OrillaCart\Customers\Infrastructure\TaggedPersonalDataSources;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Forms\Application\FormPackages;
use OrillaCart\Forms\Application\FormService;
use OrillaCart\Forms\Application\FormTexts;
use OrillaCart\Forms\Application\FormTranslations;
use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Forms\Application\ShopForms;
use OrillaCart\Forms\Infrastructure\Privacy\ForgetErasedUploads;
use OrillaCart\Forms\Infrastructure\SafeUploadInspector;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\GiftCards\Application\CardsOfClosedOrders;
use OrillaCart\GiftCards\Application\CardsOfDeletedOrders;
use OrillaCart\GiftCards\Application\GiftCardPayments;
use OrillaCart\GiftCards\Application\GiftCardPersonalData;
use OrillaCart\GiftCards\Application\GiftCardProducts;
use OrillaCart\GiftCards\Application\GiftCardSales;
use OrillaCart\GiftCards\Application\GiftCardService;
use OrillaCart\GiftCards\Application\GiftCardsPaidOnWord;
use OrillaCart\GiftCards\Infrastructure\Events\ForgetErasedRecipients;
use OrillaCart\GiftCards\Infrastructure\Events\GiftCardsWithOrders;
use OrillaCart\Inventory\Application\StockroomService;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Invoicing\Application\EInvoices;
use OrillaCart\Invoicing\Application\InvoiceAttachments;
use OrillaCart\Invoicing\Application\InvoiceKeys;
use OrillaCart\Invoicing\Application\InvoiceNumbers;
use OrillaCart\Invoicing\Application\Invoices;
use OrillaCart\Invoicing\Application\SendEInvoices;
use OrillaCart\Invoicing\Infrastructure\Events\IssueInvoices;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Newsletter\Application\SyncSubscriber;
use OrillaCart\Notifications\Application\AddOnEmailParts;
use OrillaCart\Notifications\Application\CartReminders;
use OrillaCart\Notifications\Application\EditableEmails;
use OrillaCart\Notifications\Application\EmailComposer;
use OrillaCart\Notifications\Application\EmailFields;
use OrillaCart\Notifications\Application\EmailLookTranslations;
use OrillaCart\Notifications\Application\EmailPreviews;
use OrillaCart\Notifications\Application\EmailTranslations;
use OrillaCart\Notifications\Application\EmailWording;
use OrillaCart\Notifications\Application\EmailWriter;
use OrillaCart\Notifications\Application\OrderEmails;
use OrillaCart\Notifications\Application\SendCartReminder;
use OrillaCart\Notifications\Application\SendNewsletterConfirmation;
use OrillaCart\Notifications\Application\SendOrderEmails;
use OrillaCart\Notifications\Application\WithdrawalEmails;
use OrillaCart\Notifications\Infrastructure\Events\AcknowledgeWithdrawal;
use OrillaCart\Notifications\Infrastructure\Events\EmailAboutOrders;
use OrillaCart\Ordering\Application\Downloads;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Ordering\Application\OrderChanges;
use OrillaCart\Ordering\Application\OrderChargeTaxGroups;
use OrillaCart\Ordering\Application\OrderCustomers;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderRefunds;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Application\ReceiptLinks;
use OrillaCart\Ordering\Domain\Event\OrderAnonymised;
use OrillaCart\Ordering\Domain\Event\OrderDeleted;
use OrillaCart\Ordering\Domain\Event\OrderDeleting;
use OrillaCart\Ordering\Domain\Event\OrderMarkingPaid;
use OrillaCart\Ordering\Domain\Event\OrderNeedsAttention;
use OrillaCart\Ordering\Domain\Event\OrderNoteAdded;
use OrillaCart\Ordering\Domain\Event\OrderPaid;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\Event\OrderReaddressing;
use OrillaCart\Ordering\Domain\Event\OrderRefunded;
use OrillaCart\Ordering\Domain\Event\OrderRepricing;
use OrillaCart\Ordering\Domain\Event\OrderStatusChanged;
use OrillaCart\Ordering\Infrastructure\Events\ForgetDeletedCustomers;
use OrillaCart\Ordering\Infrastructure\Events\ForgetRemovedDownloads;
use OrillaCart\Ordering\Infrastructure\Events\KeepOrderUploads;
use OrillaCart\Payment\Application\Gateway\BankTransfer;
use OrillaCart\Payment\Application\Gateway\CashOnDelivery;
use OrillaCart\Payment\Application\Gateway\Cheque;
use OrillaCart\Payment\Application\Gateways;
use OrillaCart\Payment\Application\GiveBackLatePayments;
use OrillaCart\Payment\Application\PaymentMethodPackages;
use OrillaCart\Payment\Application\PaymentMethodService;
use OrillaCart\Payment\Application\PaymentMethodTranslations;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Payment\Application\PaymentOutcomes;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Payment\Application\PaymentWords;
use OrillaCart\Payment\Application\PayPal\PayPalGateway;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Payment\Application\Stripe\StripeGateway;
use OrillaCart\Payment\Domain\Event\PaymentCancelled;
use OrillaCart\Payment\Domain\Event\PaymentCompleted;
use OrillaCart\Payment\Domain\Event\PaymentFailed;
use OrillaCart\Payment\Domain\Event\PaymentHeld;
use OrillaCart\Payment\Domain\Event\PaymentInQuestion;
use OrillaCart\Payment\Infrastructure\Events\FlagOrdersInQuestion;
use OrillaCart\Payment\Infrastructure\Events\ForgetErasedRefunds;
use OrillaCart\Payment\Infrastructure\Events\OrdersWithPayments;
use OrillaCart\Payment\Infrastructure\Events\SettleOrdersByPayment;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\Twig\EmailTwig;
use OrillaCart\Platform\Twig\ShopExtension;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Platform\Twig\TwigRenderer;
use OrillaCart\Records\Application\PluginStores;
use OrillaCart\Records\Application\RecordFields;
use OrillaCart\Records\Application\RecordFieldWriting;
use OrillaCart\Returns\Application\ItemRefunds;
use OrillaCart\Returns\Application\ReturnAmounts;
use OrillaCart\Returns\Application\ReturnedOrders;
use OrillaCart\Returns\Application\Returns;
use OrillaCart\Returns\Application\SendWithdrawalAcknowledgements;
use OrillaCart\Returns\Domain\Event\WithdrawalDeclared;
use OrillaCart\Search\Application\SearchFilterTranslations;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\LegalSettingsService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Application\ShopOpening;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shared\Extension\FoundIds;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Shipping\Application\CarrierPackages;
use OrillaCart\Shipping\Application\CarrierService;
use OrillaCart\Shipping\Application\CarrierTranslations;
use OrillaCart\Shipping\Application\Consignments;
use OrillaCart\Shipping\Application\CustomsContents;
use OrillaCart\Shipping\Application\DeliveryDays;
use OrillaCart\Shipping\Application\RateTranslations;
use OrillaCart\Shipping\Application\ShipmentNumbers;
use OrillaCart\Shipping\Application\ShipmentTracking;
use OrillaCart\Shipping\Application\ShippingClassService;
use OrillaCart\Shipping\Application\ShippingMethods;
use OrillaCart\Shipping\Application\ShippingQuotes;
use OrillaCart\Shipping\Application\ShippingTaxGroups;
use OrillaCart\Shipping\Application\ShippingTexts;
use OrillaCart\Shipping\Application\TrackConsignments;
use OrillaCart\Shipping\Domain\Event\ConsignmentBooked;
use OrillaCart\Shipping\Domain\Event\OrderReadyForPickup;
use OrillaCart\Shipping\Domain\Event\ShippingClassDeleted;
use OrillaCart\Shipping\Infrastructure\Events\ConvertMeasures as ConvertRateMeasures;
use OrillaCart\Shipping\Infrastructure\Events\ForgetDeletedShippingClass;
use OrillaCart\Shipping\Infrastructure\Events\HoldDeliverySlots;
use OrillaCart\Shipping\Infrastructure\Events\KeepShippedOrders;
use OrillaCart\Tax\Application\GoodsOrigin;
use OrillaCart\Tax\Application\ImportSchemes;
use OrillaCart\Tax\Application\ProductTaxGroups;
use OrillaCart\Tax\Application\TaxCalculator;
use OrillaCart\Tax\Application\TaxExemptions;
use OrillaCart\Tax\Application\TaxGroupService;
use OrillaCart\Tax\Application\TaxRatesCsv;
use OrillaCart\Tax\Application\TaxServices;
use OrillaCart\Tax\Application\VatNumbers;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tax\Infrastructure\TaggedTaxGroupUses;
use OrillaCart\Tests\Fixtures\Cart\FakeCartLinks;
use OrillaCart\Tests\Fixtures\Cart\InMemoryAbandonedCartRepository;
use OrillaCart\Tests\Fixtures\Cart\InMemoryCartRepository;
use OrillaCart\Tests\Fixtures\Catalog\CatalogIds;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryAttributeSetRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryMakerRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryPriceHistory;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryPriceRuleRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemorySafetyPosts;
use OrillaCart\Tests\Fixtures\Coupons\InMemoryCouponRepository;
use OrillaCart\Tests\Fixtures\Coupons\InMemoryRedemptionRepository;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerGroupRepository;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerNotes;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerSettingsRepository;
use OrillaCart\Tests\Fixtures\Customers\InMemoryPendingAccounts;
use OrillaCart\Tests\Fixtures\Customers\RecordingAccountMail;
use OrillaCart\Tests\Fixtures\Extension\MemoryClosedFailures;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Forms\InMemoryFormRepository;
use OrillaCart\Tests\Fixtures\Forms\InMemoryFormUploadRepository;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\GiftCards\InMemoryGiftCards;
use OrillaCart\Tests\Fixtures\GiftCards\MemoryGiftCardSettings;
use OrillaCart\Tests\Fixtures\GiftCards\SentGiftCards;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockLevelRepository;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockMovements;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockroomRepository;
use OrillaCart\Tests\Fixtures\Invoicing\FakeInvoiceLinks;
use OrillaCart\Tests\Fixtures\Invoicing\FakeInvoicePdfs;
use OrillaCart\Tests\Fixtures\Invoicing\InMemoryInvoices;
use OrillaCart\Tests\Fixtures\Invoicing\MemoryInvoiceSettings;
use OrillaCart\Tests\Fixtures\Invoicing\SofiaCalendar;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Newsletter\InMemoryNewsletterSettings;
use OrillaCart\Tests\Fixtures\Newsletter\InMemorySubscribers;
use OrillaCart\Tests\Fixtures\Newsletter\RecordingConfirmations;
use OrillaCart\Tests\Fixtures\Notifications\FakeSite;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEditedEmails;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailLook;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailSettingsRepository;
use OrillaCart\Tests\Fixtures\Notifications\InMemorySentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;
use OrillaCart\Tests\Fixtures\Ordering\FakeOrderLinks;
use OrillaCart\Tests\Fixtures\Ordering\InMemoryDownloadGrantRepository;
use OrillaCart\Tests\Fixtures\Ordering\InMemoryOrderRepository;
use OrillaCart\Tests\Fixtures\Ordering\ListedOrderLookups;
use OrillaCart\Tests\Fixtures\Payment\FakePaymentUrls;
use OrillaCart\Tests\Fixtures\Payment\FakePayPalApi;
use OrillaCart\Tests\Fixtures\Payment\FakeStripeApi;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Payment\InMemoryNotifiedEvents;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentForms;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentMethodRepository;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentRepository;
use OrillaCart\Tests\Fixtures\Payment\InMemoryRefundRepository;
use OrillaCart\Tests\Fixtures\Records\InMemoryObjectStore;
use OrillaCart\Tests\Fixtures\Returns\InMemoryReturnRepository;
use OrillaCart\Tests\Fixtures\Settings\ChosenCurrency;
use OrillaCart\Tests\Fixtures\Settings\InMemoryLegalPageFaults;
use OrillaCart\Tests\Fixtures\Settings\InMemoryLegalSettings;
use OrillaCart\Tests\Fixtures\Settings\InMemoryOpening;
use OrillaCart\Tests\Fixtures\Settings\InMemorySettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\MemoryCurrencySettings;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use OrillaCart\Tests\Fixtures\Shared\FixedUserNames;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryCarrierRepository;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryConsignmentRepository;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryDeliveryBookings;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryShippingClassRepository;
use OrillaCart\Tests\Fixtures\Shipping\MemoryRateCache;
use OrillaCart\Tests\Fixtures\Tax\FakeVatRegistry;
use OrillaCart\Tests\Fixtures\Tax\InMemoryImportRegistrations;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxExemptionRepository;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxGroupRepository;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxSettingsRepository;
use OrillaCart\Tests\Fixtures\Tax\MemoryTaxQuoteCache;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;
use OrillaCart\Tests\Fixtures\Translations\InMemoryTranslations;
use OrillaCart\Tests\Fixtures\View\FakeOwnSites;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\SyncTranslationPackages;
use OrillaCart\Translations\Application\TranslationPackages;
use OrillaCart\Translations\Application\TranslationPackageSource;
use OrillaCart\Translations\Infrastructure\TaggedTranslationPackageSources;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * A whole shop in memory, wired as the container wires it: catalog, stock, tax, shipping, payments, cart,
 * checkout and orders. Payment events reach the orders as they do in the plugin.
 */
final class TestShop
{
    public readonly MockClock $clock;
    public readonly CountingRateLimiter $rateLimiter;
    public readonly InMemoryGiftCards $giftCardRecords;
    public readonly MemoryCurrencySettings $currencySettings;
    public readonly ChosenCurrency $chosenCurrency;
    public readonly Currencies $currencies;
    public readonly MemoryGiftCardSettings $giftCardSettings;
    public readonly SentGiftCards $giftCardMail;
    public readonly GiftCardService $giftCards;
    public readonly GiftCardPayments $giftCardPayments;
    public readonly DeliveryDays $deliveryDays;
    public readonly InMemoryDeliveryBookings $deliveryBookings;
    public readonly AddressChecks $addressChecks;
    public readonly Returns $returns;
    public readonly ItemRefunds $itemRefunds;
    public readonly \OrillaCart\Returns\Application\WithdrawalRequests $withdrawals;
    public readonly EmailConfirmations $emailConfirmations;
    public readonly Reorder $reorder;
    public readonly InMemoryCustomerNotes $customerNoteRecords;
    public readonly CustomerNotes $customerNotes;
    public readonly Newsletter $newsletter;
    public readonly InMemorySubscribers $subscribers;
    public readonly InMemoryNewsletterSettings $newsletterSettings;
    public readonly ExtensionFailures $failures;
    public readonly MemoryClosedFailures $closedFailures;
    public readonly InMemoryProductContent $content;
    public readonly InMemoryProductRepository $productRecords;
    public readonly ProductService $products;
    public readonly ShopCatalog $catalog;
    /** Polylang or WPML in memory: no languages until a test gives some. */
    public readonly FakeContentLanguages $contentLanguages;
    public readonly ProductTranslations $productTranslations;
    public readonly InMemoryTranslations $translationRecords;
    /** The request's locale, which a test may change. */
    public readonly FakeLanguages $languageOfRequest;
    public readonly ContentTranslations $contentTranslations;
    /** WPML's string packages, off until a test turns it on. */
    public readonly FakeTranslationService $translationService;
    public readonly TranslationPackages $translationPackages;
    /** @var \ArrayObject<int, TranslationPackageSource> */
    public readonly \ArrayObject $packageSources;
    public readonly ShippingTexts $shippingTexts;
    public readonly ShippingQuotes $shippingQuotes;
    public readonly AttributeNames $attributeNames;
    public readonly AttributeTexts $attributeTexts;
    public readonly ProductFinder $productFinder;
    public readonly StockService $stock;
    public readonly InMemoryStockMovements $stockMovements;
    public readonly StockroomService $stockrooms;
    public readonly TaxGroupService $taxGroups;
    public readonly InMemoryTaxSettingsRepository $taxSettings;
    public readonly ShownPrices $shownPrices;
    public readonly InMemorySettingsRepository $settings;
    public readonly CarrierService $carriers;
    public readonly SettingsService $settingsService;
    /** Who changes the settings. */
    public readonly FakeAuthorization $settingsBy;
    public readonly MemoryRateCache $rateCache;
    public readonly InMemoryConsignmentRepository $consignmentRecords;
    public readonly Consignments $consignments;
    public readonly ShippingClassService $shippingClasses;
    public readonly PaymentMethodService $paymentMethods;
    public readonly InMemoryPaymentMethodRepository $paymentMethodRecords;
    public readonly InMemoryPaymentRepository $paymentRecords;
    public readonly FakePayPalApi $payPalApi;
    public readonly FakeStripeApi $stripeApi;
    public readonly LegalSettingsService $legal;
    public readonly ShopOpening $opening;
    public readonly FakeAuthorization $visitor;
    /** The member of staff looking at the reports: a full manager's rights over reports and customers. */
    public readonly FakeAuthorization $staff;
    public readonly InMemoryLegalSettings $legalRecords;
    public readonly InMemoryLegalPageFaults $legalPageFaults;
    public readonly PaymentOutcomes $outcomes;
    public readonly InMemoryPriceRuleRepository $priceRuleRecords;
    public readonly InMemoryCustomerGroupRepository $customerGroupRecords;
    public readonly PriceRules $priceRules;
    public readonly InMemoryMakerRepository $makerRecords;
    public readonly Makers $makers;
    public readonly ProductSafety $productSafety;
    public readonly ProductCustoms $productCustoms;
    public readonly InMemorySafetyPosts $safetyPosts;
    public readonly ProductQuotes $quotes;
    public readonly CustomerGroups $customerGroups;
    public readonly CouponService $coupons;
    public readonly Discounts $discounts;
    public readonly Promotions $promotions;
    public readonly PromotionProgress $promotionProgress;
    public readonly InMemoryCouponRepository $couponRecords;
    public readonly InMemoryRedemptionRepository $redemptions;
    public readonly Refunds $refunds;
    public readonly InMemoryRefundRepository $refundRecords;
    public readonly CartChanges $cartChanges;
    public readonly CartAdding $cartAdding;
    public readonly CartLineChanges $cartLines;
    public readonly CartReads $cartReads;
    public readonly CartCodes $cartCodes;
    public readonly CartPlacing $cartPlacing;
    public readonly CartClearing $cartClearing;
    public readonly CartJoins $cartJoins;
    public readonly CartContacts $cartContacts;
    public readonly CartRetention $cartRetention;
    public readonly ProductChoices $productChoices;
    public readonly InMemoryCartRepository $cartRecords;
    public readonly InMemoryAbandonedCartRepository $abandonedCartRecords;
    public readonly AbandonedCarts $abandonedCarts;
    public readonly CartReminders $cartReminders;
    public readonly InMemoryOrderRepository $orderRecords;
    public readonly OrderService $orders;
    public readonly OrderPayments $orderPayments;
    public readonly OrderRefunds $orderRefunds;
    public readonly ListedOrderLookups $orderLookups;
    public readonly InMemoryReturnRepository $returnRecords;
    public readonly CheckoutSummary $checkoutSummary;
    public readonly OrderPlacement $placement;
    public readonly CheckoutCart $checkoutCart;
    public readonly CheckoutEstimates $checkoutEstimates;
    public readonly CheckoutCodes $checkoutCodes;
    public readonly PayNow $payNow;
    public readonly FakeShopperLocks $shopperLocks;
    public readonly PriceHistory $priceHistory;
    public readonly InMemoryPriceHistory $pricePoints;
    public readonly FakeVatRegistry $vies;
    public readonly TwigRenderer $templates;
    /** @var array<string, array<string, string>> the plugin's words in other languages, by locale and English */
    public array $words = [];
    public readonly InMemoryEditedEmails $editedEmails;
    public readonly InMemoryEmailLook $emailLook;
    public readonly EmailPreviews $emailPreviews;
    public readonly EmailWording $emailWording;
    public readonly EmailFields $emailFields;
    public readonly AddOnEmailParts $addOnEmailParts;
    public readonly EditableEmails $editableEmails;
    public readonly EmailComposer $emailComposer;
    /** What add-ons keep, for the values their fields give the emails. */
    public readonly InMemoryObjectStore $recordFields;
    public readonly Invoices $invoices;
    public readonly InMemoryInvoices $invoiceRecords;
    public readonly MemoryInvoiceSettings $invoiceSettings;
    public readonly FakeInvoicePdfs $invoicePdfs;
    public readonly OrderPricing $pricing;
    public readonly OrderEditing $editing;
    public readonly ManualOrders $manualOrders;
    public readonly ImmediateTransactions $transactions;
    public readonly MemoryLogger $logger;
    /** What add-ons registered: tests add price adjusters, cart rules, checkout fields and order actions. */
    public readonly FixedExtensions $extensions;
    public readonly EInvoices $eInvoices;
    public readonly SendEInvoices $sendEInvoices;
    public readonly InvoiceAttachments $invoiceAttachments;
    public readonly EventDispatcher $events;
    public readonly GivenItems $givenItems;
    public readonly SentMail $mail;
    public readonly InMemoryEmailSettingsRepository $emailSettings;
    public readonly EmailWriter $writer;
    public readonly OrderEmails $emails;
    public readonly TestJobs $jobs;
    public readonly InMemorySentEmails $sentEmails;
    private readonly \OrillaCart\Notifications\Application\MailedOnce $mailedOnce;
    public readonly InMemoryAccounts $accounts;
    public readonly TaxExemptions $taxExemptions;
    public readonly TaxServices $taxServices;
    public readonly MemoryTaxQuoteCache $taxQuotes;
    public readonly InMemoryTaxGroupRepository $taxGroupRecords;
    public readonly TaxRatesCsv $taxRatesCsv;
    public readonly TaxCalculator $taxCalculator;
    public readonly ImportSchemes $importSchemes;
    public readonly InMemoryPendingAccounts $pendingAccounts;
    public readonly RecordingAccountMail $accountMail;
    public readonly PaymentOptions $paymentOptions;
    public readonly FakeLanguages $languages;
    public readonly ReceiptLinks $receipts;
    public readonly InvoiceKeys $invoiceKeys;
    public readonly Signatures $signatures;
    public readonly InMemoryNotifiedEvents $notifiedEvents;
    public readonly FakePaymentUrls $paymentUrls;
    public readonly InMemoryPaymentForms $paymentForms;
    public readonly FakeSite $site;
    public readonly InMemoryCustomerSettingsRepository $customerSettings;
    public readonly CustomerService $customers;
    public readonly OrderCustomers $orderCustomers;
    public readonly PersonalData $personalData;
    public readonly TemporaryPrivateFiles $files;
    public readonly DownloadService $downloadFiles;
    public readonly Downloads $downloads;
    public readonly InMemoryFormRepository $formRecords;
    public readonly InMemoryFormUploadRepository $uploadRecords;
    public readonly FormService $forms;
    public readonly ShopForms $shopForms;
    public readonly FieldAnswers $fieldAnswers;
    public readonly FormUploads $uploads;
    public readonly PersonalDataErasers $erasers;

    /**
     * @param list<ShippingMethod> $shippingMethods as add-ons would register them
     * @param list<PaymentGateway>  $gateways        as add-ons would register them
     */
    public function __construct(string $now = '2026-10-17 12:00:00 UTC', array $shippingMethods = [], array $gateways = [])
    {
        $this->clock = new MockClock($now);
        $this->jobs = new TestJobs($this->clock);
        $this->jobs->immediate = true;
        $this->transactions = new ImmediateTransactions();
        $this->jobs->transactions = $this->transactions;
        $this->orderRecords = new InMemoryOrderRepository($this->transactions);
        $this->events = new EventDispatcher();
        $this->logger = new MemoryLogger();
        $geography = new GeographyService(new InMemoryCountryRepository());
        $this->languages = new FakeLanguages();
        $this->settings = new InMemorySettingsRepository(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG'));
        // The shop's own tests act as its full manager; set another to see what that one is refused.
        $this->settingsService = $settings = new SettingsService($this->settings, $this->events, $geography, $this->transactions, $this->settingsBy = new FakeAuthorization(true, [Capability::MANAGE_SHOP], 1));
        $this->formRecords = new InMemoryFormRepository();
        $this->formRecords->transactions = $this->transactions;
        $this->uploadRecords = new InMemoryFormUploadRepository();
        $this->uploadRecords->transactions = $this->transactions;
        $this->fieldAnswers = new FieldAnswers($this->uploadRecords);

        $this->taxGroupRecords = $taxGroupRecords = new InMemoryTaxGroupRepository();
        $taxGroupRecords->transactions = $this->transactions;
        $this->taxSettings = new InMemoryTaxSettingsRepository(new TaxSettings(TaxBasis::ShippingAddress, null));
        $carrierRecords = new InMemoryCarrierRepository();
        $carrierRecords->transactions = $this->transactions;
        $ids = new CatalogIds();
        $this->productRecords = $productRecords = new InMemoryProductRepository($ids);
        $productRecords->transactions = $this->transactions;
        $this->taxGroups = new TaxGroupService($taxGroupRecords, $this->taxSettings, $geography, $this->events, $this->transactions, new TaggedTaxGroupUses([new ProductTaxGroups($productRecords), new ShippingTaxGroups($carrierRecords), new OrderChargeTaxGroups($this->orderRecords)]));
        $this->taxRatesCsv = new TaxRatesCsv($taxGroupRecords, $geography, $this->events, $this->transactions);
        $this->accounts = new InMemoryAccounts();
        $exemptionRecords = new InMemoryTaxExemptionRepository();
        $exemptionRecords->transactions = $this->transactions;
        $this->taxExemptions = new TaxExemptions($exemptionRecords, $this->accounts, $this->clock, new SofiaCalendar(), $this->transactions);
        $this->taxCalculator = $taxes = new TaxCalculator($taxGroupRecords, $this->taxSettings, $settings, $geography, $this->taxExemptions);

        $classRecords = new InMemoryShippingClassRepository();
        $classRecords->transactions = $this->transactions;
        $this->payPalApi = new FakePayPalApi();
        $this->stripeApi = new FakeStripeApi($this->clock);
        $this->signatures = new Signatures('test secret');
        $this->paymentUrls = $urls = new FakePaymentUrls($this->signatures, $this->clock);
        $this->rateLimiter = new CountingRateLimiter();
        $this->extensions = $extensions = new FixedExtensions([new CashOnDelivery(), new BankTransfer(), new Cheque(), new StripeGateway($this->stripeApi, $this->clock, new \OrillaCart\Tests\Fixtures\Payment\InMemoryStripeAccounts(), $this->transactions), new PayPalGateway($this->payPalApi, $urls, $this->rateLimiter, $this->clock, $this->logger), ...$gateways], $shippingMethods);
        $shippingMethodList = new ShippingMethods($extensions);
        $this->rateCache = new MemoryRateCache();
        $this->content = new InMemoryProductContent();
        $this->contentLanguages = new FakeContentLanguages([]);
        $this->contentLanguages->follows = $this->languages;
        $this->productTranslations = new ProductTranslations($this->contentLanguages, $productRecords, $this->content);
        $this->translationRecords = new InMemoryTranslations()->add(new AttributeTranslations(), new OptionTranslations(), new CarrierTranslations(), new RateTranslations(), new PaymentMethodTranslations(), new FormTranslations(), new SearchFilterTranslations(), new CouponTranslations(), new EmailTranslations(), new EmailLookTranslations());
        $this->translationRecords->transactions = $this->transactions;
        // One locale, as WordPress has: the request's, an email's, an order edited in its customer's language.
        $this->languageOfRequest = $this->languages;
        $this->contentTranslations = new ContentTranslations($this->translationRecords, $this->translationRecords, $this->contentLanguages, $this->languageOfRequest);
        $this->packageSources = new \ArrayObject();
        $this->translationService = new FakeTranslationService();
        $this->translationPackages = new TranslationPackages(new TaggedTranslationPackageSources($this->packageSources, $this->extensions), $this->translationService, $this->contentTranslations, $this->transactions, $this->jobs->jobs);
        $this->jobs->with(new SyncTranslationPackages($this->translationPackages, $this->jobs->jobs, $this->clock));
        $this->shippingTexts = new ShippingTexts($this->contentTranslations);
        $formTexts = new FormTexts($this->contentTranslations);
        $this->shopForms = new ShopForms($this->formRecords, $this->fieldAnswers, $formTexts);
        $this->carriers = new CarrierService($carrierRecords, $geography, $this->taxGroups, $classRecords, $shippingMethodList, $this->shippingTexts, $this->transactions, $this->translationPackages);
        $this->packageSources->append(new CarrierPackages($carrierRecords));
        $this->shippingClasses = new ShippingClassService($classRecords, $carrierRecords, $this->events, $this->transactions);

        $this->events->addListener(ShippingClassDeleted::class, new ForgetDeletedShippingClass($productRecords)(...));
        $this->attributeNames = new AttributeNames($this->contentTranslations);
        $this->forms = new FormService($this->formRecords, $this->productTranslations, $formTexts, $this->transactions, $this->translationPackages);
        $this->packageSources->append(new FormPackages($this->formRecords));
        $setRecords = new InMemoryAttributeSetRepository($ids);
        $setRecords->transactions = $this->transactions;
        $setRecords->products = $productRecords;
        $productRecords->sets = $setRecords;
        $this->products = new ProductService($productRecords, $setRecords, $this->content, $this->taxGroups, $this->shippingClasses, $this->events, $this->productTranslations, $this->attributeTexts = new AttributeTexts($this->contentTranslations), $this->transactions, $this->translationPackages, $this->clock, $this->makers = new Makers($this->makerRecords = new InMemoryMakerRepository($this->transactions), $productRecords, $geography, $this->transactions), $geography);
        $this->productSafety = new ProductSafety($productRecords, $this->makerRecords, $this->content, $this->makers, $this->safetyPosts = new InMemorySafetyPosts($this->content), $this->productTranslations);
        $this->packageSources->append(new ProductAttributePackages($productRecords, $this->content));
        $this->events->addListener(SettingsChanged::class, new ConvertProductMeasures($this->products)(...));
        $this->events->addListener(SettingsChanged::class, new ConvertRateMeasures($this->carriers)(...));
        $stockroomRecords = new InMemoryStockroomRepository();
        $stockroomRecords->transactions = $this->transactions;
        $levelRecords = new InMemoryStockLevelRepository($this->transactions);
        $this->stockrooms = new StockroomService($stockroomRecords, $levelRecords, $this->events, $this->transactions);
        $this->stock = new StockService($levelRecords, $stockroomRecords, $this->events, $this->clock, $this->stockMovements = new InMemoryStockMovements());
        $this->priceRuleRecords = new InMemoryPriceRuleRepository($this->transactions);
        $this->customerGroupRecords = new InMemoryCustomerGroupRepository();
        $prices = new PriceResolver($this->priceRuleRecords, new GroupsOfShoppers($this->customerGroupRecords), $this->clock, $extensions, $settings, $this->logger, $this->failures = new ExtensionFailures($this->closedFailures = new MemoryClosedFailures($this->clock)));
        $this->priceRules = new PriceRules($this->priceRuleRecords, $this->events, $this->productTranslations, $this->content, $this->transactions, new SofiaCalendar());
        $quotes = new ProductQuotes($productRecords, $this->content, $this->stock, $this->clock, $settings, $prices, $this->productTranslations, $this->attributeNames);
        $this->quotes = $quotes;
        $this->priceHistory = new PriceHistory($this->pricePoints = new InMemoryPriceHistory($this->transactions), $this->clock, $this->transactions);
        $this->catalog = new ShopCatalog($productRecords, $this->content, $this->stock, $this->clock, $settings, $prices, $quotes, $this->priceHistory, $this->productTranslations, $this->attributeNames);
        $this->events->addListener(ProductChanged::class, new RecordPriceChanges($this->catalog, $this->priceHistory)(...));
        $this->productFinder = new ProductFinder($productRecords, $this->stock, new LowStock($productRecords, new StockItemNames($productRecords, $this->content), $this->stock, $this->stockrooms, $settings), $settings, $extensions, new FoundIds($this->logger), $this->clock, $this->productSafety, $this->productCustoms = new ProductCustoms($productRecords, $this->content, $this->safetyPosts, $this->productTranslations));

        $this->paymentMethodRecords = $methodRecords = new InMemoryPaymentMethodRepository();
        $methodRecords->transactions = $this->transactions;
        $this->paymentRecords = new InMemoryPaymentRepository($this->transactions);
        $gateways = new Gateways($extensions, new \Psr\Log\NullLogger());
        $this->paymentMethods = new PaymentMethodService($methodRecords, $gateways, $settings, $urls, $this->contentTranslations, $this->transactions, $this->translationPackages);
        $this->packageSources->append(new PaymentMethodPackages($methodRecords));
        $payments = new Payments($this->paymentRecords, $methodRecords, $gateways, $urls, $this->clock, $this->logger, $this->transactions, new GettextTranslations(), new ShopMoneyText($settings), $this->paymentForms = new InMemoryPaymentForms());

        $this->cartRecords = new InMemoryCartRepository($this->transactions);
        $this->abandonedCartRecords = new InMemoryAbandonedCartRepository($this->cartRecords);
        $this->currencySettings = new MemoryCurrencySettings();
        $this->chosenCurrency = new ChosenCurrency();
        $this->currencies = new Currencies($this->currencySettings, $settings, $this->chosenCurrency);
        $this->files = new TemporaryPrivateFiles();
        $this->uploads = new FormUploads($this->shopForms, $this->content, new SafeUploadInspector(), $this->files, $this->uploadRecords, $this->clock, $settings, $this->productTranslations, $this->transactions, $this->transactions);
        $cartViews = new CartViews($quotes, $settings, $extensions, $this->logger, $this->currencies, $this->shopForms, $this->content, $this->closedFailures);
        $addOnLines = new CartAddOnLines($quotes, $extensions, $settings, $this->logger, $this->clock);
        $cartRules = new CartRules($extensions, $quotes, $cartViews, $settings);
        $this->cartChanges = new CartChanges($this->cartRecords, $this->clock, $this->transactions, $this->uploads, $this->events, $addOnLines);
        $this->productChoices = new ProductChoices($this->shopForms, $this->content, $quotes, $this->productTranslations);
        $this->cartAdding = new CartAdding($this->cartChanges, $this->cartRecords, $this->productChoices, $cartRules, $addOnLines, $cartViews, $this->uploads, $settings, $this->clock);
        $this->cartLines = new CartLineChanges($this->cartChanges, $this->cartRecords, $quotes, $cartRules, $addOnLines, $cartViews, $this->clock);
        $this->cartReads = new CartReads($this->cartChanges, $this->cartRecords, $cartViews, $this->transactions);
        $this->cartCodes = new CartCodes($this->cartChanges, $this->cartRecords, $this->clock);
        $this->cartPlacing = new CartPlacing($this->cartChanges, $this->cartRecords, $this->uploads, $this->transactions, $this->events, $this->clock);
        $this->cartClearing = new CartClearing($this->cartChanges, $this->cartRecords, $this->abandonedCartRecords, $this->currencies, $this->clock);
        $this->cartJoins = new CartJoins($this->cartChanges, $this->cartRecords, $addOnLines, $this->uploads, $this->clock);
        $this->cartContacts = new CartContacts($this->cartChanges, $this->cartRecords, $this->clock);
        $this->cartRetention = new CartRetention($this->cartRecords, $this->clock, $this->transactions);
        $this->abandonedCarts = new AbandonedCarts($this->cartRecords, $this->abandonedCartRecords, $this->cartReads, $settings, $this->clock, $this->transactions, $this->staff = new FakeAuthorization(true, [Capability::VIEW_REPORTS, Capability::VIEW_CUSTOMERS, Capability::REFUNDS], 1), $this->accounts, $this->orderRecords);
        $this->receipts = new ReceiptLinks($this->signatures, $this->clock);
        $links = new FakeOrderLinks($this->receipts);
        $this->orderLookups = new ListedOrderLookups($this->extensions, $this->logger);
        $changes = new OrderChanges($this->orderRecords, $this->stock, $this->events, $this->clock, $links, $this->transactions);
        $this->orders = new OrderService($this->orderRecords, $this->stock, $this->events, $this->clock, $changes, $this->transactions, $this->receipts, $this->orderLookups, $this->erasers = new PersonalDataErasers([new ForgetErasedUploads($this->uploads)]), new SofiaCalendar(), $paidOnWord = new GiftCardsPaidOnWord(new GiftCardProducts($this->giftCardSettings = new MemoryGiftCardSettings()), $this->staff));
        $this->giftCardRecords = new InMemoryGiftCards($this->transactions);
        $closedCards = new CardsOfClosedOrders($this->giftCardRecords, $this->clock);
        /** @var \ArrayObject<int, GivenBackOnClosing> $givenBack */
        $givenBack = new \ArrayObject([$closedCards]);
        $this->orderPayments = new OrderPayments($changes, $this->orderRecords, $this->stock, $this->events, $this->clock, $givenBack);
        $this->orderRefunds = new OrderRefunds($changes, $this->orderRecords, $this->events, $this->clock, $settings);
        $this->refundRecords = new InMemoryRefundRepository($this->transactions);
        $this->giftCardMail = new SentGiftCards();
        $this->giftCardMail->transactions = $this->transactions;
        $this->giftCards = new GiftCardService($this->giftCardRecords, $this->giftCardSettings, $this->giftCardMail, $settings, $this->transactions, new FixedUserNames(), $this->clock, new SofiaCalendar(), $this->productTranslations);
        $this->refunds = new Refunds($this->refundRecords, $this->paymentRecords, $methodRecords, $gateways, $this->orders, $this->orderRefunds, $this->clock, $this->logger, $this->transactions, $this->giftCards, $this->events, $urls);
        $this->outcomes = new PaymentOutcomes($this->paymentRecords, $methodRecords, $gateways, $this->events, $this->clock, $this->logger, $this->refunds, $this->transactions, $links, $this->signatures, $this->notifiedEvents = new InMemoryNotifiedEvents(), $this->orderPayments);
        $this->downloadFiles = new DownloadService($productRecords, $this->files, $this->events, $this->productTranslations, $this->transactions);
        $grantRecords = new InMemoryDownloadGrantRepository($this->orderRecords);
        $grantRecords->transactions = $this->transactions;
        $this->downloads = new Downloads($grantRecords, $this->files, $links, $this->clock, $this->logger, $this->transactions, $this->transactions);
        $this->events->addListener(DownloadRemoved::class, new ForgetRemovedDownloads($this->downloads)(...));
        $this->customerSettings = new InMemoryCustomerSettingsRepository();
        $this->pendingAccounts = new InMemoryPendingAccounts();
        $this->accountMail = new RecordingAccountMail();
        $this->accountMail->transactions = $this->transactions;
        $this->subscribers = new InMemorySubscribers();
        $this->subscribers->transactions = $this->transactions;
        $this->newsletter = new Newsletter($this->subscribers, $this->newsletterSettings = new InMemoryNewsletterSettings(), $extensions, $this->jobs->jobs, $this->clock, $this->languages, $this->transactions, $this->events);
        $this->jobs->with(new SyncSubscriber($this->newsletter, $this->logger));
        $this->orderCustomers = new OrderCustomers($this->orders, $this->accounts, $settings);
        $this->customers = new CustomerService($this->accounts, $this->customerSettings, $this->orderCustomers, $this->customerGroupRecords, $this->events, $this->pendingAccounts, $this->accountMail, $this->accountMail, $this->clock, $this->customerNoteRecords = new InMemoryCustomerNotes(), $this->newsletter, $this->erasers, $this->transactions);
        $this->customerNotes = new CustomerNotes($this->customerNoteRecords, $this->accounts, new FixedUserNames(), $this->clock, $this->transactions);
        // As strict as their tables (PLAN 1194): a write outside one of the shop's transactions fails the test.
        foreach ([$this->stockMovements, $this->customerGroupRecords, $this->abandonedCartRecords, $this->notifiedEvents, $this->pendingAccounts, $this->customerNoteRecords] as $records) {
            $records->transactions = $this->transactions;
        }
        $this->events->addListener(CustomerDeleted::class, new ForgetDeletedCustomers($this->orders)(...));
        $this->events->addListener(OrderPlaced::class, new KeepOrderUploads($this->uploads, $this->orders)->placed(...));
        $forgetCarts = new ForgetDeletedCarts($this->cartRecords, $this->abandonedCarts, $this->uploads);
        $this->events->addListener(CustomerDeleted::class, $forgetCarts(...));
        $this->events->addListener(CustomerErased::class, $forgetCarts->erased(...));
        $this->events->addListener(PersonErased::class, $forgetCarts->personErased(...));
        $this->personalData = new PersonalData($this->orderCustomers, $this->customers, $this->customerNotes, $this->newsletter, $this->accounts, $this->catalog, $this->erasers, $this->transactions, $this->events, sources: new TaggedPersonalDataSources([new AbandonedCartPersonalData($this->abandonedCartRecords, $this->cartRecords), new GiftCardPersonalData($this->giftCardRecords)]));
        $this->customerGroups = new CustomerGroups($this->customerGroupRecords, $this->accounts, $this->transactions);
        $this->shippingQuotes = $shippingQuotes = new ShippingQuotes($carrierRecords, $classRecords, $shippingMethodList, $settings, $this->rateCache, $this->logger, $this->shippingTexts);
        $this->couponRecords = new InMemoryCouponRepository($this->transactions);
        $this->redemptions = new InMemoryRedemptionRepository($this->transactions);
        $forgetRecipients = new ForgetErasedRecipients($this->giftCards);
        $this->events->addListener(PersonErased::class, $forgetRecipients->personErased(...));
        $this->events->addListener(OrderAnonymised::class, $forgetRecipients->anonymised(...));
        $this->events->addListener(OrderAnonymised::class, new ForgetErasedRefunds($this->refundRecords, $this->transactions)->anonymised(...));
        $this->events->addListener(OrderAnonymised::class, new ForgetErasedRedemptions($this->redemptions)->anonymised(...));
        $this->coupons = new CouponService($this->couponRecords, $this->productTranslations, $this->contentTranslations, $this->transactions, $this->translationPackages, $this->content, new SofiaCalendar());
        $this->packageSources->append(new CouponPackages($this->couponRecords));
        $this->discounts = new Discounts($this->couponRecords, $this->redemptions, $this->orders, $this->clock, $this->contentTranslations, new GroupsOfShoppers($this->customerGroupRecords));
        $givenBack->append(new CouponsOfClosedOrders($this->couponRecords, $this->redemptions, $this->orders, $this->discounts));
        $this->promotions = new Promotions($this->couponRecords, $this->redemptions, $this->orders, $this->contentTranslations, $this->clock, new GroupsOfShoppers($this->customerGroupRecords));
        $releasing = new ReleaseCouponUses($this->discounts);
        $this->events->addListener(OrderStatusChanged::class, $releasing->statusChanged(...));
        $this->events->addListener(OrderDeleted::class, $releasing->deleted(...));
        $this->giftCardPayments = new GiftCardPayments($this->giftCardRecords, $this->orderPayments, $this->clock, new GettextTranslations(), $closedCards);
        $withGiftCards = new GiftCardsWithOrders($this->giftCardPayments, new GiftCardSales($this->giftCardRecords, $this->giftCardSettings, $this->orders, $this->giftCardMail, $this->transactions, $this->clock, $settings, new SofiaCalendar()), $this->orderPayments, new CardsOfDeletedOrders($this->giftCardRecords, $this->clock));
        $this->events->addListener(OrderStatusChanged::class, $withGiftCards->statusChanged(...));
        $this->events->addListener(OrderPaid::class, $withGiftCards->paid(...));
        $this->events->addListener(OrderRefunded::class, $withGiftCards->refunded(...));
        $this->events->addListener(OrderDeleting::class, $withGiftCards->deleting(...));
        $this->paymentOptions = $paymentOptions = new PaymentOptions($methodRecords, $gateways, $settings, new PaymentWords($this->contentTranslations));
        $fees = new OrderFees($paymentOptions, $extensions, $this->logger, $this->failures);
        $this->taxServices = new TaxServices($this->taxSettings, $extensions, $this->logger, $this->failures, $taxGroupRecords, $this->taxQuotes = new MemoryTaxQuoteCache($this->clock));
        $importRegistrations = new InMemoryImportRegistrations();
        $importRegistrations->transactions = $this->transactions;
        $this->importSchemes = new ImportSchemes($importRegistrations, $settings, $geography, $origin = new GoodsOrigin($settings, $geography));
        $vatNumbers = new VatNumbers($this->vies = new FakeVatRegistry($this->clock), $this->taxSettings, $settings, $geography, $origin);
        $this->pricing = new OrderPricing($quotes, $taxes, $shippingQuotes, $settings, $this->discounts, $fees, $this->currencies, $this->taxServices, $this->clock, $this->importSchemes, new SofiaCalendar(), $giftCardProducts = new GiftCardProducts($this->giftCardSettings), new ExtensionPriceChanges($extensions, $this->logger, $this->failures), $vatNumbers);
        $orderLines = new PricedOrderLines($this->stock, $this->shopForms);
        $checkoutFields = new CheckoutFields($extensions, $this->logger, $this->failures, $this->shopForms, $this->fieldAnswers, $this->closedFailures);
        $this->editing = new OrderEditing($this->orders, $this->pricing, $orderLines, $this->transactions, $shippingQuotes, $this->discounts, $this->languages, $checkoutFields);
        $this->manualOrders = new ManualOrders($this->pricing, $orderLines, $this->orders, $this->orderPayments, $paymentOptions, new AddressRules($settings, $geography), $this->customers, $settings, $this->transactions, $this->discounts, $this->failures, $this->languages, $vatNumbers, $checkoutFields, $paidOnWord);
        $this->shopperLocks = new FakeShopperLocks();
        $this->deliveryDays = new DeliveryDays($carrierRecords, $this->deliveryBookings = new InMemoryDeliveryBookings($this->transactions), new SofiaCalendar(), $this->clock);
        $this->addressChecks = new AddressChecks($extensions, $this->logger, $this->closedFailures);
        $this->shownPrices = new ShownPrices($taxes, $this->customers, $settings);
        $this->legal = new LegalSettingsService($this->legalRecords = new InMemoryLegalSettings(pages: [1, 2, 3, 4]), $this->legalPageFaults = new InMemoryLegalPageFaults());
        $this->opening = new ShopOpening(new InMemoryOpening(), $this->visitor = new FakeAuthorization());
        $this->givenItems = new GivenItems($this->cartReads, $this->cartCodes, $this->pricing, $quotes, $this->currencies, $this->discounts);
        $this->emailConfirmations = new EmailConfirmations($this->signatures, $this->jobs->jobs, $this->clock, new InMemoryConfirmedEmails($this->clock));
        $placingFields = new CheckoutFields($extensions, $this->logger, $this->failures, $this->shopForms, $this->fieldAnswers, $this->closedFailures);
        $minimum = new MinimumOrder($settings, $this->currencies);
        $giftCardPlans = new GiftCardPlans($this->giftCardPayments, $giftCardProducts);
        $this->checkoutCart = new CheckoutCart($this->cartReads, $this->cartChanges);
        $this->checkoutEstimates = new CheckoutEstimates($this->customers, $settings);
        $this->checkoutSummary = new CheckoutSummary($this->checkoutEstimates, new SummaryPrices($this->checkoutCart, $this->pricing, $vatNumbers, $this->givenItems, $this->currencies), $this->currencies, $checkoutPayment = new CheckoutPayment($giftCardPlans, $paymentOptions, $fees, $this->currencies), $checkoutShipping = new CheckoutShipping($this->pricing, $this->deliveryDays, $this->currencies), $this->shownPrices, new CheckoutQuestions($this->customers, $placingFields, $vatNumbers), $minimum);
        $this->placement = new OrderPlacement(
            $settings,
            $this->opening,
            $this->legal,
            $this->failures,
            $this->cartChanges,
            new OrderChecks($this->checkoutCart, new PlacedAddresses(new AddressRules($settings, $geography), $vatNumbers, $this->addressChecks), $this->currencies, new SeenPrices($this->pricing, $this->discounts, $this->givenItems, $minimum, $this->currencies, $this->logger), $this->failures, $minimum, $checkoutShipping, $checkoutPayment, $placingFields),
            new CheckoutAccounts($this->customers, $this->newsletter, $this->logger),
            new UnpaidOrderLimit($settings, $paymentOptions, $this->orders, new CallerKeys($this->signatures), $this->emailConfirmations, $this->shopperLocks, $this->languages),
            new NewOrders($orderLines, $this->pricing, $paymentOptions, $this->languages, $settings, $this->currencies),
            new OrderRecording($this->transactions, $this->cartPlacing, $this->orders, $this->discounts, $this->giftCardPayments, $this->orderPayments),
            new OrderPaymentStart($this->orders, $this->orderPayments, $links, $payments, $vatNumbers, $this->cartPlacing, $this->cartClearing, $this->transactions),
        );
        $this->checkoutCodes = new CheckoutCodes($this->cartCodes, $this->pricing, $this->giftCardPayments, $this->currencies, $this->checkoutCart, $this->checkoutSummary, $this->discounts);
        $this->events->addListener(CartChanged::class, new KeepGivenItems($this->givenItems, $this->checkoutEstimates)->changed(...));
        $this->promotionProgress = new PromotionProgress($this->checkoutEstimates, $this->cartReads, $this->pricing, $this->promotions, $this->currencies, $quotes, $this->shownPrices);
        $this->reorder = new Reorder($this->orders, $this->cartAdding, $this->cartReads);
        $this->returns = new Returns($this->returnRecords = new InMemoryReturnRepository($this->transactions), $this->orders, $this->orderRefunds, $this->refunds, $settings, $this->clock, new GettextTranslations(), $this->jobs->jobs, $returnAmounts = new ReturnAmounts($this->returnRecords, $this->refunds, $settings, new EarnedItems($this->couponRecords, $this->content, $giftCardProducts)), $this->events);
        $this->itemRefunds = new ItemRefunds($this->orders, $returnAmounts, $this->refunds);
        $this->withdrawals = new \OrillaCart\Returns\Application\WithdrawalRequests($this->returns, $this->orders, $this->signatures, $this->jobs->jobs, $this->clock, $this->languages);
        $this->jobs->with(new SendWithdrawalAcknowledgements($this->returnRecords, $this->orders, $this->withdrawals, $this->events));
        $this->jobs->with(new \OrillaCart\Returns\Application\FileDeclaredWithdrawal($this->returns, $this->orders, $this->withdrawals, $this->jobs->jobs));
        $this->payNow = new PayNow($this->orders, $this->orderPayments, $paymentOptions, $payments, $links, $fees, $this->currencies, $this->pricing, $settings, new CallerKeys($this->signatures), $this->shopperLocks, $checkoutFields);
        $this->invoiceRecords = new InMemoryInvoices($this->transactions);
        $this->invoiceSettings = new MemoryInvoiceSettings();
        $this->invoices = new Invoices($this->invoiceRecords, $this->invoiceSettings, $this->orders, new FakeInvoiceLinks(), new SofiaCalendar(), $this->clock, $this->invoiceKeys = new InvoiceKeys($this->signatures, $this->clock), $this->events, $settings, $origin);

        $this->mail = new SentMail();
        $this->mail->transactions = $this->transactions;
        $this->emailSettings = new InMemoryEmailSettingsRepository();
        // WordPress writes the options on the shop's connection: a transaction that fails takes them back (PLAN 1194).
        foreach ([$this->settings, $this->taxSettings, $this->currencySettings, $this->giftCardSettings, $this->customerSettings, $this->newsletterSettings, $this->legalRecords, $this->invoiceSettings, $this->emailSettings] as $options) {
            $options->transactions = $this->transactions;
        }
        // The fakes of the senders that check the shop's switched-off emails themselves (PLAN 1201).
        $this->giftCardMail->emailSettings = $this->emailSettings;
        $this->accountMail->emailSettings = $this->emailSettings;
        $context = new PluginContext(\dirname(__DIR__, 3) . '/orillacart.php', 'test');
        $shopExtension = new ShopExtension($settings, $geography, $taxes, $this->currencies);
        $twigFiles = new TwigFactory($context, $shopExtension);
        $this->templates = $templates = new TwigRenderer($twigFiles->create(), new SerializerFactory()->create(), $this->logger);
        $this->editedEmails = new InMemoryEditedEmails();
        $this->emailLook = new InMemoryEmailLook();
        $this->editedEmails->transactions = $this->emailLook->transactions = $this->transactions;
        $this->emailPreviews = new EmailPreviews();
        $this->emailWording = new EmailWording($this->editedEmails, $this->contentTranslations, new GettextTranslations($this->words(...)), $this->languages, $this->emailPreviews, $this->logger);
        $this->recordFields = new InMemoryObjectStore($this->clock);
        $this->recordFields->transactions = $this->transactions;
        $writing = new RecordFieldWriting($this->recordFields, $accounts = new InMemoryAccounts(), $this->transactions, static fn(): never => throw new \LogicException('No field here is one shoppers filter by.'), $this->events);
        $this->emailFields = new EmailFields(new RecordFields(new PluginStores($this->extensions, $this->recordFields, $writing, $accounts, $this->transactions, new SofiaCalendar(), $this->currencies, $this->logger), $this->recordFields, $writing, new SofiaCalendar(), $this->logger));
        $emailTemplates = new TwigRenderer(new EmailTwig($context, $twigFiles, $shopExtension)->create(), new SerializerFactory()->create(), $this->logger);
        $this->emailComposer = new EmailComposer($emailTemplates, $this->emailWording, $this->emailLook, $this->emailFields, $this->addOnEmailParts = new AddOnEmailParts($this->extensions, $this->site = new FakeSite(), new FakeOwnSites(), $this->logger), $this->emailSettings, $this->site, $this->contentTranslations, $this->emailPreviews);
        $this->editableEmails = new EditableEmails($this->extensions, $this->site, new FakeOwnSites(), $this->logger);
        $this->consignmentRecords = new InMemoryConsignmentRepository();
        $this->consignmentRecords->transactions = $this->transactions;
        $this->orderLookups->add(new ShipmentNumbers($this->consignmentRecords), new InvoiceNumbers($this->invoiceRecords), new CouponOrders($this->couponRecords, $this->redemptions), new ReturnedOrders($this->returnRecords));
        $keepShipped = new KeepShippedOrders($this->consignmentRecords);
        $this->events->addListener(OrderDeleting::class, $keepShipped->deleting(...));
        $this->events->addListener(OrderReaddressing::class, $keepShipped->readdressing(...));
        $withPayments = new OrdersWithPayments($this->paymentRecords, $this->refundRecords, $this->clock);
        $this->events->addListener(OrderDeleting::class, $withPayments->deleting(...));
        $this->events->addListener(OrderRepricing::class, $withPayments->repricing(...));
        $this->events->addListener(OrderMarkingPaid::class, $withPayments->markingPaid(...));
        $this->consignments = new Consignments($this->consignmentRecords, $carrierRecords, $shippingMethodList, $this->orders, $quotes, $settings, $this->clock, $this->logger, $this->events, $this->paymentOptions, $this->transactions, $this->orderRecords, new CustomsContents($this->importSchemes, $this->productCustoms, $quotes, $settings));
        $this->sentEmails = new InMemorySentEmails();
        $this->sentEmails->transactions = $this->transactions;
        $this->mailedOnce = new \OrillaCart\Notifications\Application\MailedOnce($this->sentEmails, $this->mail, $this->clock, $this->transactions, $this->logger);
        $this->writer = new EmailWriter($this->emailComposer, $this->emailSettings, $this->site, $this->languages, $this->emailPreviews);
        $this->jobs->with(new SendNewsletterConfirmation($this->newsletter, new RecordingConfirmations(), $this->writer, $this->mailedOnce));
        $this->jobs->with(new \OrillaCart\Notifications\Application\SendEmailConfirmation(new FakeEmailConfirmationLinks(), $this->writer, $this->mailedOnce));
        $this->jobs->with(new \OrillaCart\Notifications\Application\SendWithdrawalLink($this->orders, new \OrillaCart\Tests\Fixtures\Returns\FakeWithdrawalLinks(), $this->writer, $this->mailedOnce));
        $this->jobs->with(new \OrillaCart\Notifications\Application\SendUnmatchedWithdrawal($this->writer, $this->mailedOnce));
        $this->eInvoices = new EInvoices($this->invoiceSettings, $settings, $geography, $this->writer, new SofiaCalendar());
        $this->sendEInvoices = new SendEInvoices($this->invoices, $this->eInvoices, $this->extensions, $this->jobs->jobs);
        $this->jobs->with($this->sendEInvoices);
        $issuing = new IssueInvoices($this->invoices, $this->sendEInvoices);
        $this->events->addListener(OrderPaid::class, $issuing->paid(...));
        $this->events->addListener(OrderRefunded::class, $issuing->refunded(...));
        $this->emails = new OrderEmails($this->orders, $links, $this->emailSettings, $this->writer, $this->mail, $this->logger, new ShipmentTracking($this->consignmentRecords, $this->orders), $this->jobs->jobs, $this->invoices, $this->receipts, $this->invoiceAttachments = new InvoiceAttachments($this->invoices, $this->invoiceSettings, $this->invoicePdfs = new FakeInvoicePdfs(), $this->languages, $this->logger, $this->eInvoices), $this->legal);
        $this->events->addListener(WithdrawalDeclared::class, new AcknowledgeWithdrawal(new WithdrawalEmails($this->writer, $this->mail, new \OrillaCart\Tests\Fixtures\Returns\FakeWithdrawalLinks(), $this->logger))->declared(...));
        $this->cartReminders = new CartReminders($this->abandonedCarts, new FakeCartLinks(), $this->coupons, $this->emailSettings, $settings, $this->writer, $this->mail, $this->jobs->jobs, $this->clock);
        $this->jobs->with(new SendCartReminder($this->cartReminders));
        $this->jobs->with(new SendOrderEmails($this->emails, $this->mailedOnce), new TrackConsignments($this->consignments), new GiveBackLatePayments($this->refunds));
        $emailing = new EmailAboutOrders($this->emails);
        $this->events->addListener(OrderStatusChanged::class, $emailing->statusChanged(...));
        $slots = new HoldDeliverySlots($this->orders, $this->deliveryDays);
        $this->events->addListener(OrderPlaced::class, $slots->placed(...));
        $this->events->addListener(OrderStatusChanged::class, $slots->statusChanged(...));
        $this->events->addListener(OrderNoteAdded::class, $emailing->noteAdded(...));
        $this->events->addListener(OrderRefunded::class, $emailing->refunded(...));
        $this->events->addListener(OrderNeedsAttention::class, $emailing->needsAttention(...));
        $this->events->addListener(ConsignmentBooked::class, $emailing->consignmentBooked(...));
        $this->events->addListener(OrderReadyForPickup::class, $emailing->readyForPickup(...));
        $this->events->addListener(PaymentInQuestion::class, new FlagOrdersInQuestion($this->orders, $this->logger)->inQuestion(...));

        $settle = new SettleOrdersByPayment($this->orders, $this->orderPayments, $this->jobs->jobs, $this->logger);
        $this->events->addListener(PaymentCompleted::class, $settle->completed(...));
        $this->events->addListener(PaymentHeld::class, $settle->held(...));
        $this->events->addListener(PaymentFailed::class, $settle->failed(...));
        $this->events->addListener(PaymentCancelled::class, $settle->cancelled(...));
    }

    /**
     * What add-ons are told from now on (Shared\Domain\Event\PublicEvent), as [action, ...arguments].
     *
     * @param class-string<PublicEvent> ...$events
     *
     * @return \ArrayObject<int, list<mixed>>
     */
    public function announced(string ...$events): \ArrayObject
    {
        /** @var \ArrayObject<int, list<mixed>> $told */
        $told = new \ArrayObject();
        foreach ($events as $event) {
            $this->events->addListener($event, static function (PublicEvent $event) use ($told): void {
                $told->append([$event->hookName(), ...$event->hookArguments()]);
            });
        }

        return $told;
    }

    /**
     * What a provider sends a customer back with: its reference, and the shop's signed payment id from the address
     * the payment started with. PayPal sends the buyer back to the return address once they approved, and to the
     * cancel address when they gave up ($approved false): its capture of the order answers so (PLAN 1201).
     *
     * @return array<string, string>
     */
    public function returnQuery(string $reference, string $gateway = 'paypal', bool $approved = true): array
    {
        $payment = $this->paymentRecords->findByReference($gateway, $reference);
        if ($gateway === 'paypal' && $approved) {
            $this->payPalApi->approve($reference);
        }

        return ['token' => $reference] + ($payment === null ? [] : $this->paymentUrls->query($gateway, $payment->id()));
    }

    private function words(string $english): string
    {
        return $this->words[$this->languages->current()][$english] ?? $english;
    }
}
