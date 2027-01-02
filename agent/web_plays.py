"""What the owner has played on the website, added to the plays of Music (docs/agent.md).

Nothing is added twice: before Music is told, the file "web-plays" gets how many plays each song has to end with. If the
agent stops in the middle, or the website does not get the answer, the next time it finds them there.
"""
import time

import music
import settings
from settings import Problem, log

EVERY = 3600
KINDS = {"song": "fileTracks", "station": "urlTracks"}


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
