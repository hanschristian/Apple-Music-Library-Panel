"""Tags and picture of an audio file.

The file goes before Music, which does not read again the tags that another program changes.
"""
import hashlib
import os
import re

import mutagen

import song_ids

# Fields of a song by frame of ID3. The first frame with a text counts.
FRAMES = {
    "title": ("TIT2",), "artist": ("TPE1",), "album_artist": ("TPE2",), "album": ("TALB",), "genre": ("TCON",),
    "grouping": ("GRP1", "TIT1"), "composer": ("TCOM",), "lyricist": ("TEXT",), "conductor": ("TPE3",),
    "remixer": ("TPE4",), "label": ("TPUB",), "copyright": ("TCOP",), "isrc": ("TSRC",), "musical_key": ("TKEY",),
    "bpm": ("TBPM",), "track": ("TRCK",), "disc": ("TPOS",), "work": ("TIT1",), "language": ("TLAN",),
}

# The same by description of a TXXX frame, in upper case.
DESCRIPTIONS = {
    "language": ("TLAN", "LANGUAGE"),
    "lyrics": ("LYRICS", "UNSYNCEDLYRICS"),
    "original_year": ("ORIGINALYEAR", "ORIGINALDATE", "ORIGINAL YEAR", "ORIGINALRELEASEDATE"),
    "catalog_number": ("CATALOGNUMBER", "DISCOGS_CATALOG", "CATALOG", "LABELNO"),
    "label": ("LABEL", "DISCOGS_LABEL"),
    "discogs_release": ("DISCOGS_RELEASE_ID",),
    "discogs_master": ("DISCOGS_MASTER_RELEASE_ID", "DISCOGS_MASTER_ID"),
    "release_country": ("RELEASECOUNTRY", "COUNTRY", "DISCOGS_COUNTRY"),
    "media": ("MEDIATYPE",),
}

ATOMS = {
    "title": "\xa9nam", "artist": "\xa9ART", "album_artist": "aART", "album": "\xa9alb", "genre": "\xa9gen",
    "grouping": "\xa9grp", "composer": "\xa9wrt", "comments": "\xa9cmt", "lyrics": "\xa9lyr", "copyright": "cprt",
    "work": "\xa9wrk",
}
FREE_ATOMS = {
    "language": ("LANGUAGE", "TLAN"), "label": ("LABEL", "publisher"), "catalog_number": ("CATALOGNUMBER",),
    "isrc": ("ISRC",), "original_year": ("ORIGINALYEAR", "ORIGINALDATE"), "lyricist": ("LYRICIST",),
    "conductor": ("CONDUCTOR",), "remixer": ("REMIXER",), "release_country": ("RELEASECOUNTRY",),
    "musical_key": ("initialkey",),
    "discogs_release": ("DISCOGS_RELEASE_ID",), "discogs_master": ("DISCOGS_MASTER_RELEASE_ID", "DISCOGS_MASTER_ID"),
}

LYRICS_TIME = re.compile(r"^\s*\[(\d+:\d+(?:[.:]\d+)?|[a-z]+:[^\]]*)\]\s*", re.I)
CONTROL = re.compile("[\x01-\x08\x0b\x0c\x0e-\x1f\x7f-\x9f\ufffe\uffff]")


def read(path):
    """Fields of docs/import-format.md, with uid and cover_hash when the file has them.

    A file that cannot be read gives only {"error": reason}.
    """
    try:
        audio = mutagen.File(path)
    except Exception as error:  # noqa: BLE001  damaged files fail in many ways
        return {"error": str(error)}
    if audio is None:
        return {"error": "unknown format"}
    info = audio.info
    fields = {
        "length": round(getattr(info, "length", 0) or 0, 3),
        "bitrate": int((getattr(info, "bitrate", 0) or 0) / 1000) or None,
        "sample_rate": getattr(info, "sample_rate", None),
        "codec": _codec(info),
        "size": os.path.getsize(path),
    }
    tags = audio.tags
    if tags is None:
        return fields
    fields.update(_frames(tags) if hasattr(tags, "getall") else _atoms(tags))
    picture = _picture(tags)
    if picture:
        fields["cover_hash"] = hashlib.sha1(picture).hexdigest()
    fields["uid"] = song_ids.id_of(tags)
    for name in ("track", "disc"):
        fields[name], fields[name + "_total"] = _pair(fields.get(name))
    fields["original_year"] = _year(fields.get("original_year"))
    fields["lyrics"] = _lyrics(fields.get("lyrics"))
    try:
        fields["bpm"] = int(round(float(fields.get("bpm") or 0))) or None
    except ValueError:
        fields["bpm"] = None
    clean = {k: CONTROL.sub("", v.replace("\0", "/")).strip() if isinstance(v, str) else v for k, v in fields.items()}
    return {k: v for k, v in clean.items() if v not in (None, "")}


def picture(path):
    """The picture inside a file, or None."""
    try:
        return _picture(mutagen.File(path).tags)
    except Exception:  # noqa: BLE001
        return None


def _picture(tags):
    if tags is None:
        return None
    if hasattr(tags, "getall"):
        pictures = tags.getall("APIC")
        front = [p for p in pictures if p.type == 3]
        return (front or pictures)[0].data if pictures else None
    covers = tags.get("covr")
    return bytes(covers[0]) if covers else None


def is_comment(frame):
    """Programs keep data of their own as comments."""
    return not (frame.desc or "").lower().startswith(("itun", "id3v1", "musicmatch"))


def in_order(frames):
    """Comments or lyrics of a file, the one that counts first.

    Files can have several, and Music puts them in another order when it writes: it uses the one in English,
    whatever the language of the text is.
    """
    return sorted(frames, key=lambda f: (_text(f) is None, bool(f.desc), (f.lang or "").lower() != "eng", f.HashKey))


def _frames(tags):
    fields = {}
    for name, frames in FRAMES.items():
        fields[name] = next(filter(None, (_text(tags.get(f)) for f in frames)), None)
    if fields["work"] == fields["grouping"]:
        fields["work"] = None
    fields["year"] = next(filter(None, (_year(_text(tags.get(f))) for f in ("TDRC", "TYER", "TDRL"))), None)
    fields["original_year"] = _text(tags.get("TDOR")) or _text(tags.get("TORY"))
    comments = in_order(c for c in tags.getall("COMM") if is_comment(c))
    fields["comments"] = _text(comments[0]) if comments else None
    fields["lyrics"] = next((f.text for f in in_order(tags.getall("USLT"))), None)
    described = {}
    for frame in tags.getall("TXXX"):
        described.setdefault((frame.desc or "").upper(), _text(frame))
    for name, descriptions in DESCRIPTIONS.items():
        fields[name] = fields.get(name) or next(filter(None, map(described.get, descriptions)), None)
    return fields


def _atoms(tags):
    fields = {name: "/".join(filter(None, (str(v).strip() for v in tags.get(atom) or []))) for name, atom in ATOMS.items()}
    fields["year"] = _year((tags.get("\xa9day") or [None])[0])
    fields["track"], fields["disc"] = tags.get("trkn"), tags.get("disk")
    fields["bpm"] = (tags.get("tmpo") or [None])[0]
    for name, atoms in FREE_ATOMS.items():
        for atom in atoms:
            value = tags.get("----:com.apple.iTunes:" + atom)
            if value and not fields.get(name):
                fields[name] = bytes(value[0]).decode("utf-8", "replace")
    return fields


def _codec(info):
    name = type(info).__name__
    if name == "MP4Info":
        return "ALAC" if (getattr(info, "codec", "") or "").lower().startswith("alac") else "AAC"
    return {"MPEGInfo": "MP3"}.get(name, name.replace("Info", "").upper())


def _text(frame):
    texts = [str(v).strip() for v in getattr(frame, "text", None) or []]
    return "/".join(filter(None, texts)) or None


def _pair(value):
    """"3/12" or [(3, 12)] as (3, 12)."""
    if isinstance(value, list):
        value = "/".join(map(str, value[0])) if value else ""
    first, _, second = str(value or "").partition("/")
    numbers = [re.match(r"\s*(\d+)", part) for part in (first, second)]
    return tuple(int(n.group(1)) or None if n else None for n in numbers)


def _year(text):
    found = re.search(r"1[0-9]{3}|20[0-9]{2}", str(text or ""))
    return int(found.group(0)) if found else None


def _lyrics(text):
    """Without the times of the synchronised ones."""
    lines = []
    for line in (text or "").replace("\r\n", "\n").replace("\r", "\n").split("\n"):
        while LYRICS_TIME.match(line):
            line = LYRICS_TIME.sub("", line, count=1)
        lines.append(line.rstrip())
    return re.sub(r"\n{3,}", "\n\n", "\n".join(lines).strip()) or None
