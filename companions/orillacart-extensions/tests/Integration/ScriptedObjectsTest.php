<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Catalog\Application\ShopCatalog;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Exchange\Application\Dto\ChooseColumns;
use OrillaCart\Exchange\Application\ProductsExport;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Catalog\ProductItem;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Records\Application\RecordFields;
use OrillaCart\Records\Application\RecordFieldsContext;
use OrillaCart\Search\Application\DocumentBuilder;
use OrillaCart\Search\Application\Dto\DocumentOption;
use OrillaCart\Shared\Files\CsvFile;
use OrillaCart\Tests\Integration\AtOnce;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedFieldColumn;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRegistrant;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * Design 56: an extension's own records and its fields on the shop's, queried on indexed fields; its handlers
 * run in the background after an event, when pushed as a job, and on a schedule.
 */
final class ScriptedObjectsTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "tickets" { name: "Tickets", needs: { } }
        on person_erased fn() { return "nothing" }

        object "ticket" {
          fields: { subject: text { longest: 50, required: true }, body: text, priority: number, state: choice { of: ["open", "closed"] }, due: date, tags: list, code: text, order: text }
          index: [state, priority, due, code, order]
        }
        fields on product {
          lead_time: number { label: "Lead time", help: "Days to make it" }
          note: text { column: false }
          material: choice { of: ["wool", "cotton"], label: "Material", filter: true }
          score: number { readonly: true }
        }
        fields on order { courier_ref: text }

        fn open(subject, priority) {
          return objects.ticket.create({ subject: subject, priority: priority, state: "open", due: "2026-12-01", tags: ["a"] })
        }
        fn close(id) { return objects.ticket.update(id, { state: "closed" }) }
        fn urgent() { return objects.ticket.query({ where: { state: "open", "priority >=": 5 }, order_by: "-priority" })|map(fn(t) { return t.subject }) }
        fn count_open() { return objects.ticket.count({ where: { state: "open" } }) }
        fn page(after) { return objects.ticket.query({ limit: 2, after: after })|map(fn(t) { return t.id }) }
        fn bad_filter() { return objects.ticket.query({ where: { body: "x" } }) }
        fn bad_field() { return objects.ticket.create({ subject: "x", colour: "red" }) }
        fn lead(product, days) {
          fields.set("product", product, "lead_time", days)
          return [fields.get("product", product, "lead_time"), fields.of("product", product)]
        }
        fn remove(id) { return objects.ticket.delete(id) }
        fn coded(code, order) { return objects.ticket.create({ subject: "Coded " ~ code, state: "open", code: code, order: order }) }
        fn by_code(code) { return objects.ticket.query({ where: { code: code } })|map(fn(t) { return t.subject }) }
        fn by_order_text(order) { return objects.ticket.query({ where: { order: order } })|map(fn(t) { return t.subject }) }
        fn urgent_all() { return objects.ticket.query({ where: { state: "open" }, order_by: "id" }) }
        fn hourly_count() { return objects.ticket.count({ where: { state: "closed" } }) }

        fn ranked(after) {
          let p = objects.ticket.page({ where: { state: "open" }, order_by: "-priority", limit: 2, after: after })
          return { subjects: p.records|column("subject"), next: p.next, more: p.has_more }
        }
        fn states_in(states) { return objects.ticket.query({ where: { "state in": states }, order_by: "id" })|column("subject") }
        fn not_closed() { return objects.ticket.query({ where: { "state not in": ["closed"] }, order_by: "id" })|column("subject") }
        fn undated() { return objects.ticket.query({ where: { due: null }, order_by: "id" })|column("subject") }
        fn dated() { return objects.ticket.query({ where: { "due !=": null }, order_by: "id" })|column("subject") }
        fn since(moment) { return objects.ticket.count({ where: { "created_at >=": moment } }) }
        fn bump(id, by) { return objects.ticket.increment(id, "priority", by).priority }
        fn upsert_code(code, subject) { return objects.ticket.upsert("code", { code: code, subject: subject, state: "open" }) }
        route POST "/scan" { who: manager } fn(request) { return { id: objects.ticket.upsert("code", { code: request.body.code, subject: "Scanned", state: "open" }).id } }
        fn close_low() { return objects.ticket.update_where({ "priority <": 3 }, { state: "closed" }) }
        fn drop_closed() { return objects.ticket.delete_where({ state: "closed" }) }

        job "follow_up" fn(payload) { objects.ticket.create({ subject: "Follow up " ~ payload.who, state: "open" }) }
        fn later(who) { jobs.push("follow_up", { who: who }) }
        on order_placed fn(event) { objects.ticket.create({ subject: "Order " ~ event.order, state: "open" }) }
        every "hourly" fn() { objects.ticket.create({ subject: "Hourly check", state: "closed" }) }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        foreach ($this->rows($this->data($this->request('GET', '/addons/extensions'))['extensions']) as $existing) {
            $this->request('DELETE', '/addons/extensions/' . (\is_string($existing['id'] ?? null) ? $existing['id'] : ''), nonce: true);
        }
        $this->request('POST', '/addons/extensions', ['id' => 'tickets', 'name' => 'Tickets', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        $enabled = $this->enableExtension('tickets', []);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    public function testObjectsAreCreatedQueriedOnIndexedFieldsAndDeleted(): void
    {
        $first = $this->record($this->call('open', ['Printer on fire', 9]));
        self::assertSame(['Printer on fire', 9, 'open', '2026-12-01', ['a'], null, 'ticket'], [$first['subject'], $first['priority'], $first['state'], $first['due'], $first['tags'], $first['body'], $first['type']]);
        self::assertIsInt($first['id']);
        $this->call('open', ['Coffee', 1]);
        $this->call('open', ['Server down', 7]);

        self::assertSame(['Printer on fire', 'Server down'], $this->call('urgent'));
        self::assertSame(3, $this->call('count_open'));
        $closed = $this->record($this->call('close', [$first['id']]));
        self::assertSame('closed', $closed['state']);
        self::assertSame(['Server down'], $this->call('urgent'));
        self::assertSame(2, $this->call('count_open'));

        $page = $this->record($this->call('page', [null]));
        self::assertCount(2, $page);
        $next = $this->record($this->call('page', [$page[1]]));
        self::assertCount(1, $next, 'the cursor is the last id seen');

        self::assertTrue($this->call('remove', [$first['id']]));
        self::assertFalse($this->call('remove', [$first['id']]));

        // PLAN 355: a text field holding digits is found as text, and a text field named "order" is not the
        // order reference.
        $this->call('coded', ['2', '7']);
        $this->call('coded', ['02', '7']);
        self::assertSame(['Coded 2'], $this->call('by_code', ['2']));
        self::assertSame(['Coded 02'], $this->call('by_code', ['02']));
        self::assertSame(['Coded 2', 'Coded 02'], $this->call('by_order_text', ['7']));
        self::assertSame([], $this->call('by_order_text', ['8']));

        $refused = $this->data($this->request('POST', '/addons/extensions/tickets/run', ['function' => 'bad_filter'], nonce: true));
        self::assertStringContainsString('"body" is not indexed', self::text($this->assoc($refused['failure'])['message']));
        $refused = $this->data($this->request('POST', '/addons/extensions/tickets/run', ['function' => 'bad_field'], nonce: true));
        self::assertStringContainsString('No field "colour" is declared', self::text($this->assoc($refused['failure'])['message']));

        $export = $this->data($this->request('GET', '/addons/extensions/tickets/data'));
        self::assertCount(4, (array) $export['objects']);
        $this->request('DELETE', '/addons/extensions/tickets', nonce: true);
        self::assertSame(404, $this->request('GET', '/addons/extensions/tickets/data')->get_status(), 'uninstalled, records and all');
    }

    /**
     * PLAN 758–769: pages that start where the last ended in any order, in and not in, null, the moments, and the
     * writes that count, upsert and change many at once.
     */
    public function testRecordsArePagedFilteredCountedAndChangedTogether(): void
    {
        $low = $this->record($this->call('open', ['Low', 1]));
        $this->call('open', ['Mid', 5]);
        $this->call('open', ['High', 9]);
        $this->call('open', ['Also mid', 5]);
        $this->call('coded', ['x-1', '']);

        $first = $this->assoc($this->call('ranked', [null]));
        self::assertSame([['High', 'Also mid'], true], [$first['subjects'], $first['more']], 'ties by id, as descending');
        $second = $this->assoc($this->call('ranked', [$first['next']]));
        self::assertSame(['Mid', 'Low'], $second['subjects'], 'the page after starts after the last');
        $third = $this->assoc($this->call('ranked', [$second['next']]));
        self::assertSame([['Coded x-1'], false, null], [$third['subjects'], $third['more'], $third['next']], 'a record with no priority comes last when descending');

        self::assertSame(['Low', 'Mid', 'High', 'Also mid', 'Coded x-1'], $this->call('states_in', [['open', 'waiting']]));
        self::assertSame(['Coded x-1'], $this->call('undated'));
        self::assertSame(['Low', 'Mid', 'High', 'Also mid'], $this->call('dated'));
        self::assertSame(5, $this->call('since', ['2000-01-01']));
        self::assertSame(0, $this->call('since', ['2999-01-01']));

        self::assertSame(3, $this->call('bump', [$low['id'], 2]));
        self::assertSame(2, $this->call('bump', [$low['id'], -1]));

        $made = $this->record($this->call('upsert_code', ['y-1', 'Made']));
        $kept = $this->record($this->call('upsert_code', ['y-1', 'Renamed']));
        self::assertSame([$made['id'], 'Renamed'], [$kept['id'], $kept['subject']], 'the same record, changed');

        self::assertSame(1, $this->call('close_low'), 'Low, at 2; records with no priority are not below 3');
        self::assertSame(['Mid', 'High', 'Also mid', 'Coded x-1', 'Renamed'], $this->call('not_closed'));
        self::assertSame(1, $this->call('drop_closed'));
        self::assertSame(5, $this->call('count_open'));
    }

    public function testUpsertsAtTheSameMomentMakeOneRecord(): void
    {
        $scan = AtOnce::request('POST', '/addons/x/tickets/scan', ['code' => 'z-1'], user: get_current_user_id());
        $answers = AtOnce::together($scan, $scan, $scan, $scan);

        self::assertSame([200, 200, 200, 200], array_column($answers, 'status'), (string) wp_json_encode($answers));
        self::assertCount(1, array_unique(array_map(static fn(array $answer): string => (string) wp_json_encode($answer['data']), $answers)), 'each answered the same record');
        self::assertSame(['Scanned'], $this->call('by_code', ['z-1']));

        // Two of one key, however they came to be, stop nothing: the older one is kept up.
        $this->call('coded', ['z-1', '']);
        $kept = $this->record($this->call('upsert_code', ['z-1', 'Renamed']));
        self::assertSame(['Renamed', 'Coded z-1'], $this->call('by_code', ['z-1']));
        self::assertSame($this->assoc($answers[0]['data'])['id'] ?? null, $kept['id']);
    }

    public function testAChangeDoesNotUndoAnIncrementMadeMeanwhile(): void
    {
        // PLAN 1088: this request read the record when it made it; another adds to it before this one changes it.
        $ticket = $this->record($this->call('open', ['Counted', 1]));
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $added = $wpdb->prepare("UPDATE %i SET data = JSON_SET(data, '\$.priority', 8) WHERE id = %d", $wpdb->prefix . 'orillacart_addon_records', $ticket['id']);
        self::assertIsString($added);
        $wpdb->query($added);

        $closed = $this->record($this->call('close', [$ticket['id']]));

        self::assertSame(['closed', 8], [$closed['state'], $closed['priority']], 'the change keeps what the other added');
    }

    public function testDatesWithoutAZoneAreTheShopsAndCompareAsMoments(): void
    {
        // PLAN 1087: the test site's shop is in Sofia, two hours ahead of UTC (tests/bootstrap.php); a moment
        // without a zone read as UTC's was two hours off.
        $shop = wp_timezone();
        self::assertNotSame(0, $shop->getOffset(new \DateTimeImmutable()), 'a shop whose zone is not UTC\'s');
        $this->call('open', ['Now', 1]);
        $aMinuteAgo = new \DateTimeImmutable('-1 minute')->setTimezone($shop)->format('Y-m-d H:i:s');
        $inAMinute = new \DateTimeImmutable('+1 minute')->setTimezone($shop)->format('Y-m-d H:i:s');
        self::assertSame([1, 0], [$this->call('since', [$aMinuteAgo]), $this->call('since', [$inAMinute])], 'the shop\'s wall clock, not UTC\'s');
        $all = $this->call('urgent_all');
        $made = $this->record(\is_array($all) ? $all[0] ?? null : null);
        $created = \is_string($made['created_at'] ?? null) ? $made['created_at'] : '';
        self::assertSame($shop->getOffset(new \DateTimeImmutable()), new \DateTimeImmutable($created)->getOffset(), 'given in the shop\'s zone, as time.now() writes a moment');
        self::assertSame([1, 0], [$this->call('since', [$created]), $this->call('since', [new \DateTimeImmutable($created)->modify('+1 second')->format(\DATE_ATOM)])]);
    }

    public function testFieldsOnAProductAreKeptPerExtension(): void
    {
        // A product's id: the fields are kept apart from the product, under the extension's name.
        $writing = self::kernel()->container()->get(AddOnProductWriting::class);
        self::assertInstanceOf(AddOnProductWriting::class, $writing);
        $product = $writing->create(new ProductDraft(name: 'Lead time lamp', price: '4.00'))->id;
        try {
            self::assertSame([3, ['lead_time' => 3]], $this->call('lead', [$product, 3]));
            self::assertSame([5, ['lead_time' => 5]], $this->call('lead', [$product, 5]), 'set again: one value');
            // Only on a product the shop has.
            $refused = $this->data($this->request('POST', '/addons/extensions/tickets/run', ['function' => 'lead', 'arguments' => [999999, 1]], nonce: true));
            self::assertStringContainsString('There is no product 999999 in this shop', self::text($this->assoc($refused['failure'])['message']));
        } finally {
            wp_delete_post($product, true);
        }
    }

    public function testHandlersRunInTheBackgroundAfterAnEventWhenPushedAndOnSchedule(): void
    {
        $this->call('later', ['Ada']);
        do_action('orillacart_order_placed', 4242);
        $work = OnTheSite::get(ExtensionWork::class);
        $work->schedules();
        $work->schedules();
        self::assertSame(0, $this->call('count_open'), 'nothing ran yet: the handlers wait for the queue');

        $runner = self::kernel()->container()->get(JobRunner::class);
        \assert($runner instanceof JobRunner);
        while ($runner->work([RunAddOnWork::QUEUE], 100, 'test')->count() > 0);

        self::assertSame(['Follow up Ada', 'Order 4242'], array_map(static fn(array $t): string => self::text($t['subject']), $this->rows($this->call('urgent_all'))), 'the job and the event');
        self::assertSame(1, $this->call('hourly_count'), 'the schedule ran once in the hour');
    }

    /**
     * PLAN 1004: a job queued before an update that adds a handler ahead of it runs the handler it was queued for,
     * and one whose handler the update took away fails instead of running another.
     */
    public function testAQueuedJobRunsItsOwnHandlerAfterAnUpdate(): void
    {
        $this->call('later', ['Ada']);
        do_action('orillacart_order_placed', 4242);
        $updated = str_replace(['job "follow_up"', 'on order_placed fn(event) { objects.ticket.create({ subject: "Order " ~ event.order, state: "open" }) }'], ['on order_paid fn(event) { objects.ticket.create({ subject: "Paid", state: "open" }) }' . "\n" . 'job "follow_up"', ''], self::SCRIPT);
        self::assertSame(200, $this->request('PUT', '/addons/extensions/tickets/files/main.ocs', ['content' => $updated], nonce: true)->get_status());
        $enabled = $this->enableExtension('tickets', []);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));

        $runner = self::kernel()->container()->get(JobRunner::class);
        \assert($runner instanceof JobRunner);
        while ($runner->work([RunAddOnWork::QUEUE], 100, 'test')->count() > 0);

        self::assertSame(['Follow up Ada'], array_map(static fn(array $t): string => self::text($t['subject']), $this->rows($this->call('urgent_all'))), 'the job ran its own handler, and the event whose handler went ran none');
    }

    /**
     * PLAN 332: the fields an extension declares on the shop's records are declared for the screens, shown in the
     * record's view, saved from the admin as the declaration takes them, exported and imported as columns, indexed
     * as facets when they say so, and in the templates' context.
     */
    public function testFieldsAreDeclaredShownSavedExportedIndexedAndInTemplates(): void
    {
        $declared = $this->request('GET', '/record-fields/products');
        $sections = $this->rows($this->data($declared)['sections'] ?? null);
        self::assertCount(1, $sections, (string) wp_json_encode($declared->get_data()));
        self::assertSame(['tickets', 'Tickets'], [$sections[0]['extension'], $sections[0]['name']]);
        $fields = [];
        foreach ($this->rows($sections[0]['fields']) as $field) {
            $fields[self::text($field['name'])] = $field;
        }
        self::assertSame(['lead_time', 'note', 'material', 'score'], array_keys($fields));
        self::assertSame(['number', 'Lead time', 'Days to make it', false, true], [$fields['lead_time']['kind'], $fields['lead_time']['label'], $fields['lead_time']['help'], $fields['lead_time']['readonly'], $fields['lead_time']['column']]);
        self::assertSame(['Note', false], [$fields['note']['label'], $fields['note']['column']], 'a label from the name; no column when it says so');
        self::assertSame([['wool', 'cotton'], true], [$fields['material']['of'], $fields['material']['filter']]);
        self::assertTrue($fields['score']['readonly']);
        self::assertSame(['courier_ref'], array_column($this->rows($this->rows($this->data($this->request('GET', '/record-fields/orders'))['sections'])[0]['fields']), 'name'));
        self::assertSame([], $this->data($this->request('GET', '/record-fields/customers'))['sections']);

        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Scarf', 'post_status' => 'publish']);
        self::assertIsInt($id);
        try {
            $saved = $this->request('PUT', "/products/{$id}", ['price' => '30', 'type' => 'virtual'], nonce: true);
            self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
            self::assertSame(['tickets' => ['lead_time' => null, 'note' => null, 'material' => null, 'score' => null]], $this->data($this->request('GET', "/products/{$id}"))['extensions'], 'every declared field, unset');

            $written = $this->request('PUT', "/products/{$id}/extensions/tickets", ['fields' => ['lead_time' => 3, 'material' => 'wool']], nonce: true);
            self::assertSame(200, $written->get_status(), (string) wp_json_encode($written->get_data()));
            self::assertSame(['lead_time' => 3, 'note' => null, 'material' => 'wool', 'score' => null], $this->data($written)['fields']);
            self::assertSame(422, $this->request('PUT', "/products/{$id}/extensions/tickets", ['fields' => ['material' => 'silk']], nonce: true)->get_status(), 'not one of the choices');
            self::assertSame(422, $this->request('PUT', "/products/{$id}/extensions/tickets", ['fields' => ['score' => 1]], nonce: true)->get_status(), 'readonly: the scripts write it');
            self::assertSame(422, $this->request('PUT', "/products/{$id}/extensions/tickets", ['fields' => ['colour' => 'red']], nonce: true)->get_status(), 'not declared');
            self::assertSame(422, $this->request('PUT', "/products/{$id}/extensions/other", ['fields' => []], nonce: true)->get_status(), 'no such extension');
            $before = $this->shown($id);
            self::assertSame(['lead_time' => 3, 'note' => null, 'material' => 'wool', 'score' => null], $before);
            $resaved = $this->request('PUT', "/products/{$id}", ['price' => '31', 'type' => 'virtual', 'updated_at' => $this->data($saved)['updated_at'] ?? null], nonce: true);
            self::assertSame(200, $resaved->get_status(), (string) wp_json_encode($resaved->get_data()));
            self::assertSame($before, $this->assoc($this->assoc($this->data($resaved)['extensions'] ?? null)['tickets'] ?? null), 'a save answers with the record as its view shows it: the screen keeping the answer keeps the fields');
            $this->call('lead', [$id, 5]);
            $after = $this->shown($id);
            self::assertSame(5, $after['lead_time'] ?? null, 'what a script writes is what the view shows');

            // A fresh container: the registry of the one that booted collected its providers before the extension was enabled.
            $export = self::kernel()->container()->get(ProductsExport::class);
            self::assertInstanceOf(ProductsExport::class, $export);
            $export->choose(new ChooseColumns(['id', 'x_tickets_lead_time', 'x_tickets_material']));
            $columns = (string) wp_json_encode($export->columns());
            self::assertStringContainsString('"x_tickets_lead_time"', $columns);
            self::assertStringContainsString('"Lead time"', $columns);
            self::assertStringContainsString('"x_tickets_material"', $columns);
            self::assertStringNotContainsString('x_tickets_note', $columns, 'column: false');
            $stream = fopen('php://memory', 'w+b');
            self::assertIsResource($stream);
            $export->export(new CsvFile($stream, headerIds: true));
            rewind($stream);
            $lines = explode("\n", trim(substr((string) stream_get_contents($stream), 3)));
            self::assertSame('id,x_tickets_lead_time,x_tickets_material', $lines[0]);
            self::assertContains("{$id},5,wool", $lines, 'the fields as cells of the file');

            $container = self::kernel()->container();
            $packages = OnTheSite::get(PackageService::class, $container);
            $registrant = OnTheSite::get(ScriptedRegistrant::class, $container);
            $fields = $container->get(RecordFields::class);
            self::assertInstanceOf(RecordFields::class, $fields);
            $column = null;
            $score = null;
            foreach ($packages->loaded() as $loaded) {
                foreach ($registrant->columns($loaded) as [$owner, $candidate]) {
                    if ($owner === 'product' && $candidate->id() === 'x_tickets_lead_time') {
                        $column = $candidate;
                    }
                    if ($owner === 'product' && $candidate->id() === 'x_tickets_score') {
                        $score = $candidate;
                    }
                }
            }
            self::assertInstanceOf(ScriptedFieldColumn::class, $column);
            self::assertSame(['x_tickets_lead_time', 'Lead time'], [$column->id(), $column->label()]);
            self::assertSame('', $column->value(new ProductItem($id, 77, 'Scarf – M', null, '30')), 'the product\'s, not its variations\'');
            $column->import(new ProductItem($id, null, 'Scarf', null, '30'), '8');
            // Read through the same container: the one that answers requests holds the value as it loaded it.
            self::assertSame(8.0, $fields->of('product', $id)['tickets']['lead_time'] ?? null, 'an imported cell');
            try {
                $column->import(new ProductItem($id, null, 'Scarf', null, '30'), 'soon');
                self::fail('a cell the field does not take is refused');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('not a number', $e->getMessage());
            }

            // One only the scripts write: its own cell brought back changes nothing, another is refused.
            self::assertInstanceOf(ScriptedFieldColumn::class, $score);
            $score->import(new ProductItem($id, null, 'Scarf', null, '30'), '');
            try {
                $score->import(new ProductItem($id, null, 'Scarf', null, '30'), '5');
                self::fail('a file wrote what only the extension writes');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('The field "Score" is written by the extension only.', $e->getMessage());
            }
            self::assertNull($fields->of('product', $id)['tickets']['score'] ?? null);

            $builder = self::kernel()->container()->get(DocumentBuilder::class);
            self::assertInstanceOf(DocumentBuilder::class, $builder);
            $document = $builder->build($id);
            self::assertNotNull($document);
            self::assertContains(['Material', 'wool'], array_map(static fn(DocumentOption $option): array => [$option->attribute, $option->name], $document->options), 'filter: true indexes the field as an attribute named by its label');
            self::assertNotContains('Lead time', array_column(array_map(static fn(DocumentOption $option): array => ['attribute' => $option->attribute], $document->options), 'attribute'));
            self::assertContains('Material', $this->data($this->request('GET', '/search-filters/attributes')), 'a search filter picks it as it picks an attribute');

            $catalog = self::kernel()->container()->get(ShopCatalog::class);
            $context = self::kernel()->container()->get(RecordFieldsContext::class);
            self::assertInstanceOf(ShopCatalog::class, $catalog);
            self::assertInstanceOf(RecordFieldsContext::class, $context);
            $offer = $catalog->offers([$id])[$id] ?? null;
            self::assertNotNull($offer);
            self::assertSame(['tickets' => ['product' => ['lead_time' => 8.0, 'note' => null, 'material' => 'wool', 'score' => null]]], $context->add('storefront/product.html.twig', ['offer' => $offer]));
            self::assertSame([], $context->add('storefront/_cart_items.html.twig', ['lines' => []]), 'a template without one of the shop\'s records gets nothing');
        } finally {
            wp_delete_post($id, true);
        }
    }

    /**
     * The extension's fields on the product, as its view shows them.
     *
     * @return array<string, mixed>
     */
    private function shown(int $product): array
    {
        return $this->assoc($this->assoc($this->data($this->request('GET', "/products/{$product}"))['extensions'] ?? null)['tickets'] ?? null);
    }

    /** @return array<mixed> */
    private function record(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    /** @param list<mixed> $arguments */
    private function call(string $function, array $arguments = []): mixed
    {
        $answer = $this->data($this->request('POST', '/addons/extensions/tickets/run', ['function' => $function, 'arguments' => $arguments], nonce: true));
        self::assertTrue($answer['ok'] ?? false, (string) wp_json_encode($answer));

        return $answer['result'];
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $value): array
    {
        $rows = [];
        foreach (\is_array($value) ? $value : [] as $row) {
            $rows[] = $this->assoc($row);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function assoc(mixed $value): array
    {
        $assoc = [];
        foreach (\is_array($value) ? $value : [] as $key => $item) {
            $assoc[(string) $key] = $item;
        }

        return $assoc;
    }
}
