#!/bin/bash
# Starts the website on this Mac and opens it in the browser. Double click to run it.
# The address is base_url and base_path in config.ini. It goes on until the Mac is shut down.
cd "$(dirname "$0")" || exit 1
export PATH="$PATH:/opt/homebrew/bin:/usr/local/bin" PHP_CLI_SERVER_WORKERS=4

setting() { sed -n "s/^$1 *= *\"\{0,1\}\([^\"]*\)\"\{0,1\} *$/\1/p" config.ini | head -1; }
[ -f config.ini ] || { echo "config.ini is missing: copy config.sample.ini and fill it in."; exit 1; }
address="$(setting base_url)"
host="${address#*://}"

if curl -s -o /dev/null "$address"; then
    echo "The website is already running."
else
    mkdir -p var/logs
    nohup php -S "$host" public/index.php >> var/logs/website.log 2>&1 &
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        curl -s -o /dev/null "$address" && break
        sleep 0.5
    done
    curl -s -o /dev/null "$address" || { echo "It could not start:"; tail -5 var/logs/website.log; exit 1; }
    echo "The website is running."
fi
echo "$address$(setting base_path)"
open "$address$(setting base_path)"
