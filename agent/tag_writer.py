"""Writes fields of docs/import-format.md in the tags of a file, in the frames where tags.py reads them.

After each write the file is read again: the fields have to be the new ones, and the sound, the picture and
every other tag the same as before. If they are not, the original file is put back.
"""
import base64
import io
import json

from mutagen.id3 import COMM, ID3, TXXX, USLT, Frames
from mutagen.mp4 import MP4, MP4FreeForm, MP4Tags

import song_ids
import tags
from settings import Problem

PAIRS = {"track": ("track", "track_total"), "track_total": ("track", "track_total"),
         "disc": ("disc", "disc_total"), "disc_total": ("disc", "disc_total")}
PAIR_ATOMS = {"track": "trkn", "disc": "disk"}
FREE = "----:com.apple.iTunes:"
# With another year, the day and the month of the old date mean nothing.
DATES = {"year": ("TDAT", "TIME"), "original_year": ()}


def write(path, values):
    """values: text, number or None by field. None takes the field out."""
    before = tags.read(path)
    if "error" in before:
        raise Problem("unexpected", message=before["error"])
    wanted = _expected(before, values)
    others = _others(song_ids.open_audio(path), values)

    def edit(audio):
        if audio.tags is None:
            audio.add_tags()
        (_edit_atoms if isinstance(audio, MP4) else _edit_frames)(audio.tags, values, before)
        song_ids.save(audio)

    def is_right(audio):
        return _comparable(tags.read(path)) == wanted and _others(audio, values) == others

    try:
        song_ids.rewrite(path, edit, is_right)
    except song_ids.NotTheSame:
        raise Problem("not_the_same") from None
    except PermissionError:
        raise Problem("read_only") from None


def _expected(before, values):
    after = dict(before)
    for field, value in values.items():
        if field == "lyrics":
            value = tags._lyrics(value)
        after[field] = value.strip() if isinstance(value, str) else value
    return _comparable(after)


def _comparable(fields):
    return {k: v for k, v in fields.items() if v not in (None, "") and k not in ("size", "bitrate")}


def _others(audio, values):
    """Every tag that the change must not touch."""
    if audio.tags is None:
        return {}
    keys = _keys(audio.tags, values)
    return {k: v for k, v in song_ids.other_tags(audio).items() if k not in keys}


def _keys(all_tags, values):
    """Frames or atoms that can change with these fields."""
    keys = set()
    for field in values:
        main = PAIRS.get(field, (field,))[0]
        if isinstance(all_tags, MP4Tags):
            keys.update([tags.ATOMS.get(field), PAIR_ATOMS.get(main), {"year": "\xa9day", "bpm": "tmpo"}.get(field)])
            keys.update(FREE + name for name in tags.FREE_ATOMS.get(field, ()))
            continue
        keys.update(_text_frames(main))
        keys.update(DATES.get(field, ()))
        keys.update(frame.HashKey for frame in _described(all_tags, field))
        keys.update("TXXX:" + name for name in tags.DESCRIPTIONS.get(field, ()))
        if field in ("comments", "lyrics"):
            name = "COMM" if field == "comments" else "USLT"
            keys.update(frame.HashKey for frame in all_tags.getall(name))
            keys.add(name + "::eng")
        if field in ("grouping", "work"):
            keys.update(("GRP1", "TIT1"))
    return keys


# MP3 and AIFF

def _text_frames(field):
    return {"year": ("TDRC", "TYER", "TDRL"), "original_year": ("TDOR", "TORY")}.get(field) or tags.FRAMES.get(field, ())


def _described(all_tags, field):
    names = tags.DESCRIPTIONS.get(field, ())
    return [f for f in all_tags.getall("TXXX") if (f.desc or "").upper() in names]


def _edit_frames(all_tags, values, before):
    is_old = all_tags.version < (2, 4, 0)
    encoding = 1 if is_old else 3                # what each version can have for every script
    values = dict(values)
    for main in {PAIRS[f][0] for f in values if f in PAIRS}:
        number, total = (values.pop(f, before.get(f)) for f in PAIRS[main])
        text = "%d/%d" % (number or 0, total) if total else str(number) if number else None
        _set_text(all_tags, main, text, encoding)
    if "grouping" in values or "work" in values:
        grouping, work = (values.pop(f, before.get(f)) for f in ("grouping", "work"))
        # The file of an old program can have the grouping where Music has the work.
        _set_frame(all_tags, "GRP1", grouping, encoding)
        _set_frame(all_tags, "TIT1", work, encoding)
    for field, value in values.items():
        text = None if value is None else str(value)
        if field == "comments":
            _set_long(all_tags, text, [c for c in all_tags.getall("COMM") if tags.is_comment(c)],
                      lambda t: COMM(encoding=encoding, lang="eng", desc="", text=[t]))
        elif field == "lyrics":
            _set_long(all_tags, text, all_tags.getall("USLT"),
                      lambda t: USLT(encoding=encoding, lang="eng", desc="", text=t))
            _set_text(all_tags, field, text, encoding, only_known=True)
        elif _text_frames(field) or field in tags.DESCRIPTIONS:
            for name in DATES.get(field, ()):
                all_tags.delall(name)
            default = {"year": ("TDRC", "TYER"), "original_year": ("TDOR", "TORY")}.get(field)
            _set_text(all_tags, field, text, encoding, default and default[is_old])
        else:
            raise Problem("format_field", message=field)


def _set_frame(all_tags, name, text, encoding):
    all_tags.delall(name)
    if text:
        all_tags.add(Frames[name](encoding=encoding, text=[text]))


def _set_text(all_tags, field, text, encoding, default=None, only_known=False):
    """Every frame that has the field gets the new text, so that no program reads the old one."""
    names = [n for n in _text_frames(field) if n in all_tags]
    described = _described(all_tags, field)
    if text is None:
        for name in names:
            all_tags.delall(name)
        for frame in described:
            all_tags.delall(frame.HashKey)
        return
    for name in names:
        # The full date of the release, which nobody reads while there is a year.
        if name == "TDRL" and len(names) > 1:
            continue
        _set_frame(all_tags, name, text, encoding)
    for frame in described:
        frame.encoding, frame.text = encoding, [text]
    if not names and not described and not only_known:
        default = default or next(iter(_text_frames(field)), None)
        if default:
            _set_frame(all_tags, default, text, encoding)
        else:
            all_tags.add(TXXX(encoding=encoding, desc=tags.DESCRIPTIONS[field][0], text=[text]))


def _set_long(all_tags, text, frames, new):
    """Comments and lyrics: the one that is read gets the new text."""
    frames = tags.in_order(frames)
    if text is None:
        for frame in frames:
            all_tags.delall(frame.HashKey)
    elif frames:
        frame = new(text)
        frames[0].encoding, frames[0].text = frame.encoding, frame.text
    else:
        all_tags.add(new(text))


# M4A

def _edit_atoms(all_tags, values, before):
    values = dict(values)
    for main in {PAIRS[f][0] for f in values if f in PAIRS}:
        numbers = tuple(values.pop(f, before.get(f)) or 0 for f in PAIRS[main])
        _set_atom(all_tags, PAIR_ATOMS[main], numbers if any(numbers) else None)
    for field, value in values.items():
        if field in tags.ATOMS:
            _set_atom(all_tags, tags.ATOMS[field], value)
        elif field == "year":
            _set_atom(all_tags, "\xa9day", value and str(value))
        elif field == "bpm":
            _set_atom(all_tags, "tmpo", value)
        elif field in tags.FREE_ATOMS:
            names = [FREE + n for n in tags.FREE_ATOMS[field]]
            known = [n for n in names if n in all_tags] or names[:1]
            for name in known:
                _set_atom(all_tags, name, None if value is None else MP4FreeForm(str(value).encode("utf-8")))
        else:
            raise Problem("format_field", message=field)


def _set_atom(all_tags, name, value):
    if value is None:
        all_tags.pop(name, None)
    else:
        all_tags[name] = [value]


# Copies of the tags, without pictures: they are never changed here

def copy(path):
    """All the tags of a file, as bytes, and the kind of copy: id3 or json."""
    audio = song_ids.open_audio(path)
    if isinstance(audio, MP4):
        atoms = {k: [_plain(v) for v in (values if isinstance(values, list) else [values])]
                 for k, values in (audio.tags or {}).items() if k != "covr"}
        return "json", json.dumps(atoms, ensure_ascii=False).encode("utf-8")
    kept = ID3()
    for frame in (audio.tags or ID3()).values():
        if frame.FrameID not in ("APIC", "GEOB"):
            kept.add(frame)
    out = io.BytesIO()
    is_new = audio.tags is not None and audio.tags.version >= (2, 4, 0)
    kept.save(out, v2_version=4 if is_new else 3, v23_sep=None, padding=lambda info: 0)
    return "id3", out.getvalue()


def restore(path, kind, data):
    """Puts back every tag of a copy. The pictures and the ID that the file has now stay."""
    expected = {}

    def edit(audio):
        if audio.tags is None:
            audio.add_tags()
        uid = song_ids.get_id(audio)
        if kind == "json":
            kept = {k: v for k, v in audio.tags.items() if k == "covr"}
            audio.tags.clear()
            for name, values in json.loads(data).items():
                is_single = name in ("cpil", "pgap", "pcst")
                kept[name] = _value(values[0]) if is_single else [_value(v) for v in values]
            audio.tags.update(kept)
        else:
            old = ID3(io.BytesIO(data), translate=False)
            pictures = audio.tags.getall("APIC") + audio.tags.getall("GEOB")
            audio.tags.clear()
            for frame in [*old.values(), *pictures]:
                audio.tags.add(frame)
        expected.update(song_ids.other_tags(audio))
        song_ids.set_id(audio, song_ids.get_id(audio) or uid)

    song_ids.rewrite(path, edit, lambda audio: song_ids.other_tags(audio) == expected)


def _plain(value):
    if isinstance(value, bytes):
        return {"bytes": base64.b64encode(bytes(value)).decode("ascii")}
    return list(value) if isinstance(value, tuple) else value


def _value(value):
    if isinstance(value, dict):
        return MP4FreeForm(base64.b64decode(value["bytes"]))
    return tuple(value) if isinstance(value, list) else value
