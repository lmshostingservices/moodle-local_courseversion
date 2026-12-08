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
 * Course Version Control - All Courses
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
require_capability('local/courseversion:manage', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/courseversion/courses.php'));
$PAGE->set_title(get_string('managecourses', 'local_courseversion'));
$PAGE->set_heading(get_string('pluginname', 'local_courseversion'));
$PAGE->set_pagelayout('admin');
$PAGE->requires->css('/local/courseversion/styles.css');

$asqaenabled = local_courseversion_asqa_enabled();

// Get all courses with version stats.
$courses = $DB->get_records_sql("
    SELECT c.*,
           (SELECT COUNT(*) FROM {local_courseversion_versions} v WHERE v.courseid = c.id) as version_count,
           (SELECT version_number FROM {local_courseversion_versions} v
             WHERE v.courseid = c.id AND v.status = 'active' LIMIT 1) as active_version,
           (SELECT COUNT(*) FROM {local_courseversion_versions} v WHERE v.courseid = c.id AND v.status = 'draft') as draft_count,
           (SELECT COUNT(*) FROM {local_courseversion_versions} v WHERE v.courseid = c.id AND v.locked = 1) as locked_count
    FROM {local_courseversion_courses} c
    ORDER BY c.course_code
");

echo $OUTPUT->header();
echo '<div class="cv-container">' . "\n";
echo '    <div class="cv-header">' . "\n";
echo '        <div class="cv-header-left">' . "\n";
echo '            <div class="cv-header-icon">' . "\n";
echo '                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
    ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
echo '                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4' .
    ' 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>' . "\n";
echo '                </svg>' . "\n";
echo '            </div>' . "\n";
echo '            <div>' . "\n";
echo '                <h1>';

echo get_string('managecourses', 'local_courseversion');
echo '</h1>' . "\n";
echo '                <p>All courses with version control</p>' . "\n";
echo '            </div>' . "\n";
echo '        </div>' . "\n";
echo '        <div class="cv-actions-bar">' . "\n";
echo '            <a href="';

echo new moodle_url('/local/courseversion/edit_course.php');
echo '" class="cv-btn cv-btn-primary">' . "\n";
echo '                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
    ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line' .
    ' x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>' . "\n";

echo get_string('addcourse', 'local_courseversion');
echo '            </a>' . "\n";
echo '        </div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="cv-tabs">' . "\n";

echo html_writer::link(
    new moodle_url('/local/courseversion/index.php'),
    get_string('dashboard', 'local_courseversion'),
    ['class' => 'cv-tab']
);

echo html_writer::link(
    new moodle_url('/local/courseversion/courses.php'),
    get_string('managecourses', 'local_courseversion'),
    ['class' => 'cv-tab active']
);

echo html_writer::link(
    new moodle_url('/local/courseversion/audit.php'),
    get_string('auditlog', 'local_courseversion'),
    ['class' => 'cv-tab']
);
echo '    </div>' . "\n";
echo '    <div class="cv-card">' . "\n";

if (empty($courses)) {
    echo '        <div class="cv-empty-state">' . "\n";
    echo '            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4' .
        ' 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>' . "\n";
    echo '            </svg>' . "\n";
    echo '            <h3>No courses yet</h3>' . "\n";
    echo '            <p>Create your first course to start version control</p>' . "\n";

    echo html_writer::link(
        new moodle_url('/local/courseversion/edit_course.php'),
        get_string('addcourse', 'local_courseversion'),
        ['class' => 'cv-btn cv-btn-primary']
    );
    echo '        </div>' . "\n";
} else {
    echo '        <div class="cv-table-container">' . "\n";
    echo '            <table class="cv-table">' . "\n";
    echo '                <thead>' . "\n";
    echo '                    <tr>' . "\n";
    echo '                        <th>Course Code</th>' . "\n";
    echo '                        <th>Course Name</th>' . "\n";
    echo '                        <th>Category</th>' . "\n";
    echo '                        <th>Active Version</th>' . "\n";
    echo '                        <th>Versions</th>' . "\n";
    echo '                        <th>Drafts</th>' . "\n";
    echo '                        <th>Locked</th>' . "\n";
    echo '                        <th>Actions</th>' . "\n";
    echo '                    </tr>' . "\n";
    echo '                </thead>' . "\n";
    echo '                <tbody>' . "\n";

    foreach ($courses as $course) {
        echo '                    <tr>' . "\n";
        echo '                        <td><strong>';

        echo s($course->course_code);
        echo '</strong></td>' . "\n";
        echo '                        <td>';

        echo s($course->course_name);
        echo '</td>' . "\n";
        echo '                        <td>';

        echo s($course->category ?: '—');
        echo '</td>' . "\n";
        echo '                        <td>' . "\n";

        if ($course->active_version) {
            echo '                                <span style="font-family: var(--cv-font-mono); background:' .
                ' var(--cv-success-light); color: #065f46; padding: 2px 8px; border-radius: 4px;">v';

            echo s($course->active_version);
            echo '</span>' . "\n";
        } else {
            echo '                                <span style="color: var(--cv-gray-400);">None</span>' . "\n";
        }
        echo '                        </td>' . "\n";
        echo '                        <td style="font-family: var(--cv-font-mono);">';

        echo $course->version_count;
        echo '</td>' . "\n";
        echo '                        <td style="font-family: var(--cv-font-mono);">';

        echo $course->draft_count;
        echo '</td>' . "\n";
        echo '                        <td style="font-family: var(--cv-font-mono);">';

        echo $course->locked_count;
        echo '</td>' . "\n";
        echo '                        <td>' . "\n";
        echo '                            <div class="cv-actions-bar">' . "\n";
        echo '                                <a href="';

        echo new moodle_url('/local/courseversion/versions.php', ['id' => $course->id]);
        echo '" class="cv-btn cv-btn-primary cv-btn-sm">Versions</a>' . "\n";
        echo '                                <a href="';

        echo new moodle_url('/local/courseversion/edit_course.php', ['id' => $course->id]);
        echo '" class="cv-btn cv-btn-secondary cv-btn-sm">Edit</a>' . "\n";
        echo '                            </div>' . "\n";
        echo '                        </td>' . "\n";
        echo '                    </tr>' . "\n";
    }
    echo '                </tbody>' . "\n";
    echo '            </table>' . "\n";
    echo '        </div>' . "\n";
}
echo '    </div>' . "\n";
echo '</div>' . "\n";

echo $OUTPUT->footer();
