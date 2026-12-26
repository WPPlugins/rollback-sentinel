=== Rollback Sentinel ===
Contributors: automationnation
Tags: rollback, backup, plugin updates, white screen, site health
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Backs up each plugin before it updates, checks your site right after, and rolls the update back by itself if the site breaks.

== Description ==

A plugin update that breaks your site is one of the most common WordPress problems: a white screen, a "critical error" message, or an admin area that no longer opens. Rollback Sentinel protects you from it, with nothing to set up.

**How it works**

1. Right before a plugin updates, Rollback Sentinel saves a zip backup of the version you have now.
2. Right after the update, it loads your home page and checks that the admin side of WordPress still works.
3. If the site is broken (a server error or a PHP fatal error), it puts the previous version back by itself, writes what happened to the activity log, and emails the site admin.

It works for updates you start yourself, bulk updates and automatic background updates.

**Features**

* Automatic backup of each plugin before it updates.
* Site check after every update: home page, admin side, and one extra page you choose (for example your shop or checkout page).
* Automatic rollback when the check fails. When several plugins update at once, they are rolled back one at a time until the site works again, so working updates are kept.
* One-click restore of any saved version from Tools, Rollback Sentinel.
* Activity log of every backup, check, rollback and restore.
* Email alert to the site admin when an update fails.
* Keep 1 to 10 backups per plugin. Old backups are removed automatically.
* Backups are stored in a protected folder with a random name inside your uploads folder.
* No account, no external service, no tracking. Everything runs on your own site.
* Works with right-to-left languages.

Made by [Automation Nation](https://automationnation.us/).

== Installation ==

1. Install the plugin from Plugins, Add New, or upload the zip.
2. Activate it. Protection starts right away.
3. Optional: go to Tools, Rollback Sentinel to change the settings, add a page to check, or run the site check by hand.

== Frequently Asked Questions ==

= Does it back up my whole site? =

No. It backs up only the plugin that is about to update, which is fast and small. Keep using a full backup tool for your database and media.

= How does it know the site is broken? =

After the update it loads your home page and a small check inside WordPress's admin-ajax.php, and an extra page if you set one. A server error (5xx), a PHP fatal error, or the "critical error" page counts as broken.

= What if my server cannot load its own pages? =

Some hosts block a site from calling itself (a "loopback" request). If the check cannot reach the site at all, Rollback Sentinel does not roll anything back, because that is not a sign that the update broke the site. Use "Run the site check now" on the settings screen to test it.

= Does it work with themes or WordPress core? =

Version 1.0 protects plugin updates. Theme updates are planned.

= Can I turn off automatic rollback? =

Yes. Untick "Roll back automatically" and you will get the backup, the check and the email, and you can restore by hand.

= Where are the backups stored? =

In a folder named rollsent-backups followed by random letters, inside wp-content/uploads. The folder has files that block web access to it. Uninstalling the plugin deletes the folder and every backup.

= Will WordPress offer the update again after a rollback? =

Yes. The update shows again on the Updates screen, so you can try it later when the plugin author has fixed it.

== Screenshots ==

1. Settings, backups and the activity log under Tools, Rollback Sentinel.

== Changelog ==

= 1.0.0 =
* First release: backup before update, site check after update, automatic rollback, manual restore, activity log and email alerts.

== Upgrade Notice ==

= 1.0.0 =
First release.
