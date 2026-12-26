# Updating to Echelon 3.4.1

This guide upgrades an **existing** Echelon (Echelon 2, 3.0, 3.1, 3.2, 3.2.1, 3.2.2, 3.2.3, 3.2.4, 3.3.0 or 3.4.0) to **Echelon 3.4.1** on Linux or Windows. Your users, groups, servers, settings, map pictures and logo are kept. Your old files and database are saved first, and going back takes one command (Linux) or a few copy steps (Windows).

> **Installing Echelon for the first time?** Use the [Install Guide](INSTALL.md) instead.

> *About the pictures:* the terminal screenshots in this guide are real captures of the 3.2 package, so the version numbers in them read **v3.2** (and the footer picture reads **v3.2.1**). On your screen they read **v3.4.1**; everything else is the same.

**Quick links:** [Releases (download)](https://github.com/Aciddrop75/Echelon-3/releases/latest) · [Source code](https://github.com/Aciddrop75/Echelon-3) · [README](https://github.com/Aciddrop75/Echelon-3/blob/master/README.md) · [What is new (CHANGES)](https://github.com/Aciddrop75/Echelon-3/blob/master/CHANGES.md) · [Install Guide](INSTALL.md) · [User Guide (PDF)](Echelon-3-User-Guide.pdf) · [Report a problem](https://github.com/Aciddrop75/Echelon-3/issues)

![Which guide do I need?](images/diagram-which-guide.png)

## Contents

1. [What changes for you in 3.2](#what-changes-for-you-in-32)
2. [Before you start](#before-you-start)
3. [Updating from the website](#updating-from-the-website)
4. [Part A: Linux](#part-a-linux)
5. [Part B: Windows](#part-b-windows)
6. [After the upgrade](#after-the-upgrade)
7. [Going back](#going-back)
8. [Troubleshooting](#troubleshooting)
9. [Checklist](#checklist)

---

## What changes for you in 3.2

Echelon 3.2 was a security and clean-up release, 3.2.1 added one fix on top of it (*Write file* in Map Config now asks before it writes a map name that Map Config does not know), 3.2.2 fixed the Chat Logs page, 3.2.3 tidied that page up and fixed switching games on it, 3.2.4 gave every page the same look, 3.3.0 lets Echelon update itself from the website, 3.4.0 added a page with the bot's commands for players, and 3.4.1 makes it easier to put that page in your website's folder. Nothing you use every day moves, but a few things behave differently (the first points are new in 3.2; **if you already run 3.2, only the last seven points of this list are new for you; on 3.2.1 the last six, on 3.2.2 the last five, on 3.2.3 the last four, on 3.2.4 the last three, on 3.3.0 the last two, and on 3.4.0 only the last one**):

* **Passwords are stored more safely.** New and changed passwords use bcrypt. Existing passwords keep working: each one is upgraded to bcrypt **the first time its owner signs in** after the upgrade. Nobody has to do anything.
* **Going back after people have signed in.** An account whose password was upgraded can no longer sign in to Echelon 2, 3.0 or 3.1. If you go back, either restore the database from the backup as well (see [Going back](#going-back)) or reset the password of the affected users from the old Echelon.
* **Sign-in is rate limited.** After 8 failed sign-ins within 15 minutes, that address has to wait 15 minutes. The counter lives in a new table, `ech_login_fail`, which the upgrade creates.

    ![The message shown while an address is paused](images/v32-signin-pause.png)

* **Admin password reset is safer.** Ticking *Reset password* on a user no longer sets a fixed, publicly known password. Echelon makes a random one and shows it **once**; give it to the user straight away.

    ![A reset shows the new temporary password once](images/v32-temp-password.png)

* **Permissions can no longer be escalated.** Nobody can give an account, a new user or a group more permissions than they hold themselves, change their own group, delete themselves, or edit or delete a more powerful user.
* **Visitor addresses are trusted less.** The visitor's IP address now comes from the connection itself. `X-Forwarded-For` is believed only from a trusted proxy. **If Echelon sits behind Cloudflare or another reverse proxy, add its addresses as `ECH_TRUSTED_PROXIES` in `inc/config.php`** (see [After the upgrade](#after-the-upgrade)).
* **The browser installer is safer** (it matters only for new installs): values are written inside single quotes, `config.php` is no longer world-writable, and the page that follows the install now shows the admin login.
* **PHP 8.1 or newer is required**, as in Echelon 3.0 and 3.1.
* **Map Config checks the map names before it writes a mapcycle (new in 3.2.1).** When you press *Write file*, Echelon compares the names in the text with Map Config. A name it does not know (a typo, or a map that was removed) opens a popup that lists it, and the file is written only if you choose *Write anyway*. A blacklisted map is still refused.
* **Chat Logs works without extra setup (new in 3.2.2).** The Chat Logs page used to say *"The chatlogs table you asked for does not exist"* unless someone had added the chatlogger rows to the Echelon database by hand. It now reads B3's standard `chatlog` table when nothing is set. If your B3 uses other table names, enter them under *Table Settings* on the Chat Logs page; if a table cannot be read, the message now names it.
* **Chat Logs fits the page and keeps you there when you switch game (new in 3.2.3).** The *Select* and *Talk Back* buttons are no longer cut off at the right edge. Switching game from the top bar while on Chat Logs (or any plugin page) now shows that page for the new game instead of a blank white page; if the plugin is not turned on for that game, you land on the dashboard with a message.
* **Every page looks the same (new in 3.2.4).** All pages use the same full-width cards with the same left edge, gaps and header style (title on the left, the game name or an *Add* button on the right), and the same form layout. On a client's page the Penalties/Aliases card sits beside the Ban card on wide screens and lines up with it (with XLRStats turned on it used to drop underneath, narrower and out of line). List Management, Reports and Server Action have proper buttons. Nothing moved to a different page, and the database is unchanged.
* **Updates from the website (new in 3.3.0).** **Settings > Updates** checks GitHub for a new release, shows what is new and installs it, and the dashboard tells admins about it. From 3.2.4 or older this upgrade still has to be done with Part A or Part B; later ones can come from the page. The Linux installer asks *Allow updates from the website?*: *yes* lets the website write to its own program folders, *no* keeps them read-only as before. See [Updating from the website](#updating-from-the-website).
* **Bot commands page for players (new in 3.4.0).** It lists every command of the bot with what it does and the level it needs. Set it up under **Settings > Commands Page**: tell Echelon where the bot's `b3doc.html` is, choose what players see, and, if you like, let Echelon put the page on your website (a folder on the same server, FTPS, SFTP or FTP). Nothing is public until you switch it on or publish it. The dashboard has a tile for it.
* **Choose or create the website's folder (new in 3.4.1).** On **Settings > Commands Page**, *Browse* picks the folder on this machine, and a missing folder can be created there with the right permissions. Where the web server may not do that, Echelon shows the command to run. The standard announcement on the dashboard now sends error reports to the Echelon 3 repository; an announcement you wrote yourself is not changed.

The full list is in [CHANGES.md](https://github.com/Aciddrop75/Echelon-3/blob/master/CHANGES.md). Your `inc/config.php` is kept as it is.

**Coming from Echelon 2?** The same steps apply. The upgrade script `installer/sql/echelon-upgrade.sql` adds everything Echelon 3 needs (including the map and mapcycle columns), deletes nothing, and is safe to run again. Your B3 game databases are not changed by the upgrade (the `mapconfig` table is used exactly as before).

## Before you start

1. **Check your PHP version.** Echelon 3 needs PHP **8.1 or newer** with `mysqli`, `gd`, `zip`, `fileinfo`, `mbstring` and `openssl` (and `curl` for downloads). Linux: `php -v`. Windows: `C:\xampp\php\php.exe -v`. Windows users also check the extensions in [Install Guide, B2](INSTALL.md#b2-php-extensions).
2. **Find out which version you run.** The footer of every page shows it (for example *Echelon v3.1*), and so does the file `version.txt` in the Echelon folder. Echelon 2 shows a `v2.x` number.

    ![The footer shows the version](images/v32-footer.png)

3. **Download Echelon 3.4.1** from the [latest release](https://github.com/Aciddrop75/Echelon-3/releases/latest) (`Echelon-3.4.1.zip`) and unpack it. You get a folder `Echelon-3` with `echelon/`, `installer/` and `docs/`. Or clone it: `git clone https://github.com/Aciddrop75/Echelon-3.git`.
4. **Pick a quiet time.** Plan for 10 minutes on Linux and 20 to 30 minutes on Windows. The site is unavailable for a split second (Linux) or for as long as you copy files (Windows).

---

## Updating from the website

Echelon **3.3.0 and newer** can update themselves. If yours is 3.2.4 or older it has no *Updates* page yet: follow Part A or Part B once, and use this page from then on.

1. Sign in and open **Settings > Updates** (it needs the *manage_settings* permission). The dashboard also tells admins when there is a new version.
2. Press **Check for updates**. Echelon asks GitHub for the latest release and shows what is new in it.
3. Press **Update to vX.Y.Z** and keep the page open. It downloads the release, checks it, runs the database script, replaces the program files and reloads.

**If the page says *One step first*,** the web server may not replace Echelon's files yet. The page shows one command for your server; run it once and reload. On Linux, `install.sh` does this for you unless you answer *no* to *Allow updates from the website?* (or use `--web-updates no`). The price is that the website can then write to its own program folders. If you prefer them read-only, keep updating with Part A.

**What is kept:** `inc/config.php`, your users and settings, map pictures, logo, mapcycle links, GeoIP files, and your own themes and plugins. If you changed one of Echelon's own files, the new version replaces it.

**Backups:** the replaced files are kept in `inc/update/backup-<date>-from-<version>/` for the last three updates. To undo an update, copy them back over the Echelon folder. The database is **not** backed up by this page; the script only adds things and deletes nothing. Make your own database backup first if you want one, or use Part A, which makes one.

**If something fails** nothing is left half done: the download is checked before anything is touched, and if a file cannot be replaced the old ones are put back. The page says what went wrong.

The server must be able to connect to `api.github.com`, `github.com` and `release-assets.githubusercontent.com`, and PHP needs the `zip` extension and `curl` (or `allow_url_fopen`).

---

## Part A: Linux

`installer/install.sh` does the whole upgrade, with a backup first and an automatic rollback if something fails.

![What the installer does, in order](images/diagram-installer-flow.png)

### A1. Look first (optional)

```bash
cd Echelon-3/installer
sudo ./install.sh --check
```

`--check` changes nothing. It checks PHP and the extensions, finds your Echelon (in the usual places such as `/var/www/html/echelon`), reads the database login from its `inc/config.php`, tests the connection and prints the plan: what is kept, what is replaced and where the backup will go.

![The check-only run](images/term-check.png)

A line marked `[warn]` does not stop the upgrade. The mail warning above only means PHP `mail()` has no mail program; see [E-mail](INSTALL.md#e-mail) in the Install Guide if you want Echelon to send mail.

### A2. Upgrade

```bash
sudo ./install.sh
```

It shows the same plan, asks **Go ahead? [Y/n]** and then works through the steps. This is a real run (with `-y`, so nothing is asked):

![The installer's checks and plan](images/term-upgrade-1.png)

![Backup, install, database upgrade and checks](images/term-upgrade-2.png)

What happened, in plain words:

1. **Backed up** the Echelon database, the map table of every game database, and the whole old Echelon folder, into a private backup folder.
2. **Built the new version** next to the old one, copied your `inc/config.php`, map pictures, logo, mapcycle links, GeoLite2 data, log file, extra plugin folders and extra themes into it, and checked that every PHP file runs on this server's PHP.
3. **Switched** the folders and **upgraded the database** with `echelon-upgrade.sql`.
4. **Checked the result**: tables, permissions, the number of users (it must be the same as before), the config file and the folder permissions.

Options (`./install.sh --help` lists them all):

| Option | What it does |
|---|---|
| `--check` | Only look and report. |
| `--target DIR` | The Echelon folder, if it is not found automatically. |
| `--backup-dir DIR` | Where backups go (default `/var/backups/echelon`, or `~/echelon-backups` without root). |
| `--web-group GROUP` | Group of the web server, if it is not detected (`www-data`, `apache`). |
| `--url http://yourhost/echelon/` | Adds a web check at the end. |
| `--keep-old` | Also leave the old site unpacked inside the backup folder. |
| `-y` | No questions: accept the defaults. |

### A3. What is in the backup

When it finishes, the installer prints the backup folder and the command that goes back. **Keep that folder until you are happy with Echelon 3.4.1.** It contains the database login, so it is private (root only, mode 700).

![What is inside a backup folder](images/diagram-backup-folder.png)

If the installer warns that some files of the old site "are not part of Echelon 3.4.1", it lists them in `files-not-carried-over.txt` (a typical entry is the old `install/` folder). Anything you changed inside program files, for example your own `.htaccess` lines, is only in the backup: re-apply it if you need it.

### A4. If something fails: automatic rollback

If a step after the switch fails, the installer puts the old files back by itself and tells you where the backup is. The next screenshot is a real failure: the database account was not allowed to create tables, so the database step stopped, the previous version came back, and the failed new copy was kept in `.failed-new` inside the backup for inspection. The database was backed up before and the upgrade only ever adds things, so nothing is lost.

![A failed upgrade rolls back by itself](images/term-failed.png)

Fix the cause (here: give the database user `CREATE`, `ALTER`, `INSERT` and `UPDATE` rights on the Echelon database) and run `sudo ./install.sh` again.

### A5. Check that it works

Open your Echelon in a browser and sign in as usual. The footer must say **Echelon v3.4.1**. Then go on with [After the upgrade](#after-the-upgrade).

---

## Part B: Windows

On Windows you do the file copying and the database work yourself. You need only Explorer, a Command Prompt and phpMyAdmin (or the `mysql.exe` and `mysqldump.exe` that come with XAMPP, WAMP or MySQL/MariaDB). Nothing is deleted until your backup is checked.

> **The paths below are examples.** XAMPP keeps websites in `C:\xampp\htdocs` and the MySQL tools in `C:\xampp\mysql\bin`. WAMP uses `C:\wamp64\www`. IIS usually uses `C:\inetpub\wwwroot`. Use your own folders everywhere, and use today's date instead of `2026-12-04`.

Unpack the package first, for example to `C:\Downloads\Echelon-3\`.

### B1. Write down what you have

Open the old `inc\config.php` in Notepad (do not change it) and note:

* `DBL_HOSTNAME`, `DBL_USERNAME`, `DBL_PASSWORD`, `DBL_DB`: the Echelon database login
* `$path`: the web address path, for example `/echelon/`

Your B3 game databases are listed in Echelon under **Game Settings**; Echelon 3 does not change them.

### B2. Make a backup folder

```bat
mkdir C:\EchelonBackups\2026-12-04
```

Keep this folder **outside** the web server's folder: it will hold your database password.

### B3. Back up the files

```bat
robocopy "C:\xampp\htdocs\echelon" "C:\EchelonBackups\2026-12-04\echelon-files" /E /COPY:DAT
```

robocopy prints a summary. `Failed 0` in the Dirs and Files lines means all is well (exit codes 0 to 7 are success). **Check:** `dir "C:\EchelonBackups\2026-12-04\echelon-files\inc\config.php"` must show the file.

### B4. Back up the Echelon database

Choose **one** way, and use the same way if you ever restore.

**With mysqldump** (Command Prompt, not PowerShell):

```bat
"C:\xampp\mysql\bin\mysqldump.exe" -u echelon -p --single-transaction --default-character-set=binary --hex-blob --result-file="C:\EchelonBackups\2026-12-04\echelon-db.sql" echelon
```

Replace `echelon` after `-u` with your `DBL_USERNAME` and the last word with your `DBL_DB`. It asks for the password. Keep `--result-file`: using `>` in PowerShell saves the file in the wrong encoding.

**With phpMyAdmin:** click your Echelon database, **Export**, **Custom**, tick *Add DROP TABLE / VIEW / PROCEDURE / FUNCTION / EVENT / TRIGGER statement*, format SQL, **Go**, and save the file as `C:\EchelonBackups\2026-12-04\echelon-db.sql`.

**Check:** the file is more than a few KB and its last lines say `Dump completed` (mysqldump) or end with `COMMIT;` (phpMyAdmin).

### B5. Replace the program files

1. In `C:\xampp\htdocs`, **delete the `echelon` folder** (the backup from B3 has it).
2. Copy the package's `echelon` folder into `C:\xampp\htdocs`, so that `C:\xampp\htdocs\echelon\index.php` exists.
3. **Put your own data back** from the backup. This is what you keep and what is replaced:

    ![What to copy from the old site into the new one](images/diagram-windows-keep.png)

    ```bat
    copy "C:\EchelonBackups\2026-12-04\echelon-files\inc\config.php" "C:\xampp\htdocs\echelon\inc\config.php"
    robocopy "C:\EchelonBackups\2026-12-04\echelon-files\images\maps" "C:\xampp\htdocs\echelon\images\maps" /XF .htaccess README.txt
    robocopy "C:\EchelonBackups\2026-12-04\echelon-files\images\custom" "C:\xampp\htdocs\echelon\images\custom" /XF .htaccess README.txt
    copy "C:\EchelonBackups\2026-12-04\echelon-files\lib\log.txt" "C:\xampp\htdocs\echelon\lib\log.txt"
    copy "C:\EchelonBackups\2026-12-04\echelon-files\lib\GeoIP.dat" "C:\xampp\htdocs\echelon\lib\GeoIP.dat"
    copy "C:\EchelonBackups\2026-12-04\echelon-files\lib\*.mmdb" "C:\xampp\htdocs\echelon\lib\"
    ```

    The last lines only matter if you have those files (the `images\custom` line only if you uploaded a logo): "file not found" is fine otherwise. If you added your own plugin folders under `lib\plugins\` or your own theme folders under `themes\`, copy those back too. Do **not** use the new `inc\config_sample.php` for an upgrade: your old `config.php` keeps working as it is.

4. **Delete the folder** `C:\xampp\htdocs\echelon\install`. The browser installer must not stay on a working site.

**Mapcycle files.** Echelon keeps a link to each real mapcycle file in its `mapcycle` folder. Windows lets PHP create links only when the web server runs as administrator or Windows Developer Mode is on (Settings, System, For developers). After upgrading, open **Maps & World Map**, check that each game type still shows its file in *Mapcycle files*, and use **Browse...** to choose it again if a row says *Not set*. The web server's user also needs *Modify* permission on the real mapcycle files.

**Map files on Windows.** When Map Config replaces a damaged `.pk3` it writes the new file next to the old one and then moves it over it. Windows refuses that while a running game server has the old file open; Echelon then tells you so and leaves the old file as it was. Stop the game server (or the map's server instance), press the button again, and start the server afterwards. If a server crashes with bots on a certain map, add that map to the **Map blacklist** on the **Maps & World Map** page so it cannot be downloaded or put in a mapcycle again.

### B6. Upgrade the database

The script `installer\sql\echelon-upgrade.sql` adds what Echelon 3.4.1 needs (the database layout is the same as in 3.2, so on a 3.2 site it only corrects the standard announcement). It never deletes anything and is safe to run twice.

**phpMyAdmin:** click your Echelon database in the left list, **Import**, choose `echelon-upgrade.sql`, **Go**. You should see a green success message; the last result reads *Echelon 3 database upgrade finished*.

**Command Prompt** (use `cmd`; `<` does not work in PowerShell):

```bat
"C:\xampp\mysql\bin\mysql.exe" -u echelon -p echelon < "C:\Downloads\Echelon-3\installer\sql\echelon-upgrade.sql"
```

The last `echelon` is your database name.

### B7. Folder permissions

* **XAMPP and WAMP (Apache):** usually nothing to do.
* **IIS:** the website's identity must be able to write `lib`, `images\maps`, `images\custom` and `mapcycle`. In an *administrator* Command Prompt:

    ```bat
    icacls "C:\inetpub\wwwroot\echelon\lib" /grant "IIS_IUSRS:(OI)(CI)M"
    icacls "C:\inetpub\wwwroot\echelon\images\maps" /grant "IIS_IUSRS:(OI)(CI)M"
    icacls "C:\inetpub\wwwroot\echelon\images\custom" /grant "IIS_IUSRS:(OI)(CI)M"
    icacls "C:\inetpub\wwwroot\echelon\mapcycle" /grant "IIS_IUSRS:(OI)(CI)M"
    ```

    If your site's app pool runs under its own identity, grant `IIS AppPool\YourPoolName` instead. IIS uses the shipped `web.config` in place of `.htaccess`.

### B8. Check that it works

1. Open `http://localhost/echelon/` and sign in with your usual account.
2. The footer says **Echelon v3.4.1**.
3. Open **Map Config**. You may be asked for the *Game files folder*: enter the folder where your game's `.pk3` files live (for example `C:\Games\UrbanTerror43\q3ut4`) and press *Save and get map pictures*. It must be on the same computer as the website.
4. Open **World Player Map**. For city-level locations open **Maps & World Map** and follow the three MaxMind steps there.

If a page is blank, look at `echelon\lib\log.txt` and the web server's PHP error log; the usual causes are a missing PHP extension or the wrong PHP version.

---

## After the upgrade

**1. Behind a proxy or Cloudflare?** Add the proxy's addresses to `inc/config.php`, above the line `define("INSTALLED", 'yes');`:

```php
define("ECH_TRUSTED_PROXIES", array("203.0.113.10", "173.245.48.0/20"));
```

Without it, every visitor looks like the proxy, so the sign-in limit counts everybody together and the Echelon blacklist could lock out everyone. The [Cloudflare address list](https://www.cloudflare.com/ips/) is public. Use `array()` to never trust the header. E-mailed links can be pinned to one address with `define("ECH_BASE_URL", "https://echelon.example.com/echelon/");`.

**2. Web server rules.** Apache and IIS pick up the shipped `.htaccess` and `web.config`. On nginx, add the security headers from the [web server notes](INSTALL.md#web-server-notes) next to your existing `deny` rules (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).

**3. Let people sign in.** Their passwords are upgraded to bcrypt on their first sign-in. If somebody forgot theirs, an administrator ticks *Reset password* on that user (Site Admin, edit user) and passes on the one-time password that is shown.

**4. Look at the settings once.** *Maps & World Map* (game folders, mapcycle files, map blacklist), *Appearance* (theme, logo) and *Game Settings* keep their values; the upgrade does not change them.

**5. Keep the backup** until you are sure everything works, then delete it. It contains your database login.

## Going back

You can go back at any time, even after weeks. Read the [password note](#what-changes-for-you-in-32) first: users who signed in on 3.2 have bcrypt passwords that the old versions cannot read.

### Linux

```bash
sudo /var/backups/echelon/echelon-backup-20261204-110218-from-v3.1/revert.sh
```

(Use the folder name the installer printed, or run `sudo ./revert.sh` from the `installer` folder to pick a backup.) It checks the backup's checksum, saves the **current** site and database next to it as `before-revert-*` (so the revert itself can be undone), puts the old files back exactly as they were, and asks whether to restore the database too.

![A revert, with the database restored](images/term-revert.png)

* **Files only** (`--keep-db`, the default with `-y`): the upgrade only added columns and rows, so the old Echelon runs on the upgraded database. Anyone who has signed in on 3.2 then needs a new password from an administrator of the old Echelon.
* **Files and database** (`--restore-db`): the exact state of backup time. This **loses anything changed since the backup**, including new bans and users.

### Windows

1. *(Safety)* Copy the current `C:\xampp\htdocs\echelon` to `C:\EchelonBackups\2026-12-04\echelon3-files`, so this step can be undone as well.
2. **Delete** `C:\xampp\htdocs\echelon` (or rename it).
3. Put the old one back:

    ```bat
    robocopy "C:\EchelonBackups\2026-12-04\echelon-files" "C:\xampp\htdocs\echelon" /E /COPY:DAT
    ```

4. **Database, optional.** To get the exact old state (this **loses anything changed since the backup**), restore the file from B4 with the same tool you made it with:
    * mysqldump file (in `cmd`): `"C:\xampp\mysql\bin\mysql.exe" -u echelon -p echelon < "C:\EchelonBackups\2026-12-04\echelon-db.sql"`
    * phpMyAdmin file: click the database, **Import**, choose the file, **Go**.

    The dump contains `DROP TABLE` lines, so the tables are replaced.

## Troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| *These files do not run on PHP ...* (Linux installer, nothing was changed) | The command-line PHP is older than 8.1. Install PHP 8.1 or newer. |
| *Cannot connect to database* | The login in the old `inc/config.php` is wrong or the database server is stopped. The database user needs `SELECT` and `LOCK TABLES` for the backup and `CREATE`, `ALTER`, `INSERT`, `UPDATE` for the upgrade. |
| *The database upgrade failed (your files were put back ...)* | See [A4](#a4-if-something-fails-automatic-rollback). Fix the rights and run the installer again. |
| *Connected to ... but it holds no Echelon tables* | `inc/config.php` points at the wrong database. |
| Blank page after the upgrade | Read `lib/log.txt` and the web server's PHP error log. A missing PHP extension is the usual cause. |
| Nobody can sign in, *Too many failed sign-in attempts* | 8 failed sign-ins in 15 minutes pause an address. Behind a proxy all visitors share one address until `ECH_TRUSTED_PROXIES` is set. To clear the counter: `DELETE FROM ech_login_fail;` |
| *Locked out* page | The address is on the Echelon blacklist (three wrong sign-ins in one session). Remove it in the *Echelon Blacklist* card on **Site Admin**, or `DELETE FROM ech_blacklist WHERE ip = 'the.address';` |
| Mapcycle rows say *Not set* (Windows) | The links could not be copied. Choose the files again with **Browse...** in **Maps & World Map**. |
| Logo or map pictures vanished | They are in the backup (`images/custom`, `images/maps`). Copy them back (Windows) or restore with `revert.sh` and run the installer again. |

## Checklist

- [ ] PHP 8.1 or newer, with the extensions
- [ ] Notes: database login and `$path` from the old `inc\config.php` (Windows)
- [ ] Files backed up and checked (Linux: done by the installer)
- [ ] Database backed up and checked (Linux: done by the installer)
- [ ] New files in place; `config.php`, `images\maps`, `images\custom`, GeoIP files and `log.txt` copied back (Windows)
- [ ] `install` folder deleted
- [ ] `echelon-upgrade.sql` run (Linux: done by the installer)
- [ ] Write access for `lib`, `images\maps`, `images\custom`, `mapcycle` (IIS)
- [ ] Signed in; the footer shows **Echelon v3.4.1**
- [ ] `ECH_TRUSTED_PROXIES` set if you use Cloudflare or another proxy
- [ ] Mapcycle files checked under **Maps & World Map** (Windows)
- [ ] Backup folder kept somewhere private until you are happy with 3.4.1

---

*Echelon 3 is a fork of [Echelon 2](https://github.com/dkman123/Echelon-2) by dkman123, built on the work of WatchMiltan, Eire32 and the Big Brother Bot team. Licence: GNU GPL v3 or later. Guide version 3.4.1.*
