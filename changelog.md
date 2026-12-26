### Version 1.9.0 Dec 2026
Release numbers now follow semantic versioning (MAJOR.MINOR.PATCH).
1.9.0 is the release after 1.08.

New setting "Use site identity fields" (issue #50, default off). When
enabled, the student identity columns follow the site showuseridentity
setting, including custom profile fields, and are only shown to users
with moodle/site:viewuseridentity in the assignment context, matching
mod_assign. Email and ID number in the plugin profile fields setting are
then ignored. Blind marking also hides the site identity fields.
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/50

Moodle 4.5 is supported again. The minimum version is lowered from 5.0
to 4.5 and MOODLE_405_STABLE (PHP 8.1) is added to the CI matrix.

Removed classes/external.php. It was an unused copy of the
report_competency web service class that could not run, and no web
service was ever registered for it.

Downloaded files now get well formed HTTP headers. The filename in
Content-Disposition is quoted correctly and passed through
clean_filename(), and CSV downloads use the text/csv content type.
The course and activity names in the filename and sheet title are
passed through format_string(), so multi-language markup no longer
appears in them, and the filename is limited to 200 bytes so long
multibyte names can still be saved.

Grading data in the report table is now displayed consistently
with core grading forms. Criterion feedback, level definitions,
scores, grade and grader are output as plain text, and overall
feedback is passed through format_text() with its stored format.

The report now respects the assignment group mode (issue #31). In
separate groups mode a user without moodle/site:accessallgroups only
sees students in their active group, in the page and in downloads.
A group selector is shown above the report, and the Groups column is
limited to groups in the assignment grouping.

Thanks to Tim Ellis (TimEllis) for reporting.
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/31

Marking Guide reports now show the criterion name (shortname) in the
column headers (issue #52). Previously the optional "Description for
students" field was used, so headers were often empty.

Thanks to FionaGG for reporting.
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/52

### Version 1.08 Oct 2026
Declared support for Moodle 5.3 and added MOODLE_503_STABLE to the CI
matrix. The CI Grunt step now runs on the main branch job (it previously
checked for 'master', so never ran).

### Version 1.07 Oct 2026
The BTEC query now selects the student email, which it previously
omitted, so an email profile field column is populated like the other
grading methods instead of being blank.

Test @covers doc-comments replaced with PHPUnit CoversClass/CoversFunction
attributes, removing PHPUnit 11 deprecation warnings.

### Version 1.06 Sep 2026
Removed dead DataTables CSS from styles.css. These unscoped rules (e.g. `table.dataTable thead th { background-image: none; }`) were leftover from an old version that used the DataTables JavaScript library, which the plugin no longer uses. Because they were global, they leaked onto other plugins that do use DataTables (such as mod_coursework), breaking their sort icons.

Thanks to Ray (RayCoSector) for reporting and testing.
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/60

Blind marking is now actually applied to the BTEC report. btec::get_data()
never called set_blindmarking(), so student identities (first name, last
name, username, idnumber) were exposed on screen and in the Excel/CSV export
even when the assignment used blind marking. The assign object is now passed
in and the identities obscured, matching the rubric, guide, rubref and
rubric_ranges methods. Added a PHPUnit test covering the blind/reveal paths
(skipped when the third-party gradingform_btec plugin is not installed).

NOTE: the Version 1.02 entry stated this was fixed, but no such code
ever reached btec.php - that credit (Juan Segarra / issue #19) was for the
active grading instances change, not blind marking. BTEC blind marking had
been broken since the method was first added.

### Version 1.05 Apr 2026
Confirmed compatibility with Moodle 5.2.

### Version 1.04 Oct 2025
Confirmed compatibility with Moodle 5.1.

Exported files (Excel or CSV) now have a name that combines the course name and the assignment name. So an assignment called Quadratic1 on a course Maths101 would be exported as Maths101-Quadratic1.xlsx

Thanks to  Dragos Suciu for suggesting this feature
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/45

### Version 1.03 July 2025
Add a separate advancedgrading/view capability, so people can be granted the ability to view without being able to edit.
Useful for external examiners/moderators. With thanks to Jordi Pujol-Ahulló for the idea, the code, testing and all round positive attitude.


### Version 1.02 April 2025
Confirmed compatibility with Moodle 5.0

Blind marking was not being applied when processing for a BTEC grading
This was noticed during a scan using OpenAI 04-mini.
(Correction: see Version 1.06 - this BTEC blind marking fix did not actually
reach the code at the time and was only resolved in 1.06.)

Thanks to Juan Segarra Montesinos for code to fix
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/19
To ensure only active grading instances should be shown

Thanks to Dan Marsden of Catalyst NZ for reporting
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/24
Where an image in feedback caused downloads to fail. Also thanks to
Dragos Suciu for reminding me. It is now addressed through a preg_replace
in the download function.

### Version 1.01 Oct 2024
Confirmed compatibility with Moodle 4.5 and PHP 8.3
Thanks to Kevin Hipwell  and Enovation for contribution to rubref (rubric refined also known as rubric flex)
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/30

### Version 1.0 May 2024

Added behat test compatibility to work with Moodle 4.4. Thanks to Monash university Australia and thanks to Dmitrii Metelkin of
Catalyst AU for code to support https://github.com/catalyst/moodle-gradingform_rubric_ranges.
Added support for rubric_flex/refined. Thanks to Michael Aherne for code to conditionally run unit tests.

### Version 0.91 Nov 2023
Added BTEC grading to the type of advanced grading supported.

Changed source of grader (person doing marking) from grading_instances table to
assignment grade. This fixes the issue that the grader was recorded as the last
person who scrolled through the grading interface got marked as the grader. Made the
change for Rubric, Marking Guid and BTEC,

### Version 0.9 Jul 2023
Remove all reference to datatables javascript modules as per
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/9
Datatables was being used for sorting and formatting but it broke javascript site wide.
Many thanks to Iñigo Zendegi Urzelai

localisation of header fields as per
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/6.
Solution from https://github.com/moodleulpgc
Many thanks to Enrique Castro

Put report page in module context not course context so the navigation
makes sense. See issue
https://github.com/marcusgreen/moodle-report_advancedgrading/issues/10.
Again, many thanks to Enrique Castro

Change layout to report to make better use of the screen

Added BTEC marking as an advanced grading type that it can report on.
https://docs.moodle.org/402/en/BTEC_marking


### Version 0.2 Oct 2022
Removed spurious % in time graded output.
Thanks to Vlad Kidanov for reporting the alphabet generation would stop at 26 and contributing
code to make it dependent on column count.

### Version 0.1 Feb 2022
First release
