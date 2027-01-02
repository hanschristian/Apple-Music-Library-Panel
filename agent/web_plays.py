"""What the owner has played on the website, added to the plays of Music (docs/agent.md).

Nothing is added twice: before Music is told, the file "web-plays" gets how many plays each song has to end with. If the
agent stops in the middle, or the website does not get the answer, the next time it finds them there.

The website and Music have the same plays. Where the website has more, as with the ones of Last.fm, Music gets its number,
which is a total and not a sum: doing it twice changes nothing. Where Music has more, the synchronisation takes it there.
"""
import json
import os
import time

import music
import settings
from settings import Problem, log

EVERY = 3600
KINDS = {"song": "fileTracks", "station": "urlTracks"}
AT_ONCE = 50
MANY = 20                                        # with more than these to change, there is a copy of the plays first


def next_time():
    return settings.load("web-plays-at", 0) + EVERY


def bring(website):
    """Adds to Music what waits. Returns the IDs that the website can forget, and by persistent ID the plays and last date."""
    settings.save("web-plays-at", time.time())
    known = settings.load("ids", {})
    if not known:
        return [], {}                            # the first synchronisation is not done: no song can be found
    groups, done = {}, []
    for item in website.call("plays")["items"]:
        pid = known.get(item["uid"], {}).get("pid") if item["kind"] == "song" else item["uid"]
        if pid:
            groups.setdefault(pid, {"kind": KINDS[item["kind"]], "items": []})["items"].append(item)
        else:
            done.append(item["id"])              # it has left Music
    if not groups:
        return done, {}
    try:
        was_open = music.open_hidden()
        try:
            return _add(groups, done)
        finally:
            if not was_open:
                music.close_hidden()
    except Problem as problem:
        log("The plays of the website wait: %s" % problem)
        return done, {}


def _add(groups, done):
    journal = settings.load("web-plays", {})
    asked = [{"pid": pid, "kind": group["kind"]} for pid, group in groups.items()]
    for item, there in zip(asked, music.plays(asked)):
        if there.get("error"):
            continue
        entry = journal.get(item["pid"], {"ids": [], "count": there["count"]})
        new = [i["id"] for i in groups[item["pid"]]["items"] if i["id"] not in entry["ids"]]
        journal[item["pid"]] = {"ids": entry["ids"] + new, "count": max(entry["count"], there["count"]) + len(new)}
    settings.save("web-plays", journal)
    wanted = [dict(item, count=journal[item["pid"]]["count"], at=max(i["at"] for i in groups[item["pid"]]["items"]))
              if item["pid"] in journal else item for item in asked]
    counts, refused = {}, []
    for item, there in zip(wanted, music.plays(wanted)):
        ids = [i["id"] for i in groups[item["pid"]]["items"]]
        if there.get("error") == "missing":
            done += ids
        elif there.get("error") or there["count"] < item.get("count", 1 << 40):
            refused.append(item["pid"])
            log("Plays of the website not added to %s: %s" % (item["pid"], there.get("error") or "Music did not take them"))
        else:
            done += ids
            counts[item["pid"]] = (there["count"], there["at"])
    settings.save("web-plays", {pid: entry for pid, entry in journal.items() if pid not in refused})
    return done, counts


def level(website, library):
    """Takes to Music the plays of what the website has counted more times. Returns them by persistent ID, with the last date."""
    known = settings.load("ids", {})
    # What plays now is counted by Music when it ends.
    playing = ((settings.load("plays") or {}).get("song") or {}).get("pid")
    songs, same_file = {s["pid"]: s for s in library["songs"]}, {}
    now = {s.get("pid") or s["id"]: s.get("play_count") or 0 for s in library["songs"] + library["stations"]}
    for song in library["songs"]:
        same_file[song["path"]] = same_file.get(song["path"], 0) + song["play_count"]
    wanted = []
    for item in website.call("counts")["items"]:
        pid, count = item["uid"], item["count"]
        if item["kind"] == "song":
            pid = known.get(pid, {}).get("pid")
            if pid not in songs or pid == playing:
                continue
            # The website has the plays of every entry of the same file together.
            count -= same_file[songs[pid]["path"]] - songs[pid]["play_count"] if songs[pid]["path"] else 0
        if count > now.get(pid, count):
            wanted.append({"pid": pid, "kind": KINDS[item["kind"]], "count": count, "at": item["at"] or 0})
    counts, refused = {}, 0
    if not wanted:
        return counts
    try:
        was_open = music.open_hidden()
        try:
            if len(wanted) > MANY:
                back_up(library)
            for at in range(0, len(wanted), AT_ONCE):
                part = wanted[at:at + AT_ONCE]
                for item, there in zip(part, music.plays(part)):
                    if there.get("error") or there["count"] < item["count"]:
                        refused += 1
                    else:
                        counts[item["pid"]] = (there["count"], there["at"])
        finally:
            if not was_open:
                music.close_hidden()
    except Problem as problem:
        log("The plays of Music wait: %s" % problem)
    log("Plays as on the website: %d in Music, %d not taken" % (len(counts), refused))
    return counts


def back_up(library):
    """A copy of the plays and the last date of everything in Music. Returns its file."""
    os.makedirs(settings.path("backups"), mode=0o700, exist_ok=True)
    file = settings.path("backups", time.strftime("plays-%Y%m%d-%H%M%S.json"))
    items = [{"pid": s.get("pid") or s["id"], "kind": KINDS["song" if "pid" in s else "station"],
              "count": s.get("play_count") or 0, "at": s.get("last_played_at") or 0}
             for s in library["songs"] + library["stations"]]
    with open(file + ".new", "w", encoding="utf-8") as copy:
        json.dump(items, copy)
    os.replace(file + ".new", file)
    log("Copy of the plays of Music: %s" % file)
    return file


def restore(file):
    """Puts back the plays of a copy, also where they were fewer. Returns how many songs and stations were different."""
    library = music.load()
    now = {s.get("pid") or s["id"]: s["play_count"] for s in library["songs"] + library["stations"]}
    with open(file, encoding="utf-8") as copy:
        items = [dict(i, exact=True) for i in json.load(copy) if now.get(i["pid"], i["count"]) != i["count"]]
    back_up(library)
    return sum("error" not in there for at in range(0, len(items), AT_ONCE) for there in music.plays(items[at:at + AT_ONCE]))


def complete(library, counts):
    """What was just added, also if the library does not say it yet."""
    for item in library["songs"] + library["stations"]:
        count, at = counts.get(item.get("pid") or item.get("id"), (0, 0))
        if count:
            item["play_count"] = max(item.get("play_count") or 0, count)
            item["last_played_at"] = max(item.get("last_played_at") or 0, at or 0) or None


def send_again(records, server, counts):
    """The website needs what Music says now of what it forgets, also if an earlier synchronisation has sent it."""
    for kind, name in (("songs", "persistent_id"), ("stations", "id")):
        for record in records[kind]:
            if record[name] in counts and record["id"] in server[kind]:
                server[kind][record["id"]] = None


def mark_sent(done):
    """The website has forgotten them."""
    gone = set(done)
    journal = settings.load("web-plays", {})
    settings.save("web-plays", {pid: entry for pid, entry in journal.items() if not gone.issuperset(entry["ids"])})
