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
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

require_login();
$context = context_system::instance();
require_capability('local/courseversion:manage', $context);

page::setup(new moodle_url('/local/courseversion/index.php'), get_string('pluginname', 'local_courseversion'));

if (!\local_courseversion\unlock_verifier::can_use()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('pluginname', 'local_courseversion'));
    $unlockurl = (new moodle_url('/local/courseversion/unlock.php'))->out(false);
    echo $OUTPUT->notification(get_string('unlock_required', 'local_courseversion', $unlockurl), 'warning');
    echo $OUTPUT->footer();
    die();
}

$namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', true)->selects;

$courses = $DB->get_records_sql("
    SELECT c.id, c.course_code, c.course_name,
           v.version_number AS active_version, v.status AS version_status, v.locked AS version_locked
      FROM {local_courseversion_courses} c
 LEFT JOIN {local_courseversion_versions} v ON v.courseid = c.id AND v.status = 'active'
  ORDER BY c.timemodified DESC, c.id DESC", [], 0, 20);

$auditlog = $DB->get_records_sql("
    SELECT a.id, a.action, a.timecreated, c.course_code, v.version_number $namefields
      FROM {local_courseversion_audit} a
 LEFT JOIN {user} u ON u.id = a.userid
 LEFT JOIN {local_courseversion_courses} c ON c.id = a.courseid
 LEFT JOIN {local_courseversion_versions} v ON v.id = a.versionid
  ORDER BY a.timecreated DESC, a.id DESC", [], 0, 10);

$stats = [];
foreach (
    [
    'totalcourses' => [$DB->count_records('local_courseversion_courses'), ''],
    'activeversions' => [$DB->count_records('local_courseversion_versions', ['status' => 'active']), 'success'],
    'draftversions' => [$DB->count_records('local_courseversion_versions', ['status' => 'draft']), 'primary'],
    'lockedversions' => [$DB->count_records('local_courseversion_versions', ['locked' => 1]), 'warning'],
    ] as $key => [$value, $tone]
) {
    $stats[] = ['label' => get_string($key, 'local_courseversion'), 'value' => $value, 'tone' => $tone];
}

$courserows = [];
foreach ($courses as $course) {
    $courserows[] = [
        'code' => $course->course_code,
        'name' => $course->course_name,
        'version' => $course->active_version,
        'locked' => !empty($course->version_locked),
        'status' => $course->version_status,
        'statuslabel' => $course->version_status ? get_string('status_' . $course->version_status, 'local_courseversion') : '',
        'actions' => [
            page::action(
                new moodle_url('/local/courseversion/versions.php', ['id' => $course->id]),
                get_string('viewtimeline', 'local_courseversion')
            ) + ['small' => true],
            page::action(
                new moodle_url('/local/courseversion/edit_course.php', ['id' => $course->id]),
                get_string('editcourse', 'local_courseversion')
            ) + ['small' => true],
        ],
    ];
}

$auditrows = [];
foreach ($auditlog as $log) {
    $auditrows[] = [
        'badge' => page::action_badge($log->action),
        'course' => $log->course_code,
        'version' => $log->version_number,
        'user' => page::user_name($log),
        'time' => userdate($log->timecreated, get_string('strftimedatetime', 'langconfig')),
    ];
}

$addurl = new moodle_url('/local/courseversion/edit_course.php');
$data = [
    'header' => page::header(get_string('pluginname', 'local_courseversion'), get_string('dashboard_desc', 'local_courseversion'), [
        'icon' => 'i/report',
        'tab' => 'dashboard',
        'actions' => [page::action($addurl, get_string('addcourse', 'local_courseversion'), true, 't/add')],
    ]) + ['guidance' => page::guidance(get_string('asqa_version_control', 'local_courseversion'))],
    'stats' => $stats,
    'addurl' => $addurl->out(false),
    'coursesurl' => (new moodle_url('/local/courseversion/courses.php'))->out(false),
    'auditurl' => (new moodle_url('/local/courseversion/audit.php'))->out(false),
    'hascourses' => !empty($courserows),
    'courses' => $courserows,
    'hasaudit' => !empty($auditrows),
    'audit' => $auditrows,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/dashboard', $data);
echo $OUTPUT->footer();
