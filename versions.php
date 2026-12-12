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
 * Course Version Control - Version Timeline
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

$id = required_param('id', PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/courseversion:manage', $context);

$course = $DB->get_record('local_courseversion_courses', ['id' => $id], '*', MUST_EXIST);

page::setup(
    new moodle_url('/local/courseversion/versions.php', ['id' => $id]),
    $course->course_code . ' - ' . get_string('courseversions', 'local_courseversion')
);

$namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', true)->selects;
$versions = $DB->get_records_sql("
    SELECT v.*, s.enrolment_count, s.attempt_count $namefields
      FROM {local_courseversion_versions} v
 LEFT JOIN {local_courseversion_astate} s ON s.versionid = v.id
 LEFT JOIN {user} u ON u.id = v.releasedby
     WHERE v.courseid = ?
  ORDER BY v.timecreated DESC, v.id DESC", [$id]);

$latestversion = $DB->get_field_sql("SELECT MAX(version_number) FROM {local_courseversion_versions} WHERE courseid = ?", [$id]);
if ($latestversion) {
    $parts = explode('.', $latestversion);
    $nextversion = (int)($parts[0] ?? 1) . '.' . ((int)($parts[1] ?? 0) + 1);
} else {
    $nextversion = '1.0';
}

$canoverride = has_capability('local/courseversion:override', $context);
$rows = [];
foreach ($versions as $v) {
    $actions = [];
    if ($v->status === 'draft' && !$v->locked) {
        $actions[] = page::action(
            new moodle_url('/local/courseversion/edit_version.php', ['id' => $v->id]),
            get_string('edit')
        ) + ['small' => true];
        $actions[] = page::action(
            new moodle_url('/local/courseversion/release.php', ['id' => $v->id]),
            get_string('release', 'local_courseversion'),
            true
        ) + ['small' => true];
    } else if ($v->locked && $canoverride) {
        $actions[] = page::action(
            new moodle_url('/local/courseversion/override.php', ['id' => $v->id]),
            get_string('overridelock', 'local_courseversion')
        ) + ['small' => true];
    }
    if ($v->status !== 'archived' && $v->status !== 'active') {
        $actions[] = page::action(
            new moodle_url('/local/courseversion/archive.php', ['id' => $v->id]),
            get_string('archive', 'local_courseversion')
        ) + ['small' => true];
    }
    if ($v->releasedat) {
        $meta = get_string('releasedby', 'local_courseversion', (object)[
            'date' => userdate($v->releasedat, get_string('strftimedateshort', 'langconfig')),
            'user' => page::user_name($v),
        ]);
    } else {
        $created = userdate($v->timecreated, get_string('strftimedateshort', 'langconfig'));
        $meta = get_string('createdon', 'local_courseversion', $created);
    }
    $usage = '';
    if ($v->enrolment_count || $v->attempt_count) {
        $usage = get_string('usagecounts', 'local_courseversion', (object)[
            'enrolments' => (int)$v->enrolment_count,
            'attempts' => (int)$v->attempt_count,
        ]);
    }
    $rows[] = [
        'status' => $v->status,
        'statuslabel' => get_string('status_' . $v->status, 'local_courseversion'),
        'number' => $v->version_number,
        'locked' => !empty($v->locked),
        'actions' => $actions,
        'meta' => $meta,
        'usage' => $usage,
        'summary' => $v->change_summary ? nl2br(s($v->change_summary)) : '',
        'tas' => $v->tas_version,
    ];
}

$createurl = new moodle_url('/local/courseversion/edit_version.php', ['courseid' => $id]);
$data = [
    'header' => page::header($course->course_code, $course->course_name, [
        'icon' => 'i/calendar',
        'backurl' => new moodle_url('/local/courseversion/index.php'),
        'backlabel' => get_string('backtodashboard', 'local_courseversion'),
        'actions' => [
            page::action($createurl, get_string('createversion', 'local_courseversion'), true, 't/add'),
            page::action(
                new moodle_url('/local/courseversion/edit_course.php', ['id' => $id]),
                get_string('editcourse', 'local_courseversion'),
                false,
                't/edit'
            ),
        ],
    ]) + ['guidance' => page::guidance(get_string('asqa_lock_protection', 'local_courseversion'))],
    'createurl' => $createurl->out(false),
    'nextversion' => $nextversion,
    'hasversions' => !empty($rows),
    'versions' => $rows,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/versions', $data);
echo $OUTPUT->footer();
