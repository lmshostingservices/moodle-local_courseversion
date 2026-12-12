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

namespace local_courseversion\output;

use moodle_url;

/**
 * Shared template data for the plugin's pages (header, tabs, guidance, badges).
 *
 * @package   local_courseversion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /**
     * Sets up $PAGE for one of the plugin's admin pages.
     *
     * @param moodle_url $url
     * @param string $title
     */
    public static function setup(moodle_url $url, string $title): void {
        global $PAGE;
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url($url);
        $PAGE->set_title($title);
        $PAGE->set_heading(get_string('pluginname', 'local_courseversion'));
        $PAGE->set_pagelayout('admin');
    }

    /**
     * Header data for the local_courseversion/header partial.
     *
     * @param string $title
     * @param string $subtitle
     * @param array $options icon (pix key), tone (primary, success, danger, muted), backurl, backlabel,
     *                       actions (list of url, label, primary, icon), tab (dashboard, courses, audit)
     * @return array
     */
    public static function header(string $title, string $subtitle, array $options = []): array {
        $header = [
            'title' => $title,
            'subtitle' => $subtitle,
            'icon' => $options['icon'] ?? 'i/report',
            'tone' => $options['tone'] ?? 'primary',
            'actions' => $options['actions'] ?? [],
            'hasactions' => !empty($options['actions']),
        ];
        if (!empty($options['backurl'])) {
            $header['backurl'] = $options['backurl'] instanceof moodle_url ? $options['backurl']->out(false)
                : (string)$options['backurl'];
            $header['backlabel'] = $options['backlabel'] ?? get_string('back');
        }
        if (!empty($options['tab'])) {
            $header['tabs'] = self::tabs($options['tab']);
        }
        return $header;
    }

    /**
     * The dashboard, courses and audit log tabs.
     *
     * @param string $active
     * @return array
     */
    public static function tabs(string $active): array {
        $tabs = [];
        foreach (['dashboard' => 'index.php', 'managecourses' => 'courses.php', 'auditlog' => 'audit.php'] as $key => $file) {
            $tabs[] = [
                'url' => (new moodle_url('/local/courseversion/' . $file))->out(false),
                'label' => get_string($key, 'local_courseversion'),
                'active' => $key === $active,
            ];
        }
        return $tabs;
    }

    /**
     * RTO Standards guidance box, when guidance is enabled.
     *
     * @param string $text
     * @param bool $warning Use the warning style.
     * @param string|null $title Heading (default: the guidance heading).
     * @return array|null
     */
    public static function guidance(string $text, bool $warning = false, ?string $title = null): ?array {
        if (!get_config('local_courseversion', 'enableasqaguidance')) {
            return null;
        }
        return [
            'title' => $title ?? get_string('asqa_header', 'local_courseversion'),
            'text' => $text,
            'warning' => $warning,
        ];
    }

    /**
     * An action link for a header or row.
     *
     * @param moodle_url $url
     * @param string $label
     * @param bool $primary
     * @param string $icon pix key, or '' for none
     * @return array
     */
    public static function action(moodle_url $url, string $label, bool $primary = false, string $icon = ''): array {
        return ['url' => $url->out(false), 'label' => $label, 'primary' => $primary, 'icon' => $icon];
    }

    /**
     * Badge data for an audit action.
     *
     * @param string $action
     * @return array label, tone
     */
    public static function action_badge(string $action): array {
        $key = 'action_' . $action;
        $label = get_string_manager()->string_exists($key, 'local_courseversion')
            ? get_string($key, 'local_courseversion') : $action;
        $tone = in_array($action, ['release', 'create'], true) ? 'active' : ($action === 'override' ? 'locked' : 'draft');
        return ['label' => $label, 'tone' => $tone];
    }

    /**
     * Full name of a user from a joined record (firstname, lastname and the other name fields).
     *
     * @param \stdClass $record
     * @return string
     */
    public static function user_name(\stdClass $record): string {
        if (empty($record->firstname) && empty($record->lastname)) {
            return '';
        }
        $user = (object)['id' => 0];
        foreach (\core_user\fields::get_name_fields() as $field) {
            $user->$field = $record->$field ?? '';
        }
        return fullname($user);
    }
}
