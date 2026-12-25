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

#[CoversClass(roster::class)]
/**
 * Tests for the participation of the students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\roster
 */
final class roster_test extends room_testcase {
    /**
     * Ask questions so that the students answer 3, 2 and 0 of them.
     */
    private function lecture(): void {
        foreach ([[0, 1], [0, 1], [0]] as $voters) {
            $id = (int) $this->manager->start('abcd')->id;
            foreach ($voters as $student) {
                $this->vote($student, 'A');
            }
            $this->manager->act($id, 'finish');
        }
    }

    /**
     * User IDs in the order of the list.
     *
     * @param int|null $threshold Percentage.
     * @param int $page Page.
     * @param int $perpage Students on one page.
     * @return int[]
     */
    private function ids(?int $threshold = null, int $page = 0, int $perpage = 0): array {
        $rows = iterator_to_array((new roster($this->room))->students($threshold, $page, $perpage), false);
        return array_column($rows, 'userid');
    }

    /**
     * Students with the lowest participation come first. The exact share decides who is on the list.
     */
    public function test_students(): void {
        $this->create_room();
        $this->lecture();
        [$all, $some, $none] = array_map(fn(\stdClass $student): int => (int) $student->id, $this->students);
        $this->assertSame([$none, $some, $all], $this->ids());
        $this->assertSame([$some], $this->ids(null, 1, 1));
        $this->assertSame([$none], $this->ids(66));
        // Two of three are 66.7%, shown as 67%, and still below 67%.
        $this->assertSame([$none, $some], $this->ids(67));
        $this->assertSame([$none, $some], $this->ids(100));

        $roster = new roster($this->room);
        $this->assertSame([1, 2], [$roster->count_below(66), $roster->count_below(67)]);
        $this->assertTrue($roster->is_low(2, 67));
        $this->assertFalse($roster->is_low(2, 66));
        $this->assertSame(['students' => 3, 'percent' => 56], $roster->summary());
        $this->assertFalse($roster->scored);
        $row = iterator_to_array($roster->students(), false)[1];
        $this->assertSame([2, 3, 67, null], [$row['attended'], $row['total'], $row['percent'], $row['correctpercent']]);
    }

    /**
     * With separate groups, lecturers without access to all groups see only the students of their own ones.
     */
    public function test_separate_groups(): void {
        $this->create_room([], ['groupmode' => SEPARATEGROUPS]);
        $this->lecture();
        $generator = $this->getDataGenerator();
        $course = $this->room->cm->get_course();
        $mine = $generator->create_group(['courseid' => $course->id]);
        $other = $generator->create_group(['courseid' => $course->id]);
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $loner = $generator->create_and_enrol($course, 'teacher');
        groups_add_member($mine, $tutor);
        groups_add_member($mine, $this->students[1]);
        groups_add_member($other, $this->students[0]);
        [$all, $some, $none] = array_map(fn(\stdClass $student): int => (int) $student->id, $this->students);

        $this->assertSame([$none, $some, $all], $this->ids());
        $this->assertFalse((new roster($this->room))->is_limited());

        $this->setUser($tutor);
        $roster = new roster($this->room);
        $this->assertTrue($roster->is_limited());
        $this->assertSame([$some], $this->ids());
        $this->assertSame([], $this->ids(50));
        $this->assertSame(1, $roster->count_below(100));
        $this->assertSame(['students' => 1, 'percent' => 67], $roster->summary());
        $this->assertCount(1, iterator_to_array((new export($this->room, export::STUDENTS))->rows(), false));

        // In no group means nobody, not everybody.
        $this->setUser($loner);
        $this->assertSame([], $this->ids());
        $this->assertSame([0, 0], [(new roster($this->room))->summary()['students'], (new roster($this->room))->count_below(100)]);
    }

    /**
     * Without separate groups everybody who runs the room sees all students.
     */
    public function test_visible_groups(): void {
        $this->create_room([], ['groupmode' => VISIBLEGROUPS]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->room->cm->get_course(), 'teacher'));
        $this->assertCount(3, $this->ids());
    }

    /**
     * Before the first question nobody has low participation.
     */
    public function test_empty_room(): void {
        $this->create_room();
        $roster = new roster($this->room);
        $this->assertSame(['students' => 3, 'percent' => 0], $roster->summary());
        $this->assertSame(0, $roster->count_below(100));
        $this->assertCount(3, $this->ids());
    }

    /**
     * Students who left the course are not listed.
     */
    public function test_former_students(): void {
        global $DB;
        $this->create_room();
        $this->lecture();
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->students[2]->id]);
        $this->assertSame([(int) $this->students[1]->id, (int) $this->students[0]->id], $this->ids());
        $this->assertSame(['students' => 2, 'percent' => 83], (new roster($this->room))->summary());
    }

    /**
     * Email addresses and profile fields depend on the site and on what the lecturer may see.
     */
    public function test_identity(): void {
        global $DB;
        $this->create_room();
        $field = ['datatype' => 'text', 'shortname' => 'faculty', 'name' => 'Faculty'];
        $this->getDataGenerator()->create_custom_profile_field($field);
        profile_save_data((object) ['id' => $this->students[0]->id, 'profile_field_faculty' => 'Science']);
        set_config('showuseridentity', 'email,profile_field_faculty');
        $roster = new roster($this->room);
        $this->assertSame(['email', 'profile_field_faculty'], array_keys($roster->identity()));
        $rows = array_column(iterator_to_array($roster->students(), false), 'identity', 'userid');
        $this->assertSame([$this->students[0]->email, 'Science'], $rows[$this->students[0]->id]);

        $role = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:viewuseridentity', CAP_PROHIBIT, $role, $this->room->context->id, true);
        $this->assertSame([], (new roster($this->room))->identity());
    }
}
