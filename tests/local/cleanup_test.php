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

use core_courseformat\formatactions;
use mod_classpoll\event\answers_purged;
use mod_classpoll\event\session_ended;
use mod_classpoll\room_testcase;
use mod_classpoll\task\clean_up;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(cleanup::class)]
#[CoversClass(clean_up::class)]
#[CoversClass(answers_purged::class)]
#[CoversClass(recap::class)]
#[CoversClass(session_manager::class)]
/**
 * Tests for the clean-up after class.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\cleanup
 * @covers     \mod_classpoll\task\clean_up
 * @covers     \mod_classpoll\event\answers_purged
 * @covers     \mod_classpoll\local\recap
 * @covers     \mod_classpoll\local\session_manager
 */
final class cleanup_test extends room_testcase {
    /** @var \frozen_clock Clock. */
    private \frozen_clock $clock;

    /**
     * Create a room and ask a question that two students answer.
     *
     * @param int $mode One of the modes of the clean-up.
     * @param array $settings More settings of the room.
     */
    private function run_lecture(int $mode, array $settings = []): void {
        $this->clock = $this->mock_clock_with_frozen();
        $this->create_room(['cleanup' => $mode, 'cleanupdelay' => DAYSECS] + $settings);
        $id = (int) $this->manager->start('abcd', 'Which one?')->id;
        $this->vote(0, 'A');
        $this->vote(1, 'B');
        $this->manager->act($id, 'finish');
    }

    /**
     * Run the scheduled task.
     *
     * @return string Its output.
     */
    private function run_task(): string {
        ob_start();
        (new clean_up())->execute();
        return ob_get_clean();
    }

    /**
     * Whether students can see the activity.
     *
     * @return bool
     */
    private function is_visible(): bool {
        return (bool) room::from_id($this->room->id())->cm->visible;
    }

    /**
     * Answers go when their time has come. Grades, participation and final counts stay.
     */
    public function test_purge(): void {
        global $DB;
        $this->run_lecture(cleanup::PURGE);
        $this->clock->bump(DAYSECS - 1);
        $this->assertSame('', $this->run_task());
        $this->assertSame(2, $DB->count_records('classpoll_responses'));

        // Answers to a newer question are not due yet.
        $second = (int) $this->manager->start('yesno')->id;
        $this->vote(0, 'yes');
        $this->manager->act($second, 'finish');
        $this->clock->bump(1);
        $sink = $this->redirectEvents();
        $this->assertStringContainsString('done', $this->run_task());
        $events = array_values(array_filter($sink->get_events(), fn($event): bool => $event instanceof answers_purged));
        $this->assertCount(1, $events);
        $this->assertStringContainsString('1 questions', $events[0]->get_description());
        $this->assertStringContainsString('/mod/classpoll/view.php', $events[0]->get_url()->out());
        $this->assertNotEmpty($events[0]->get_name());

        $this->assertSame([(string) $second], array_values($DB->get_fieldset('classpoll_responses', 'sessionid', [])));
        $student = (int) $this->students[0]->id;
        $this->assertSame(2, participation::summary($this->room->id(), $student)['attended']);
        $grades = grade_get_grades($this->room->poll->course, 'mod', 'classpoll', $this->room->id(), $student);
        $this->assertEquals(100, $grades->items[0]->grades[$student]->grade);
        $first = $DB->get_record_select('classpoll_sessions', 'timepurged > 0', null, '*', MUST_EXIST);
        $this->assertSame([1, 1, 0, 0], array_column(results::for_session($first)['bars'], 'count'));
        $this->assertSame([false, true], array_column((new recap($this->room))->entries($student), 'purged'));
        $this->assertTrue($this->is_visible());
        $this->assertSame('', $this->run_task());
    }

    /**
     * If the gradebook fails, nothing is deleted.
     */
    public function test_grades_come_first(): void {
        global $DB;
        $this->run_lecture(cleanup::PURGE_AND_HIDE);
        $this->clock->bump(DAYSECS);
        // The gradebook refuses to work with two items for the same grade.
        $item = \grade_item::fetch(['itemmodule' => 'classpoll', 'iteminstance' => $this->room->id(), 'itemnumber' => 0]);
        $copy = $item->get_record_data();
        unset($copy->id);
        $copyid = $DB->insert_record('grade_items', $copy);
        $this->assertStringContainsString('nothing was deleted', $this->run_task());
        $this->assertDebuggingCalled('Found more than one grade item');
        $this->assertSame(2, $DB->count_records('classpoll_responses'));
        $this->assertTrue($this->is_visible());

        $DB->delete_records('grade_items', ['id' => $copyid]);
        $this->run_task();
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
        $this->assertFalse($this->is_visible());
    }

    /**
     * A grade item somebody locked does not keep answers forever.
     */
    public function test_locked_grades(): void {
        global $DB;
        $this->run_lecture(cleanup::PURGE);
        $item = \grade_item::fetch(['itemmodule' => 'classpoll', 'iteminstance' => $this->room->id(), 'itemnumber' => 0]);
        $item->set_locked(1);
        $this->clock->bump(DAYSECS);
        $this->run_task();
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
    }

    /**
     * A hidden room that is shown again stays visible until the next question.
     */
    public function test_hide(): void {
        global $DB;
        $this->run_lecture(cleanup::HIDE);
        $this->clock->bump(DAYSECS);
        $running = (int) $this->manager->start('abcd')->id;
        $this->run_task();
        $this->assertTrue($this->is_visible());
        $this->manager->act($running, 'finish');
        $this->clock->bump(DAYSECS);
        $this->run_task();
        $this->assertFalse($this->is_visible());
        $this->assertSame(2, $DB->count_records('classpoll_responses'));
        $item = \grade_item::fetch(['itemmodule' => 'classpoll', 'iteminstance' => $this->room->id(), 'itemnumber' => 0]);
        $this->assertFalse($item->is_hidden());

        formatactions::cm($this->room->cm->get_course())->set_visibility((int) $this->room->cm->id, 1);
        $this->clock->bump(DAYSECS);
        $this->run_task();
        $this->assertTrue($this->is_visible());
    }

    /**
     * Without a clean-up everything stays.
     */
    public function test_keep(): void {
        global $DB;
        $this->run_lecture(cleanup::KEEP);
        $this->clock->bump(YEARSECS);
        $this->assertSame('', $this->run_task());
        $this->assertSame(2, $DB->count_records('classpoll_responses'));
        $this->assertTrue($this->is_visible());
        $this->assertNotEmpty((new clean_up())->get_name());
    }

    /**
     * The limit of the site also counts in rooms that keep everything. It neither hides them nor delays an earlier clean-up.
     */
    public function test_limit_of_the_site(): void {
        global $DB;
        $this->run_lecture(cleanup::KEEP);
        set_config('maxretention', WEEKSECS, 'mod_classpoll');
        $this->clock->bump(WEEKSECS - 1);
        $this->assertSame('', $this->run_task());
        $this->clock->bump(1);
        $this->assertStringContainsString('done', $this->run_task());
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
        $this->assertTrue($this->is_visible());
        $this->assertSame('', $this->run_task());

        $this->run_lecture(cleanup::PURGE);
        $this->clock->bump(DAYSECS);
        $this->run_task();
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
    }

    /**
     * A room that is only hidden loses its answers when the limit of the site is reached, not before.
     */
    public function test_limit_after_hiding(): void {
        global $DB;
        $this->run_lecture(cleanup::HIDE);
        set_config('maxretention', WEEKSECS, 'mod_classpoll');
        $this->clock->bump(DAYSECS);
        $this->run_task();
        $this->assertFalse($this->is_visible());
        $this->assertSame(2, $DB->count_records('classpoll_responses'));
        $this->clock->bump(WEEKSECS);
        $this->run_task();
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
    }

    /**
     * A question that was forgotten ends after a day, in every room.
     */
    public function test_abandoned_question(): void {
        $this->run_lecture(cleanup::KEEP, ['anonymous' => 1]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->clock->bump(DAYSECS - 1);
        $this->run_task();
        $this->assertNotNull(session_manager::find_active($this->room->id()));
        $this->clock->bump(1);
        $sink = $this->redirectEvents();
        $this->run_task();
        $this->assertSame([session_ended::class], array_map('get_class', $sink->get_events()));
        $this->assertNull(session_manager::find_active($this->room->id()));
        $this->assertSame('waiting', (new live_state())->get($this->room->id())['status']);
        $this->assertSame(2, participation::summary($this->room->id(), (int) $this->students[0]->id)['attended']);
    }

    /**
     * A broken room does not stop the others.
     */
    public function test_broken_room(): void {
        global $DB;
        $this->run_lecture(cleanup::PURGE);
        $broken = $this->room;
        $this->create_room(['cleanup' => cleanup::PURGE, 'cleanupdelay' => 0]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'finish');
        $DB->delete_records('course_modules', ['id' => $broken->cm->id]);
        rebuild_course_cache(0, true);
        $this->clock->bump(DAYSECS);
        $output = $this->run_task();
        $this->assertStringContainsString("Poll room {$this->room->id()}: done", $output);
        $this->assertFalse($DB->record_exists('classpoll_responses', ['sessionid' => $id]));
    }
}
