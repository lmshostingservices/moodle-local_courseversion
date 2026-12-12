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

namespace local_courseversion\local;

use context_course;
use context_module;
use stdClass;

/**
 * Blocks structural changes to Moodle courses whose active version is locked.
 *
 * The course being changed is always worked out from the object the request changes
 * (course module, section, context or the course id the page itself reads). A course
 * id parameter that the target page does not use is never trusted, and when a request
 * names several objects every course they belong to is checked (fail closed).
 *
 * Learning activity (submissions, attempts, forum posts, grading, completion) is never
 * blocked. Web service calls are checked for the same structural functions as the
 * browser, so the lock cannot be skipped through the REST or mobile endpoints.
 *
 * @package   local_courseversion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lock_guard {
    /** @var string[] AJAX and web service functions that change course structure. */
    const BLOCKED_FUNCTIONS = [
        'core_course_edit_module',
        'core_course_delete_modules',
        'core_course_delete_module',
        'core_course_edit_section',
        'core_course_set_visibility',
        'core_course_update_module',
        'core_course_duplicate_module',
        'core_course_update_courses',
        'core_course_delete_courses',
        'core_course_import_course',
        'core_courseformat_move_section',
        'core_courseformat_move_cm',
        'core_courseformat_update_course',
        'core_courseformat_new_module',
        'core_courseformat_create_module',
        'core_update_inplace_editable',
    ];

    /** @var string[] Browser pages that change course structure. */
    const BLOCKED_SCRIPTS = [
        '/course/edit.php',
        '/course/modedit.php',
        '/course/mod.php',
        '/course/editsection.php',
        '/course/delete.php',
        '/course/rest.php',
        '/course/dndupload.php',
        '/course/format/',
        '/course/reset.php',
        '/course/changenumsections.php',
        '/course/bulkactivity.php',
        '/admin/tool/recyclebin/',
    ];

    /** @var array|null Decoded AJAX request body, read once per request. */
    protected static $ajaxcalls = null;

    /**
     * Checks the current request and stops it if it changes a locked course.
     *
     * @param string $script The script path ($_SERVER['SCRIPT_NAME']).
     */
    public static function check_request(string $script): void {
        global $USER;

        if (self::is_webservice($script)) {
            $function = optional_param('wsfunction', '', PARAM_ALPHANUMEXT);
            if (!in_array($function, self::BLOCKED_FUNCTIONS, true)) {
                return;
            }
            $courseids = self::course_ids_for_ws_call($function, self::ws_params());
            $userid = self::ws_userid();
            self::enforce($courseids, $userid, $script, 'ws');
            return;
        }

        if (strpos($script, '/lib/ajax/service.php') !== false) {
            $calls = self::ajax_calls();
            $courseids = [];
            foreach ($calls as $call) {
                $method = (string)($call['methodname'] ?? '');
                $args = is_array($call['args'] ?? null) ? $call['args'] : [];
                if (!in_array($method, self::BLOCKED_FUNCTIONS, true)) {
                    continue;
                }
                if ($method === 'core_update_inplace_editable' && !self::is_structural_inplace_edit($args)) {
                    continue;
                }
                $courseids = array_merge($courseids, self::course_ids_for_ws_call($method, $args));
            }
            self::enforce($courseids, (int)($USER->id ?? 0), $script, 'ajax');
            return;
        }

        if (!self::is_blocked_script($script)) {
            return;
        }
        $isajax = (defined('AJAX_SCRIPT') && AJAX_SCRIPT)
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
        self::enforce(self::course_ids_for_page($script), (int)($USER->id ?? 0), $script, $isajax ? 'ajax' : 'page');
    }

    /**
     * Whether the script is a web service server entry point.
     *
     * @param string $script
     * @return bool
     */
    public static function is_webservice(string $script): bool {
        return strpos($script, '/webservice/') !== false && substr($script, -10) === 'server.php';
    }

    /**
     * Whether the script is one of the structural pages that are checked.
     *
     * @param string $script
     * @return bool
     */
    public static function is_blocked_script(string $script): bool {
        foreach (self::BLOCKED_SCRIPTS as $blocked) {
            if (strpos($script, $blocked) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stops the request when any of the courses is locked for this user.
     *
     * @param int[] $courseids Moodle course ids the request changes.
     * @param int $userid Acting user (0 when unknown).
     * @param string $script
     * @param string $mode How to answer: page (redirect), ajax or ws (JSON).
     */
    protected static function enforce(array $courseids, int $userid, string $script, string $mode): void {
        foreach (array_unique(array_map('intval', $courseids)) as $courseid) {
            if ($courseid <= 0 || $courseid == SITEID) {
                continue;
            }
            $lockinfo = self::get_lock_info($courseid);
            if (!$lockinfo || self::can_override($courseid, $userid)) {
                continue;
            }
            self::log_blocked_throttled($courseid, $lockinfo, $script, $userid);
            self::deny($courseid, $lockinfo, $mode);
        }
    }

    /**
     * Whether the user may change a locked course.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    protected static function can_override(int $courseid, int $userid): bool {
        if (!$userid) {
            return false;
        }
        $context = context_course::instance($courseid, IGNORE_MISSING);
        return $context && has_capability('local/courseversion:override', $context, $userid, false);
    }

    /**
     * Ends the request with the lock message.
     *
     * @param int $courseid
     * @param stdClass $lockinfo
     * @param string $mode page, ajax or ws
     */
    protected static function deny(int $courseid, stdClass $lockinfo, string $mode): void {
        $message = get_string('courselocked', 'local_courseversion', $lockinfo);
        if ($mode === 'page') {
            redirect(
                new \moodle_url('/course/view.php', ['id' => $courseid]),
                $message,
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            if ($mode === 'ajax') {
                http_response_code(403);
            }
        }
        if ($mode === 'ws') {
            // The format Moodle's web service servers use for exceptions.
            $response = ['exception' => 'moodle_exception', 'errorcode' => 'courselocked', 'message' => $message];
        } else {
            // The format lib/ajax/service.php uses, which core/ajax shows to the user.
            $response = ['error' => true, 'exception' => [
                'message' => $message,
                'errorcode' => 'courselocked',
                'link' => '',
                'moreinfourl' => '',
            ]];
        }
        echo json_encode($response);
        die();
    }

    /**
     * Moodle course ids changed by a browser page, from the objects the page changes.
     *
     * @param string $script
     * @return int[]
     */
    public static function course_ids_for_page(string $script): array {
        $ids = [];
        $int = function (string $name): int {
            return (int)optional_param($name, 0, PARAM_INT);
        };

        if (strpos($script, '/course/modedit.php') !== false) {
            // Updating: the course is the module's. Adding: the page reads 'course'.
            if ($update = $int('update')) {
                return self::courses_of_cms([$update]);
            }
            return [$int('course')];
        }

        if (strpos($script, '/course/mod.php') !== false) {
            $cmids = [];
            foreach (['update', 'duplicate', 'hide', 'stealth', 'show', 'copy', 'moveto', 'delete'] as $name) {
                $cmids[] = $int($name);
            }
            if (optional_param('add', '', PARAM_ALPHANUMEXT) !== '') {
                // Adding: 'id' is the course id (core reads it as such).
                $ids[] = $int('id');
            } else {
                // Indent, group mode: 'id' is a course module id.
                $cmids[] = $int('id');
            }
            $ids[] = $int('course');
            if ($section = $int('movetosection')) {
                $ids = array_merge($ids, self::courses_of_sections([$section]));
            }
            return array_merge($ids, self::courses_of_cms($cmids));
        }

        if (strpos($script, '/course/editsection.php') !== false) {
            return self::courses_of_sections([$int('id')]);
        }
        if (
            strpos($script, '/course/edit.php') !== false || strpos($script, '/course/delete.php') !== false
                || strpos($script, '/course/reset.php') !== false
        ) {
            return [$int('id')];
        }
        if (strpos($script, '/course/rest.php') !== false) {
            return [$int('courseId')];
        }
        if (strpos($script, '/course/dndupload.php') !== false) {
            return [$int('course')];
        }
        if (strpos($script, '/course/changenumsections.php') !== false) {
            return [$int('courseid')];
        }
        if (strpos($script, '/admin/tool/recyclebin/') !== false) {
            // Viewing the bin is fine; restoring or deleting items changes the course.
            if (optional_param('action', '', PARAM_ALPHA) === '') {
                return [];
            }
            return self::courses_of_contexts([$int('contextid')]);
        }

        // Course format pages and anything else on the list: every object the request names.
        $ids[] = $int('courseid');
        $ids[] = $int('course');
        $cmids = [$int('cmid'), $int('targetcmid')];
        $sectionids = [$int('sectionid'), $int('targetsectionid')];
        $ids = array_merge($ids, self::courses_of_cms($cmids), self::courses_of_sections($sectionids));
        return array_merge($ids, self::courses_of_contexts([$int('contextid')]));
    }

    /**
     * Moodle course ids changed by one AJAX or web service call.
     *
     * @param string $function
     * @param array $args
     * @return int[]
     */
    public static function course_ids_for_ws_call(string $function, array $args): array {
        $int = function ($value): int {
            return is_scalar($value) ? (int)clean_param($value, PARAM_INT) : 0;
        };
        $list = function ($value) use ($int): array {
            return is_array($value) ? array_map($int, $value) : [$int($value)];
        };

        switch ($function) {
            case 'core_course_edit_module':
            case 'core_course_delete_module':
            case 'core_course_update_module':
            case 'core_course_duplicate_module':
            case 'core_course_set_visibility':
                return self::courses_of_cms([$int($args['id'] ?? $args['cmid'] ?? 0)]);
            case 'core_course_delete_modules':
                return self::courses_of_cms($list($args['cmids'] ?? []));
            case 'core_course_edit_section':
                return self::courses_of_sections([$int($args['id'] ?? 0)]);
            case 'core_course_update_courses':
                $ids = [];
                foreach ((array)($args['courses'] ?? []) as $course) {
                    $ids[] = is_array($course) ? $int($course['id'] ?? 0) : 0;
                }
                return $ids;
            case 'core_course_delete_courses':
                return $list($args['courseids'] ?? []);
            case 'core_course_import_course':
                return [$int($args['importto'] ?? 0)];
            case 'core_update_inplace_editable':
                $itemtype = (string)($args['itemtype'] ?? '');
                $itemid = $int($args['itemid'] ?? 0);
                if ($itemtype === 'sectionname' || $itemtype === 'sectionnamenl') {
                    return self::courses_of_sections([$itemid]);
                }
                if ($itemtype === 'coursename') {
                    return [$itemid];
                }
                return self::courses_of_cms([$itemid]);
        }

        // Course format state actions and anything else: every object named.
        $ids = [$int($args['courseid'] ?? 0), $int($args['course'] ?? 0)];
        $ids = array_merge($ids, self::courses_of_cms([$int($args['cmid'] ?? 0), $int($args['targetcmid'] ?? 0)]));
        return array_merge($ids, self::courses_of_sections([$int($args['sectionid'] ?? 0),
            $int($args['targetsectionid'] ?? 0)]));
    }

    /**
     * Whether an inplace edit changes course structure (activity, section or course name).
     *
     * Grading, comments and other inplace edits are allowed.
     *
     * @param array $args
     * @return bool
     */
    public static function is_structural_inplace_edit(array $args): bool {
        $component = (string)($args['component'] ?? '');
        $itemtype = (string)($args['itemtype'] ?? '');
        if (in_array($itemtype, ['activityname', 'sectionname', 'sectionnamenl', 'coursename'], true)) {
            return true;
        }
        return strpos($component, 'mod_') === 0 && $itemtype === 'name';
    }

    /**
     * The calls in the AJAX request body (read once; php://input cannot be read twice).
     *
     * @return array
     */
    protected static function ajax_calls(): array {
        if (self::$ajaxcalls === null) {
            $data = json_decode((string)file_get_contents('php://input'), true);
            self::$ajaxcalls = is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
        }
        return self::$ajaxcalls;
    }

    /**
     * Web service parameters (REST form fields, or a JSON body).
     *
     * @return array
     */
    protected static function ws_params(): array {
        // The arguments are only read to find which courses a call touches (every value is
        // cleaned as an integer or a short identifier before use), so they are parsed from the
        // raw query string and request body rather than taken from the request superglobals.
        $params = [];
        parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $params);
        $body = (string)file_get_contents('php://input');
        if ($body !== '') {
            $data = json_decode($body, true);
            if (!is_array($data)) {
                $data = [];
                parse_str($body, $data);
            }
            $params = array_merge($params, $data);
        }
        return $params;
    }

    /**
     * The user behind a web service token, or 0.
     *
     * @return int
     */
    protected static function ws_userid(): int {
        global $DB;
        $token = optional_param('wstoken', '', PARAM_ALPHANUM);
        if ($token === '') {
            return 0;
        }
        return (int)$DB->get_field('external_tokens', 'userid', ['token' => $token]);
    }

    /**
     * Courses of course modules.
     *
     * @param int[] $cmids
     * @return int[]
     */
    protected static function courses_of_cms(array $cmids): array {
        global $DB;
        $cmids = array_values(array_filter(array_map('intval', $cmids)));
        if (!$cmids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($cmids);
        return array_map('intval', $DB->get_fieldset_select('course_modules', 'course', "id $in", $params));
    }

    /**
     * Courses of course sections.
     *
     * @param int[] $sectionids
     * @return int[]
     */
    protected static function courses_of_sections(array $sectionids): array {
        global $DB;
        $sectionids = array_values(array_filter(array_map('intval', $sectionids)));
        if (!$sectionids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($sectionids);
        return array_map('intval', $DB->get_fieldset_select('course_sections', 'course', "id $in", $params));
    }

    /**
     * Courses of contexts (course or module contexts).
     *
     * @param int[] $contextids
     * @return int[]
     */
    protected static function courses_of_contexts(array $contextids): array {
        $ids = [];
        foreach (array_filter(array_map('intval', $contextids)) as $contextid) {
            $context = \context::instance_by_id($contextid, IGNORE_MISSING);
            if ($context && ($coursecontext = $context->get_course_context(false))) {
                $ids[] = (int)$coursecontext->instanceid;
            }
        }
        return $ids;
    }

    /**
     * Lock details of a Moodle course, or null when it is not locked.
     *
     * @param int $moodlecourseid
     * @return stdClass|null version, reason, cvcourse_id
     */
    public static function get_lock_info(int $moodlecourseid): ?stdClass {
        global $DB;

        $cvcourses = $DB->get_records(
            'local_courseversion_courses',
            ['moodle_course_id' => $moodlecourseid],
            'id DESC',
            'id',
            0,
            1
        );
        if (!$cvcourses) {
            return null;
        }
        $cvcourse = reset($cvcourses);
        $versions = $DB->get_records(
            'local_courseversion_versions',
            ['courseid' => $cvcourse->id, 'status' => 'active', 'locked' => 1],
            'timecreated DESC',
            'id, version_number, lock_reason',
            0,
            1
        );
        if (!$versions) {
            return null;
        }
        $version = reset($versions);
        return (object)[
            'version' => $version->version_number,
            'reason' => (string)($version->lock_reason ?? ''),
            'cvcourse_id' => (int)$cvcourse->id,
        ];
    }

    /**
     * Writes a blocked attempt to the audit log, once per session, page and course.
     *
     * @param int $courseid
     * @param stdClass $lockinfo
     * @param string $script
     * @param int $userid
     */
    protected static function log_blocked_throttled(int $courseid, stdClass $lockinfo, string $script, int $userid): void {
        global $DB, $SESSION;

        $key = 'local_courseversion_logged_' . md5($script . '_' . $courseid);
        if (isset($SESSION) && !empty($SESSION->$key)) {
            return;
        }
        if (isset($SESSION)) {
            $SESSION->$key = time();
        }
        try {
            $DB->insert_record('local_courseversion_audit', (object)[
                'courseid' => $lockinfo->cvcourse_id,
                'versionid' => null,
                'action' => 'blocked_edit',
                'userid' => $userid,
                'reason' => get_string('auditblockedattempt', 'local_courseversion', basename($script)),
                'details' => json_encode([
                    'moodle_course_id' => $courseid,
                    'script' => $script,
                    'request_method' => $_SERVER['REQUEST_METHOD'] ?? '',
                    'locked_version' => $lockinfo->version,
                ]),
                'ipaddress' => getremoteaddr(),
                'timecreated' => time(),
            ]);
        } catch (\Throwable $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
