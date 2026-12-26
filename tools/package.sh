#!/bin/bash
# Makes the download that is installed by following docs/install.md, from the last commit.
#
#   tools/package.sh   writes var/package/apple-music-library-panel-<version>.zip
set -euo pipefail
cd "$(dirname "$0")/.."

version="$(git show HEAD:src/Render/App.php | sed -n "s/.*const VERSION = '\([0-9.]*\)'.*/\1/p")"
file="$PWD/var/package/apple-music-library-panel-$version.zip"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

mkdir -p "$work/music-library-panel/app" "$work/music"
git archive HEAD LICENSE CHANGELOG.md agent config.sample.ini docs languages public sql src templates tools \
    | tar -x -C "$work/music-library-panel/app"
# If the folder ends up inside the public one, Apache does not show it either.
cp "$work/music-library-panel/app/src/.htaccess" "$work/music-library-panel/.htaccess"
mv "$work/music-library-panel/app/tools/package/index.php" "$work/music-library-panel/app/tools/package/not-ready.html" "$work/music/"
rm -r "$work/music-library-panel/app/tools/package" "$work/music-library-panel/app/tools/package.sh" \
    "$work/music-library-panel/app/tools/publish.sh"
cp "$work/music-library-panel/app/public/.htaccess" "$work/music/.htaccess"
find "$work" -type d -exec chmod 755 {} +
find "$work" -type f -exec chmod 644 {} +
mkdir -p "$(dirname "$file")"
rm -f "$file"
(cd "$work" && zip -qrX "$file" music-library-panel music)
echo "$file"
