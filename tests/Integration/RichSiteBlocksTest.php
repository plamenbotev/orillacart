<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Storefront\BlockPlace;
use OrillaCart\Platform\WordPress\Storefront\AddOnBlockPatterns;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\AddOnSiteBlocks;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedBlockPattern;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedProvider;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedSiteBlock;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRegistrant;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * Design 73: blocks for complex layouts. A site block's own kinds of settings, checked as the block gets them; blocks
 * inside it; where it is; nothing of its code on the page it is placed on (design 83); its own editing screen in a frame; and an
 * extension's block patterns, which hold nothing that runs.
 */
final class RichSiteBlocksTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "blocks" {
          name: "Blocks"
          needs: { assets: serve }
        }
        on person_erased fn() { return "nothing" }
        site_block "tabs" {
          title: "Tabs", description: "Tabs of blocks", inner: true
          editor: "tabs-editor.js"
          settings: {
            accent: color { label: "Accent" }, more: link { label: "More" }, hero: image { label: "Hero" },
            pick: product { label: "Product" }, group: category { label: "Category" }, intro: rich_text { label: "Intro" },
            tabs: list { label: "Tabs", fields: { title: text { label: "Title" }, icon: image { label: "Icon" } } }
          }
          fn render(settings, context) {
            return "<div class='tabs' data-x-blocks-post='" ~ str(context.post_id ?? 0) ~ "' data-wp-bind--srcdoc='context.h' data-post='1'>" ~ context.content ~ "</div>"
          }
        }
        site_block "titled" {
          title: "Titled", inner: true, beside: { "cart-totals": "after" }
          fn render(settings, context) { return "<div title=\"" ~ context.content ~ "\">Titled</div>" }
        }
        site_block "counter" {
          title: "Counter", template: "counter.html", assets: ["counter.js", "counter.css"]
          settings: { start: text { label: "Start" } }
          fn render(settings, context) { return { start: settings.start } }
        }
        site_block "wrap" {
          title: "Wrap", template: "counter.html", assets: ["counter.js"], height: 320, meanwhile: "plain.html"
          fn render(settings) { return { start: settings.start } }
        }
        site_block "card" {
          title: "Card", template: "counter.html"
          fn render(settings) { return { start: "plain" } }
        }
        pattern "hero" { title: "Hero", description: "A big start", categories: ["banner"], file: "patterns/hero.html" }
        pattern "bad" { title: "Bad", file: "patterns/bad.html" }
        pattern "hidden" { title: "Hidden", file: "patterns/hidden.html" }
        pattern "called" { title: "Called", file: "patterns/called.html" }
        OCS;

    private PackageService $packages;
    private ScriptedRegistrant $registrant;
    /** @var list<int> what a test made in WordPress, removed after it */
    private array $posts = [];
    /** @var list<int> */
    private array $terms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $container = self::kernel()->container();
        $packages = OnTheSite::get(PackageService::class, $container);
        $this->packages = $packages;
        $registrant = OnTheSite::get(ScriptedRegistrant::class, $container);
        $this->registrant = $registrant;
        $this->request('DELETE', '/addons/extensions/blocks', nonce: true);
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'blocks', 'name' => 'Blocks', 'files' => [
            'main.ocs' => self::SCRIPT,
            'templates/plain.html' => '<p onclick="alert(1)"><b>{{ start }}</b></p>',
            'templates/counter.html' => '<form id="f"><b>{{ start }}</b></form>',
            'assets/counter.js' => 'orillacart.page',
            'assets/counter.css' => 'b { color: green }',
            'assets/tabs-editor.js' => 'window.orillacart.block.get()',
            'patterns/hero.html' => '<!-- wp:paragraph --><p onclick="go()">Hello</p><!-- /wp:paragraph -->',
            'patterns/bad.html' => '<!-- wp:paragraph {"content":"<img src=x onerror=go()>"} --><p>Hi</p><!-- /wp:paragraph -->',
            // A comment parse_blocks skips in the file, which the cleaning writes anew as a block (PLAN 962 review).
            'patterns/hidden.html' => '<!--wp:search {"label":"<a data-wp-bind--href=\\"context.u\\">Search</a>","buttonPosition":"button-only"} /-->',
            // The search block prints its label as it is, after the cleaning: the page's content then runs it.
            'patterns/called.html' => '<!-- wp:search {"label":"[audio src=https://e.example/a.mp3]"} /-->',
        ]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $enabled = $this->enableExtension('blocks', ['assets']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $id) {
            get_post_type($id) === 'attachment' ? wp_delete_attachment($id, true) : wp_delete_post($id, true);
        }
        foreach ($this->terms as $id) {
            wp_delete_term($id, ProductCategoryTaxonomy::NAME);
        }
        $this->posts = $this->terms = [];
        $this->request('DELETE', '/addons/extensions/blocks', nonce: true);
        parent::tearDown();
    }

    public function testAScriptsBlockNamesTheShopsBlocksItStandsBeside(): void
    {
        $titled = $this->provider('titled');
        self::assertInstanceOf(ScriptedSiteBlock::class, $titled);
        self::assertSame(['cart-totals' => 'after'], $titled->beside());
        self::assertSame([], $this->tabs()->beside());
        foreach (ScriptReference::BESIDE as $name) {
            self::assertTrue(\WP_Block_Type_Registry::get_instance()->is_registered('orillacart/' . $name), $name);
        }
    }

    public function testABlocksOwnKindsOfSettingsAreCheckedAsTheBlockGetsThem(): void
    {
        $tabs = $this->tabs();
        self::assertSame(
            [['accent', 'color'], ['more', 'link'], ['hero', 'image'], ['pick', 'product'], ['group', 'category'], ['intro', 'rich_text'], ['tabs', 'list']],
            array_map(static fn(Setting $s): array => [$s->key, $s->type], $tabs->settings()),
        );
        self::assertSame([['title', 'text'], ['icon', 'image']], array_map(static fn(Setting $s): array => [$s->key, $s->type], $tabs->settings()[6]->fields));

        $image = $this->image();
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_status' => 'publish', 'post_title' => 'Lamp']);
        $draft = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_status' => 'draft', 'post_title' => 'Draft']);
        $term = wp_insert_term('Lamps ' . wp_generate_password(6, false), ProductCategoryTaxonomy::NAME);
        self::assertIsArray($term);
        self::assertIsInt($product);
        self::assertIsInt($draft);
        $this->posts = [...$this->posts, $product, $draft];
        $this->terms[] = $term['term_id'];

        $values = AddOnSiteBlocks::values($tabs, [
            'accent' => '#1E40AF', 'more' => 'javascript:alert(1)', 'hero' => $image, 'pick' => $product, 'group' => $term['term_id'],
            'intro' => '<p onclick="x()">Hi</p><script>1</script>',
            'tabs' => [['title' => 'One', 'icon' => $image, 'extra' => 'no'], 'junk', ['title' => ['not text']]],
            'unknown' => 'left out',
        ]);
        self::assertSame('#1e40af', $values['accent']);
        self::assertArrayNotHasKey('more', $values, 'a javascript: address is no link');
        self::assertIsArray($values['hero']);
        self::assertSame($image, $values['hero']['id']);
        self::assertIsString($values['hero']['url'] ?? null);
        self::assertStringContainsString('/hero-', $values['hero']['url']);
        self::assertSame([$product, $term['term_id']], [$values['pick'], $values['group']]);
        // WordPress 7.2 drops a script's text with its tag; before it the text stayed.
        self::assertIsString($values['intro']);
        self::assertMatchesRegularExpression('~^<p>Hi</p>1?$~', $values['intro'], 'formatted text is cleaned as a post');
        $items = $values['tabs'];
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame('One', $first['title'] ?? null);
        $icon = $first['icon'] ?? null;
        self::assertIsArray($icon);
        self::assertSame($image, $icon['id'] ?? null);
        self::assertArrayNotHasKey('extra', $first);
        self::assertSame([[], []], [$items[1] ?? null, $items[2] ?? null], 'an item is its fields, checked as settings');
        self::assertArrayNotHasKey('unknown', $values);

        $others = AddOnSiteBlocks::values($tabs, ['more' => '/cart?x=1', 'pick' => $draft, 'accent' => 'red']);
        self::assertSame(['more' => '/cart?x=1'], $others, 'a draft is no product to show, "red" no colour');
    }

    public function testABlockHoldsBlocksKnowsWhereItIsAndBringsNoCodeToThePage(): void
    {
        $tabs = $this->tabs();
        self::assertTrue($tabs->inner());

        $html = $tabs->renderIn([], new BlockPlace(5, false, '<p>inner</p><script src="/shop-block.js"></script>'));
        self::assertStringStartsWith('<div class="orillacart-extension" data-orillacart-extension="blocks" style="contain: paint; isolation: isolate"><div class="tabs" data-x-blocks-post="5"><p>inner</p><script src="/shop-block.js"></script></div></div>', $html, 'the inner blocks are the owner\'s, printed as they are; of data attributes only the extension\'s own stay (PLAN 959)');
        self::assertStringNotContainsString('/orillacart/extensions/', $html, 'no script or stylesheet of the extension\'s on the page');

        $editor = $tabs->editor();
        self::assertNotNull($editor);
        self::assertSame('blocks', $editor->extension, 'the frame may call this extension\'s routes');
        self::assertStringContainsString("connect-src 'none'", html_entity_decode($editor->document, \ENT_QUOTES | \ENT_HTML5));
        // The editor's screen and its script are data for the frame's own script, which runs it in a worker (design 83).
        self::assertSame(1, preg_match('#<script type="application/json" id="orillacart-frame">([^<]*)</script>#', $editor->document, $match));
        $given = json_decode($match[1], true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($given);
        self::assertSame('<div id="editor"></div>', $given['screen'] ?? null);
        self::assertIsArray($given['scripts'] ?? null);
        self::assertSame(['blocks/tabs-editor.js'], array_column($given['scripts'], 'name'));
        self::assertStringNotContainsString('/orillacart/extensions/', $editor->document, 'no address of the extension\'s script');
    }

    /** Design 83: a block that names files of its own shows in a frame, and none where a shopper pays or signs in. */
    public function testABlockWithFilesOfItsOwnShowsInAFrame(): void
    {
        $counter = $this->provider('counter');
        self::assertInstanceOf(ScriptedSiteBlock::class, $counter);
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_status' => 'publish', 'post_title' => 'Lamp']);
        self::assertIsInt($product);
        $checkout = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pay', 'post_content' => '<!-- wp:orillacart/checkout /-->']);
        self::assertIsInt($checkout);
        array_push($this->posts, $product, $checkout);

        $query = $GLOBALS['wp_query'];
        $GLOBALS['wp_query'] = new \WP_Query(['p' => $product, 'post_type' => ProductPostType::NAME]);
        $html = $counter->render(['start' => '</script><b>']);
        self::assertMatchesRegularExpression('/^<div class="orillacart-extension" data-orillacart-extension="blocks" style="contain: paint; isolation: isolate"><div data-orillacart-stays="[0-9a-f]{16}">' . preg_quote('<iframe class="orillacart-extension-frame" data-orillacart-frame data-orillacart-theme data-product="' . $product . '" data-extension="blocks" data-embeds="" data-extension-name="Blocks" sandbox="allow-scripts" ', '/') . '/', $html);
        self::assertStringContainsString(' title="Counter" ', $html);
        self::assertStringNotContainsString('<script', $html, 'nothing of it runs in the page');
        self::assertSame(1, preg_match('#data-document="([^"]*)"#', $html, $match));
        $document = html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5);
        self::assertStringContainsString('<!--orillacart-theme-->', $document, 'the place the page\'s script puts the theme in (PLAN 1284)');
        self::assertSame(1, preg_match('#<body><script type="application/json" id="orillacart-frame">([^<]*)</script>#', $document, $match), 'not the admin\'s styles');
        $given = json_decode($match[1], true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($given);
        self::assertSame(['product' => $product, 'category' => null], $given['page'] ?? null);
        self::assertSame('<form id="f"><b>&lt;/script&gt;&lt;b&gt;</b></form>', $given['screen'] ?? null);
        self::assertTrue(wp_script_is('orillacart-extension-storefront', 'enqueued'));
        // The page names its script, by address and hash, and holds none of its text (PLAN 1291).
        self::assertArrayNotHasKey('scripts', $given);
        self::assertStringNotContainsString('orillacart.page', $html);
        self::assertStringContainsString('<!--orillacart-scripts-->', $document);
        self::assertSame(1, preg_match('#data-scripts="([^"]*)"#', $html, $match));
        $named = json_decode(html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($named);
        self::assertCount(1, $named, 'its stylesheet is the frame\'s own to load');
        self::assertIsArray($named[0]);
        self::assertSame(['blocks/counter.js', 'sha256-' . base64_encode(hash('sha256', 'orillacart.page', true))], [$named[0]['name'] ?? null, $named[0]['integrity'] ?? null]);
        self::assertIsString($named[0]['url'] ?? null);
        self::assertMatchesRegularExpression('#/orillacart/extensions/blocks/counter-[0-9a-f]{12}\.js\z#', $named[0]['url']);

        // Uploads on another host: the page's script may not read them, so the frame's page holds the text.
        $elsewhere = static fn(array $uploads): array => ['baseurl' => 'https://cdn.example/uploads'] + $uploads;
        add_filter('upload_dir', $elsewhere);
        try {
            $html = $counter->render(['start' => '1']);
        } finally {
            remove_filter('upload_dir', $elsewhere);
        }
        self::assertStringNotContainsString('data-scripts', $html);
        self::assertStringContainsString('orillacart.page', $html);

        $wrap = $this->provider('wrap');
        self::assertInstanceOf(ScriptedSiteBlock::class, $wrap);
        $html = $wrap->render(['start' => 'Blue']);
        self::assertStringContainsString('<div data-orillacart-meanwhile style="min-height:320px"><p><b>Blue</b></p></div><iframe ', $html, 'plain HTML of the page, cleaned, until the frame shows (PLAN 1424)');
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringContainsString('border:0;height:0px"', $html);
        self::assertStringContainsString('&quot;waits&quot;:true', $html);

        $GLOBALS['wp_query'] = new \WP_Query(['page_id' => $checkout]);
        $beside = $counter->render(['start' => '1']);
        $GLOBALS['wp_query'] = $query;
        self::assertSame('', $beside, 'no frame beside a checkout, whatever page it is on');

        $card = $this->provider('card');
        self::assertInstanceOf(ScriptedSiteBlock::class, $card);
        self::assertStringContainsString('<b>plain</b>', $card->render([]));
        self::assertStringNotContainsString('<form', $card->render([]), 'a template with no files of its own is HTML of the page');
    }

    public function testTheInnerBlocksGoWhereAnElementsContentIsNeverInsideATag(): void
    {
        $titled = $this->provider('titled');
        self::assertInstanceOf(ScriptedSiteBlock::class, $titled);

        // An inner block's class, as a pattern or the owner may write it: its quote would close the title and
        // the rest be attributes of the extension's element (PLAN 885).
        $html = $titled->renderIn([], new BlockPlace(5, false, '<p class="x onfocus=alert(document.domain) autofocus tabindex=0 y=">hi</p>'));
        $tags = new \WP_HTML_Tag_Processor($html);
        $seen = [];
        while ($tags->next_tag()) {
            $seen[] = [$tags->get_tag(), $tags->get_attribute_names_with_prefix('')];
        }
        self::assertSame([['DIV', ['class', 'data-orillacart-extension', 'style']], ['P', ['class']]], $seen, $html);
    }

    public function testAPatternHoldsNothingThatRuns(): void
    {
        $hero = $this->provider('blocks_hero');
        self::assertInstanceOf(ScriptedBlockPattern::class, $hero);
        self::assertSame(['Hero', 'A big start', ['banner']], [$hero->title(), $hero->description(), $hero->categories()]);
        self::assertSame('<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->', AddOnBlockPatterns::content($hero));

        $bad = $this->provider('blocks_bad');
        self::assertInstanceOf(ScriptedBlockPattern::class, $bad);
        self::assertNull(AddOnBlockPatterns::content($bad), 'a block may print an attribute as it is: HTML there is refused');
        foreach (['blocks_hidden' => 'a block comment written anew is checked as written', 'blocks_called' => 'a shortcode in an attribute is refused'] as $id => $why) {
            $pattern = $this->provider($id);
            self::assertInstanceOf(ScriptedBlockPattern::class, $pattern);
            self::assertNull(AddOnBlockPatterns::content($pattern), $why);
        }
    }

    public function testTheGuidesLayoutBlockPassesTheCheck(): void
    {
        $guide = (string) file_get_contents(\dirname(__DIR__, 2) . '/companions/orillacart-extensions/docs/extension-scripts-guide.md');
        $start = strpos($guide, "site_block \"tabs\" {\n  title: \"Tabs\"\n");
        self::assertIsInt($start);
        $end = strpos($guide, '```', $start);
        self::assertIsInt($end);
        $script = "extension \"guide\" { name: \"Guide\", needs: { assets: serve } }\non person_erased fn() { return \"nothing\" }\n" . substr($guide, $start, $end - $start);

        $checked = $this->data($this->request('POST', '/addons/extensions/script-check', ['files' => ['main.ocs' => $script], 'id' => 'draft'], nonce: true));
        self::assertSame([], $checked['findings'] ?? null);
    }

    private function tabs(): ScriptedSiteBlock
    {
        $tabs = $this->provider('tabs');
        self::assertInstanceOf(ScriptedSiteBlock::class, $tabs);

        return $tabs;
    }

    private function provider(string $id): ScriptedProvider
    {
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($this->registrant->providers($loaded) as $provider) {
                if ($provider->id() === $id) {
                    return $provider;
                }
            }
        }
        self::fail("No provider {$id}");
    }

    /** An image of the media library. */
    private function image(): int
    {
        $uploads = wp_upload_dir();
        $file = $uploads['path'] . '/hero-' . wp_generate_password(6, false) . '.png';
        file_put_contents($file, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true));
        $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Hero', 'post_status' => 'inherit'], $file);
        self::assertIsInt($id);
        $this->posts[] = $id;
        wp_update_attachment_metadata($id, ['width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path($file)]);

        return $id;
    }
}
