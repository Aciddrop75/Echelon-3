# Echelon 3

Web administration and investigation tool for [Big Brother Bot (B3)](http://bigbrotherbot.net) game servers — a rebuild of Echelon 2 for **PHP 8.1+** with a clean admin interface, a tile-board Map Config, a Leaflet / OpenStreetMap world map (optional MaxMind GeoLite2 city lookups), and an installer that backs up your current Echelon before replacing it.

## What is in this package

| Folder / file | What it is |
|---|---|
| `Echelon-3-User-Guide.pdf` | **Start here.** Illustrated guide: install, upgrade, add a game and server, Map Config, mapcycle, map downloads, troubleshooting |
| `echelon/` | The website itself (this is what goes on your web server) |
| `installer/install.sh` | **Linux installer**: finds your Echelon, backs up files + database, installs Echelon 3 cleanly, keeps your settings, checks the result, rolls back by itself if something fails |
| `installer/revert.sh` | **Linux revert**: puts the old version (and, if you want, its database) back |
| `installer/INSTALL-LINUX.md` | Step-by-step Linux guide (installer, options, nginx rules, manual fallback) |
| `installer/INSTALL-WINDOWS.md` | **Windows guide**: you do the files and database by hand, with every step and command written out |
| `installer/sql/` | `echelon-upgrade.sql` (safe to run more than once), `echelon-base-schema.sql` (new databases only) |
| `CHANGES.md` | What is new in Echelon 3, including the newest Map Config features (replace damaged map files, map blacklist, TGA pictures) that are newer than the PDF guide |
| `echelon/themes/README.md` | How to pick, make and share a theme (colours, font, corner roundness, your own CSS and logo) |
| `docs/` | The original Echelon 2 README (e-mail, plugin and game setup notes still apply) |

## Quick start

**Linux** (Debian/Ubuntu/RHEL family, Apache or nginx):

```bash
unzip Echelon-3.zip && cd Echelon-3/installer
sudo ./install.sh          # it asks only what it cannot find out itself
```

**Windows** (XAMPP / WAMP / IIS): follow `installer/INSTALL-WINDOWS.md` — back up, copy files, run one SQL script.

Either way, upgrading is safe to try: your old files and database are saved first, and going back is one command (Linux) or the "Going back" section of the Windows guide.

## Requirements

* PHP **8.1 or newer** (tested on 8.3) with `mysqli`, `gd`, `zip`, `fileinfo`, `mbstring`; `curl` for the optional map downloads (`curl` or `allow_url_fopen` for the GeoLite2 download)
* MySQL 5.7+ or MariaDB 10.3+
* Apache (`.htaccess` included), nginx (rules in the Linux guide) or IIS (`web.config` included)
* A browser with internet access, so the world map can load OpenStreetMap tiles

## Credits

Echelon is based on the work of WatchMiltan, Eire32 and the Big Brother Bot developers; Echelon 2 by dkman123 and contributors. Map tiles © OpenStreetMap contributors; maps by [Leaflet](https://leafletjs.com). GeoLite2 data is created by [MaxMind](https://www.maxmind.com) and used under its EULA when you enable it.


**Echelon 3** by Aciddrop (PHP 8.1+ port, new interface and themes, Map Config, installer, guides). The *Allow registration* switch was contributed by ForeverNight.

## Licence

Copyright (C) 2026 Aciddrop. The Echelon 3 work is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License, version 3 or (at your option) any later version. It is distributed without any warranty; see the `LICENSE` file. Code inherited from Echelon 2 remains the work of its original authors, `echelon/inc/geoip.php` is under the GNU LGPL 2.1 or later, and the libraries in `echelon/vendor/` keep their own licences.
