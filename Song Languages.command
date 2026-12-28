#!/bin/bash
# Corrects the language of the songs in their files: tools/song_languages.py. Double click to run it.
# It uses the Python of the Mac agent, which has to be installed.
cd "$(dirname "$0")" || exit 1
PYTHON="$HOME/Library/Application Support/Apple Music Library Panel/venv/bin/python"
[ -x "$PYTHON" ] || { echo "Install the Mac agent first: this program needs what it has."; exit 1; }

languages() { "$PYTHON" tools/song_languages.py "$@"; }

while true; do
    printf '\nLanguage of the songs\n\n'
    echo "1. Look for what is wrong, without changing anything, and open the list"
    echo "2. Write the languages of the list in the files (it asks first)"
    echo "3. Undo the last time"
    echo "4. Quit"
    printf '\nNumber: '
    read -r answer || exit 0
    echo
    case "$answer" in
        1) languages check && open var/languages/languages.csv ;;
        2) languages write ;;
        3) languages undo ;;
        4) exit 0 ;;
    esac
done
