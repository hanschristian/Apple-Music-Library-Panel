#!/bin/bash
# Publishes the website on a server, over SSH, from the last commit. Described in docs/publishing.md.
#
#   tools/publish.sh              the program: tests, backup, change, and back again if it does not work
#   tools/publish.sh --rollback   the program that there was before the last publication
#   tools/publish.sh --backup     brings the newest encrypted backup to var/backups, and deletes the older ones there
#   tools/publish.sh --settings <thing>...           shows what these settings of this computer would change there
#   tools/publish.sh --settings=<code> <thing>...    changes it, after a backup. The code is the one that the line above gives
#
# The first time, in this order:
#   tools/publish.sh --install    program, settings, database and images, outside the public folder
#   tools/publish.sh --switch     shows it in the public folder, and keeps what was there
#   tools/publish.sh --cron       cron jobs of the analytics and the backups
#   tools/publish.sh --agent      brings the Mac agent, with the address and the token, to var/agent
#   tools/publish.sh --switch-back   what was in the public folder before
# shellcheck disable=SC2016  # the server and PHP read those variables, not this script
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$PATH:/opt/homebrew/bin:/usr/local/bin"

stop() { echo "STOPPED: $1" >&2; exit 1; }
say() { printf '\n%s\n' "$1"; }
[ -f .env ] || stop "there is no .env. Copy publish.sample.env and fill it in."
set -a
# shellcheck source=/dev/null
. ./.env
set +a
for name in SSH_HOST REMOTE_FOLDER REMOTE_PUBLIC REMOTE_PHP ADDRESS; do
    [ -n "${!name:-}" ] || stop "$name is missing in .env."
done
for name in REMOTE_FOLDER REMOTE_PUBLIC; do
    case "/${!name}/" in *//*|*/./*|*/../*|*[!A-Za-z0-9._/-]*) stop "$name is not a folder inside the home folder." ;; esac
done
SSH=(ssh -o BatchMode=yes -o ConnectTimeout=15)
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Runs on the server what comes in the standard input, with the folders already known.
remote() {
    { printf 'set -euo pipefail\nF="$HOME/%s"; P="$HOME/%s"; PHP=%q\n' "$REMOTE_FOLDER" "$REMOTE_PUBLIC" "$REMOTE_PHP"; cat; } \
        | "${SSH[@]}" "$SSH_HOST" bash -s
}

works() {
    # A server can take a minute to see that a PHP file has changed.
    local answer=""
    for _ in $(seq 25); do
        answer="$(curl -sS --max-time 20 "${ADDRESS}health" 2>&1 || true)"
        case "$answer" in *'"status":"ok","version":"'"$1"'"'*) curl -fsS --max-time 30 -o /dev/null "$ADDRESS" && return 0 ;; esac
        sleep 4
    done
    echo "Last answer: ${answer:0:300}" >&2
    return 1
}

version() { sed -n "s/.*const VERSION = '\([0-9.]*\)'.*/\1/p" "$1"; }

# The program of the last commit in app.new, on the server.
upload() {
    [ -z "$(git status --porcelain --untracked-files=no)" ] || stop "there are changes without a commit."
    say "Testing..."
    php tools/i18n.php --check
    php tests/run.php
    mkdir "$WORK/app"
    git archive HEAD LICENSE agent languages public sql src templates tools | tar -x -C "$WORK/app"
    # Some servers refuse a PHP file that others can write.
    find "$WORK/app" -type d -exec chmod 755 {} +
    find "$WORK/app" -type f -exec chmod 644 {} +
    say "Sending the program..."
    rsync -rlptz --delete -e "${SSH[*]}" "$WORK/app/" "$SSH_HOST:$REMOTE_FOLDER/app.new/"
}

# New pages from now on. The old ones are deleted with the next change of the data.
FORGET='mkdir -p "$F/data/cache/pages"; printf %s "p$(date +%s)" > "$F/data/cache/pages/generation"'

swap_back() {
    remote <<REMOTE
[ -d "\$F/app.previous" ] || { echo "There is no previous program." >&2; exit 1; }
mv "\$F/app" "\$F/app.swap"; mv "\$F/app.previous" "\$F/app"; mv "\$F/app.swap" "\$F/app.previous"
$FORGET
REMOTE
}

publish() {
    upload
    say "Backup and change..."
    remote <<REMOTE
[ -d "\$F/app" ] || { echo "The website is not installed. Start with --install." >&2; exit 1; }
"\$PHP" "\$F/app/tools/backup.php" --verbose
"\$PHP" "\$F/app.new/tools/db_install.php"
rm -rf "\$F/app.previous"
mv "\$F/app" "\$F/app.previous"; mv "\$F/app.new" "\$F/app"
cp "\$F/app/public/.htaccess" "\$P/.htaccess"
$FORGET
REMOTE
    if works "$(version "$WORK/app/src/Render/App.php")"; then
        # Until the server has seen that every file has changed, it can keep pages that mix both versions.
        say "Waiting a minute to make the pages again..."
        sleep 60
        remote <<< "$FORGET"
        say "Published: $ADDRESS"
    else
        swap_back
        stop "the new version did not work, and the previous one is back."
    fi
}

install() {
    local base local_db images analytics part
    remote <<'REMOTE' || stop "the server is not ready."
[ ! -e "$F/config.ini" ] || { echo "It is already installed." >&2; exit 1; }
"$PHP" -r 'foreach (["curl", "gd", "intl", "mbstring", "openssl", "pdo_sqlite", "Phar"] as $e) { extension_loaded($e) || exit("PHP has no $e.\n"); } PHP_VERSION_ID >= 80100 || exit("PHP is too old.\n"); echo "ready\n";' | grep -x ready
umask 077
mkdir -p "$F/data/images" "$F/data/cache" "$F/data/logs" "$F/data/backups"
REMOTE
    setting() { php -r 'require "src/autoload.php"; echo (new MusicLibrary\Config())->get($argv[1], $argv[2]);' "$1" "$2"; }
    local_db="$(setting storage database)"; images="$(setting storage images)"; analytics="$(setting storage analytics)"
    [ -f "$local_db" ] || stop "there is no database on this computer."
    upload

    say "Copying the database..."
    # The copy does not have the open sessions, which are of another address.
    php -r 'require "src/autoload.php"; use MusicLibrary\Storage\Db;
        (new Db($argv[1]))->copyTo($argv[2]); $db = new Db($argv[2]);
        foreach (["sessions", "passkeys", "attempts", "agent_batches", "agent_jobs"] as $table) { $db->run("DELETE FROM $table"); }
        $db->run("DELETE FROM agent WHERE name = ?", ["key"]); $db->run("PRAGMA wal_checkpoint(TRUNCATE)");' "$local_db" "$WORK/library.db"
    if [ -f "$analytics" ]; then
        php -r 'require "src/autoload.php"; (new MusicLibrary\Storage\Db($argv[1]))->copyTo($argv[2]);' "$analytics" "$WORK/analytics.db"
    fi
    [ -f var/backup-key/backup-key.pem ] || php tools/backup_restore.php --new-key=var/backup-key
    cp var/backup-key/backup-certificate.pem "$WORK/"

    # The path of the home folder is only known by the server.
    base="$(printf %s "$ADDRESS" | sed -E 's#^(https?://[^/]+)/.*#\1#')"
    {
        printf '[site]\nenvironment = "production"\nbase_url = "%s"\nbase_path = "%s"\ndefault_language = "%s"\n' \
            "$base" "${ADDRESS#"$base"}" "$(setting site default_language)"
        printf '\n[storage]\ndatabase = "@F@/data/library.db"\nimages = "@F@/data/images"\ncache = "@F@/data/cache"\nlogs = "@F@/data/logs"\n'
        if [ -n "${ACCESS_LOG:-}" ]; then
            printf 'analytics = "@F@/data/analytics.db"\naccess_log = "@H@/%s"\n' "$ACCESS_LOG"
            [ -z "${ACCESS_LOG_ARCHIVE:-}" ] || printf 'access_log_archive = "@H@/%s"\n' "$ACCESS_LOG_ARCHIVE"
            [ -z "${ACCESS_LOG_ROTATED:-}" ] || printf 'access_log_rotated = "@H@/%s"\n' "$ACCESS_LOG_ROTATED"
        fi
        printf '\n[security]\nsession_secret = "%s"\n' "$(php -r 'echo bin2hex(random_bytes(32));')"
        printf '\n[backup]\nfolder = "@F@/data/backups"\ncertificate = "@F@/backup-certificate.pem"\nkeep = "14"\n'
    } > "$WORK/config.ini"
    chmod 600 "$WORK"/*.*
    for part in library.db analytics.db; do
        [ ! -f "$WORK/$part" ] || rsync -pz -e "${SSH[*]}" "$WORK/$part" "$SSH_HOST:$REMOTE_FOLDER/data/$part"
    done
    say "Sending the images..."
    rsync -rltz --exclude .DS_Store -e "${SSH[*]}" "$images/" "$SSH_HOST:$REMOTE_FOLDER/data/images/"
    rsync -p -e "${SSH[*]}" "$WORK/backup-certificate.pem" "$SSH_HOST:$REMOTE_FOLDER/backup-certificate.pem"
    rsync -p -e "${SSH[*]}" "$WORK/config.ini" "$SSH_HOST:$REMOTE_FOLDER/config.part"
    say "Trying it inside the server..."
    remote <<'REMOTE' || stop "it does not work on the server yet. The public folder has not been changed."
sed -i "s#@F@#$F#g; s#@H@#$HOME#g" "$F/config.part"
chmod 700 "$F"; chmod 600 "$F/config.part"
rm -rf "$F/app"; mv "$F/app.new" "$F/app"
mv "$F/config.part" "$F/config.ini"
failed() { mv "$F/config.ini" "$F/config.part"; exit 1; }
"$PHP" "$F/app/tools/db_install.php" || failed
[ ! -f "$F/data/analytics.db" ] || "$PHP" "$F/app/tools/analytics_update.php" --verbose --own="${SSH_CLIENT%% *}" || failed
"$PHP" "$F/app/tools/backup.php" --verbose || failed
mkdir -p "$F/public.new"
printf "<?php\nrequire '%s/app/public/index.php';\n" "$F" > "$F/public.new/index.php"
cp "$F/app/public/.htaccess" "$F/public.new/.htaccess"
chmod 755 "$F/public.new"; chmod 644 "$F/public.new/index.php" "$F/public.new/.htaccess"
# The same request that the web server will make, without the web server.
"$PHP" -r '
    $_SERVER = ["REQUEST_METHOD" => "GET", "HTTPS" => "on", "HTTP_HOST" => $argv[2], "REQUEST_URI" => $argv[3]] + $_SERVER;
    ob_start(); register_shutdown_function(static function () {
        $page = ob_get_clean(); $code = http_response_code();
        echo $page, "\n"; fwrite(STDERR, "answer: $code\n"); });
    require $argv[1];' "$F/public.new/index.php" "$(sed -n 's#^base_url = "https*://\(.*\)"#\1#p' "$F/config.ini")" \
    "$(sed -n 's#^base_path = "\(.*\)"#\1#p' "$F/config.ini")health" | grep '"status":"ok"' || failed
REMOTE
    say "Installed. The public folder has not been changed: that is --switch."
}

switch_to_new() {
    remote <<REMOTE
[ -f "\$F/public.new/index.php" ] || { echo "There is nothing to switch to." >&2; exit 1; }
[ ! -e "\$F/public.before" ] || { echo "public.before already exists." >&2; exit 1; }
$FORGET
[ ! -e "\$P" ] || mv "\$P" "\$F/public.before"
mv "\$F/public.new" "\$P"
REMOTE
    if works "$(version src/Render/App.php)"; then
        say "The new website is at $ADDRESS"
    else
        switch_back
        stop "the new website did not work, and what there was before is back."
    fi
}

switch_back() {
    remote <<'REMOTE'
[ -d "$F/public.before" ] || { echo "There is nothing to go back to." >&2; exit 1; }
[ ! -e "$F/public.new" ] || { echo "public.new already exists." >&2; exit 1; }
mv "$P" "$F/public.new"; mv "$F/public.before" "$P"
REMOTE
    say "What there was before is back at $ADDRESS"
}

cron() {
    remote <<'REMOTE'
crontab -l > "$F/crontab.before" 2>/dev/null || true
{
    grep -v '# apple-music-library-panel$' "$F/crontab.before" || true
    [ ! -f "$F/data/analytics.db" ] || echo "17 * * * * $PHP $F/app/tools/analytics_update.php # apple-music-library-panel"
    echo "41 4 * * * $PHP $F/app/tools/backup.php # apple-music-library-panel"
} | crontab -
crontab -l | grep '# apple-music-library-panel$'
REMOTE
}

# The same file as in the server and, where the key is, one that opens and reads whole. Nothing decrypted is written.
is_good_backup() {
    [ -s "$1" ] && [ "$(php -r 'echo hash_file("sha256", $argv[1]);' "$1")" = "$2" ] || return 1
    [ -f var/backup-key/backup-key.pem ] || return 0
    openssl cms -decrypt -binary -inform DER -in "$1" -inkey var/backup-key/backup-key.pem | tar -tzf - > /dev/null
}

# Only the newest backup stays on this computer. The server keeps its own ones.
bring_backup() {
    local answer newest sum old
    answer="$(remote <<'REMOTE'
newest="$(ls "$F/data/backups" | grep -E '^music-library-[0-9]{8}-[0-9]{6}\.tar\.gz\.cms$' | tail -1)"
echo "$newest $("$PHP" -r 'echo hash_file("sha256", $argv[1]);' "$F/data/backups/$newest")"
REMOTE
)" || stop "there are no backups on the server, or it does not answer. The ones in var/backups have not been changed."
    newest="${answer% *}"; sum="${answer##* }"
    [[ "$newest" =~ ^music-library-[0-9]{8}-[0-9]{6}\.tar\.gz\.cms$ ]] || stop "the server did not give the name of a backup."
    mkdir -p var/backups
    rsync -tc -e "${SSH[*]}" "$SSH_HOST:$REMOTE_FOLDER/data/backups/$newest" "var/backups/$newest" \
        || stop "the backup could not be brought. The older ones are still in var/backups."
    is_good_backup "var/backups/$newest" "$sum" \
        || stop "var/backups/$newest is not a good copy. The older ones are still in var/backups."
    for old in var/backups/music-library-[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9].tar.gz.cms; do
        if [ -f "$old" ] && [[ "${old##*/}" < "$newest" ]]; then rm -f "$old"; fi
    done
    echo "var/backups/$newest"
}

# Only what is named, and never the database: see src/Panel/Transfer.php.
settings() {
    local code="$1"
    shift
    [ $# -gt 0 ] || stop "name what has to be taken, such as site.title or blocks.*."
    [[ "$code" =~ ^[0-9a-f]*$ ]] || stop "that is not the code of a plan."
    php tools/settings.php pack "$WORK/settings" "$@"
    if [ -n "$code" ]; then
        say "Backup..."
        remote <<'REMOTE'
"$PHP" "$F/app/tools/backup.php" --verbose
REMOTE
        bring_backup
    fi
    rsync -rltz --delete -e "${SSH[*]}" "$WORK/settings/" "$SSH_HOST:$REMOTE_FOLDER/settings.new/"
    say "Settings..."
    remote <<REMOTE
trap 'rm -rf "\$F/settings.new"' EXIT
if [ -n "$code" ]; then
    "\$PHP" "\$F/app/tools/settings.php" apply "\$F/settings.new" "$code"
else
    "\$PHP" "\$F/app/tools/settings.php" plan "\$F/settings.new"
fi
REMOTE
}

bring_agent() {
    remote <<'REMOTE'
"$PHP" "$F/app/tools/agent_download.php" "$F/data/agent.zip"
REMOTE
    rm -rf var/agent
    (umask 077; mkdir -p var/agent)
    rsync -p -e "${SSH[*]}" "$SSH_HOST:$REMOTE_FOLDER/data/agent.zip" var/agent/agent.zip
    echo 'rm "$F/data/agent.zip"' | remote
    unzip -q var/agent/agent.zip -d var/agent
    rm var/agent/agent.zip
    ls -d "$PWD"/var/agent/*/*.command
}

case "${1:-}" in
    '') publish; bring_backup ;;
    --install) install ;;
    --switch) switch_to_new ;;
    --switch-back) switch_back ;;
    --cron) cron ;;
    --agent) bring_agent ;;
    --backup) bring_backup ;;
    --settings) settings '' "${@:2}" ;;
    --settings=*) settings "${1#*=}" "${@:2}" ;;
    --rollback) swap_back; echo "The previous program is back. The data has not been changed." ;;
    *) stop "unknown option $1." ;;
esac
