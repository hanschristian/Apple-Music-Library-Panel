"""From what Music and the files have to the records that the website wants, and only the ones that changed."""
import hashlib
import json
import os
import uuid

import lists
import settings
import tags
from settings import Problem

# Fields that change by listening. Alone, they do not hurry a synchronisation.
USAGE = ("play_count", "skip_count", "last_played_at")

# With more songs gone than this share, a disk is probably missing. The panel has to accept it.
MOST_REMOVED = 0.1
FEW = 20


def read_files(songs):
    """Tags by path. A file is read again only when its size or its date changes."""
    old = settings.load("tags", {})
    new = {}
    for song in songs:
        path = song["path"]
        if path is None or path in new:
            continue
        try:
            info = os.stat(path)
        except OSError:
            continue
        stamp = [info.st_size, info.st_mtime]
        known = old.get(path)
        new[path] = known if known and known["stamp"] == stamp else {"stamp": stamp, "tags": tags.read(path)}
    settings.save("tags", new)
    return {path: entry["tags"] for path, entry in new.items()}


def merge(songs):
    """Music can have the same file twice. One file is one song, with the plays of both entries.

    Returns the songs, and the persistent ID that stays by the one that does not.
    """
    first, merged = {}, {}
    for song in sorted(songs, key=lambda s: (s["added_at"] or 1 << 40, s["pid"])):
        kept = first.setdefault(song["path"], song)
        if kept is song:
            continue
        merged[song["pid"]] = kept["pid"]
        for field in ("play_count", "skip_count"):
            kept[field] += song[field]
        for field in ("last_played_at", "rating"):
            kept[field] = max(kept[field] or 0, song[field] or 0) or None
        for field in ("loved", "album_loved", "compilation"):
            kept[field] = kept[field] or song[field]
    return [song for song in songs if song["pid"] not in merged], merged


def assign_ids(songs, files, server):
    """Own ID of each song by persistent ID (docs/song-ids.md).

    In this order: the one in its tags, the one that this Mac gave to the song or to its file, the one of
    the website for the same persistent ID, and a new one.
    """
    saved = settings.load("ids", {})
    by_pid = {entry["pid"]: uid for uid, entry in saved.items()}
    by_path = {entry["path"]: uid for uid, entry in saved.items()}
    by_server = {entry[1]: uid for uid, entry in server.items() if entry[1]}
    ids, used = {}, set()

    def give(song, uid):
        if uid and uid not in used and song["pid"] not in ids:
            ids[song["pid"]] = uid
            used.add(uid)

    # A copy of a file has the ID of the original, which is the one with the shorter name.
    ordered = sorted(songs, key=lambda s: (len(s["path"]), s["path"]))
    for source in (lambda s: files[s["path"]].get("uid"), lambda s: by_pid.get(s["pid"]),
                   lambda s: by_path.get(s["path"]), lambda s: by_server.get(s["pid"]),
                   lambda s: str(uuid.uuid4())):
        for song in ordered:
            give(song, source(song))
    settings.save("ids", {ids[s["pid"]]: {"pid": s["pid"], "path": s["path"]} for s in songs})
    return ids


def song_record(uid, song, file):
    music = song["music"]
    record = {k: v for k, v in file.items() if k not in ("uid", "error")}
    for field in ("title", "artist", "album", "genre", "year", "length"):
        record[field] = record.get(field) or music.get(field)
    record["artist"] = record["artist"] or record.get("album_artist") or music.get("album_artist")
    record["album_artist"] = record.get("album_artist") or music.get("album_artist") or record["artist"]
    if not all(record[f] for f in ("title", "artist", "album_artist", "album")):
        return None
    record.update({field: song[field] for field in ("play_count", "skip_count", "last_played_at", "added_at",
                                                    "rating", "loved", "album_loved", "compilation")})
    record.update(id=uid, persistent_id=song["pid"], has_cover="cover_hash" in file)
    return {k: v for k, v in record.items() if v not in (None, "", False)}


def playlist_records(playlists, ids, merged, stations):
    records = []
    for playlist in playlists:
        record = {k: v for k, v in playlist.items() if v}
        if playlist["kind"] != "folder":
            items = playlist["items"]
            if items and all(item in stations for item in items):
                continue                         # the stations have a page of their own
            kept = [merged.get(item, item) for item in items]
            twice = set(merged) | set(merged.values())
            kept = [item for i, item in enumerate(kept) if item not in twice or item not in kept[:i]]
            record["items"] = [ids.get(item, item) for item in kept if item in ids or item in stations]
        if record.get("name"):
            records.append(record)
    return records


def sign(record):
    """The record with the hash that the website gives back in its manifest."""
    text = json.dumps(record, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    return dict(record, sent=hashlib.sha1(text.encode("utf-8")).hexdigest()[:16])


def read(library, server):
    """Everything that the website should have, from the answer of music.load() and the manifest.

    Returns the records by kind, and the songs of Music that are left out.
    """
    files = read_files(library["songs"])
    songs = [s for s in library["songs"] if s["path"] in files and "error" not in files[s["path"]]]
    songs, merged = merge(songs)
    ids = assign_ids(songs, files, server["songs"])
    records = {
        "stations": [{k: v for k, v in s.items() if v} for s in library["stations"] if s["name"] and s["stream"]],
        "songs": list(filter(None, (song_record(ids[s["pid"]], s, files[s["path"]]) for s in songs))),
    }
    # The ones that the agent keeps for the website are already there.
    own = set(lists.saved()["made"].values())
    playlists = [p for p in library["playlists"] if p["id"] not in own]
    records["playlists"] = playlist_records(playlists, ids, merged, {s["id"] for s in records["stations"]})
    sent = {r["persistent_id"] for r in records["songs"]}
    left_out = [s for s in library["songs"] if s["pid"] not in sent and s["pid"] not in merged]
    return {kind: [sign(r) for r in items] for kind, items in records.items()}, left_out


def differences(records, server, accept=False):
    """The records that the website does not have like this, and the IDs of the ones that left."""
    changed, removed = {}, {}
    for kind, items in records.items():
        known = {uid: v[0] if isinstance(v, list) else v for uid, v in server[kind].items()}
        changed[kind] = [r for r in items if r["id"] not in known or known[r["id"]] != r["sent"]]
        here = {r["id"] for r in items}
        removed[kind] = [uid for uid in known if uid not in here]
    if not records["songs"]:
        raise Problem("no_songs")
    gone = len(removed["songs"])
    if not accept and gone > FEW and gone > MOST_REMOVED * len(server["songs"]):
        raise Problem("many_missing", n=gone, total=len(server["songs"]))
    return {k: v for k, v in changed.items() if v}, {k: v for k, v in removed.items() if v}


def core(record):
    """Hash of a song without what changes by listening."""
    return sign({k: v for k, v in record.items() if k not in USAGE and k != "sent"})["sent"]


def is_only_usage(changed, removed, cores):
    """Whether songs were only listened to since the last time, which also changes the smart playlists."""
    return not removed and not changed.get("stations") \
        and all(p["kind"] == "smart" for p in changed.get("playlists", [])) \
        and all(cores.get(s["id"]) == core(s) for s in changed.get("songs", []))
