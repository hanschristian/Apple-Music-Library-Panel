"""What the panel asks to change in Music: songs, playlists, folders and stations (docs/corrections.md).

A correction is written in the file, and then Music reads the file again. What Music does not take from the
file is told to Music itself. What there was before goes back to the website, which can ask for it again.
"""
import json
import os
import time
import zipfile

import music
import settings
import tag_writer
import tags
from settings import Problem, log

# Fields that only Music has.
IN_MUSIC = ("loved", "album_loved", "rating")
GROUP = 20                                       # orders that are answered together
COPY = "tags-%s.zip"


def run(website):
    """Does every order that waits. Returns how many songs or playlists have changed."""
    done = 0
    is_open = None
    tried = set()
    try:
        while True:
            items = [i for i in website.call("orders")["items"] if i["id"] not in tried]
            if not items:
                return done
            if is_open is None:
                back_up()
                is_open = music.open_hidden()
            for start in range(0, len(items), GROUP):
                group = items[start:start + GROUP]
                tried.update(item["id"] for item in group)
                answers = songs([i for i in group if i["kind"] == "song"])
                answers += [other(i) for i in group if i["kind"] != "song"]
                website.call("orders", body={"items": answers}, seconds=120)
                # What failed in the middle can be asked for again, and its first values are the good ones.
                forget([a["id"] for a in answers if "code" not in a or "old" not in a])
                done += sum("code" not in a for a in answers)
    finally:
        if is_open is False:
            music.close_hidden()


# What there was before each order, until the website knows it: if the agent stops in the middle, the second
# time the file already has the new values.

def _journal():
    return settings.load("orders", {})


def remember(uid, old):
    journal = _journal()
    known = journal.setdefault(str(uid), {})
    journal[str(uid)] = dict(old, **known)
    settings.save("orders", journal)
    return journal[str(uid)]


def forget(ids):
    journal = _journal()
    settings.save("orders", {k: v for k, v in journal.items() if int(k) not in ids})


def failure(order, problem, old=None):
    """old: what there was before, when something has changed all the same."""
    answer = {"id": order["id"], "code": problem.code, "message": str(problem.values.get("message", ""))[:300]}
    return answer if old is None else dict(answer, old=old)


# Songs

def songs(orders):
    """Answers of the orders of songs, after doing them."""
    known = settings.load("ids", {})
    answers, asked = [], []
    for order in orders:
        song = known.get(order["uid"])
        values = order["values"]
        try:
            if song is None:
                raise Problem("no_song")
            old = {}
            in_file = {k: v for k, v in values.items() if k not in IN_MUSIC}
            if in_file:
                old = _write(order, song["path"], in_file)
            asked.append((order, song["pid"], values, old))
        except Problem as problem:
            answers.append(failure(order, problem))
        except Exception as error:  # noqa: BLE001  one song must not stop the rest
            answers.append(failure(order, Problem("unexpected", message="%s: %s" % (type(error).__name__, error))))
    if not asked:
        return answers
    results = music.change([{"pid": pid, "values": values} for _, pid, values, _ in asked])
    for (order, _, values, old), result in zip(asked, results):
        old = remember(order["id"], dict(old, **{k: v for k, v in result.get("old", {}).items() if k in IN_MUSIC}))
        if result.get("error"):
            answers.append(failure(order, Problem("no_song" if result["error"] == "missing" else "music",
                                                  message=result["error"]), old))
            continue
        try:
            _check(known[order["uid"]]["path"], values)
            answers.append({"id": order["id"], "old": old})
        except Problem as problem:
            answers.append(failure(order, problem, old))
    return answers


def _write(order, path, values):
    if not path or not os.path.exists(path):
        raise Problem("no_file")
    if not os.access(path, os.W_OK):
        raise Problem("read_only")
    before = tags.read(path)
    if "error" in before:
        raise Problem("unexpected", message=before["error"])
    old = remember(order["id"], {k: before.get(k) for k in values})
    if any(before.get(k) != v for k, v in values.items()):
        tag_writer.write(path, values)
    return old


def _check(path, values):
    """Music can write the file too. The new values have to be there at the end."""
    in_file = {k: v for k, v in values.items() if k not in IN_MUSIC}
    if not in_file or not os.path.exists(path):  # Music can move the file to the folder of its new name
        return
    after = tags.read(path)
    wrong = [k for k, v in in_file.items()
             if (after.get(k) or None) != ((tags._lyrics(v) if k == "lyrics" else v) or None)]
    if wrong:
        raise Problem("music", message=", ".join(wrong))


# Playlists, folders and stations

def other(order):
    if order["kind"] in ("list", "station"):
        return change(order)
    return station(order) if order["kind"] == "station-new" else playlist(order)


def station(order):
    """A station of the panel that Music does not have."""
    values = dict(order["values"])
    try:
        address = values.pop("stream", "")
        if not address:
            raise Problem("no_station", message="")          # it has been deleted in the panel
        pid = _journal().get(str(order["id"]), {}).get("pid")
        if pid is None or not music.has_station(pid):
            pid = music.make_station(values["name"], address)
            remember(order["id"], {"pid": pid})
        error = music.change_station(pid, values)[1]
        if error:
            log("Data of the station %s: %s" % (values["name"], error))      # it is there, without some of it
        return {"id": order["id"], "old": {"pid": pid}}
    except Problem as problem:
        return failure(order, problem)


def change(order):
    """A playlist, a folder or a station that is already in Music."""
    old = None
    try:
        tool = music.change_list if order["kind"] == "list" else music.change_station
        old, error = tool(order["uid"], order["values"])
        old = remember(order["id"], old)
        if error == "top_level":
            raise Problem("top_level")
        if error:
            raise Problem("unexpected", message=error)
        return {"id": order["id"], "old": old}
    except Problem as problem:
        return failure(order, problem, old)


def folder(order, made):
    pid = _journal().get(str(order["id"]), {}).get("pid")
    if pid is None or not music.has_playlist(pid):
        pid = music.make_folder(order["values"]["name"])
        settings.save("playlists-made", made + [pid])
        remember(order["id"], {"pid": pid})
    error = music.change_list(pid, {"folder": order["values"]["folder"]})[1]
    if error:
        raise Problem("unexpected", message=error)
    return pid


def playlist(order):
    values = order["values"]
    pid = None
    try:
        made = settings.load("playlists-made", [])
        if order["kind"] == "folder":
            return {"id": order["id"], "old": {"pid": folder(order, made)}}
        if order["kind"] == "playlist-removal":
            # Only the ones that the agent made.
            if values["pid"] in made:
                if values.get("kind") == "folder" and not music.is_empty(values["pid"]):
                    raise Problem("not_empty")
                music.delete_playlist(values["pid"])
                settings.save("playlists-made", [p for p in made if p != values["pid"]])
            return {"id": order["id"], "old": {}}
        known = settings.load("ids", {})
        pids = [known[uid]["pid"] for uid in values["songs"] if uid in known]
        if not pids:
            raise Problem("no_song")
        pid = _journal().get(str(order["id"]), {}).get("pid")
        if pid is None or not music.has_playlist(pid):
            pid = music.make_playlist(values["name"])
            settings.save("playlists-made", made + [pid])
            remember(order["id"], {"pid": pid})
        music.fill_playlist(pid, pids)
        return {"id": order["id"], "old": {"pid": pid}}
    except Problem as problem:
        return failure(order, problem, pid and {"pid": pid})


# Copies of all the tags

def back_up(force=False):
    """A copy of the tags of every song, without pictures, before the first change of all. Returns its file."""
    folder = settings.path("backups")
    os.makedirs(folder, mode=0o700, exist_ok=True)
    known = sorted(n for n in os.listdir(folder) if n.startswith("tags-") and n.endswith(".zip"))
    if known and not force:
        return os.path.join(folder, known[-1])
    started = time.time()
    file = os.path.join(folder, COPY % time.strftime("%Y%m%d-%H%M%S"))
    index = {}
    with zipfile.ZipFile(file + ".new", "w", zipfile.ZIP_DEFLATED) as copy:
        for uid, song in settings.load("ids", {}).items():
            try:
                kind, data = tag_writer.copy(song["path"])
            except Exception as error:  # noqa: BLE001  a file that cannot be read is not changed either
                log("Not in the copy: %s: %s" % (song["path"], error))
                continue
            name = "%s.%s" % (uid, kind)
            copy.writestr(name, data)
            index[name] = song["path"]
        copy.writestr("index.json", json.dumps(index, ensure_ascii=False, indent=0))
    os.replace(file + ".new", file)
    log("Copy of the tags of %d songs in %d seconds: %s" % (len(index), time.time() - started, file))
    return file


def restore(file):
    """Puts back the tags of a copy in every file that has other ones. Returns how many."""
    changed = 0
    known = settings.load("ids", {})
    with zipfile.ZipFile(file) as copy:
        for name, path in json.loads(copy.read("index.json")).items():
            uid, kind = name.rsplit(".", 1)
            path = known.get(uid, {}).get("path", path)          # it can have another name now
            data = copy.read(name)
            try:
                if tag_writer.copy(path)[1] != data:
                    tag_writer.restore(path, kind, data)
                    changed += 1
                    if uid in known:
                        music.change([{"pid": known[uid]["pid"], "values": {}}])
            except Exception as error:  # noqa: BLE001
                log("Not restored: %s: %s" % (path, error))
    return changed
