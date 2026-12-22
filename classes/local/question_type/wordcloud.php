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
 * Students enter a word or a short phrase. The projector shows frequent ones larger.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class wordcloud extends base {
    /** @var int Most words on the projector. */
    public const MAXWORDS = 40;

    /** @var int Number of sizes. */
    private const SIZES = 5;

    #[\Override]
    public function max_length(): int {
        return 30;
    }

    #[\Override]
    public function clean_answer(string $answer): string {
        return self::clean_line($answer, $this->max_length());
    }

    /**
     * Count words that differ only in capital letters together, under the spelling used most.
     *
     * @param int[] $counts Stored answer => number of students.
     * @return int[] Word => number of students.
     */
    #[\Override]
    public function merge_counts(array $counts): array {
        arsort($counts);
        $spellings = [];
        $merged = [];
        foreach ($counts as $word => $count) {
            $spelling = $spellings[\core_text::strtolower((string) $word)] ??= $word;
            $merged[$spelling] = ($merged[$spelling] ?? 0) + $count;
        }
        return $merged;
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        arsort($now);
        $now = array_slice($now, 0, self::MAXWORDS, true);
        $most = $now ? max($now) : 0;
        $words = [];
        foreach ($now as $word => $count) {
            $words[] = [
                'text' => (string) $word,
                'count' => $count,
                'size' => $most > 1 ? 1 + (int) round((self::SIZES - 1) * ($count - 1) / ($most - 1)) : 2,
            ];
        }
        // In alphabetical order words stay near their place while more answers come in.
        \core_collator::asort_array_of_arrays_by_key($words, 'text');
        return ['words' => array_values($words)];
    }
}
