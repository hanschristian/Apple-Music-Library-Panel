"""The listening history and the loved songs of Last.fm, from an export file in JSON.

Last.fm has no export of its own. Several websites make one from the name of the account, such as
https://mainstream.ghan.nl/export.html. Sending the same file again, or a newer one, adds only what is new.
"""
import json

from settings import Problem


def _text(value):
    if isinstance(value, dict):
        value = value.get("#text") or value.get("name")
    return str(value or "").strip()


def _items(node):
    """Everything with a name and an artist, wherever it is."""
    if isinstance(node, dict):
        if "name" in node and "artist" in node:
            yield node
        else:
            for value in node.values():
                yield from _items(value)
    elif isinstance(node, list):
        for value in node:
            yield from _items(value)


def read(path):
    """Records of a file by kind: plays or loved."""
    try:
        with open(path, encoding="utf-8") as fh:
            data = json.load(fh)
    except (OSError, ValueError) as error:
        raise Problem("lastfm_file", message=str(error)[:200]) from None
    records = {"plays": [], "loved": []}
    for item in _items(data):
        artist, title = _text(item["artist"]), _text(item["name"])
        date = item.get("date")
        at = int(date.get("uts") or 0) if isinstance(date, dict) else 0
        if not artist or not title:
            continue
        # Loved songs come without the field of the album.
        if "album" in item:
            if at > 0:                           # the song that was playing has no date
                records["plays"].append({"at": at, "artist": artist, "title": title, "album": _text(item["album"]),
                                         "source": "lastfm"})
        else:
            records["loved"].append({"artist": artist, "title": title, **({"at": at} if at else {})})
    if not records["plays"] and not records["loved"]:
        raise Problem("lastfm_file", message="No songs were found in it.")
    return {kind: rows for kind, rows in records.items() if rows}
