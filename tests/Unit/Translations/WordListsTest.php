<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Word;
use OrillaCart\Extension\Translation\WordList;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Extension\HeldWords;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Extension\KeptWords;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Translations\Application\Dto\HeldThing;
use OrillaCart\Translations\Application\Dto\WordHolder;
use OrillaCart\Translations\Application\WordLists;
use PHPUnit\Framework\TestCase;

/** PLAN 1313: the words an add-on holds, translated by the owner in the shop and by the site's translation service. */
final class WordListsTest extends TestCase
{
    private KeptWords $kept;
    private FakeLanguages $shown;
    private FakeTranslationService $service;
    private HoldsWords $services;

    protected function setUp(): void
    {
        $this->shown = new FakeLanguages('en_US');
        $this->service = new FakeTranslationService();
        $this->service->active = true;
        $this->services = self::holder('bookings_service');
        $this->kept = new KeptWords(new FakeContentLanguages([new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch'), new Language('pl', 'pl_PL', 'Polski')]), $this->shown, $this->service, new HeldWords($this->services), new HeldWords(self::holder('bookings_room'), ownScreen: true));
    }

    public function testAWordIsReadInTheLanguageShownAndTheAddOnsOwnStandsOtherwise(): void
    {
        $words = $this->kept->lists->open($this->services);
        $words->save(1, ['name' => ['de_DE' => 'Haarschnitt'], 'seats' => ['pl_PL' => ['%d miejsce', '%d miejsca', '']]]);

        self::assertNull($words->text(1, 'name'), 'the default language: the add-on\'s own');
        $this->shown->locale = 'de_DE';
        self::assertSame('Haarschnitt', $words->text(1, 'name'));
        self::assertNull($words->text(1, 'about'), 'not translated');
        self::assertNull($words->text(2, 'name'), 'another thing\'s word is its own');
        self::assertNull($this->kept->lists->open(self::holder('bookings_room'))->text(1, 'name'), 'another kind\'s too');
        $this->shown->locale = 'pl_PL';
        self::assertSame(['%d miejsce', '%d miejsca', '%d miejsca'], [$words->plural(1, 'seats', 1), $words->plural(1, 'seats', 3), $words->plural(1, 'seats', 5)], 'an empty form takes the filled one before it');
    }

    public function testASaveKeepsWhatItDoesNotNameAndRemovesWhatIsEmpty(): void
    {
        $words = $this->kept->lists->open($this->services);
        $words->save(1, ['name' => ['de_DE' => 'Haarschnitt', 'pl_PL' => 'Strzyżenie'], 'about' => ['de_DE' => 'Kurz']]);
        $words->save(1, ['name' => ['pl_PL' => '', 'fr_FR' => 'Coupe']]);

        self::assertSame([
            'name' => ['de_DE' => ['Haarschnitt'], 'pl_PL' => ['']],
            'about' => ['de_DE' => ['Kurz'], 'pl_PL' => ['']],
            'seats' => ['de_DE' => ['', ''], 'pl_PL' => ['', '', '']],
        ], $words->translations(1), 'and a language the site does not have is left out');
        self::assertSame([], $words->translations(999), 'nothing is there');

        $words->forget(1);
        self::assertSame([], $this->kept->rows->all('addon_bookings_service', [1]));
    }

    public function testWhatCannotBeSavedIsRefusedInWordsAndNothingIsKept(): void
    {
        $words = $this->kept->lists->open($this->services);
        $refused = static function (int $id, array $given) use ($words): string {
            try {
                /** @var array<string, array<string, list<string>|string>> $given */
                $words->save($id, $given);
            } catch (Refused $e) {
                return "{$e->status} {$e->getMessage()}";
            }

            return 'saved';
        };

        self::assertSame('404 There is nothing with the id 999 to translate.', $refused(999, ['name' => ['de_DE' => 'x']]));
        self::assertSame('422 There is no word "price" to translate.', $refused(1, ['name' => ['de_DE' => 'x'], 'price' => ['de_DE' => 'x']]));
        self::assertSame('422 "Haircut" has 1 forms in Deutsch, not 2.', $refused(1, ['name' => ['de_DE' => ['x', 'y']]]));
        self::assertStringStartsWith('422 ', $refused(1, ['name' => ['de_DE' => str_repeat('x', 5001)]]));
        self::assertSame([], $this->kept->rows->all('addon_bookings_service', [1]));
    }

    public function testTheTranslationServiceGetsTheWordsOnceTheSaveIsKept(): void
    {
        $words = $this->kept->lists->open($this->services);
        $this->kept->transactions->run(function () use ($words): void {
            $words->changed(1);
            self::assertSame([], $this->service->packages, 'not before the change is kept');
        });
        self::assertSame(['Haircut', 'A cut and a wash', '%d seat', '%d seats'], array_values($this->service->words('addon_bookings_service', 1)));

        $this->service->finish('addon_bookings_service', 1, 'addon_bookings_service:1:word.name', 'de_DE', 'Haarschnitt');
        self::assertSame([1, 0], $this->kept->packages->pull());
        $this->shown->locale = 'de_DE';
        self::assertSame('Haarschnitt', $words->text(1, 'name'));

        $words->forget(1);
        self::assertSame([], $this->service->packages);
    }

    public function testEveryThingIsRegisteredWithTheServicePageAfterPage(): void
    {
        self::assertSame(2 * 130, $this->kept->packages->registerAll());
        self::assertArrayHasKey('addon_bookings_room:130', $this->service->packages);
    }

    public function testTheShopsScreenListsThingsAPageAtATimeAndLeavesOutThoseWithAScreenOfTheirOwn(): void
    {
        $lists = $this->kept->lists;
        self::assertEquals([new WordHolder('bookings_service', 'Booking service')], $lists->holders());

        $first = $lists->things($lists->holder('bookings_service'), 0);
        self::assertEquals([50, 50, new HeldThing(1, 'Haircut')], [\count($first->things), $first->next, $first->things[0]]);
        self::assertNull($lists->things($this->services, 100)->next, 'the last page');
        self::assertSame(['name', 'about', 'seats'], array_column($lists->show($this->services, 1)->words, 'key'), 'a word that says nothing is not listed');

        $this->expectException(NotFound::class);
        $lists->holder('bookings_room');
    }

    public function testTwoHoldersOfOneNameAreRefusedAndTheSecondAddOnIsLeftOutWhole(): void
    {
        $holds = fn(): Registrant => new readonly class ($this->services) implements Registrant {
            public function __construct(private HoldsWords $holder) {}

            public function register(Registry $registry): void
            {
                $registry->words($this->holder);
            }
        };
        $logger = new MemoryLogger();
        $registry = LoneRegistry::with($logger, [$holds(), $holds()], words: fn(): WordLists => $this->kept->lists);

        self::assertCount(1, $registry->heldWords());
        self::assertCount(1, $logger->records);
        $this->expectException(\LogicException::class);
        $registry->words($this->services);
    }

    public function testAWordsKeyIsHeldToItsShape(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Word("name\n", 'Haircut', 'Name');
    }

    /** 130 things, all called Haircut. */
    private static function holder(string $name): HoldsWords
    {
        return new readonly class ($name) implements HoldsWords {
            public function __construct(private string $name) {}

            public function name(): string
            {
                return $this->name;
            }

            public function label(): string
            {
                return 'Booking service';
            }

            public function words(int $id): ?WordList
            {
                return $id > 130 ? null : new WordList('Haircut', new Word('name', 'Haircut', 'Name'), new Word('about', 'A cut and a wash', 'Description', multiline: true), new Word('seats', '%d seat', 'Seats', plural: '%d seats'), new Word('note', ' ', 'Note'));
            }

            public function ids(int $after, int $limit): array
            {
                return \array_slice(range(1, 130), $after, $limit);
            }
        };
    }
}
