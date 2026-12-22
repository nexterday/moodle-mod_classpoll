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

/**
 * Clears up a room after class, as its settings say.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cleanup {
    /** @var int Keep everything. */
    public const KEEP = 0;

    /** @var int Hide the activity. */
    public const HIDE = 1;

    /** @var int Delete the answers. */
    public const PURGE = 2;

    /** @var int Delete the answers and hide the activity. */
    public const PURGE_AND_HIDE = 3;

    /** @var int[] Delays to choose from, in seconds. */
    public const DELAYS = [0, HOURSECS, DAYSECS, WEEKSECS, 30 * DAYSECS, 90 * DAYSECS, 180 * DAYSECS];

    /** @var int Default delay, in seconds. */
    public const DEFAULTDELAY = 30 * DAYSECS;

    /** @var int[] How long a site can keep answers, in seconds. */
    public const LIMITS = [DAYSECS, WEEKSECS, 30 * DAYSECS, 90 * DAYSECS, 180 * DAYSECS, YEARSECS, 2 * YEARSECS];

    /** @var int Seconds after which a question that was never ended is ended. */
    public const ABANDONED = DAYSECS;

    /** @var int Time of this run. */
    private readonly int $now;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
        $this->now = \core\di::get(\core\clock::class)->time();
    }

    /**
     * How long answers are kept at most on this site, whatever the settings of a room are.
     *
     * @return int Seconds, 0 if there is no limit.
     */
    public static function limit(): int {
        return max(0, (int) get_config('mod_classpoll', 'maxretention'));
    }

    /**
     * Rooms with something to do.
     *
     * @return int[] IDs.
     */
    public static function due(): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $limit = self::limit();
        $sql = 'SELECT DISTINCT p.id
                  FROM {classpoll} p
                  JOIN {classpoll_sessions} s ON s.pollid = p.id
                 WHERE (s.status <> :closed1 AND s.timestarted <= :abandoned)
                       OR (s.status = :closed2 AND s.timeended + p.cleanupdelay <= :now
                           AND ((p.cleanup IN (:purge, :both1) AND s.timepurged = 0)
                                OR (p.cleanup IN (:hide, :both2) AND s.timeended > p.timehidden)))
                       OR (s.status = :closed3 AND s.timepurged = 0 AND s.timeended <= :expired)
              ORDER BY p.id';
        return array_map('intval', $DB->get_fieldset_sql($sql, [
            'closed1' => session_manager::CLOSED,
            'closed2' => session_manager::CLOSED,
            'abandoned' => $now - self::ABANDONED,
            'now' => $now,
            'purge' => self::PURGE,
            'both1' => self::PURGE_AND_HIDE,
            'hide' => self::HIDE,
            'both2' => self::PURGE_AND_HIDE,
            'closed3' => session_manager::CLOSED,
            // Without a limit no question is old enough.
            'expired' => $limit ? $now - $limit : -1,
        ]));
    }

    /**
     * Do what is due.
     *
     * @return bool False if the gradebook refused the grades. Nothing was deleted or hidden then.
     */
    public function run(): bool {
        (new session_manager($this->room))->end_abandoned($this->now - self::ABANDONED);
        $mode = (int) $this->room->poll->cleanup;
        $purge = $this->sessions_to_purge();
        $hide = in_array($mode, [self::HIDE, self::PURGE_AND_HIDE], true) && $this->should_hide();
        if (!$purge && !$hide) {
            return true;
        }
        if (!(new gradebook($this->room->poll))->update_grades()) {
            return false;
        }
        if ($purge) {
            $this->purge($purge);
        }
        if ($hide) {
            $this->hide();
        }
        return true;
    }

    /**
     * Sessions whose answers are due.
     *
     * @return int[] IDs.
     */
    private function sessions_to_purge(): array {
        global $DB;
        $delays = [];
        if (in_array((int) $this->room->poll->cleanup, [self::PURGE, self::PURGE_AND_HIDE], true)) {
            $delays[] = (int) $this->room->poll->cleanupdelay;
        }
        if (self::limit()) {
            $delays[] = self::limit();
        }
        if (!$delays) {
            return [];
        }
        return array_map('intval', $DB->get_fieldset_select(
            'classpoll_sessions',
            'id',
            'pollid = ? AND status = ? AND timepurged = 0 AND timeended <= ?',
            [$this->room->id(), session_manager::CLOSED, $this->now - min($delays)]
        ));
    }

    /**
     * Whether the last question is long enough ago. A room that somebody showed again stays visible until the next question.
     *
     * @return bool
     */
    private function should_hide(): bool {
        global $DB;
        if (session_manager::find_active($this->room->id())) {
            return false;
        }
        $last = (int) $DB->get_field('classpoll_sessions', 'MAX(timeended)', ['pollid' => $this->room->id()]);
        return $last > (int) $this->room->poll->timehidden && $last <= $this->now - (int) $this->room->poll->cleanupdelay;
    }

    /**
     * Delete the answers of sessions. Their final counts and the participation stay.
     *
     * @param int[] $sessionids Sessions that have ended.
     */
    private function purge(array $sessionids): void {
        $this->room->exclusive(function () use ($sessionids): void {
            global $DB;
            foreach (array_chunk($sessionids, 500) as $chunk) {
                [$insql, $params] = $DB->get_in_or_equal($chunk);
                $DB->delete_records_select('classpoll_responses', "sessionid $insql", $params);
                $DB->set_field_select('classpoll_sessions', 'timepurged', $this->now, "id $insql", $params);
            }
        });
        answers_purged::create([
            'context' => $this->room->context,
            'objectid' => $this->room->id(),
            'other' => ['sessions' => count($sessionids)],
        ])->trigger();
    }

    /**
     * Hide the activity from students.
     *
     * Moodle hides grades together with their activity. Here they must keep counting in the course total students see.
     */
    private function hide(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $DB->set_field('classpoll', 'timehidden', $this->now, ['id' => $this->room->id()]);
        if ($this->room->cm->visible) {
            $items = \grade_item::fetch_all([
                'courseid' => $this->room->poll->course,
                'itemtype' => 'mod',
                'itemmodule' => 'classpoll',
                'iteminstance' => $this->room->id(),
            ]) ?: [];
            formatactions::cm($this->room->cm->get_course())->set_visibility((int) $this->room->cm->id, 0);
            foreach ($items as $item) {
                $item->set_hidden((int) $item->hidden);
            }
            $cm = get_coursemodule_from_id('classpoll', $this->room->cm->id, 0, false, MUST_EXIST);
            \core\event\course_module_updated::create_from_cm($cm, $this->room->context)->trigger();
        }
    }
}
