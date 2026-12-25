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
 * What a student can look up after class: the questions, their own answers and the correct ones.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recap {
    /** @var int Students see nothing. */
    public const OFF = 0;

    /** @var int Students see their own answers. */
    public const ANSWERS = 1;

    /** @var int Students see their own and the correct answers. */
    public const SOLUTIONS = 2;

    /** @var int Questions on one page. */
    public const PERPAGE = 20;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
    }

    /**
     * Whether students of the room can open the recap.
     *
     * @return bool
     */
    public function is_available(): bool {
        return (int) $this->room->poll->recap !== self::OFF;
    }

    /**
     * Number of questions in the recap.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        return $DB->count_records('classpoll_sessions', ['pollid' => $this->room->id(), 'counted' => 1]);
    }

    /**
     * Questions that have ended and were answered by somebody, newest first.
     *
     * @param int $userid Student.
     * @param int $page Page, starting at 0.
     * @return array[] Each with prompt, time, anonymous, purged, answer (empty if there is none), correct (null if unknown or not
     *     to be told), solution (empty if there is none or it is not to be told) and overlay (picture with the answer and the
     *     correct areas for the template mod_classpoll/picture, null if there is no picture).
     */
    public function entries(int $userid, int $page = 0): array {
        global $DB;
        $sessions = $DB->get_records(
            'classpoll_sessions',
            ['pollid' => $this->room->id(), 'counted' => 1],
            'timestarted DESC, id DESC',
            'id, questionid, anonymous, timestarted, timepurged',
            $page * self::PERPAGE,
            self::PERPAGE
        );
        if (!$sessions) {
            return [];
        }
        $questions = $DB->get_records_list('classpoll_questions', 'id', array_column($sessions, 'questionid'));
        [$insql, $params] = $DB->get_in_or_equal(array_keys($sessions));
        $rows = $DB->get_records_select(
            'classpoll_responses',
            "sessionid $insql AND userid = ? AND counted = 1",
            [...$params, $userid],
            'round, id',
            'id, sessionid, answer'
        );
        // Later rounds overwrite earlier ones, so the last answer remains.
        $answers = array_column($rows, 'answer', 'sessionid');
        // The same question may be running again for another group. Its answer must not be found here meanwhile.
        $running = (int) (session_manager::find_active($this->room->id())->questionid ?? 0);
        $entries = [];
        foreach ($sessions as $session) {
            $question = question::from_record($questions[$session->questionid]);
            $entries[] = $this->entry($session, $question, $answers[$session->id] ?? null, $question->id === $running);
        }
        return $entries;
    }

    /**
     * One question of the recap.
     *
     * @param \stdClass $session Session.
     * @param question $question Question.
     * @param string|null $answer Stored answer, null if there is none.
     * @param bool $running Whether the question is being asked again right now.
     * @return array See {@see self::entries()}.
     */
    private function entry(\stdClass $session, question $question, ?string $answer, bool $running): array {
        $type = $question->type();
        $tell = !$running && (int) $this->room->poll->recap === self::SOLUTIONS;
        ['picture' => $picture, 'picturetext' => $picturetext] = picture::describe($question, $this->room->id());
        $areas = $tell && $picture !== '' ? $question->correct : [];
        $spots = [];
        if ($picture !== '' && $answer !== null) {
            [$x, $y] = question_type\picture::parse($answer);
            $spots = [['x' => $x, 'y' => $y]];
        }
        return [
            'prompt' => $question->prompt,
            'time' => (int) $session->timestarted,
            'anonymous' => (bool) $session->anonymous,
            'purged' => (bool) $session->timepurged,
            'answer' => $answer === null ? '' : $type->describe($answer),
            'correct' => $tell && $answer !== null ? $type->is_correct($answer) : null,
            'solution' => $tell ? $type->solution() : '',
            'overlay' => question_type\picture::overlay($picture, $picturetext, $spots, $areas),
        ];
    }
}
