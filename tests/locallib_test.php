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
 * Tests for rubrics report events.
 *
 * @package    report_advancedgrading
 * @copyright  2022 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace report_advancedgrading;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/mod/assign/tests/generator.php');
require_once($CFG->dirroot . '/mod/assign/externallib.php');

require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/report/advancedgrading/locallib.php');

use context_module;
use core_component;
use gradingform_rubric_ranges_controller;

/**
 * Class report
 *
 * Class for tests related to reubrics report events.
 *
 * @package    report_advancedgrading
 * @copyright  2022 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('get_grading_definition')]
#[\PHPUnit\Framework\Attributes\CoversFunction('user_fields')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_advancedgrading_get_columns')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_advancedgrading_get_identity_sql')]
#[\PHPUnit\Framework\Attributes\CoversClass(rubric::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guide::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(btec::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(rubric_ranges::class)]
final class locallib_test extends \advanced_testcase {
    // Use the generator helper.
    use \mod_assign_test_generator;

    /**
     * Unique id of course from db
     *
     * @var $courseid
     */
    public $rubricassignid;

    /**
     * guide assignent id
     *
     * @var int
     */
    public $guideassignid;

    /**
     * guide assignent id
     *
     * @var int
     */
    public $rubricrangesassignid;

    /**
     * assignment id
     *
     * @var int
     */
    public $assign;

    /**
     * @var int the id of the generated course
     */
    private int $courseid;

    /**
     * Extract and install the mbz backup of a course
     * containing assignments using the advanced grading
     * methods with user attempts
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        global $USER, $CFG, $DB;
        $this->setAdminUser();

        set_config('import_general_duplicate_admin_allowed', 1, 'backup');

        $foldername = 'backup-advgrade';
        $fp = get_file_packer('application/vnd.moodle.backup');
        $tempdir = make_backup_temp_directory($foldername);
        $fp->extract_to_pathname($CFG->dirroot . '/report/advancedgrading/tests/fixtures/backup-advgrade.mbz', $tempdir);

        $this->courseid = \restore_dbops::create_new_course(
            'Test fullname',
            'Test shortname',
            1
        );
        $controller = new \restore_controller(
            'backup-advgrade',
            $this->courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $controller->execute_precheck();
        $controller->execute_plan();

        $this->rubricassignid = $DB->get_field('assign', 'id', ['name' => 'Rubric with blind marking']);
        $this->guideassignid = $DB->get_field('assign', 'id', ['name' => 'Marking Guide with blind marking']);

        $generator = $this->getDataGenerator();
        $teacher1 = $generator->create_user(['username' => 't1']);

        $generator->enrol_user($teacher1->id, $this->courseid, 'editingteacher');
    }

    /**
     * Test get_grading_definition function with a rubric grading method
     * Created as a very basic test for the patch contributed to this
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/15
     */
    public function test_get_grading_definition(): void {
        $this->resetAfterTest();
        $definition = get_grading_definition($this->rubricassignid);
        $this->assertEquals($definition->activemethod, 'rubric');
    }

    /**
     * Report for an assignment with no grading form defined explains
     * what is wrong instead of erroring.
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/13
     */
    public function test_init_no_grading_form(): void {
        $this->resetAfterTest();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->courseid]);
        $context = \context_module::instance($assign->cmid);
        get_grading_manager($context, 'mod_assign', 'submissions')->set_active_method('rubric');

        $data['grademethod'] = 'rubric';
        $data['modid'] = $assign->cmid;
        $data['courseid'] = $this->courseid;
        $this->expectException(\moodle_exception::class);
        $method = get_string('pluginname', 'gradingform_rubric');
        $this->expectExceptionMessage(get_string('nogradingform', 'report_advancedgrading', $method));
        init($data);
    }

    /**
     * Report page for a different method than the active one is rejected.
     */
    public function test_init_wrong_grading_method(): void {
        $this->resetAfterTest();
        $cm = get_coursemodule_from_instance('assign', $this->rubricassignid, $this->courseid);
        $data['grademethod'] = 'guide';
        $data['modid'] = $cm->id;
        $data['courseid'] = $this->courseid;
        $this->expectException(\moodle_exception::class);
        $method = get_string('pluginname', 'gradingform_guide');
        $this->expectExceptionMessage(get_string('nogradingform', 'report_advancedgrading', $method));
        init($data);
    }

    /**
     * check that values in settings configure
     * what userfields are displayed
     *
     * @return void
     */
    public function test_userfields(): void {
        $this->resetAfterTest();
        $cm = get_coursemodule_from_instance('assign', $this->rubricassignid, $this->courseid);
        $data['headerstyle'] = 'style="background-color:#D2D2D2;"';
        $data['reportname'] = get_string('rubricreportname', 'report_advancedgrading');
        $data['grademethod'] = 'rubric';
        $data['modid'] = $cm->id;
        $data['courseid'] = $this->courseid;

        set_config('profilefields', 'username,firstname,lastname,email,groups', 'report_advancedgrading');

        $data = init($data);
        $rubric = new rubric();

        $data['dbrecords'] = $rubric->get_data($data['assign'], $data['cm']);
        $data = user_fields($data, $data['dbrecords']);
        $student = reset($data['students']);
        $this->assertArrayHasKey('firstname', $student);
        $this->assertArrayHasKey('lastname', $student);
        $this->assertArrayHasKey('email', $student);

        $data = add_groups($data, $data['courseid']);
        $data = get_grades($data, $data['dbrecords']);
        $rows = $rubric->get_rows($data);
        $this->assertStringContainsString('Group1', $rows);
    }

    /**
     * Initialise the rubric report data for the rubric assignment.
     *
     * @return array
     */
    private function init_rubric_data(): array {
        $cm = get_coursemodule_from_instance('assign', $this->rubricassignid, $this->courseid);
        $data['headerstyle'] = '';
        $data['reportname'] = get_string('rubricreportname', 'report_advancedgrading');
        $data['grademethod'] = 'rubric';
        $data['modid'] = $cm->id;
        $data['courseid'] = $this->courseid;
        return init($data);
    }

    /**
     * With usesiteidentity off, showuseridentity is ignored and the
     * profilefields setting is used unchanged.
     *
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/50
     */
    public function test_site_identity_off(): void {
        $this->resetAfterTest();
        set_config('showuseridentity', 'email,phone2');
        set_config('profilefields', 'username,email,groups', 'report_advancedgrading');

        $data = $this->init_rubric_data();
        $this->assertSame(['username', 'email', 'groups'], $data['profilefields']);

        $records = (new rubric())->get_data($data['assign'], $data['cm']);
        $this->assertObjectNotHasProperty('phone2', reset($records));
    }

    /**
     * With usesiteidentity on, the identity columns follow showuseridentity,
     * are masked by blind marking, and are escaped in the output.
     *
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/50
     */
    public function test_site_identity_on(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('usesiteidentity', 1, 'report_advancedgrading');
        set_config('showuseridentity', 'email,phone2,department');
        // Email and idnumber are ignored from the plugin setting when using site identity.
        set_config('profilefields', 'username,idnumber,email,groups', 'report_advancedgrading');

        $data = $this->init_rubric_data();
        $this->assertSame(['username', 'email', 'phone2', 'department', 'groups'], $data['profilefields']);
        $this->assertSame(get_string('phone2'), $data['columns']['phone2']);

        $rubric = new rubric();
        $records = $rubric->get_data($data['assign'], $data['cm']);
        foreach ($records as $record) {
            $DB->set_field('user', 'phone2', '0123 456', ['id' => $record->userid]);
            $DB->set_field('user', 'department', '<b>Dept</b>', ['id' => $record->userid]);
        }

        // Blind marking masks the identity fields.
        $records = $rubric->get_data($data['assign'], $data['cm']);
        $record = reset($records);
        $participant = get_string('participant', 'report_advancedgrading');
        $this->assertStringStartsWith($participant, $record->phone2);
        $this->assertStringStartsWith($participant, $record->department);

        // Once identities are revealed the real values are shown, escaped.
        $this->setUser($DB->get_record('user', ['username' => 't1']));
        $data['assign']->reveal_identities();
        $data['dbrecords'] = $rubric->get_data($data['assign'], $data['cm']);
        $this->assertEquals('0123 456', reset($data['dbrecords'])->phone2);

        $data = user_fields($data, $data['dbrecords']);
        $data = add_groups($data, $data['courseid']);
        $data = get_grades($data, $data['dbrecords']);
        $rows = $rubric->get_rows($data);
        $this->assertStringContainsString('<td>0123 456</td>', $rows);
        $this->assertStringContainsString('&lt;b&gt;Dept&lt;/b&gt;', $rows);
        $this->assertStringNotContainsString('<b>Dept</b>', $rows);
    }

    /**
     * With usesiteidentity on, users without moodle/site:viewuseridentity
     * see no identity columns, including email from the plugin setting.
     *
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/50
     */
    public function test_site_identity_no_capability(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('usesiteidentity', 1, 'report_advancedgrading');
        set_config('showuseridentity', 'email,phone2');
        set_config('profilefields', 'username,email', 'report_advancedgrading');

        $teacher = $DB->get_record('user', ['username' => 't1']);
        $context = \context_course::instance($this->courseid);
        foreach (get_user_roles($context, $teacher->id) as $role) {
            assign_capability('moodle/site:viewuseridentity', CAP_PROHIBIT, $role->roleid, $context->id, true);
        }
        $this->setUser($teacher);

        $data = $this->init_rubric_data();
        $this->assertSame(['username'], $data['profilefields']);
        $records = (new rubric())->get_data($data['assign'], $data['cm']);
        $this->assertObjectNotHasProperty('phone2', reset($records));
    }

    /**
     * Custom profile fields in showuseridentity are added as columns.
     *
     * https://github.com/marcusgreen/moodle-report_advancedgrading/issues/50
     */
    public function test_site_identity_custom_field(): void {
        global $DB;
        $this->resetAfterTest();
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'studentref', 'name' => 'Student ref & code', 'datatype' => 'text',
        ]);
        set_config('usesiteidentity', 1, 'report_advancedgrading');
        set_config('showuseridentity', 'profile_field_studentref');
        set_config('profilefields', 'username', 'report_advancedgrading');

        $data = $this->init_rubric_data();
        $this->assertSame(['username', 'profile_field_studentref'], $data['profilefields']);
        $this->assertSame('Student ref &amp; code', $data['columns']['profile_field_studentref']);
        // The label is escaped once by format_string(), not again for the header.
        $this->assertStringContainsString('<b>Student ref &amp; code</b>', $data['studentheaders']);
        $this->assertStringNotContainsString('&amp;amp;', $data['studentheaders']);

        $rubric = new rubric();
        $records = $rubric->get_data($data['assign'], $data['cm']);
        $record = reset($records);
        $DB->insert_record('user_info_data', (object) [
            'userid' => $record->userid, 'fieldid' => $field->id, 'data' => 'REF42', 'dataformat' => 0,
        ]);

        $this->setUser($DB->get_record('user', ['username' => 't1']));
        $data['assign']->reveal_identities();
        $records = $rubric->get_data($data['assign'], $data['cm']);
        $values = array_column($records, 'profile_field_studentref');
        $this->assertContains('REF42', $values);
    }

    /**
     * Check output of report for rubric grading method
     *
     * @return void
     */
    public function test_rubric(): void {
        $this->resetAfterTest();
        global $DB;
        $cm = get_coursemodule_from_instance('assign', $this->rubricassignid, $this->courseid);
        $data['headerstyle'] = 'style="background-color:#D2D2D2;"';
        $data['reportname'] = get_string('rubricreportname', 'report_advancedgrading');
        $data['grademethod'] = 'rubric';
        $data['modid'] = $cm->id;
        $data['courseid'] = $this->courseid;
        $data = init($data);

        $this->assertContains('username', $data['profilefields']);
        // Assignment was set up with 3 criteria.
        $this->assertCount(3, $data['criteriarecord']);

        $rubric = new rubric();
        $data['dbrecords'] = $rubric->get_data($data['assign'], $data['cm']);
        $gradeduser = reset($data['dbrecords'])->username;
        $enrolledusers = get_enrolled_users($data['context']);
        $enrollednames = [];
        foreach ($enrolledusers as $enuser) {
            $enrollednames[] = $enuser->username;
        }
        // Confirm blind marking prevents showing real names.
        $this->assertNotContains($gradeduser, $enrollednames);

        $teacher = $DB->get_record('user', ['username' => 't1']);
        $this->setUser($teacher);
        // Reveal identities and confirmm that shows in report.
        $data['assign']->reveal_identities();
        $data['dbrecords'] = $rubric->get_data($data['assign'], $data['cm']);
        $gradeduser = reset($data['dbrecords'])->username;
        $this->assertContains($gradeduser, $enrollednames);
        set_config('groups', true, 'report_advancedgrading');
        $data['dbrecords'] = $rubric->get_data($data['assign'], $data['cm']);
        $data = user_fields($data, $data['dbrecords']);
    }

    /**
     * Check output of report for marking guide grading method
     *
     * @return void
     */
    public function test_guide(): void {
        $this->resetAfterTest();
        global $DB;
        $cm = get_coursemodule_from_instance('assign', $this->guideassignid, $this->courseid);
        $data['headerstyle'] = 'style="background-color:#D2D2D2;"';
        $data['reportname'] = get_string('rubricreportname', 'report_advancedgrading');
        $data['grademethod'] = 'guide';
        $data['modid'] = $cm->id;
        $data['courseid'] = $this->courseid;
        $data = init($data);

        $this->assertContains('username', $data['profilefields']);
        $this->assertCount(2, $data['criteriarecord']);

        // Guide criteria headers use shortname as description is optional (#52).
        $shortnames = $DB->get_fieldset_select(
            'gradingform_guide_criteria',
            'shortname',
            'definitionid = ? ORDER BY sortorder',
            [$data['gradingdefinition']->definitionid]
        );
        $this->assertEquals($shortnames, array_column($data['criteria'], 'description'));

        $guide = new guide();
        $data['dbrecords'] = $guide->get_data($data['assign'], $data['cm']);
        $gradeduser = reset($data['dbrecords'])->username;
        $enrolledusers = get_enrolled_users($data['context']);
        $enrollednames = [];
        foreach ($enrolledusers as $enuser) {
            $enrollednames[] = $enuser->username;
        }
        // Confirm blind marking does not show real names.
        $this->assertNotContains($gradeduser, $enrollednames);

        $teacher = $DB->get_record('user', ['username' => 't1']);
        $this->setUser($teacher);
        // Reveal identities and confirmm that shows in repor.
        $data['assign']->reveal_identities();
        $data['dbrecords'] = $guide->get_data($data['assign'], $data['cm']);
        $gradeduser = reset($data['dbrecords'])->username;
        $this->assertContains($gradeduser, $enrollednames);
    }

    /**
     * Check the BTEC report respects anonymous (blind) marking.
     *
     * The BTEC grading method had no fixture in the shared backup, and its
     * get_data() previously did not call set_blindmarking(), so it leaked
     * student identities. This restores a BTEC-graded assignment, enables
     * blind marking, and confirms names are obscured then revealed.
     *
     * @return void
     */
    public function test_btec(): void {
        $this->resetAfterTest();
        global $DB, $USER, $CFG;

        if (core_component::get_plugin_directory('gradingform', 'btec') === null) {
            $this->markTestSkipped('BTEC grading plugin not installed');
        }

        // Restore the BTEC activity backup into a fresh course.
        $course = $this->getDataGenerator()->create_course();
        $foldername = 'backup-btec';
        $fp = get_file_packer('application/vnd.moodle.backup');
        $tempdir = make_backup_temp_directory($foldername);
        $fp->extract_to_pathname(
            $CFG->dirroot . '/grade/grading/form/btec/tests/fixtures/backup_btec_grading.mbz',
            $tempdir
        );
        $controller = new \restore_controller(
            $foldername,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $controller->execute_precheck();
        $controller->execute_plan();

        $assignrecord = $DB->get_record('assign', ['course' => $course->id], '*', MUST_EXIST);
        // Enable blind marking on the restored assignment before building the assign object.
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $assignrecord->id]);

        $cm = get_coursemodule_from_instance('assign', $assignrecord->id, $course->id);
        $data['headerstyle'] = 'style="background-color:#D2D2D2;"';
        $data['reportname'] = get_string('btecreportname', 'report_advancedgrading');
        $data['grademethod'] = 'btec';
        $data['modid'] = $cm->id;
        $data['courseid'] = $course->id;
        $data = init($data);

        $this->assertTrue($data['assign']->is_blind_marking());

        $btec = new btec();
        $data['dbrecords'] = $btec->get_data($data['assign'], $data['cm']);
        $this->assertNotEmpty($data['dbrecords']);

        // The set_blindmarking() helper obscures the name fields but keeps the real
        // userid, so fetch the real account to compare against.
        $record = reset($data['dbrecords']);
        $realuser = $DB->get_record('user', ['id' => $record->userid], '*', MUST_EXIST);
        $participant = get_string('participant', 'report_advancedgrading');

        // Confirm blind marking obscures the real name with the anonymous id.
        $this->assertStringStartsWith($participant, $record->username);
        $this->assertStringStartsWith($participant, $record->firstname);
        $this->assertStringStartsWith($participant, $record->lastname);
        $this->assertStringNotContainsString($realuser->username, $record->username);

        // Reveal identities and confirm the real name then shows in the report.
        $data['assign']->reveal_identities();
        $data['dbrecords'] = $btec->get_data($data['assign'], $data['cm']);
        $record = reset($data['dbrecords']);
        $this->assertStringNotContainsString($participant, $record->username);
        $this->assertEquals($realuser->username, $record->username);
    }

    /**
     * Check output of report for rubric grading method
     *
     * @return void
     */
    public function test_rubric_ranges(): void {
        global $DB, $USER;
        $this->resetAfterTest();

        if (core_component::get_plugin_directory('gradingform', 'rubric_ranges') === null) {
            $this->markTestSkipped('Rubric ranges plugin not installed');
        }

        // Fetch generators.
        $generator = \testing_util::get_data_generator();
        $rubricgenerator = $generator->get_plugin_generator('gradingform_rubric_ranges');
        // Create items required for testing.
        $course = $this->getDataGenerator()->create_course();
        $module = $generator->create_module('assign', ['course' => $course, 'name' => 'Rubric Range']);
        $context = context_module::instance($module->cmid);
        $user = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $this->setUser($user);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $controllerrange = $rubricgenerator->get_test_rubric_ranges($context, 'assign', 'submissions');
        $itemid = $DB->get_field('assign', 'id', ['name' => 'Rubric Range']);
        $instance = $controllerrange->create_instance($student->id, $itemid);
        // Set assign grade data.
        $assigngrade = new \stdClass();
        $assigngrade->assignment = $module->id;
        $assigngrade->userid = $student->id;
        $assigngrade->timecreated = time();
        $assigngrade->timemodified = $assigngrade->timecreated;
        $assigngrade->grader = $USER->id;
        $assigngrade->grade = 50;
        $assigngrade->attemptnumber = 0;
        // Get an assign grade ID for submitted data.
        $gid = $DB->insert_record('assign_grades', $assigngrade);
        $result = $rubricgenerator->get_submitted_form_data($controllerrange, $gid, [
                'Spelling is important' => [
                        'score' => 5,
                        'remark' => 'Looks good to me',
                ],
                'Pictures' => [
                        'score' => 2,
                        'remark' => 'These picture are ok',
                ],
        ]);
        $instance->update($result);
        $this->assertInstanceOf(gradingform_rubric_ranges_controller::class, $controllerrange);

        $data['headerstyle'] = 'style="background-color:#D2D2D2;"';
        $data['reportname'] = get_string('rubricrangesreportname', 'report_advancedgrading');
        $data['grademethod'] = 'rubric_ranges';
        $data['modid'] = $cm->id;
        $data['courseid'] = $course->id;
        $data = init($data);

        $this->assertContains('username', $data['profilefields']);
        // Assignment was set up with 2 criteria.
        $this->assertCount(2, $data['criteriarecord']);
        $rubricranges = new rubric_ranges();
        $data['dbrecords'] = $rubricranges->get_data($data['assign'], $data['cm']);
        foreach ($data['dbrecords'] as $assigndata) {
            // Test if remark exist in extracted data.
            $this->assertNotEmpty($assigndata->remark);
            if (!empty($result['criteria'][$assigndata->criterionid])) {
                $remark = $result['criteria'][$assigndata->criterionid]['remark'];
                // Test if remark contains the correct comment in extracted data.
                $this->assertEquals($remark, $assigndata->remark);
            }
        }
    }
}
