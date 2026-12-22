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
use mod_classpoll\task\clean_up;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(confusion::class)]
#[CoversClass(session_manager::class)]
#[CoversClass(live_state::class)]
#[CoversClass(clean_up::class)]
/**
 * Tests for the discussion timer and the signal of students who are lost.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\confusion
 * @covers     \mod_classpoll\local\session_manager
 * @covers     \mod_classpoll\local\live_state
 * @covers     \mod_classpoll\task\clean_up
 */
final class classroom_test extends room_testcase {
    /**
     * A discussion pauses voting, counts down and leads to exactly one new round.
     */
    public function test_discussion(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room(['discussion' => 60]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'discuss');
        $clock->bump(20);
        $results = results::current($this->room);
        $this->assertSame(['frozen', true, 40], [$results['status'], $results['discussing'], $results['seconds']]);
        $state = (new live_state())->get($this->room->id());
        $this->assertSame(['frozen', true, 1], [$state['status'], $state['discussing'], $state['round']]);

        $clock->bump(100);
        $this->assertSame(0, results::current($this->room)['seconds']);
        $this->manager->act($id, 'reopen');
        $session = $this->manager->act($id, 'reopen');
        $this->assertEquals(['open', 2, 0], [$session->status, $session->round, $session->timediscussion]);
        $this->assertFalse((new live_state())->get($this->room->id())['discussing']);
    }

    /**
     * Resuming the vote or ending the question ends the discussion.
     */
    public function test_discussion_is_cancelled(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->manager->act($id, 'discuss');
        $session = $this->manager->act($id, 'resume');
        $this->assertEquals(['open', 1, 0], [$session->status, $session->round, $session->timediscussion]);
        $this->manager->act($id, 'discuss');
        $this->assertEquals(0, $this->manager->act($id, 'finish')->timediscussion);
    }

    /**
     * A discussion after a pause does not let late answers in.
     */
    public function test_discussion_keeps_the_pause(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->manager->act($id, 'freeze');
        $clock->bump(10);
        $this->manager->act($id, 'discuss');
        $this->expectExceptionMessage(get_string('error:votingclosed', 'mod_classpoll'));
        $this->vote(0, 'A');
    }

    /**
     * Rooms without a timer have no discussion.
     */
    public function test_no_timer(): void {
        $this->create_room(['discussion' => 0]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->expectException(\invalid_parameter_exception::class);
        $this->manager->act($id, 'discuss');
    }

    /**
     * One signal per person in ten minutes, and it counts for three.
     */
    public function test_signals(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        [$first, $second] = array_map(fn(\stdClass $user): int => (int) $user->id, $this->students);
        $this->assertSame(confusion::COOLDOWN, (new confusion($this->room))->signal($first));
        $clock->bump(60);
        $this->assertSame(confusion::COOLDOWN - 60, (new confusion($this->room))->signal($first));
        $this->assertSame(['lost' => 1, 'recap' => false], (new confusion($this->room))->summary());
        (new confusion($this->room))->signal($second);
        $clock->bump(5);
        $this->assertSame(['lost' => 2, 'recap' => true], (new confusion($this->room))->summary());
        $this->assertSame(2, results::current($this->room)['lost']);

        $clock->bump(confusion::WINDOW);
        $this->assertSame(['lost' => 0, 'recap' => false], (new confusion($this->room))->summary());
        $clock->bump(confusion::COOLDOWN);
        $this->assertSame(0, (new confusion($this->room))->wait($first));
        (new confusion($this->room))->signal($first);
        $this->assertSame(1, $DB->count_records('classpoll_confusion'));

        $clock->bump(confusion::COOLDOWN);
        (new clean_up())->execute();
        $this->assertSame(0, $DB->count_records('classpoll_confusion'));
    }

    /**
     * Signals are compared with the people who answered lately.
     */
    public function test_share_of_the_class(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        for ($i = 100; $i < 120; $i++) {
            (new ballot($this->room))->submit($id, 1, 'A', $i);
        }
        (new confusion($this->room))->signal(100);
        (new confusion($this->room))->signal(101);
        $this->assertSame(['lost' => 2, 'recap' => false], (new confusion($this->room))->summary());
        $this->manager->start('yesno');
        (new confusion($this->room))->signal(102);
        $clock->bump(5);
        $this->assertSame(['lost' => 3, 'recap' => true], (new confusion($this->room))->summary());
    }

    /**
     * A room can do without.
     */
    public function test_turned_off(): void {
        $this->create_room(['confusion' => 0]);
        $this->assertSame(['lost' => 0, 'recap' => false], (new confusion($this->room))->summary());
        $this->expectExceptionMessage(get_string('error:confusionoff', 'mod_classpoll'));
        (new confusion($this->room))->signal((int) $this->students[0]->id);
    }
}
