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

use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(reset::class)]
/**
 * Tests for resetting a course.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\reset
 */
final class reset_test extends room_testcase {
    /**
     * A reset leaves the room as it was before the first lecture, with its deck.
     */
    public function test_reset(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->create_room();
        $deck = new deck($this->room);
        $deck->add([question::from_labels('Which?', ['One', 'Two'], [0])]);
        $this->manager->ask(array_key_first($deck->questions()));
        $this->vote(0, 'A');
        $this->manager->start('abcd');
        $this->vote(0, 'A');
        (new confusion($this->room))->signal((int) $this->students[0]->id);
        (new gradebook($this->room->poll))->update_grades();
        $this->assertNotSame(0, $DB->count_records_select('grade_grades', 'rawgrade IS NOT NULL'));

        $courseid = (int) $this->room->poll->course;
        $this->assertSame([], classpoll_reset_userdata((object) ['courseid' => $courseid, 'reset_classpoll' => 0]));
        $this->assertSame(2, $DB->count_records('classpoll_sessions'));

        $data = ['courseid' => $courseid, 'timeshift' => 0] + classpoll_reset_course_form_defaults(get_course($courseid));
        $status = classpoll_reset_userdata((object) $data);
        $this->assertFalse($status[0]['error']);
        foreach (['classpoll_sessions', 'classpoll_responses', 'classpoll_participation', 'classpoll_confusion'] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        $this->assertSame(1, $DB->count_records('classpoll_questions'));
        $this->assertCount(1, $deck->questions());
        $this->assertSame('waiting', (new live_state())->get($this->room->id())['status']);
        $this->assertSame(0, $DB->count_records_select('grade_grades', 'rawgrade IS NOT NULL'));
    }

    /**
     * Rooms of other courses are left alone.
     */
    public function test_other_courses(): void {
        global $DB;
        $this->create_room();
        $this->manager->start('abcd');
        $other = $this->getDataGenerator()->create_course();
        reset::answers((int) $other->id);
        classpoll_reset_gradebook($other->id);
        $this->assertSame(1, $DB->count_records('classpoll_sessions'));
    }
}
