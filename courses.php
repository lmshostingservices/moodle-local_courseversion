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
require_once(__DIR__ . '/lib.php');

use local_courseversion\output\page;

require_login();
$context = context_system::instance();
require_capability('local/courseversion:manage', $context);

page::setup(new moodle_url('/local/courseversion/courses.php'), get_string('managecourses', 'local_courseversion'));

// One query for the courses and one for the version counts (no correlated subqueries).
$courses = $DB->get_records('local_courseversion_courses', null, 'course_code', 'id, course_code, course_name, category');
$counts = $DB->get_records_sql("
    SELECT courseid, COUNT(1) AS versioncount,
           SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draftcount,
           SUM(CASE WHEN locked = 1 THEN 1 ELSE 0 END) AS lockedcount
      FROM {local_courseversion_versions}
  GROUP BY courseid");
$active = $DB->get_records_menu(
    'local_courseversion_versions',
    ['status' => 'active'],
    'timecreated ASC',
    'courseid, version_number'
);

$rows = [];
foreach ($courses as $course) {
    $count = $counts[$course->id] ?? null;
    $rows[] = [
        'code' => $course->course_code,
        'name' => $course->course_name,
        'category' => $course->category,
        'version' => $active[$course->id] ?? '',
        'versioncount' => (int)($count->versioncount ?? 0),
        'draftcount' => (int)($count->draftcount ?? 0),
        'lockedcount' => (int)($count->lockedcount ?? 0),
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

$addurl = new moodle_url('/local/courseversion/edit_course.php');
$data = [
    'header' => page::header(
        get_string('managecourses', 'local_courseversion'),
        get_string('managecourses_desc', 'local_courseversion'),
        [
            'icon' => 'i/course',
            'tab' => 'managecourses',
            'actions' => [page::action($addurl, get_string('addcourse', 'local_courseversion'), true, 't/add')],
        ]
    ),
    'addurl' => $addurl->out(false),
    'hascourses' => !empty($rows),
    'courses' => $rows,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/courses', $data);
echo $OUTPUT->footer();
