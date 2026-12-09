# Echelon 3 - what is new

*Echelon 3 upgrades by Aciddrop ([@Aciddrop75](https://github.com/Aciddrop75)), built on Echelon 2 by miltann, dkman123 and contributors.*

## Releases
* **v3.2.1** - one fix: in Map Config, *Write file* now checks the map names in the mapcycle text against Map Config (issue #8). A name Map Config does not know (a typo, or a map that was removed) opens a popup listing it, and the file is written only if you choose *Write anyway*. Maps in `{ }` blocks and comment lines are not checked, and a blacklisted map is still refused. The version number changed, so browsers load the new scripts straight away. The database is unchanged (schema version stays 3.2); the guides are updated for 3.2.1.
* **v3.2** - security hardening and clean-up (details under "Security hardening in v3.2" below), and new install and update guides with screenshots (`docs/INSTALL.md`, `docs/UPDATE.md`, also as PDF). The database upgrade script must be run once (the installer does it); the schema version is now 3.2. After upgrading, passwords are upgraded to bcrypt as people sign in; read the note about going back in `docs/UPDATE.md`.
* **v3.1** - the *Allow registration* switch (contributed by ForeverNight), the GNU GPL v3 licence, and Map Config: a damaged map file can be replaced after a prompt, a `.pk3` whose file name differs from its map no longer makes a second entry, a map blacklist, TGA pictures, and room for 500 characters of custom game types (details under "Damaged map files, renamed files, blacklist, TGA" below). The database upgrade script must be run once (the installer does it); the schema version is now 3.1.
* **v3.0** - the first Echelon 3 release.

**Requires:** PHP 8.1 or newer (tested on 8.3) with `mysqli`, `gd` and `zip` (map pictures), `fileinfo`, and `curl` or `allow_url_fopen` (GeoLite2 download); MySQL 5.7+/MariaDB 10.3+.

## Installing
Use the installer: `installer/install.sh` on Linux (backs up files and database, installs cleanly, keeps your settings, rolls back if it fails; `installer/revert.sh` goes back), or follow Part B of the guides by hand on Windows. The guides, with screenshots and links, are `docs/INSTALL.md` (new install) and `docs/UPDATE.md` (upgrade), each also as a PDF. Your old `inc/config.php` keeps working as it is. Database changes live in one script that is safe to run again: `installer/sql/echelon-upgrade.sql` (it replaces the old `echelon-2.3.x-*.sql` files, which are kept in `installer/sql/legacy/`; those hard-coded the database name `echelon`). The B3 `mapconfig` table is used exactly as before.

Optional constants for `inc/config.php` are listed in `inc/config_sample.php` (`ECH_DEBUG`, `ECH_LOG`, `B3_DB_CHARSET`, `MAP_PK3_DIR` as a fallback, `ECH_UPDATE_URL`).

## Version and update notice
The version number now lives in the code (`ECH_VERSION` in `inc/defaults.php`), so an upgrade can never leave an old number in your config. The "not the latest version" notice is off unless you set `ECH_UPDATE_URL` to a text file holding the newest version (the old check pointed at the Echelon 2 repository and always complained).

## Installer fixes
The browser installer's form never submitted (it looked for `t=install` in POST data but sends it in the address); fixed. It also refuses to run again on a site that is already installed, and the upgrade installer does not leave the `install/` folder behind. An IIS `web.config` is included next to the Apache `.htaccess` files.

## Security hardening in v3.2
- **Sign-in**: passwords are stored as bcrypt. Old SHA-256 hashes keep working and are upgraded the first time their owner signs in. Failed sign-ins are counted per address in the new table `ech_login_fail` (8 in 15 minutes pauses that address). The session id is renewed on sign-in, and an unknown user name takes as long as a wrong password.
- **Visitor address**: it no longer comes from headers the visitor can write. `X-Forwarded-For` is read only from a trusted proxy; set `ECH_TRUSTED_PROXIES` when Cloudflare or another public proxy sits in front. `ECH_BASE_URL` pins the address used in e-mailed links.
- **Admin password reset**: it creates a random password and shows it once (it used to set a fixed, publicly known one).
- **Permissions**: nobody can give an account, a new user or a group more permissions than they hold, change their own group, delete themselves, or edit or delete a more powerful user. *Add group* checks its form token again.
- **Registration and password reset**: password rules are checked on the server, `&`, `<`, `>` and quotes in passwords are kept exactly as typed, a refused reset is no longer reported as success, and keys and reset links come from `random_bytes`.
- **Web installer**: values are written to `inc/config.php` inside single quotes (a database password such as `{${...}}` could run code), `config.php` is no longer world-writable (0640), the admin password is stored as bcrypt, and the page after the install now shows the admin login (it used to be replaced by an error-styled message). Linux installer: `--check` no longer asks questions.
- **Clean-up**: unused PHP functions and stale JavaScript removed (ESLint is warning-free), undefined-variable warnings in `login.php` fixed, typos fixed ("Site Administration", the install e-mail text).

## What changed
- **PHP 8.1+**: mysqli exceptions handled, undefined variable/key warnings fixed, removed functions replaced, null-to-string deprecations fixed. Errors go to `lib/log.txt` (rotated at 1 MB); set `ECH_DEBUG` to true to see them on screen.
- **New interface**: dark sidebar navigation, top bar with client search, dashboard home page, consistent cards and tables, responsive down to phones. Bootstrap, jQuery and Font Awesome are bundled (`vendor/`), so no CDN is needed.
- **Map Config**: a tile board. Click a picture to edit that map; `+` on a tile adds it to the mapcycle builder at the bottom. Sort by name, game type (grouped), or how long since the map was in the cycle. Filter by one or more game types (match any/all) and search by name or start message. Filters are kept in the page URL.
- **Map editor**: general info, game type picker, rules, history, picture upload by drag and drop, duplicate and delete.
- **Speed and memory**: no per-query file logging, page counts use `COUNT(*)` instead of loading every row, the update check is cached for 12 hours with a 3 second timeout, the world map no longer loads up to 25,000 IPs, map pictures are resized on upload (with a memory guard for huge images) and loaded lazily.
- **Security**: search queries use bound parameters, output is escaped (player names were an XSS risk), tokens use a secure random source, map and mapcycle actions require a CSRF token, uploads are validated by content, `.htaccess` blocks logs and internal folders.

## Every map in your game files is listed
Map Config used to show only the maps already saved in its table, so a game folder with 242 maps could show 105. Echelon now reads the map files (`.pk3`) in your game files folders and lists every map it finds: maps not in Map Config yet are marked **NOT ADDED** (click one to add it with its name and game types filled in, or use **Add them to Map Config** to add all of them at once, with their pictures). The **Show** menu limits the board to maps in Map Config or maps only found in the game files.
Game types are read from the `.arena` files (`scripts/*.arena` inside the `.pk3` files, and loose in `<game folder>/scripts`; later files override earlier ones, as in the game). If a map has no `.arena` entry, a readme line such as `Gametypes: CTF, TS` inside a one-map `.pk3` is used. A map with neither is **still listed**, under "No game type set". **Fill in game types** sets the types of Map Config maps that have none, and the map editor has a **Read from .arena file** button. Results are cached in `lib/map-index.json` (rebuilt when a `.pk3` changes).

## Download missing maps
Maps in Map Config that have no `.pk3` in any of your game folders are marked **NO FILE** (and a map that only some folders lack shows how many), and a banner offers **Download missing maps** (see "Several game folders" below); each map's page has a **Download this map** button. Echelon fetches `<map>.pk3` from the download sites you enter under **Settings > Maps & World Map > Map downloads** (an address with `{map}` in it, such as `https://fastdl.example.com/q3ut4/{map}.pk3`, one per line, tried in order) and saves it in the game files folder, then takes the map's picture from it if it has none. Safeguards: only maps listed in Map Config; only http(s); addresses that point at the web server itself or a private network are refused unless you tick *Allow addresses on my own network*; redirects are checked step by step; a size limit (default 200 MB); the file must be a zip that really contains `maps/<name>.bsp`; a good file that is already there is never overwritten (a damaged one can be replaced after you agree, see "Damaged map files, renamed files, blacklist, TGA" below). The web server user needs write access to the game files folder and PHP needs `curl` and `zip`. Which maps count as missing is decided from the `.pk3` files in your game files folders (the result is cached in `lib/map-index.json`), so list the folder with the game's own maps as well as the one for downloaded maps.

## Damaged map files, renamed files, blacklist, TGA
Five changes to Map Config and the map downloads. The upgrade script (`installer/sql/echelon-upgrade.sql`, or the installer) adds what they need to the database and is safe to run again; if it was not run, Echelon creates the new table and widens the setting by itself the first time they are needed.

**Replace a damaged map file (with a prompt).** A `.pk3` that is empty, cut off, not a readable zip, or a zip with no `maps/<name>.bsp` inside used to make **Download** fail with "file is already there". Echelon now looks inside the file that is in the way and, when it does not hold the map, shows a popup that names each file, says what is wrong with it and asks **Overwrite and download**. *Cancel* changes nothing. The new file is downloaded and checked first, then moved over the old one, so a failed download never destroys anything. A file that is damaged in one game folder is replaced there only; a good file in another folder is left alone. A file that holds *other* maps (a pack) is kept next to the new one as `<name>.pk3.bak`. This works from the map's page and from **Download missing maps** (the popup comes once, after the rest has been downloaded, and lists every file). On Windows a running game server can keep a file locked; if the replace fails the page says so: stop the server and try again.

**A `.pk3` whose file name is not the map's name.** `ut4_foo_v2.pk3` that holds `maps/ut4_foo.bsp` used to give two entries: `ut4_foo` (works) and `ut4_foo_v2` (NO FILE). Echelon now knows the file name stands for the map inside: the entry named after the file no longer says NO FILE, **Add them to Map Config** and the NOT ADDED list do not create the second entry, a new entry named after the file takes its game types and picture from the map inside, and the map's page explains which name the game uses in a mapcycle and offers to delete the extra entry. A download whose file holds exactly one map is accepted under the name asked for and the page tells you the real name; a file holding several other maps is refused.

**Map blacklist.** **Settings > Maps & World Map > 3. Map blacklist** takes one map per line (the name of its `.bsp`, not case sensitive; `*` and `?` match several maps, for example `ut4_oldpack_*`; text after `#` is a note for you). A blacklisted map cannot be added to Map Config (by hand, by renaming, by duplicating, or by **Add them to Map Config**), cannot be downloaded (not even when it is inside a pack that was downloaded), and cannot be written into a mapcycle: each of these shows a popup, *This map is blacklisted on the server(s).*, and nothing is changed. It is enforced on the server, not only in the page. Maps that are already in Map Config or your game files are not removed: they get a **BLACKLISTED** mark (and cannot be added to the mapcycle builder) so you can delete them yourself; they are left out of the missing-maps count. Up to 500 entries. The list is stored in the new table `ech_map_blacklist`.

**TGA pictures.** Map pictures can be `.tga` (Targa) files as well as JPEG, PNG, GIF and WebP: upload one in the map editor (up to 16 MB), and the level shots inside `.pk3` files that are `.tga` are used by **Extract from map files** and the automatic picture. Uncompressed and run-length compressed files, 8-bit grey or colour-mapped, 16, 24 and 32 bit, either row order. A damaged or unsupported TGA gives a plain message instead of a broken picture. The pictures are converted to the same JPEG/PNG/WebP/GIF format as before, so nothing else changes, and this works without any PHP extension beyond `gd`. (Echelon has no 3D model view, so the TGA support covers every place that takes a picture.)

**Custom game types: 255 to 500 characters.** The `mc_custom_types` setting (the list of your own game types) now holds 500 characters instead of 255. The upgrade script widens the column of the `ech_config` table; if the upgrade has not been run, Echelon widens it itself on the first save that needs the room, and if the database user is not allowed to alter tables it tells you to run the upgrade.

## Gear calculator
The map editor's Gear field now has a calculator: tick what players may use (sidearms, weapons, grenades, items) and the `g_gear` value is filled in; typing letters ticks the boxes; presets for *Allow everything*, *Pistols only* and *Snipers only*. `g_gear` holds the letters of what is **not** allowed, and `0` means everything is allowed. The letters are the Urban Terror 4.2 set; newer 4.3 items (FR-F1, P90, Magnum, Benelli) are not in the calculator yet, but letters it does not know are kept as typed.

## Mapcycle files: browse, link, write
Map Config now reads and writes the real mapcycle file of your game server. Under **Settings > Maps & World Map > Mapcycle files**, pick the file for each game type (or one for *All game types*) with a folder browser that looks at the server's own disk. Echelon makes a symbolic link to it in its `mapcycle/` folder (`mapcycle/ctf.txt -> /home/urt/.q3a/q3ut4/mapcycle_ctf.txt`) and reads and writes through the link, so the real file is rewritten in place and stays where the game server expects it. In Map Config, the mapcycle drawer has a **File** selector; *Load current* and *Write file* use the chosen one. A file with Windows (CRLF) line endings keeps them, the previous text is kept in `mapcycle/<type>.previous`, and a write is read back to make sure it landed. The link is always required: if it cannot be made, the page says why and how to fix it (folder permissions, `disable_functions`, or the Windows symbolic-link right) instead of quietly saving a path. Locations saved by an earlier build keep working until you choose the file again. Only `.txt` and `.cfg` files outside Echelon's own folder can be chosen, and only users with the *manage_settings* permission can choose them. The web server user needs write access to the real file; the page tells you when it does not. The upgrade installer keeps your `mapcycle/` links. This replaces the single Mapcycle File of Server Settings for writing (that file is still used for *All game types* until you choose another).


## Switch registration off
*Contributed by [ForeverNight](https://github.com/ForeverNight) (pull request #3).*

Under **Settings > Echelon Settings > Security Settings**, the **Allow registration** switch controls whether new accounts can be created. It is **on by default** (unchanged behaviour). Turn it **off** to freeze the user list: the *Register* link disappears from the login page and both the registration page and the account-setup step refuse to run, so **even a registration key an admin has already e-mailed will not work** until you switch it back on. Users who already have an account can always sign in. When you create a registration key while the switch is off, the page reminds you that the key cannot be used yet. The setting is stored in the settings table (`allow_registration`). The database upgrade adds it with the default of on and never overrides a saved value; if the row is missing (an upgrade that was not run), saving Settings creates it.

## Custom game types
Does your server run a mod or a game type Echelon does not list (Instagib CTF, a Gun Game with your own rules)? Under **Settings > Maps & World Map > Mapcycle files**, use **Add your own game type**: give it a name (the short code is made from it and can be changed before you add it). The new game type gets its own mapcycle row, so you can choose its real mapcycle file like any other (the link is `mapcycle/<code>.txt`), and it appears in Map Config as a game type: in the filter, on the tiles, and as a tick box in the map editor. Rename it with the pencil, or delete it with the bin: deleting removes only its link in `mapcycle/`, never your real mapcycle file or the game types already ticked on your maps. Codes are lower-case letters, digits and underscores, start with a letter and are at most 12 long; built-in codes (`ctf`, `ts`, ...) and the reserved names `default`, `none`, `all`, `any`, `other` and `custom` cannot be used. Up to 24 custom game types are kept, as many as fit in the 500 characters of the `mc_custom_types` setting (it was 255 before; the upgrade script widens it, and Echelon widens it by itself the first time a list needs the room). Over the limit, the page says so and nothing is saved. Only users with the *manage_settings* permission can add, rename or delete them.

## Original logo
The original Echelon globe logo (`images/logo.png`) and `favicon.ico` are back in the sidebar, on the sign-in page and in the browser tab; the replacement logo is gone.

## Light, Dark and System theme
A three-way switch (sun / moon / monitor) sits in the top bar on every page, including the login and public ban list pages. **System** follows the device and changes live when the device switches between light and dark; **Light** and **Dark** pin the choice. The choice is remembered per browser (`ech-theme` in localStorage) and applied before the page paints, so there is no flash. All colours are CSS variables (`css/echelon.css`), so a dark palette is one block (`html[data-theme="dark"]`); the Bootstrap pieces, client details page and the Leaflet map controls are covered too. The sidebar is dark in both themes. Map tile styles are chosen separately under Maps & World Map.

## World Map: styles and automatic updates
* **Map styles**: Standard, Humanitarian, Topographic and Satellite (all with their required credits), plus a **Custom** tile server address (MapTiler, Thunderforest, Stadia, your own...). Administrators choose the default under Settings > Maps & World Map; visitors can switch on the map itself (remembered per browser) unless that is switched off.
* **Database updates**: *Keep the database up to date automatically* refreshes the GeoLite2 database in the background when an administrator opens the World Map and it is more than 3 days old (a failed try waits 12 hours). Or run `cron/update-geolite2.php` from cron / Task Scheduler (`--force` always downloads). Only one update runs at a time.

## Map pictures
Every map file (`.pk3`) contains the picture the game shows on its map screen (`levelshots/<mapname>.jpg` or `.tga`). Echelon takes these automatically:
- **Game folders**: add them in **Settings > Maps & World Map**, section 1 (or in the box that appears on the Map Config page when no folder is found). Echelon lists running game servers and the usual install places as one-click suggestions, checks that each path exists and is readable, and "Save and get map pictures" extracts the pictures at once. Folders come from: the list you saved, then `MAP_PK3_DIR` in `inc/config.php`, then the folder of every game server's Mapcycle File that holds `.pk3` files. Every folder must be on the same machine as the website and readable by the web server user (and writable if you want downloads saved there).
- **Extract from map files** (button on the Map Config page and on each map's page) looks through the `.pk3` files in that folder. PHP needs the `zip` and `gd` extensions.
- **From a .pk3 file...** lets you upload a map file from your computer instead (limited by your PHP `upload_max_filesize` / `post_max_size`).
- A map you add is checked against the map files straight away.
- You can still upload any picture by hand, or copy `ut4_turnpike.jpg` into `images/maps/`. Maps without a picture show a coloured name tile.

## World map and GeoLite2
The World Map now uses Leaflet with OpenStreetMap tiles (bundled in `vendor/leaflet/`; the visitor's browser needs internet access to `tile.openstreetmap.org`, and the OpenStreetMap attribution is shown as required). Choose the location source in **Settings > Maps & World Map**:
- **MaxMind GeoLite2 City** (recommended; city level). Steps shown on the page: 1) create a free account at maxmind.com/en/geolite2/signup, 2) in *Manage license keys* generate a key (answer *No* to geoipupdate) and note your Account ID, 3) enter both and press *Update database*. Echelon downloads and installs `lib/GeoLite2-City.mmdb` (about 60 MB; `lib/` must be writable), keeps your credentials in the settings table (the key is shown masked) and reminds you on the World Map when the database is over a month old. Use *Update database* again whenever you like. The reader is pure PHP (`lib/maxmind-db/`), so no extension is needed. The GeoLite2 licence requires the attribution line that the map shows.
- **Old GeoIP.dat**: country level only, used if you already have `lib/GeoIP.dat` and do not want GeoLite2.
Results are cached for 10 minutes (`lib/worldmap-cache.json`). The download could not be tested against MaxMind's real servers here, only against a mock, so check the first download shows a green message.

## Mapcycle
Set the **Mapcycle File** in Settings > Server (the web server user must be able to write to it). "Load current" reads that file; if it is not readable it falls back to the Mapcycle URL.

## E-mail (checked and fixed)

- One mail routine (`inc/mail.php`) now sends every message: SMTP (port 587 STARTTLS, port 465 SSL, or 25) when `smtp_host` is set, PHP `mail()` otherwise. Failures give a readable reason; nothing fails silently.
- **Email Test** used to say "sent" even when nothing could be sent. It now reports the mail server's real answer, and administrators see how mail is configured.
- Add-user registration mail, the password-reset mail and the installer's admin mail all use the same routine (the last two used PHP `mail()` only and ignored your SMTP settings).
- Fixed: undefined sender property in the SMTP code, a hard-coded `/var/www/html/echelonv1/files/error.txt` write, a call to an undefined `$user` object, mail settings missing from a fresh install (now a documented block in `inc/config.php`), links built as `http://` even on HTTPS sites, and unencoded e-mail addresses in links.
- Certificate checking is on by default; a failed STARTTLS handshake now explains how to fix it.
- The Linux installer checks for the PHP openssl extension and a mail program, and the install guides have an E-mail section.

## Several game folders
A machine that runs more than one game server has more than one folder of map files. Echelon 3 now handles them all:

- **Settings > Maps & World Map > 1. Game folders** is a list (up to 12). Give each folder a name such as "Server 2 - CTF". Folders that Echelon finds by itself - a running game server (read from its `fs_homepath`/`fs_game` start options on Linux), the usual install places, and the folder of every game server's Mapcycle File - are offered or shown with their status (file count, read only).
- **Map pictures, the map list and game types** are read from all folders together.
- **Missing maps are reported per folder.** A map in none of the folders is marked NO FILE; a map that only some folders lack is marked "N folders". **Review by folder** on the Map Config page lists, for each folder, the maps it is missing.
- **Downloads go where you choose.** Tick the folders to download into (all writable ones by default); Echelon fetches each map once and saves a copy in every ticked folder that lacks it. A folder the web server cannot write to is skipped with a reason, and nothing existing is overwritten.
- An older single `map_pk3_dir` setting is read as the first folders and replaced by the list the next time you save.

## Code review: fixes
A full read-through of the code, checked by running every page against a test database with hostile data (names with `<script>`, quotes and `&` in player names, group names, game names, clan tags and settings). What was found and fixed:

* **Cross-site scripting**: player, group, game and user names and several settings were printed without escaping on the client, admin, active admins, reports, public ban list, settings, Server Action and List Management pages and in the page header; the sign-in/flash messages and the search box script (`js/site.js`) also inserted unescaped text. Everything is now escaped once on output (older data that was stored already-encoded is shown correctly, not twice-encoded).
* **SQL injection**: the Regular Players page pasted the clan tags into its query (a tag containing a quote broke it), and the server list used a sort column taken from the address. They now use bound parameters / a fixed list of columns.
* **Missing request checks (CSRF)**: *My account* save, sign-out, List Management, Server Action and key edit now require the page's security token.
* **Your own password is asked for again** when you change your password or e-mail under *My account* (this check had been switched off).
* **Passwords and paths were being altered**: a password containing `&`, `<`, `>` or a quote was HTML-encoded before it was saved or compared, so it could silently stop working; database passwords, SMTP passwords, folder paths and URLs have the same fix.
* **The game database password was written into the Settings page HTML** (in a hidden form field). It is no longer sent to the browser; leave the box empty to keep the stored one.
* **Saving a game with a wrong database login** ended in a blank page on PHP 8.1 (mysqli throws); it now shows the error. Time zones are checked before they are saved.
* **List Management**: removing the last entry could write `:-1`, and two people saving at once could overwrite each other; the file is now locked while it is read and written.
* **Map download, extract and import** no longer hold the sign-in session open, so the rest of Echelon (other tabs, other admins' pages) does not freeze while a long download runs.
* **Saving Game or Server settings without changing anything** reported "Something did not update"; it now says the settings were saved.
* A crawl of every page with PHP warnings switched on found no remaining warnings or notices.

## Themes
Echelon can now look the way you want. Open **Appearance** in the menu.

* **Eight ready-made themes**: Echelon (the default), Ocean, Forest, Violet, Rose, Amber and Graphite, each with a light and a dark version (the Light / Dark / System switch still works with every theme).
* **Everyone picks their own** (*Use this theme*, stored with their account). An administrator with the *manage_settings* permission can set the site default (*Make site default*) that people see until they pick one.
* **Make your own, no files needed**: the *Custom theme* editor sets five colours per mode (accent, page, panels, text, sidebar), corner roundness and a font, with a live preview and a warning when text would be hard to read. *Export* saves it as a `theme.json`, *Import* loads one.
* **Drop-in themes**: copy `themes/_template`, rename the folder, edit `theme.json` (optionally add `theme.css` for extra styling and `logo.png` for your own logo) and it appears in the gallery. A theme with a mistake is skipped and the problem is listed on the Appearance page. See `themes/README.md`.
* **Safe by design**: only a checked folder name, `#rrggbb` colours, a number from 0 to 24 and a font from a fixed list are ever used from a theme file; nothing from it is printed as-is. Only `theme.css` is free-form, so install themes from people you trust.
* **No database changes and no writable folders**: the choices are kept as settings rows (`skin_u<id>`, `theme_default`, `theme_custom`). The installer keeps any theme folders you added when you upgrade.

## Your own logo
Administrators (the *manage_settings* permission) can put the site's own logo in the menu and on the sign-in and public pages: **Appearance > Your logo**, choose a picture, press *Upload logo*.

* PNG, JPEG, GIF or WebP up to 4 MB (SVG is not accepted). The picture is read by PHP's GD library and saved again as a fresh PNG scaled to fit 480 x 160 pixels (never enlarged, transparency kept), so nothing hidden in the original file is ever served. A picture that is not really an image, or is too big to process, is refused with a reason.
* It is the same for everybody and works with every theme, so it takes the place of a theme's own `logo.png` (*Remove my logo* brings the theme's logo, or the Echelon globe, back).
* A tick box hides the "Echelon" text next to the logo, for logos that already contain a name; it is ticked for you when the picture is wide (twice as wide as high or more). A preview on a dark and a light background is shown before you upload.
* Stored as `images/custom/logo.png` plus two settings (`site_logo`, `site_logo_only`); no database changes. The Linux installer creates the folder with write access for the web server and keeps your logo when you upgrade; on Windows/IIS give the site's identity write access to `images\custom` and copy it back after an upgrade (the guide says how). If the folder is not writable the page says so instead of failing.
* An upload larger than PHP allows (`upload_max_filesize` / `post_max_size`) now says so instead of showing "session expired".
