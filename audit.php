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
 * Course Version Control - Audit Log
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/lib.php');

$courseid = optional_param('courseid', 0, PARAM_INT);
$export = optional_param('export', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

require_login();
$context = context_system::instance();
require_capability('local/courseversion:viewaudit', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid]));
$PAGE->set_title(get_string('auditlog', 'local_courseversion'));
$PAGE->set_heading(get_string('pluginname', 'local_courseversion'));
$PAGE->set_pagelayout('admin');
$PAGE->requires->css('/local/courseversion/styles.css');

$asqaenabled = local_courseversion_asqa_enabled();

// Build query.
$where = [];
$params = [];
if ($courseid) {
    $where[] = 'a.courseid = :courseid';
    $params['courseid'] = $courseid;
}

$whereclause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = $DB->count_records_sql("SELECT COUNT(*) FROM {local_courseversion_audit} a $whereclause", $params);

$auditlog = $DB->get_records_sql("
    SELECT a.*, u.firstname, u.lastname, u.email,
           c.course_code, c.course_name, v.version_number
    FROM {local_courseversion_audit} a
    LEFT JOIN {user} u ON u.id = a.userid
    LEFT JOIN {local_courseversion_courses} c ON c.id = a.courseid
    LEFT JOIN {local_courseversion_versions} v ON v.id = a.versionid
    $whereclause
    ORDER BY a.timecreated DESC
", $params, $page * $perpage, $perpage);

// CSV Export.
if ($export === 'csv' && has_capability('local/courseversion:exportaudit', $context)) {
    $allrecords = $DB->get_records_sql("
        SELECT a.*, u.firstname, u.lastname, u.email,
               c.course_code, c.course_name, v.version_number
        FROM {local_courseversion_audit} a
        LEFT JOIN {user} u ON u.id = a.userid
        LEFT JOIN {local_courseversion_courses} c ON c.id = a.courseid
        LEFT JOIN {local_courseversion_versions} v ON v.id = a.versionid
        $whereclause
        ORDER BY a.timecreated DESC
    ", $params);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="audit_log_' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date/Time', 'Action', 'Course Code', 'Course Name', 'Version', 'User', 'Email', 'Reason', 'IP Address']);

    foreach ($allrecords as $row) {
        fputcsv($out, [
            userdate($row->timecreated, '%Y-%m-%d %H:%M:%S'),
            $row->action,
            $row->course_code,
            $row->course_name,
            $row->version_number,
            $row->firstname . ' ' . $row->lastname,
            $row->email,
            $row->reason,
            $row->ipaddress,
        ]);
    }
    fclose($out);
    exit;
}

// Get courses for filter.
$courses = $DB->get_records('local_courseversion_courses', null, 'course_code', 'id, course_code, course_name');

echo $OUTPUT->header();
echo '<div class="cv-container">' . "\n";
echo '    <div class="cv-header">' . "\n";
echo '        <div class="cv-header-left">' . "\n";
echo '            <div class="cv-header-icon">' . "\n";
echo '                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
    ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
echo '                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline' .
    ' points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8"' .
    ' y2="17"/><polyline points="10 9 9 9 8 9"/>' . "\n";
echo '                </svg>' . "\n";
echo '            </div>' . "\n";
echo '            <div>' . "\n";
echo '                <h1>';

echo get_string('auditlog', 'local_courseversion');
echo '</h1>' . "\n";
echo '                <p>Complete audit trail of all version control actions</p>' . "\n";
echo '            </div>' . "\n";
echo '        </div>' . "\n";

if (has_capability('local/courseversion:exportaudit', $context)) {
    echo '        <div class="cv-actions-bar">' . "\n";
    echo '            <a href="';

    echo new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid, 'export' => 'csv']);
    echo '" class="cv-btn cv-btn-secondary">' . "\n";
    echo '                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path' .
        ' d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line' .
        ' x1="12" y1="15" x2="12" y2="3"/></svg>' . "\n";

    echo get_string('exportcsv', 'local_courseversion');
    echo '            </a>' . "\n";
    echo '        </div>' . "\n";
}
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
    ['class' => 'cv-tab']
);

echo html_writer::link(
    new moodle_url('/local/courseversion/audit.php'),
    get_string('auditlog', 'local_courseversion'),
    ['class' => 'cv-tab active']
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

    echo get_string('asqa_audit_trail', 'local_courseversion') . ' ' . get_string('asqa_archive_retention', 'local_courseversion');
    echo '</p>' . "\n";
    echo '    </div>' . "\n";
}
echo '    <!-- Filter -->' . "\n";
echo '    <div class="cv-card" style="margin-bottom: 16px;">' . "\n";
echo '        <form method="get" action="" style="display: flex; gap: 16px; align-items: center; flex-wrap: wrap;">' . "\n";
echo '            <div>' . "\n";
echo '                <label style="font-size: 14px; font-weight: 500; color: var(--cv-gray-600); margin-right:' .
    ' 8px;">Filter by course:</label>' . "\n";
echo '                <select name="courseid" class="cv-form-select" style="width: auto;" onchange="this.form.submit()">' . "\n";
echo '                    <option value="0">All Courses</option>' . "\n";

foreach ($courses as $c) {
    echo '                    <option value="';

    echo $c->id . '"' . ($courseid == $c->id ? ' selected' : '');
    echo '>' . "\n";

    echo s($c->course_code . ' - ' . $c->course_name);
    echo '                    </option>' . "\n";
}
echo '                </select>' . "\n";
echo '            </div>' . "\n";

if ($courseid) {
    echo '            <a href="';

    echo new moodle_url('/local/courseversion/audit.php');
    echo '" class="cv-btn cv-btn-secondary cv-btn-sm">Clear Filter</a>' . "\n";
}
echo '        </form>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="cv-card">' . "\n";
echo '        <div class="cv-card-header">' . "\n";
echo '            <h2 class="cv-card-title">';

echo $total;
echo ' Audit Records</h2>' . "\n";
echo '        </div>' . "\n";

if (empty($auditlog)) {
    echo '        <div class="cv-empty-state">' . "\n";
    echo '            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' .
        ' stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . "\n";
    echo '                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline' .
        ' points="14 2 14 8 20 8"/>' . "\n";
    echo '            </svg>' . "\n";
    echo '            <h3>No audit records yet</h3>' . "\n";
    echo '            <p>Actions will be logged as courses and versions are managed</p>' . "\n";
    echo '        </div>' . "\n";
} else {
    echo '        <div class="cv-table-container">' . "\n";
    echo '            <table class="cv-table">' . "\n";
    echo '                <thead>' . "\n";
    echo '                    <tr>' . "\n";
    echo '                        <th>Date/Time</th>' . "\n";
    echo '                        <th>Action</th>' . "\n";
    echo '                        <th>Course</th>' . "\n";
    echo '                        <th>Version</th>' . "\n";
    echo '                        <th>User</th>' . "\n";
    echo '                        <th>Reason</th>' . "\n";
    echo '                    </tr>' . "\n";
    echo '                </thead>' . "\n";
    echo '                <tbody>' . "\n";

    foreach ($auditlog as $log) {
        echo '                    <tr>' . "\n";
        echo '                        <td style="white-space: nowrap;">';

        echo userdate($log->timecreated, get_string('strftimedatetime', 'langconfig'));
        echo '</td>' . "\n";
        echo '                        <td>' . "\n";
        echo '                            <span class="cv-badge cv-badge-';

        echo ($log->action === 'release' || $log->action === 'create') ? 'active'
            : (($log->action === 'override') ? 'locked' : 'draft');
        echo '">' . "\n";

                                    $actionkey = 'action_' . $log->action;
                                    echo get_string_manager()->string_exists($actionkey, 'local_courseversion')
                                        ? get_string($actionkey, 'local_courseversion')
                                        : ucfirst($log->action);
        echo '                            </span>' . "\n";
        echo '                        </td>' . "\n";
        echo '                        <td>' . "\n";

        if ($log->course_code) {
            echo '                            <a href="';

            echo new moodle_url('/local/courseversion/versions.php', ['id' => $log->courseid]);
            echo '" style="color: var(--cv-primary); text-decoration: none;">' . "\n";

            echo s($log->course_code);
            echo '                            </a>' . "\n";
        } else {
            echo '                            <span style="color: var(--cv-gray-400);">—</span>' . "\n";
        }
        echo '                        </td>' . "\n";
        echo '                        <td style="font-family: var(--cv-font-mono);">';

        echo $log->version_number ? 'v' . s($log->version_number) : '—';
        echo '</td>' . "\n";
        echo '                        <td>';

        echo s($log->firstname . ' ' . $log->lastname);
        echo '</td>' . "\n";
        echo '                        <td style="max-width: 300px; overflow: hidden; text-overflow: ellipsis;">';

        echo s($log->reason ?: '—');
        echo '</td>' . "\n";
        echo '                    </tr>' . "\n";
    }
    echo '                </tbody>' . "\n";
    echo '            </table>' . "\n";
    echo '        </div>' . "\n";

    if ($total > $perpage) {
        echo '        <div style="padding: 16px; border-top: 1px solid var(--cv-gray-200); text-align: center;">' . "\n";

            $baseurl = new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid]);
            echo $OUTPUT->paging_bar($total, $page, $perpage, $baseurl);
        echo '        </div>' . "\n";
    }
}
echo '    </div>' . "\n";
echo '</div>' . "\n";

echo $OUTPUT->footer();
