# Installing the website

This guide puts the website and its control panel on a web hosting service, and loads the library of a Mac in it. It takes about ten minutes, plus the time of the first load. Nothing has to be written in a terminal.

## What is needed

| What | Details |
|---|---|
| A Mac | With macOS and the Music app, and the songs as files on that Mac: MP3, AAC, ALAC or AIFF. It has been tried on macOS 15 Sequoia. An Apple Music subscription is not needed, and songs that are only in the cloud are left out |
| Python 3.9 or later on the Mac | If it is missing, macOS offers to install its Command Line Tools, which have it |
| Web hosting with PHP 8.1 or later | With the extensions `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_sqlite` and `zlib`, and Apache or LiteSpeed with `mod_rewrite`. For nginx, see [below](#nginx) |
| SQLite 3.34 or later, with FTS5 | It comes inside PHP: there is no database to create |
| A folder outside the public one | The settings and the data go there. In most services, it is the folder that contains `public_html` |
| HTTPS | The Mac only sends the library with HTTPS |
| Optional: a Last.fm account | To add what was played before the website existed |

The installer checks everything that is of the server, and says what is missing.

Space on the server: about 15 MB for the program, and the covers and the database of the library. A library of 8,700 songs takes about 230 MB.

## 1. Download

Download `apple-music-library-panel-<version>.zip` from the [last version](https://github.com/hanschristian/Apple-Music-Library-Panel/releases/latest). The files called "Source code" are for development. Safari extracts it when it arrives: to have the ZIP file again, select the two folders in Finder and choose File > Compress. Inside there are two folders:

| Folder | What it is |
|---|---|
| `music-library-panel` | The program. It must not be in the public folder |
| `music` | The public folder of the website, with only three files |

## 2. Upload

With the file manager of the hosting service:

1. Upload the ZIP file to the folder that contains the public one, which is usually called `public_html`, `www` or `htdocs`, and extract it there.
2. Move the folder `music` into the public folder.

It has to end up like this:

```
music-library-panel/
    app/
public_html/
    music/
        .htaccess
        index.php
        not-ready.html
```

The file `.htaccess` is hidden: the file manager has an option to show hidden files.

If the hosting service has no file manager that extracts ZIP files, extract it on the Mac and upload both folders with an <abbr title="File Transfer Protocol">FTP</abbr> program.

**The address** of the website is the one of the folder: `https://example.com/music/`. For another one, change the name of the folder `music`. For a whole domain, such as `https://music.example.com/`, put its three files in the public folder of that domain.

## 3. Install

1. Open the address of the website, with `https://`. The installer appears.
2. Look at the list "The server". If something is missing, solve it and load the page again. The version of PHP and its extensions are chosen in the control panel of the hosting service.
3. In the file manager, open `install-code.txt`, which is now in the folder `music-library-panel`. Copy the code into the installer. This proves that the website is yours.
4. Choose the language, the email and the password of the control panel, and press **Install**.

The control panel opens in the section **Mac agent**. The installer has written `config.ini` and made the folder `data`, and from then on it is closed: `install/` no longer exists.

## 4. Load the library

The website is empty until the Mac sends the library. On the Mac:

1. In the section **Mac agent** of the control panel, press **Download the agent**.
2. Follow the section **Agent guide**, which is in every language of the interface: how to open it the first time, the permissions of macOS, how to install it so that it starts with the Mac, and how to remove it.

A library with thousands of songs takes some minutes. Then the website changes by itself when the library does.

To add the history of Last.fm, the same guide explains it in "History of Last.fm".

## 5. Make it yours

The title, the languages, the colours and the blocks of each page are in the [control panel](panel.md). Everything is seen at once.

Optional, and only with access to the cron jobs of the server:

- [Analytics](analytics.md), from the access log of the server.
- [Encrypted backups](publishing.md#backups). Without them, copy the folder `music-library-panel` now and then: `config.ini` and `data` are everything that is yours.

## Update

1. Download the new version and extract it over the old one, as in step 2. `config.ini` and `data` are not in the ZIP file, so they stay as they are.
2. Delete the new folder `music` that is left beside `music-library-panel`. The one in the public folder only has to be replaced when the [changelog](../CHANGELOG.md) says so.
3. Open the control panel once: it updates the database.

If the panel says that the agent of the Mac is old, download it again there.

## Remove

Use the last option of the menu of the agent on the Mac. Then delete `music-library-panel` and the public folder of the website. The music is not touched.

## If something fails

| What is seen | Reason |
|---|---|
| "Not ready yet" | The folder `music-library-panel` is not beside the public folder, or beside another one that contains it, or PHP is older than 8.1 |
| Error 404 in `install/` | The file `.htaccess` was not uploaded, or the server does not read it |
| "There is already data in the folder" | `config.ini` was deleted or moved. Put it back. The installer never writes over a website that exists |
| "Not available right now" | The error log of the hosting service has the reason |
| The password is lost | `php tools/panel_reset.php`, in the folder `app`, deletes the account and nothing else. The next visit to the panel creates another one and asks for the `session_secret` of `config.ini` |

## nginx

nginx does not read `.htaccess`. Every address of the website has to go to its `index.php`:

```
location /music/ {
    rewrite ^ /music/index.php last;
}
location = /music/index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/music/index.php;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

The path in `fastcgi_pass` is the one of PHP on that server.
