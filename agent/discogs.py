"""The monthly files of Discogs (data.discogs.com, public domain), read only for the albums of the library.

    light  masters and artists, about 1.1 GB
    full   also the releases, about 10.6 GB: label, format, country, notes and credits

Each file is downloaded, read without decompressing it on the disk, and deleted. A download that stops goes
on from where it was. An album is known by the number of Discogs in its tags or, without one, by its artist
and title. When several records have them, the panel asks which one it is.
"""
import collections
import gzip
import os
import re
import shutil
import time
import xml.etree.ElementTree as ET

import requests

import settings
from lookups import AGENT, norm
from settings import Problem, log

FILES = "https://data.discogs.com/"
FOLDER = "discogs"
MOST_CANDIDATES = 6
SPARE = 2 * 1024 ** 3                            # what stays free on the disk

NUMBER = re.compile(r"\s*\(\d+\)$")              # "Nirvana (2)"
EXTRA = re.compile(r"\s*[\(\[][^\)\]]*[\)\]]")
MARKS = re.compile(r"\[(?:a|l|m|r)=([^\]]+)\]|\[(?:a|l|m|r)\d+\]|\[url=[^\]]+\]([^\[]*)\[/url\]|\[/?[biu]\]", re.I)


def artist_key(name):
    key = norm(NUMBER.sub("", name or ""))
    if key.endswith(" the"):
        key = key[:-4]
    return key[4:] if key.startswith("the ") else key


def loose(title):
    return norm(EXTRA.sub("", title or ""))


def number(value):
    found = re.search(r"\d+", str(value or ""))
    return int(found.group(0)) if found else None


def plain(text):
    """Without the marks of Discogs: [a=Name], [url=…]…[/url], [b]."""
    return MARKS.sub(lambda m: NUMBER.sub("", m.group(1) or "") or m.group(2) or "", text or "").strip() or None


class Progress:
    """Tells the panel how it goes, at most every 10 seconds."""

    def __init__(self, website, kind):
        self.website, self.kind, self.last = website, kind, 0

    def tell(self, step, file, done=0, total=0):
        if time.time() - self.last < 10:
            return
        self.last = time.time()
        try:
            self.website.report(self.kind, "running", step=step, file=file,
                                percent=int(100 * done / total) if total else 0)
        except Problem as problem:               # hours of work do not stop because of this
            log("Discogs: %s" % problem)


# Files

def ask(method, url, **options):
    for attempt in range(8):
        try:
            answer = requests.request(method, url, headers={"User-Agent": AGENT, **options.pop("headers", {})},
                                      timeout=60, **options)
        except requests.RequestException as error:
            log("Discogs: %s" % type(error).__name__)
            time.sleep(min(15 * 2 ** attempt, 600))
            continue
        if answer.status_code in (429, 503):
            pause = answer.headers.get("Retry-After", "")
            time.sleep(int(pause) if pause.isdigit() else min(30 * 2 ** attempt, 900))
            continue
        if answer.ok:
            return answer
        raise Problem("discogs_files", status=answer.status_code)
    raise Problem("discogs_files", status=0)


def newest(kinds):
    """Date of the last month with all the files, and their addresses."""
    year = time.gmtime().tm_year
    for y in (year, year - 1):
        names = re.findall(r"discogs_(\d{8})_(artists|masters|releases)\.xml\.gz",
                           ask("GET", FILES, params={"prefix": "data/%d/" % y}).text)
        dates = [d for d in {n[0] for n in names} if all((d, kind) in names for kind in kinds)]
        if dates:
            date = max(dates)
            return date, {k: "%s?download=data%%2F%s%%2Fdiscogs_%s_%s.xml.gz" % (FILES, date[:4], date, k)
                          for k in kinds}
    raise Problem("discogs_files", status=404)


def download(url, file, size, progress, name):
    for _ in range(20):
        done = os.path.getsize(file) if os.path.exists(file) else 0
        if done >= size:
            return
        try:
            with ask("GET", url, stream=True, headers={"Range": "bytes=%d-" % done} if done else {}) as answer:
                if done and answer.status_code != 206:
                    done = 0
                with open(file, "ab" if done else "wb") as fh:
                    for piece in answer.iter_content(1 << 20):
                        fh.write(piece)
                        done += len(piece)
                        progress.tell("download", name, done, size)
        except requests.RequestException as error:
            log("Discogs: %s" % type(error).__name__)
            time.sleep(15)
    raise Problem("discogs_files", status=0)


class Counted:
    """A file that says how much of it has been read."""

    def __init__(self, file, tell):
        self.fh, self.tell, self.done = open(file, "rb"), tell, 0

    def read(self, size=-1):
        data = self.fh.read(size)
        self.done += len(data)
        self.tell(self.done)
        return data


def elements(file, tag, progress):
    """Each element of a file, one by one."""
    size = os.path.getsize(file)
    source = Counted(file, lambda done: progress.tell("read", tag + "s", done, size))
    with source.fh, gzip.GzipFile(fileobj=source) as gz:
        root = None
        for event, element in ET.iterparse(gz, events=("start", "end")):
            if root is None:
                root = element
            elif event == "end" and element.tag == tag:
                yield element
                root.clear()


def text(element, path):
    return (element.findtext(path) or "").strip()


def texts(element, path):
    return [e.text for e in element.findall(path) if e.text]


# Records

def artists_of(element):
    return [{"id": number(text(a, "id")), "name": text(a, "name"), "join": text(a, "join")}
            for a in element.findall("artists/artist")]


def credit(artists):
    """"A & B" as Discogs writes it."""
    return " ".join("%s %s" % (NUMBER.sub("", a["name"]), a["join"]) for a in artists).strip()


def master(element):
    return {"id": int(element.get("id")), "title": text(element, "title"), "year": number(text(element, "year")),
            "release": number(text(element, "main_release")), "artists": artists_of(element),
            "genres": texts(element, "genres/genre"), "styles": texts(element, "styles/style")}


def release(element):
    roles = {}
    for person in element.findall("extraartists/artist"):
        role = re.sub(r"\s*\[[^\]]*\]", "", text(person, "role")).strip() or "Credit"
        name = NUMBER.sub("", text(person, "anv") or text(person, "name"))
        if name not in roles.setdefault(role, []):
            roles[role].append(name)
    formats = []
    for kind in element.findall("formats/format"):
        count = kind.get("qty") or "1"
        parts = [("%s× " % count if count != "1" else "") + (kind.get("name") or "")]
        parts += texts(kind, "descriptions/description") + [kind.get("text") or ""]
        formats.append(", ".join(filter(None, parts)))
    labels = element.findall("labels/label")
    return {
        "id": int(element.get("id")), "master": number(text(element, "master_id")),
        "genres": texts(element, "genres/genre"), "styles": texts(element, "styles/style"),
        "details": {
            "label": ", ".join(dict.fromkeys(NUMBER.sub("", x.get("name") or "") for x in labels)) or None,
            "catalog_number": ", ".join(dict.fromkeys(
                x.get("catno") for x in labels if (x.get("catno") or "none").lower() != "none")) or None,
            "release_country": text(element, "country") or None,
            "format": "; ".join(filter(None, formats)) or None,
            "notes": plain(text(element, "notes")),
            "credits": [[role, names] for role, names in roles.items()],
        },
    }


def artist(element):
    names = lambda path: [NUMBER.sub("", n) for n in texts(element, path)]  # noqa: E731
    uid = number(text(element, "id"))
    return {"id": uid, "url": "https://www.discogs.com/artist/%d" % uid, "realname": text(element, "realname") or None,
            "profile": plain(text(element, "profile")), "members": names("members/name"),
            "groups": names("groups/name"), "aliases": names("aliases/name"),
            "links": [u for u in texts(element, "urls/url") if u.startswith("http")]}


# Reading

def read_masters(file, albums, progress, only=None):
    """The records of the albums, and the numbers that have the same artist and title by album."""
    exact, near = collections.defaultdict(list), collections.defaultdict(list)
    for i, album in enumerate(albums):
        name = "various" if album["various"] else artist_key(album["artist"])
        exact[name, norm(album["title"])].append(i)
        near[name, loose(album["title"])].append(i)
    wanted = only if only is not None else {a[k] for a in albums for k in ("master", "chosen_master") if a[k]}
    found, same, similar = {}, collections.defaultdict(list), collections.defaultdict(list)
    for element in elements(file, "master", progress):
        uid = int(element.get("id"))
        name, title = artist_key(credit(artists_of(element))), text(element, "title")
        hits = exact.get((name, norm(title)), ()) if only is None else ()
        others = near.get((name, loose(title)), ()) if only is None and not hits else ()
        if uid in wanted or hits or others:
            found[uid] = master(element)
        for i in hits:
            same[i].append(uid)
        for i in others:
            similar[i].append(uid)
    return found, same, similar


def match(albums, masters, same, similar):
    """Writes in each album its master, its state and the candidates."""
    for i, album in enumerate(albums):
        album["candidates"] = []
        if album["master"] in masters:
            album["status"] = "tag"
        elif len(same[i]) == 1:
            album.update(master=same[i][0], status="auto")
        else:
            album["master"] = None
            album["candidates"] = (same[i] or similar[i])[:MOST_CANDIDATES]
            album["status"] = "review" if album["candidates"] or album["release"] else "none"


def read_releases(file, albums, masters, progress):
    wanted = {n for a in albums for n in (a["release"], a["chosen_release"]) if n}
    wanted |= {masters[n]["release"] for a in albums for n in (a["master"], a["chosen_master"]) if n in masters}
    return {int(e.get("id")): release(e) for e in elements(file, "release", progress) if int(e.get("id")) in wanted}


def read_artists(file, albums, masters, progress):
    """The artist of Discogs for each album artist: the one of its records or the only one with that name."""
    names = {artist_key(a["artist"]): a["artist"] for a in albums if not a["various"]}
    sure = {one["id"] for a in albums if a["master"] in masters for one in masters[a["master"]]["artists"]
            if artist_key(one["name"]) == artist_key(a["artist"])}
    by_number, by_name = {}, collections.defaultdict(list)
    for element in elements(file, "artist", progress):
        name = text(element, "name")
        key = artist_key(name)
        if key not in names:
            continue
        if number(text(element, "id")) in sure:
            by_number.setdefault(key, artist(element))
        elif not NUMBER.search(name):
            by_name[key].append(artist(element))
    return [{"name": name, "discogs": by_number.get(key) or by_name[key][0]} for key, name in names.items()
            if key in by_number or len(by_name[key]) == 1]


def details(main, one):
    """What the website shows of a master and a release."""
    if not main and not one:
        return None
    main, one = main or {}, one or {}
    data = {"master_id": main.get("id") or one.get("master"), "release_id": one.get("id"),
            "original_year": main.get("year"), "genres": main.get("genres") or one.get("genres") or [],
            "styles": main.get("styles") or one.get("styles") or []}
    return {k: v for k, v in {**data, **one.get("details", {})}.items() if v is not None}


def album_record(album, masters, releases):
    record = {"artist": album["artist"], "title": album["title"], "discogs_status": album["status"], "discogs": None}
    main = masters.get(album["master"])
    if album["status"] in ("tag", "auto"):
        number_ = album["release"] or (main or {}).get("release")
        record["discogs"] = details(main, releases.get(number_) or
                                    ({"id": album["release"]} if album["release"] else None))
    elif album["candidates"]:
        record["discogs"] = {"candidates": album["candidates"]}
    chosen = masters.get(album["chosen_master"])
    one = releases.get(album["chosen_release"] or (chosen or {}).get("release"))
    if chosen or one:
        record["chosen"] = details(chosen, one)
    return record


def run(website, full=False):
    kind = "discogs-full" if full else "discogs"
    progress = Progress(website, kind)
    website.report(kind, "running", step="download", file="masters", percent=0)
    albums = [{
        "artist": a["artist"], "title": a["title"], "various": bool(a["various"]),
        "master": number(a["discogs_master"]), "release": number(a["discogs_release"]),
        "chosen_master": number(a["chosen_master"]), "chosen_release": number(a["chosen_release"]),
    } for a in website.work("discogs")]
    kinds = ["masters", "releases", "artists"] if full else ["masters", "artists"]
    date, addresses = newest(kinds)
    folder = settings.path(FOLDER)
    os.makedirs(folder, exist_ok=True)
    files = {k: os.path.join(folder, "%s-%s.xml.gz" % (date, k)) for k in kinds}
    for name in os.listdir(folder):              # what is left of an earlier month
        if os.path.join(folder, name) not in files.values():
            os.remove(os.path.join(folder, name))
    sizes = {k: int(ask("HEAD", addresses[k], allow_redirects=True).headers.get("Content-Length", 0)) for k in kinds}
    here = sum(os.path.getsize(f) for f in files.values() if os.path.exists(f))
    need, free = sum(sizes.values()) - here + SPARE, shutil.disk_usage(folder).free
    if free < need:
        raise Problem("disk_space", free=round(free / 1024 ** 3, 1), need=round(need / 1024 ** 3, 1))

    download(addresses["masters"], files["masters"], sizes["masters"], progress, "masters")
    masters, same, similar = read_masters(files["masters"], albums, progress)
    match(albums, masters, same, similar)
    releases = {}
    if full:
        download(addresses["releases"], files["releases"], sizes["releases"], progress, "releases")
        releases = read_releases(files["releases"], albums, masters, progress)
        os.remove(files["releases"])
        # An album known only by its release has the master of that release.
        for album in albums:
            one = releases.get(album["release"])
            if one and album["status"] in ("review", "none"):
                album.update(master=one["master"], status="tag", candidates=[])
        missing = {a["master"] for a in albums if a["master"]} - set(masters)
        if missing:
            masters.update(read_masters(files["masters"], albums, progress, missing)[0])
    os.remove(files["masters"])
    download(addresses["artists"], files["artists"], sizes["artists"], progress, "artists")
    artists = read_artists(files["artists"], albums, masters, progress)
    os.remove(files["artists"])

    candidates = {n for a in albums for n in a["candidates"]}
    website.send({
        "discogs-masters": [{"id": m["id"], "title": m["title"], "artist": credit(m["artists"]), "year": m["year"],
                             "genres": m["genres"], "styles": m["styles"]}
                            for uid, m in masters.items() if uid in candidates],
        "albums": [album_record(a, masters, releases) for a in albums],
        "artists": artists,
    })
    count = collections.Counter(a["status"] for a in albums)
    website.report(kind, "done", date="%s-%s-%s" % (date[:4], date[4:6], date[6:]), albums=count["tag"] + count["auto"],
                   review=count["review"], none=count["none"], artists=len(artists))
