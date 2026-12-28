# Custom modules (NuboCoder BB Simple Module Creator)

Served when the site has Simple Module Creator 2.1+ (env → `custom_modules`). A custom module is a real BB module with its own fields and HTML template. You can place existing ones, and propose new modules or changes (they belong to Simple Module Creator, so the site keeps them if this plugin is removed). Creating, changing and restoring a module are **proposals**: nothing changes until the admin clicks Apply in Tools → BB AI Designer → Changes to apply. The API never takes module CSS: it goes in the site's design CSS file (`references/css.md`).

## Component or custom module?

- **Component** (default): BB modules grouped; the user edits every part in BB's own forms (fonts, colors, spacing) and the site's globals apply.
- **Custom module**: the markup or CSS can't be built with BB modules (pseudo-elements, hover on inner parts, a custom layout), or the same block repeats many times and only its content changes, or the user wants one simple form. The user edits content only; design changes go through the module's section of the design CSS file.

Quick test: list the parts (image, title, labels, button…). Each one a BB module (photo, heading, rich-text, button, box) and only small decorations left (a dot, a line, a badge background) → **component**: draw the decorations with style keys, or a class and the design CSS file. A custom module only when the test fails (states on inner parts, a layout boxes can't give) or the user asks for a content-only form.

**Before creating one**, look at env → `custom_modules`: if an existing module fits (same fields, close look), propose it to the user. Say which choice you made and why in the intake.

## Create

`nbai api POST /modules @module.json`:

```json
{ "title": "Route Card",
  "fields": [
    { "name": "photo", "type": "photo" },
    { "name": "title", "type": "text", "label": "Title" },
    { "name": "badge", "type": "text" },
    { "name": "size", "type": "select", "options": { "s": "Small", "l": "Large" }, "default": "l" },
    { "name": "button_url", "type": "link", "default": "#", "show_target": true, "show_nofollow": true },
    { "name": "accent", "type": "color", "default": "2563eb" } ],
  "front": "<div class=\"nbai-m-route-card\">…</div>",
  "dry_run": true }
```

Types: `text textarea select date color editor photo link timezone`. Field keys: `name type label description default placeholder required options show_target show_nofollow show_download show_alpha show_reset show_remove media_buttons wpautop rows maxlength min max`. Drop `dry_run` to propose it: the answer is a proposal (`proposal`, `apply_url`). Give the user the link and why ("new modules are added by you, for security"), wait until they say it's applied, then `nbai.py proposal <id>`: its `result` gives `id` and `class_name` (e.g. `NC_BB_SM_Route_Card`): always use the returned one (a suffix is added when the name exists). Ask for every module in one go and place them after.

## Template (`front`)

- `{name}` prints a field; empty fields print nothing. Sub-keys are the field's own name + a suffix: photo `photo` → `{photo_src}`, `{photo_alt}` (the Media Library alt: upload with `--alt`; don't add an alt text field, it would override it); link `button_url` → `{button_url_target}`, `{button_url_nofollow}`, `{button_url_rel}` (nofollow/noopener, ready for `rel="…"`), `{button_url_download}`; color `accent` → `{accent_hex}` (with `#`).
- `{if name}…{/if}`, `{if name}…{else}…{/if}`, `{if !name}…{/if}`, nesting allowed, sub-keys allowed (`{if photo_src}`). Put them around whole elements or inside an attribute value (`class="card {if badge}has-badge{/if}"`), **never around whole attributes**.
- Escaping is automatic by context: values inside `href`/`src` are cleaned as URLs; the output passes through `wp_kses_post` (no `<style>`, `<script>`, SVG, `on…=`).
- Only classes in `front`, no inline `style` (except a field value: `style="background: {accent_hex}"`). Write `&gt;` for `>` inside attribute values.
- The stored `front` is normalized (quotes, `<img />`): compare against `GET /modules/{id}`, not what you sent.

## CSS

- Not through the API (refused): the module's CSS is a section of the site's design CSS file, `nbai.py css add nbai-m-<module> file.css --what "custom module Route Card (NC_BB_SM_Route_Card)" --why "…"`. The user pastes the file in Additional CSS (`references/css.md`), so it loads on every page: keep it short.
- Root class `nbai-m-<module>` in `front` (lowercase-hyphen from the title) and every selector starts with it: `.nbai-m-route-card__title`, BEM `__part`, `--variant`. Phone rules inside `@media (max-width: 768px)` in the same section.
- Fonts: `font-family` loads nothing. Use a font the page already loads (the theme's, the site's globals, or one a BB module on the page sets). Check the render: a missing font falls back silently.
- Equal-height cards in a grid box or a row of columns: place each with `"class": "nbai-m-<module>-wrap"` and use `.nbai-m-<module>-wrap, .nbai-m-<module>-wrap > .fl-module-content { height: 100%; }` (that class goes in the same section: `css add` checks the base); the card root `height: 100%; box-sizing: border-box; display: flex; flex-direction: column;`, the last part (button) `margin-top: auto;`.
- Themes style `a:hover`: a link styled as a button needs `color` and `text-decoration` in its `:hover` rule too.

## Place it

In the IR, like any module, with its fields at node level; `style` (margin, padding, style keys) and `class` work:

`{ "type": "NC_BB_SM_Route_Card", "title": "Lima", "photo": "@image:lima", "button_url": "https://…", "button_url_target": "_blank", "style": { "margin": "0" } }`

Photo fields take `@image:<slug>` (from `nbai upload`/`placeholder`) or a media id, like BB's own; the engine fills `{photo_src}`. A newly created module is available from the next request. Unknown field names are errors with a suggestion. Inside a component, map its fields in `editable` like any module.

## Change

`nbai api POST /modules/<id> @changes.json` with only what changes (`title`, `fields` = the whole new list, `front`), `dry_run` to see the impact; without it, a proposal the admin applies (as above). Only modules you created (or the admin allowed) can be changed. When the module is used on other pages or templates, the answer is `nbai_confirm` with the pages and the fields whose values would be lost: ask the user, then repeat with `"confirm": true`. The first applied change in a session keeps a backup: `GET /modules/<id>/backups`; `POST /modules/<id>/restore {"backup": <id>}` is a proposal too. Deleting modules is the admin's job (SMC's screen).

Errors from SMC come back with `errors` (one line each: what failed and where); fix them and send again.
