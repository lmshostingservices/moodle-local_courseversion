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
 * Course Version Control - Main Dashboard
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

// Check unlock status.
if (class_exists('\local_courseversion\unlock_verifier')) {
    if (!\local_courseversion\unlock_verifier::check_and_notify()) {
        $PAGE->set_context($context);
        $PAGE->set_url(new moodle_url('/local/courseversion/index.php'));
        $PAGE->set_title(get_string('pluginname', 'local_courseversion'));
        $PAGE->set_heading(get_string('pluginname', 'local_courseversion'));
        $PAGE->set_pagelayout('admin');
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('pluginname', 'local_courseversion'));
        echo $OUTPUT->notification(get_string('unlock_required', 'local_courseversion'), 'warning');
        echo $OUTPUT->footer();
        die();
    }
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/courseversion/index.php'));
$PAGE->set_title(get_string('pluginname', 'local_courseversion'));
$PAGE->set_heading(get_string('pluginname', 'local_courseversion'));
$PAGE->set_pagelayout('admin');
$PAGE->requires->css('/local/courseversion/styles.css');

$asqaenabled = local_courseversion_asqa_enabled();

// Get stats.
$totalcourses = $DB->count_records('local_courseversion_courses');
$activeversions = $DB->count_records('local_courseversion_versions', ['status' => 'active']);
$draftversions = $DB->count_records('local_courseversion_versions', ['status' => 'draft']);
$lockedversions = $DB->count_records('local_courseversion_versions', ['locked' => 1]);

// Get recent courses with their active version.
$courses = $DB->get_records_sql("
    SELECT c.*,
           v.version_number as active_version,
           v.status as version_status,
           v.locked as version_locked
    FROM {local_courseversion_courses} c
    LEFT JOIN {local_courseversion_versions} v ON v.courseid = c.id AND v.status = 'active'
    ORDER BY c.timemodified DESC
    LIMIT 20
");

// Get recent audit log.
$auditlog = $DB->get_records_sql("
    SELECT a.*, u.firstname, u.lastname, c.course_code, v.version_number
    FROM {local_courseversion_audit} a
    LEFT JOIN {user} u ON u.id = a.userid
    LEFT JOIN {local_courseversion_courses} c ON c.id = a.courseid
    LEFT JOIN {local_courseversion_versions} v ON v.id = a.versionid
    ORDER BY a.timecreated DESC
    LIMIT 10
");

echo $OUTPUT->header();
echo '<div class="cv-container">' . "\n";
echo '    <div class="cv-header">' . "\n";
echo '        <div class="cv-header-left">' . "\n";
echo '            <div class="cv-header-icon">' . "\n";
echo '                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
    ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
echo '                    <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/>' . "\n";
echo '                    <polyline points="14 2 14 8 20 8"/>' . "\n";
echo '                    <path d="M12 18v-6"/>' . "\n";
echo '                    <path d="M9 15l3-3 3 3"/>' . "\n";
echo '                </svg>' . "\n";
echo '            </div>' . "\n";
echo '            <div>' . "\n";
echo '                <h1>';

echo get_string('pluginname', 'local_courseversion');
echo '</h1>' . "\n";
echo '                <p>Manage course versions, protect student results, maintain compliance</p>' . "\n";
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
    ['class' => 'cv-tab active']
);

echo html_writer::link(
    new moodle_url('/local/courseversion/courses.php'),
    get_string('managecourses', 'local_courseversion'),
    ['class' => 'cv-tab']
);

echo html_writer::link(
    new moodle_url('/local/courseversion/audit.php'),
    get_string('auditlog', 'local_courseversion'),
    ['class' => 'cv-tab']
);
echo '    </div>' . "\n";

if ($asqaenabled) {
    echo '    <div class="cv-asqa-guidance">' . "\n";
    echo '        <div class="cv-asqa-guidance-header">' . "\n";
    echo '            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle' .
        ' cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>' . "\n";

    echo get_string('asqa_header', 'local_courseversion');
    echo '        </div>' . "\n";
    echo '        <p>';

    echo get_string('asqa_version_control', 'local_courseversion');
    echo '</p>' . "\n";
    echo '    </div>' . "\n";
}
echo '    <div class="cv-stats-grid">' . "\n";
echo '        <div class="cv-stat-card">' . "\n";
echo '            <div class="cv-stat-label">';

echo get_string('totalcourses', 'local_courseversion');
echo '</div>' . "\n";
echo '            <div class="cv-stat-value">';

echo $totalcourses;
echo '</div>' . "\n";
echo '        </div>' . "\n";
echo '        <div class="cv-stat-card">' . "\n";
echo '            <div class="cv-stat-label">';

echo get_string('activeversions', 'local_courseversion');
echo '</div>' . "\n";
echo '            <div class="cv-stat-value success">';

echo $activeversions;
echo '</div>' . "\n";
echo '        </div>' . "\n";
echo '        <div class="cv-stat-card">' . "\n";
echo '            <div class="cv-stat-label">';

echo get_string('draftversions', 'local_courseversion');
echo '</div>' . "\n";
echo '            <div class="cv-stat-value primary">';

echo $draftversions;
echo '</div>' . "\n";
echo '        </div>' . "\n";
echo '        <div class="cv-stat-card">' . "\n";
echo '            <div class="cv-stat-label">';

echo get_string('lockedversions', 'local_courseversion');
echo '</div>' . "\n";
echo '            <div class="cv-stat-value warning">';

echo $lockedversions;
echo '</div>' . "\n";
echo '        </div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="cv-card">' . "\n";
echo '        <div class="cv-card-header">' . "\n";
echo '            <div>' . "\n";
echo '                <h2 class="cv-card-title">';

echo get_string('managecourses', 'local_courseversion');
echo '</h2>' . "\n";
echo '                <p class="cv-card-subtitle">All courses with version control</p>' . "\n";
echo '            </div>' . "\n";
echo '            <a href="';

echo new moodle_url('/local/courseversion/courses.php');
echo '" class="cv-btn cv-btn-secondary cv-btn-sm">View All</a>' . "\n";
echo '        </div>' . "\n";

if (empty($courses)) {
    echo '        <div class="cv-empty-state">' . "\n";
    echo '            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/>' . "\n";
    echo '                <polyline points="14 2 14 8 20 8"/>' . "\n";
    echo '            </svg>' . "\n";
    echo '            <h3>No courses yet</h3>' . "\n";
    echo '            <p>Get started by adding your first course</p>' . "\n";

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
    echo '                        <th>Active Version</th>' . "\n";
    echo '                        <th>Status</th>' . "\n";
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
        echo '                        <td>' . "\n";

        if ($course->active_version) {
            echo '                                <span style="font-family: var(--cv-font-mono);">v';

            echo s($course->active_version);
            echo '</span>' . "\n";
        } else {
            echo '                                <span style="color: var(--cv-gray-400);">—</span>' . "\n";
        }
        echo '                        </td>' . "\n";
        echo '                        <td>' . "\n";

        if ($course->version_locked) {
            echo '                                <span class="cv-badge cv-badge-locked">Locked</span>' . "\n";
        } else if ($course->version_status) {
            echo html_writer::span(s(ucfirst($course->version_status)), 'cv-badge cv-badge-' . s($course->version_status));
        } else {
            echo '                                <span class="cv-badge cv-badge-draft">No Version</span>' . "\n";
        }
        echo '                        </td>' . "\n";
        echo '                        <td>' . "\n";
        echo '                            <div class="cv-actions-bar">' . "\n";

        echo html_writer::link(new moodle_url(
            '/local/courseversion/versions.php',
            ['id' => $course->id]
        ), get_string('viewtimeline', 'local_courseversion'), ['class' =>
            'cv-btn cv-btn-secondary cv-btn-sm']);

        echo html_writer::link(new moodle_url(
            '/local/courseversion/edit_course.php',
            ['id' => $course->id]
        ), get_string('editcourse', 'local_courseversion'), ['class' =>
            'cv-btn cv-btn-secondary cv-btn-sm']);
        echo '                            </div>' . "\n";
        echo '                        </td>' . "\n";
        echo '                    </tr>' . "\n";
    }
    echo '                </tbody>' . "\n";
    echo '            </table>' . "\n";
    echo '        </div>' . "\n";
}
echo '    </div>' . "\n";
echo '    <div class="cv-card">' . "\n";
echo '        <div class="cv-card-header">' . "\n";
echo '            <div>' . "\n";
echo '                <h2 class="cv-card-title">';

echo get_string('recentactivity', 'local_courseversion');
echo '</h2>' . "\n";
echo '                <p class="cv-card-subtitle">Audit trail of recent actions</p>' . "\n";
echo '            </div>' . "\n";
echo '            <a href="';

echo new moodle_url('/local/courseversion/audit.php');
echo '" class="cv-btn cv-btn-secondary cv-btn-sm">View All</a>' . "\n";
echo '        </div>' . "\n";

if (empty($auditlog)) {
    echo '        <div class="cv-empty-state">' . "\n";
    echo '            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                <path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>' . "\n";
    echo '            </svg>' . "\n";
    echo '            <h3>No activity yet</h3>' . "\n";
    echo '            <p>Actions will appear here as you manage courses and versions</p>' . "\n";
    echo '        </div>' . "\n";
} else {
    echo '        <div class="cv-table-container">' . "\n";
    echo '            <table class="cv-table">' . "\n";
    echo '                <thead>' . "\n";
    echo '                    <tr>' . "\n";
    echo '                        <th>Action</th>' . "\n";
    echo '                        <th>Course</th>' . "\n";
    echo '                        <th>Version</th>' . "\n";
    echo '                        <th>User</th>' . "\n";
    echo '                        <th>Time</th>' . "\n";
    echo '                    </tr>' . "\n";
    echo '                </thead>' . "\n";
    echo '                <tbody>' . "\n";

    foreach ($auditlog as $log) {
        echo '                    <tr>' . "\n";
        echo '                        <td>' . "\n";
        echo '                            <span class="cv-badge cv-badge-';

        echo ($log->action === 'release' || $log->action === 'create') ? 'active'
            : (($log->action === 'override') ? 'locked' : 'draft');
        echo '">' . "\n";

        echo get_string('action_' . $log->action, 'local_courseversion');
        echo '                            </span>' . "\n";
        echo '                        </td>' . "\n";
        echo '                        <td>';

        echo s($log->course_code ?: '—');
        echo '</td>' . "\n";
        echo '                        <td style="font-family: var(--cv-font-mono);">';

        echo $log->version_number ? 'v' . s($log->version_number) : '—';
        echo '</td>' . "\n";
        echo '                        <td>';

        echo s($log->firstname . ' ' . $log->lastname);
        echo '</td>' . "\n";
        echo '                        <td>';

        echo userdate($log->timecreated, get_string('strftimedatetime', 'langconfig'));
        echo '</td>' . "\n";
        echo '                    </tr>' . "\n";
    }
    echo '                </tbody>' . "\n";
    echo '            </table>' . "\n";
    echo '        </div>' . "\n";
}
echo '    </div>' . "\n";
echo '</div>' . "\n";

echo $OUTPUT->footer();
