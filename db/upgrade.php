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
 * Upgrade steps for local_courseversion.
 *
 * Baseline-reset to 10-digit version 2026072300.
 * Historical upgrade steps removed; full schema is provided by db/install.xml.
 * Future upgrade steps will be appended after this baseline.
 *
 * @package    local_courseversion
 * @copyright  2026 Essay Grader AI
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Xmldb local courseversion upgrade.
 *
 * @param mixed $oldversion
 */
function xmldb_local_courseversion_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026072300) {
        upgrade_plugin_savepoint(true, 2026072300, 'local', 'courseversion');
    }

    if ($oldversion < 2026120800) {
        // Table names must start with the plugin's full name (Moodle plugin checks).
        $renames = [
            'local_cv_courses' => 'local_courseversion_courses',
            'local_cv_versions' => 'local_courseversion_versions',
            'local_cv_assessment_state' => 'local_courseversion_astate',
            'local_cv_audit_log' => 'local_courseversion_audit',
        ];
        foreach ($renames as $old => $new) {
            $oldtable = new xmldb_table($old);
            if ($dbman->table_exists($oldtable) && !$dbman->table_exists(new xmldb_table($new))) {
                $dbman->rename_table($oldtable, $new);
            }
        }
        upgrade_plugin_savepoint(true, 2026120800, 'local', 'courseversion');
    }

    return true;
}
