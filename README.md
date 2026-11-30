# Synenia

**A WordPress MCP plugin that gives your AI a professional's workflow.**

Synenia lets an AI app (Claude, ChatGPT or any other MCP client) work on your WordPress site the way an experienced professional would: it reads the site first, follows step-by-step procedures, and puts the same checks around every change. You keep the reins.

- **Read mode by default.** Nothing changes until a person turns writing on.
- **The same routine around every change:** permissions, a confirmation before what hits the live site, a copy before the change, a check that the site still loads afterwards, the PHP error log read before and after, and a record of every call.
- **A journal with Undo.** Changes to files, settings, posts and post meta can be undone from MCP Activity.
- **Your role is the ceiling.** The AI connects as the WordPress user who connects it, with that user's role and nothing more.
- **Built on WordPress's own Abilities API and the official MCP Adapter.**

Synenia is a way to keep order, not a security product: an administrator who wants to go around it can.

## Install

Download the ZIP from **[synenia.com/download](https://synenia.com/download/)** and upload it in WordPress under *Plugins › Add New › Upload Plugin*. The site then gets new versions from synenia.com, in *Dashboard › Updates*, like any other plugin.

Requirements: WordPress 6.9 or later, PHP 8.0 or later, HTTPS.

## Documentation

- [Guides](https://synenia.com/guides/): how to connect an AI, update plugins, catch PHP errors, track and undo changes, and the complete workflow.
- [Docs](https://synenia.com/docs/): every screen and setting.
- [Changelog](https://synenia.com/changelog/)

## About this repository

This repository holds the source code of each released version of the free plugin, so you can read exactly what you install. Each release has its ZIP and SHA-256 checksum on synenia.com.

## Issues and security

- Bugs and ideas: open an [issue](../../issues).
- Security problems: please do **not** open a public issue. See [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. Made by [SoluzioneWP](https://soluzionewp.it) · Francesco Mosca.
