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
 * Students mark a place in a picture. The projector shows a heat map.
 *
 * Places are stored as thousandths of the width and the height, counted from the upper left corner. The correct answer is a list
 * of rectangles in the same unit, each with x, y, w and h.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class picture extends base {
    /** @var int Width and height of a picture in the unit of places. */
    public const SCALE = 1000;

    /** @var int Most correct areas. */
    public const MAXAREAS = 10;

    /** @var int Smallest side of a correct area. A finger cannot hit less. */
    private const MINSIDE = 10;

    /** @var int Side of the squares whose answers become one spot of the heat map. */
    private const SPOTSIZE = 20;

    /** @var int Side of the squares that are compared to find the most popular place. */
    private const REGIONSIZE = 100;

    #[\Override]
    public function clean_answer(string $answer): string {
        if (!preg_match('/^(\d{1,4}),(\d{1,4})$/', $answer, $parts) || max((int) $parts[1], (int) $parts[2]) > self::SCALE) {
            throw new \invalid_parameter_exception('Not a place in the picture');
        }
        return (int) $parts[1] . ',' . (int) $parts[2];
    }

    #[\Override]
    public function describe(string $answer): string {
        return self::position(...self::parse($answer));
    }

    #[\Override]
    public function is_correct(string $answer): ?bool {
        if (!$this->question->correct) {
            return null;
        }
        [$x, $y] = self::parse($answer);
        foreach ($this->question->correct as $area) {
            if ($x >= $area['x'] && $x <= $area['x'] + $area['w'] && $y >= $area['y'] && $y <= $area['y'] + $area['h']) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function solution(): string {
        return implode('; ', array_map(
            fn(array $area): string => self::position($area['x'] + $area['w'] / 2, $area['y'] + $area['h'] / 2),
            $this->question->correct
        ));
    }

    /**
     * Counts in one line: the most popular place. A list of all places would tell nothing.
     *
     * @param int[] $counts Place => number of students.
     * @return string
     */
    #[\Override]
    public function describe_counts(array $counts): string {
        if (!$counts) {
            return '';
        }
        $regions = self::group($counts, self::REGIONSIZE);
        $most = array_reduce($regions, fn(?array $best, array $one): array => $one['count'] > ($best['count'] ?? 0) ? $one : $best);
        return get_string('picture:most', 'mod_classpoll', [
            'position' => self::position($most['x'], $most['y']),
            'percent' => self::percent($most['count'], array_sum($counts)),
        ]);
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        $notes = [$this->describe_counts($now)];
        if ($solved && $now && $this->question->correct) {
            $notes[] = get_string($before ? 'picture:hits_before' : 'picture:hits', 'mod_classpoll', [
                'percent' => $this->hits($now),
                'before' => $before ? $this->hits($before) : 0,
            ]);
        }
        return [
            'spots' => self::group($now, self::SPOTSIZE),
            'areas' => $solved ? $this->question->correct : [],
            'note' => implode(' ', array_filter($notes)),
        ];
    }

    /**
     * Check areas that were entered.
     *
     * @param array[] $rows Areas with x, y, w and h in percent.
     * @return array[] Areas as they are stored. What lies outside the picture is cut off, what is too small is left out.
     */
    public static function clean_areas(array $rows): array {
        $areas = [];
        foreach ($rows as $row) {
            $edges = fn(string $start, string $size): array => array_map(
                fn(float $edge): int => (int) round(min(100, max(0, $edge)) * self::SCALE / 100),
                [(float) $row[$start], (float) $row[$start] + (float) $row[$size]]
            );
            [$left, $right] = $edges('x', 'w');
            [$top, $bottom] = $edges('y', 'h');
            if ($right - $left >= self::MINSIDE && $bottom - $top >= self::MINSIDE) {
                $areas[] = ['x' => $left, 'y' => $top, 'w' => $right - $left, 'h' => $bottom - $top];
            }
        }
        return array_slice($areas, 0, self::MAXAREAS);
    }

    /**
     * Picture with places and areas for the template mod_classpoll/picture.
     *
     * @param string $url Address of the picture, empty if there is none.
     * @param string $text Description.
     * @param array[] $spots Places, each with x and y.
     * @param array[] $areas Areas, each with x, y, w and h.
     * @return array|null Null if there is no picture.
     */
    public static function overlay(string $url, string $text, array $spots, array $areas): ?array {
        if ($url === '') {
            return null;
        }
        $percent = fn(array $item): array => array_map(
            fn(int|float $value): float => round($value * 100 / self::SCALE, 1),
            array_intersect_key($item, ['x' => 0, 'y' => 0, 'w' => 0, 'h' => 0])
        );
        return [
            'url' => $url,
            'text' => $text,
            'spots' => array_map($percent, array_values($spots)),
            'areas' => array_map($percent, array_values($areas)),
        ];
    }

    /**
     * Read a stored place.
     *
     * @param string $answer Stored answer.
     * @return int[] Distance from the left and from the top.
     */
    public static function parse(string $answer): array {
        return array_map('intval', explode(',', $answer));
    }

    /**
     * Share of answers in a correct area.
     *
     * @param int[] $counts Place => number of students.
     * @return int Percentage.
     */
    private function hits(array $counts): int {
        $right = array_filter($counts, fn(string $answer): bool => $this->is_correct($answer) === true, ARRAY_FILTER_USE_KEY);
        return self::percent(array_sum($right), array_sum($counts));
    }

    /**
     * Combine places that are close to each other.
     *
     * @param int[] $counts Place => number of students.
     * @param int $size Side of the squares that are combined.
     * @return array[] Each with x and y, the average of the places, and count.
     */
    private static function group(array $counts, int $size): array {
        $groups = [];
        foreach ($counts as $answer => $count) {
            [$x, $y] = self::parse($answer);
            $group = &$groups[intdiv($x, $size) . ',' . intdiv($y, $size)];
            $group ??= ['x' => 0, 'y' => 0, 'count' => 0];
            $group['x'] += $x * $count;
            $group['y'] += $y * $count;
            $group['count'] += $count;
            unset($group);
        }
        return array_values(array_map(fn(array $group): array => [
            'x' => (int) round($group['x'] / $group['count']),
            'y' => (int) round($group['y'] / $group['count']),
            'count' => $group['count'],
        ], $groups));
    }

    /**
     * A place in words.
     *
     * @param int|float $x Distance from the left.
     * @param int|float $y Distance from the top.
     * @return string
     */
    private static function position(int|float $x, int|float $y): string {
        return get_string('picture:position', 'mod_classpoll', [
            'left' => (int) round($x * 100 / self::SCALE),
            'top' => (int) round($y * 100 / self::SCALE),
        ]);
    }
}
