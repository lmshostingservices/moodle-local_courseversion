# Course Version Control (local_courseversion)

## Summary

Version control for Moodle courses: numbered versions, locking of released versions that learners are assessed against, and a full audit log.

## Description

Version control for Moodle courses. Each course can have a series of numbered
versions (draft → released → archived). Once a version is released and has
active enrolments or assessment attempts, the course structure is locked, so
the content students are assessed against can't change under them. Every
action is written to an audit log.

Built for Australian RTOs working under the Standards for RTOs 2025, but usable
by any organisation that needs controlled course changes.

## Requirements

- Moodle 4.0 or later (supported range 4.0 to 5.3, per `version.php`; tested on 4.5 and 5.3)
- PHP version as required by your Moodle release
- A one-time activation per site (see *Activation*)

## Activation

The plugin needs a one-time activation for each site before its dashboard can be used.

**Bought on the Moodle Marketplace?** The Marketplace purchase includes the
activation. You do not pay again and no LMS Labs credits are used:

1. At Marketplace checkout, enter your Moodle site's web address.
2. Register that site at [lms-labs.com](https://lms-labs.com) with the same web
   address. This gives you a Site ID and an API key.
3. Enter them under *Site administration → Plugins → Local plugins → Course
   Version Control Settings* (or in LMS Labs Central Config).
4. Open *Site administration → Plugins → Local plugins → Course Version Control
   activation* and press **Unlock**. LMS Labs recognises the purchase and
   activates the plugin at no charge.

If the purchase is not recognised (for example a different site address was
entered at checkout), contact LMS Labs support with the Marketplace order details.

**Without a Marketplace purchase**, the same page shows the one-time price in
LMS Labs credits, read live from lms-labs.com. Credits are only spent when an
administrator presses Unlock and confirms that price. Checking access is free,
and the plugin never spends credits by itself.

## Installation

1. Extract the ZIP into `local/courseversion` in your Moodle directory, or
   upload it via *Site administration → Plugins → Install plugins*.
2. Visit *Site administration → Notifications* to complete the install.
3. Configure the plugin at *Site administration → Plugins → Local plugins →
   Course Version Control Settings*.

## Configuration

| Setting | Purpose |
|---|---|
| Site ID / API Key | LMS Labs credentials used to verify the plugin unlock (see *External services*). Used as a fallback if the `local_aiconfig` Central Config plugin is installed. |
| Enable ASQA guidance | Shows RTO Standards 2025 compliance tips in the interface. Default on. Turn it off if you're not an Australian RTO. |
| Default release year | Default year for new course versions. |

## Features

- Logical courses with multiple numbered versions and status tracking
- Release, archive and override workflows, each with confirmation
- Structural edit blocking on locked courses (activities, sections, course
  settings), while learning activity (submissions, forums, quizzes,
  completion, grading) and the Moodle mobile app keep working
- Immutable audit log, with viewing and export
- Course backup, restore and duplication keep the course's version history
  (the audit log is included when user data is included)

## Capabilities

| Capability | Purpose |
|---|---|
| `local/courseversion:manage` | Manage course versions |
| `local/courseversion:create` | Create course versions |
| `local/courseversion:release` | Release course versions |
| `local/courseversion:archive` | Archive course versions |
| `local/courseversion:override` | Override version locks (must be assigned explicitly; site admins are not granted it implicitly) |
| `local/courseversion:viewaudit` | View audit logs |
| `local/courseversion:exportaudit` | Export audit logs |

## External services

Only for the activation, and only from the server:

- `POST https://lms-labs.com/api/plugin-unlock/verify` (free access check): the
  configured Site ID, API key and plugin identifier. Runs when an administrator
  presses Check access, or at most once an hour while the plugin is not yet
  activated and its dashboard is opened.
- `GET https://lms-labs.com/api/plugins/versions`: reads the current activation
  price before it is shown and again before an activation is sent.
- `POST https://lms-labs.com/api/plugin-unlock`: the activation itself, only after
  an administrator confirmed the price on the activation page.

No student or user data is sent. No request is made until credentials are
entered.

## Privacy

Implements the Moodle Privacy API. The audit log records the acting user, and
courses and versions record who created and released them. All of it is
exported on request. Deletion requests anonymise the course and version
records; audit log entries are kept as compliance evidence.

## Support

LMS Labs: https://lms-labs.com

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).
