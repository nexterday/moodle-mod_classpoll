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

use mod_classpoll\local\word_filter;
use mod_classpoll\local\word_normaliser;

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
     * Count words that mean the same together, under the spelling used most.
     *
     * @param int[] $counts Stored answer => number of students.
     * @param string $language Language of the course.
     * @return int[] Word => number of students. Offensive words and words without meaning are counted under an empty key.
     */
    #[\Override]
    public function merge_counts(array $counts, string $language = ''): array {
        $normaliser = new word_normaliser($language);
        $filter = new word_filter();
        arsort($counts);
        $spellings = [];
        $sums = [];
        foreach ($counts as $word => $count) {
            $word = (string) $word;
            $key = $filter->blocks($word) ? '' : $normaliser->key($word);
            $spellings[$key] ??= $key === '' ? '' : word_normaliser::tidy($word);
            $sums[$key] = ($sums[$key] ?? 0) + $count;
        }
        foreach ($normaliser->plurals(array_map('strval', array_keys($sums))) as $plural => $singular) {
            // Either may have been joined with another word already.
            if (isset($sums[$plural], $sums[$singular])) {
                [$more, $less] = $sums[$plural] > $sums[$singular] ? [$plural, $singular] : [$singular, $plural];
                $sums[$more] += $sums[$less];
                unset($sums[$less]);
            }
        }
        $merged = [];
        foreach ($sums as $key => $sum) {
            $merged[$spellings[$key]] = $sum;
        }
        return $merged;
    }

    #[\Override]
    public function display(array $now, ?array $before, bool $solved): array {
        $hidden = $now[''] ?? 0;
        unset($now['']);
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
        return [
            'words' => array_values($words),
            'note' => $hidden ? get_string('hiddenanswers', 'mod_classpoll', $hidden) : '',
        ];
    }
}
