#!/bin/bash
# Menu of the agent. Double click to run it. The panel puts the texts in program/texts.sh, in its language.
# Everything is kept in FOLDER. The only thing outside it is the login item, if it is installed.
PROGRAM="$(cd "$(dirname "$0")/program" && pwd)" || exit 1
FOLDER="$HOME/Library/Application Support/Apple Music Library Panel"
NAME="apple-music-library-panel-agent"
ITEM="$HOME/Library/LaunchAgents/$NAME.plist"
PYTHON="$FOLDER/venv/bin/python"
IS_STOPPED=                                      # the login item, while its program is replaced
# shellcheck source=/dev/null
. "$PROGRAM/texts.sh"

say() { printf '\n%s\n' "$1"; }
ask() { printf '\n%s ' "$1"; read -r answer || exit 0; }
is_loaded() { launchctl print "gui/$(id -u)/$NAME" >/dev/null 2>&1; }
unload() {
    # macOS answers before the agent has ended, and refuses to load it again until then.
    is_loaded || return
    launchctl bootout "gui/$(id -u)/$NAME"
    for _ in {1..40}; do is_loaded || return; sleep 0.5; done
}

load() { launchctl bootstrap "gui/$(id -u)" "$ITEM"; }
# The login item goes on with the program and the website that it has now.
go_on() {
    [ -n "$IS_STOPPED" ] || return
    IS_STOPPED=
    load
}
trap go_on EXIT
# Address of the website in the settings of a folder
website() { sed -n 's/.*"address": *"\([^"]*\)".*/\1/p' "$1/config.json" 2>/dev/null; }

find_python() {
    # The one of Apple comes with its developer tools. Without them, macOS offers to install them.
    local python
    for python in /usr/bin/python3 /opt/homebrew/bin/python3 /usr/local/bin/python3; do
        [ "$python" = /usr/bin/python3 ] && ! xcode-select -p >/dev/null 2>&1 && continue
        [ -x "$python" ] && "$python" -c 'import sys; sys.exit(sys.version_info < (3, 9))' && echo "$python" && return
    done
    return 1
}

# An agent works for one website. The download of another one takes its place only when the person says so.
is_right_website() {
    local old new text
    old="$(website "$FOLDER")"
    new="$(website "$PROGRAM")"
    [ -z "$old" ] || [ "$old" = "$new" ] && return
    text="${T_other_website//\{old\}/$old}"
    ask "${text//\{new\}/$new}"
    [ "$answer" = 1 ]
}

prepare() {
    is_right_website || return 1
    mkdir -p -m 700 "$FOLDER" || return 1
    if is_loaded; then
        unload
        IS_STOPPED=1
    fi
    rm -rf "$FOLDER/program"
    cp -R "$PROGRAM" "$FOLDER/program" || return 1
    xattr -dr com.apple.quarantine "$FOLDER/program" 2>/dev/null
    (umask 077 && cat "$PROGRAM/config.json" > "$FOLDER/config.json") || return 1
    rm -f "$FOLDER/program/config.json"
    cmp -s "$PROGRAM/requirements.txt" "$FOLDER/venv/installed.txt" && [ -x "$PYTHON" ] && return 0
    say "$T_installing"
    local python
    python="$(find_python)" || { say "$T_no_python"; xcode-select --install 2>/dev/null; return 1; }
    rm -rf "$FOLDER/venv"
    "$python" -m venv "$FOLDER/venv" && "$PYTHON" -m pip install --quiet --upgrade pip \
        && "$PYTHON" -m pip install --quiet -r "$PROGRAM/requirements.txt" \
        && cp "$PROGRAM/requirements.txt" "$FOLDER/venv/installed.txt" && return 0
    say "$T_not_installed"
    return 1
}

agent() { "$PYTHON" "$FOLDER/program/agent.py" "$@"; }

start_here() {
    is_loaded && { say "$T_running"; return; }
    prepare || return
    say "$T_started_here"
    # Control and C stops the agent and not this menu.
    trap : INT
    agent run
    trap - INT
}

install_item() {
    prepare || return
    unload
    IS_STOPPED=
    # The name of this file is the one in System Settings > General > Login Items.
    local launcher="$FOLDER/$NAME" path
    printf '#!/bin/bash\ncd "$(dirname "$0")" && exec venv/bin/python program/agent.py run\n' > "$launcher"
    chmod 700 "$launcher"
    mkdir -p "$(dirname "$ITEM")"
    path="${FOLDER//&/&amp;}"
    cat > "$ITEM" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key><string>$NAME</string>
    <key>ProgramArguments</key><array><string>$path/$NAME</string></array>
    <key>RunAtLoad</key><true/>
    <key>KeepAlive</key><true/>
    <key>ThrottleInterval</key><integer>60</integer>
    <key>ProcessType</key><string>Background</string>
    <key>StandardOutPath</key><string>/dev/null</string>
    <key>StandardErrorPath</key><string>$path/errors.log</string>
</dict>
</plist>
PLIST
    if load; then say "$T_installed"; else say "$T_not_installed"; fi
}

stop() {
    unload
    say "$T_stopped"
}

song_ids() {
    prepare || return
    say "$T_checking"
    agent ids check || return
    ask "$T_ids_question"
    case "$answer" in
        1) ask "$T_backup"; [ "$answer" = 1 ] && agent ids write ;;
        2) ask "$T_backup"; [ "$answer" = 1 ] && agent ids remove ;;
    esac
}

lastfm() {
    local file
    prepare || return
    file="$(osascript -e 'POSIX path of (choose file of type {"public.json"})' 2>/dev/null)" || return
    agent lastfm "$file"
}

covers() {
    prepare || return
    say "$T_reading_covers"
    agent covers || say "$T_no_covers"
}

remove() {
    ask "$T_remove_question"
    [ "$answer" = 1 ] || return
    unload
    rm -f "$ITEM"
    rm -rf "$FOLDER"
    say "$T_removed"
}

while true; do
    go_on
    if is_loaded; then say "$T_title · $T_state_on"; else say "$T_title · $T_state_off"; fi
    [ -f "$FOLDER/config.json" ] && website "$FOLDER"
    printf '  1  %s\n  2  %s\n  3  %s\n  4  %s\n  5  %s\n  6  %s\n  7  %s\n  8  %s\n' \
        "$T_start" "$T_install" "$T_stop" "$T_ids" "$T_lastfm" "$T_covers" "$T_remove" "$T_close"
    ask "$T_choose"
    case "$answer" in
        1) start_here ;;
        2) install_item ;;
        3) stop ;;
        4) song_ids ;;
        5) lastfm ;;
        6) covers ;;
        7) remove ;;
        8) exit 0 ;;
    esac
done
