"""Songs played in Music on this Mac, as Last.fm counts them: 30 seconds, and half the song or 4 minutes.

Only the main process writes the file "plays". The one that sends them notes in "plays-sent" up to where.
"""
import settings

LONGEST_PAUSE = 30 * 60
LONGEST_GAP = 60                                 # more than this between two looks, and the Mac was asleep
KEEP = 7 * 86400


def _new(playing, now):
    return dict(playing, at=now, seen=now, heard=0, paused=False, noted=False) if playing else None


def note(playing, now):
    """Called every few seconds with the song that plays, or None."""
    state = settings.load("plays", {"song": None, "rows": []})
    song = state["song"]
    if not song and not playing:
        return
    if song:
        if not song["paused"]:
            song["heard"] += min(now - song["seen"], LONGEST_GAP)
        if not song["noted"] and song["heard"] >= max(30, min((song["length"] or 480) / 2, 240)):
            song["noted"] = True
            state["rows"].append({k: song[k] for k in ("at", "pid", "artist", "title", "album")})
        is_same = playing and playing["pid"] == song["pid"]
        is_over = now - song["seen"] > LONGEST_PAUSE
        is_again = is_same and song["length"] and song["heard"] >= song["length"]
        if is_over or is_again or (playing and not is_same):
            song = _new(playing, now)
        else:
            if playing or not song["paused"]:
                song["seen"] = now
            song["paused"] = not playing
    else:
        song = _new(playing, now)
    sent = settings.load("plays-sent", 0)
    rows = [r for r in state["rows"] if r["at"] > sent or r["at"] > now - KEEP]
    settings.save("plays", {"song": song, "rows": rows})


def waiting():
    """Plays that the website does not have yet."""
    sent = settings.load("plays-sent", 0)
    return [r for r in settings.load("plays", {"rows": []})["rows"] if r["at"] > sent]


def records(rows):
    uids = {entry["pid"]: uid for uid, entry in settings.load("ids", {}).items()}
    for row in rows:
        if row["artist"] and row["title"]:
            record = {"at": row["at"], "artist": row["artist"], "title": row["title"], "album": row["album"] or "",
                      "source": "music"}
            yield dict(record, song=uids[row["pid"]]) if row["pid"] in uids else record


def mark_sent(rows):
    if rows:
        settings.save("plays-sent", max(r["at"] for r in rows))
