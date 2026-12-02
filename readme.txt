=== Sherpa Contact Form Log ===
Contributors: sherpadigital
Tags: elementor, divi, gravity forms, contact form 7, submissions
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Contact form logging for WordPress. Save submissions from Elementor Pro, Divi, Gravity Forms and Contact Form 7.

== Description ==
Keep submissions from the Elementor Pro Form widget, Divi Contact Form module,
Gravity Forms and Contact Form 7 in the site's WordPress database. No changes
to individual forms are required.

== Installation ==

1. Upload the ZIP in Plugins > Add New Plugin > Upload Plugin and activate it.
2. Go to Sherpa Tools > Contact Form Log.
3. Submit a test entry and check that the form, builder, page and submitted values appear.

== Behaviour ==

* Elementor Pro submissions are captured before notification actions run.
* Divi submissions are captured through Divi's submission hook when Divi reports success.
* Gravity Forms submissions are captured after submission, skipping entries marked as spam.
* Contact Form 7 submissions are captured after validation and spam checks and before email is sent. The integration honours the form's do_not_store setting.
* Captures new submissions only. Existing entries in other plugins are separate.
* Entries stay in the log until an administrator deletes them. An upgrade keeps all rows still in the existing log and stops the former scheduled cleanup.
* Entries start unread. Opening an entry records the first reader and time. The list can be filtered by Read or Unread.
* The submissions list and entry details show the same Entry ID as the CSV's Submission ID.
* The log is visible to users with the manage_options capability.
* Password and anti-spam fields are excluded when identified by the builder. Identified file fields record that a file was submitted without retaining the file or its URL.
* CSV exports match the current filters and use one row per logged field. Exported timestamps are UTC. The WordPress screen uses the site's timezone.
* Deactivation preserves the log.

== Verification on a test site ==

1. Submit valid and invalid entries through your supported form builder. Verify that only the accepted entries appear.
2. With Elementor Pro, force a test notification email to fail and verify that the validated submission still appears.
3. Open a valid entry by its ID and verify that its status changes to Read and shows the first reader.
4. Filter by status and verify that the CSV matches the filtered list.
5. Delete a test entry and verify that it disappears from the list and CSV.

== Screenshots ==

1. Form submissions with filters, bulk actions, read status and CSV export. Email and source addresses are redacted.

== Changelog ==

= 0.3.5 =
* Rename the plugin to Sherpa Contact Form Log and update the directory banner.

= 0.3.4 =
* Return to the submissions list after marking entries as read or deleting them in bulk.

= 0.3.3 =
* Mark selected entries as read or permanently delete them from the submissions list.
* Improve spacing when the filter controls wrap.

= 0.3.2 =
* Show the submitter email on the entries list when an email field can be identified.

= 0.3.1 =
* Enqueue admin styles and scripts on their respective screens.
* Verify entry-specific nonces before marking submissions as read.
* Correct readme list formatting.
= 0.3.0 =
* Add Gravity Forms and Contact Form 7 submission logging.

= 0.2.3 =
* Prepare the filtered count query, escape entry links at output and align shared dashboard translation domains.
* Stream escaped CSV records without filesystem operations.

= 0.2.2 =
* Use the Sherpa Contact Form Log name and add GPL licensing and plugin directory metadata.

= 0.2.1 =
* Display unread submission rows in bold.

= 0.2.0 =
* Add Divi Contact Form capture and identify the builder in the log and CSV.
* Link entry IDs and add shared read status, first-reader details and status filters.
* Remove automatic retention and add manual entry deletion.

= 0.1.3 =
* Add the Sherpa Digital logo to the Form Log admin header.

= 0.1.2 =
* Bundle Sherpa Tools shared dashboard 1.4.1 and add the Form Log submenu and dashboard card.
