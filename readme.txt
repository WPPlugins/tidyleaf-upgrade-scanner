=== Tidyleaf PHP Compatibility Checker for PHP 8 ===
Contributors: tidyleaf
Tags: php compatibility checker, php 8 compatibility, php compatibility, php 8.4, php upgrade
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PHP compatibility checker for plugins and themes: find what breaks on PHP 8 (8.0 to 8.4) before you upgrade, with file and line. No exec() needed.

== Description ==

This PHP compatibility checker tells you whether your plugins and themes are ready for PHP 8 before you move a site to a newer PHP version. The checker reads the PHP files of your plugins and themes and lists the files and lines it finds that fail, or start logging deprecation notices, on the PHP version you pick: 7.4, 8.0, 8.1, 8.2, 8.3 or 8.4.

**Runs on any host.** The scan runs inside WordPress itself. It does not call exec() or shell_exec(), so it works on managed and shared hosts that disable them. Nothing is sent anywhere: the plugin makes no external requests.

**Checks any plugin or theme in the Plugins and Themes screens.** Premium, custom and abandoned code included, because it reads the files on your server rather than looking them up in a database of known plugins. Comments that tell code scanners to skip a file or a line (`phpcs:ignore`, `phpcs:disable`, `phpcs:ignoreFile`) are not obeyed, and test folders are read too.

**Says what it did not check.** A plugin with a file that could not be checked is marked "Not fully checked", never as a pass, and each such file is listed with the reason, on the screen, in the CSV and in WP-CLI.

**Up to date for PHP 8.4.** Built on PHP_CodeSniffer and the current development line of the PHPCompatibility standard (with the WordPress-specific exclusions of PHPCompatibilityWP), which covers the changes in PHP 8.1, 8.2, 8.3 and 8.4, including implicitly nullable parameters, ${} string interpolation, E_STRICT and the utf8_encode() deprecation.

**Does not time out.** Large sites are scanned in short background batches. Progress is saved after every file, so the scan carries on after a host time limit or memory limit, and a file that is too big for the server is listed as not checked instead of stopping the scan. You can leave the page while it runs.

**Results you can act on.** For each plugin and theme you get errors (code that fails on the target version) and warnings (deprecations that still run but log notices), each with file, line, the reason, and a plain-English fix hint. If an update is waiting for that plugin, the report says so, since updating usually fixes most findings.

**Free CSV report** of the findings (up to 5,000 for each plugin or theme scanned on the screen), ready to send to a plugin author, a developer or a client.

**WP-CLI**

`wp phpcompat scan --version=8.4`

Scans everything installed and prints a summary per plugin and theme. Add plugin or theme slugs to scan only those, `--scope=active` for active ones only, and `--format=csv` or `--format=json` for machine-readable output. The command exits with status 1 when it finds errors, 2 when it finds no errors but could not check every file, and 0 otherwise, so it can gate a deploy or a CI job.

**What a static check can and cannot see**

The checker reads code; it does not run it. Code that is only used on other PHP versions (behind a version check or function_exists()) may still be reported, and problems that only appear at run time, such as passing null to a built-in function, cannot be seen. It reads files that end in .php inside plugin and theme folders. It does not read must-use plugins, drop-ins, WordPress itself, or folders named node_modules, .git, .svn or .github; when a plugin has such a folder, the result names it. Treat the report as the list to verify on a staging copy before you switch PHP versions.

== Installation ==

1. Install and activate the plugin.
2. Go to Tools > PHP Compatibility.
3. Pick the target PHP version, choose active or all plugins and themes, and click Scan now.

== Frequently Asked Questions ==

= How do I check PHP 8 compatibility of my WordPress plugins and themes? =

Install and activate this plugin, go to Tools > PHP Compatibility, pick PHP 8.0 to 8.4 as the target and click Scan now. You get the errors and deprecations it finds with file and line, per plugin and theme.

= Is my site ready for PHP 8.4? =

The report lists the code that fails or logs deprecations on PHP 8.4. A clean report is a good sign, but a static check cannot see run-time problems, so test on a staging copy before you switch.

= Does it send my code anywhere? =

No. Everything runs on your own server and the plugin makes no external requests.

= My host disables exec(). Will it work? =

Yes. That is the point of this plugin: PHP_CodeSniffer runs inside the WordPress request, without any shell command.

= Why does a plugin I use every day show errors? =

Usually the code in question only runs on old PHP versions, or the plugin bundles a library with compatibility code. A plugin's own functions can also be mistaken for a removed PHP extension when they share its prefix, such as sqlite_. Check whether an update is available first, then test the plugin on a staging site running the target PHP version.

= What is the difference between an error and a warning? =

An error is code that fails on the target version: a removed function, a removed syntax that stops the file from loading, or a change in behaviour. A warning is a deprecation: the code still runs but logs a notice and will break in a later PHP version.

= Which PHP versions can it check? =

7.4, 8.0, 8.1, 8.2, 8.3 and 8.4. New versions are added as the PHPCompatibility standard covers them.

= Is there a Pro version? =

Yes, as an optional add-on. Everything described above is free and stays free, with no limits on sites, scans or findings. Tidyleaf Upgrade Scanner Pro adds scheduled scans (daily, weekly or monthly), an email report with the CSV attached and what changed since the last scan, a white-label client report, and more WP-CLI commands. It is sold through Polar (polar.sh) at $24 a year for 5 sites. This plugin links to it from its row on the Plugins screen and once under the scan results; it shows no other notices.

= A plugin is marked "Not fully checked". Why? =

At least one of its files could not be checked; open the row to see which one and why. Files larger than 1 MB, or too large for the memory your host allows, are not read. They are often generated files such as Composer class maps. A file that the PHP version on your site cannot load is listed too: it is either broken, or written for another PHP version. Test these files on a staging copy.

= Why did my result change after updating to 1.2.0? =

Earlier versions obeyed code scanner comments inside the scanned plugins, skipped folders named test or tests, and showed plugins with unread or broken files as compatible. Scan again to get a corrected result. If you use the WP-CLI command in a deploy check, note the new exit status 2.

== Screenshots ==

1. Results for PHP 8.4: which plugins and themes will likely break, which have deprecation warnings, and which had no findings. Captured in an earlier version: the green label "Compatible" now reads "No problems found".
2. Findings with file, line, the reason and a plain-English fix hint. Captured in an earlier version.
3. Large sites are scanned in the background with live progress.

== Changelog ==

= 1.2.0 =
* Fixed: code marked with PHP_CodeSniffer comments (phpcs:ignore, phpcs:disable, phpcs:ignoreFile) was not checked and could be shown as compatible. It is now checked.
* Fixed: a plugin or theme with files that could not be read was shown as compatible. It is now marked "Not fully checked", and each file is listed with the reason on the screen, in the CSV and in WP-CLI.
* Fixed: a PHP file with a syntax error was shown as compatible. It is now an error when your site already runs the chosen PHP version, and listed as not fully checked otherwise.
* Fixed: folders named test and tests were left out without saying so. They are now read. Folders that are still left out are named in the result.
* Changed: WP-CLI exits with status 2 when there are no errors but some files could not be checked.
* Changed: "Compatible" is now "No problems found". Results saved by an earlier version ask you to scan again.

= 1.1.1 =
* Readme: clearer title, tags and description for PHP 8 compatibility. Tested up to WordPress 7.2.

= 1.1.0 =
* Adds a link to the optional Pro add-on (scheduled scans and email reports) on the Plugins screen and under the results.

= 1.0.0 =
* First release: scans plugins and themes for PHP 7.4 to 8.4, background batches, CSV report, WP-CLI command.

== Bundled libraries ==

* PHP_CodeSniffer 4 (BSD-3-Clause), https://github.com/PHPCSStandards/PHP_CodeSniffer
* PHPCompatibility (LGPL-3.0-or-later), https://github.com/PHPCompatibility/PHPCompatibility
* PHPCompatibilityWP and PHPCompatibilityParagonie (LGPL-3.0-or-later), https://github.com/PHPCompatibility
* PHPCSUtils (LGPL-3.0-or-later), https://github.com/PHPCSStandards/PHPCSUtils

Each library keeps its license file in the vendor folder. The versions are pinned in composer.lock.
