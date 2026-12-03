# GP Dark Mode — Specification

Robust, no-flash, accessible dark mode for GeneratePress, with a layered
stylesheet architecture, a generated palette, vendor modules, and a BYOK AI
review loop. By Orchard Grove Media. GPL-2.0-or-later. Requires WP 6.0+,
PHP 7.4+.

This document is the authority on architecture and invariants. The readme.txt
changelog is the authority on release history. `tests/run.sh` is the executable
proof of the behaviors described here.

---

## 1. Front-end contract (stable since 1.0.0 — do not break)

- Dark mode is `data-theme="dark"` on `<html>`; light is `data-theme="light"`.
- The inline head script (priority 0 on `wp_head`) sets the theme BEFORE first
  paint (no flash) and owns the `theme-init` lifecycle (a class suppressing
  transitions, removed via rAF after first paint — head-owned so it clears even
  when the toggle is hidden).
- Visitor choice persists in `localStorage['theme']` with a cookie (`theme`,
  365d, SameSite=Lax) fallback. Optional `respect_system` follows
  `prefers-color-scheme` for visitors with no saved choice, with live updates.
- Toggle markup: `button#dark-mode-toggle.dm-toggle[role=switch]` containing
  `.dm-track > .dm-icon.dm-sun + .dm-icon.dm-moon + .dm-knob`. Icons are inline
  SVGs (1.4.1) — text glyphs render per-site fonts and looked different on
  every site. The toggle JS binds EVERY `.dm-toggle` (GeneratePress renders the
  menu bar in multiple navs). Placement: `generate_menu_bar_items` @20, the
  `[gp_dark_mode_toggle]` shortcode, or the **Dark Mode Toggle block** (1.7.0,
  `gp-dark-mode/toggle`, `blocks/toggle/`): apiVersion 3, server-rendered
  (`save` returns null; `render_toggle_block()` wraps the shortcode output in
  `get_block_wrapper_attributes()` so margin/className supports apply; renders
  regardless of `show_toggle`). Editor script is plain ES5 on WP globals with a
  hand-written `index.asset.php` (no build step); `editor.css` styles a static
  preview. Why: GP Premium Site Header Block Elements (incl. GB Pro Site Header
  + Navigation headers) replace GP's nav, so `generate_menu_bar_items` never
  fires there; the Settings tab detects a published `gp_elements` post with
  `_generate_block_type = site-header` and points to the block. Filter:
  `ogm_gpdm_toggle_markup`.
- Palette tokens: `--bg --bg-2 --surface --surface-2 --text --text-muted
  --border --field-border --link --dm-accent --dm-glow` (light values on
  `:root`, dark under `html[data-theme="dark"]`). `--dm-glow` (1.8.0) is the
  toggle's hover fill (#0056ff light / #122666 dark built in — the old
  literals, so the toggle renders pixel-identically). `--field-border`
  (1.12.2) is the form-field border: `--border` is a divider color, and on
  fields it measured 1.16–1.54:1, failing WCAG 1.4.11. A field border must
  reach 3:1 against the field and the page. Dark `#9a9aa6`: 5.19:1 or more
  on every framework surface, and 3:1 or more on every surface a pre-1.12.2
  generated palette can hold. Light `#767680`: 3.82:1 or more. The forms rule
  that applies it excludes submit/button/reset/image/checkbox/radio inputs.
  It uses `:where()`, so its specificity equals the base forms rule (0,2,2):
  it wins by order, and Manual CSS can override it with the same selector.
  It sets `border-color` only, never outline, box-shadow or `:focus`. The
  Contact Form 7 module carries the same rule at its own specificity.
  1.13.1: the same rule also has unscoped selectors
  (`html[data-theme="dark"] input:where(…)`, `textarea`, `select`, all
  (0,1,2)) for fields outside `.site-content`: widget areas in the header,
  top bar, footer and off-canvas panel, page heroes, hook elements. There
  GeneratePress paints the border `var(--base)` on a `var(--base-2)` fill
  (inc/css-output.php, (0,1,1)), and the generated palette makes both dark:
  1.16:1 on GP's default colors. (0,1,2) beats that rule and stays under the
  content-area rules. GP's `input[type=…]:focus` (0,2,1) still wins, so text
  inputs keep GP's focus color there; its `textarea:focus`/`select:focus` are
  (0,1,1), so those keep `--field-border` on focus, as all fields inside
  `.site-content` do. GP's navigation search and search modal fields are
  borderless (`border: 0`) and unaffected.
- Reader text size (1.15.0, setting `text_size`, default 0). While on, the
  head script copies `localStorage['text-size']` (cookie `text-size`, 365d,
  SameSite=Lax, as fallback) onto `<html>` as `data-text-size="large"` or
  `"larger"` before first paint; any other value, and Normal, means no
  attribute. `assets/css/text-size.css` sets `--gpdm-text-scale` (1.15 /
  1.3) under those attributes and gives the text blocks directly inside
  `.entry-content` (`p ul ol dl blockquote table pre figure details
  address`) `font-size: calc(var(--gpdm-text-scale) * 1em)`. Buttons:
  `span.gpdm-text-size[role=group][aria-label="Text size"]` holding three
  `button.gpdm-ts-btn[data-gpdm-size=normal|large|larger][aria-pressed]`,
  each an inline-SVG "A" (12 / 15 / 18 px), no ids. Placement:
  `generate_menu_bar_items` @19 (just before the toggle) where
  `show_text_size_here()` holds — `is_singular()` and not the front page,
  filter `ogm_gpdm_show_text_size` — and the `[gp_text_size]` shortcode,
  which prints nothing while the setting is off. The toggle script binds
  every group, presses the saved size on load, and on a click sets or
  removes the attribute; Normal removes the localStorage key AND the
  cookie. Filter: `ogm_gpdm_text_size_markup`.

## 2. The five stylesheet layers (cascade order)

Output is assembled in `enqueue_front_assets()` and printed inline on the
`generate-style` handle at `wp_enqueue_scripts` @20 — the SAME cascade slot as
the original child-theme implementation: BEFORE GeneratePress's customizer
dynamic CSS (same handle @50 / `generatepress-dynamic-css`) and before the
child `style.css`, so the site's own styles win specificity ties. Non-GP
themes fall back to a late standalone stylesheet.

| # | Layer | Source | Toggle | Notes |
|---|-------|--------|--------|-------|
| 1 | Framework | `assets/css/gp-dark-mode.css` | always | Mechanics + tokens + toggle component. **INERT in light mode** (1.3.2): every global rule is dark-scoped. The framework never defines `--accent` (1.12.1). It is the theme's variable. The inherited `--accent: var(--accent, #1d428a)` was removed: a self-reference is a cycle, invalid, and its fallback never applies. It only looked harmless on GP, where GP's later definition won. On non-GP themes (framework = a late standalone sheet) it wiped out the theme's accent in both modes. `tests/unit.php` fails on any self-referencing custom property, shipped or generated. |
| 2 | Generated palette | option `ogm_gpdm_generated_css` (GEN_KEY, autoloaded) | `enable_generated` (default 0 — opt-in, review first) | `OGM_GPDM_Palette::generate()`: GP Global Colors → RANK-BASED dark ramps (never naive inversion — it collapses GP's near-white surface ramp). Surfaces: lightest→darkest, L = 0.07 + 0.045·rank. Text tiers: 0.92 − 0.10·rank with WCAG floors (4.5:1 primary, 3:1 others). Classification is USAGE-AWARE: `usage_roles()` reads where each color is actually used (GP settings values holding `var(--slug)` or the literal hex, keyed background→surface / text·title·link→text; plus `background*: var(--slug)` / `color: var(--slug)` in Customizer CSS and child style.css) and real usage overrides the slug-name guess — slug names lie (live case: a dark site header painted with `var(--contrast)`). Conflicting usage (both roles) → left unchanged with a note; utility and brand classes are exempt from overrides. Already-light text, ALREADY-DARK surfaces (L ≤ 0.32 — mirror rule; inverting them would lighten a deliberately dark header/footer), `white`/`black` utility slugs, and readable brand colors (≥3:1) stay untouched; too-dark brands are lightened to 3:1. Saturated colors in text slots keep hue strength (s cap 0.55 when s ≥ 0.40). `rgb()/rgba()` parsed; unparseable/unclassified colors are listed in output comments, never silently dropped. **Plugin tokens (1.8.0)** — a second block (`derive_tokens()`) recolors the plugin's own pieces from the site: `find_accent()` = the color `link_color` resolves to, else `form_button_background_color`, else a Global Color whose slug says accent/primary/brand (neutral candidates — s < 0.25, L < 0.12 or > 0.88 — skipped). `:root` gets `--dm-accent` = accent and `--dm-glow` = accent hue, s + 0.35, L ≥ 0.50, lowered until white icons reach 3:1; dark gets `--dm-glow` = accent hue at L 0.235, `--link` = accent hue (s ≤ 0.55) from L 0.72 up to 4.5:1 against DARK_REF, the rank-1 surface and `--bg-2`, and `--bg-2`/`--surface-2` = the rank-2 surface (else an accent tint at L 0.20). `--field-border` (1.12.2, `field_border()`) is checked against DARK_REF, every ranked surface and the field background (the derived `--surface-2`, else the framework's `DARK_SURFACE_2`). It is emitted only when the framework's `FIELD_BORDER` falls under 3:1 there, and then it is lightened in its own hue until it reaches 3:1. Otherwise a note records the lowest ratio, rounded down. This check also runs for the built-in accent, where only a failing border would be emitted. A site whose accent IS the framework's built-in `#1d428a` (`BUILTIN_ACCENT`) emits none of these — its companions were hand-tuned for it (the reference site regenerates to an identical look); no accent → toggle/link tokens stay built-in, with a note. |
| 3 | Integration modules | `assets/css/modules/*.css` | `modules[slug]` checkboxes | Registry in `OGM_GP_Dark_Mode::modules()`: gp-chrome (default on), revcontent (manual — script-injected, undetectable), ad-inserter / givewp / forminator (auto-detected ON at fresh activation only). Written against vendors' STABLE generic selectors; per-placement selectors belong in Layer 4b. Plugin-versioned: fixes ship to every site. |
| 4a | AI stylesheet | option `ogm_gpdm_ai_css` (autoloaded) | `enable_ai_css` (default 1) | Machine-owned. Each accepted proposal replaces it wholesale. Backup/swap (`ogm_gpdm_ai_backup`) operates on THIS layer only. |
| 4b | Manual CSS | setting `custom_css` | `enable_custom_css` (default 1) | The owner's layer. Loads LAST, always wins, never touched by the AI. Starts EMPTY — since 1.6.0 the plugin ships no site-specific CSS; the reference site's old residue is a test fixture (`tests/fixtures/theme-manual-css.css`), pasted into that site's own Manual tab at deploy. |

The reader text size stylesheet (1.15.0) is not a layer: shipped and
balanced like the framework, it prints straight after it (before Layer 2)
only while `text_size` is on. Its post-text selectors are (0,3,1), so they
beat the site's own post-text rules (live: `body.single .entry-content`
(0,2,1)) even though those print later; the Manual CSS can still override
them with the same selector, since it prints after.

`tests/coverage.php` proves the 1.2.0 decomposition was lossless: all 341
selector+declaration pairs of the pre-split seed exist in the union of
framework + modules + the reference site's residue (a fixture since 1.6.0,
not shipped). Deliberate later divergences are allowed
only via the harness's documented `$intentionally_dropped` list (each entry
names the release and reason); anything unlisted still fails. First entries
(1.5.8): the seed's `font-size`/`font-weight` on homepage ad headlines —
**dark mode must never alter typography**, only color.

## 3. Options inventory

Registered (Settings API, sanitized by `sanitize_settings`):

- `ogm_gpdm_settings` — default_theme, respect_system, show_toggle,
  text_size (1.15.0), enable_custom_css, enable_ai_css, accent_nav, enable_generated,
  modules{slug:0|1}, ai_provider, ai_api_key_anthropic, ai_api_key_openai,
  ai_model ('' = provider default), custom_css.

Unregistered (programmatic state — see invariant #1):

- `ogm_gpdm_generated_css` (autoload yes — front-end), `ogm_gpdm_ai_css`
  (autoload yes — front-end), `ogm_gpdm_ai_proposal`, `ogm_gpdm_ai_backup`,
  `ogm_gpdm_ai_status`, `ogm_gpdm_ai_instructions`, `ogm_gpdm_ai_models`
  (all autoload no — admin-only).
- 1.14.0: `ogm_gpdm_version` (autoload yes — read on every request by
  `maybe_upgrade()`), `ogm_gpdm_upgrade_notice` (`{from, items[]}`, autoload
  no), `ogm_gpdm_ai_plain_models` (Claude ids that refused effort/fallbacks,
  last 20, autoload no). Reset deletes all three; `activate()` then records
  the version again, as on a fresh install.

`uninstall.php` deletes every option above, looping all sites on multisite.

## 4. Invariants (hard-won — each one broke in production or review)

1. **Never write a registered option programmatically with a partial array.**
   `register_setting`'s sanitize callback runs on EVERY `update_option` of
   that key and treats the value as raw form input — it discarded a generated
   palette, wiped the seed fallback, and zeroed the modules map before we
   learned this. Programmatic state lives in separate UNREGISTERED options.
   (Migrations run on `plugins_loaded`, before `admin_init` registers the
   sanitizer, so they may write the settings option raw.) Code that has
   already run `sanitize_settings()` detaches the hooked copy around its own
   `update_option` (Transfer `write()`, `handle_reset()`): a second pass reads
   a just-cleared key field ('') as "keep the stored key" (1.13.3).
2. **No free text in redirect query strings.** mod_security-class WAFs 403
   URLs carrying quoted provider error text (live-verified: the admin saw
   "Forbidden" instead of the real error). Redirects carry fixed codes only;
   error text travels via AJAX JSON or stored status.
3. **Long work never runs in a web request.** Proxies 502 requests over
   ~60–100s (live-verified). The AI review runs on a WP-Cron event; the page
   polls. A `running` status older than 15 min is treated as failed.
4. **Layer 1 is a no-op in light mode.** Both-modes opinions are
   reference-site residue and belong in Layer 4b (live-verified: an un-scoped
   `p { color: var(--text) !important }` broke another site's byline colors).
5. **API keys are per-provider** and must never be sent to the other
   provider's endpoint; keys are redacted from the bundle (which is
   downloaded, shared, AND sent inside review prompts); the key field renders
   a mask (`KEY_MASK`), and "clear" removes a key.
6. **Truncated model replies are rejected, never stored** (`max_tokens` /
   `length` stop reasons; an unclosed ``` fence in extract_css is treated as
   truncation). A truncated "complete replacement" silently deletes tail
   rules and the diff can't reveal it. Unfenced text (a reply copied as
   rendered text loses its ``` lines) must pass `OGM_GPDM_CSS::is_complete()`
   — blocks, comments and strings closed, ends at `}` or `*/` — with any
   prose before the first rule split off as notes (1.13.3).
7. **Nothing the AI produces is applied without a human click**, and applying
   can only ever replace the machine-owned Layer 4a.
8. **Upgrades render pixel-identically** (see migrations).
9. **Icons and widget chrome never depend on site fonts** (inline SVG).
10. **Nothing printed can close its `<style>` element, and nothing empties
   it.** `sanitize_css()` strips `</style`/`<style`/`</script`/`<script` until
   nothing changes (one pass reassembled `</</stylestyle>`), and
   `escape_style_breakout()` turns any `</style` or `</script` left in the
   FINAL printed string — after the minifier, which can create one by
   removing a comment (`</sty/**/le>`) — into `\3c /…`. `minify()` uses
   possessive string patterns (the plain form overflowed the PCRE JIT stack
   on a quoted string over ~8 KB, an inline SVG data URI) and returns its
   input unminified if any `preg_*` fails: '' would drop the framework and
   every layer sitewide.
11. **utf8mb3 tables refuse a whole write holding one 4-byte character**, and
   `update_option()` just returns false. Model output and owner text pass
   through `OGM_GPDM_AI::storable_css()` (six-digit CSS escapes, `\01F319`,
   which need no terminating space) or `storable_text()` (`&#x1F319;`;
   `readable_text()` turns them back for the instructions box), and
   `store_proposal()` reads the proposal back: a refused write is an error,
   never "a proposal is ready" over the previous one. 1.14.0 extends both
   halves to every write: Manual CSS, `ai_model`, imports (every layer and
   setting string), the generated palette and the contrast check's selectors
   and samples go through `storable_*` (the Manual box shows
   `readable_css()`), and every option write goes through
   `OGM_GP_Dark_Mode::save_option()` (update, then read back with `===`:
   `update_option()` returns false for "unchanged" too) or `write_settings()`
   (the same, with the registered sanitizer detached — invariant 1). A
   failed write is reported, never "saved"; Apply puts the previous backup
   back and keeps the proposal, Restore puts the current stylesheet back,
   Import reports the parts that failed and keeps its Undo. A background
   result the database refuses is collected again at the next two checks
   before the run ends (`status.store_failures`). The contrast-check script
   cuts long strings with `cut()`, which never splits a surrogate pair, and
   `save_from_json()` turns any lone surrogate into U+FFFD: half an emoji made
   `json_decode()` fail and the whole check was lost.
12. **No site-written layer can reach the CSS printed after it** (1.14.0).
   All layers print in ONE `<style>`, and GeneratePress appends its dynamic
   CSS (`:root` Global Colors, typography) to the same handle afterwards; one
   missing `}` in the Manual CSS swallowed GP's colors in light mode too.
   `OGM_GPDM_CSS::balance()` reads a layer the way CSS Syntax 3 does (a
   newline ends a string; an unquoted `url(` runs to `)`; inside `( )`/`[ ]`
   a `}` is a token and inside `{ }` a `)` is; a top-level `}` or `;` starts
   a selector that swallows the next rule) and returns the tail a browser
   would supply at end of file: `*/`, the quote, `)`, the bracket closers
   innermost first, then `;` after an unfinished at-rule or `{}` after an
   unfinished selector. `enqueue_front_assets()` minifies each layer, then
   `close_open()`s the generated palette, the AI stylesheet and the Manual
   CSS — the exact text the browser reads — and joins layers with "\n".
   Shipped files are tested balanced instead. Balanced layers print exactly
   as in 1.13.3 apart from those newlines (compared on both golden sites).
   Unbalanced Manual CSS is SAVED, with a settings warning naming the line
   (`balance_message()`); the Generated/AI/Manual tabs, a proposal and an
   import preview show the same note. The 1.13.3 refusal of an incomplete
   UNFENCED paste stays: that is a cut-off selection, not owner CSS.
13. **Never change a setting because of an update** (1.14.0). Before 1.14.0
   no version was stored, so "updated from" is unknowable: `note_version()`
   queues every `visible_changes()` entry newer than the stored version (all
   of them when it is ''), merges with a notice still showing (keeping the
   older `from`), and records the version. The notice lists only entries
   whose `applies` condition holds with the current settings; "Keep the
   accent-colored menu" is a button (nonced admin-post) that sets
   `accent_nav` and drops that line. A fresh install (`activate()`) and a
   site with no settings row (a network-activated sub-site) record the
   version silently. A release that changes printed CSS adds a
   `visible_changes()` entry: `tests/fixtures/golden-*.css` fail until
   regenerated (`UPDATE_GOLDEN=1 php tests/smoke.php`) as the reminder.
14. **Effort goes to Claude by version, not by name list** (1.14.0):
   `is_effort_claude()` is true for Opus 4.6–4.8, Sonnet 4.6 and any
   `claude-<family>-N` with N ≥ 5, so models released later get Effort and
   the scaled allowance. A direct call answered 400 whose message names
   `effort`/`output_config`/`fallbacks` is retried ONCE without them (the
   `$plain` flag, so a failed remember can't loop) and the model is
   remembered in `ogm_gpdm_ai_plain_models`; a batch can't be resubmitted
   from the check, so the model is remembered and the owner told to run it
   again (a 400 isn't billed). `effort_summary()` prints what the saved
   settings will send under the Effort row.
15. **Reader text size changes font-size only, of post text only** (1.15.0).
   Never `zoom` or `transform`: classic-editor posts put images inside
   paragraphs, and zoom would scale them and every ad. Only the text blocks
   directly inside `.entry-content` are sized, in `em`, so they grow from the
   post's own size: never `> *` or `div` (ad slots, share buttons and polls
   are divs), never headings. Text inside block wrappers (Group, Columns)
   keeps its size — accepted. A theme that sizes `p` itself larger than the
   post area would see Large come out smaller than intended; the readme
   gives the Manual-CSS line that restores it with `--gpdm-text-scale`. The
   reader's choice lives only in their browser and is applied by the head
   script, so cached pages stay identical for everyone. With the setting
   off, nothing new prints: not the stylesheet, not a byte of head script,
   not the buttons; the golden files are unchanged.

**Review fixes (1.13.3, 2026-11-17).** A four-lens review of 1.13.2 confirmed
ten bugs; each now has a regression test: the minifier emptying the sheet on
a long quoted string (invariant 10); `</style>` breakouts through a comment or
a nested tag (10); Undo keeping an imported API key on a site that had none
(1); a reply with an emoji lost on utf8mb3 tables while an older proposal was
shown as new (11); a live Max-effort call ruled dead and its late finish
closing the next run (§5: run ids); Cancel ignoring the provider's answer and
never deleting its copy (§5); a GP Premium merged header painted opaque, and
see-through header colors treated as light (§4b); pasted prose or a cut-off
selection accepted as a stylesheet (6); Refresh models without the no-cache
headers (§5); and switching provider keeping the other provider's model.

**Improvements (1.14.0, 2026-11-17).** Four of the review's improvement
ideas, chosen by the owner: broken layers closed off at their end and saved
with a warning rather than refused (invariant 12); 4-byte characters stored
as escapes on every site and every write checked (11); the installed version
recorded and an update notice of reader-visible changes, with a one-click
way back for the menu and no automatic setting change (13); and Effort by
Claude version with one retry when a model refuses it (14). Decisions:
conversion runs on every site (not only on utf8mb3 tables: an escape means
the same character to a browser, and detecting the charset per table would
add a query); "Provider default" still follows the newest Opus; no separate
setting was added for the 1.11.0 surface darkening (the notice points to a
Manual rule). While testing, three more gaps were closed: a top-level `;`
(the `};` typo) is reported like a stray `}`; Apply and Restore roll back
their first write when the second is refused; and the Effort summary avoided
"a 11-minute" by saying "a time limit of N minutes".

**Text size (1.15.0, 2026-11-27).** The owner asked for a way to let
readers enlarge post text, and chose: the GeneratePress menu bar next to the
toggle, three sizes, post text only. Built into this plugin because it
shares the toggle's no-flash head script, storage helpers and menu-bar
placement. Decisions: Normal, 115% and 130% (three sizes, as chosen; the
group stays 3 × 28 px in the menu bar); buttons only on single views other than the front
page (archives have no post text; front pages are usually built from
blocks); off by default with no `visible_changes()` entry, since nothing
changes until it's turned on. On the reference site the menu bar's items are
hidden on phones, so the buttons are too; `[gp_text_size]` in a hook
Element is the documented way to reach phones. Its menu bar is also nearly
full: on an offline copy of its header (saved HTML, its GP and child CSS,
scripts and images off), the group (about 100 px) pushes the menu bar onto
a second row at viewport widths 961–1079 px; below 961 its header layout
changes and everything fits again. Measured the same way, buttons shrunk
to the 24 px minimum still wrap it at 1045 px and below (1024 included), so
the 28 px targets stay. The readme gives a
Manual-CSS line that hides the menu-bar copy at chosen widths.

## 4b. GeneratePress surfaces + menu (1.11.0)

`OGM_GPDM_Palette::gp_surfaces_css()` is appended to the gp-chrome module's
CSS (`modules_css()`), so it rides Layer 3 and the bundle's module section.
`GP_SURFACES` maps GP color settings → GP's own selectors (inc/css-output.php)
→ token: top bar / header / menu bar / content boxes (inside-article,
comments-area, page-header, one-container .container, paging-navigation,
inside-page-header) / footer widgets / site-info → `var(--surface)`; dropdowns
(`.main-navigation ul ul`) → `var(--surface-2)`; plus the search modal's
`--gp-search-modal-bg/text-color`. A rule is printed only when the setting
(merged over `generate_get_color_defaults()`; `var(--slug)` resolved through
the Global Colors, var() fallbacks allowed) is LIGHT (luminance ≥ 0.5) and,
with the generated palette enabled, not a slug the palette redefines
(`palette_slugs()`). Gradients/unknown slugs/empty → untouched, and so is
any color with alpha below 1 (`alpha_below_one()`: rgba/hsla/`/ a` forms;
8-digit hex never parses) — painting a see-through header solid hides what's
behind it. The header selector is `.site-header:not(:where(.header-wrap
.site-header))`: GP Premium's "Merge with content" Header Element wraps the
header in `.header-wrap` and makes it transparent over the page hero, and
`:where()` keeps the rule at (0,2,1) so Manual CSS still overrides it (1.13.3). Each printed
rule also sets `color: var(--text)`. Why: plugin defaults on a vanilla GP site
left header/comments/footer white under light text (found by the contrast
check: 80 failures + 16 panels → 0 + 0). Caveat seen in E2E: once a site saves
`generate_settings` without GP's db-version marker GP switches to its LEGACY
2.x defaults (#222 footer, #3f3f3f dropdowns) — already dark, so left alone.
Menu (gp-chrome.css): no accent fill or borders by default (20 v1.0.3 pairs
waived in coverage.php); `.main-navigation`/`.menu-toggle` text `var(--text)`;
hover/focus/sfHover/current → `var(--text)` on `rgb(255 255 255 / 8%)`;
`html.gpdm-accent-nav` still paints `var(--dm-accent)`. GP link hovers that
outrank the framework's `a { color: var(--link) }` (.main-title, .entry-title,
.entry-meta, .site-info, .footer-widgets `a:hover/:focus`) → `var(--text)`.

## 4c. Export / Import (1.12.0)

`includes/class-ogm-gpdm-transfer.php` (`OGM_GPDM_Transfer`). Export =
admin-post `ogm_gpdm_export` (manage_options + nonce; `&keys=1` honored only
on single-site or for super admins) → JSON {plugin, format 1, version,
exported_at, site, includes_api_keys, settings (merged over defaults, minus
custom_css and — unless asked — the two key fields), manual_css,
generated_css, ai_css, ai_instructions}. NOT exported: model lists, AI
status/proposal/backup, the contrast check, CAPPED_KEY. Import = JS reads the
file → AJAX `ogm_gpdm_import_preview` → `parse()` (≤2 MB, plugin +
format check, known settings keys only, key fields dropped unless
includes_api_keys) → `diff()`/`preview_html()` (settings + modules now →
after, per-layer char counts, instructions, notes: keys kept/replaced, newer
exporting version, this site's Global Colors would generate a different
palette) → stashed in a per-user 15-min transient. `ogm_gpdm_import_apply`
applies the STASH (never a re-posted file): `snapshot()` → BACKUP_KEY
`ogm_gpdm_import_backup` (raw settings incl. keys + 3 layers + instructions),
then `write()`: input = defaults ∪ current ∪ file; modules merged (slugs the
file lacks keep this site's); key fields absent unless the file has a
non-empty key (absent → sanitize_settings keeps the stored key); manual_css →
custom_css (empty allowed); instructions via `ai_instructions`;
`sanitize_settings()` explicitly, then update_option; layers via sanitize_css;
`flush_settings_cache()`. JS reloads right after apply (a stale form + Save
Settings would revert it). `ogm_gpdm_import_undo` restores the snapshot (an
empty stored key → 'clear'; absent custom_css → '') and deletes the backup.

## 5. AI review flow

Run (AJAX `ogm_gpdm_ai_start`: cap + nonce + multisite super-admin gate + key
pre-flight) → stores owner instructions (`ogm_gpdm_ai_instructions`, ≤4000
chars, prefills next run) → status=running → `wp_schedule_single_event` +
`spawn_cron` → cron hook `ogm_gpdm_run_ai_review` executes
`OGM_GPDM_AI::run_review()`:

**Review mode (1.9.0)** — `ai_mode` setting: '' Automatic | direct | background.
`uses_background()`: Automatic = background when `host_caps_requests()` (WP
Engine: `is_wpe()` / `WPE_APIKEY` / `WpeCommon`; filter
`ogm_gpdm_ai_host_caps_requests`) or the learned flag `ogm_gpdm_ai_host_capped`
(set by `polled_status()` when a direct run died in phase `calling`; cleared by
a successful run in explicit Direct mode). Why: WPE ends requests at 60 s and
a High review takes ~4 min — the cron worker started, was killed mid-call, and
the old stale check blamed cron (greport, 2026-10-14).
Status carries `mode`, `phase` (queued → bundle → calling | submitted) +
`phase_at`, provider/model/effort, and for background `job {id, budget}` +
`checked`. `stale_reason()`: direct `calling` dies at phase_at +
effort_timeout + 60 → "host ended the request" (+ learn in Automatic) —
measured from phase_at ONLY (1.13.3: also requiring started + RUN_TIMEOUT
ruled a live Max call dead after a slow cron queue); queued/bundle at
RUN_TIMEOUT, and a queued run ruled dead has its cron event unscheduled; background `submitted` at BACKGROUND_TIMEOUT
(26 h). Background path: `submit_background()` POSTs an Anthropic batch of one
(`custom_id` gpdm-review, same params as direct minus `fallbacks` + beta
header — batches reject them) or an OpenAI Responses `background:true,
store:true` request; `check_job()` (page poll, throttled CHECK_INTERVAL 8 s;
cron `ogm_gpdm_check_ai_job` every 60 s, forced) polls → results JSONL /
response output → `store_proposal()` → `forget_job()` DELETEs the provider
copy. 408/409/429/5xx/network = retry with a note; other 4xx = error.
**Run ids (1.13.3).** `set_status('running')` gives each run a random `run`
id (kept when the run closes) and `handle_ai_start` passes it as the cron
event's argument. `run_ai_review_cron( $run_id )` first `claim_run()`s: the
status must be that run, still `running`, phase `queued`, not stale — else no
provider call (an event scheduled before 1.13.3 has no id and takes the
queued run). `run_review()` re-checks after the bundle, before any paid call.
After the call, the outcome is written only if `owns_status( $run )`: a late
finish never closes a newer run (it dropped that run's batch id, so the batch
was never collected or deleted). The proposal itself is still stored.
`cancel_job()` (AJAX `ogm_gpdm_ai_cancel`) cancels background jobs only, and
the provider's answer counts: WP_Error or non-2xx (409 excepted) → error,
run unchanged. OpenAI → `forget_job()` + run closed. Anthropic deletes a
batch only once it has ended → status keeps `job`, gains `canceling: 1` and a
note; `check_job()` closes the run and `forget_job()`s when the ended batch
reports `canceled` (or stores the proposal if it had already finished). The
status AJAX returns `canceling` so the page drops its Cancel link and keeps
polling.
Every `wp_ajax_` handler sends `X-Accel-Expires: 0` via `no_proxy_cache()`
and every admin-ajax POST carries a JS cache-buster `t` (WordKeeper caches
admin-ajax POSTs by URL+body; `tests/unit.php` checks both mechanically —
Refresh models lacked them until 1.13.3).

**Contrast check (1.10.0)** — `assets/admin/gp-dark-mode-audit.js` (engine,
`window.OGM_GPDM_AUDIT.run(pages)`) + `includes/class-ogm-gpdm-audit.php`
(`OGM_GPDM_Audit`). Pages: `pages()` = home, latest post, a page (not front /
posts page), top category, `?s=the`, a 404 URL; filter `ogm_gpdm_audit_urls`;
own host only. Per page: `fetch(credentials:'omit')` (retry same-origin on
401/403) → DOMParser strips script/noscript/iframe/object/embed/meta
http-equiv/#wpadminbar, converts `media=print onload` and `preload as=style`
to plain stylesheets, adds `<base>` + a no-transitions style → `srcdoc` in an
iframe with `sandbox="allow-same-origin"` (NO allow-scripts: no ads, analytics,
pixels; parent can still read it). Measure: text nodes' parents + form fields;
fg composited over the background walked up the ancestors (stops at a
background-image → `over_image`); canvas white unless color-scheme is dark-only;
WCAG 4.5 / 3 (≥24px or ≥18.66px bold). Light pass first (`also_light` marks
elements failing there too), then dark. Light panels: own bg alpha ≥ .5,
luminance ≥ .45, area ≥ 12,000px², outermost only. Hover/focus: every
same-origin rule using :hover/:focus(-visible|-within) gets a twin with
`.gpdm-force-<state>` inserted right after it (same specificity + source
order); the class goes on the element (+ ancestors for hover). AJAX
`ogm_gpdm_audit_save` → `save_from_json()` rebuilds every field (own-host URLs,
#rrggbb, clamped numbers, ≤60 failures / 20 panels per page) → option
`ogm_gpdm_audit` (no autoload). Bundle section 6 = `to_markdown()`; the user
prompt adds "MEASURED PROBLEMS" when section 6 is present. The Run AI Review
click re-measures unless the stored check is < 5 min old. Live-verified on a
fixture site: e.g. #444 on #0f0f12 = 1.96:1, a hover-only #222 failure, a
both-modes #777 (also_light), async CSS applied, script-injected text and
noscript pixel never loaded.
**Form-field borders (1.13.0, WCAG 1.4.11)** — `fieldElements()`: text-like
inputs (not hidden/submit/button/reset/image/checkbox/radio/range/color/file),
`select`, `textarea`; ≤300 per page. `measureField()`: surround =
`backgroundOf(parent)`, field = `backgroundOf(el)`; each visible border side
(width ≥ .5px, style not none/hidden, alpha > 0) is composited over the field
(background-clip border-box) or the surround and measured against both; the
side with the best lower ratio wins. A field fails when that lower ratio AND
the fill-vs-surround ratio are both under 3 (a field identified by its fill
passes; borderless fields aren't counted). Light pass sets `also_light`; dark
pass at rest; then, when state twins exist, each field is re-measured with
`.gpdm-force-focus` and a `focus` row is added only when focus changes the
border or field color and it fails. Page keys: `fields_checked`,
`field_total`, `field_light_total`, `fields` (≤30 rows: selector; sample =
placeholder / aria-label / name / tag, never the value; border, field, bg,
ratio_field, ratio_bg, count, state normal|focus, also_light, over_image).
`save_from_json()` keeps them only when `fields_checked` is present and
recomputes `ratio` as the lower of the two. A check stored before 1.13.0 has
none: `totals()['fields_measured']` is false, and the Markdown and AI-tab
summary say "not measured" (never 0). Markdown: "Dark-mode form-field borders
under 3:1, worst first" after the text failures. The bundle contract and the
MEASURED PROBLEMS prompt name field borders and `--field-border`; the Chrome
prompt carries the rows via `to_markdown()`. `tests/browser.php` runs the
engine in headless Chrome on `tests/fixtures/audit/fields.html`.
**Claude in Chrome panel** — `OGM_GPDM_Audit::chrome_prompt()` (site, stack,
Global Colors, layer contract, pages at 1280 + 390px, method incl. live
`<style id="gpdm-trial">` testing, the measured problems, current AI + Manual
CSS, deliverable = one ```css block) + paste box → AJAX `ogm_gpdm_ai_paste` →
`OGM_GPDM_AI::store_pasted_proposal()` (bare CSS gets fenced) → the normal
proposal diff/Apply/backup flow (provider "Pasted", model "Claude in Chrome").

1. Assemble the AI Context Bundle (`OGM_GPDM_Bundle`, section 6).
2. Prompt: system = role + output contract (deliverable replaces Layer 4a;
   Layer 4b is read-only context that always wins); user = task + owner
   instructions (top priority) + bundle.
3. Provider call: Anthropic Messages API (default `claude-opus-5-5`, after a
   refresh the newest cached `claude-opus-*`; effort + fallbacks only for
   `is_effort_claude()` ids — 5 family incl. Haiku 5.5, Opus 4.6–4.8, Sonnet 4.6;
   server-side refusal fallbacks beta, effort from the Effort setting via
   `effort_for()`, `ogm_gpdm_ai_effort` filter) or OpenAI chat completions
   (default `gpt-6.1-sol`, after a refresh the ranked cache's top;
   reasoning_effort likewise). Seed lists (`seed_models()`, pre-refresh) =
   each provider's current lineup, default first; OpenAI's seed must stay in
   `rank_openai_models()` order (unit-tested). **Reply allowance scales with
   effort** (`max_tokens()`, 1.7.1): low/none 16000, medium 32000, high 48000,
   xhigh/max 64000; filter `ogm_gpdm_ai_max_tokens( $tokens, $provider,
   $model, $effort )`, clamped 4000–128000. Why: reasoning models count
   thinking against it and Opus 5.5 always thinks — a fixed 16000 ran out at
   High before any CSS (AFS, 2026-10-14: 16k in 157 s). `effort_timeout()`
   (240/420/660/840 s) keeps every allowance spendable at ~100 tok/s inside
   RUN_TIMEOUT 900. Refusals, truncation (`truncated_error()`: names the
   allowance, suggests a lower Effort) and transport timeouts
   (`transport_error()`: "N-minute limit") are surfaced as errors.
4. `extract_css`: largest fenced CSS block wins; prose before it = notes;
   unfenced pure CSS accepted only when NO fence appears anywhere.
5. Proposal stored (`ogm_gpdm_ai_proposal`) → page polls
   (`ogm_gpdm_ai_status` AJAX) → diff vs current AI stylesheet →
   Apply / Discard / Swap-restore (admin-post, fixed-code redirects).

Model dropdowns: per-provider seed lists; "Refresh models" AJAX pulls
`/v1/models`, filters chat-capable families, ranks most-capable-first
(fable > opus > sonnet > haiku; o-series/gpt scoring), collapses dated
snapshots, caps at 12, caches in `ogm_gpdm_ai_models`. A model id belongs
to one provider: the provider dropdown remembers the model picked under each
and gives the newly shown provider its own (else its default), and
`sanitize_settings()` drops a `claude-` id saved under OpenAI or a
`gpt-`/`chatgpt-`/o-series id under Anthropic (1.13.3).

## 6. AI Context Bundle

One Markdown export (settings-page download + review-prompt payload):
site meta; GP Global Colors + color settings from the DB; plugin settings
(API keys REDACTED) + all five layers labeled with their roles; child
`style.css` (reduced to color-relevant rules by a quote-aware, resync-on-
malformed CSS parser); `functions.php` verbatim with best-effort secret
redaction; Customizer CSS; a rendered capture of the homepage + latest post
(inline styles + same-origin wp-content sheets, deduped, 25s network budget,
URLs filterable via `ogm_gpdm_bundle_urls`). Fences auto-lengthen past any
backtick run in content. The "How to use" preamble is the machine-readable
contract; it must stay truthful to the code (e.g. it flags when Additional
CSS output is disabled and when GP is not the active theme).

## 7. Migrations (`maybe_upgrade`, plugins_loaded, one-time each)

- pre-1.2 (no `modules` key): never-saved installs → ALL modules on (output ≡
  old seed, coverage-proven); saved installs → ALL modules off (their saved
  CSS is the complete old world). Pixel-identical either way.
- pre-1.4.2 (`ai_api_key` present): key moves to the provider it was saved
  for; legacy field removed.
- pre-1.5 (no `enable_ai_css`): flag added; `custom_css` stays as Manual
  (4b) untouched; stale old-semantics proposal/backup options deleted.
- every request (1.14.0): `note_version()` compares `ogm_gpdm_version` with
  `OGM_GPDM_VERSION` and, after an update, queues the update notice; it
  never changes a setting (invariant 13).

## 8. Settings UI (1.5.0)

Tabbed, one tab per layer in cascade order + Settings:
**Shipped | Generated | AI | Manual | Settings** — all panels inside ONE form
(hidden tabs still submit; single Save button), hash-driven JS tabs. The
review-instructions textarea deliberately has NO name attribute (it travels
only with the AJAX start, never through the settings form). Completion never
auto-reloads (it would destroy unsaved form edits) — it offers a link.

**Brand (1.13.2).** "Velvet Moon" kit (master in
`~/gpdarkmode-site/brand/GP-Dark-Mode-Brand-Kit/`, compact copies from its
`make-assets.mjs`). The header's h1 is the horizontal logo,
`assets/img/logo.svg` at 260 × 36 (the kit's minimum is 240 px wide; lettering
outlined, so no web font), alt "GP Dark Mode", tagline kept. Admin colours
are custom properties on `.ogm-gpdm-screen`: plum `#492743` (buttons, focus,
active tab), twilight `#795077` (small accent text, links, the on-dot),
lavender `#AB83BD` (rules and the active tab's top edge only; 3.1:1 on white,
never text), pale lilac `#F3E7F6` (tints), night `#302033` (hovers and the
progress bar's fill). Success notes stay WordPress green `#008a20`; the
Danger Zone stays red. Admin only: the front-end toggle and tokens are the
site's, untouched by the brand.

## 9. Testing

`tests/run.sh` — plain PHP CLI, no WordPress install:

- `unit.php` — pure functions: CSS extractor (incl. malformed-input resync),
  secret redaction, palette color math + ramp derivation, model ranking,
  AI response parsing, framework light-inertness guards, form-field border
  contrast (1.12.2: token ratios, pre-1.12.2 palette surfaces at every hue,
  exclusions, specificity, no focus/outline rules, CF7 module, generator;
  1.13.1: the site-wide selectors against GP's own field and :focus rules,
  and GP's default colors under the generated palette).
- `coverage.php` — the 341-pair decomposition proof.
- `smoke.php` — end-to-end under a stubbed WP: bundle assembly, five-layer
  cascade order, migrations, AI pipeline (both providers, refusal,
  truncation, missing key), apply/restore on the AI layer with Manual
  untouched, status lifecycle, key semantics, the contrast-check report
  (1.13.0: field-border validation, totals, ranking, Markdown, AI-tab
  summary, and checks stored before field borders were measured).
- `browser.php` (1.13.0, optional) — the contrast-check engine in headless
  Chrome against `tests/fixtures/audit/fields.html` via `harness.html`,
  served by `php -S`. 1.13.1 adds `gp-outside.html`: the real framework
  stylesheet, GP's field rules and the generated palette for GP's default
  colors, with fields in the header, content and footer. Skipped when no
  Chrome/Chromium is found (`CHROME=/path` picks one). 1.14.0 adds
  `tests/fixtures/balance/containment.php`: 16 kinds of broken layer, each
  in its own `<style>` followed by a marker rule, printed raw (the control:
  each must swallow the marker), closed, minified and minified + closed.
  1.15.0 adds `tests/fixtures/text-size/harness.html`, which loads
  `page.php` (the plugin's own head script, inline stylesheet and buttons,
  with theme rules copied from the reference site printed after them) once
  per scenario: new reader, each click, the dark toggle, a saved size
  applied before `<body>`, cookie only, a junk value, and localStorage
  refusing writes. It measures computed font sizes (post text 18 → 20.7 →
  23.4 px; headings, the ad slot, share buttons, block-wrapper text and
  images unchanged), storage, `aria-pressed` in both menu-bar copies, and
  the buttons' paint against the theme's `button` rules.
- Text size (1.15.0): `unit.php` parses `text-size.css` (one font-size
  rule, only under a chosen size, selectors above (0,2,2), the scaled
  element list, no zoom, button rules above (0,1,1)); `smoke.php` checks
  off = nothing printed, on = only the stylesheet added to the printed CSS,
  the head script, the menu-bar placement and priority, singular / front
  page / filter, the script enqueue, both shortcodes, the non-GP path and
  export/import (an older file keeps the site's value).
- Golden output (1.14.0, in `smoke.php`): `tests/golden-scenarios.php`
  defines two frozen sites (GeneratePress with gp-chrome and revcontent;
  non-GP with every module, the palette and the accent menu), and the
  printed CSS must equal `tests/fixtures/golden-{gp,plain}.css`. After a
  deliberate change: add a `visible_changes()` entry, then
  `UPDATE_GOLDEN=1 php tests/smoke.php`.

Every confirmed finding from an adversarial review round gets a regression
test named for it. The optional child-theme reference fixture at
`~/Desktop/dark-mode/` deepens two suites when present.

## 10. File map

```
gp-dark-mode.php                     Main class (settings, layers, tabs UI, handlers)
includes/class-ogm-gpdm-bundle.php   AI Context Bundle assembler
includes/class-ogm-gpdm-palette.php  Layer-2 generated palette (color math)
includes/class-ogm-gpdm-ai.php       BYOK AI review (providers, models, proposal lifecycle)
includes/class-ogm-gpdm-css.php      Minifier, completeness + balance walker (close_open)
includes/class-ogm-gpdm-audit.php    Contrast check: stored results, report, Chrome prompt
includes/class-ogm-gpdm-transfer.php Export / Import / Undo
assets/css/gp-dark-mode.css          Layer 1 framework
assets/css/modules/*.css             Layer 3 integration modules
assets/css/text-size.css             Reader text size (1.15.0; printed only when on)
tests/fixtures/theme-manual-css.css    reference-site residue (fixture, not shipped)
assets/js/dark-mode-toggle.js        Front-end toggle + text size buttons behavior
blocks/toggle/                       Dark Mode Toggle block (block.json, index.js, index.asset.php, editor.css)
assets/admin/gp-dark-mode-admin.*    Settings-page CSS/JS (tabs, models, review polling)
assets/img/logo.svg                  Settings-page header logo (brand kit, compacted)
tests/                               run.sh + unit/coverage/smoke/browser + fixtures (fixtures/audit: contrast-check page + harness;
                                     fixtures/balance: containment page; fixtures/text-size: post page + harness;
                                     golden-scenarios.php + fixtures/golden-*.css)
uninstall.php                        Full cleanup, multisite-aware
```
