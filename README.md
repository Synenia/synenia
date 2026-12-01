# Synenia

**The method that lets AI work on your WordPress site with a professional's procedures.**

Synenia is a WordPress plugin that connects your AI app (Claude, ChatGPT or any other MCP client) to your site, and hands it the way of working of an experienced WordPress professional: what to read before touching anything, which checks a job needs and in what order, and how to tell that the site still works afterwards. You ask in your own words; your AI follows the method; you can see everything it did, and go back.

> *Synenia*, from Greek: "the reins, held together". You keep them.

---

## Why Synenia exists

An AI with access to a WordPress site can change almost anything. It is very good at the single fix. A site is not a single fix: a plugin update can break a form, a cached page can show one customer's cart to another, a deferred script can switch tracking on before consent. A professional avoids these not because they know more about WordPress, but because they follow a routine and know which checks a job needs.

Synenia gives your AI that routine, and makes it visible to you.

## How it works

1. **Connect your AI.** Install the plugin, open *Synenia › Access* and connect your AI app. Each person connects with their own WordPress account.
2. **Ask in your own words.** "Is the site OK?", "Update the plugins", "The site is slow".
3. **Your AI reads the site first.** Synenia gives it a map of the site: theme, builder, plugins, caches, server, and whether writing is on.
4. **It follows a procedure.** For common jobs, the AI reads the steps a professional would take, written for the plugins your site actually has.
5. **Every change goes through the same routine,** and ends up in a record you can read and undo.

## What your AI gets before it starts

- **A map of your site:** theme, builder, active plugins, caches, PHP and WordPress versions, and the state of the writing switch.
- **Working rules:** read the site before changing it, ask before the changes that hit the live site, one change at a time, never edit WordPress core, a parent theme or a third-party plugin when a setting or a child theme can do the job.
- **A guide for each plugin you have:** the rules and traps of that plugin, given to your AI only when the plugin is on the site.
- **Step-by-step procedures** for common jobs (see below).
- **Your own site rules,** up to 20, in plain words ("on the shop, never change prices"), which your AI receives every time it connects.

## The same routine around every change

Every tool the AI uses through Synenia, its own and those of the plugins it knows, goes through the same steps:

| Step | What happens |
|---|---|
| **Permissions** | The AI acts as the WordPress user who connected it, with that role and nothing more. |
| **Confirmation** | Changes that hit the live site at once (plugins, settings, deletions) wait for a person's yes. |
| **Copy** | A copy is kept before the change. Published pages are changed in a draft copy first. |
| **Read-back** | What was written is read again, to see that it is what was meant. |
| **Site check** | After a change to code the site loads, Synenia loads the site; if it worked before and fails now, the change is undone. |
| **Error log** | The PHP error log is read before and after. |
| **Cache** | Caches are flushed when a change affects what visitors see. |
| **Record** | Every call is recorded: who asked, what was done, what changed. |

**Read mode by default.** Nothing changes until a person turns writing on.

Synenia governs what the AI does through Synenia. An administrator can still change the site by other routes, as always.

## You can see exactly what happened

- **MCP Activity** lists every call the AI made, with its result.
- **The change journal** keeps changes to files, settings, posts and post meta, and lets you undo them one by one.
- **The Log** records what happened to Synenia itself: settings, imports, connections.

## Procedures

A procedure is the list of steps an AI follows for a common job, built for the plugins of your site, ending with a report of what was done and why. A procedure for a plugin you do not have stays off.

**Included in this free plugin (Synenia Base):**

- **Site health check:** is the site OK? A general check of its state. Changes nothing.
- **Site broken or slow:** a white page, a critical error, a site suddenly slow: find the cause before touching anything.

**With Synenia Pro:** safe updates, speed up the site, build a page with Gutenberg, security report, tracking with Google Tag Manager, tracking with PixelYourSite, landing page with Elementor, delivery report for your client, your own steps inside any procedure, and up to 20 procedures of your own. See [all procedures](https://synenia.com/features/procedures/).

## The plugins Synenia knows

When a plugin has its own tools for an AI, Synenia puts them through the same routine and gives your AI a guide to that plugin. A module turns on only when its plugin is on the site.

- **Gutenberg:** pages built with WordPress's own blocks, not a blob of HTML.
- **Elementor**
- **WooCommerce** (personal data hidden)
- **Yoast SEO** and **Rank Math**
- **PixelYourSite**
- **Google Tag Manager for WordPress**
- **Security Ninja**
- **WPForms**

## Who it is for

- **Your own site:** the experience of a WordPress professional, for your own site, free. Talk to your AI; it waits for your yes before plugins, settings and deletions.
- **Freelancers:** hand routine maintenance to AI, done step by step, checked and recorded.
- **Agencies:** the same method on every client site, whoever does the work. Each person connects their own AI, and you see who asked for what.

## Built on WordPress standards

Synenia is built on WordPress's own **Abilities API** and the official **MCP Adapter**, which is included. It works with any MCP client.

## Install

Download the ZIP from **[synenia.com/download](https://synenia.com/download/)** and upload it in WordPress under *Plugins › Add New › Upload Plugin*. The site then gets new versions from synenia.com, in *Dashboard › Updates*, like any other plugin.

Requirements: WordPress 6.9 or later, PHP 8.0 or later, HTTPS.

A safe first job: connect your AI and ask for a health check. Then open *Synenia › MCP Activity* and see what it did.

## Documentation

- [Features](https://synenia.com/features/): what Synenia does, part by part.
- [Guides](https://synenia.com/guides/): connect an AI, update plugins one at a time, catch PHP errors, track and undo changes, the complete workflow.
- [Docs](https://synenia.com/docs/): every screen and setting.
- [Changelog](https://synenia.com/changelog/)

## About this repository

This repository holds the source code of each released version of the free plugin, so you can read exactly what you install. Each release has its ZIP and SHA-256 checksum on synenia.com.

## Issues and security

- Bugs and ideas: open an [issue](../../issues).
- Security problems: please do **not** open a public issue. See [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. Made by [SoluzioneWP](https://soluzionewp.it) · Francesco Mosca.
