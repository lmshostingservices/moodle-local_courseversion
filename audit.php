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
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$courseid = optional_param('courseid', 0, PARAM_INT);
$export = optional_param('export', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

require_login();
$context = context_system::instance();
require_capability('local/courseversion:viewaudit', $context);

page::setup(
    new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid]),
    get_string('auditlog', 'local_courseversion')
);

$where = '';
$params = [];
if ($courseid) {
    $where = 'WHERE a.courseid = :courseid';
    $params['courseid'] = $courseid;
}
$namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', true)->selects;
$sql = "SELECT a.id, a.action, a.courseid, a.reason, a.ipaddress, a.timecreated, u.email,
               c.course_code, c.course_name, v.version_number $namefields
          FROM {local_courseversion_audit} a
     LEFT JOIN {user} u ON u.id = a.userid
     LEFT JOIN {local_courseversion_courses} c ON c.id = a.courseid
     LEFT JOIN {local_courseversion_versions} v ON v.id = a.versionid
        $where
      ORDER BY a.timecreated DESC, a.id DESC";

if ($export === 'csv') {
    require_capability('local/courseversion:exportaudit', $context);
    $records = $DB->get_recordset_sql($sql, $params);
    $columns = [
        'time' => get_string('audittime', 'local_courseversion'),
        'action' => get_string('auditaction', 'local_courseversion'),
        'code' => get_string('coursecode', 'local_courseversion'),
        'name' => get_string('coursename', 'local_courseversion'),
        'version' => get_string('version', 'local_courseversion'),
        'user' => get_string('audituser', 'local_courseversion'),
        'email' => get_string('email'),
        'reason' => get_string('auditreason', 'local_courseversion'),
        'ip' => get_string('ipaddress', 'local_courseversion'),
    ];
    \core\dataformat::download_data('audit_log_' . date('Y-m-d'), 'csv', $columns, $records, function ($row) {
        return [
            'time' => userdate($row->timecreated, '%Y-%m-%d %H:%M:%S'),
            'action' => $row->action,
            'code' => $row->course_code,
            'name' => $row->course_name,
            'version' => $row->version_number,
            'user' => page::user_name($row),
            'email' => $row->email,
            'reason' => $row->reason,
            'ip' => $row->ipaddress,
        ];
    });
    $records->close();
    die();
}

$total = $DB->count_records_sql("SELECT COUNT(1) FROM {local_courseversion_audit} a $where", $params);
$auditlog = $DB->get_records_sql($sql, $params, $page * $perpage, $perpage);

$records = [];
foreach ($auditlog as $log) {
    $records[] = [
        'time' => userdate($log->timecreated, get_string('strftimedatetime', 'langconfig')),
        'badge' => page::action_badge($log->action),
        'course' => $log->course_code,
        'courseurl' => $log->course_code
            ? (new moodle_url('/local/courseversion/versions.php', ['id' => $log->courseid]))->out(false) : '',
        'version' => $log->version_number,
        'user' => page::user_name($log),
        'reason' => $log->reason,
    ];
}

$courses = [];
foreach ($DB->get_records('local_courseversion_courses', null, 'course_code', 'id, course_code, course_name') as $c) {
    $courses[] = ['id' => $c->id, 'label' => $c->course_code . ' - ' . $c->course_name, 'selected' => $courseid == $c->id];
}

$actions = [];
if (has_capability('local/courseversion:exportaudit', $context)) {
    $actions[] = page::action(
        new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid, 'export' => 'csv']),
        get_string('exportcsv', 'local_courseversion'),
        false,
        't/download'
    );
}

$data = [
    'header' => page::header(get_string('auditlog', 'local_courseversion'), get_string('auditlog_desc', 'local_courseversion'), [
        'icon' => 'i/report',
        'tab' => 'auditlog',
        'actions' => $actions,
    ]) + ['guidance' => page::guidance(get_string('asqa_audit_trail', 'local_courseversion') . ' ' .
        get_string('asqa_archive_retention', 'local_courseversion'))],
    'actionurl' => (new moodle_url('/local/courseversion/audit.php'))->out(false),
    'filtered' => (bool)$courseid,
    'clearurl' => (new moodle_url('/local/courseversion/audit.php'))->out(false),
    'courses' => $courses,
    'total' => $total,
    'hasrecords' => !empty($records),
    'records' => $records,
    'pagingbar' => $total > $perpage
        ? $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url('/local/courseversion/audit.php', ['courseid' => $courseid]))
        : '',
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/audit', $data);
echo $OUTPUT->footer();
