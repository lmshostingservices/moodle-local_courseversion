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
 * Library functions for local_courseversion.
 *
 * @package   local_courseversion
 * @copyright 2025 Essay Grader AI
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Legacy before_http_headers callback (Moodle 4.0 to 4.3).
 *
 * Moodle 4.4+ calls local_courseversion\hook\before_http_headers instead.
 */
function local_courseversion_before_http_headers() {
    local_courseversion_check_and_block_edit();
    local_courseversion_apply_lock_ui();
}

/**
 * Legacy after_config callback (Moodle 4.0 to 4.3).
 *
 * Moodle 4.4+ calls local_courseversion\hook\after_config instead.
 */
function local_courseversion_after_config() {
    if (class_exists('\core\hook\after_config')) {
        return;
    }
    local_courseversion_check_and_block_edit();
}

/**
 * Stops a request that changes the structure of a locked course.
 *
 * See \local_courseversion\local\lock_guard for how the course is worked out.
 */
function local_courseversion_check_and_block_edit() {
    static $checked = false;
    if ($checked || during_initial_install()) {
        return;
    }
    $checked = true;
    try {
        \local_courseversion\local\lock_guard::check_request($_SERVER['SCRIPT_NAME'] ?? '');
    } catch (\dml_exception $e) {
        // Tables not installed yet (install or upgrade in progress).
        debugging($e->getMessage(), DEBUG_DEVELOPER);
    }
}

/**
 * Check if a Moodle course is locked via version control.
 *
 * @param int $moodlecourseid The Moodle course ID
 * @return object|null Lock info or null if not locked
 */
function local_courseversion_get_lock_info($moodlecourseid) {
    return \local_courseversion\local\lock_guard::get_lock_info((int)$moodlecourseid);
}

/**
 * Hides the editing controls of a locked course for users who cannot override the lock.
 *
 * Called while the page header is prepared. Adds a body class (styles.css hides the
 * controls) and starts the local_courseversion/lock_ui module. The server-side lock in
 * local_courseversion_check_and_block_edit() is what enforces the lock; this only keeps
 * the page tidy.
 */
function local_courseversion_apply_lock_ui() {
    global $PAGE;

    static $done = false;
    if ($done || during_initial_install()) {
        return;
    }
    $done = true;

    try {
        if (!$PAGE->has_set_url()) {
            return;
        }
        $coursecontext = $PAGE->context->get_course_context(false);
        if (!$coursecontext || $coursecontext->instanceid == SITEID) {
            return;
        }
        // Participants, enrolment, group, cohort and role pages keep every control.
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        foreach (['/user/', '/enrol/', '/group/', '/cohort/', '/admin/roles/'] as $excluded) {
            if (strpos($script, $excluded) !== false) {
                return;
            }
        }
        $lockinfo = local_courseversion_get_lock_info($coursecontext->instanceid);
        if (!$lockinfo || has_capability('local/courseversion:override', $coursecontext, null, false)) {
            return;
        }
        if ($PAGE->state == moodle_page::STATE_BEFORE_HEADER) {
            $PAGE->add_body_class('local-courseversion-locked');
        }
        $PAGE->requires->js_call_amd('local_courseversion/lock_ui', 'init', [
            get_string('courselockedshort', 'local_courseversion', $lockinfo->version),
        ]);
    } catch (\Throwable $e) {
        debugging($e->getMessage(), DEBUG_DEVELOPER);
    }
}

/**
 * Check if ASQA guidance is enabled.
 */
function local_courseversion_asqa_enabled() {
    return get_config('local_courseversion', 'enableasqaguidance');
}

/**
 * Get status badge class.
 *
 * @param string $status
 */
function local_courseversion_get_status_class($status) {
    $classes = [
        'draft' => 'cv-badge cv-badge-draft',
        'active' => 'cv-badge cv-badge-active',
        'superseded' => 'cv-badge cv-badge-superseded',
        'archived' => 'cv-badge cv-badge-archived',
    ];
    return $classes[$status] ?? 'cv-badge';
}

/**
 * Log an audit action.
 *
 * @param string $action
 * @param int|null $versionid
 * @param int|null $courseid
 * @param string $reason
 * @param array $details
 */
function local_courseversion_log_action($action, $versionid = null, $courseid = null, $reason = '', $details = []) {
    global $DB, $USER;

    $record = new stdClass();
    $record->action = $action;
    $record->versionid = $versionid;
    $record->courseid = $courseid;
    $record->userid = $USER->id;
    $record->reason = $reason;
    $record->details = json_encode($details);
    $record->ipaddress = getremoteaddr();
    $record->timecreated = time();

    return $DB->insert_record('local_courseversion_audit', $record);
}

/**
 * Check if version should be auto-locked.
 *
 * @param int $versionid
 */
function local_courseversion_check_auto_lock($versionid) {
    global $DB;

    $state = $DB->get_record('local_courseversion_astate', ['versionid' => $versionid]);
    if (!$state) {
        return false;
    }

    return ($state->has_enrolments || $state->has_attempts);
}

/**
 * Sync assessment state from Moodle course.
 *
 * @param int $versionid
 */
function local_courseversion_sync_assessment_state($versionid) {
    global $DB;

    $version = $DB->get_record('local_courseversion_versions', ['id' => $versionid]);
    if (!$version) {
        return false;
    }

    $course = $DB->get_record('local_courseversion_courses', ['id' => $version->courseid]);
    if (!$course || !$course->moodle_course_id) {
        return false;
    }

    $moodlecourseid = $course->moodle_course_id;

    // Count enrolments.
    $enrolcount = $DB->count_records_sql(
        "SELECT COUNT(DISTINCT ue.userid)
         FROM {user_enrolments} ue
         JOIN {enrol} e ON e.id = ue.enrolid
         WHERE e.courseid = ? AND ue.status = 0",
        [$moodlecourseid]
    );

    // Count quiz attempts.
    $attemptcount = $DB->count_records_sql(
        "SELECT COUNT(*)
         FROM {quiz_attempts} qa
         JOIN {quiz} q ON q.id = qa.quiz
         WHERE q.course = ?",
        [$moodlecourseid]
    );

    // Get last attempt date.
    $lastattempt = $DB->get_field_sql(
        "SELECT MAX(qa.timefinish)
         FROM {quiz_attempts} qa
         JOIN {quiz} q ON q.id = qa.quiz
         WHERE q.course = ?",
        [$moodlecourseid]
    );

    $now = time();
    $state = $DB->get_record('local_courseversion_astate', ['versionid' => $versionid]);

    if ($state) {
        $state->has_enrolments = $enrolcount > 0 ? 1 : 0;
        $state->has_attempts = $attemptcount > 0 ? 1 : 0;
        $state->enrolment_count = $enrolcount;
        $state->attempt_count = $attemptcount;
        $state->last_attempt_date = $lastattempt ?: null;
        $state->last_sync = $now;
        $state->timemodified = $now;
        $DB->update_record('local_courseversion_astate', $state);
    } else {
        $state = new stdClass();
        $state->versionid = $versionid;
        $state->has_enrolments = $enrolcount > 0 ? 1 : 0;
        $state->has_attempts = $attemptcount > 0 ? 1 : 0;
        $state->enrolment_count = $enrolcount;
        $state->attempt_count = $attemptcount;
        $state->last_attempt_date = $lastattempt ?: null;
        $state->last_sync = $now;
        $state->timecreated = $now;
        $state->timemodified = $now;
        $DB->insert_record('local_courseversion_astate', $state);
    }

    // Auto-lock if has enrolments or attempts.
    if (($enrolcount > 0 || $attemptcount > 0) && !$version->locked) {
        $version->locked = 1;
        $version->lock_reason = get_string(
            'autolockedmessage',
            'local_courseversion',
            (object)['enrolments' => $enrolcount, 'attempts' => $attemptcount]
        );
        $version->timemodified = $now;
        $DB->update_record('local_courseversion_versions', $version);

        local_courseversion_log_action(
            'auto_lock',
            $versionid,
            $course->id,
            get_string('auditautolocked', 'local_courseversion'),
            ['enrolments' => $enrolcount, 'attempts' => $attemptcount]
        );
    }

    return $state;
}

/**
 * Create a new version from existing.
 *
 * @param int $baseversionid
 * @param mixed $newversionnumber
 */
function local_courseversion_create_version_from($baseversionid, $newversionnumber) {
    global $DB, $USER;

    $base = $DB->get_record('local_courseversion_versions', ['id' => $baseversionid], '*', MUST_EXIST);
    $now = time();

    $newversion = new stdClass();
    $newversion->courseid = $base->courseid;
    $newversion->version_number = $newversionnumber;
    $newversion->release_year = get_config('local_courseversion', 'defaultreleaseyear') ?: date('Y');
    $newversion->status = 'draft';
    $newversion->change_summary = '';
    $newversion->tas_version = $base->tas_version;
    $newversion->validation_date = null;
    $newversion->validation_notes = '';
    $newversion->locked = 0;
    $newversion->lock_reason = null;
    $newversion->supersedes_version_id = $baseversionid;
    $newversion->releasedby = null;
    $newversion->releasedat = null;
    $newversion->createdby = $USER->id;
    $newversion->timecreated = $now;
    $newversion->timemodified = $now;

    $newid = $DB->insert_record('local_courseversion_versions', $newversion);

    // Create empty assessment state.
    $state = new stdClass();
    $state->versionid = $newid;
    $state->has_enrolments = 0;
    $state->has_attempts = 0;
    $state->enrolment_count = 0;
    $state->attempt_count = 0;
    $state->last_attempt_date = null;
    $state->last_sync = null;
    $state->timecreated = $now;
    $state->timemodified = $now;
    $DB->insert_record('local_courseversion_astate', $state);

    $course = $DB->get_record('local_courseversion_courses', ['id' => $base->courseid]);
    local_courseversion_log_action(
        'create',
        $newid,
        $base->courseid,
        get_string('auditcreatedfrom', 'local_courseversion', $base->version_number),
        ['base_version' => $base->version_number, 'new_version' => $newversionnumber]
    );

    return $newid;
}

/**
 * Release a version.
 *
 * @param int $versionid
 */
function local_courseversion_release_version($versionid) {
    global $DB, $USER;

    $version = $DB->get_record('local_courseversion_versions', ['id' => $versionid], '*', MUST_EXIST);
    $now = time();

    // Supersede current active version.
    $DB->execute(
        "UPDATE {local_courseversion_versions}
            SET status = 'superseded', timemodified = ?
          WHERE courseid = ? AND status = 'active'",
        [$now, $version->courseid]
    );

    // Release this version.
    $version->status = 'active';
    $version->locked = 1;
    $version->lock_reason = get_string('lockreason_released', 'local_courseversion');
    $version->releasedby = $USER->id;
    $version->releasedat = $now;
    $version->timemodified = $now;
    $DB->update_record('local_courseversion_versions', $version);

    local_courseversion_log_action(
        'release',
        $versionid,
        $version->courseid,
        get_string('auditreleased', 'local_courseversion', $version->version_number),
        ['change_summary' => $version->change_summary]
    );

    return true;
}

/**
 * Archive a version.
 *
 * @param int $versionid
 * @param string $reason
 */
function local_courseversion_archive_version($versionid, $reason = '') {
    global $DB, $USER;

    $version = $DB->get_record('local_courseversion_versions', ['id' => $versionid], '*', MUST_EXIST);
    $now = time();

    $version->status = 'archived';
    $version->locked = 1;
    $version->lock_reason = get_string('lockreason_archived', 'local_courseversion');
    $version->timemodified = $now;
    $DB->update_record('local_courseversion_versions', $version);

    local_courseversion_log_action('archive', $versionid, $version->courseid, $reason);

    return true;
}

/**
 * Override a version lock.
 *
 * @param int $versionid
 * @param mixed $reason
 */
function local_courseversion_override_lock($versionid, $reason) {
    global $DB, $USER;

    $version = $DB->get_record('local_courseversion_versions', ['id' => $versionid], '*', MUST_EXIST);
    $now = time();

    $version->locked = 0;
    $version->lock_reason = null;
    $version->timemodified = $now;
    $DB->update_record('local_courseversion_versions', $version);

    local_courseversion_log_action('override', $versionid, $version->courseid, $reason);

    return true;
}
