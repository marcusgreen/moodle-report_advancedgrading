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
 * Shared code for the advancedgrading methods
 *
 *
 * @package    report_advancedgrading
 * @copyright  2022 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/assign/locallib.php');

defined('MOODLE_INTERNAL') || die;

/**
 * Get the structure of this grading definition
 * This function  should be renamed or moved into a class something like
 * report_advancedgrading\lib to avoid name clashes in the future.
 *
 * @param int $assignid
 * @return false|\stdClass
 */
function get_grading_definition(int $assignid) {
    global $DB;
    $sql = "SELECT gdef.id AS definitionid, ga.activemethod, gdef.name AS definition
              FROM {assign} assign
              JOIN {course_modules} cm ON cm.instance = assign.id
              JOIN {context} ctx ON ctx.instanceid = cm.id
              JOIN {grading_areas} ga ON ctx.id = ga.contextid
              JOIN {grading_definitions} gdef ON (ga.id = gdef.areaid AND ga.activemethod = gdef.method)
             WHERE assign.id = :assignid AND gdef.method = ga.activemethod";
    $definition = $DB->get_record_sql($sql, ['assignid' => $assignid]);
    return $definition;
}

/**
 * Remove grading records for students the current user may not see
 * because of the activity group mode. Mirrors the behaviour of the
 * assignment grading table: with separate groups and without
 * moodle/site:accessallgroups only members of the active group are shown.
 *
 * @param array $dbrecords records returned by a grading method get_data()
 * @param cm_info $cm the assignment course module
 * @return array the records the current user is allowed to see
 */
function report_advancedgrading_filter_by_group(array $dbrecords, cm_info $cm): array {
    $groupmode = groups_get_activity_groupmode($cm);
    if ($groupmode == NOGROUPS) {
        return $dbrecords;
    }
    $currentgroup = groups_get_activity_group($cm, true);
    if (!$currentgroup) {
        // Zero means "All participants", which is only offered with visible groups
        // or accessallgroups. Otherwise the user belongs to no group and sees nobody.
        $context = context_module::instance($cm->id);
        if ($groupmode == VISIBLEGROUPS || has_capability('moodle/site:accessallgroups', $context)) {
            return $dbrecords;
        }
        return [];
    }
    $members = groups_get_members($currentgroup, 'u.id');
    return array_filter($dbrecords, function ($record) use ($members) {
        return isset($members[$record->userid]);
    });
}

/**
 * Get object with list of groups each user is in.
 * Credit to Dan Marsden for this idea/function
 * @param int $courseid
 * @param int $groupingid limit to groups in this grouping, 0 for all course groups
 */
function report_advancedgrading_get_user_groups($courseid, int $groupingid = 0): array {
    global $DB;

    $params = ['courseid' => $courseid];
    $groupingjoin = '';
    if ($groupingid) {
        $groupingjoin = 'JOIN {groupings_groups} gg ON gg.groupid = g.id AND gg.groupingid = :groupingid';
        $params['groupingid'] = $groupingid;
    }
    $sql = "SELECT gm.userid,g.id, g.name
              FROM {groups} g
              JOIN {groups_members} gm ON gm.groupid = g.id
              $groupingjoin
             WHERE g.courseid = :courseid
          ORDER BY gm.userid";
    $rs = $DB->get_recordset_sql($sql, $params);
    foreach ($rs as $row) {
        if (!isset($groupsbyuser[$row->userid])) {
            $groupsbyuser[$row->userid] = [];
        }
        $groupsbyuser[$row->userid][] = $row->name;
    }
    $rs->close();
    return $groupsbyuser ?? [];
}

/**
 * Is the site-wide "Show user identity" (showuseridentity) configuration
 * used to decide the identity columns, rather than the plugin settings.
 *
 * @return bool
 */
function report_advancedgrading_use_site_identity(): bool {
    return (bool) get_config('report_advancedgrading', 'usesiteidentity');
}

/**
 * Get the site identity fields the current user may see in this context.
 * Returns an empty array when the usesiteidentity setting is off.
 *
 * @param \context $context
 * @return string[]
 */
function report_advancedgrading_get_identity_fields(\context $context): array {
    if (!report_advancedgrading_use_site_identity()) {
        return [];
    }
    return \core_user\fields::get_identity_fields($context);
}

/**
 * Get the ordered student columns for the report, keyed by field name with
 * the column label as the value. Labels are ready for output: lang strings,
 * or custom profile field names already passed through format_string().
 *
 * When usesiteidentity is off the profilefields setting is used unchanged.
 * When it is on, email and idnumber from profilefields are ignored and the
 * site identity fields the user may see are added instead.
 *
 * @param \context $context
 * @return array
 */
function report_advancedgrading_get_columns(\context $context): array {
    $profileconfig = trim(get_config('report_advancedgrading', 'profilefields'));
    $profilefields = empty($profileconfig) ? [] : explode(',', $profileconfig);
    $usesiteidentity = report_advancedgrading_use_site_identity();

    $columns = [];
    foreach ($profilefields as $field) {
        if ($usesiteidentity && in_array($field, ['email', 'idnumber'])) {
            continue;
        }
        $columns[$field] = get_string($field);
    }
    if (!$usesiteidentity) {
        return $columns;
    }
    // Groups goes after the identity fields.
    $groups = isset($columns['groups']) ? ['groups' => $columns['groups']] : [];
    unset($columns['groups']);

    foreach (report_advancedgrading_get_identity_fields($context) as $field) {
        if (!isset($columns[$field])) {
            $columns[$field] = \core_user\fields::get_display_name($field);
        }
    }
    return $columns + $groups;
}

/**
 * Get the SQL fragments to add the site identity fields to a query where the
 * student user table has the alias stu. Fields that every query already selects
 * are excluded. Selects have a leading comma.
 *
 * @param \context $context
 * @return \stdClass with selects, joins and params
 */
function report_advancedgrading_get_identity_sql(\context $context): \stdClass {
    if (!report_advancedgrading_use_site_identity()) {
        return (object) ['selects' => '', 'joins' => '', 'params' => []];
    }
    return \core_user\fields::for_identity($context)
        ->excluding('username', 'email', 'idnumber')
        ->get_sql('stu', true);
}

/**
 * Get the descriptive header fields that detail
 * the details of the grading setup
 *
 * @param array $data
 * @param array $criteria
 * @param \stdClass $course
 * @param \cm_info $assign
 * @param \stdClass $gdef
 * @return array
 */
function header_fields(array $data, array $criteria, \stdClass $course, \cm_info $assign, \stdClass $gdef): array {
    foreach ($criteria as $criterion) {
        $data['criteria'][] = [
            'description' => $criterion,
        ];
    }

    $data['header'] = [
        'coursename' => format_string($course->fullname),
        'assignment' => format_string($assign->name),
        'gradingmethod' => get_string('pluginname', 'gradingform_' . $gdef->activemethod),
        'definition' => $gdef->definition,
    ];

    $criterion = [];
    $data['studentheaders'] = "";
    foreach ($data['columns'] as $label) {
            $data['studentheaders'] .= "<th " . $data['headerstyle'] . "><b>" . $label . "</b></th>";
    }
    return $data;
}

/**
 * Assemble the profile fields as configured in
 * settings and also the criterion
 *
 * @param array $data
 * @param array $dbrecords
 * @return array
 */
function user_fields(array $data, array $dbrecords): array {
    foreach ($dbrecords as $grade) {
        $student['userid'] = $grade->userid;
        foreach ($data['profilefields'] as $field) {
            if ($field == 'groups') {
                continue;
            }
            $student[$field] = $grade->$field ?? '';
        }
        $data['students'][$grade->userid] = $student;
    }
    return $data;
}

/**
 * Send output either to the browser or
 * to a file download
 *
 * @param string $form
 * @param string $dload
 * @param array $data
 * @param string $page
 * @return void
 */
function send_output(string $form, string $dload, array $data, string $page): void {
    global $OUTPUT, $PAGE;
    $PAGE->set_cm($data['cm']);
    if ($dload) {
        download($page, $data);
        echo $OUTPUT->header();
    } else {
        $groupmenu = groups_print_activity_menu($data['cm'], $PAGE->url, true);
        $html = $groupmenu . $form . $page;
        $PAGE->set_pagelayout('report');
        echo $OUTPUT->header();
        echo $OUTPUT->container($html, 'advancedgrading-main');
    }
    echo $OUTPUT->footer();
}
/**
 * Initialise stuff common to all grading methods
 *
 * @param array $data
 * @return array
 */
function init(array $data): array {
    global $PAGE, $DB;

    $data['courseidvalue'] = 'value=' . $data['courseid'];

    $modinfo = get_fast_modinfo($data['courseid']);
    $data['cm'] = $modinfo->get_cm($data['modid']);
    if ($data['cm']->modname !== 'assign') {
        throw new \moodle_exception('invalidcoursemodule', 'error');
    }
    $data['course'] = $DB->get_record('course', ['id' => $data['courseid']], '*', MUST_EXIST);
    $data['gradingdefinition'] = get_grading_definition($data['cm']->instance);

    $data['context'] = \context_module::instance($data['cm']->id);
    if (empty($data['gradingdefinition']) || $data['gradingdefinition']->activemethod !== $data['grademethod']) {
        $manageurl = new moodle_url('/grade/grading/manage.php', [
            'contextid' => $data['context']->id,
            'component' => 'mod_assign',
            'area' => 'submissions',
        ]);
        throw new \moodle_exception(
            'nogradingform',
            'report_advancedgrading',
            $manageurl,
            get_string('pluginname', 'gradingform_' . $data['grademethod'])
        );
    }

    $data['columns'] = report_advancedgrading_get_columns($data['context']);
    $data['profilefields'] = array_keys($data['columns']);
    $data['studentspan'] = count($data['profilefields']);

    $data['colcount'] = count($data['profilefields']);
    $data['colcount'] += 4; // Always 4 cols in the summary.
    $data['assign'] = new assign($data['context'], $data['cm'], $data['cm']->get_course());

    if ($data['grademethod'] == 'rubric_ranges') {
        $criteriatable = 'gradingform_' . $data['grademethod'] . '_c';
    } else {
        $criteriatable = 'gradingform_' . $data['grademethod'] . '_criteria';
    }
    // Marking guide criteria are named by shortname, description is optional.
    $criterionname = ($data['grademethod'] == 'guide') ? 'shortname' : 'description';
    $data['criteriarecord'] = $DB->get_records_menu(
        $criteriatable,
        ['definitionid' => (int) $data['gradingdefinition']->definitionid],
        'sortorder',
        'id, ' . $criterionname
    );
    $data = header_fields($data, $data['criteriarecord'], $data['course'], $data['cm'], $data['gradingdefinition']);
    $data['definition'] = get_grading_definition($data['cm']->instance);
    $data['formaction'] = 'action=' . $data['grademethod'] . '.php?id=' . $data['courseid'] . '&modid=' . $data['modid'];
    // Summary always has 4 columns.
    $data['summaryspan'] = 4;
    // TODO check if headerspanis actually used.
    $data['headerspan'] = $data['colcount'];

    $event = \report_advancedgrading\event\report_viewed::create([
        'context' => $data['context'],
        'other' => [
            'gradingmethod' => $data['grademethod'],
        ],
    ]);
    $event->add_record_snapshot('course_modules', $data['cm']);
    $event->trigger();

    $urlparams['id'] = $data['courseid'];
    $urlparams['modid'] = $data['modid'];
    $url = new moodle_url('/report/advancedgrading/' . $data['grademethod'] . '.php', $urlparams);

    $PAGE->set_url($url, $urlparams);
    $returnurl = new moodle_url('/mod/assign/view.php', ['id' => $data['cm']->id]);
    $PAGE->navbar->add($data['cm']->name, $returnurl);
    $PAGE->navbar->add($data['reportname']);

    $PAGE->set_context($data['context']);

    $PAGE->set_pagelayout('report');
    $PAGE->set_title($data['reportname']);

    return $data;
}

/**
 * Assemble the grades into the data array from
 * the returned deatabase records.
 *
 * @param array $data
 * @param array $dbrecords
 * @return array
 */
function get_grades(array $data, array $dbrecords): array {
    global $DB;
    $gradeoutof = reset($dbrecords)->gradeoutof;
    if ($gradeoutof < 0) {
        $scale = $DB->get_record('scale', ['id' => - ($gradeoutof)], 'scale');
        $scaleoptions = make_menu_from_list($scale->scale);
    }

    foreach ($dbrecords as $grade) {
        $data['criterion'][$grade->criterionid] = $grade->description;
        $g[$grade->userid][$grade->criterionid] = [
            'userid' => $grade->userid,
            'score' => number_format($grade->grade_rub_range ?? $grade->score, 2),
            'definition' => $grade->definition ?? "",
            'feedback' => $grade->remark,
        ];
        if (isset($scaleoptions)) {
            $formattedgrade = $scaleoptions[round($grade->grade)] ?? $scaleoptions[1];
        } else {
            $formattedgrade = number_format($grade->grade, 2);
        }

        $gi = [
            'overallfeedback' => $grade->overallfeedback,
            'overallfeedbackformat' => $grade->overallfeedbackformat ?? FORMAT_HTML,
            'grader' => gradedbydata($grade),
            'timegraded' => $grade->modified,
            'grade' => $formattedgrade,
        ];

        foreach ($data['students'] as $student) {
            if ($student['userid'] == $grade->userid) {
                $data['students'][$grade->userid]['grades'] = $g[$grade->userid];
                $data['students'][$grade->userid]['gradeinfo'] = $gi;
            }
        }
    }
    return $data;
}
/**
 * Add group membership to student data
 *
 * @param array $data
 * @param int $courseid
 * @return array
 */
function add_groups(array $data, int $courseid): array {
    $groupingid = isset($data['cm']) ? (int) $data['cm']->groupingid : 0;
    $groups = report_advancedgrading_get_user_groups($courseid, $groupingid);
    foreach (array_keys($data['students']) as $userid) {
        if (isset($groups[$userid])) {
            $data['students'][$userid]['groups'] = implode(" ", $groups[$userid]);
        } else {
            $data['students'][$userid]['groups'] = "";
        }
    }
    return $data;
}
/**
 * Get student data for each
 * student column
 *
 * @param array $data
 * @param array $student
 * @return string
 */
function get_student_cells(array $data, array $student): string {
    $cell = '';
    foreach ($data['profilefields'] as $field) {
        $cell .= '<td>' . s($student[$field] ?? '') . '</td>';
    }
    return $cell;
}
/**
 * Obscure the identify of students when blind marking
 * is enabled. These identities will match those shown
 * in gthe gradebook.
 *
 * @param array $data
 * @param [type] $assign
 * @param [type] $cm
 * @return array
 */
function set_blindmarking(array $data, $assign, $cm): array {
    if ($assign->is_blind_marking()) {
        $identityfields = report_advancedgrading_get_identity_fields($assign->get_context());
        foreach ($data as &$user) {
            $anonymousid = get_string('participant', 'report_advancedgrading') .
                ' ' . \assign::get_uniqueid_for_user_static($cm->instance, $user->userid);
            $user->username = $anonymousid;
            $user->firstname = $anonymousid;
            $user->lastname = $anonymousid;
            $user->email = $anonymousid;
            $user->idnumber = $anonymousid;
            foreach ($identityfields as $field) {
                $user->$field = $anonymousid;
            }
        }
    }
    return $data;
}
/**
 * Columns shown at the end of the tabale summarisng
 * The marking and who did it.
 * Overall feedback is editor HTML so is cleaned with format_text,
 * everything else is plain text and escaped.
 *
 * @param array $data
 * @param array $student
 * @return string
 */
function get_summary_cells(array $data, array $student): string {
    $gradeinfo = $student['gradeinfo'];
    $feedback = format_text(
        $gradeinfo['overallfeedback'] ?? '',
        $gradeinfo['overallfeedbackformat'] ?? FORMAT_HTML,
        ['context' => $data['context']]
    );
    $cell = '<td>' . $feedback . '</td>';
    $cell .= '<td>' . s($gradeinfo['grade']) . '</td>';
    $cell .= '<td>' . s($gradeinfo['grader']) . '</td>';
    $cell .= '<td>' . \userdate($gradeinfo['timegraded'], "%d %b %Y %I:%M %p") . '</td>';
    return $cell;
}
/**
 * Download the formatted spreadsheet or
 * CSV (comma separated values) file.
 * The file name is the Course shortame with a dash
 * Then the activity name with any spaces removed.
 *
 * @param string $spreadsheet
 * @param array $data
 * @return void
 */
function download(string $spreadsheet, array $data) {
    $spreadsheet = preg_replace('/<(\s*)img[^<>]*>/i', '', $spreadsheet);

    $reader = new \PhpOffice\PhpSpreadsheet\Reader\Html();
    $spreadsheet = $reader->loadFromString($spreadsheet);
    report_advancedgrading_neutralise_formulas($spreadsheet);
    $csvdownload = optional_param('csvdownload', '', PARAM_TEXT);
    $viewsubmissions = optional_param('viewsubmissions', '', PARAM_TEXT);

    if ($viewsubmissions > "") {
        $params = [
            'id' => $data['modid'],
            'action' => 'grading',
        ];
        redirect(new moodle_url("/mod/assign/view.php?", $params));
    }
    $names = report_advancedgrading_download_names($data['course'], $data['cm']);
    $filename = $names['filename'];

    if ($csvdownload > "") {
        $filetype = 'Csv';
    } else {
        $filetype = 'Xlsx';
    }
    $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, $filetype);
    if ($filetype == 'Xlsx') {
        $sheet = $writer->getSpreadsheet()->getActiveSheet();
        $colcount = $data['colcount'];
        $colcount = $data['colcount'];

        // Generate the alphabet based on the column quantity.
        $alphabet = [];
        for ($l = 'A', $i = 0; $i <= $colcount + 1; $l++, $i++) {
            $alphabet[] = $l;
        }

        $lastcol = $alphabet[$colcount + 1];
        // Merge the header cells containing metadata like course name etc.
        $sheet->mergeCells('A1:' . $lastcol . '1');
        $sheet->mergeCells('A2:' . $lastcol . '2');
        $sheet->mergeCells('A3:' . $lastcol . '3');
        $sheet->mergeCells('A4:' . $lastcol . '4');

        $color = new Color();
        $color->setRGB('CDCDCD');
        $color2 = new Color();
        $color2->setRGB('D3D3D3');
        $sheet->getStyle('A6:' . $lastcol . '7')->getFill()->setFillType(Fill::FILL_GRADIENT_LINEAR);
        $sheet->getStyle('A6:' . $lastcol . '7')->getFill()->setStartColor($color);
        $sheet->getStyle('A6:' . $lastcol . '7')->getFill()->setEndColor($color2);
        $sheet->getColumnDimension($lastcol)->setAutoSize(true);

        $sheet->setTitle($names['sheettitle']);
    }
    output_header($filename, $filetype);
    $writer->save('php://output');
    exit();
}

/**
 * Convert any formula cells in the spreadsheet to plain text.
 *
 * The report never generates formulas, so a formula cell can only come from
 * user content such as feedback starting with "=". Left as a formula it would
 * either fail to calculate on export or be executed when the file is opened.
 *
 * @param Spreadsheet $spreadsheet
 * @return void
 */
function report_advancedgrading_neutralise_formulas(Spreadsheet $spreadsheet): void {
    foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $cell->setValueExplicit($cell->getValue(), DataType::TYPE_STRING);
                    $cell->getStyle()->setQuotePrefix(true);
                }
            }
        }
    }
}

/**
 * Get the download filename (without extension) and the spreadsheet title.
 *
 * The course and activity names are passed through format_string() so
 * multi-language markup is filtered out the same way as on screen.
 *
 * @param \stdClass $course
 * @param \cm_info $cm
 * @return array with filename and sheettitle
 */
function report_advancedgrading_download_names(\stdClass $course, \cm_info $cm): array {
    $coursecontext = \context_course::instance($course->id);
    $coursename = format_string($course->fullname, true, ['context' => $coursecontext, 'escape' => false]);
    $assignmentname = $cm->get_formatted_name(['escape' => false]);

    $coursename = str_replace(' ', '_', $coursename);
    // Also replace characters considered invalid in PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::INVALID_CHARACTERS.
    $assignmentname = str_replace([' ', '*', ':', '/', '\\', '?', '[', ']'], '_', $assignmentname);

    return [
        'filename' => $coursename . '-' . $assignmentname,
        // Spreadsheet titles are limited to 31 characters.
        'sheettitle' => \core_text::substr($assignmentname, 0, 30),
    ];
}

/**
 * Build the http headers for a download.
 *
 * The filename is cleaned so characters such as quotes in the
 * course or assignment name cannot break the header, and limited
 * in bytes so long multibyte names stay within filesystem limits.
 *
 * @param string $filename filename without extension
 * @param string $filetype Xlsx or Csv
 * @return string[] header lines
 */
function report_advancedgrading_download_headers(string $filename, string $filetype): array {
    if ($filetype == 'Xlsx') {
        $contenttype = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    } else {
        $contenttype = 'text/csv; charset=utf-8';
    }
    $filename = \core_text::str_max_bytes(clean_filename($filename), 200);
    $filename .= '.' . strtolower($filetype);
    return [
        'Content-Type: ' . $contenttype,
        'Content-Disposition: attachment; filename="' . $filename . '"',
    ];
}

/**
 * Output the http header
 *
 * @param string $filename
 * @param string $filetype
 * @return boolean
 */
function output_header(string $filename, string $filetype): bool {
    foreach (report_advancedgrading_download_headers($filename, $filetype) as $header) {
        header($header);
    }
    return true;
}

/**
 * Return the data for the graded by column following the config.
 *
 * @param array $gradedata
 * @return string The corresponding data from the settings.
 */
function gradedbydata($gradedata): string {
    $graderprofileconfig = trim(get_config('report_advancedgrading', 'profilefieldsgradeby'));
    $gradedbyfields = empty($graderprofileconfig) ? [] : explode(',', $graderprofileconfig);
    $fielddata = [];
    foreach ($gradedbyfields as $field) {
        $fielddata[] = $gradedata->$field;
    }
    return implode(' - ', $fielddata);
}
