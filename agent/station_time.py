"""For how long each radio station plays in Music on this Mac. Music only counts how many times.

Each time that a station is played is a row: when it started, and its seconds so far. The website keeps the longest one that
it gets of each start, so a row can be sent again while it grows, or after a time without a connection.

As in plays.py, only the main process writes the file "station-time". The one that sends them notes in "station-time-sent"
how many seconds of each row the website has.
"""
import settings

LONGEST_GAP = 60                                 # more than this between two looks, and the Mac was asleep
LONGEST_PAUSE = 30 * 60                          # after this, it is another row


def _load():
    return settings.load("station-time", {"on": None, "rows": []})


def _is_sent(row, sent):
    return sent.get(str(row["at"]), 0) >= row["seconds"]


def note(playing, now):
    """Called every few seconds with the station that plays, or None."""
    state, sent = _load(), settings.load("station-time-sent", {})
    on, rows = state["on"], state["rows"]
    if not on and not playing:
        return
    if on:
        rows[-1]["seconds"] += max(0, min(now - on["seen"], LONGEST_GAP))
    station = playing and {"station": playing["pid"] or "", "stream": playing["stream"]}
    is_same = on and station and now - on["seen"] <= LONGEST_PAUSE \
        and (rows[-1]["station"] or rows[-1]["stream"]) == (station["station"] or station["stream"])
    if station and not is_same:
        rows.append(dict(station, at=now, seconds=0))
    # The last one is still growing when a station plays.
    kept = [row for i, row in enumerate(rows) if (station and i == len(rows) - 1) or (row["seconds"] and not _is_sent(row, sent))]
    settings.save("station-time", {"on": {"seen": now} if station else None, "rows": kept})


def waiting():
    """Rows with seconds that the website does not have yet."""
    sent = settings.load("station-time-sent", {})
    return [row for row in _load()["rows"] if row["seconds"] and not _is_sent(row, sent)]


def mark_sent(rows):
    if rows:
        here = {str(row["at"]) for row in _load()["rows"]}
        sent = {at: seconds for at, seconds in settings.load("station-time-sent", {}).items() if at in here}
        settings.save("station-time-sent", dict(sent, **{str(row["at"]): row["seconds"] for row in rows}))
