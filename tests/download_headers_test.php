<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for the http headers sent with downloads.
 *
 * @package    report_advancedgrading
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace report_advancedgrading;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/report/advancedgrading/locallib.php');

/**
 * Tests for report_advancedgrading_download_headers() and report_advancedgrading_download_names().
 *
 * @package    report_advancedgrading
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('report_advancedgrading_download_headers')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_advancedgrading_download_names')]
final class download_headers_test extends \advanced_testcase {
    /**
     * Xlsx downloads get the spreadsheet content type and a quoted filename.
     */
    public function test_xlsx_headers(): void {
        $headers = report_advancedgrading_download_headers('Course-Assignment', 'Xlsx');

        $this->assertSame([
            'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition: attachment; filename="Course-Assignment.xlsx"',
        ], $headers);
    }

    /**
     * Csv downloads get the text/csv content type with a charset.
     */
    public function test_csv_headers(): void {
        $headers = report_advancedgrading_download_headers('Course-Assignment', 'Csv');

        $this->assertSame([
            'Content-Type: text/csv; charset=utf-8',
            'Content-Disposition: attachment; filename="Course-Assignment.csv"',
        ], $headers);
    }

    /**
     * Unsafe characters are removed from the filename, other characters kept.
     */
    public function test_filename_is_cleaned(): void {
        $headers = report_advancedgrading_download_headers('Maths_"A"_&_Stats;_Café-Essay<1>', 'Csv');

        $this->assertSame(
            'Content-Disposition: attachment; filename="Maths_A__Stats;_Café-Essay1.csv"',
            $headers[1]
        );
    }

    /**
     * Long multibyte names are cut to 200 bytes without splitting a character,
     * and the extension is kept.
     */
    public function test_filename_byte_limit(): void {
        $name = str_repeat('数学', 60) . '-' . str_repeat('作文', 40);
        $headers = report_advancedgrading_download_headers($name, 'Xlsx');

        $this->assertMatchesRegularExpression('/^Content-Disposition: attachment; filename="(.*)\.xlsx"$/u', $headers[1]);
        preg_match('/filename="(.*)\.xlsx"/u', $headers[1], $matches);
        $this->assertLessThanOrEqual(200, strlen($matches[1]));
        $this->assertTrue(mb_check_encoding($matches[1], 'UTF-8'));
        $this->assertStringStartsWith('数学数学', $matches[1]);
    }

    /**
     * Multi-language markup in the course and activity names is filtered,
     * and the sheet title is cut by characters, not bytes.
     */
    public function test_download_names_multilang(): void {
        $this->resetAfterTest();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'fullname' => '<span lang="en" class="multilang">Maths 101</span>'
                . '<span lang="fr" class="multilang">Mathématiques 101</span>',
        ]);
        $assign = $generator->create_module('assign', [
            'course' => $course->id,
            'name' => '<span lang="en" class="multilang">Essay & notes</span>'
                . '<span lang="fr" class="multilang">Rédaction</span>',
        ]);
        $cm = get_fast_modinfo($course)->get_cm($assign->cmid);

        $names = report_advancedgrading_download_names($course, $cm);
        $this->assertSame('Maths_101-Essay_&_notes', $names['filename']);
        $this->assertSame('Essay_&_notes', $names['sheettitle']);

        // The sheet title is cut to 30 characters without splitting a multibyte character.
        $assign = $generator->create_module('assign', ['course' => $course->id, 'name' => str_repeat('é', 40)]);
        $cm = get_fast_modinfo($course)->get_cm($assign->cmid);
        $names = report_advancedgrading_download_names($course, $cm);
        $this->assertSame(str_repeat('é', 30), $names['sheettitle']);
    }
}
