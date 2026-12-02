=== Careframe ===
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The presentation shell for the Careframe plugin: design tokens, self-hosted type, an accessible header and footer.

== Description ==

Careframe is a small classic theme. Everything functional (directory, forms, booking, CRM sync) lives in the Careframe plugin; the theme owns how the site looks: colours, type, corner shapes, the header and the footer.

It works with the free Elementor plugin and without it. Careframe is not affiliated with or endorsed by Elementor Ltd.

= Three designs =

* Clinic: warm paper, Fraunces headings with real italics, Figtree text, soft corners.
* Human services: white and navy, Atkinson Hyperlegible Next throughout, crisp corners, a marigold rule.
* Local services: wide heavy Archivo headings, Work Sans text, hard corners, the phone number up front.

The Careframe plugin sets the design when a preset is applied (it stores it in the `fdk_design` option). Without the plugin, choose one in Appearance → Customize → Careframe → Design. Developers can change any value with the `careframe_theme_design` filter.

A design is a set of tokens (`bg`, `surface`, `ink`, `muted`, `line`, `accent`, `accent_ink`, `accent_soft`, `highlight`, `radius`), two font keys (`display`, `body`) and an `art` name. The theme prints them as `--fd-*` custom properties, which the plugin's components read too. The three built-in rows are in `inc/designs.json`.

= What the Customizer controls =

* Logo (Site Identity)
* Design (when no plugin preset is active)
* Notice bar: one sentence above the header, for example a crisis line
* Header button label and link
* Whether the phone number shows in the header
* Footer small print (`{year}` and `{name}` are replaced)

The phone number, address and opening hours in the header and footer come from Careframe → Settings.

= Accessibility =

Built to WCAG 2.2 AA: a skip link, landmarks, visible focus on every control, 44 px targets in the header, a menu that works from the keyboard (every submenu has its own button; Escape closes it), no content that depends on hover, reduced-motion support, and no horizontal scrolling at 320 px or at 200% zoom. Every text and background pair in the three designs is at least 4.5:1; `tests/theme/contrast.mjs` in the source repository checks them. A custom design can still pick colours that fail, so run the check after changing colours.

On a desktop-width screen the site name wraps to two lines before the menu wraps, and the header phone number steps aside when the menu would not fit on one line. A menu with more than about seven short items wraps to a second line.

= Privacy =

The theme makes no request to any other host. Fonts are served from the theme folder. Two WordPress and Elementor defaults that would contact other hosts are switched off, each with a filter to switch it back on:

* WordPress's emoji image replacement, which loads images from s.w.org (`careframe_theme_disable_emoji`).
* Elementor's loading of Roboto and Roboto Slab from Google Fonts on every page it builds (`careframe_theme_allow_google_fonts`).

Comment avatars are not shown, because WordPress loads them from Gravatar.

= With Elementor =

Core Elementor widgets (heading, text editor, button, image, icon list) take the design's colours and type when Elementor's default colours and fonts are switched off, which the Careframe plugin does when it applies a preset (Elementor → Settings → "Disable Default Colors" and "Disable Default Fonts"). A top-level container gets the same side padding as the header and footer, so content lines up at every width; padding set in the editor overrides it. The divider widget keeps the colour set in the editor (black by default). Elementor Pro's Theme Builder can replace the header, footer, single and archive areas.

A page built with Elementor, or created by a Careframe preset, is output edge to edge without the theme's page title. Any other page gets a title and a readable column.

== Fonts ==

All fonts are bundled as woff2 (latin and latin-ext subsets) and licensed under the SIL Open Font License 1.1. Licence texts are in `assets/fonts/LICENSES/`.

* Fraunces, © The Fraunces Project Authors
* Figtree, © The Figtree Project Authors
* Atkinson Hyperlegible Next, © The Atkinson Hyperlegible Next Project Authors
* Archivo, © The Archivo Project Authors
* Work Sans, © The Work Sans Project Authors

Only the two families the active design names are declared on a page. Archivo ships without an italic.

== Changelog ==

= 1.0.0 =
* First release.
