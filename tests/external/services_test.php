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

namespace mod_classpoll\external;

use core_external\external_api;
use mod_classpoll\local\deck;
use mod_classpoll\local\question;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(get_state::class)]
#[CoversClass(submit_vote::class)]
#[CoversClass(get_results::class)]
#[CoversClass(start_session::class)]
#[CoversClass(ask_question::class)]
#[CoversClass(control_session::class)]
/**
 * Tests for the web services.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\external\get_state
 * @covers     \mod_classpoll\external\submit_vote
 * @covers     \mod_classpoll\external\get_results
 * @covers     \mod_classpoll\external\start_session
 * @covers     \mod_classpoll\external\ask_question
 * @covers     \mod_classpoll\external\control_session
 */
final class services_test extends room_testcase {
    /**
     * One question from start to end, through the services only.
     */
    public function test_question_from_start_to_end(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $pollid = $this->room->id();
        $started = external_api::clean_returnvalue(
            start_session::execute_returns(),
            start_session::execute($pollid, 'yesno', 'Is n<3 & <b> a tag?')
        );
        $this->assertSame('open', $started['status']);

        $this->setUser($this->students[0]);
        $state = external_api::clean_returnvalue(get_state::execute_returns(), get_state::execute($pollid));
        $this->assertSame('Is n<3 & <b> a tag?', $state['prompt']);
        $this->assertNotEmpty($state['ticket']);
        $vote = submit_vote::execute($pollid, $state['sessionid'], $state['round'], 'yes');
        $this->assertSame(['answer' => 'yes'], external_api::clean_returnvalue(submit_vote::execute_returns(), $vote));

        $this->setUser($this->teacher);
        $clock->bump(2);
        $results = external_api::clean_returnvalue(get_results::execute_returns(), get_results::execute($pollid));
        $this->assertSame([1, 0], array_column($results['bars'], 'count'));
        $ended = external_api::clean_returnvalue(
            control_session::execute_returns(),
            control_session::execute($pollid, $started['sessionid'], 'finish')
        );
        $this->assertSame('closed', $ended['status']);
        $this->assertSame(1, $ended['total']);
    }

    /**
     * A heartbeat with a ticket reads nothing from the database.
     */
    public function test_heartbeat_without_queries(): void {
        global $DB;
        $this->create_room();
        $this->manager->start('abcd');
        $this->setUser($this->students[0]);
        $ticket = get_state::execute($this->room->id())['ticket'];
        // The first ticket of a site creates the signing key, which makes Moodle read its settings again.
        get_state::execute($this->room->id(), $ticket);
        $reads = $DB->perf_get_reads();
        $state = get_state::execute($this->room->id(), $ticket);
        $this->assertSame($reads, $DB->perf_get_reads());
        $this->assertSame('open', $state['status']);
        $this->assertSame('', $state['ticket']);
    }

    /**
     * People from outside the course get nothing, even with the ticket of somebody else.
     */
    public function test_state_needs_access(): void {
        $this->create_room();
        $this->setUser($this->students[0]);
        $ticket = get_state::execute($this->room->id())['ticket'];
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        get_state::execute($this->room->id(), $ticket);
    }

    /**
     * Lecturers do not vote.
     */
    public function test_vote_needs_capability(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->expectException(\required_capability_exception::class);
        submit_vote::execute($this->room->id(), $id, 1, 'A');
    }

    /**
     * Students cannot see results early.
     */
    public function test_results_need_capability(): void {
        $this->create_room();
        $this->setUser($this->students[0]);
        $this->expectException(\required_capability_exception::class);
        get_results::execute($this->room->id());
    }

    /**
     * Students cannot ask questions.
     */
    public function test_start_needs_capability(): void {
        $this->create_room();
        $this->setUser($this->students[0]);
        $this->expectException(\required_capability_exception::class);
        start_session::execute($this->room->id(), 'abcd');
    }

    /**
     * Students cannot end questions.
     */
    public function test_control_needs_capability(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->setUser($this->students[0]);
        $this->expectException(\required_capability_exception::class);
        control_session::execute($this->room->id(), $id, 'finish');
    }

    /**
     * Unknown actions are refused.
     */
    public function test_unknown_action(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->expectException(\invalid_parameter_exception::class);
        control_session::execute($this->room->id(), $id, 'explode');
    }

    /**
     * Unknown presets are refused.
     */
    public function test_unknown_preset(): void {
        $this->create_room();
        $this->expectException(\invalid_parameter_exception::class);
        start_session::execute($this->room->id(), 'abc');
    }

    /**
     * A prepared question with typed answers, through the services only.
     */
    public function test_prepared_question(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $pollid = $this->room->id();
        $deck = new deck($this->room);
        $deck->add([new question('numeric', 'How many?', [], ['value' => 4.5, 'tolerance' => 0])]);
        $asked = external_api::clean_returnvalue(
            ask_question::execute_returns(),
            ask_question::execute($pollid, $deck->next())
        );
        $this->assertSame('numeric', $asked['qtype']);
        $this->assertTrue($asked['solvable']);
        $this->assertSame('', $asked['solution']);

        $this->setUser($this->students[0]);
        $state = external_api::clean_returnvalue(get_state::execute_returns(), get_state::execute($pollid));
        $this->assertSame('numeric', $state['qtype']);
        $this->assertGreaterThan(0, $state['maxlength']);
        $vote = submit_vote::execute($pollid, $state['sessionid'], $state['round'], '4,50');
        $this->assertSame(['answer' => '4.5'], external_api::clean_returnvalue(submit_vote::execute_returns(), $vote));

        $this->setUser($this->teacher);
        $clock->bump(2);
        $results = external_api::clean_returnvalue(
            control_session::execute_returns(),
            control_session::execute($pollid, $asked['sessionid'], 'solve')
        );
        $this->assertSame('4.5', $results['solution']);
        $this->assertSame([true], array_column($results['bars'], 'correct'));
        $this->assertNotEmpty($results['note']);
    }

    /**
     * Students cannot ask prepared questions.
     */
    public function test_ask_needs_capability(): void {
        $this->create_room();
        $deck = new deck($this->room);
        $deck->add([new question('text', 'Why?')]);
        $this->setUser($this->students[0]);
        $this->expectException(\required_capability_exception::class);
        ask_question::execute($this->room->id(), $deck->next());
    }
}
