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

use mod_classpoll\event\session_ended;
use mod_classpoll\event\session_started;
use mod_classpoll\local\transport\transport;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(session_manager::class)]
#[CoversClass(live_state::class)]
#[CoversClass(participation::class)]
#[CoversClass(results::class)]
#[CoversClass(tally::class)]
/**
 * Tests for running questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\session_manager
 * @covers     \mod_classpoll\local\live_state
 * @covers     \mod_classpoll\local\participation
 * @covers     \mod_classpoll\local\results
 * @covers     \mod_classpoll\local\tally
 */
final class session_manager_test extends room_testcase {
    /**
     * Students see each change at once.
     */
    public function test_state_follows_the_session(): void {
        $this->create_room();
        $state = new live_state();
        $this->assertSame('waiting', $state->get($this->room->id())['status']);

        $id = (int) $this->manager->start('truefalse', '  Is water wet?  ')->id;
        $now = $state->get($this->room->id());
        $this->assertSame(['open', $id, 1], [$now['status'], $now['sessionid'], $now['round']]);
        $this->assertSame('Is water wet?', $now['prompt']);
        $this->assertSame(['true', 'false'], array_column($now['choices'], 'key'));

        $this->manager->act($id, 'freeze');
        $this->assertSame('frozen', $state->get($this->room->id())['status']);
        $this->manager->act($id, 'resume');
        $this->assertSame('open', $state->get($this->room->id())['status']);
        $this->manager->act($id, 'repoll');
        $this->assertSame(2, $state->get($this->room->id())['round']);
        $this->manager->act($id, 'finish');
        $this->assertSame('waiting', $state->get($this->room->id())['status']);
    }

    /**
     * Voting ends before the answers are counted, and only if the request is valid.
     */
    public function test_voting_stops_before_the_count(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        foreach ([fn() => $this->manager->ask(0), fn() => $this->manager->act($id + 1, 'finish')] as $wrong) {
            try {
                $wrong();
                $this->fail('A wrong request was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('open', $DB->get_field('classpoll_sessions', 'status', ['id' => $id]));
            }
        }
        $order = [];
        $status = function () use ($DB, $id, &$order): void {
            $order[] = $DB->get_field('classpoll_sessions', 'status', ['id' => $id]);
        };
        $stop = new \ReflectionMethod($this->manager, 'stop_voting');
        $this->room->exclusive($status, $status, fn() => $stop->invoke($this->manager));
        $this->assertSame(['frozen', 'frozen'], $order);
        $this->expectExceptionMessage(get_string('error:votingclosed', 'mod_classpoll'));
        $this->vote(0, 'A');
    }

    /**
     * An answer that missed the count, because its request broke off, shows up nowhere.
     */
    public function test_uncounted_answers_are_left_out(): void {
        global $DB;
        $this->create_room();
        $deck = new deck($this->room);
        $deck->add([new question('text', 'Why?')]);
        $id = (int) $this->manager->ask(array_key_first($deck->questions()))->id;
        $this->vote(0, 'Counted');
        $this->manager->act($id, 'finish');
        $late = (int) $this->students[1]->id;
        $DB->insert_record('classpoll_responses', [
            'sessionid' => $id, 'round' => 1, 'voterkey' => "u$late", 'userid' => $late, 'answer' => 'Late',
        ]);
        $session = $DB->get_record('classpoll_sessions', ['id' => $id]);
        $this->assertSame(['Counted'], results::for_session($session)['texts']);
        $recap = new recap($this->room);
        $this->assertSame('Counted', $recap->entries((int) $this->students[0]->id)[0]['answer']);
        $this->assertSame('', $recap->entries($late)[0]['answer']);
    }

    /**
     * A purge of all caches during a lecture does not end the question.
     */
    public function test_state_survives_a_cache_purge(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        \cache_helper::purge_by_definition('mod_classpoll', 'state');
        $this->assertSame($id, (new live_state())->get($this->room->id())['sessionid']);
    }

    /**
     * A phone that rebuilds the state must not undo what the lecturer changes at the same moment.
     */
    public function test_rebuilding_does_not_undo_a_change(): void {
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $change = fn() => $this->manager->act($id, 'freeze');
        // The change happens after the phone has read the database and before it publishes what it read.
        $transport = new class ($change) implements transport {
            /** @var array|null State published last. */
            public ?array $entry = null;

            /**
             * Constructor.
             *
             * @param \Closure|null $change Runs once, before the first state is published.
             */
            public function __construct(
                /** @var \Closure|null Runs once, before the first state is published. */
                private ?\Closure $change
            ) {
            }

            #[\Override]
            public function publish(int $pollid, array $state): void {
                $change = $this->change;
                $this->change = null;
                if ($change) {
                    $change();
                }
                $this->entry = $state;
            }

            #[\Override]
            public function fetch(int $pollid): ?array {
                return $this->entry;
            }

            #[\Override]
            public function forget(int $pollid): void {
                $this->entry = null;
            }
        };
        $this->assertSame('frozen', (new live_state($transport))->get($this->room->id())['status']);
        $this->assertSame('frozen', $transport->entry['state']['status']);
    }

    /**
     * An old copy of the state is replaced by what the database says.
     */
    public function test_old_state_is_rebuilt(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $DB->set_field('classpoll_sessions', 'status', 'frozen', ['id' => $id]);
        $this->assertSame('open', (new live_state())->get($this->room->id())['status']);
        $clock->bump(31);
        $this->assertSame('frozen', (new live_state())->get($this->room->id())['status']);
    }

    /**
     * A second round starts empty and keeps the first for comparison.
     */
    public function test_repoll_compares_rounds(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_room();
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->vote(1, 'B');
        $this->manager->act($id, 'reveal');
        $this->assertTrue(results::current($this->room)['revealed']);

        $session = $this->manager->act($id, 'repoll');
        $clock->bump(2);
        $results = results::for_session($session);
        $this->assertFalse($results['revealed']);
        $this->assertSame(0, $results['total']);
        $this->assertSame([50, 50, 0, 0], array_column($results['bars'], 'previous'));

        $this->vote(0, 'B');
        $this->vote(1, 'B');
        $clock->bump(2);
        $results = results::current($this->room);
        $this->assertSame([0, 2, 0, 0], array_column($results['bars'], 'count'));
        $this->assertSame([0, 100, 0, 0], array_column($results['bars'], 'percent'));
    }

    /**
     * Keys that look like numbers are counted like any other key.
     */
    public function test_results_of_a_scale_after_the_end(): void {
        $this->create_room();
        $id = (int) $this->manager->start('scale5')->id;
        $this->vote(0, '5');
        $this->vote(1, '5');
        $this->vote(2, '1');
        $session = $this->manager->act($id, 'finish');
        $this->assertSame([1, 0, 0, 0, 2], array_column(results::for_session($session)['bars'], 'count'));
        $this->assertSame([33, 0, 0, 0, 67], array_column(results::for_session($session)['bars'], 'percent'));
        $this->assertSame([-1, -1, -1, -1, -1], array_column(results::for_session($session)['bars'], 'previous'));
    }

    /**
     * A question counts once per student, over all rounds, and only if somebody answered it.
     */
    public function test_participation(): void {
        $this->create_room();
        $first = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->vote(1, 'A');
        $this->manager->act($first, 'repoll');
        $this->vote(0, 'B');
        $this->manager->act($first, 'finish');
        $this->manager->act((int) $this->manager->start('abcd')->id, 'finish');
        $this->manager->start('yesno');
        $this->vote(0, 'yes');
        // Asking the next question ends the one before, with full credit.
        $this->manager->start('abcd');

        $summaries = array_map(
            fn(\stdClass $student): array => participation::summary($this->room->id(), (int) $student->id),
            $this->students
        );
        $this->assertSame(['attended' => 2, 'total' => 2, 'percent' => 100], $summaries[0]);
        $this->assertSame(['attended' => 1, 'total' => 2, 'percent' => 50], $summaries[1]);
        $this->assertSame(['attended' => 0, 'total' => 2, 'percent' => 0], $summaries[2]);
    }

    /**
     * Anonymous sessions give credit, but nothing links a person to an answer afterwards.
     */
    public function test_anonymous_session(): void {
        global $DB;
        $this->create_room(['anonymous' => 1]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->vote(0, 'C');
        $this->vote(2, 'B');
        $session = session_manager::find_active($this->room->id());
        $this->assertSame('C', ballot::current_answer($session, (int) $this->students[0]->id));
        $this->manager->act($id, 'finish');

        $this->assertNull($DB->get_field('classpoll_sessions', 'salt', ['id' => $id]));
        $rows = $DB->get_records('classpoll_responses', ['sessionid' => $id]);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertEquals(0, $row->userid);
            $this->assertEquals(0, $row->timemodified);
        }
        $this->assertSame(1, participation::summary($this->room->id(), (int) $this->students[0]->id)['attended']);
        $this->assertSame(0, participation::summary($this->room->id(), (int) $this->students[1]->id)['attended']);
    }

    /**
     * A console that is out of date cannot change a newer question.
     */
    public function test_old_session_is_refused(): void {
        $this->create_room();
        $old = (int) $this->manager->start('abcd')->id;
        $this->manager->start('abcd');
        $this->expectExceptionMessage(get_string('error:sessionover', 'mod_classpoll'));
        $this->manager->act($old, 'finish');
    }

    /**
     * A refused action leaves no transaction open and the running question as it is.
     */
    public function test_refused_action_ends_the_transaction(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->create_room();
        $old = (int) $this->manager->start('abcd')->id;
        $new = (int) $this->manager->start('abcd')->id;
        try {
            $this->manager->act($old, 'reveal');
            $this->fail('The session is over.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:sessionover', $e->errorcode);
        }
        $this->assertFalse($DB->is_transaction_started());
        $this->manager->act($new, 'freeze');
        $this->assertEquals(session_manager::FROZEN, $DB->get_field('classpoll_sessions', 'status', ['id' => $new]));
    }

    /**
     * Start and end are logged, votes are not.
     */
    public function test_events(): void {
        $this->create_room();
        $sink = $this->redirectEvents();
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'finish');
        $events = $sink->get_events();
        $this->assertSame([session_started::class, session_ended::class], array_map('get_class', $events));
        foreach ($events as $event) {
            $this->assertEquals($id, $event->objectid);
            $this->assertEquals($this->room->context, $event->get_context());
            $this->assertNotEmpty($event->get_name());
            $this->assertStringContainsString((string) $id, $event->get_description());
            $this->assertStringContainsString('/mod/classpoll/view.php', $event->get_url()->out());
        }
    }
}
