# Installing Echelon 3

**Echelon 3** is the B3 administration website for Urban Terror and other Quake 3 based games, rebuilt for PHP 8.1 and newer. This guide installs a **brand-new** Echelon on a Linux or Windows server.

> **Already running Echelon 2, 3.0, 3.1, 3.2, 3.2.1 or 3.2.2?** Do not use this guide. Use the [Update Guide](UPDATE.md): it backs everything up first and keeps your users, servers and settings.

> *About the pictures:* the terminal screenshots in this guide are real captures of the 3.2 package, so the version numbers in them read **v3.2** (and the footer picture reads **v3.2.1**). On your screen they read **v3.4.1**; everything else is the same.

**Quick links:** [Releases (download)](https://github.com/Aciddrop75/Echelon-3/releases/latest) · [Source code](https://github.com/Aciddrop75/Echelon-3) · [README](https://github.com/Aciddrop75/Echelon-3/blob/master/README.md) · [What is new (CHANGES)](https://github.com/Aciddrop75/Echelon-3/blob/master/CHANGES.md) · [Update Guide](UPDATE.md) · [User Guide (PDF)](Echelon-3-User-Guide.pdf) · [Report a problem](https://github.com/Aciddrop75/Echelon-3/issues)

![Which guide do I need?](images/diagram-which-guide.png)

## Contents

1. [What you need](#what-you-need)
2. [Get Echelon 3](#get-echelon-3)
3. [Create the database](#create-the-database)
4. [Part A: Linux](#part-a-linux)
5. [Part B: Windows](#part-b-windows)
6. [First sign-in](#first-sign-in)
7. [Web server notes](#web-server-notes)
8. [Optional settings in config.php](#optional-settings-in-configphp)
9. [E-mail](#e-mail)
10. [GeoLite2 player map](#geolite2-player-map)
11. [Troubleshooting](#troubleshooting)

---

## What you need

| | Required | Notes |
|---|---|---|
| **PHP** | 8.1 or newer (tested on 8.3) | Older PHP will not run Echelon 3. |
| **PHP extensions** | `mysqli`, `gd`, `zip`, `fileinfo`, `mbstring`, `openssl` | `curl` (or `allow_url_fopen`) for the optional GeoLite2 and map downloads. Check with `php -m`. |
| **Database** | MySQL 5.7+ or MariaDB 10.3+ | Echelon keeps its own database next to your B3 game databases. |
| **Web server** | Apache 2.4, nginx or IIS | Apache reads the shipped `.htaccess` files, IIS the shipped `web.config`, nginx needs the [rules below](#web-server-notes). |
| **Linux installer** | `bash`, `tar`, `gzip`, the `mysql` client and `mysqldump`, root (`sudo`) | Part A only. |
| **Your B3 database** | Login details of each game's B3 database | Entered in the website after the install; the install itself does not need them. |

## Get Echelon 3

Choose one:

* **Download the package** from the [latest release](https://github.com/Aciddrop75/Echelon-3/releases/latest) (`Echelon-3.4.1.zip`) and unpack it. You get a folder `Echelon-3` with the website (`echelon/`), the installer (`installer/`) and these guides (`docs/`).
* **Or clone the repository** (needs Git):

    ```bash
    git clone https://github.com/Aciddrop75/Echelon-3.git
    cd Echelon-3
    ```

On Windows, unpack the zip somewhere temporary, for example `C:\Downloads\Echelon-3\`.

## Create the database

Do this once, as the database administrator, whichever system you use. Pick your own password and keep it: it goes into the installer and into `inc/config.php`.

```sql
CREATE DATABASE echelon CHARACTER SET utf8;
CREATE USER 'echelon'@'localhost' IDENTIFIED BY 'CHOOSE-A-PASSWORD';
GRANT ALL PRIVILEGES ON echelon.* TO 'echelon'@'localhost';
FLUSH PRIVILEGES;
```

On Linux run it with `sudo mysql`; on Windows paste it into the **SQL** tab of phpMyAdmin (signed in as `root`) or into `C:\xampp\mysql\bin\mysql.exe -u root -p`.

---

## Part A: Linux

Tested on Debian and Ubuntu; it also works on the RHEL family. The script `installer/install.sh` does the work, and asks only what it cannot find out itself.

### A1. Run the installer

```bash
cd Echelon-3/installer
sudo ./install.sh --check     # optional: only looks, changes nothing
sudo ./install.sh             # does it
```

It checks the server, asks for the folder (press Enter for `/var/www/html/echelon`) and the database details, then creates the tables and puts the files in place. This is a real run; the lines after `Database password:` are the answers typed at the prompts (the password is not echoed):

![The installer checking the server and asking for the database login](images/term-new-install-1.png)

![The installer creating the tables and placing the files](images/term-new-install-2.png)

Useful options (`./install.sh --help` lists them all):

| Option | What it does |
|---|---|
| `--target DIR` | Folder for Echelon, for example `/var/www/html/echelon`. |
| `--web-group GROUP` | Group of the web server (`www-data` on Debian and Ubuntu, `apache` on RHEL). Detected if you leave it out. |
| `--web-updates yes\|no` | May the website update itself from **Settings > Updates**? `yes` (the default) lets the web group write to Echelon's program folders; `no` keeps them read-only. |
| `--url http://yourhost/echelon/` | Adds a check of the web address at the end. |
| `-y` | No questions: take the defaults. Put the database password in `ECHELON_DB_PASSWORD`. |

The installer sets the file permissions for you: `inc/config.php` is `640`, and the web group may write to `lib/`, `images/maps/`, `images/custom/` and `mapcycle/` (logs, the GeoLite2 download, map pictures, your logo and mapcycle links). It also asks *Allow updates from the website?*: with *yes* the web group may write to all of Echelon's folders, so **Settings > Updates** can install new versions; with *no* the program files are read-only for the web server.

### A2. Finish in the browser

Open `http://YOUR-SERVER/echelon/install/index.php`. Enter your e-mail address and the same database details as before, and press **Install Echelon**.

![The browser installer, filled in](images/install-web-form.png)

Echelon writes `inc/config.php`, creates the `admin` account and e-mails you its password. **If the e-mail cannot be sent, the password is shown on the next page instead:** write it down, it is not shown again.

![The page after a successful install](images/install-web-done.png)

### A3. Delete the installer folder

The browser installer must not stay on a working site:

```bash
sudo rm -r /var/www/html/echelon/install
```

Now continue with [First sign-in](#first-sign-in) and the [web server notes](#web-server-notes).

### Installing by hand on Linux

Everything the script does is plain files and SQL, so you can do it yourself:

```bash
sudo mysql echelon < installer/sql/echelon-base-schema.sql      # empty database only: it drops the tables first
sudo mysql echelon < installer/sql/echelon-upgrade.sql          # always run this second
sudo cp -a echelon /var/www/html/echelon
sudo chown -R root:www-data /var/www/html/echelon
sudo chmod -R g+w /var/www/html/echelon/{lib,images/maps,images/custom,mapcycle}
```

Then continue with step A2. The two SQL files must be run in this order: the base schema alone lacks columns that sign-in needs.

---

## Part B: Windows

On Windows you do the file copying and the database work yourself. You need only Explorer, a Command Prompt and phpMyAdmin (or the `mysql.exe` that comes with XAMPP, WAMP or MySQL/MariaDB).

> **The paths below are examples.** XAMPP keeps websites in `C:\xampp\htdocs` and the MySQL tools in `C:\xampp\mysql\bin`. WAMP uses `C:\wamp64\www`. IIS usually uses `C:\inetpub\wwwroot`. Use your own folders everywhere.

### B1. PHP 8.1 or newer

In a Command Prompt run `C:\xampp\php\php.exe -v`. If it says 8.0 or lower, upgrade XAMPP, WAMP or PHP first.

### B2. PHP extensions

Open `php.ini` (XAMPP: `C:\xampp\php\php.ini`), make sure these lines have **no `;` in front**, save, and restart Apache (or IIS or the PHP FastCGI pool):

```ini
extension=mysqli
extension=gd
extension=zip
extension=fileinfo
extension=mbstring
extension=curl
extension=openssl
```

Check with `C:\xampp\php\php.exe -m`. The website's PHP can differ from the command-line PHP: if unsure, put a file `info.php` containing `<?php phpinfo();` into the website folder, open it in a browser, and **delete it again**.

For the optional GeoLite2 download, PHP on Windows needs a certificate bundle: download `cacert.pem` from the [curl CA extract page](https://curl.se/docs/caextract.html), save it as `C:\php\cacert.pem` and set in `php.ini`:

```ini
curl.cainfo = "C:\php\cacert.pem"
openssl.cafile = "C:\php\cacert.pem"
```

### B3. Create the database and its tables

1. Create the database and user as shown in [Create the database](#create-the-database).
2. Select the new `echelon` database in phpMyAdmin and use **Import** for these two files, **in this order**:
    1. `installer\sql\echelon-base-schema.sql`
    2. `installer\sql\echelon-upgrade.sql`

    Or in a Command Prompt (`cmd`, not PowerShell, because `<` does not work there):

    ```bat
    "C:\xampp\mysql\bin\mysql.exe" -u echelon -p echelon < "C:\Downloads\Echelon-3\installer\sql\echelon-base-schema.sql"
    "C:\xampp\mysql\bin\mysql.exe" -u echelon -p echelon < "C:\Downloads\Echelon-3\installer\sql\echelon-upgrade.sql"
    ```

Run the base schema only on an **empty** database: it drops the tables first. The last result of the second file reads *Echelon 3 database upgrade finished*.

### B4. Copy the website

Copy the package's `echelon` folder to `C:\xampp\htdocs\echelon` so that `C:\xampp\htdocs\echelon\index.php` exists.

### B5. Run the browser installer

Open `http://localhost/echelon/install/index.php`, enter your e-mail address and the database details from B3, and press **Install Echelon**.

![The browser installer, filled in](images/install-web-form.png)

Echelon creates the `admin` account. If it cannot send e-mail it shows the password on the next page: write it down, it is not shown again.

![The page after a successful install](images/install-web-done.png)

### B6. Delete the installer folder and set permissions

Delete the folder `C:\xampp\htdocs\echelon\install`.

* **XAMPP and WAMP (Apache):** nothing else to do.
* **IIS:** the website's identity must be able to write `lib`, `images\maps` and `images\custom`. In an *administrator* Command Prompt:

    ```bat
    icacls "C:\inetpub\wwwroot\echelon\lib" /grant "IIS_IUSRS:(OI)(CI)M"
    icacls "C:\inetpub\wwwroot\echelon\images\maps" /grant "IIS_IUSRS:(OI)(CI)M"
    icacls "C:\inetpub\wwwroot\echelon\images\custom" /grant "IIS_IUSRS:(OI)(CI)M"
    ```

    If your site's app pool runs under its own identity, grant `IIS AppPool\YourPoolName` instead. IIS uses the shipped `web.config` in place of `.htaccess`.

### B7. Mapcycle links on Windows

Echelon 3 keeps a link to each real mapcycle file in its `mapcycle` folder. Windows lets PHP create links only when the web server runs as administrator or Windows Developer Mode is on (Settings, System, For developers). Switch one of them on before you choose mapcycle files. The web server's user also needs *Modify* permission on the real mapcycle files.

---

## First sign-in

1. Open `http://YOUR-SERVER/echelon/` and sign in as `admin` with the password from the installer.

    ![The Echelon sign-in page](images/login.png)

2. Open **My Account** and set a password of your own.
3. Open **Game Settings** and add your game: the name, the B3 database host, user, password and database name.

    ![Adding a game](images/add-game.png)

4. Add each game server under **Server Settings**.

    ![Adding a server](images/add-server.png)

5. The footer of every page shows the version. After this guide it says **Echelon v3.4.1**.

    ![The footer shows the version](images/v32-footer.png)

6. Open **Map Config** and enter the folder where your game's `.pk3` files live, then press *Save and get map pictures*. It must be on the same computer as the website. If you run several game servers, add each server's folder under **Maps & World Map** (section *Game folders*).

    ![Choosing the game files folder](images/game-files.png)

The [User Guide](Echelon-3-User-Guide.pdf) explains each page of the site.

---

## Web server notes

**Apache.** The shipped `.htaccess` files protect `inc/`, `classes/`, logs and databases and add three security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`). They need `AllowOverride All` (or at least `Limit AuthConfig FileInfo`) for the Echelon folder; `mod_headers` and `mod_expires` are optional.

**nginx** ignores `.htaccess`. Add this inside your `server { }` block (change `/echelon/` if you use another path):

```nginx
location ~ ^/echelon/(inc|classes|cron|mapcycle)/               { deny all; }
location ~ ^/echelon/lib/maxmind-db/                    { deny all; }
location ~ ^/echelon/lib/.*\.(txt|log|dat|json|mmdb|part|lock)$ { deny all; }
location ~ ^/echelon/images/.*\.(php|phtml|phar)$       { deny all; }
location ~ \.(log|sql|bak|inc|sh|ini)$                  { deny all; }
location ~ /\.ht                                        { deny all; }

add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "same-origin" always;
```

**IIS** uses the shipped `web.config`; the *Request Filtering* feature (installed by default) must be on.

**Behind Cloudflare or another reverse proxy?** Set `ECH_TRUSTED_PROXIES` (see the next section), otherwise every visitor looks like the proxy: the sign-in limit then counts everybody together, and one blocked address blocks everyone.

**HTTPS.** Use it when the site is reachable from the internet. Echelon sets its session cookie to secure automatically when it is opened over HTTPS.

## Optional settings in config.php

`inc/config.php` is written by the browser installer. These lines are optional; the commented examples are in `inc/config_sample.php`. Add them above the line `define("INSTALLED", 'yes');`.

| Setting | Use |
|---|---|
| `ECH_TRUSTED_PROXIES` | Addresses or ranges of reverse proxies whose `X-Forwarded-For` header may be believed, for example `array("203.0.113.10", "173.245.48.0/20")` (the [Cloudflare ranges](https://www.cloudflare.com/ips/) go here). By default only a proxy on the same machine or a private network is trusted. |
| `ECH_BASE_URL` | Fixed public address, for example `"https://echelon.example.com/echelon/"`, used in e-mailed links instead of the address the visitor typed. |
| `ECH_DEBUG` | `true` shows PHP warnings on screen while you troubleshoot. Never leave it on for a live site. |
| `ECH_LOG` | Path of the log file (default `lib/log.txt`, rotated at 1 MB). |
| `ECH_UPDATE_REPO` | The GitHub repository whose releases **Settings > Updates** installs. Only change it if you run your own fork. |
| `B3_DB_CHARSET` | Character set of your B3 database when it is not latin1 or utf8, for example `"utf8mb4"`. |
| `MAP_PK3_DIR` | Fallback folder with your map `.pk3` files. The normal way is **Maps & World Map**, section *Game folders*. |

Keep the salts (`SALT`, `SES_SALT`) in `config.php` exactly as the installer wrote them. **Never change them.**

## E-mail

Echelon sends three kinds of mail: the registration key when you add a user, the sample message from **My Account, Email Test**, and (if enabled) the password link. Without working mail everything else still works; you pass registration links on yourself (Echelon shows the link after it creates a key).

1. Open `inc/config.php` and find the block headed **E-mail** (a fresh install has it commented out). Remove the leading `//` from the lines and fill them in:
    * `board_email` is the From address. It must be a real mailbox on your mail server.
    * `smtp_host` is your mail server's name, exactly as on its certificate (for example `mail.example.com`). Leave it empty to use the server's own mail program (PHP `mail()`), which needs sendmail or Postfix.
    * `smtp_port`: `587` (STARTTLS, the normal choice), `465` (SSL, also set `smtp_secure` to `'ssl'`) or `25` (usually no login).
    * `smtp_username` and `smtp_password`: the mailbox login, usually the full address.
    * Keep `smtp_verify_peer` and `smtp_verify_peer_name` on `true`. Set both to `false` only if your mail server uses a self-signed certificate.
2. The web server's PHP needs the **openssl** extension for ports 587 and 465.
3. Sign in, open **My Account** and press **Email Test**. A green message means the mail server accepted the test; a red one says what to fix (wrong password, certificate, closed port, refused From address).
4. If the test is accepted but nothing arrives, the problem is on the mail server's side: look in the spam folder, check that SPF and DKIM records exist in DNS, and read the mail server's own log.

## GeoLite2 player map

The **World Player Map** shows city-level locations once you add a free MaxMind GeoLite2 database. Open **Maps & World Map** and follow the three MaxMind steps on that page. Afterwards the database can keep itself fresh in two ways:

* **From the map:** switch on *Keep the database up to date automatically*. When an administrator opens the map and the database is more than 3 days old, it is refreshed in the background.
* **On a schedule**, no browser needed. MaxMind publishes on Tuesdays and Fridays, so run it twice a week.
    * Linux, as the web server's user (`/etc/cron.d`): `17 4 * * 3,6  www-data  php /var/www/html/echelon/cron/update-geolite2.php`
    * Windows: **Task Scheduler, Create Basic Task**, twice a week (Wednesday and Saturday), action *Start a program*, program `C:\xampp\php\php.exe`, arguments `C:\xampp\htdocs\echelon\cron\update-geolite2.php`.

    The settings page shows the exact command for your install; `--force` always downloads.

## Troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| Blank page after the install | Look in `lib/log.txt` and your web server's PHP error log. The usual causes are a missing PHP extension (see [What you need](#what-you-need)) or PHP older than 8.1. |
| *Cannot connect to database* | Check host, user, password and database name in `inc/config.php`. The database user needs full rights on the Echelon database. |
| The installer says the database *already contains Echelon tables* | You are installing into a used database. Use an empty one, or run the [Update Guide](UPDATE.md) for the existing Echelon. |
| *Echelon is already installed* in the browser installer | It refuses to run twice on a configured site. Delete the `install` folder. |
| The sign-in page says *Too many failed sign-in attempts* | After 8 wrong sign-ins in 15 minutes from one address, that address must wait 15 minutes. Behind a proxy, see `ECH_TRUSTED_PROXIES` above. |
| *Locked out* page | Three wrong sign-ins in one browser session put the address on the Echelon blacklist. Another administrator removes it in the *Echelon Blacklist* card on **Site Admin**, or run `DELETE FROM ech_blacklist WHERE ip = 'the.address';` in the Echelon database. |
| Map pictures, logo or GeoLite2 cannot be saved | The web server's user cannot write to `lib/`, `images/maps/`, `images/custom/` or `mapcycle/`. Fix the folder permissions (Linux: group write for the web group; IIS: the `icacls` commands in B6). |
| E-mail is not sent | Work through the [E-mail](#e-mail) section; the installer's check line says whether a mail program exists. |
| A stray file such as `info.php` is left in the site | Delete it. It shows your PHP configuration to everyone. |

If you are stuck, [open an issue](https://github.com/Aciddrop75/Echelon-3/issues) and include the last lines of `lib/log.txt` (remove any password first).

---

*Echelon 3 is a fork of [Echelon 2](https://github.com/dkman123/Echelon-2) by dkman123, built on the work of WatchMiltan, Eire32 and the Big Brother Bot team. Licence: GNU GPL v3 or later. Guide version 3.4.1.*
