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
 * What the administrator of the site allows.
 *
 * A feature that is turned off stops at once in every room. The settings of the rooms are kept, so it comes back when it is
 * allowed again. Anonymous answers are the exception: a room that is anonymous stays so, because students rely on it.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class features {
    /** @var string Rooms can be open to everybody. The only feature that is off by default. */
    public const CONFERENCE = 'allowconference';

    /** @var string Answers can be anonymous. */
    public const ANONYMOUS = 'allowanonymous';

    /** @var string Students can say that they are lost. */
    public const CONFUSION = 'allowconfusion';

    /** @var string The PIN can change all the time. */
    public const ROTATING = 'allowrotating';

    /** @var string Questions can be answered with own words. */
    public const WORDS = 'allowwords';

    /** @var string Offensive words are hidden on the projector. */
    public const FILTER = 'filterwords';

    /** @var string Course pages link to a running question. */
    public const LINK = 'allowlink';

    /** @var string[] Settings of a room that depend on a feature. */
    private const ROOMSETTINGS = [
        'conference' => self::CONFERENCE,
        'confusion' => self::CONFUSION,
        'rotating' => self::ROTATING,
    ];

    /** @var string[] Kinds of questions that students answer with own words. */
    private const WORDTYPES = ['wordcloud', 'text'];

    /**
     * Whether a feature is allowed.
     *
     * @param string $feature One of the constants.
     * @return bool
     */
    public static function is_allowed(string $feature): bool {
        $value = get_config('mod_classpoll', $feature);
        return $value === false ? $feature !== self::CONFERENCE : (bool) $value;
    }

    /**
     * Whether a room uses something, and the site allows it.
     *
     * @param \stdClass $poll Record of the classpoll table.
     * @param string $setting Setting of the room: conference, confusion or rotating.
     * @return bool
     */
    public static function in_use(\stdClass $poll, string $setting): bool {
        return $poll->$setting && self::is_allowed(self::ROOMSETTINGS[$setting]);
    }

    /**
     * Whether a kind of question can be asked.
     *
     * @param string $qtype One of {@see question::TYPES}.
     * @return bool
     */
    public static function allows_kind(string $qtype): bool {
        return !in_array($qtype, self::WORDTYPES, true) || self::is_allowed(self::WORDS);
    }

    /**
     * Refuse a kind of question that is turned off.
     *
     * @param string $qtype One of {@see question::TYPES}.
     * @throws \moodle_exception If it is turned off.
     */
    public static function require_kind(string $qtype): void {
        if (!self::allows_kind($qtype)) {
            throw new \moodle_exception('error:kindoff', 'mod_classpoll');
        }
    }
}
