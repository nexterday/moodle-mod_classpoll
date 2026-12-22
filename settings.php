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

/**
 * Site settings of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\branding;
use mod_classpoll\local\features;
use mod_classpoll\local\room_settings;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $text = fn(string $name, ?string $a = null): lang_string => new lang_string($name, 'mod_classpoll', $a);
    $heading = fn(string $name): admin_setting_heading => new admin_setting_heading(
        'mod_classpoll/' . $name,
        $text('heading:' . $name),
        $text('heading:' . $name . '_desc')
    );

    $named = fn(string $prefix, array $names): array => array_combine(
        $names,
        array_map(fn(string $name): string => get_string("$prefix:$name", 'mod_classpoll'), $names)
    );

    $settings->add(new admin_setting_configtext(
        'mod_classpoll/shorturl',
        $text('setting:shorturl'),
        $text('setting:shorturl_desc', $CFG->wwwroot . '/mod/classpoll/join.php'),
        '',
        PARAM_URL
    ));

    $settings->add($heading('appearance'));
    $settings->add(new admin_setting_configcolourpicker(
        'mod_classpoll/accent',
        $text('setting:accent'),
        $text('setting:accent_desc'),
        ''
    ));
    $logo = new admin_setting_configstoredfile(
        'mod_classpoll/logo',
        $text('setting:logo'),
        $text('setting:logo_desc'),
        branding::FILEAREA,
        0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg']]
    );
    $logo->set_updatedcallback([branding::class, 'logo_changed']);
    $settings->add($logo);
    $settings->add(new admin_setting_configselect(
        'mod_classpoll/look',
        $text('setting:look'),
        $text('setting:look_desc'),
        branding::LOOKS[0],
        $named('look', branding::LOOKS)
    ));
    $settings->add(new admin_setting_configselect(
        'mod_classpoll/projectortheme',
        $text('setting:projectortheme'),
        $text('setting:projectortheme_desc'),
        branding::THEMES[0],
        $named('theme', branding::THEMES)
    ));

    $settings->add($heading('features'));
    $switches = [
        features::ANONYMOUS, features::WORDS, features::FILTER, features::CONFUSION, features::ROTATING, features::LINK,
        features::CONFERENCE,
    ];
    foreach ($switches as $feature) {
        $settings->add(new admin_setting_configcheckbox(
            'mod_classpoll/' . $feature,
            $text('setting:' . $feature),
            $text('setting:' . $feature . '_desc'),
            $feature === features::CONFERENCE ? 0 : 1
        ));
    }

    $settings->add(new admin_setting_configtextarea(
        'mod_classpoll/blockedwords',
        $text('setting:blockedwords'),
        $text('setting:blockedwords_desc'),
        '',
        PARAM_RAW,
        60,
        4
    ));

    $settings->add($heading('retention'));
    $settings->add(new admin_setting_configselect(
        'mod_classpoll/maxretention',
        $text('setting:maxretention'),
        $text('setting:maxretention_desc'),
        0,
        room_settings::limits()
    ));

    $settings->add($heading('defaults'));
    foreach (['anonymous', 'confusion', 'rotating'] as $name) {
        $settings->add(new admin_setting_configcheckbox(
            'mod_classpoll/default_' . $name,
            $text($name),
            $text($name . '_help'),
            room_settings::built_in($name)
        ));
    }
    $choices = [
        'recap' => ['recapsetting', 'recapsetting_help', room_settings::recaps()],
        'discussion' => ['discussion', 'discussion_help', room_settings::discussions()],
        'cleanup' => ['cleanupmode', 'cleanupmode_help', room_settings::cleanups()],
        'cleanupdelay' => ['cleanupdelay', 'setting:cleanupdelay_desc', room_settings::delays()],
    ];
    foreach ($choices as $name => [$label, $description, $options]) {
        $settings->add(new admin_setting_configselect(
            'mod_classpoll/default_' . $name,
            $text($label),
            $text($description),
            room_settings::built_in($name),
            $options
        ));
    }
}
