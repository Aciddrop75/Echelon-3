# Echelon themes

A theme changes how Echelon looks: colours, corner roundness, font, and optionally your own
CSS and logo. Themes work with the Light / Dark / System switch, so every theme has a light
and a dark version.

There are two ways to make one.

## 1. In the browser (no files)

Open **Appearance** in the menu.

* **Pick a theme** from the gallery. *Use this theme* changes it only for you. Administrators with the
  *manage_settings* permission also get *Make site default* (what everybody sees until they pick their own).
* **Custom theme**: choose the five colours for light and dark, the corner radius and the font. The
  preview changes as you click. Echelon works out the rest of the palette (hover colours, borders,
  soft backgrounds) and warns you if the text would be hard to read.
* **Export** gives you a `theme.json` you can keep, share, or drop into a folder (see below).
  **Import** reads one back in.

The custom theme is kept in the database, so it survives upgrades.

## 2. As a folder (to share a theme, or to add CSS and a logo)

1. Copy the folder `themes/_template` and rename the copy. The folder name is the theme's id:
   lower-case letters, digits, `-` and `_`, starting with a letter or digit, at most 32 long
   (`my-dark-blue` is fine). Names starting with `_` or `.` are ignored, and `custom` is reserved.
2. Edit `theme.json` in your folder.
3. Open **Appearance**. The theme is in the gallery. If something is wrong with it (bad colour,
   missing file) the page lists the problem under the gallery.

### theme.json

```json
{
  "name": "My Theme",
  "author": "Your name",
  "version": "1.0",
  "description": "One line shown on the Appearance page.",
  "light": { "accent": "#1971c2", "bg": "#eff3f9", "card": "#ffffff", "text": "#14202f", "sidebar": "#0e1b2e" },
  "dark":  { "accent": "#4dabf7", "bg": "#0a1118", "card": "#111a26", "text": "#e2e9f3", "sidebar": "#070d14" },
  "radius": 10,
  "font": "system",
  "css": false,
  "logo": false
}
```

| Field | Meaning |
|---|---|
| `light`, `dark` | Five colours each, written `#rrggbb`. `accent` = buttons, links and highlights; `bg` = page background; `card` = panels and tables; `text` = text; `sidebar` = the left menu. A colour you leave out falls back to the Echelon colour. |
| `radius` | Corner roundness in pixels, 0 to 24. |
| `font` | `system` (default), `humanist`, `rounded`, `serif` or `mono`. These are fonts already on the visitor's device, so nothing is downloaded. |
| `css` | `true` loads `theme.css` from your folder after Echelon's own styles. |
| `logo` | `true` shows `logo.png` from your folder in the sidebar and on the sign-in page instead of the Echelon globe. (A logo an administrator uploads under **Appearance > Your logo** is used instead, for every theme.) |
| `name`, `author`, `version`, `description` | Shown on the Appearance page. Plain text only (tags are removed). |

### theme.css (optional)

Only needed when colours, radius and font are not enough. Everything on the page reads its colours
from CSS variables, so the simplest changes are variable overrides. Start every rule with your
theme's selector so it cannot affect other themes:

```css
html[data-skin="my-theme"] { --shadow: none; }
html[data-skin="my-theme"][data-theme="dark"] .card { border-color: var(--accent-line); }
```

(replace `my-theme` with your folder name). Useful variables: `--accent`, `--accent-soft`, `--bg`,
`--card`, `--text`, `--muted`, `--line`, `--ink` (sidebar), `--radius`, `--font`.
`themes/_template/theme.css` has the same notes.

### logo.png (optional)

A PNG with a transparent background that looks right on the dark sidebar, around 40 px high works well.

## Installing a theme someone gave you

Unzip it so you have `echelon/themes/<theme-name>/theme.json`, then open **Appearance**.
Upgrades with the installer keep every theme folder you added. If you upgrade by hand, copy your own
folders under `themes/` back afterwards.

**Only install themes from people you trust.** The colours, radius, font and logo are validated and
cannot run code, but a `theme.css` can change what the page looks like in any way it likes
(for example make a button look like another one), so read it before you use it.

## Removing a theme

Delete its folder. Anyone who had picked it falls back to the site default.
The custom theme is removed with *Delete the custom theme* on the Appearance page.
