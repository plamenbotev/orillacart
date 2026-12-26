<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * `time`: moments as ISO 8601 strings in the shop's timezone, which compare as text. A script keeps no date
 * objects, only these strings.
 */
final readonly class TimeFunctions implements HostNamespace
{
    private const string FORMAT = 'Y-m-d\TH:i:sP';
    /** The most bytes one letter of a date format writes: `e`, a zone's name, at most 32; `r` 31. */
    private const int MOST_PER_LETTER = 40;
    /** The longest text read as a date or a moment. */
    private const int MOST_DATE = 200;

    public function __construct(private ClockInterface $clock) {}

    public function functions(): array
    {
        // Each only works a value out: none changes the shop or reaches outside it.
        return HostFunction::reading([
            new HostFunction('time.now', fn(Context $c): string => $this->clock->now()->format(self::FORMAT), 0, 0, 'time.now(): this moment, as "2026-11-07T09:30:00+02:00"'),
            new HostFunction('time.today', fn(Context $c): string => $this->clock->now()->format('Y-m-d'), 0, 0, 'time.today(): the day, as "2026-11-07"'),
            new HostFunction('time.parse', fn(Context $c, mixed $text): string => $this->moment($text)->format(self::FORMAT), 1, 1, 'time.parse(text): a date or moment written any usual way, as time.now() writes it; one without a zone is the shop\'s'),
            new HostFunction('time.add', fn(Context $c, mixed $moment, mixed $amount): string => self::add($this->moment($moment), $amount)->format(self::FORMAT), 2, 2, 'time.add(moment, "30 days"): the moment later by that much ("-2 hours" earlier); a month or a year later ends on the month\'s last day when the day is not in it ("2026-01-31" and "1 month" is "2026-02-28")'),
            new HostFunction('time.format', function (Context $c, mixed $moment, mixed $format): string {
                $format = Ops::text($format);
                // A letter of the format writes up to a whole zone's name ("America/Argentina/ComodRivadavia"): the
                // most it can make is asked before it is made.
                $c->makes(\strlen($format) * self::MOST_PER_LETTER);

                return $c->text($this->moment($moment)->format($format));
            }, 2, 2, 'time.format(moment, "d.m.Y"): the moment written with PHP\'s date format'),
            new HostFunction('time.diff', fn(Context $c, mixed $from, mixed $to): int => $this->moment($to)->getTimestamp() - $this->moment($from)->getTimestamp(), 2, 2, 'time.diff(from, to): the seconds between'),
        ]);
    }

    /**
     * The moment a text writes, in the shop's timezone unless it names its own. An empty text, or a date that is
     * not in the calendar ("2026-02-30", "2026-13-01"), is refused rather than taken as now or rolled over.
     */
    private function moment(mixed $value): \DateTimeImmutable
    {
        return self::momentIn(Ops::text($value), $this->clock->now()->getTimezone(), $this->clock->now());
    }

    /**
     * The moment a text writes, in this timezone unless it names its own; a script error when it writes none. What
     * the text leaves to the present ("tomorrow", "12:30", "+1 week", "now") is counted from $now when one is given:
     * the shop's clock, so a test or a replay with a set clock reads the same day every time.
     */
    public static function momentIn(string $text, \DateTimeZone $zone, ?\DateTimeImmutable $now = null): \DateTimeImmutable
    {
        $refused = new ScriptError(\sprintf('"%s" is not a date or a moment', mb_strimwidth($text, 0, 60, '…')));
        // No date is written in more than a line: PHP's reader takes a few times a text before it can refuse it.
        if (trim($text) === '' || \strlen($text) > self::MOST_DATE) {
            throw $refused;
        }
        try {
            $moment = new \DateTimeImmutable($text, $zone);
        } catch (\Exception) {
            throw $refused;
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw $refused;
        }
        $written = date_parse($text);
        $dated = $written['year'] !== false && $written['month'] !== false && $written['day'] !== false;
        if ($now === null || ($dated && !isset($written['relative']))) {
            return $moment;
        }
        // From the clock's moment, in the zone the text was read in; a date written without a time starts its day.
        $from = $now->setTimezone($moment->getTimezone());
        if ($dated && $written['hour'] === false) {
            $from = $from->setTime(0, 0);
        }
        try {
            return $from->modify($text);
        } catch (\Exception) {
            throw $refused;
        }
    }

    /** The moment later by an amount; by months or years the day is kept, or the month's last day when it has none. */
    private static function add(\DateTimeImmutable $moment, mixed $amount): \DateTimeImmutable
    {
        $text = Ops::text($amount);
        if (preg_match('/^([-+]?)\s*(\d+)\s+(second|minute|hour|day|week|month|year)s?$/D', $text, $m) !== 1) {
            throw new ScriptError(\sprintf('"%s" is not an amount of time such as "30 days" or "-2 hours"', mb_strimwidth($text, 0, 60, '…')));
        }
        if (\strlen($m[2]) > 6) {
            throw new ScriptError(\sprintf('"%s" is further than a moment can be moved: at most 999999 of a unit', $text));
        }
        $count = (int) $m[2] * ($m[1] === '-' ? -1 : 1);
        if ($m[3] !== 'month' && $m[3] !== 'year') {
            return $moment->modify(\sprintf('%+d %s', $count, $m[3]));
        }
        $months = $m[3] === 'year' ? $count * 12 : $count;
        $first = $moment->setDate((int) $moment->format('Y'), (int) $moment->format('n'), 1)->modify(\sprintf('%+d months', $months));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min((int) $moment->format('j'), (int) $first->format('t')));
    }
}
