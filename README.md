# 400 West Toolkit

A WordPress plugin for client sites: white-label login and dashboard, custom login address, menu access by role or user, PHP code snippets, and email protection.

## Install

Download `400w-toolkit.zip` from the [latest release](https://github.com/mcprod/400w-toolkit/releases/latest). In WordPress, go to Plugins > Add New > Upload Plugin. Later versions install automatically.

## Send an update to every site

1. Change the plugin in `400w-toolkit/`, and try it on a test site.
2. Raise the version number in three places: `Version` and `FWTK_VERSION` in `400w-toolkit.php`, and `Stable tag` in `readme.txt`.
3. Describe the change under `== Changelog ==` in `readme.txt`.
4. Push to `main`. GitHub publishes the release, and sites install it the next time WordPress checks, usually within a day.

Pushing without a new version number changes nothing on the sites.

## Keep in mind

- Anyone who can push to `main` or publish a release here can run code on every site. Use two-factor login and limit who has access.
- The repository must stay public and keep its name, or sites stop getting updates.
- To undo a bad release, publish a higher version number with the fix. Sites never go back to a lower one.
