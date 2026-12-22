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

namespace mod_classpoll;

use mod_classpoll\local\ballot;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;

/**
 * Base of the tests that need a room with a lecturer and students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class room_testcase extends \core_external\tests\externallib_testcase {
    /** @var room Room. */
    protected room $room;

    /** @var session_manager Runs the questions of the room. */
    protected session_manager $manager;

    /** @var \stdClass Lecturer. */
    protected \stdClass $teacher;

    /** @var \stdClass[] Three students. */
    protected array $students;

    /**
     * Create a room and make the lecturer the current user.
     *
     * @param array $settings Settings of the room.
     * @param array $course Settings of the course.
     */
    protected function create_room(array $settings = [], array $course = []): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course($course);
        $poll = $generator->create_module('classpoll', ['course' => $course->id] + $settings);
        $this->teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->students = [];
        // Random names of the generator can be the same for two students.
        foreach (['Ada' => 'Berg', 'Ebru' => 'Çelik', '伟' => '陈'] as $firstname => $lastname) {
            $this->students[] = $generator->create_and_enrol($course, 'student', [
                'firstname' => $firstname,
                'lastname' => $lastname,
            ]);
        }
        $this->room = room::from_id((int) $poll->id);
        $this->manager = new session_manager($this->room);
        $this->setUser($this->teacher);
    }

    /**
     * Delete the room. The global function for this is deprecated since Moodle 5.2, its replacement is new there.
     */
    protected function delete_room(): void {
        $cmid = (int) $this->room->cm->id;
        $actions = \core_courseformat\formatactions::cm($this->room->cm->get_course());
        if (method_exists($actions, 'delete')) {
            $actions->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    /**
     * Answer the running question.
     *
     * @param int $student Index of the student.
     * @param string $answer Key of the choice.
     */
    protected function vote(int $student, string $answer): void {
        $session = session_manager::find_active($this->room->id());
        $userid = (int) $this->students[$student]->id;
        (new ballot($this->room))->submit((int) $session->id, (int) $session->round, $answer, $userid);
    }
}
