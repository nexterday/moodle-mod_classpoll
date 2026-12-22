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

use mod_classpoll\grades\gradeitems;
use mod_classpoll\room_testcase;
use mod_classpoll\task\update_grades;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(gradebook::class)]
#[CoversClass(participation::class)]
#[CoversClass(update_grades::class)]
#[CoversClass(gradeitems::class)]
/**
 * Tests for grades.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\gradebook
 * @covers     \mod_classpoll\local\participation
 * @covers     \mod_classpoll\task\update_grades
 * @covers     \mod_classpoll\grades\gradeitems
 */
final class gradebook_test extends room_testcase {
    /**
     * Ask a true or false question from the deck, where true is correct.
     *
     * @param string[] $answers Index of the student => answer.
     */
    private function run_question(array $answers): void {
        $deck = new deck($this->room);
        if (!$deck->questions()) {
            $choices = [['key' => 'true', 'label' => 'True'], ['key' => 'false', 'label' => 'False']];
            $deck->add([new question('choice', 'Is water wet?', $choices, ['true'])]);
        }
        $id = (int) $this->manager->ask(array_key_first($deck->questions()))->id;
        foreach ($answers as $student => $answer) {
            $this->vote($student, $answer);
        }
        $this->manager->act($id, 'finish');
    }

    /**
     * Grades of the three students.
     *
     * @param int $item Item number.
     * @return array One grade or null for each student.
     */
    private function grades(int $item): array {
        $userids = array_column($this->students, 'id');
        $grades = grade_get_grades($this->room->poll->course, 'mod', 'classpoll', $this->room->id(), $userids);
        return array_map(function (string $userid) use ($grades, $item): ?float {
            $grade = $grades->items[$item]->grades[$userid]->grade;
            return $grade === null ? null : round((float) $grade, 2);
        }, $userids);
    }

    /**
     * Both grades follow the questions of the lecture.
     */
    public function test_grades(): void {
        $this->create_room(['grade' => 10, 'grade_correctness' => 50]);
        $this->run_question([0 => 'true', 1 => 'false']);
        $this->run_question([0 => 'true', 1 => 'true']);
        // Questions without a correct answer count for participation only.
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'finish');
        $this->runAdhocTasks(update_grades::class);

        $this->assertSame([10.0, 6.67, 0.0], $this->grades(gradebook::PARTICIPATION));
        $this->assertSame([50.0, 25.0, null], $this->grades(gradebook::CORRECTNESS));
    }

    /**
     * Extra material can be offered only to students who got questions wrong, as the README describes it.
     */
    public function test_extra_material_for_wrong_answers(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $CFG->enableavailability = 1;
        $this->create_room(['grade_correctness' => 10]);
        $courseid = (int) $this->room->poll->course;
        $item = \grade_item::fetch([
            'courseid' => $courseid,
            'itemmodule' => 'classpoll',
            'iteminstance' => $this->room->id(),
            'itemnumber' => gradebook::CORRECTNESS,
        ]);
        $condition = \availability_grade\condition::get_json((int) $item->id, null, 60);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $courseid,
            'availability' => json_encode(\core_availability\tree::get_root_json([$condition])),
        ]);
        $this->run_question([0 => 'true', 1 => 'false']);
        $this->runAdhocTasks(update_grades::class);
        \cache_helper::purge_by_definition('availability_grade', 'scores');

        // The third student did not answer and has no grade.
        $open = array_map(
            fn(\stdClass $student): bool => get_fast_modinfo($courseid, (int) $student->id)->get_cm($page->cmid)->available,
            $this->students
        );
        $this->assertSame([false, true, false], $open);
    }

    /**
     * After a second round the last answer decides.
     */
    public function test_last_round_counts(): void {
        $this->create_room(['grade_correctness' => 100]);
        $deck = new deck($this->room);
        $deck->add([question::from_labels('Which?', ['One', 'Two'], [0])]);
        $id = (int) $this->manager->ask(array_key_first($deck->questions()))->id;
        $this->vote(0, 'B');
        $this->vote(1, 'A');
        $this->vote(2, 'A');
        $this->manager->act($id, 'repoll');
        $this->vote(0, 'A');
        $this->vote(1, 'B');
        $this->manager->act($id, 'finish');
        $this->runAdhocTasks(update_grades::class);
        $this->assertSame([100.0, 0.0, 100.0], $this->grades(gradebook::CORRECTNESS));
    }

    /**
     * Nothing that is stored tells whether an anonymous answer was correct.
     */
    public function test_anonymous_questions_have_no_correctness(): void {
        global $DB;
        $this->create_room(['grade_correctness' => 100, 'anonymous' => 1]);
        $this->run_question([0 => 'true', 1 => 'false']);
        $this->runAdhocTasks(update_grades::class);
        $this->assertSame([100.0, 100.0, 0.0], $this->grades(gradebook::PARTICIPATION));
        $this->assertSame([null, null, null], $this->grades(gradebook::CORRECTNESS));
        $this->assertEquals(0, $DB->get_field('classpoll_sessions', 'scored', []));
        $this->assertFalse($DB->record_exists_select('classpoll_participation', 'scored > 0 OR correct > 0'));
    }

    /**
     * A question nobody answered queues nothing. Of several tasks only the last one does the work.
     */
    public function test_one_task_does_the_work(): void {
        $this->create_room();
        $this->manager->act((int) $this->manager->start('abcd')->id, 'finish');
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(update_grades::class));

        $this->run_question([0 => 'true']);
        $this->run_question([0 => 'true']);
        $tasks = array_values(\core\task\manager::get_adhoc_tasks(update_grades::class));
        usort($tasks, fn($a, $b): int => $a->get_custom_data()->sessionid <=> $b->get_custom_data()->sessionid);
        $this->assertCount(2, $tasks);
        $tasks[0]->execute();
        $this->assertSame([null, null, null], $this->grades(gradebook::PARTICIPATION));
        $tasks[1]->execute();
        $this->assertSame([100.0, 0.0, 0.0], $this->grades(gradebook::PARTICIPATION));
        $this->assertNotEmpty($tasks[1]->get_name());

        // The room may be gone when the task runs.
        $this->delete_room();
        $tasks[1]->execute();
    }

    /**
     * A change of the points changes grades that exist. Without points there is no grade item.
     */
    public function test_settings_change_grades(): void {
        $this->create_room(['grade' => 0]);
        $this->run_question([0 => 'true']);
        $this->runAdhocTasks(update_grades::class);
        $this->assertEmpty(grade_get_grades($this->room->poll->course, 'mod', 'classpoll', $this->room->id())->items);

        $settings = ['instance' => $this->room->id(), 'grade' => 20, 'cmidnumber' => 'poll'];
        classpoll_update_instance((object) $settings);
        $this->assertSame([20.0, 0.0, 0.0], $this->grades(gradebook::PARTICIPATION));
        $item = \grade_item::fetch(['itemmodule' => 'classpoll', 'iteminstance' => $this->room->id(), 'itemnumber' => 0]);
        $this->assertSame('poll', $item->idnumber);

        classpoll_update_grades(room::from_id($this->room->id())->poll, (int) $this->students[1]->id);
        $this->assertSame([20.0, 0.0, 0.0], $this->grades(gradebook::PARTICIPATION));
    }

    /**
     * Deleting a room deletes its grade items.
     */
    public function test_delete(): void {
        $this->create_room(['grade_correctness' => 10]);
        $filter = ['itemmodule' => 'classpoll', 'iteminstance' => $this->room->id()];
        $this->assertCount(2, \grade_item::fetch_all($filter));
        $this->delete_room();
        $this->assertFalse(\grade_item::fetch_all($filter));
    }
}
