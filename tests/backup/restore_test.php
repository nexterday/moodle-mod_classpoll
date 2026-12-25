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

namespace mod_classpoll\backup;

use mod_classpoll\local\deck;
use mod_classpoll\local\participation;
use mod_classpoll\local\question;
use mod_classpoll\local\recap;
use mod_classpoll\local\room;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../room_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/classpoll/backup/moodle2/backup_classpoll_activity_task.class.php');
require_once($CFG->dirroot . '/mod/classpoll/backup/moodle2/restore_classpoll_activity_task.class.php');

#[CoversClass(\backup_classpoll_activity_task::class)]
#[CoversClass(\backup_classpoll_activity_structure_step::class)]
#[CoversClass(\restore_classpoll_activity_task::class)]
#[CoversClass(\restore_classpoll_activity_structure_step::class)]
/**
 * Tests for backup, restore and duplication.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_classpoll_activity_task
 * @covers     \backup_classpoll_activity_structure_step
 * @covers     \restore_classpoll_activity_task
 * @covers     \restore_classpoll_activity_structure_step
 */
final class restore_test extends room_testcase {
    /**
     * Create a room with a deck, a named, an anonymous and a running question.
     */
    private function prepare(): void {
        global $DB;
        $this->create_room([
            'grade' => 40, 'grade_correctness' => 60, 'cleanup' => 2, 'completionanswers' => 3, 'confusion' => 0,
            'discussion' => 60, 'rotating' => 1, 'conference' => 1,
        ]);
        $DB->set_field('classpoll', 'intro', $this->room->cm->url->out(false), ['id' => $this->room->id()]);
        $deck = new deck($this->room);
        $deck->add([question::from_labels('Which?', ['One', 'Two'], [0]), new question('text', 'Why?')]);
        // The smallest PNG file there is.
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $picture = get_file_storage()->create_file_from_string([
            'contextid' => $this->room->context->id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => 1,
            'filepath' => '/', 'filename' => 'dot.png',
        ], base64_decode($png));
        $area = ['x' => 0, 'y' => 0, 'w' => 500, 'h' => 500];
        $deck->add([new question('picture', 'Where?', [], [$area], picturetext: 'A dot', picture: $picture)]);
        $this->manager->ask(array_key_first($deck->questions()));
        $this->vote(0, 'A');
        $this->vote(1, 'B');
        $DB->set_field('classpoll', 'anonymous', 1, ['id' => $this->room->id()]);
        $this->room = room::from_id($this->room->id());
        $this->manager = new \mod_classpoll\local\session_manager($this->room);
        $this->manager->start('yesno', 'Sure?');
        $this->vote(0, 'yes');
        $this->manager->start('abcd', 'Still running');
        $this->vote(2, 'A');
    }

    /**
     * Back up the course and restore it as a new one.
     *
     * @param bool $users Whether to include users.
     * @param bool $old Whether to make the file look like one of version 1.0.2, which did not mark counted answers.
     * @return room The room of the new course.
     */
    private function copy_course(bool $users, bool $old = false): room {
        global $CFG, $DB, $USER;
        $this->setAdminUser();
        $courseid = (int) $this->room->poll->course;
        $mode = $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id
        );
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $results = $backup->get_results();
        $backup->destroy();
        if (isset($results['backup_destination'])) {
            $path = make_backup_temp_directory($id);
            $results['backup_destination']->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $path);
        }
        if ($old) {
            [$file] = glob("$CFG->tempdir/backup/$id/activities/classpoll_*/classpoll.xml");
            $xml = preg_replace('~(</answer>\s*)<counted>1</counted>~', '$1', file_get_contents($file), -1, $changed);
            $this->assertSame(3, $changed);
            file_put_contents($file, $xml);
        }

        $newid = \restore_dbops::create_new_course('Copy', 'copy', get_course($courseid)->category);
        $target = \backup::TARGET_NEW_COURSE;
        $restore = new \restore_controller($id, $newid, \backup::INTERACTIVE_NO, $mode, $USER->id, $target);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return room::from_id((int) $DB->get_field('classpoll', 'id', ['course' => $newid], MUST_EXIST));
    }

    /**
     * The picture is copied with its description and areas.
     *
     * @param room $copy Restored room.
     */
    private function check_picture(room $copy): void {
        $questions = (new deck($copy))->questions();
        $question = end($questions);
        $this->assertSame('A dot', $question->picturetext);
        $this->assertSame(500, $question->correct[0]['w']);
        $this->assertNotNull(\mod_classpoll\local\picture::file($copy->context, $question->id));
    }

    /**
     * With users everything but the running question is restored.
     */
    public function test_with_users(): void {
        global $DB;
        $this->prepare();
        $copy = $this->copy_course(true);

        $fields = [
            'name', 'anonymous', 'recap', 'grade', 'grade_correctness', 'cleanup', 'completionanswers', 'confusion', 'discussion',
            'rotating', 'conference',
        ];
        foreach ($fields as $field) {
            $this->assertSame($this->room->poll->$field, $copy->poll->$field, $field);
        }
        $this->assertNotSame($this->room->poll->joincode, $copy->poll->joincode);
        $this->assertSame($copy->cm->url->out(false), $copy->poll->intro);
        $this->assertSame(['Which?', 'Why?', 'Where?'], array_column((new deck($copy))->questions(), 'prompt'));
        $this->check_picture($copy);

        $sessions = $DB->get_records('classpoll_sessions', ['pollid' => $copy->id()], 'id');
        $this->assertSame(['closed', 'closed'], array_column($sessions, 'status'));
        $student = (int) $this->students[0]->id;
        $entries = (new recap($copy))->entries($student);
        $this->assertSame(['Sure?', 'Which?'], array_column($entries, 'prompt'));
        $this->assertSame(['', 'One'], array_column($entries, 'answer'));
        $this->assertSame(['attended' => 2, 'total' => 2, 'percent' => 100], participation::summary($copy->id(), $student));
        $counts = $DB->get_record('classpoll_participation', ['pollid' => $copy->id(), 'userid' => $student]);
        $this->assertEquals([1, 1], [$counts->scored, $counts->correct]);
        $keys = $DB->get_fieldset('classpoll_responses', 'voterkey', ['userid' => $student]);
        $this->assertSame(["u$student", "u$student"], $keys);
        $this->check_counted($copy);
    }

    /**
     * All answers of a backup from an earlier version count.
     */
    public function test_backup_of_an_earlier_version(): void {
        $this->prepare();
        $this->check_counted($this->copy_course(true, true));
    }

    /**
     * All restored answers belong to the results.
     *
     * @param room $copy Restored room.
     */
    private function check_counted(room $copy): void {
        global $DB;
        $counted = $DB->get_fieldset_sql(
            'SELECT r.counted FROM {classpoll_responses} r JOIN {classpoll_sessions} s ON s.id = r.sessionid WHERE s.pollid = ?',
            [$copy->id()]
        );
        $this->assertEquals([1, 1, 1], $counted);
    }

    /**
     * Without users the settings and the deck are restored.
     */
    public function test_without_users(): void {
        global $DB;
        $this->prepare();
        $copy = $this->copy_course(false);
        $this->assertSame(['Which?', 'Why?', 'Where?'], array_column((new deck($copy))->questions(), 'prompt'));
        $this->check_picture($copy);
        $this->assertSame(3, $DB->count_records('classpoll_questions', ['pollid' => $copy->id()]));
        $this->assertFalse($DB->record_exists('classpoll_sessions', ['pollid' => $copy->id()]));
        $this->assertFalse($DB->record_exists('classpoll_participation', ['pollid' => $copy->id()]));
    }

    /**
     * A room that was deleted comes back with its PIN.
     */
    public function test_pin_is_kept_if_free(): void {
        global $DB;
        $this->prepare();
        $code = $this->room->poll->joincode;
        $this->setAdminUser();
        $this->preventResetByRollback();
        set_config('coursebinenable', 1, 'tool_recyclebin');
        set_config('coursebinexpiry', WEEKSECS, 'tool_recyclebin');
        $this->delete_room();
        $bin = new \tool_recyclebin\course_bin($this->room->poll->course);
        $items = $bin->get_items();
        $bin->restore_item(reset($items));
        $this->assertSame($code, $DB->get_field('classpoll', 'joincode', []));
    }

    /**
     * A duplicate has the deck, but no results and a PIN of its own.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->prepare();
        $course = $this->room->cm->get_course();
        $actions = \core_courseformat\formatactions::cm($course);
        // The global function is deprecated since Moodle 5.2, its replacement is new there.
        $cm = method_exists($actions, 'duplicate')
            ? $actions->duplicate((int) $this->room->cm->id)
            : duplicate_module($course, $this->room->cm);
        $copy = room::from_cmid((int) $cm->id);
        $this->assertCount(3, (new deck($copy))->questions());
        $this->check_picture($copy);
        $this->assertNotSame($this->room->poll->joincode, $copy->poll->joincode);
        $this->assertFalse($DB->record_exists('classpoll_sessions', ['pollid' => $copy->id()]));
    }

    /**
     * Links are encoded.
     */
    public function test_links(): void {
        global $CFG;
        $base = $CFG->wwwroot . '/mod/classpoll/';
        $this->assertSame(
            '$@CLASSPOLLVIEWBYID*5@$ $@CLASSPOLLINDEX*7@$',
            \backup_classpoll_activity_task::encode_content_links("{$base}view.php?id=5 {$base}index.php?id=7")
        );
        $this->assertSame([], \restore_classpoll_activity_task::define_restore_log_rules());
    }
}
