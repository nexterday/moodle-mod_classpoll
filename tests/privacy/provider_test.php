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

namespace mod_livepoll\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_livepoll\local\participation;
use mod_livepoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    mod_livepoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_livepoll\privacy\provider
 */
final class provider_test extends room_testcase {
    /**
     * Two students answer a question that has ended.
     */
    private function run_question(): void {
        $id = (int) $this->manager->start('truefalse', 'Is water wet?')->id;
        $this->vote(0, 'true');
        $this->vote(1, 'false');
        $this->manager->act($id, 'finish');
    }

    /**
     * Every described field has a text.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('mod_livepoll'))->get_collection();
        $this->assertCount(2, $items);
        foreach ($items as $item) {
            foreach ([$item->get_summary(), ...array_values($item->get_privacy_fields())] as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'mod_livepoll'), $string);
            }
        }
    }

    /**
     * People are found by their answers.
     */
    public function test_discovery(): void {
        $this->create_room();
        $this->run_question();
        $contexts = provider::get_contexts_for_userid((int) $this->students[0]->id)->get_contextids();
        $this->assertEquals([$this->room->context->id], $contexts);
        $this->assertEmpty(provider::get_contexts_for_userid((int) $this->students[2]->id)->get_contextids());

        $list = new userlist($this->room->context, 'mod_livepoll');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$this->students[0]->id, $this->students[1]->id], $list->get_userids());
    }

    /**
     * An export shows the answers in words.
     */
    public function test_export(): void {
        $this->create_room();
        $this->run_question();
        $list = new approved_contextlist($this->students[1], 'mod_livepoll', [$this->room->context->id]);
        provider::export_user_data($list);
        $data = writer::with_context($this->room->context)->get_data([]);
        $this->assertSame(1, $data->attended);
        $this->assertSame('Is water wet?', $data->answers[0]['question']);
        $this->assertSame(get_string('choice:false', 'mod_livepoll'), $data->answers[0]['answer']);
    }

    /**
     * Deleting one person keeps the others.
     */
    public function test_delete_one(): void {
        global $DB;
        $this->create_room();
        $this->run_question();
        $list = new approved_contextlist($this->students[0], 'mod_livepoll', [$this->room->context->id]);
        provider::delete_data_for_user($list);
        $this->assertFalse($DB->record_exists('livepoll_responses', ['userid' => $this->students[0]->id]));
        $this->assertSame(0, participation::summary($this->room->id(), (int) $this->students[0]->id)['attended']);
        $this->assertSame(1, participation::summary($this->room->id(), (int) $this->students[1]->id)['attended']);

        $list = new approved_userlist($this->room->context, 'mod_livepoll', [(int) $this->students[1]->id]);
        provider::delete_data_for_users($list);
        $this->assertSame(0, $DB->count_records('livepoll_responses'));
    }

    /**
     * Deleting everybody leaves the questions.
     */
    public function test_delete_all(): void {
        global $DB;
        $this->create_room();
        $this->run_question();
        provider::delete_data_for_all_users_in_context($this->room->context);
        $this->assertSame(0, $DB->count_records('livepoll_responses'));
        $this->assertSame(0, $DB->count_records('livepoll_participation'));
        $this->assertSame(1, $DB->count_records('livepoll_sessions'));
    }
}
