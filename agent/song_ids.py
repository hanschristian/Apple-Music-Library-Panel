"""Own ID of every song, written in the tags of its audio file.

The website knows each song by this ID, so it stays the same song when the file is renamed, moved,
tagged again or added again to Music.

    python3 song_ids.py check  PATH...               what is missing; changes nothing
    python3 song_ids.py write  PATH... [--ids FILE]  adds an ID to the files that have none
    python3 song_ids.py remove PATH...               takes the IDs out again

PATH is an audio file or a folder. --ids is a JSON file {"<id>": {"path": "<file>"}} with IDs that
are already in use. The ID is a UUID in the field MUSIC_LIBRARY_ID: a TXXX frame in MP3 and AIFF,
a free-form atom in M4A. After each write the file is read again; if its audio or any other tag is
not the same as before, the original is put back.
"""
import argparse
import collections
import hashlib
import json
import os
import shutil
import sys
import tempfile
import unicodedata
import uuid

from mutagen.aiff import AIFF
from mutagen.id3 import TXXX
from mutagen.mp3 import MP3
from mutagen.mp4 import MP4, MP4FreeForm

FIELD = "MUSIC_LIBRARY_ID"
FRAME = "TXXX:" + FIELD
ATOM = "----:com.apple.iTunes:" + FIELD
TYPES = {".mp3": MP3, ".aif": AIFF, ".aiff": AIFF, ".m4a": MP4}


class NotTheSame(Exception):
    """The file changed in something else than its ID."""


def open_audio(path):
    kind = TYPES[os.path.splitext(path)[1].lower()]
    if kind is MP4:
        return MP4(path)
    audio = kind(path, translate=False)          # frames stay in the version of the file
    if audio.tags is not None and audio.tags.version < (2, 3, 0):
        audio = kind(path)                       # 2.2 cannot be written: it becomes 2.3
        audio.tags.update_to_v23()
    return audio


def get_id(audio):
    return id_of(audio.tags) if audio.tags is not None else None


def id_of(tags):
    if not hasattr(tags, "getall"):
        atom = tags.get(ATOM)
        value = bytes(atom[0]).decode("ascii", "replace") if atom else ""
    else:
        frame = tags.get(FRAME)
        value = str(frame.text[0]) if frame and frame.text else ""
    try:
        return str(uuid.UUID(value.strip()))
    except ValueError:
        return None


def set_id(audio, uid):
    """Writes the ID, or takes it out when it is None."""
    if audio.tags is None:
        audio.add_tags()
    if isinstance(audio, MP4):
        audio.tags.pop(ATOM, None)
        if uid:
            audio.tags[ATOM] = [MP4FreeForm(uid.encode("ascii"))]
    else:
        audio.tags.delall(FRAME)
        if uid:
            audio.tags.add(TXXX(encoding=0, desc=FIELD, text=[uid]))
    save(audio)


def save(audio):
    """Frames stay in the version of the file."""
    if isinstance(audio, MP4):
        audio.save()
        return
    version = 4 if audio.tags.version >= (2, 4, 0) else 3
    if isinstance(audio, AIFF):
        audio.tags.save(audio.filename, v2_version=version, v23_sep=None)
    else:
        audio.save(v2_version=version, v23_sep=None)


def other_tags(audio):
    """Every tag except the ID, in a form that can be compared."""
    if audio.tags is None:
        return {}
    if isinstance(audio, MP4):
        return {k: [bytes(x) if isinstance(x, bytes) else x for x in v] if isinstance(v, list) else v
                for k, v in audio.tags.items() if k != ATOM}
    return {k: (type(f).__name__, {a: str(v) if a == "text" else v for a, v in vars(f).items()
                                   if a != "encoding"})
            for k, f in audio.tags.items() if k != FRAME}


def audio_hash(path):
    """Hash of the sound alone, without the tags."""
    with open(path, "rb") as fh:
        data = fh.read()
    ext = os.path.splitext(path)[1].lower()
    digest = hashlib.sha256()
    if ext == ".mp3":
        start = 0
        while data[start:start + 3] == b"ID3":
            size = data[start + 6:start + 10]
            start += 10 + (size[0] << 21 | size[1] << 14 | size[2] << 7 | size[3])
            if data[start:start + 3] != b"ID3":
                while data[start:start + 1] == b"\0":      # padding
                    start += 1
        end = len(data) - 128 if data[-128:-125] == b"TAG" else len(data)
        digest.update(data[start:end])
        return digest.hexdigest()
    pos = 12 if ext != ".m4a" else 0
    while pos + 8 <= len(data):
        if ext == ".m4a":
            size, name, head = int.from_bytes(data[pos:pos + 4], "big"), data[pos + 4:pos + 8], 8
            if size == 1:
                size, head = int.from_bytes(data[pos + 8:pos + 16], "big"), 16
            size = size or len(data) - pos
            if name == b"mdat":
                digest.update(data[pos + head:pos + size])
        else:
            name, size = data[pos:pos + 4], int.from_bytes(data[pos + 4:pos + 8], "big")
            if name in (b"COMM", b"SSND"):
                digest.update(data[pos + 8:pos + 8 + size])
            size += 8 + size % 2
        if size < 8:
            break
        pos += size
    return digest.hexdigest()


def rewrite(path, edit, is_right):
    """Changes the tags of a file and checks the result. The original comes back if it is not right.

    edit(audio) saves the change, and is_right(audio) looks at the file again. The sound can never change.
    """
    before = open_audio(path)
    sound = audio_hash(path)
    handle, copy = tempfile.mkstemp(suffix=os.path.splitext(path)[1])
    os.close(handle)
    try:
        shutil.copyfile(path, copy)
        try:
            edit(before)
            if not is_right(open_audio(path)) or audio_hash(path) != sound:
                raise NotTheSame("the result was not the same file, so the original was put back")
        except BaseException:
            shutil.copyfile(copy, path)
            raise
    finally:
        os.remove(copy)


def change(path, uid):
    """Writes the ID and checks the result. The original comes back if anything else changed."""
    tags = other_tags(open_audio(path))
    rewrite(path, lambda audio: set_id(audio, uid), lambda audio: get_id(audio) == uid and other_tags(audio) == tags)


def audio_files(paths):
    found = set()
    for path in paths:
        if os.path.isfile(path):
            found.add(os.path.abspath(path))
        for folder, _, names in os.walk(path):
            found.update(os.path.abspath(os.path.join(folder, n)) for n in names if not n.startswith("._"))
    # Shorter names first: in "Song" and "Song copy", the first one keeps the ID.
    return sorted((p for p in found if os.path.splitext(p)[1].lower() in TYPES), key=lambda p: (len(p), p))


def known_ids(path):
    if not path:
        return {}
    with open(path, encoding="utf-8") as fh:
        return {unicodedata.normalize("NFC", v["path"]): str(uuid.UUID(k)) for k, v in json.load(fh).items()}


def run(action, paths, ids=None, report=print, progress=lambda done: None):
    counts = collections.Counter()
    known = known_ids(ids)
    reserved = {uid: path for path, uid in known.items()}
    seen = {}
    for path in audio_files(paths):
        counts["files"] += 1
        progress(counts["files"])
        name = unicodedata.normalize("NFC", path)
        try:
            uid = get_id(open_audio(path))
            if action == "remove":
                if uid:
                    change(path, None)
                    counts["removed"] += 1
                continue
            repeated = uid is not None and (uid in seen or reserved.get(uid, name) != name)
            if repeated:
                counts["repeated"] += 1
                report("Repeated ID: %s" % path)
            if uid and not repeated:
                counts["with_id"] += 1
            else:
                counts["without_id"] += not repeated
                uid = known.get(name)
                if uid is None or uid in seen:
                    uid = str(uuid.uuid4())
                if action == "write":
                    change(path, uid)
                    counts["written"] += 1
            seen[uid] = path
        except Exception as error:  # noqa: BLE001  one bad file must not stop the rest
            counts["errors"] += 1
            report("Error: %s: %s" % (path, error))
    return counts


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("action", choices=("check", "write", "remove"))
    parser.add_argument("paths", nargs="+", metavar="PATH")
    parser.add_argument("--ids", metavar="FILE")
    args = parser.parse_args(argv)
    counts = run(args.action, args.paths, args.ids)
    for name, count in counts.items():
        print("%-12s %d" % (name, count))
    return 1 if counts["errors"] else 0


if __name__ == "__main__":
    sys.exit(main())
