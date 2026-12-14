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
 * Tests for report_advancedgrading_download_headers().
 *
 * @package    report_advancedgrading
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('report_advancedgrading_download_headers')]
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
}
