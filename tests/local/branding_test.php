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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use mod_classpoll\output\console;
use mod_classpoll\output\responder;
use mod_classpoll\room_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(branding::class)]
/**
 * Tests for colour, logo and look.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\branding
 */
final class branding_test extends room_testcase {
    /**
     * Colours to choose.
     *
     * @return array[]
     */
    public static function colours(): array {
        return [['#000000'], ['#ffffff'], ['#002147'], ['#ffd700'], ['#0b7567'], ['#f00'], ['#808080']];
    }

    /**
     * Any colour becomes readable on both kinds of surfaces, and so does the text in it.
     *
     * @dataProvider colours
     * @param string $colour Colour.
     */
    #[DataProvider('colours')]
    public function test_readable(string $colour): void {
        $this->resetAfterTest();
        set_config('accent', $colour, 'mod_classpoll');
        $css = branding::style();
        $this->assertMatchesRegularExpression('/^(--clp-(on)?brand-(dark|light):#[0-9a-f]{6};){4}$/', $css);
        preg_match_all('/#[0-9a-f]{6}/', $css, $found);
        [$dark, $ondark, $light, $onlight] = array_map(branding::parse(...), $found[0]);
        $this->assertGreaterThanOrEqual(4.5, branding::contrast($dark, branding::parse('#172334')));
        $this->assertGreaterThanOrEqual(4.5, branding::contrast($light, branding::parse('#dfe7ee')));
        $this->assertGreaterThanOrEqual(4.5, branding::contrast($dark, $ondark));
        $this->assertGreaterThanOrEqual(4.5, branding::contrast($light, $onlight));
    }

    /**
     * A colour that can be read is not changed.
     */
    public function test_colour_is_kept(): void {
        $this->resetAfterTest();
        set_config('accent', '#002147', 'mod_classpoll');
        $this->assertStringContainsString('--clp-brand-light:#002147;--clp-onbrand-light:#ffffff;', branding::style());
        $this->assertEqualsWithDelta(21, branding::contrast([0, 0, 0], [255, 255, 255]), 0.001);
    }

    /**
     * Without a colour, or with one that is not written as a number, the plugin keeps its own.
     */
    public function test_no_colour(): void {
        $this->resetAfterTest();
        foreach (['', 'teal', 'rgb(1, 2, 3)', '#12345', '"><script>'] as $value) {
            set_config('accent', $value, 'mod_classpoll');
            $this->assertSame('', branding::style(), $value);
        }
    }

    /**
     * Unknown looks and themes fall back to the first.
     */
    public function test_look(): void {
        $this->resetAfterTest();
        $this->assertSame(['calm', 'dark'], [branding::look(), branding::theme()]);
        set_config('look', 'vivid', 'mod_classpoll');
        set_config('projectortheme', 'light', 'mod_classpoll');
        $this->assertSame(['vivid', 'light'], [branding::look(), branding::theme()]);
        set_config('look', 'other', 'mod_classpoll');
        $this->assertSame('calm', branding::look());
    }

    /**
     * The logo has an address that changes with every upload.
     */
    public function test_logo(): void {
        $this->resetAfterTest();
        $this->assertSame('', branding::logo_url());
        get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'mod_classpoll',
            'filearea' => branding::FILEAREA,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'our logo.png',
        ], 'content');
        set_config('logo', '/our logo.png', 'mod_classpoll');
        branding::logo_changed();
        $first = branding::logo_url();
        $this->assertStringEndsWith('/mod_classpoll/logo/1/our%20logo.png', $first);
        branding::logo_changed();
        $this->assertNotSame($first, branding::logo_url());
        $this->assertSame('content', branding::logo_file('our logo.png')->get_content());
        $this->assertNull(branding::logo_file('other.png'));
        $this->assertNull(branding::logo_file('.'));
    }

    /**
     * Projector and phones carry the colour, the projector also the look and the logo.
     */
    public function test_screens(): void {
        global $PAGE;
        $this->create_room();
        set_config('accent', '#ffd700', 'mod_classpoll');
        set_config('look', 'contrast', 'mod_classpoll');
        set_config('projectortheme', 'light', 'mod_classpoll');
        set_config('logo', '/logo.png', 'mod_classpoll');
        $PAGE->set_url('/');
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('mod_classpoll/console', (new console($this->room))->export_for_template($output));
        $this->assertStringContainsString('data-clp-theme="light" data-clp-look="contrast"', $html);
        $this->assertStringContainsString('style="--clp-brand-dark:#ffd700;', $html);
        $this->assertStringContainsString('class="clp-logo"', $html);
        $responder = new responder($this->room, (int) $this->students[0]->id);
        $html = $output->render_from_template('mod_classpoll/responder', $responder->export_for_template($output));
        $this->assertStringContainsString('style="--clp-brand-dark:#ffd700;', $html);
    }
}
