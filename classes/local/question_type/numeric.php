<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_classpoll\local\question_type;

/**
 * Students enter a number. The projector shows how the numbers are spread.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class numeric extends base {
    /** @var float Largest number that is accepted, with either sign. */
    public const LIMIT = 1e9;

    /** @var int Decimals that are kept. */
    public const DECIMALS = 6;

    /** @var int Up to this many different numbers, each one gets its own bar. */
    private const MAXVALUES = 10;

    /** @var int Bars used for more numbers. */
    private const BINS = 8;

    /** @var float Room for rounding errors when numbers are compared. */
    private const EPSILON = 1e-7;

    #[\Override]
    public function max_length(): int {
        return 20;
    }

    #[\Override]
    public function clean_answer(string $answer): string {
        $number = self::parse($answer);
        if ($number === null) {
            throw new \moodle_exception('error:notanumber', 'mod_classpoll');
        }
        return self::format($number);
    }

    /**
     * Read a number with a point or a comma before the decimals.
     *
     * @param string $text Typed text.
     * @return float|null Null if this is not a number or it is too large.
     */
    public static function parse(string $text): ?float {
        $text = str_replace([',', ' '], ['.', ''], trim($text));
        if (!is_numeric($text) || abs((float) $text) > self::LIMIT) {
            return null;
        }
        return round((float) $text, self::DECIMALS);
    }

    /**
     * Write a number in the form that is stored, for example 3.5 or -2.
     *
     * @param float $number Number.
     * @param int $decimals Decimals, zeros at the end are left out.
     * @return string
     */
    public static function format(float $number, int $decimals = self::DECIMALS): string {
        $text = number_format($number, $decimals, '.', '');
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        return $text === '-0' ? '0' : $text;
    }

    #[\Override]
    public function describe(string $answer): string {
        return str_replace('.', get_string('decsep', 'langconfig'), $answer);
    }

    #[\Override]
    public function is_correct(string $answer): ?bool {
        if (!$this->question->correct) {
            return null;
        }
        return abs((float) $answer - $this->question->correct['value']) <= $this->question->correct['tolerance'] + self::EPSILON;
    }

    #[\Override]
    public function solution(): string {
        if (!$this->question->correct) {
            return '';
        }
        $solution = $this->describe(self::format((float) $this->question->correct['value']));
        $tolerance = self::format((float) $this->question->correct['tolerance']);
        return $tolerance === '0' ? $solution : $solution . ' ± ' . $this->describe($tolerance);
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        // Both rounds share their bars, otherwise they could not be compared.
        $numbers = self::expand($now);
        $all = array_merge($numbers, self::expand($before ?? []));
        sort($all);
        $groups = count(array_unique($all)) > self::MAXVALUES ? $this->ranges($all) : $this->values($all);
        $bars = [];
        foreach ($groups as $i => $group) {
            $count = self::count_in($now, $group);
            $bars[] = [
                'key' => 'n' . $i,
                'label' => $group['label'],
                'count' => $count,
                'percent' => self::percent($count, count($numbers)),
                'previous' => $before === null ? -1 : self::percent(self::count_in($before, $group), array_sum($before)),
                'correct' => $solved && $this->contains_solution($group),
            ];
        }
        return ['bars' => $bars, 'note' => $this->averages($numbers)];
    }

    /**
     * List every number as often as it was given.
     *
     * @param int[] $counts Number => how often it was given.
     * @return float[]
     */
    private static function expand(array $counts): array {
        $numbers = [];
        foreach ($counts as $number => $count) {
            array_push($numbers, ...array_fill(0, $count, (float) $number));
        }
        return $numbers;
    }

    /**
     * One group per number.
     *
     * @param float[] $numbers Sorted numbers.
     * @return array[] Groups with from, to, last and label. See {@see self::ranges()}.
     */
    private function values(array $numbers): array {
        return array_map(fn(float $number): array => [
            'from' => $number,
            'to' => $number,
            'last' => true,
            'label' => $this->describe(self::format($number)),
        ], array_values(array_unique($numbers)));
    }

    /**
     * Ranges of the same width that cover all numbers.
     *
     * One absurd answer must not squeeze all others into a single bar. Numbers far away from the middle half are therefore
     * added to the first or last range, which is then open.
     *
     * @param float[] $numbers Sorted numbers.
     * @return array[] Groups with from, to, last (whether the upper end belongs to the range) and label.
     */
    private function ranges(array $numbers): array {
        [$min, $max] = [$numbers[0], end($numbers)];
        $lower = $numbers[intdiv(count($numbers), 4)];
        $upper = $numbers[intdiv(3 * count($numbers), 4)];
        $low = max($min, $lower - 3 * ($upper - $lower));
        $high = min($max, $upper + 3 * ($upper - $lower));
        if ($high <= $low) {
            [$low, $high] = [$min, $max];
        }
        $width = ($high - $low) / self::BINS;
        $decimals = min(self::DECIMALS, max(0, 1 - (int) floor(log10($width))));
        $write = fn(float $number): string => $this->describe(self::format($number, $decimals));
        $ranges = [];
        for ($i = 0; $i < self::BINS; $i++) {
            $from = $low + $i * $width;
            $to = $low + ($i + 1) * $width;
            $first = $i === 0 && $min < $low;
            $last = $i === self::BINS - 1;
            $ranges[] = [
                'from' => $first ? $min : $from,
                'to' => $last ? $max : $to,
                'last' => $last,
                'label' => match (true) {
                    $first => '< ' . $write($to),
                    $last && $max > $high => '≥ ' . $write($from),
                    default => $write($from) . ' – ' . $write($to),
                },
            ];
        }
        return $ranges;
    }

    /**
     * How many answers fall into a group.
     *
     * @param int[] $counts Number => how often it was given.
     * @param array $group Group.
     * @return int
     */
    private static function count_in(array $counts, array $group): int {
        $sum = 0;
        foreach ($counts as $number => $count) {
            $below = $group['last'] ? (float) $number <= $group['to'] : (float) $number < $group['to'];
            if ($below && (float) $number >= $group['from']) {
                $sum += $count;
            }
        }
        return $sum;
    }

    /**
     * Whether a group contains correct numbers.
     *
     * @param array $group Group.
     * @return bool
     */
    private function contains_solution(array $group): bool {
        if (!$this->question->correct) {
            return false;
        }
        ['value' => $value, 'tolerance' => $tolerance] = $this->question->correct;
        $below = $group['last']
            ? $value - $tolerance <= $group['to'] + self::EPSILON
            : $value - $tolerance < $group['to'] - self::EPSILON;
        return $below && $value + $tolerance >= $group['from'] - self::EPSILON;
    }

    /**
     * Average and median in words.
     *
     * @param float[] $numbers Numbers.
     * @return string Empty if there are none.
     */
    private function averages(array $numbers): string {
        if (!$numbers) {
            return '';
        }
        sort($numbers);
        $count = count($numbers);
        $median = ($numbers[intdiv($count - 1, 2)] + $numbers[intdiv($count, 2)]) / 2;
        return get_string('averages', 'mod_classpoll', [
            'mean' => $this->describe(self::format(array_sum($numbers) / $count, 2)),
            'median' => $this->describe(self::format($median, 2)),
        ]);
    }
}
