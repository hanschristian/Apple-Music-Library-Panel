"""The library of the Music app, read with Apple's iTunesLibrary framework.

It is only changed by the functions at the end, for the orders of the panel (orders.py).

The framework has no favourites and no descriptions of playlists. Music itself is asked for them, only
when it is open: the last answer is kept for when it is not.

macOS asks for two permissions: Media & Apple Music, and Automation > Music.
"""
import json
import os
import subprocess
import tempfile
import time
import unicodedata

import playlist_covers
import settings
from settings import Problem

SONG = 2                                         # ITLibMediaItemMediaKindSong
ADDRESS = 2                                      # ITLibMediaItemLocationTypeURL
SMART, FOLDER = 1, 3                             # ITLibPlaylistKind
LIBRARY = os.path.expanduser("~/Music/Music/Music Library.musiclibrary/Library.musicdb")

FAVOURITES = r"""
var music = Application("Music");
if (!music.running() && !%s) { "closed"; } else {
    var songs = music.libraryPlaylists[0].tracks, lists = music.userPlaylists;
    var ids = songs.persistentID(), loved = songs.favorited(), albums = songs.albumFavorited();
    var names = lists.persistentID(), texts = lists.description(), descriptions = {};
    names.forEach(function (id, i) { if (texts[i]) descriptions[id] = texts[i]; });
    JSON.stringify({
        loved: ids.filter(function (id, i) { return loved[i]; }),
        album_loved: ids.filter(function (id, i) { return albums[i]; }),
        descriptions: descriptions
    });
}
"""

PLAYING = r"""
var music = Application("Music");
if (!music.running() || music.playerState() !== "playing") { "null"; } else {
    var song = music.currentTrack;
    var said = {pid: song.persistentID(), title: song.name(), artist: song.artist(), album: song.album(),
                length: Math.round(song.duration() || 0)};
    try { said.stream = music.currentStreamURL() || ""; } catch (error) { said.stream = ""; }
    // Some radio stations play without that address. They have no length, and the library has their own.
    if (!said.stream && !said.length) {
        try {
            var stations = music.libraryPlaylists[0].urlTracks.whose({persistentID: said.pid});
            said.stream = stations.length ? stations[0].address() || "" : "";
        } catch (error) {}
    }
    // A radio station says what it plays, or nothing.
    try { said.on_air = said.stream ? music.currentStreamTitle() || "" : ""; } catch (error) { said.on_air = ""; }
    JSON.stringify(said);
}
"""

PAUSE = r"""
var music = Application("Music");
if (music.running() && music.playerState() === "playing") music.pause();
!music.running() || music.playerState() !== "playing";
"""


def script(text, seconds, data=None):
    """Runs a script of JavaScript for Automation. It gets data as JSON in the standard input."""
    try:
        done = subprocess.run(["/usr/bin/osascript", "-l", "JavaScript", "-e", text], capture_output=True, text=True,
                              timeout=seconds, input=None if data is None else json.dumps(data))
    except (OSError, subprocess.SubprocessError) as error:
        return None, str(error)
    return (done.stdout.strip(), "") if done.returncode == 0 else (None, done.stderr.strip())


def playing():
    """The song that plays now, or None. Music is never opened for this."""
    answer, _ = script(PLAYING, 10)
    try:
        return json.loads(answer or "null")
    except ValueError:
        return None


def pause():
    """Returns whether nothing plays now."""
    return script(PAUSE, 10)[0] == "true"


def favourites():
    saved = settings.load("favourites")
    # Music is opened only the first time, when there is no earlier answer.
    answer, error = script(FAVOURITES % ("false" if saved else "true"), 120)
    if answer and answer.startswith("{"):
        saved = json.loads(answer)
        settings.save("favourites", saved)
    elif answer != "closed":
        settings.log("Music did not say which songs are loved: %s" % (error or "no answer")[:200])
    return saved or {"loved": [], "album_loved": [], "descriptions": {}}


def _id(number):
    return "%016X" % number.unsignedLongLongValue() if number is not None else None


def _time(date):
    return int(date.timeIntervalSince1970()) if date is not None else None


def load():
    """Songs, stations and playlists as Music has them."""
    try:
        from iTunesLibrary import ITLibrary
    except ImportError as error:
        raise Problem("not_installed", message=str(error)) from None
    library, error = ITLibrary.libraryWithAPIVersion_error_("1.1", None)
    if library is None:
        raise Problem("music_access", message=str(error)[:300])
    known = favourites()
    loved, album_loved = set(known["loved"]), set(known["album_loved"])
    songs, stations = [], []
    for item in library.allMediaItems():
        if item.mediaKind() != SONG:
            continue
        pid, place = _id(item.persistentID()), item.location()
        is_file = place is not None and place.isFileURL()
        if item.locationType() == ADDRESS and place is not None and not is_file:
            stations.append({"id": pid, "name": str(item.title() or ""), "stream": str(place.absoluteString()),
                             "genre": str(item.genre() or "") or None, "loved": pid in loved,
                             "play_count": int(item.playCount() or 0), "last_played_at": _time(item.lastPlayedDate())})
            continue
        album, artist = item.album(), item.artist()
        songs.append({
            "pid": pid,
            "path": unicodedata.normalize("NFC", str(place.path())) if is_file else None,
            "play_count": int(item.playCount() or 0),
            "skip_count": int(item.skipCount() or 0),
            "last_played_at": _time(item.lastPlayedDate()),
            "added_at": _time(item.addedDate()),
            "rating": None if item.isRatingComputed() else int(item.rating() or 0) or None,
            "loved": pid in loved,
            "album_loved": pid in album_loved,
            "compilation": bool(album.isCompilation()) if album is not None else False,
            # For the fields that the file does not have.
            "music": {
                "title": _text(item.title()),
                "artist": _text(artist.name()) if artist is not None else None,
                "album_artist": _text(album.albumArtist()) if album is not None else None,
                "album": _text(album.title()) if album is not None else None,
                "genre": _text(item.genre()),
                "year": int(item.year() or 0) or None,
                "length": (item.totalTime() or 0) / 1000.0,
            },
        })
    playlists = []
    for item in library.allPlaylists():
        if item.isMaster() or item.distinguishedKind() != 0 or not item.isVisible():
            continue
        pid = _id(item.persistentID())
        playlists.append({
            "id": pid,
            "parent": _id(item.parentID()),
            "kind": {FOLDER: "folder", SMART: "smart"}.get(item.kind(), "manual"),
            "name": str(item.name() or ""),
            "description": known["descriptions"].get(pid),
            "items": [_id(i.persistentID()) for i in item.items() if i.mediaKind() == SONG],
        })
    covers = playlist_covers.hashes([p["id"] for p in playlists])
    for playlist in playlists:
        playlist["cover"] = covers.get(playlist["id"])
    return {"songs": songs, "stations": stations, "playlists": playlists}


def _text(value):
    return str(value) if value else None


def changed_at():
    """When Music last wrote its library, or 0 when it is not in its usual place."""
    try:
        return os.stat(LIBRARY).st_mtime
    except OSError:
        return 0


def region():
    """Country of the settings of the Mac, such as PT."""
    done = subprocess.run(["/usr/bin/defaults", "read", "-g", "AppleLocale"], capture_output=True, text=True)
    code = done.stdout.strip().split("@")[0].rpartition("_")[2].upper()
    return code if len(code) == 2 and code.isalpha() else "US"


# Changes that the panel asks for

INPUT = r"""
ObjC.import("Foundation");
var input = JSON.parse(ObjC.unwrap($.NSString.alloc.initWithDataEncoding(
    $.NSFileHandle.fileHandleWithStandardInput.readDataToEndOfFile, $.NSUTF8StringEncoding)));
var music = Application("Music");
function song(pid) {
    return music.libraryPlaylists[0].fileTracks.whose({persistentID: pid})()[0] || null;
}
"""

# Music reads the file again, and is told what it did not take from it: a genre that is not in the file any
# more stays in Music, for example.
CHANGE = INPUT + r"""
var NAMES = {title: "name", artist: "artist", album_artist: "albumArtist", album: "album", genre: "genre",
    grouping: "grouping", composer: "composer", comments: "comment", lyrics: "lyrics", work: "work", year: "year",
    track: "trackNumber", track_total: "trackCount", disc: "discNumber", disc_total: "discCount", bpm: "bpm",
    loved: "favorited", album_loved: "albumFavorited", rating: "rating"};
var OWN = ["loved", "album_loved", "rating"];
JSON.stringify(input.map(function (item) {
    var old = {};
    try {
        var track = song(item.pid);
        if (!track) return {error: "missing"};
        if (!Object.keys(item.values).length ||
                Object.keys(item.values).some(function (field) { return OWN.indexOf(field) < 0; })) {
            music.refresh(track);
        }
        Object.keys(item.values).forEach(function (field) {
            var name = NAMES[field], value = item.values[field];
            if (!name) return;
            var now = track[name]();
            if (field === "rating" && track.ratingKind() === "computed") now = 0;
            if (OWN.indexOf(field) >= 0) old[field] = field === "rating" ? now || null : now;
            if (value === null) value = typeof now === "number" ? 0 : "";
            var plain = function (v) { return typeof v === "string" ? v.replace(/\r\n?/g, "\n").trim() : v; };
            if (plain(now) !== plain(value)) track[name] = value;
        });
        return {old: old};
    } catch (error) { return {old: old, error: String(error.message || error)}; }
}));
"""

STATE = 'var music = Application("Music"); music.running() ? music.playerState() : "closed";'

MAKE = INPUT + r"""
var list = music.make({new: "userPlaylist", withProperties: {name: input.name}});
list.persistentID();
"""

# Folders are not among the user playlists.
FIND = r"""
function playlist(pid) {
    return music.playlists.whose({persistentID: pid})()[0] || null;
}
"""

# What is already in the playlist stays, so that it can go on after a stop.
FILL = INPUT + FIND + r"""
var list = playlist(input.playlist), left = [];
input.songs.forEach(function (pid) {
    var track = song(pid);
    if (track) music.duplicate(track, {to: list}); else left.push(pid);
});
JSON.stringify(left);
"""

COUNT = INPUT + FIND + r"""
var list = playlist(input.playlist);
JSON.stringify(list ? list.tracks.length : null);
"""

DELETE = INPUT + FIND + r"""
var list = playlist(input.playlist);
if (list) music.delete(list);
"true";
"""

# What a playlist or a folder had before, and then its new values.
CHANGE_LIST = INPUT + FIND + r"""
var list = playlist(input.playlist), values = input.values, old = {}, error = "";
if (!list) { "null"; } else {
    try {
        ["name", "description"].forEach(function (field) {
            if (!(field in values)) return;
            old[field] = list[field]() || null;
            if (old[field] !== values[field]) list[field] = values[field] || "";
        });
        if ("folder" in values) {
            var parent = function () {
                try { return playlist(input.playlist).parent().persistentID(); } catch (nothing) { return null; }
            };
            var before = parent();
            if (before !== values.folder) {
                // Music has no command to take a playlist out of its folder, only to take it to another one.
                if (!values.folder) throw new Error("top_level");
                var folder = playlist(values.folder);
                if (!folder) throw new Error("no_folder");
                music.move(list, {to: folder});
                // It can do nothing without an error.
                if (parent() !== values.folder) throw new Error("not_moved");
            }
            old.folder = before;
        }
    } catch (problem) { error = String(problem.message || problem); }
    JSON.stringify({old: old, error: error});
}
"""

MAKE_FOLDER = INPUT + r"""
var folder = music.make({new: "folderPlaylist", withProperties: {name: input.name}});
folder.persistentID();
"""

# A folder that has something inside stays.
IS_EMPTY = INPUT + FIND + r"""
var count = 0, id = input.playlist;
music.playlists().forEach(function (list) {
    try { if (list.parent().persistentID() === id) count++; } catch (nothing) { }
});
JSON.stringify(count === 0);
"""

CHANGE_STATION = INPUT + r"""
var track = music.libraryPlaylists[0].urlTracks.whose({persistentID: input.station})()[0] || null, old = {}, error = "";
if (!track) { "null"; } else {
    try {
        Object.keys(input.values).forEach(function (field) {
            var name = {name: "name", genre: "genre", description: "description", comment: "comment", loved: "favorited"}[field];
            if (!name) return;
            var is = typeof input.values[field] === "boolean";
            old[field] = is ? track[name]() : track[name]() || null;
            if (old[field] !== input.values[field]) track[name] = is ? input.values[field] : input.values[field] || "";
        });
    } catch (problem) { error = String(problem.message || problem); }
    JSON.stringify({old: old, error: error});
}
"""

# Music has no command to make a station, but it opens the list of a file. Then it plays it, without a sound here, and
# puts it in a new playlist, which is not wanted.
MAKE_STATION = INPUT + r"""
if (music.playerState() === "playing") { "playing"; } else {
    var library = music.libraryPlaylists[0], found = [], error = "";
    var stations = library.urlTracks.persistentID(), lists = music.userPlaylists.persistentID(), muted = music.mute();
    var other = function (before) { return function (id) { return before.indexOf(id) < 0; }; };
    music.mute = true;
    try {
        music.add([Path(input.file)]);
    } catch (problem) { error = String(problem.message || problem); }
    for (var i = 0; i < 40 && !found.length; i++) {
        delay(0.25);
        found = library.urlTracks.persistentID().filter(other(stations));
    }
    for (i = 0; i < 20 && music.playerState() !== "playing"; i++) delay(0.25);
    try { music.stop(); } catch (nothing) {}
    delay(0.5);
    music.mute = muted;
    music.userPlaylists.persistentID().filter(other(lists)).forEach(function (id) {
        var list = music.userPlaylists.whose({persistentID: id})()[0];
        if (list && list.tracks.length === 1 && list.tracks[0].persistentID() === found[0]) music.delete(list);
    });
    JSON.stringify({pid: found[0] || null, error: error});
}
"""

# How many plays some songs and stations have. With a count and a time, they get them first, unless they have more already:
# only with exact, for a copy that is put back, can they get fewer.
PLAYS = INPUT + r"""
var seconds = function (date) { return date ? Math.floor(date.getTime() / 1000) : 0; };
JSON.stringify(input.map(function (item) {
    try {
        var track = music.libraryPlaylists[0][item.kind].whose({persistentID: item.pid})()[0];
        if (!track) return {error: "missing"};
        if (item.exact) {
            if (track.playedCount() !== item.count) track.playedCount = item.count;
            if (item.at && seconds(track.playedDate()) !== item.at) track.playedDate = new Date(item.at * 1000);
        } else if (item.count) {
            if (track.playedCount() < item.count) track.playedCount = item.count;
            // Without the date, the play is there all the same.
            try { if (seconds(track.playedDate()) < item.at) track.playedDate = new Date(item.at * 1000); } catch (error) {}
        }
        return {count: track.playedCount(), at: seconds(track.playedDate())};
    } catch (error) { return {error: String(error.message || error)}; }
}));
"""

SONGS_AT_ONCE = 50


def _ask(text, seconds, data=None):
    answer, error = script(text, seconds, data)
    if answer is None:
        raise Problem("no_music", message=error[:300])
    return answer


def open_hidden():
    """Opens Music behind the other apps. Returns whether it was open already."""
    if _ask(STATE, 30) != "closed":
        return True
    subprocess.run(["/usr/bin/open", "-gj", "-a", "Music"], capture_output=True)
    for _ in range(30):
        time.sleep(1)
        if script("Application('Music').libraryPlaylists[0].name()", 30)[0]:
            return False
    raise Problem("no_music", message="")


def close_hidden():
    """Closes Music, unless somebody has started to listen to it."""
    if script(STATE, 30)[0] in ("stopped", "paused"):
        script('Application("Music").quit()', 60)


def change(items):
    """items: pid and values by field. Returns, for each one, what only Music had before, or the error."""
    return json.loads(_ask(CHANGE, 60 + 10 * len(items), items))


def plays(items):
    """items: pid, kind (fileTracks or urlTracks) and, to change them, count, at and exact. Returns count and at, or the error."""
    return json.loads(_ask(PLAYS, 60 + 5 * len(items), items))


def make_playlist(name):
    """Returns its persistent ID."""
    return _ask(MAKE, 60, {"name": name})


def has_playlist(pid):
    return json.loads(_ask(COUNT, 60, {"playlist": pid})) is not None


def fill_playlist(pid, songs):
    """Adds the songs that are not there yet, in order."""
    start = json.loads(_ask(COUNT, 60, {"playlist": pid})) or 0
    for at in range(start, len(songs), SONGS_AT_ONCE):
        part = songs[at:at + SONGS_AT_ONCE]
        _ask(FILL, 60 + 5 * len(part), {"playlist": pid, "songs": part})


def delete_playlist(pid):
    _ask(DELETE, 60, {"playlist": pid})


# Playlists, folders and stations

def _changed(answer):
    """What there was before, and the error or nothing."""
    data = json.loads(answer)
    if data is None:
        raise Problem("no_list")
    return data["old"], data["error"]


def change_list(pid, values):
    """values: name, description and folder, which is the persistent ID of a folder or None.

    The error is top_level when it is in a folder and has to be in none: only a person can do that in Music.
    """
    return _changed(_ask(CHANGE_LIST, 60, {"playlist": pid, "values": values}))


def change_station(pid, values):
    return _changed(_ask(CHANGE_STATION, 60, {"station": pid, "values": values}))


def has_station(pid):
    return plays([{"pid": pid, "kind": "urlTracks"}])[0].get("error") != "missing"


def make_station(name, address):
    """Returns its persistent ID. What plays is never stopped for this."""
    with tempfile.TemporaryDirectory(dir="/tmp") as folder:
        file = os.path.join(os.path.realpath(folder), "station.pls")
        with open(file, "w", encoding="utf-8") as text:
            text.write("[playlist]\nNumberOfEntries=1\nFile1=%s\nTitle1=%s\nLength1=-1\nVersion=2\n"
                       % (" ".join(address.split()), " ".join(name.split())))
        answer = _ask(MAKE_STATION, 90, {"file": file})
    if answer == "playing":
        raise Problem("playing")
    made = json.loads(answer)
    if not made["pid"]:
        raise Problem("no_station", message=made["error"])
    return made["pid"]


def make_folder(name):
    return _ask(MAKE_FOLDER, 60, {"name": name})


def is_empty(pid):
    return json.loads(_ask(IS_EMPTY, 120, {"playlist": pid}))
