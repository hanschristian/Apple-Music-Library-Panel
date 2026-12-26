# Publishing on a server

This is for development, from a clone of the repository. To install the website without a terminal, see the [installation guide](install.md).

`tools/publish.sh` publishes the last commit from the Mac, over SSH. Nothing is edited on the server: what is changed there is lost with the next publication.

## Settings

Copy `publish.sample.env` as `.env` and fill it in. It is never committed. The server needs PHP 8.1 or later with the extensions of the [README](../README.md), `phar`, `rsync`, and SSH with a key.

## On the server

Everything is in `REMOTE_FOLDER`, outside the public folder:

| Name | What it is |
|---|---|
| `app/`, `app.previous/` | The program, and the one that there was before |
| `config.ini` | Settings. The first installation writes it, with a new `session_secret` |
| `data/` | Databases, images, cache and backups. A publication never replaces them |
| `backup-certificate.pem` | What encrypts the backups |
| `public.before/` | What the public folder had before the first switch. It can be deleted once it is not needed |

The public folder only has `.htaccess` and an `index.php` that opens the one of the program.

## The first time

1. `tools/publish.sh --install` sends the program, the database, the images and the account of the panel of this computer, and tries the website inside the server. Nothing is public yet.
2. `tools/publish.sh --switch` shows it. What was in the public folder is kept, and comes back by itself if the new website does not answer. `--switch-back` does the same at any moment.
3. `tools/publish.sh --cron` adds the cron jobs of the [analytics](analytics.md) and the backups, and leaves the other ones as they are.
4. `tools/publish.sh --agent` brings the [Mac agent](agent.md) to `var/agent`, with the address and the token of the server. It is the same file that the panel gives.

The passkeys have to be made again in the panel of the server, as each one is only for one address.

## Every other time

`tools/publish.sh` runs the tests, makes a backup, changes the program and asks for `health`. If the new version does not answer well, the previous one comes back by itself. `--rollback` does it by hand. The data stays as it is.

## Backups

A cron job makes one every night with `tools/backup.php`, and the last 14 are kept in the server. Each publication also brings the newest one to `var/backups` on this computer, and `tools/publish.sh --backup` brings it at any moment.

Only that one stays in `var/backups`: the older ones are deleted there once the new one is the same file as in the server and, if `var/backup-key` has the key, opens and reads whole. If not, all of them stay and the command says so. To keep an older one for longer, copy it to another folder.

A backup has both databases, `config.ini`, the images uploaded in the panel, the logos of the stations and the images of the playlists. The agent sends the covers and the photos again.

The first installation makes the key in `var/backup-key`. **`backup-key.pem` has to be kept in a password manager:** it is not on the server, and without it no backup can be opened.

To open one in a new folder, which also checks the databases:

```
php tools/backup_restore.php --key=var/backup-key var/backups/<file> <new folder>
```

Its `library.db` can then take the place of the one in use, with the website stopped. OpenSSL can also open it without this program:

```
openssl cms -decrypt -binary -inform DER -in <file> -inkey backup-key.pem -out backup.tar.gz
```

## Health

The address `health` answers 200 when everything works, and 503 when something does not, with a yes or no for each part: database, images, cache, panel, and the cron jobs of the analytics and the backups.

`.github/workflows/health.yml` asks for it twice an hour, and GitHub sends an email when it fails. To turn it on, write the address, such as `https://example.com/music/health`, in the variable `HEALTH_URL` of the repository, in Settings > Secrets and variables > Actions > Variables.

## The download of each version

`tools/package.sh` makes `var/package/apple-music-library-panel-<version>.zip` from the last commit: the program, and the public folder with an `index.php` that finds it. It is the file of the [installation guide](install.md). To offer it, make a release with it:

```
gh release create v<version> var/package/apple-music-library-panel-<version>.zip --title <version>
```
