"""The monthly files of Discogs (data.discogs.com, public domain), read only for the albums of the library.

    light  masters and artists, about 1.1 GB
    full   also the releases, about 10.6 GB: label, format, country, notes and credits

Each file is downloaded, read without decompressing it on the disk, and deleted. A download that stops goes
on from where it was. An album is known by the number of Discogs in its tags or, without one, by its artist
and title, whatever the order of its words. When several records have them, it is the oldest one, which is the
original. When only a part of the title is the same, the panel asks which one it is.
"""
import collections
import gzip
import os
import re
import shutil
import time
import unicodedata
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
EDITION = re.compile(r"\s*[\(\[](?![^\)\]]*\b(?:live|remix|rmx|mix)\b)[^\)\]]*\b(?:edition|remaster(?:ed)?|deluxe|bonus|expanded"
                     r"|reissue|soundtrack|motion picture|banda sonora|bande originale|colonna sonora)\b[^\)\]]*[\)\]]", re.I)
TAIL = re.compile(r"\s+[-–]\s+(?:single|ep|(?:original|complete)\b.*\bsoundtrack\b.*)$", re.I)
GUEST = re.compile(r"\s+(?:feat\.?|ft\.?|featuring)\s.*$", re.I)
SOUNDTRACK = re.compile(r"\b(?:soundtrack|motion picture|score|ost|banda sonora|bande originale|colonna sonora)\b", re.I)
SOUNDTRACK_WORDS = set("original motion picture film movie music score soundtrack ost recording complete banda sonora bande originale"
                       " colonna sonora".split())
SMALL_WORDS = set("a an and by for from of presents s the to volume volumen vol".split())
JOINS = set("and con e et feat featuring ft und vs with x y".split())
ROMAN = {word: str(i) for i, word in enumerate("ii iii iv v vi vii viii ix x xi xii xiii xiv xv xvi xvii xviii xix xx".split(), 2)}
MARKS = re.compile(r"\[(?:a|l|m|r)=([^\]]+)\]|\[(?:a|l|m|r)\d+\]|\[url=[^\]]+\]([^\[]*)\[/url\]|\[/?[biu]\]", re.I)


def title_key(title):
    return norm((title or "").replace("&", " and "))


def artist_key(name):
    key = title_key(NUMBER.sub("", name or ""))
    if key.endswith(" the"):
        key = key[:-4]
    return key[4:] if key.startswith("the ") else key


def artist_keys(name):
    """An artist can be with guests in the library, and without them in Discogs."""
    keys = {artist_key(name), artist_key(GUEST.sub("", name or ""))}
    halves = {artist_key(half) for half in (name or "").split("/")}
    return (keys | halves if len(halves) == 1 else keys) - {""}      # "Rubén/Ruben", and not "AC/DC"


def group_key(name):
    """Several artists, whatever their order and what joins them."""
    return "+".join(sorted(set(artist_key(name).split()) - JOINS))


def edition(title):
    """Without what only tells one edition of the same record from another one."""
    return title_key(TAIL.sub("", EDITION.sub("", title or ""))) or title_key(title)


def words(title):
    """The words that name a record, in any order: "Original Motion Picture Score For X" is "X (Original Score)"."""
    small = SMALL_WORDS | SOUNDTRACK_WORDS if SOUNDTRACK.search(title or "") else SMALL_WORDS
    return [ROMAN.get(word, word) for word in edition(title).split() if word not in small]


def any_order(title):
    return " ".join(sorted(words(title)))


def is_latin(text):
    return all("LATIN" in unicodedata.name(c, "") for c in text if c.isalpha())


def titles_of(title):
    """A title can be written twice, in two alphabets: "Timely!!/ タイムリー"."""
    halves = [half.strip() for half in (title or "").split("/")]
    return {title, *halves} if len({is_latin(half) for half in halves}) == 2 else {title}


def loose(title):
    return title_key(EXTRA.sub("", title or ""))


def oldest(records):
    """The number of the first one, of pairs of year and number. The ones without a year go last."""
    return min(records, key=lambda r: (r[0] or 9999, r[1]))[1]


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
        "year": number(text(element, "released")),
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

class Titles:
    """The albums by artist and title, to find the ones of a record. The nearest titles go first."""

    KEYS = (title_key, edition, any_order)
    SHARED, SAME, LOOSE, OTHER = 3, 4, 4, 5      # the levels before SAME are the same record. The others are asked

    def __init__(self, albums, only=None):
        self.levels = [collections.defaultdict(list) for _ in self.KEYS]
        self.loose, self.others = collections.defaultdict(list), collections.defaultdict(list)
        self.years = [album.get("year") for album in albums]
        for i, album in enumerate(albums):
            if only is not None and i not in only:
                continue
            names = {"various"} if album["various"] else (artist_keys(album["artist"]) | {group_key(album["artist"])}) - {""}
            for title in titles_of(album["title"]):
                for key, found in zip(self.KEYS, self.levels):
                    if key(title):
                        for name in names:
                            found[name, key(title)].append(i)
            for name in names if loose(album["title"]) else ():
                self.loose[name, loose(album["title"])].append(i)
            if not album["various"]:             # a collection can be of its artist here, and of several there
                self.others[title_key(album["title"])].append(i)
                whole = any_order(GUEST.sub("", album["artist"]) + " " + album["title"])
                for name in names | {"various"}:             # "Kay Rush Presents Unlimited"
                    self.levels[2][name, whole].append(i)

    def find(self, names, title, year=None, members=()):
        """Pairs of album and level. The members are each one of the artists of a record of several."""
        best = {}
        for level, (key, found) in enumerate(zip(self.KEYS, self.levels)):
            title_ = key(title)
            for name in names:
                for i in found.get((name, title_), ()) if title_ else ():
                    best.setdefault(i, level)
        for level, key in enumerate(self.KEYS[:2]):          # "Barry & Glodean" is of Barry White here
            for name in members:
                for i in self.levels[level].get((name, key(title)), ()):
                    best.setdefault(i, self.SHARED)
        others = self.others.get(title_key(title), ()) if "various" in names else ()
        for i in others:                         # "Diva" can be anything, also in the same year
            if len(title_key(title).split()) > 2 and year and self.years[i] and abs(year - self.years[i]) < 2:
                best.setdefault(i, self.SHARED)
        for name in names:
            for i in self.loose.get((name, loose(title)), ()):
                best.setdefault(i, self.LOOSE)
        for i in others:
            best.setdefault(i, self.OTHER)
        return best.items()


def names_of(element, known):
    """How the library can call who made a record."""
    artists = artists_of(element)
    names = {artist_key(credit(artists))}
    if len(artists) == 1:
        return names | known.get(artists[0]["id"], set())
    return names | {group_key(credit(artists))}


def members_of(element, known):
    artists = artists_of(element)
    return set().union(*(known.get(a["id"], ()) for a in artists)) if len(artists) > 1 else set()


def look(titles, element, known, year):
    title = text(element, "title")
    return titles.find(names_of(element, known), title, number(text(element, year)), members_of(element, known))


def read_masters(file, albums, progress, known=None, only=None):
    """The records of the albums, and by album the ones with its artist and title, as year and number, by level."""
    titles = Titles(albums)
    wanted = only if only is not None else {a[k] for a in albums for k in ("master", "chosen_master") if a[k]}
    found, hits = {}, collections.defaultdict(lambda: collections.defaultdict(list))
    for element in elements(file, "master", progress):
        uid = int(element.get("id"))
        here = look(titles, element, known or {}, "year") if only is None else ()
        if uid in wanted or here:
            found[uid] = master(element)
        for i, level in here:
            hits[i][level].append((found[uid]["year"], uid))
    return found, hits


def match(albums, masters, hits):
    """Writes in each album its master, its state and the candidates."""
    for i, album in enumerate(albums):
        album["candidates"] = []
        level = min(hits[i], default=None) if i in hits else None
        if album["master"] in masters:
            album["status"] = "tag"
        elif level is not None and level < Titles.SAME:
            album.update(master=oldest(hits[i][level]), status="auto")
        else:
            album["master"] = None
            if level is not None:
                album["candidates"] = [uid for _, uid in sorted(
                    hits[i][level], key=lambda r: (r[0] or 9999, r[1]))][:MOST_CANDIDATES]
            album["status"] = "review" if album["candidates"] or album["release"] else "none"


def read_releases(file, albums, masters, progress, known=None):
    """The releases of the albums. Many have no master: the albums without a record are looked for here too."""
    wanted = {n for a in albums for n in (a["release"], a["chosen_release"]) if n}
    wanted |= {masters[n]["release"] for a in albums for n in (a["master"], a["chosen_master"]) if n in masters}
    titles = Titles(albums, {i for i, a in enumerate(albums) if a["status"] == "none"})
    found, hits = {}, collections.defaultdict(lambda: collections.defaultdict(list))
    for element in elements(file, "release", progress):
        uid = int(element.get("id"))
        here = [(i, level) for i, level in look(titles, element, known or {}, "released") if level < Titles.SAME]
        if uid in wanted or here:
            found[uid] = release(element)
        for i, level in here:
            hits[i][level].append((found[uid]["year"], uid))
    for i, levels in hits.items():
        uid = oldest(levels[min(levels)])
        albums[i].update(release=uid, master=found[uid]["master"], status="auto")
    return found


def read_artists(file, albums, progress):
    """The artists of Discogs that have a name of the library, also as another way to write theirs.

    Returns the names of the library by number, and by name whether it is their own one, without a number, and their data.
    """
    names = {key for a in albums if not a["various"] for key in artist_keys(a["artist"])}
    known, records = collections.defaultdict(set), collections.defaultdict(list)
    for element in elements(file, "artist", progress):
        name, uid = text(element, "name"), number(text(element, "id"))
        own = artist_key(name)
        for key in names.intersection({own, *map(artist_key, texts(element, "namevariations/name"))}):
            known[uid].add(key)
            records[key].append((key == own and not NUMBER.search(name), artist(element)))
    return known, records


def choose_artists(albums, masters, records):
    """The artist of Discogs for each album artist: the one of its records or the only one with that name."""
    sure = {(artist_key(a["artist"]), one["id"]) for a in albums if a["master"] in masters
            for one in masters[a["master"]]["artists"]}
    chosen = []
    for key, name in {artist_key(a["artist"]): a["artist"] for a in albums if not a["various"]}.items():
        mine = [one for _, one in records.get(key, ()) if (key, one["id"]) in sure]
        named = [one for is_own, one in records.get(key, ()) if is_own]
        if mine or len(named) == 1:
            chosen.append({"name": name, "discogs": (mine or named)[0]})
    return chosen


def details(main, one):
    """What the website shows of a master and a release."""
    if not main and not one:
        return None
    main, one = main or {}, one or {}
    data = {"master_id": main.get("id") or one.get("master"), "release_id": one.get("id"),
            "original_year": main.get("year") or one.get("year"), "genres": main.get("genres") or one.get("genres") or [],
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
    website.report(kind, "running", step="download", file="artists", percent=0)
    albums = [{
        "artist": a["artist"], "title": a["title"], "various": bool(a["various"]), "year": a.get("year"),
        "master": number(a["discogs_master"]), "release": number(a["discogs_release"]),
        "chosen_master": number(a["chosen_master"]), "chosen_release": number(a["chosen_release"]),
    } for a in website.work("discogs")]
    kinds = ["artists", "masters", "releases"] if full else ["artists", "masters"]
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

    download(addresses["artists"], files["artists"], sizes["artists"], progress, "artists")
    known, records = read_artists(files["artists"], albums, progress)
    os.remove(files["artists"])
    download(addresses["masters"], files["masters"], sizes["masters"], progress, "masters")
    masters, hits = read_masters(files["masters"], albums, progress, known)
    match(albums, masters, hits)
    releases = {}
    if full:
        download(addresses["releases"], files["releases"], sizes["releases"], progress, "releases")
        releases = read_releases(files["releases"], albums, masters, progress, known)
        os.remove(files["releases"])
        # An album known only by its release has the master of that release.
        for album in albums:
            one = releases.get(album["release"])
            if one and album["status"] in ("review", "none"):
                album.update(master=one["master"], status="tag", candidates=[])
        missing = {a["master"] for a in albums if a["master"]} - set(masters)
        if missing:
            masters.update(read_masters(files["masters"], albums, progress, only=missing)[0])
    os.remove(files["masters"])
    artists = choose_artists(albums, masters, records)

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
