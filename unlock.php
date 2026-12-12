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
 * Course Version Control - activation (one-time unlock).
 *
 * Nothing is bought on page load. Checking access is free; credits are only spent after
 * the administrator confirms the live price.
 *
 * @package   local_courseversion
 * @copyright 2026 LMS Labs
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_courseversion\output\page;
use local_courseversion\unlock_verifier;

$action = optional_param('action', '', PARAM_ALPHA);

require_login();
admin_externalpage_setup('local_courseversion_unlock');
$url = new moodle_url('/local/courseversion/unlock.php');
$settingsurl = (new moodle_url('/admin/settings.php', ['section' => 'local_courseversion']))->out(false);

if ($action === 'check' && confirm_sesskey()) {
    $state = unlock_verifier::check_access();
    $messages = [
        'unlocked' => ['unlock_msg_unlocked', \core\output\notification::NOTIFY_SUCCESS],
        'locked' => ['unlock_msg_locked', \core\output\notification::NOTIFY_INFO],
        'unknown' => ['unlock_msg_unknown', \core\output\notification::NOTIFY_WARNING],
    ];
    [$key, $type] = $messages[$state['status']] ?? $messages['unknown'];
    redirect($url, get_string($key, 'local_courseversion'), null, $type);
}

if ($action === 'confirm' && confirm_sesskey()) {
    $price = unlock_verifier::live_price();
    if ($price === null) {
        redirect($url, get_string('unlock_noprice', 'local_courseversion'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $yes = new single_button(
        new moodle_url($url, ['action' => 'unlock', 'credits' => $price, 'sesskey' => sesskey()]),
        get_string('unlock_confirmbutton', 'local_courseversion', $price),
        'post',
        defined('single_button::BUTTON_PRIMARY') ? single_button::BUTTON_PRIMARY : true
    );
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(get_string('unlock_confirm', 'local_courseversion', $price), $yes, $url);
    echo $OUTPUT->footer();
    die();
}

if ($action === 'unlock' && data_submitted() && confirm_sesskey()) {
    $confirmed = required_param('credits', PARAM_INT);
    $result = unlock_verifier::unlock($confirmed);
    $outcome = $result['outcome'];
    $success = in_array($outcome, ['unlocked', 'purchase', 'already'], true);
    $message = get_string('unlock_outcome_' . $outcome, 'local_courseversion', (object)[
        'credits' => $result['credits'] ?? '',
        'message' => $result['message'] ?? '',
    ]);
    redirect($url, $message, null, $success ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR);
}

$state = unlock_verifier::state();
$unlocked = unlock_verifier::is_unlocked();
$price = $unlocked ? null : unlock_verifier::live_price();
$balance = '';
if (!empty($state['unlimited'])) {
    $balance = get_string('unlock_unlimited', 'local_courseversion');
} else if (isset($state['credits']) && $state['credits'] !== null) {
    $balance = get_string('unlock_credits', 'local_courseversion', $state['credits']);
}
$hascredentials = (get_config('local_courseversion', 'siteid') && get_config('local_courseversion', 'apikey'))
    || class_exists('\local_aiconfig\config');

$data = [
    'header' => page::header(get_string('unlock_title', 'local_courseversion'), get_string('unlock_intro', 'local_courseversion'), [
        'icon' => 'i/lock',
    ]),
    'unlocked' => $unlocked,
    'statuslabel' => get_string($unlocked ? 'unlock_status_unlocked' : 'unlock_status_locked', 'local_courseversion'),
    'checkedat' => !empty($state['checkedat']) ? userdate($state['checkedat'], get_string('strftimedatetime', 'langconfig')) : '',
    'balance' => $balance,
    'price' => $price,
    'haveprice' => $price !== null,
    'hascredentials' => $hascredentials,
    'settingsurl' => $settingsurl,
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseversion/unlock', $data);
echo $OUTPUT->footer();
