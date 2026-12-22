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

namespace mod_classpoll\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_classpoll\local\deck;
use mod_classpoll\local\features;
use mod_classpoll\local\picture;
use mod_classpoll\local\question;
use mod_classpoll\local\question_type;
use mod_classpoll\local\room;

/**
 * The page where a lecturer prepares questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deck_page implements renderable, templatable {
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

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $deck = new deck($this->room);
        $questions = array_values($deck->questions());
        $asked = $deck->asked();
        $rows = [];
        foreach ($questions as $i => $question) {
            $solution = $question->type()->solution();
            $shown = picture::describe($question, $this->room->id());
            $areas = $question->qtype === 'picture' ? $question->correct : [];
            $rows[] = [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'kind' => get_string('qtype:' . $question->qtype, 'mod_classpoll'),
                'labels' => array_column($question->choices, 'label'),
                'overlay' => question_type\picture::overlay($shown['picture'], $shown['picturetext'], [], $areas),
                'areasurl' => $shown['picture'] === '' ? '' : $this->url('areas.php', ['questionid' => $question->id]),
                'areaslabel' => get_string('areasof', 'mod_classpoll', $question->prompt),
                'solution' => $solution === '' ? '' : get_string('solution', 'mod_classpoll', $solution),
                'asked' => in_array($question->id, $asked, true),
                'off' => !features::allows_kind($question->qtype),
                'first' => $i === 0,
                'last' => $i === count($questions) - 1,
                'editurl' => $this->url('edit.php', ['questionid' => $question->id]),
                'removeurl' => $this->url('deck.php', ['questionid' => $question->id, 'action' => 'remove']),
                'editlabel' => get_string('editthis', 'mod_classpoll', $question->prompt),
                'uplabel' => get_string('moveupquestion', 'mod_classpoll', $question->prompt),
                'downlabel' => get_string('movedownquestion', 'mod_classpoll', $question->prompt),
                'removelabel' => get_string('removequestion', 'mod_classpoll', $question->prompt),
            ];
        }
        return [
            'questions' => $rows,
            'hasquestions' => (bool) $rows,
            'action' => $this->url('deck.php'),
            'sesskey' => sesskey(),
            'roomurl' => $this->url('view.php'),
            'importurl' => $this->url('import.php'),
            'kinds' => array_values(array_map(fn(string $qtype): array => [
                'name' => get_string('qtype:' . $qtype, 'mod_classpoll'),
                'url' => $this->url('edit.php', ['qtype' => $qtype]),
            ], array_filter(question::TYPES, features::allows_kind(...)))),
        ];
    }

    /**
     * Address of a page of the room.
     *
     * @param string $page File name.
     * @param array $params More parameters.
     * @return string
     */
    private function url(string $page, array $params = []): string {
        return (new \moodle_url('/mod/classpoll/' . $page, ['id' => $this->room->cm->id] + $params))->out(false);
    }
}
