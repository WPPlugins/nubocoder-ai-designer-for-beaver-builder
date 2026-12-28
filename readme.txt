=== NuboCoder AI Designer for Beaver Builder ===
Contributors: melkor1985
Tags: beaver builder, page builder, ai, design, templates
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let your own AI agent build your HTML/CSS designs as Beaver Builder templates, close to the design, and change them later on request.

== Description ==

You bring a design (an HTML/CSS page: a Claude Design export, a hand-written page, a Figma design converted to HTML) and your own AI agent (Claude Code with the companion Skill). The agent reads your site, measures the design, and builds it as **Beaver Builder templates**: sections, columns, modules, content and main styles, close to the design. You finish it in Beaver Builder as usual. It is a solid starting point, not a "pixel-perfect" converter.

Documentation: https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/

Later, ask your agent for changes ("make the reviews title bigger, add a FAQ item"): it changes only what you asked, and keeps a backup.

**Safe by design**

* It only creates Beaver Builder templates and only changes its own (or the ones you allow, one by one). It never writes your pages or posts.
* Nothing works until you open a **design session** (Tools > BB AI Designer > ENABLE). The session lasts 24 hours, or until you or the agent close it. ENABLE opens WordPress's own Authorize Application screen, where you approve an Application Password for your account; the plugin creates no user and logs nobody in. Each request needs that password **and** the session key, from the administrator who opened the session. The plugin's Application Passwords work only with its API and only while a session is open: WordPress refuses them anywhere else.
* The agent never changes your whole site by itself. Changes that reach every page (the site's default styles, the theme's header and footer, custom modules) wait as proposals in Tools > BB AI Designer > Changes to apply: you see exactly what would be written and click Apply or Discard.
* Changes to a component used on other pages, or to a global color, need your explicit yes.
* The plugin never saves CSS or scripts sent by the agent. Styles go through Beaver Builder's own settings. Content is cleaned before it is saved: no scripts, event attributes or script links, and inline styles keep only what WordPress allows in posts. When a design needs extra CSS, the agent writes it in a file on your computer and asks you to paste it yourself in Appearance > Customize > Additional CSS.
* Each design session keeps a backup of every template it changes (its state before the session), to restore from the plugin's screen.
* A log lists everything the agent did.

**What it does**

* Builds whole-page, section, column and module templates from a compact description, written the way the Beaver Builder editor writes them.
* Reads your design's generic styles (text, headings, links, buttons, widths, palette, Google Fonts) and proposes them as the site's Beaver Builder defaults, for you to apply.
* Compares the built template with the design (measured in your own browser) and reports the differences.
* Uploads the design's images (up to 5 MB each) or uses one generic placeholder.
* Uses your WordPress menus and your existing components, headers and footers.
* Creates and changes Beaver Builder components for the parts that repeat (cards, testimonials, headers), so you edit them once.
* With the Beaver Builder Theme: proposes the site's header and footer with the theme's own options (menus, footer widgets).
* With Simple Module Creator: proposes custom modules when a design needs one.
* Makes a phone layout for a design that only has a desktop version.

You use your own AI agent and pay for it yourself; this plugin sells no AI plan and sends nothing to any AI service.

This is an independent plugin by NuboCoder. It is not affiliated with or endorsed by Beaver Builder. Beaver Builder is a trademark of its owners.

== Installation ==

1. Install and activate Beaver Builder (Lite or Pro), then this plugin.
2. In Claude Code, install the Skill: `/plugin marketplace add melkor1985/bb-ai-designer-skill`, then `/plugin install nubocoder-bb-ai-designer@bb-ai-designer-skill`.
3. Go to Tools > BB AI Designer, click ENABLE, and paste the text it shows into Claude Code, with your design.

Step by step, with screenshots: https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/

== Frequently Asked Questions ==

= Does it change my pages? =

No. It only creates Beaver Builder templates; you apply them to pages yourself.

= Which AI does it use? =

Yours: the agent runs on your computer (Claude Code with the Skill) and talks to this plugin's API during a design session. The plugin itself calls no AI service.

= Does it send any data to you? =

Only if you choose to: turn on problem and improvement reports (Tools > BB AI Designer > Reports; off until you tick it), or join the Pro launch list. You choose the details sent, see exactly what the next send contains, and can turn it off at any time. See "External services" and our privacy policy: https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/privacy/

= Which account does the agent use? =

Yours. ENABLE opens WordPress's own Authorize Application screen; you approve an Application Password for your account and paste it, with the session key, into your agent. While the plugin is active, that password works only with the plugin's API and only during a design session. You can revoke it at any time on your profile (Users > Profile > Application Passwords); revoke the plugin's ones before you deactivate it, since WordPress would then accept them anywhere.

= Does it work on a live site? =

Yes, and it never touches your pages. Many prefer a staging site for the first designs.

== External services ==

The plugin contacts two external services, and only after an administrator's explicit action. Nothing is contacted when you activate the plugin or open its screen: no pings, version checks or telemetry. The AI agent's own tools run on your computer, not through this plugin.

**1. NuboCoder reports service (https://backend.cesarsiancas.com)**

What it is: our service that receives problem and improvement reports, sends the optional "fixed or added" emails, and runs the Pro launch list.

When it is contacted, only after you choose to (everything is off by default):

* Reports: only after you tick "Send problem and improvement reports weekly" (Session tab or Tools > BB AI Designer > Reports). The plugin then sends what is waiting once a week (WP-Cron) or when you click "Send now" (the service accepts one send per day). Nothing is sent after you turn reports off or deactivate the plugin.
* Pro launch list: only when you click "Join the list" on the Reports tab, once.

What is sent with reports:

* Always, while reports are on: the reports themselves (this plugin's internal errors: the API route, the error message, how often it happened; the problems and improvements your agent recorded, in general technical terms), the versions of this plugin (and whether its Pro add-on is installed), WordPress, PHP and Beaver Builder (Lite or Pro), a site identifier (a hash generated from the site's domain; it does not contain the address), and the record of your consent (when you agreed and which details you ticked).
* Only the details you tick. Ticked when you turn reports on, and you can untick them: whether the site is local, staging or production; the theme and parent theme with versions (and the Beaver Builder Theme and Themer versions); the server (database, web server, PHP memory and time limits); the site language and whether it is a multisite network. Unticked unless you tick them: the active plugins with their versions; the site address (URL). A detail added in a later version is not sent until you tick it.
* Your email, only if you tick "Tell me when what I reported is fixed or added": the email you choose goes with each report made while that is ticked, and is used only to tell you about those reports.
* Never: your pages, posts or templates, your designs or images, users or their emails, keys or passwords.

What is sent when you join the Pro launch list: the email you enter, the site identifier, the text you agreed to, the plugin version and your admin language. The service emails you a link to confirm (double opt-in); until you confirm you are not on the list. Every email has an unsubscribe link. The plugin keeps nothing about the list on your site.

Privacy policy: https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/privacy/
The service has no separate terms of service page; the privacy policy describes how the data is used and kept.

**2. Google Fonts (fonts.googleapis.com, fonts.gstatic.com)**

What it is: Google's font service.

What it is used for: downloading font files into your WordPress Font Library.

When: only if you tick "Also download these fonts from Google Fonts" while applying a site defaults proposal that uses Google Fonts (unticked by default; the box names the font families). Only the font stylesheets that design uses are requested, and only their font files are downloaded, into wp-content/uploads/nubocoder-ai-designer-for-beaver-builder/fonts. Your site's server makes the request, not your visitors' browsers; after that, your site serves the fonts itself.

What is sent: the stylesheet and font file requests, with what any web request carries (such as your server's IP address). No other data.

Google's terms: https://policies.google.com/terms
Google's privacy policy: https://policies.google.com/privacy

== Privacy ==

The plugin stores, on your site: the design session (a hash of its key, its end time), a log of the changes made through it, the proposals waiting for you (and the last 30 done), backups of changed templates, the uploaded images and template thumbnails, and, for reports: your reports choice and every change of it with its date (what you approved), the reports waiting to be sent (with your email on the ones made while "Tell me when…" was ticked), the history of sends (12 weeks; you can clear it), and when the service accepts the next send. It does not store anything about the Pro launch list. Uninstalling removes the session, the log, the proposals, the backups, everything stored for reports; the templates and images it created stay, as your content. Deactivating stops the weekly send.

Privacy policy: https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/privacy/

== Changelog ==

= 1.0.0 =
* First version.
