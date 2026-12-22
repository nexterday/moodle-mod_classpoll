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

namespace mod_classpoll\local;

/**
 * Result of a question that has ended, with all its rounds.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_result {
    /** @var array Round => answer => number of people. */
    private readonly array $counts;

    /**
     * Constructor.
     *
     * @param \stdClass $session Record of classpoll_sessions that is closed.
     * @param question $question Its question.
     */
    public function __construct(
        /** @var \stdClass Record of classpoll_sessions. */
        public readonly \stdClass $session,
        /** @var question Question. */
        public readonly question $question
    ) {
        $counts = array_filter(tally::for_session($session, $question));
        ksort($counts);
        $this->counts = $counts;
    }

    /**
     * Rounds somebody answered.
     *
     * @return array[] Each with round, answers, and correct and percent, which are null if the question has no correct answer.
     */
    public function rounds(): array {
        $type = $this->question->type();
        $rounds = [];
        foreach ($this->counts as $round => $counts) {
            $answers = array_sum($counts);
            $correct = null;
            if ($type->solution() !== '') {
                // PHP turns keys like 8 into integers.
                $right = fn(int|string $answer): bool => $type->is_correct((string) $answer) === true;
                $correct = array_sum(array_filter($counts, $right, ARRAY_FILTER_USE_KEY));
            }
            $rounds[] = [
                'round' => (int) $round,
                'answers' => $answers,
                'correct' => $correct,
                'percent' => $correct === null ? null : (int) round(100 * $correct / $answers),
            ];
        }
        return $rounds;
    }

    /**
     * Share of correct answers in the last round.
     *
     * @return int|null Percentage, null if the question has no correct answer.
     */
    public function percent(): ?int {
        $rounds = $this->rounds();
        return $rounds ? end($rounds)['percent'] : null;
    }

    /**
     * How the share of correct answers changed from the first to the last round.
     *
     * @return int|null Percentage points, null if there is nothing to compare.
     */
    public function gain(): ?int {
        $rounds = $this->rounds();
        if (count($rounds) < 2 || $rounds[0]['percent'] === null) {
            return null;
        }
        return end($rounds)['percent'] - $rounds[0]['percent'];
    }

    /**
     * What the projector showed at the end, with the correct answer marked.
     *
     * @return array Keys bars, words, spots, areas and note. See {@see results::for_session()}.
     */
    public function display(): array {
        $rounds = array_values($this->counts);
        $now = array_pop($rounds) ?? [];
        return $this->question->type()->display($now, array_pop($rounds), true)
            + ['bars' => [], 'words' => [], 'spots' => [], 'areas' => [], 'note' => ''];
    }

    /**
     * Picture with all answers of the last round and the correct areas.
     *
     * @return array|null Data for the template mod_classpoll/picture, null if the question has no picture.
     */
    public function overlay(): ?array {
        ['picture' => $url, 'picturetext' => $text] = picture::describe($this->question, (int) $this->session->pollid);
        ['spots' => $spots, 'areas' => $areas] = $this->display();
        return question_type\picture::overlay($url, $text, $spots, $areas);
    }

    /**
     * Counts of a round in one line, for example Yes: 3; No: 5.
     *
     * @param int $round Round.
     * @return string Empty for open answers, of which only the number is kept.
     */
    public function describe(int $round): string {
        return $this->question->type()->describe_counts($this->counts[$round] ?? []);
    }
}
