"""The library of the Music app, read with Apple's iTunesLibrary framework. Nothing is changed in it.

The framework has no favourites and no descriptions of playlists. Music itself is asked for them, only
when it is open: the last answer is kept for when it is not.

macOS asks for two permissions: Media & Apple Music, and Automation > Music.
"""
import json
import os
import subprocess
import unicodedata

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
    JSON.stringify({pid: song.persistentID(), title: song.name(), artist: song.artist(), album: song.album(),
                    length: Math.round(song.duration() || 0)});
}
"""


def script(text, seconds):
    try:
        done = subprocess.run(["/usr/bin/osascript", "-l", "JavaScript", "-e", text],
                              capture_output=True, text=True, timeout=seconds)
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
                             "genre": str(item.genre() or "") or None})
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
