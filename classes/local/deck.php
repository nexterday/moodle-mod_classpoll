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

use mod_classpoll\event\deck_updated;

/**
 * Questions of a room that were prepared before class, in the order they will be asked.
 *
 * A question that was asked before is never changed, otherwise old answers would belong to a new question. Editing it puts a
 * new question in its place, removing it only takes it out of the deck.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deck {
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
     * All questions in their order.
     *
     * @return question[] By ID.
     */
    public function questions(): array {
        global $DB;
        $select = 'pollid = ? AND sortorder > 0';
        return array_map(
            question::from_record(...),
            $DB->get_records_select('classpoll_questions', $select, [$this->room->id()], 'sortorder, id')
        );
    }

    /**
     * Questions that can be asked. The site may have turned off some kinds.
     *
     * @return question[] By ID.
     */
    public function playable(): array {
        return array_filter($this->questions(), fn(question $question): bool => features::allows_kind($question->qtype));
    }

    /**
     * One question.
     *
     * @param int $id Question.
     * @return question
     * @throws \moodle_exception If it is not in the deck.
     */
    public function get(int $id): question {
        global $DB;
        $record = $DB->get_record_select(
            'classpoll_questions',
            'id = ? AND pollid = ? AND sortorder > 0',
            [$id, $this->room->id()]
        );
        if (!$record) {
            throw new \moodle_exception('error:notindeck', 'mod_classpoll');
        }
        return question::from_record($record);
    }

    /**
     * Questions of the deck that have been asked.
     *
     * @return int[] IDs.
     */
    public function asked(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT q.id
               FROM {classpoll_questions} q
               JOIN {classpoll_sessions} s ON s.questionid = q.id
              WHERE q.pollid = ? AND q.sortorder > 0',
            [$this->room->id()]
        ));
    }

    /**
     * The question that comes next: the one after the question of the deck that was asked last.
     *
     * @return int ID, 0 at the end of the deck.
     */
    public function next(): int {
        global $DB;
        $last = $DB->get_records_sql(
            'SELECT s.id, q.sortorder
               FROM {classpoll_sessions} s
               JOIN {classpoll_questions} q ON q.id = s.questionid
              WHERE s.pollid = ? AND q.sortorder > 0
           ORDER BY s.id DESC',
            [$this->room->id()],
            0,
            1
        );
        $position = $last ? (int) reset($last)->sortorder : 0;
        foreach ($this->playable() as $question) {
            if ($question->sortorder > $position) {
                return $question->id;
            }
        }
        return 0;
    }

    /**
     * Add questions at the end.
     *
     * @param question[] $questions Questions.
     * @return int[] Their IDs.
     */
    public function add(array $questions): array {
        if (!$questions) {
            return [];
        }
        return $this->change('add', function () use ($questions): array {
            global $DB;
            $last = (int) $DB->get_field('classpoll_questions', 'MAX(sortorder)', ['pollid' => $this->room->id()]);
            $ids = [];
            foreach ($questions as $question) {
                $ids[] = $this->insert($question, ++$last);
            }
            return $ids;
        });
    }

    /**
     * Change a question.
     *
     * @param int $id Question to change.
     * @param question $question New content.
     * @return int ID of the question that is in the deck now.
     */
    public function replace(int $id, question $question): int {
        return $this->change('edit', function () use ($id, $question): int {
            global $DB;
            $old = $this->get($id);
            if ($this->was_asked($id)) {
                $DB->set_field('classpoll_questions', 'sortorder', 0, ['id' => $id]);
                return $this->insert($question, $old->sortorder);
            }
            $DB->update_record('classpoll_questions', (object) (['id' => $id] + $question->fields()));
            if ($question->picture) {
                picture::save($this->room->context, $id, $question->picture);
            }
            return $id;
        });
    }

    /**
     * Take a question out of the deck. Results of questions that were asked are kept.
     *
     * @param int $id Question.
     */
    public function remove(int $id): void {
        $this->change('remove', function () use ($id): void {
            global $DB;
            $this->get($id);
            if ($this->was_asked($id)) {
                $DB->set_field('classpoll_questions', 'sortorder', 0, ['id' => $id]);
            } else {
                $DB->delete_records('classpoll_questions', ['id' => $id]);
                picture::delete($this->room->context, $id);
            }
        });
    }

    /**
     * Move a question by one place. At either end of the deck nothing happens.
     *
     * @param int $id Question.
     * @param bool $up Whether to ask it earlier.
     */
    public function move(int $id, bool $up): void {
        $this->change('move', function () use ($id, $up): void {
            global $DB;
            $question = $this->get($id);
            $ids = array_keys($this->questions());
            $neighbour = $ids[array_search($id, $ids, true) + ($up ? -1 : 1)] ?? 0;
            if ($neighbour) {
                $DB->set_field('classpoll_questions', 'sortorder', $this->get($neighbour)->sortorder, ['id' => $id]);
                $DB->set_field('classpoll_questions', 'sortorder', $question->sortorder, ['id' => $neighbour]);
            }
        });
    }

    /**
     * Save a question as a new record, with its picture.
     *
     * @param question $question Question.
     * @param int $sortorder Position.
     * @return int ID of the record.
     */
    private function insert(question $question, int $sortorder): int {
        $id = $question->insert($this->room->id(), $sortorder);
        if ($question->picture) {
            picture::save($this->room->context, $id, $question->picture);
        }
        return $id;
    }

    /**
     * Whether a question was asked.
     *
     * @param int $id Question.
     * @return bool
     */
    private function was_asked(int $id): bool {
        global $DB;
        return $DB->record_exists('classpoll_sessions', ['questionid' => $id]);
    }

    /**
     * Make a change and log it.
     *
     * @param string $action What is done: add, edit, remove or move.
     * @param callable $change Makes the change.
     * @return mixed What the change returned.
     */
    private function change(string $action, callable $change): mixed {
        $result = $this->room->exclusive($change);
        deck_updated::create([
            'context' => $this->room->context,
            'objectid' => $this->room->id(),
            'other' => ['action' => $action],
        ])->trigger();
        return $result;
    }
}
