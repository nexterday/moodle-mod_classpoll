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
 * Choices in the settings of a room and what new rooms start with.
 *
 * The settings form of the activity and the site settings share them.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class room_settings {
    /** @var int[] What new rooms start with if the administrator has not chosen anything else. */
    private const DEFAULTS = [
        'anonymous' => 0,
        'recap' => recap::SOLUTIONS,
        'confusion' => 1,
        'discussion' => session_manager::DEFAULTDISCUSSION,
        'rotating' => 0,
        'cleanup' => cleanup::KEEP,
        'cleanupdelay' => cleanup::DEFAULTDELAY,
    ];

    /**
     * Default of the plugin.
     *
     * @param string $name Column of the classpoll table.
     * @return int
     */
    public static function built_in(string $name): int {
        return self::DEFAULTS[$name];
    }

    /**
     * What new rooms on this site start with.
     *
     * @param string $name Column of the classpoll table.
     * @return int
     */
    public static function default_for(string $name): int {
        $value = get_config('mod_classpoll', 'default_' . $name);
        return $value === false ? self::DEFAULTS[$name] : (int) $value;
    }

    /**
     * What students can look up after class.
     *
     * @return string[]
     */
    public static function recaps(): array {
        return [
            recap::SOLUTIONS => get_string('recapsetting:solutions', 'mod_classpoll'),
            recap::ANSWERS => get_string('recapsetting:answers', 'mod_classpoll'),
            recap::OFF => get_string('recapsetting:off', 'mod_classpoll'),
        ];
    }

    /**
     * Times for a discussion.
     *
     * @return string[] By seconds.
     */
    public static function discussions(): array {
        $times = [0 => get_string('discussion:none', 'mod_classpoll')];
        foreach (session_manager::DISCUSSIONS as $seconds) {
            $times[$seconds] = format_time($seconds);
        }
        return $times;
    }

    /**
     * What happens after class.
     *
     * @return string[]
     */
    public static function cleanups(): array {
        return [
            cleanup::KEEP => get_string('cleanupmode:keep', 'mod_classpoll'),
            cleanup::PURGE => get_string('cleanupmode:purge', 'mod_classpoll'),
            cleanup::HIDE => get_string('cleanupmode:hide', 'mod_classpoll'),
            cleanup::PURGE_AND_HIDE => get_string('cleanupmode:both', 'mod_classpoll'),
        ];
    }

    /**
     * How long after a question the clean-up happens.
     *
     * @return string[] By seconds.
     */
    public static function delays(): array {
        $delays = [];
        foreach (cleanup::DELAYS as $delay) {
            $delays[$delay] = $delay ? format_time($delay) : get_string('cleanupdelay:none', 'mod_classpoll');
        }
        return $delays;
    }

    /**
     * How long a site can keep answers.
     *
     * @return string[] By seconds.
     */
    public static function limits(): array {
        $limits = [0 => get_string('setting:maxretention_none', 'mod_classpoll')];
        foreach (cleanup::LIMITS as $limit) {
            $limits[$limit] = format_time($limit);
        }
        return $limits;
    }
}
