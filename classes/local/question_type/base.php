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

use mod_classpoll\local\question;

/**
 * Rules of one kind of question: which answers it takes, how they are counted and what the projector shows.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /**
     * Constructor.
     *
     * @param question $question Question.
     */
    final public function __construct(
        /** @var question Question. */
        protected readonly question $question
    ) {
    }

    /**
     * Check an answer and bring it into the form that is stored.
     *
     * @param string $answer What the browser sent. Nothing about it can be trusted.
     * @return string At most 255 characters.
     * @throws \moodle_exception If the answer does not fit the question.
     */
    abstract public function clean_answer(string $answer): string;

    /**
     * What the projector shows.
     *
     * @param array $now Counts of the current round, as returned by {@see self::merge_counts()}.
     * @param array|null $before Counts of the round before, null in the first round.
     * @param bool $solved Whether to mark the correct answer.
     * @return array Any of these keys: bars, words, spots, areas and note. See {@see \mod_classpoll\local\results::for_session()}.
     */
    abstract public function display(array $now, ?array $before, bool $solved): array;

    /**
     * Longest answer a student can type.
     *
     * @return int Number of characters, 0 if students choose instead of typing.
     */
    public function max_length(): int {
        return 0;
    }

    /**
     * Combine answers that mean the same.
     *
     * @param int[] $counts Stored answer => number of students.
     * @param string $language Language of the course.
     * @return int[] Answer => number of students. Answers that must not be shown are counted under an empty key.
     */
    public function merge_counts(array $counts, string $language = ''): array {
        return $counts;
    }

    /**
     * Counts in one line, for example Yes: 3; No: 5.
     *
     * @param int[] $counts Counts as returned by {@see self::merge_counts()}.
     * @return string Plain text. Answers that must not be shown are left out.
     */
    public function describe_counts(array $counts): string {
        unset($counts['']);
        $parts = [];
        foreach ($counts as $answer => $count) {
            $parts[] = $this->describe((string) $answer) . ': ' . $count;
        }
        return implode('; ', $parts);
    }

    /**
     * An answer as people read it.
     *
     * @param string $answer Stored answer.
     * @return string Plain text.
     */
    public function describe(string $answer): string {
        return $answer;
    }

    /**
     * Whether an answer is correct.
     *
     * @param string $answer Stored answer.
     * @return bool|null Null if the question has no correct answer.
     */
    public function is_correct(string $answer): ?bool {
        return null;
    }

    /**
     * The correct answer as people read it.
     *
     * @return string Plain text, empty if the question has no correct answer.
     */
    public function solution(): string {
        return '';
    }

    /**
     * Whether single answers are shown as they were typed.
     *
     * @return bool
     */
    public function shows_texts(): bool {
        return false;
    }

    /**
     * Share of a count.
     *
     * @param int $count Number of answers.
     * @param int $total Number of all answers.
     * @return int Percentage, 0 if nobody answered.
     */
    final protected static function percent(int $count, int $total): int {
        return $total ? (int) round(100 * $count / $total) : 0;
    }

    /**
     * Clean up a line of text typed by a student.
     *
     * Markup is kept as it is, because every page shows answers as plain text. Line breaks become spaces. Characters that
     * change the direction of the text around them are removed.
     *
     * @param string $text Typed text.
     * @param int $maxlength Longest result, in characters.
     * @return string
     * @throws \moodle_exception If nothing is left.
     */
    final protected static function clean_line(string $text, int $maxlength): string {
        $text = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', fix_utf8($text));
        $text = trim(preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $text));
        if ($text === '') {
            throw new \moodle_exception('error:emptyanswer', 'mod_classpoll');
        }
        return trim(\core_text::substr($text, 0, $maxlength));
    }
}
