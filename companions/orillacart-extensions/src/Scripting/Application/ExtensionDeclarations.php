<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Domain\Ast\Call;
use OrillaCartExtensions\Scripting\Domain\Ast\Declaration;
use OrillaCartExtensions\Scripting\Domain\Ast\Expr;
use OrillaCartExtensions\Scripting\Domain\Ast\FnExpr;
use OrillaCartExtensions\Scripting\Domain\Ast\ListLit;
use OrillaCartExtensions\Scripting\Domain\Ast\Literal;
use OrillaCartExtensions\Scripting\Domain\Ast\MapLit;
use OrillaCartExtensions\Scripting\Domain\Ast\Member;
use OrillaCartExtensions\Scripting\Domain\Ast\Name;
use OrillaCartExtensions\Scripting\Domain\Ast\Node;
use OrillaCartExtensions\Scripting\Domain\Ast\Program;
use OrillaCartExtensions\Scripting\Domain\Ast\ReturnStmt;
use OrillaCartExtensions\Scripting\Domain\Ast\Spec;
use OrillaCartExtensions\Scripting\Domain\Ast\Str;
use OrillaCartExtensions\Scripting\Domain\Language;
use OrillaCartExtensions\Scripting\Domain\View\ViewParser;

/**
 * What an extension's declarations may say, checked as the package compiles (the rules ScriptReference describes):
 * each kind, the name and words it takes, its options, the functions the shop calls on it with the arguments it
 * gives, the functions it cannot do without, the events, schedules and slots there are, the permissions `needs`
 * may ask for; and the jobs and objects the code names, which the package must declare. What it finds is what
 * would otherwise be an extension that compiles, is enabled, and never runs.
 */
final readonly class ExtensionDeclarations implements DeclarationRules
{
    /**
     * Each kind: whether it takes a name (`"id"`, `"/path"`), its options (`*` any key: a map of settings or fields),
     * its functions with how many arguments the shop gives each, those it needs, its handler (the arguments, or null
     * for none), whether the handler is needed, and the declarations it may hold.
     *
     * @var array<string, array{name: bool, props: list<string>, functions?: array<string, int>, required?: list<string>, handler?: int, handler_required?: bool, nested?: list<string>}>
     */
    private const array KINDS = [
        'extension' => ['name' => true, 'props' => ['name', 'version', 'language', 'needs', 'description']],
        'settings' => ['name' => false, 'props' => ['*']],
        'payment_gateway' => ['name' => true, 'props' => ['name', 'description', 'headers', 'answers'], 'functions' => ['start' => 2, 'not_ready' => 3, 'reference' => 1, 'returned' => 3, 'notified' => 2, 'check' => 3, 'refund' => 2], 'required' => ['start'], 'nested' => ['settings']],
        'shipping_method' => ['name' => true, 'props' => ['name', 'description'], 'functions' => ['quote' => 2, 'is_ready' => 1, 'pickup_points' => 2, 'create_shipment' => 2, 'label' => 2, 'cancel_shipment' => 2, 'track' => 2], 'required' => ['quote'], 'nested' => ['settings']],
        'cart_rule' => ['name' => true, 'props' => [], 'functions' => ['check' => 1], 'required' => ['check']],
        'order_fee' => ['name' => true, 'props' => [], 'functions' => ['fee' => 1], 'required' => ['fee']],
        'price_adjuster' => ['name' => true, 'props' => [], 'functions' => ['adjust' => 1], 'required' => ['adjust']],
        'order_adjuster' => ['name' => true, 'props' => [], 'functions' => ['adjust' => 1, 'take' => 1], 'required' => ['adjust']],
        'checkout_field' => ['name' => true, 'props' => ['label', 'kind', 'section', 'required', 'choices', 'help', 'longest'], 'functions' => ['check' => 2]],
        'order_action' => ['name' => true, 'props' => ['label'], 'functions' => ['available' => 1, 'run' => 1], 'required' => ['run']],
        'order_column' => ['name' => true, 'props' => ['label'], 'functions' => ['value' => 1], 'required' => ['value']],
        'product_column' => ['name' => true, 'props' => ['label'], 'functions' => ['value' => 1], 'required' => ['value']],
        'order_filter' => ['name' => true, 'props' => ['label'], 'functions' => ['find' => 1]],
        'product_filter' => ['name' => true, 'props' => ['label'], 'functions' => ['find' => 1]],
        'home' => ['name' => true, 'props' => [], 'functions' => ['tiles' => 0, 'needs_you' => 0]],
        'assistant_tool' => ['name' => true, 'props' => ['title', 'description', 'input', 'read_only', 'risk', 'right'], 'functions' => ['run' => 2], 'required' => ['run']],
        'product_block' => ['name' => true, 'props' => ['title', 'description', 'beside', 'template', 'assets', 'theme', 'height', 'meanwhile'], 'functions' => ['render' => 2], 'required' => ['render']],
        'site_block' => ['name' => true, 'props' => ['title', 'description', 'beside', 'settings', 'inner', 'editor', 'template', 'assets', 'theme', 'height', 'meanwhile'], 'functions' => ['render' => 2], 'required' => ['render']],
        'pattern' => ['name' => true, 'props' => ['title', 'description', 'categories', 'file']],
        'email_part' => ['name' => true, 'props' => ['title', 'description', 'about'], 'functions' => ['pieces' => 1], 'required' => ['pieces']],
        'email' => ['name' => true, 'props' => ['title', 'values', 'places', 'samples', 'subject', 'pieces']],
        'event' => ['name' => true, 'props' => ['says', 'values']],
        'mailing_list' => ['name' => true, 'props' => ['name'], 'functions' => ['subscribe' => 1, 'unsubscribe' => 1, 'forget' => 1], 'required' => ['subscribe', 'unsubscribe']],
        'route' => ['name' => true, 'props' => ['who', 'tool', 'title', 'description', 'input', 'risk', 'limit', 'cache', 'right', 'headers'], 'handler' => 1, 'handler_required' => true],
        'page' => ['name' => true, 'props' => ['template', 'title', 'assets', 'theme', 'height', 'meanwhile'], 'handler' => 1, 'handler_required' => true],
        'admin_page' => ['name' => true, 'props' => ['title', 'template', 'right', 'assets'], 'handler' => 1, 'handler_required' => true],
        'slot' => ['name' => true, 'props' => ['template', 'assets', 'theme', 'height', 'meanwhile'], 'handler' => 1],
        'object' => ['name' => true, 'props' => ['fields', 'index']],
        'fields' => ['name' => false, 'props' => ['*']],
        'on' => ['name' => false, 'props' => [], 'handler' => 1, 'handler_required' => true],
        'personal_data' => ['name' => false, 'props' => [], 'handler' => 1, 'handler_required' => true],
        'job' => ['name' => true, 'props' => [], 'handler' => 1, 'handler_required' => true],
        'every' => ['name' => true, 'props' => [], 'handler' => 0, 'handler_required' => true],
        'test' => ['name' => true, 'props' => ['example', 'http', 'now', 'settings', 'shop'], 'handler' => 0, 'handler_required' => true],
    ];

    /**
     * What the shop registers by a name every add-on shares: each kind, and the method of its registry whose names it
     * is given among. Kinds of one method share their names: a product_block and a site_block are both blocks.
     */
    public const array REGISTERED = [
        'payment_gateway' => 'paymentGateway', 'shipping_method' => 'shippingMethod', 'cart_rule' => 'cartRule',
        'order_fee' => 'orderFee', 'price_adjuster' => 'priceAdjuster', 'order_adjuster' => 'orderAdjuster',
        'checkout_field' => 'checkoutField', 'order_action' => 'orderAction', 'order_column' => 'orderColumn',
        'product_column' => 'productColumn', 'order_filter' => 'orderFilter', 'product_filter' => 'productFilter',
        'home' => 'homeContributor', 'assistant_tool' => 'assistantTool', 'product_block' => 'siteBlock',
        'site_block' => 'siteBlock', 'pattern' => 'blockPattern', 'email_part' => 'emailPart', 'email' => 'ownEmail', 'event' => 'event', 'mailing_list' => 'mailingList',
    ];

    /** The tallest place a frame may keep (assets/admin/extension-frame/channel.ts lets one that shows grow further). */
    private const int TALLEST = 4000;
    /** The slots a frame may show in: not the one before the order button, the account's or the receipt's (design 83). */
    private const array FRAMED_SLOTS = ['product_before_form', 'product_after_form', 'product_after_details', 'cart_before', 'cart_after_totals', 'cart_after', 'checkout_before_details', 'checkout_after_details', 'checkout_after_billing', 'checkout_after_shipping'];

    /**
     * A host by its name, and nothing else: no address, port, path, number or *, which would name more than the one
     * host a manager reads and agrees to.
     */
    public const string HOST = '(?=.{1,253}\z)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}\z';

    /** What `needs` may ask for: each area with its levels; http, embed and embed_forms a list of hosts. */
    private const array NEEDS = [
        'orders' => ['read', 'write', 'create'],
        'products' => ['read', 'write', 'publish'],
        'customers' => ['read', 'create', 'group'],
        'coupons' => ['make'],
        'newsletter' => ['read'],
        'prices' => ['change'],
        'payments' => ['take'],
        'cart' => ['read', 'change'],
        'checkout' => ['show'],
        'email' => ['send'],
        'assets' => ['serve'],
        'browser' => ['keep'],
        'http' => null,
        'embed' => null,
        'embed_forms' => null,
    ];

    private const array SIDES = ['before', 'after'];

    /** How an extension says what it keeps of people, and there is no third way. */
    private const string PEOPLE = 'An extension that keeps nothing of people says on person_erased nothing. One that keeps something forgets it in on person_erased fn(event) { … return true }';

    public const array SCHEDULES = ['hourly', 'twicedaily', 'daily', 'weekly'];
    /** Before the name of an add-on's event in `on`, so none is ever one of the shop's. */
    public const string ADD_ON_EVENT = 'addon_';
    private const array METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    /** The shop's records an extension adds fields to. */
    public const array OWNERS = ['product', 'order', 'customer'];
    /** What a value of an extension's own event may be: a record by its number or id, or one of these. */
    public const array EVENT_VALUES = [...self::OWNERS, 'number', 'text', 'boolean'];

    /**
     * The name a part is registered under: a pattern's, an email's and an email part's has the extension's id before it, an
     * event's x_ too, since a plugin whose event has the name of another is left out whole.
     */
    public static function registeredName(string $extension, string $kind, string $name): string
    {
        return match ($kind) {
            'pattern', 'email', 'email_part' => $extension . '_' . $name,
            'event' => 'x_' . $extension . '_' . $name,
            default => $name,
        };
    }

    /**
     * The declarations as the check reads them, for the record of the frozen language (Domain\Language).
     *
     * @return array<string, array{name: bool, props: list<string>, functions?: array<string, int>, required?: list<string>, handler?: int, handler_required?: bool, nested?: list<string>}>
     */
    public static function kinds(): array
    {
        return self::KINDS;
    }

    /**
     * What an extension may ask for: each area with its levels, null where it names hosts.
     *
     * @return array<string, list<string>|null>
     */
    public static function permissions(): array
    {
        return self::NEEDS;
    }

    public function check(Program $program): array
    {
        $findings = [];
        $seen = [];
        $jobs = [];
        $objects = [];
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'job' && $declaration->name !== null) {
                $jobs[$declaration->name] = true;
            }
            if ($declaration->kind === 'object' && $declaration->name !== null) {
                $objects[$declaration->name] = true;
            }
        }
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'fn' || $declaration->kind === 'let') {
                continue;
            }
            $label = Compiler::label($declaration->kind, $declaration->words, $declaration->name);
            if (isset($seen[$label]) && $declaration->kind !== 'extension') {
                $findings[] = self::finding($declaration, \sprintf('"%s" is declared twice (the first at line %d): one of them would never run', $label, $seen[$label]));
            }
            $seen[$label] ??= $declaration->line;
            array_push($findings, ...$this->declaration($declaration, null));
        }
        array_push($findings, ...self::names($program));
        $extension = array_find($program->declarations, static fn(Declaration $declaration): bool => $declaration->kind === 'extension');
        $needs = $extension === null ? [] : Compiler::declaredNeeds($extension);
        // A handler that is given an order or a customer reads them as shop.orders.find would: the manager who
        // enables the extension is told, by the permission it asks for.
        foreach ($program->declarations as $declaration) {
            $need = ScriptReference::handlerNeeds($declaration->kind, $declaration->kind === 'on' ? ($declaration->words[0] ?? null) : $declaration->name, array_keys($declaration->functions));
            // Who may change a cart reads it.
            if ($need !== null && (!self::isErasure($declaration) || self::forgets($declaration)) && !\in_array($need[0], $needs, true) && !($need[0] === 'cart:read' && \in_array('cart:change', $needs, true))) {
                $findings[] = self::finding($declaration, \sprintf('%s is given %s: ask for it with needs: { %s } in the extension', Compiler::label($declaration->kind, $declaration->words, $declaration->name), $need[1], str_replace(':', ': ', $need[0])));
            }
            $act = ScriptReference::needsToAct($declaration->kind);
            if ($act !== null && !\in_array($act[0], $needs, true)) {
                $findings[] = self::finding($declaration, \sprintf('%s %s: ask for it with needs: { %s } in the extension', Compiler::label($declaration->kind, $declaration->words, $declaration->name), $act[1], str_replace(':', ': ', $act[0])));
            }
        }
        foreach ($program->declarations as $declaration) {
            if ($declaration->kind === 'email_part' && \in_array('customer', self::recordsOf($declaration) ?? [], true) && !\in_array('customers:read', $needs, true)) {
                $findings[] = self::finding($declaration, \sprintf('%s is given the customer\'s id: ask for it with needs: { customers: read } in the extension', Compiler::label($declaration->kind, $declaration->words, $declaration->name)));
            }
        }
        if (!\in_array('checkout:show', $needs, true)) {
            foreach ($program->declarations as $declaration) {
                if (self::isFramedOnTheCheckout($declaration)) {
                    $findings[] = self::finding($declaration, \sprintf('%s shows a frame on the checkout: ask for it with needs: { checkout: show } in the extension', Compiler::label($declaration->kind, $declaration->words, $declaration->name)));
                }
            }
        }
        array_push($findings, ...self::people($program));
        foreach (self::calls($program) as $call) {
            $finding = self::named($call, $jobs, $objects);
            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /** `on person_erased nothing`: it keeps nothing of people, so it is never told who is erased and needs no permission. */
    public static function keepsNothing(Declaration $declaration): bool
    {
        return $declaration->kind === 'on' && $declaration->words === ['person_erased', 'nothing'] && $declaration->handler === null;
    }

    private static function isErasure(Declaration $declaration): bool
    {
        return $declaration->kind === 'on' && ($declaration->words[0] ?? null) === 'person_erased';
    }

    /** `on person_erased fn(event)`: it forgets what it keeps of the person it is told of. */
    public static function forgets(Declaration $declaration): bool
    {
        return $declaration->kind === 'on' && $declaration->words === ['person_erased'] && ($declaration->handler->params ?? []) !== [];
    }

    /**
     * What an extension forgets of a person it also gives them when they ask for it, and the other way round.
     *
     * @return list<Finding>
     */
    private static function people(Program $program): array
    {
        $nothing = array_find($program->declarations, self::keepsNothing(...));
        $forgets = array_find($program->declarations, self::forgets(...));
        $gives = array_find($program->declarations, static fn(Declaration $one): bool => $one->kind === 'personal_data');
        if ($nothing !== null) {
            return match (true) {
                $forgets !== null => [self::finding($nothing, 'on person_erased nothing says that the extension keeps nothing of people, and on person_erased fn(event) forgets something: keep the one that is true')],
                $gives !== null => [self::finding($nothing, 'on person_erased nothing says that the extension keeps nothing of people, and personal_data gives what it keeps: forget it in on person_erased fn(event) { … return true }')],
                default => [],
            };
        }
        if ($forgets?->handler === null) {
            return [];
        }
        $findings = self::answersYesOrNo($forgets->handler);
        if ($gives === null) {
            $findings[] = self::finding($forgets, 'on person_erased forgets what the extension keeps of a person, and a person may ask what that is: add personal_data fn(person) { return […] }');
        }

        return $findings;
    }

    /**
     * An erasure is not left to a typo: what the handler answers is true or false, and what is written out as anything
     * else, or never answered, is said before the extension is enabled.
     *
     * @return list<Finding>
     */
    private static function answersYesOrNo(FnExpr $handler): array
    {
        $returns = iterator_to_array(self::returns($handler->body), false);
        if ($returns === []) {
            return [self::finding($handler, 'on person_erased never says whether it is done: return true once the extension keeps nothing of the person any more')];
        }
        $findings = [];
        foreach ($returns as $return) {
            $value = $return->value;
            if ($value === null || $value instanceof Str || $value instanceof ListLit || $value instanceof MapLit || ($value instanceof Literal && !\is_bool($value->value))) {
                $findings[] = self::finding($return, 'on person_erased answers true once the extension keeps nothing of the person any more, or false when it could not forget them, and nothing else');
            }
        }

        return $findings;
    }

    /**
     * What a function returns, without what the functions inside it do.
     *
     * @return \Generator<int, ReturnStmt>
     */
    private static function returns(mixed $node): \Generator
    {
        if ($node instanceof ReturnStmt) {
            yield $node;
        } elseif (\is_array($node) || ($node instanceof Node && !$node instanceof FnExpr)) {
            foreach (\is_array($node) ? $node : get_object_vars($node) as $value) {
                yield from self::returns($value);
            }
        }
    }

    /**
     * Names the shop would refuse, and leave the part out for: one that compiles is registered. `x_` begins the names the
     * shop's own parts for extensions have (a route's tool, a field's column); a tool's begins with its extension's id.
     *
     * @return list<Finding>
     */
    private static function names(Program $program): array
    {
        $extension = array_find($program->declarations, static fn(Declaration $declaration): bool => $declaration->kind === 'extension')?->name;
        $findings = [];
        $seen = [];
        foreach ($program->declarations as $declaration) {
            $part = self::REGISTERED[$declaration->kind] ?? null;
            if ($part === null || $extension === null || $declaration->name === null || $declaration->name === '') {
                continue;
            }
            $label = Compiler::label($declaration->kind, $declaration->words, $declaration->name);
            $name = self::registeredName($extension, $declaration->kind, $declaration->name);
            $longest = $declaration->kind === 'assistant_tool' ? 64 : 40;
            if (preg_match('/^(?!x_)[a-z][a-z0-9_]*\z/', $declaration->name) !== 1 || \strlen($name) > $longest) {
                $findings[] = self::finding($declaration, \sprintf('%s: a name is lowercase letters, digits and _, from a letter, not x_ first, and up to %d long: the shop would leave this one out', $label, $longest - (\strlen($name) - \strlen($declaration->name))));
            } elseif ($declaration->kind === 'assistant_tool' && !str_starts_with($name, $extension . '_')) {
                $findings[] = self::finding($declaration, \sprintf('%s: a tool\'s name begins with its extension\'s id: "%s_%s"', $label, $extension, $name));
            } elseif (isset($seen[$part . ' ' . $name]) && $seen[$part . ' ' . $name] !== $label) {
                $findings[] = self::finding($declaration, \sprintf('%s has the name of %s: a product_block and a site_block share their names, so one of them would never show', $label, $seen[$part . ' ' . $name]));
            }
            $seen[$part . ' ' . $name] = $label;
        }

        return $findings;
    }

    /**
     * The shop's records an email_part says it is about; null when it names none, or what is none.
     *
     * @return non-empty-list<string>|null
     */
    private static function recordsOf(Declaration $declaration): ?array
    {
        $about = $declaration->props['about'] ?? null;
        $records = array_map(static fn(mixed $item): string => $item instanceof Str ? $item->value : '', $about instanceof ListLit ? $about->items : [$about]);

        return $records !== [] && array_diff($records, self::OWNERS) === [] ? array_values($records) : null;
    }

    /**
     * What an email of the extension's is written down with: a subject and pieces, and texts by the names they fill. The
     * pieces' own rules are the shop's, which a test of shop.email.send_own hears.
     *
     * @return list<Finding>
     */
    private static function email(Declaration $declaration, string $label): array
    {
        $findings = [];
        foreach (['title', 'subject'] as $prop) {
            $text = $declaration->props[$prop] ?? null;
            if (!$text instanceof Str || trim($text->value) === '') {
                $findings[] = self::finding($text ?? $declaration, \sprintf('%s: %s is a text in quotes', $label, $prop));
            }
        }
        $pieces = $declaration->props['pieces'] ?? null;
        if (!$pieces instanceof ListLit || $pieces->items === []) {
            $findings[] = self::finding($pieces ?? $declaration, \sprintf('%s: pieces is what it starts with, a list written down: pieces: [{ type: "text", text: "Hello {first_name}" }]', $label));
        }
        $named = ['values' => [], 'places' => [], 'samples' => []];
        foreach (array_keys($named) as $prop) {
            $map = $declaration->props[$prop] ?? null;
            foreach ($map instanceof MapLit ? $map->pairs : [] as [$name, $text]) {
                $named[$prop][] = $name instanceof Str && $text instanceof Str && preg_match('/^[a-z][a-z0-9_]{0,39}\z/', $name->value) === 1 ? $name->value : '';
            }
            if (($map !== null && !$map instanceof MapLit) || \in_array('', $named[$prop], true)) {
                $findings[] = self::finding($map ?? $declaration, \sprintf('%s: %s is a map of texts by name, in lowercase letters, digits and underscores: %s: { first_name: "First name" }', $label, $prop, $prop));
            }
        }
        $twice = [...array_intersect($named['values'], $named['places']), ...array_intersect(['site_name', 'shop'], [...$named['values'], ...$named['places']])];
        $twice = array_diff($twice, ['']);
        if ($twice !== []) {
            $findings[] = self::finding($declaration, \sprintf('%s: "%s" names something else of the email already: site_name and shop are the shop\'s, and a value and a place have names of their own', $label, reset($twice)));
        }
        $unknown = array_diff($named['samples'], $named['values'], ['']);
        if ($unknown !== []) {
            $findings[] = self::finding($declaration, \sprintf('%s: samples says what its values show in a preview, and it has no value "%s"', $label, reset($unknown)));
        }

        return $findings;
    }

    /** @return list<Finding> */
    private static function event(Declaration $declaration, string $label): array
    {
        $findings = [];
        $says = $declaration->props['says'] ?? null;
        if (!$says instanceof Str || trim($says->value) === '') {
            $findings[] = self::finding($says ?? $declaration, \sprintf('%s: says is what happened, a sentence in quotes for whoever picks it: says: "A customer has 100 points"', $label));
        }
        $values = $declaration->props['values'] ?? null;
        $pairs = $values instanceof MapLit ? $values->pairs : [];
        if (($values !== null && !$values instanceof MapLit) || array_any($pairs, static fn(array $pair): bool => !$pair[0] instanceof Str || preg_match('/^[a-z][a-z0-9_]{0,39}\z/', $pair[0]->value) !== 1 || !$pair[1] instanceof Spec || !\in_array($pair[1]->name, self::EVENT_VALUES, true))) {
            $findings[] = self::finding($values ?? $declaration, \sprintf('%s: values is a map of what it gives, each a name in lowercase with its kind (%s): values: { customer: customer, points: number }', $label, implode(', ', self::EVENT_VALUES)));
        }

        return $findings;
    }

    /** Whether it says itself that its frame shows on the checkout: a slot of it, or a place beside a block of it. */
    private static function isFramedOnTheCheckout(Declaration $declaration): bool
    {
        if (!isset($declaration->props['assets'])) {
            return false;
        }
        $beside = $declaration->props['beside'] ?? null;

        return ($declaration->kind === 'slot' && str_starts_with((string) $declaration->name, 'checkout_'))
            || ($beside instanceof MapLit && array_any($beside->pairs, static fn(array $pair): bool => $pair[0] instanceof Str && str_starts_with($pair[0]->value, 'checkout-')));
    }

    /**
     * @return list<Finding>
     */
    private function declaration(Declaration $declaration, ?Declaration $parent): array
    {
        $rules = self::KINDS[$declaration->kind] ?? null;
        if ($rules === null) {
            $near = self::nearest($declaration->kind, array_keys(self::KINDS));

            return [self::finding($declaration, \sprintf('"%s" is not something an extension declares%s', $declaration->kind, $near === null ? '' : \sprintf(': did you mean "%s"?', $near)))];
        }
        $label = Compiler::label($declaration->kind, $declaration->words, $declaration->name);
        $findings = [];
        if ($parent !== null && !\in_array($declaration->kind, self::KINDS[$parent->kind]['nested'] ?? [], true)) {
            $findings[] = self::finding($declaration, \sprintf('"%s" cannot be declared inside %s', $declaration->kind, $parent->kind));
        }
        if ($parent === null && $declaration->kind === 'settings' && $declaration->words !== []) {
            $findings[] = self::finding($declaration, 'settings takes no words: settings { key: text { label: "…" } }');
        }
        if ($rules['name'] && ($declaration->name === null || $declaration->name === '')) {
            $findings[] = self::finding($declaration, \sprintf('%s needs a name in quotes: %s "…"', $declaration->kind, $declaration->kind));
        }
        if (!$rules['name'] && $declaration->name !== null) {
            $findings[] = self::finding($declaration, \sprintf('%s takes no name in quotes', $declaration->kind));
        }
        array_push($findings, ...self::words($declaration));
        foreach ($declaration->props as $key => $value) {
            if (!\in_array('*', $rules['props'], true) && !\in_array($key, $rules['props'], true)) {
                $near = self::nearest($key, $rules['props']);
                $findings[] = self::finding($value, \sprintf('%s takes no "%s"%s', $label, $key, $near === null ? ($rules['props'] === [] ? '' : ': it takes ' . implode(', ', $rules['props'])) : \sprintf(': did you mean "%s"?', $near)));
            }
        }
        $functions = $rules['functions'] ?? [];
        foreach ($declaration->functions as $name => $function) {
            if (!isset($functions[$name])) {
                $near = self::nearest($name, array_keys($functions));
                $findings[] = self::finding($function, \sprintf('%s has no function "%s" the shop calls%s', $label, $name, $near !== null ? \sprintf(': did you mean "%s"?', $near) : ($functions === [] ? '' : ': it calls ' . implode(', ', array_keys($functions)))));
                continue;
            }
            if (\count($function->params) > $functions[$name]) {
                $findings[] = self::finding($function, \sprintf('%s: the shop gives "%s" %d argument%s, not %d', $label, $name, $functions[$name], $functions[$name] === 1 ? '' : 's', \count($function->params)));
            }
        }
        foreach ($rules['required'] ?? [] as $name) {
            if (!isset($declaration->functions[$name])) {
                $findings[] = self::finding($declaration, \sprintf('%s needs "fn %s(…)": the shop calls it', $label, $name));
            }
        }
        if ($declaration->kind === 'home' && $declaration->functions === []) {
            $findings[] = self::finding($declaration, \sprintf('%s needs "fn tiles()", "fn needs_you()" or both', $label));
        }
        if ($declaration->handler !== null) {
            if (!isset($rules['handler'])) {
                $findings[] = self::finding($declaration->handler, \sprintf('%s takes no function after it', $label));
            } elseif (\count($declaration->handler->params) > $rules['handler']) {
                $findings[] = self::finding($declaration->handler, \sprintf('%s: the shop gives its function %d argument%s, not %d', $label, $rules['handler'], $rules['handler'] === 1 ? '' : 's', \count($declaration->handler->params)));
            }
        } elseif (($rules['handler_required'] ?? false) && !self::isErasure($declaration)) {
            $findings[] = self::finding($declaration, \sprintf('%s needs its function: %s fn(%s) { … }', $label, $label, $rules['handler'] === 1 ? 'value' : ''));
        }
        array_push($findings, ...self::framed($declaration, $label));
        if (isset($declaration->props['beside']) && \in_array('beside', $rules['props'], true)) {
            array_push($findings, ...self::beside($declaration->props['beside'], $label, isset($declaration->props['assets'])));
        }
        // A page's, an admin page's, a slot's or a block's template is one of the extension's own: its name is checked as
        // the shop will use it (ViewParser::PATH), so a name that climbs out of its folder is refused here.
        if (\in_array($declaration->kind, ['page', 'admin_page', 'slot', 'product_block', 'site_block'], true)) {
            foreach (['template', 'meanwhile'] as $prop) {
                $template = $declaration->props[$prop] ?? null;
                if ($template !== null && (!$template instanceof Str || preg_match(ViewParser::PATH, ltrim($template->value, '/')) !== 1)) {
                    $findings[] = self::finding($template, \sprintf('%s: %s is a path in the extension\'s templates folder in quotes, such as "card.html" (lowercase letters, digits, _, ., - and /, no ".." and no "./")', $label, $prop));
                }
            }
        }
        if ($declaration->kind === 'email_part' && self::recordsOf($declaration) === null) {
            $findings[] = self::finding($declaration->props['about'] ?? $declaration, \sprintf('%s says which emails it is for: about: "order", "customer" or "product", or a list of them', $label));
        }
        if ($declaration->kind === 'email') {
            array_push($findings, ...self::email($declaration, $label));
        }
        if ($declaration->kind === 'event') {
            array_push($findings, ...self::event($declaration, $label));
        }
        if ($declaration->kind === 'extension' && isset($declaration->props['language'])) {
            $written = $declaration->props['language'];
            $version = $written instanceof Literal && \is_int($written->value) ? $written->value : null;
            if ($version === null || $version < 1) {
                $findings[] = self::finding($written, \sprintf('language is the version of the script language the extension was written for, a whole number: language: %d', Language::VERSION));
            } elseif ($version > Language::VERSION) {
                $findings[] = self::finding($written, \sprintf('The extension was written for version %d of the script language and this shop reads version %d: update OrillaCart to run it', $version, Language::VERSION));
            }
        }
        if (isset($declaration->props['right']) && \in_array('right', $rules['props'], true)) {
            // Design 78: the right is named by its word, from the shop's own list. What names none is a full manager's.
            $written = $declaration->props['right'];
            $right = $written instanceof Spec ? $written->name : ($written instanceof Str ? $written->value : null);
            if ($right === null) {
                $findings[] = self::finding($written, \sprintf('right names one of the shop\'s rights: right: view_orders (%s)', implode(', ', ShopRights::words())));
            } elseif (ShopRights::named($right) === null) {
                $near = self::nearest($right, ShopRights::words());
                $findings[] = self::finding($written, \sprintf('The shop has no right "%s"%s', $right, $near === null ? ': it has ' . implode(', ', ShopRights::words()) : \sprintf(': did you mean "%s"?', $near)));
            }
            $who = $declaration->props['who'] ?? null;
            $who = $who instanceof Spec ? $who->name : ($who instanceof Str ? $who->value : null);
            if (\in_array($who, ['public', 'server', 'account'], true)) {
                $findings[] = self::finding($written, 'A right is for a route of the staff: leave out who, or the right');
            }
        }
        if (\in_array($declaration->kind, ['route', 'payment_gateway'], true) && isset($declaration->props['headers'])) {
            array_push($findings, ...self::headers($declaration->props['headers']));
        }
        if ($declaration->kind === 'payment_gateway' && isset($declaration->props['answers'])) {
            $answers = $declaration->props['answers'];
            if (!$answers instanceof Str || preg_match('/\A[\x20-\x7e]{1,200}\z/', $answers->value) !== 1) {
                $findings[] = self::finding($answers, 'answers is the text the provider wants for a notification received, one line in quotes of up to 200 plain characters: answers: "OK"');
            }
        }
        if ($declaration->kind === 'extension' && isset($declaration->props['needs'])) {
            array_push($findings, ...self::needs($declaration->props['needs']));
        }
        foreach ($declaration->nested as $nested) {
            array_push($findings, ...$this->declaration($nested, $declaration));
        }

        return $findings;
    }

    /**
     * What names files of its own under `assets` shows in a frame (design 83): where a frame may show, and with a
     * template for it.
     *
     * @return list<Finding>
     */
    private static function framed(Declaration $declaration, string $label): array
    {
        $files = $declaration->props['assets'] ?? null;
        $theme = $declaration->props['theme'] ?? null;
        if ($theme !== null && \in_array('theme', self::KINDS[$declaration->kind]['props'] ?? [], true)) {
            if (!$theme instanceof Literal || !\is_bool($theme->value)) {
                return [self::finding($theme, \sprintf('%s: theme is true or false: false for a frame that does not look as the page around it', $label))];
            }
            if ($files === null) {
                return [self::finding($theme, \sprintf('%s: theme is for a frame, which names assets: what shows in the page wears the theme always', $label))];
            }
        }
        foreach (['height', 'meanwhile'] as $waits) {
            if ($files === null && isset($declaration->props[$waits]) && \in_array($waits, self::KINDS[$declaration->kind]['props'] ?? [], true)) {
                return [self::finding($declaration->props[$waits], \sprintf('%s: %s is for a frame, which names assets: what shows in the page is there at once', $label, $waits))];
            }
        }
        if ($files === null || !\in_array('assets', self::KINDS[$declaration->kind]['props'] ?? [], true)) {
            return [];
        }
        if (!$files instanceof ListLit || $files->items === []) {
            return [self::finding($files, \sprintf('%s: assets is a list of files under assets/ its frame loads: ["app.js", "app.css"]', $label))];
        }
        $findings = [];
        if (!isset($declaration->props['template'])) {
            $findings[] = self::finding($files, \sprintf('%s: what names assets shows in a frame, which begins as a template: add template: "….html"', $label));
        }
        $height = $declaration->props['height'] ?? null;
        if ($height !== null && !($height instanceof Literal && \is_int($height->value) && $height->value >= 1 && $height->value <= self::TALLEST)) {
            $findings[] = self::finding($height, \sprintf('%s: height is the pixels its frame takes before it shows, a whole number from 1 to %d', $label, self::TALLEST));
        }
        if ($declaration->kind === 'slot' && $declaration->name !== null && isset(ScriptReference::SLOTS[$declaration->name]) && !\in_array($declaration->name, self::FRAMED_SLOTS, true)) {
            $findings[] = self::finding($files, \sprintf('%s: no frame shows before the order button, in the account or on a receipt: leave out assets, or use %s', $label, implode(', ', self::FRAMED_SLOTS)));
        }
        if ($declaration->kind === 'site_block' && isset($declaration->props['inner'])) {
            $findings[] = self::finding($files, \sprintf('%s: a block in a frame holds no blocks of the page: leave out inner, or assets', $label));
        }

        return $findings;
    }

    /**
     * `beside: { "cart-totals": "after" }` on a block: the shop's blocks it takes its place beside by itself; one in a
     * frame, never next to the payment (design 87).
     *
     * @return list<Finding>
     */
    private static function beside(Expr $beside, string $label, bool $framed): array
    {
        if (!$beside instanceof MapLit || $beside->pairs === []) {
            return [self::finding($beside, \sprintf('%s: beside names the shop\'s blocks it stands by, each with a side: beside: { "cart-totals": "after" }', $label))];
        }
        $findings = [];
        foreach ($beside->pairs as [$name, $side]) {
            if (!$name instanceof Str || !\in_array($name->value, ScriptReference::BESIDE, true)) {
                $near = $name instanceof Str ? self::nearest($name->value, ScriptReference::BESIDE) : null;
                $findings[] = self::finding($name, \sprintf('%s: the shop has no block "%s" to stand beside%s', $label, $name instanceof Str ? $name->value : '…', $near === null ? ': it has ' . implode(', ', ScriptReference::BESIDE) : \sprintf(': did you mean "%s"?', $near)));
            }
            if (!$side instanceof Str || !\in_array($side->value, self::SIDES, true)) {
                $findings[] = self::finding($side, \sprintf('%s: a block stands "before" or "after" another', $label));
            }
            if ($framed && $name instanceof Str && $side instanceof Str && \in_array($side->value, ScriptReference::BY_THE_PAYMENT[$name->value] ?? [], true)) {
                $findings[] = self::finding($name, \sprintf('%s: no frame stands next to the payment or the order button: leave out assets, or stand elsewhere, as after checkout-items', $label));
            }
        }

        return $findings;
    }

    /**
     * The words and the name a kind takes: a route's method and path, `fields on product`, the event, the schedule,
     * the slot.
     *
     * @return list<Finding>
     */
    private static function words(Declaration $declaration): array
    {
        $words = $declaration->words;
        $name = $declaration->name;
        if (self::isErasure($declaration)) {
            return self::keepsNothing($declaration) || self::forgets($declaration) ? [] : [self::finding($declaration, self::PEOPLE)];
        }
        $wanted = match ($declaration->kind) {
            'route' => 1,
            'fields' => 2,
            'on' => 1,
            default => 0,
        };
        if (\count($words) !== $wanted) {
            return [self::finding($declaration, match ($declaration->kind) {
                'route' => 'A route is written route METHOD "/path": route GET "/tickets"',
                'fields' => 'Fields are written fields on product|order|customer { … }',
                'on' => 'An event handler is written on <event> fn(event) { … }: on order_placed fn(event) { … }',
                default => \sprintf('%s takes no words%s', $declaration->kind, $words === [] ? '' : ' (here: ' . implode(' ', $words) . ')'),
            })];
        }
        $findings = [];
        if ($declaration->kind === 'route' && !\in_array($words[0], self::METHODS, true)) {
            $findings[] = self::finding($declaration, \sprintf('A route answers %s, not "%s"', implode(', ', self::METHODS), $words[0]));
        }
        if (\in_array($declaration->kind, ['route', 'page', 'admin_page'], true) && $name !== null && !str_starts_with($name, '/')) {
            $findings[] = self::finding($declaration, \sprintf('The path starts with "/": "/%s"', $name));
        }
        if ($declaration->kind === 'fields' && ($words[0] !== 'on' || !\in_array($words[1], self::OWNERS, true))) {
            $findings[] = self::finding($declaration, \sprintf('Fields are written fields on %s { … }', implode('|', self::OWNERS)));
        }
        // An add-on's event is taken unknown: the add-on may be switched on later.
        if ($declaration->kind === 'on' && !isset(ScriptReference::EVENTS[$words[0]]) && preg_match('/^' . self::ADD_ON_EVENT . '[a-z][a-z0-9_]{0,39}\z/', $words[0]) !== 1) {
            $near = self::nearest($words[0], array_keys(ScriptReference::EVENTS));
            $findings[] = self::finding($declaration, \sprintf('The shop has no event "%s"%s', $words[0], $near === null ? '' : \sprintf(': did you mean "%s"?', $near)));
        }
        if ($declaration->kind === 'every' && $name !== null && !\in_array($name, self::SCHEDULES, true)) {
            $findings[] = self::finding($declaration, \sprintf('every runs %s, not "%s"', implode(', ', self::SCHEDULES), $name));
        }
        if ($declaration->kind === 'slot' && $name !== null && !isset(ScriptReference::SLOTS[$name])) {
            $near = self::nearest($name, array_keys(ScriptReference::SLOTS));
            $findings[] = self::finding($declaration, \sprintf('The storefront has no slot "%s"%s', $name, match (true) {
                str_starts_with($name, 'email') => ': an extension speaks in the shop\'s emails through an email_part, which the owner places',
                $near === null => '',
                default => \sprintf(': did you mean "%s"?', $near),
            }));
        }

        return $findings;
    }

    /**
     * `headers: ["x-acme-signature"]` on a route or a payment gateway: headers a script may read.
     *
     * @return list<Finding>
     */
    private static function headers(Expr $headers): array
    {
        if (!$headers instanceof ListLit || $headers->items === [] || \count($headers->items) > RequestHeaders::MOST) {
            return [self::finding($headers, \sprintf('headers lists 1 to %d headers a script reads besides the usual ones: headers: ["x-acme-signature"]', RequestHeaders::MOST))];
        }
        $findings = [];
        foreach ($headers->items as $item) {
            if (!$item instanceof Str || !RequestHeaders::mayName($item->value)) {
                $findings[] = self::finding($item, \sprintf('A script cannot read the header %s: it names those a webhook is signed with, in quotes, such as "x-acme-signature", "x-acme-hmac-sha256", "x-acme-timestamp", "x-acme-event", "x-acme-topic" or "x-acme-webhook-id". Others may be the caller\'s sign-in', $item instanceof Str ? '"' . $item->value . '"' : 'written here'));
            }
        }

        return $findings;
    }

    /**
     * `needs: { orders: read, products: [read, write], http: ["api.example"] }`: areas and levels that exist.
     *
     * @return list<Finding>
     */
    private static function needs(Expr $needs): array
    {
        if (!$needs instanceof MapLit) {
            return [self::finding($needs, 'needs is a map: needs: { orders: read, http: ["api.example"] }')];
        }
        $findings = [];
        foreach ($needs->pairs as [$key, $value]) {
            $area = $key instanceof Str ? $key->value : null;
            if ($area === null || !\array_key_exists($area, self::NEEDS)) {
                $near = $area === null ? null : self::nearest($area, array_keys(self::NEEDS));
                $findings[] = self::finding($key, \sprintf('An extension cannot ask for "%s"%s', $area ?? '?', $near === null ? ': it asks for ' . implode(', ', array_keys(self::NEEDS)) : \sprintf(': did you mean "%s"?', $near)));
                continue;
            }
            $levels = self::NEEDS[$area];
            $items = $value instanceof ListLit ? $value->items : [$value];
            foreach ($items as $item) {
                if ($levels === null) {
                    if (!$item instanceof Str || preg_match('/^' . self::HOST . '/', $item->value) !== 1) {
                        $findings[] = self::finding($item, \sprintf('%1$s lists hosts by name, as strings: %1$s: ["%2$s"] (no https://, port, path, number or *)', $area, $area === 'http' ? 'api.example.com' : 'maps.example.com'));
                    }
                    continue;
                }
                $level = $item instanceof Spec ? $item->name : ($item instanceof Str ? $item->value : null);
                if ($level === null || !\in_array($level, $levels, true)) {
                    $known = \count($levels) === 1 ? $levels[0] : implode(', ', \array_slice($levels, 0, -1)) . ' or ' . $levels[\count($levels) - 1];
                    $findings[] = self::finding($item, $level === null ? \sprintf('%s is asked for as %s', $area, $known) : \sprintf('%s has no "%s": it is asked for as %s', $area, $level, $known));
                }
            }
        }

        return $findings;
    }

    /**
     * jobs.push("name") and objects.<type>.… where the code names them as written: the package must declare them.
     *
     * @param array<string, true> $jobs
     * @param array<string, true> $objects
     */
    private static function named(Call $call, array $jobs, array $objects): ?Finding
    {
        $callee = $call->callee;
        if (!$callee instanceof Member) {
            return null;
        }
        if ($callee->name === 'push' && $callee->object instanceof Name && $callee->object->name === 'jobs') {
            $first = $call->args[0] ?? null;
            if ($first instanceof Str && !isset($jobs[$first->value])) {
                return self::finding($first, \sprintf('The extension declares no job "%s": add job "%s" fn(payload) { … }', $first->value, $first->value));
            }

            return null;
        }
        $type = $callee->object;
        if ($type instanceof Member && $type->object instanceof Name && $type->object->name === 'objects' && !isset($objects[$type->name])) {
            return self::finding($call, \sprintf('The extension declares no object "%s": add object "%s" { fields: { … } }', $type->name, $type->name));
        }

        return null;
    }

    /**
     * Every call in the program, wherever it is.
     *
     * @return \Generator<Call>
     */
    private static function calls(mixed $node): \Generator
    {
        if ($node instanceof Call) {
            yield $node;
        }
        if ($node instanceof Node) {
            foreach (get_object_vars($node) as $value) {
                yield from self::calls($value);
            }
        } elseif (\is_array($node)) {
            foreach ($node as $value) {
                yield from self::calls($value);
            }
        }
    }

    /**
     * The known word nearest to a misspelt one, when it is near enough to be what was meant.
     *
     * @param list<string> $known
     */
    private static function nearest(string $word, array $known): ?string
    {
        $best = null;
        $distance = PHP_INT_MAX;
        foreach ($known as $candidate) {
            if ($candidate === '*') {
                continue;
            }
            $d = levenshtein($word, $candidate);
            if ($d < $distance) {
                [$best, $distance] = [$candidate, $d];
            }
        }

        return $best !== null && $distance <= max(2, intdiv(\strlen($word), 3)) ? $best : null;
    }

    private static function finding(Node $node, string $message): Finding
    {
        return new Finding($node->line, $node->column, $message);
    }
}
