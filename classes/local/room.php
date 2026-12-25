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

/**
 * A poll room together with its course module and context.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class room {
    /**
     * Constructor.
     *
     * @param \stdClass $poll Record of the classpoll table.
     * @param \cm_info $cm Course module.
     * @param \context_module $context Context of the module.
     */
    private function __construct(
        /** @var \stdClass Record of the classpoll table. */
        public readonly \stdClass $poll,
        /** @var \cm_info Course module. */
        public readonly \cm_info $cm,
        /** @var \context_module Context of the module. */
        public readonly \context_module $context
    ) {
    }

    /**
     * Load a room by course module.
     *
     * @param int $cmid Course module ID.
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'classpoll');
        $poll = $DB->get_record('classpoll', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($poll, $cm, \context_module::instance((int) $cm->id));
    }

    /**
     * Load a room by its own ID.
     *
     * @param int $pollid ID in the classpoll table.
     * @return self
     */
    public static function from_id(int $pollid): self {
        global $DB;
        return self::from_record($DB->get_record('classpoll', ['id' => $pollid], '*', MUST_EXIST));
    }

    /**
     * Load a room by its PIN.
     *
     * @param string $code PIN as returned by {@see join_code::normalise()}, with or without a changing part.
     * @return self|null Null if no room has this PIN.
     */
    public static function from_code(string $code): ?self {
        global $DB;
        $code = join_code::base($code);
        $poll = $code === '' ? false : $DB->get_record('classpoll', ['joincode' => $code]);
        return $poll ? self::from_record($poll) : null;
    }

    /**
     * Load the module that belongs to a record.
     *
     * @param \stdClass $poll Record of the classpoll table.
     * @return self
     */
    private static function from_record(\stdClass $poll): self {
        [, $cm] = get_course_and_cm_from_instance($poll, 'classpoll');
        return new self($poll, $cm, \context_module::instance((int) $cm->id));
    }

    /**
     * ID in the classpoll table.
     *
     * @return int
     */
    public function id(): int {
        return (int) $this->poll->id;
    }

    /**
     * Name of the room, formatted for output.
     *
     * @return string
     */
    public function name(): string {
        return format_string($this->poll->name, true, ['context' => $this->context]);
    }

    /**
     * Name of the room as plain text, for files.
     *
     * @return string
     */
    public function plain_name(): string {
        return format_string($this->poll->name, true, ['context' => $this->context, 'escape' => false]);
    }

    /**
     * PIN as the projector shows it.
     *
     * @return string With a space before the part that changes, if there is one.
     */
    public function pin(): string {
        return $this->poll->joincode . (features::in_use($this->poll, 'rotating') ? ' ' . rotating_code::current($this->id()) : '');
    }

    /**
     * Address encoded in the QR code.
     *
     * @return \moodle_url
     */
    public function join_url(): \moodle_url {
        return new \moodle_url('/mod/classpoll/join.php', ['code' => join_code::normalise($this->pin())]);
    }

    /**
     * Address students can type before they enter the PIN, without the protocol.
     *
     * @return string
     */
    public function typed_url(): string {
        $url = (string) get_config('mod_classpoll', 'shorturl');
        if ($url === '') {
            $url = (new \moodle_url('/mod/classpoll/join.php'))->out(false);
        }
        return preg_replace('~^https?://~', '', $url);
    }

    /**
     * Change something in the room alone and in one transaction.
     *
     * @param callable $change Makes the change and returns a result.
     * @param callable|null $publish Runs after the change was saved, before anybody else can make the next one.
     * @param callable|null $prepare Runs before the transaction starts, so everybody sees at once what it saves.
     * @return mixed What the change returned.
     * @throws \moodle_exception If another change takes too long.
     */
    public function exclusive(callable $change, ?callable $publish = null, ?callable $prepare = null): mixed {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('mod_classpoll')->get_lock('room' . $this->id(), 5);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'mod_classpoll');
        }
        try {
            if ($prepare) {
                $prepare();
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $result = $change();
            } catch (\Throwable $e) {
                // Throws the exception again.
                $transaction->rollback($e);
            }
            $transaction->allow_commit();
            if ($publish) {
                $publish();
            }
            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Log a visit and update view completion.
     */
    public function mark_viewed(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $event = \mod_classpoll\event\course_module_viewed::create([
            'objectid' => $this->id(),
            'context' => $this->context,
        ]);
        $event->add_record_snapshot('classpoll', $this->poll);
        $event->trigger();
        (new \completion_info($this->cm->get_course()))->set_module_viewed($this->cm);
    }
}
