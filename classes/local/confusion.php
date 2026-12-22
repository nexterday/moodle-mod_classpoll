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
 * Students can say that they are lost. The projector shows when a recap would help, but never who asked for it.
 *
 * Only the last signal of each person is stored, and only until that person may send the next one.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class confusion {
    /** @var int Seconds until somebody can send the next signal. */
    public const COOLDOWN = 10 * MINSECS;

    /** @var int Seconds a signal counts. */
    public const WINDOW = 3 * MINSECS;

    /** @var int Share of the class that makes the projector react, in percent. */
    private const SHARE = 15;

    /** @var int Fewest signals that make it react, so nobody stands out. */
    private const FEWEST = 2;

    /** @var int Seconds after which a question says nothing about who is in the room now. */
    private const LECTURE = 4 * HOURSECS;

    /** @var int Seconds a count is reused, so several open projector tabs do not add up. */
    private const MAXAGE = 2;

    /** @var int Current time. */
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
     * Whether the room uses this.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return features::in_use($this->room->poll, 'confusion');
    }

    /**
     * Somebody is lost.
     *
     * @param int $userid Student, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return int Seconds until the next signal is possible.
     * @throws \moodle_exception If the room does not use this.
     */
    public function signal(int $userid, ?visitor $visitor = null): int {
        global $DB;
        if (!$this->is_enabled()) {
            throw new \moodle_exception('error:confusionoff', 'mod_classpoll');
        }
        $wait = $this->wait($userid, $visitor);
        if ($wait) {
            return $wait;
        }
        $DB->delete_records_select(
            'classpoll_confusion',
            'pollid = ? AND timecreated <= ?',
            [$this->room->id(), $this->now - self::COOLDOWN]
        );
        try {
            $DB->insert_record('classpoll_confusion', [
                'pollid' => $this->room->id(),
                'voterkey' => voter::name($userid, $visitor),
                'userid' => $userid,
                'timecreated' => $this->now,
            ]);
        } catch (\dml_write_exception $e) {
            // A second tap was faster. The unique index keeps one signal per person.
            if (!$this->wait($userid, $visitor)) {
                throw $e;
            }
        }
        return self::COOLDOWN;
    }

    /**
     * Seconds somebody has to wait before the next signal.
     *
     * @param int $userid Student, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return int 0 if a signal is possible now.
     */
    public function wait(int $userid, ?visitor $visitor = null): int {
        global $DB;
        $last = $DB->get_field(
            'classpoll_confusion',
            'timecreated',
            ['pollid' => $this->room->id(), 'voterkey' => voter::name($userid, $visitor)]
        );
        return $last ? max(0, (int) $last + self::COOLDOWN - $this->now) : 0;
    }

    /**
     * What the projector shows.
     *
     * @return array Keys: lost, the number of recent signals, and recap, whether they are enough to react.
     */
    public function summary(): array {
        if (!$this->is_enabled()) {
            return ['lost' => 0, 'recap' => false];
        }
        $cache = \cache::make('mod_classpoll', 'tallies');
        $key = 'lost' . $this->room->id();
        $entry = $cache->get($key);
        if (!$entry || $entry['time'] <= $this->now - self::MAXAGE) {
            $entry = ['time' => $this->now, 'summary' => $this->count()];
            $cache->set($key, $entry);
        }
        return $entry['summary'];
    }

    /**
     * Delete signals that no longer matter, in all rooms.
     */
    public static function delete_old(): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $DB->delete_records_select('classpoll_confusion', 'timecreated <= ?', [$now - self::COOLDOWN]);
    }

    /**
     * Count the signals and compare them with the class.
     *
     * @return array See {@see self::summary()}.
     */
    private function count(): array {
        global $DB;
        $lost = $DB->count_records_select(
            'classpoll_confusion',
            'pollid = ? AND timecreated > ?',
            [$this->room->id(), $this->now - self::WINDOW]
        );
        $recap = $lost >= self::FEWEST && 100 * $lost >= self::SHARE * $this->audience();
        return ['lost' => $lost, 'recap' => $recap];
    }

    /**
     * How many people are in the room, judging by the last questions. Before the first one everybody is expected.
     *
     * @return int
     */
    private function audience(): int {
        global $DB;
        $sessions = $DB->get_records_select(
            'classpoll_sessions',
            'pollid = ? AND timestarted > ?',
            [$this->room->id(), $this->now - self::LECTURE],
            'id DESC',
            '*',
            0,
            3
        );
        $sizes = [0];
        foreach ($sessions as $session) {
            foreach (tally::for_session($session, question::find((int) $session->questionid)) as $counts) {
                $sizes[] = array_sum($counts);
            }
        }
        return max($sizes) ?: count_enrolled_users($this->room->context, 'mod/classpoll:vote', 0, true);
    }
}
