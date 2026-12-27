"""What is looked up on the internet for artists, songs and albums: only what the website says it lacks.

    countries  MusicBrainz
    photos     Fanart.tv (with a key), Deezer, TheAudioDB and Wikimedia Commons
    links      Apple Music, YouTube Music and the video clip of each song, and Spotify for each album

Only names, titles and durations are sent to those services, never the token or the address of the website.
"""
import difflib
import re
import time
import unicodedata

import requests

import music
import pictures
from settings import VERSION, log

AGENT = "AppleMusicLibraryPanelAgent/%s ( https://github.com/hanschristian/Apple-Music-Library-Panel )" % VERSION

# Seconds between two questions to each service. MusicBrainz often refuses its own limit of one per second.
PACE = {"musicbrainz.org": 2.5, "itunes.apple.com": 3.1}

# Things looked up before their answers are sent.
BATCH = 50

# With less likeness than this, a song of a service is not the same one.
LEAST_SCORE = 0.6
SURE_SCORE = 0.85


class Busy(Exception):
    """A service does not answer now. It is tried again in the next round."""


class Internet:
    def __init__(self):
        self.session = requests.Session()
        self.session.headers["User-Agent"] = AGENT
        self.last = {}

    def wait(self, host):
        pause = self.last.get(host, 0) + PACE.get(host, 1.0) - time.time()
        if pause > 0:
            time.sleep(pause)
        self.last[host] = time.time()

    def get(self, url, **query):
        """The answer, or None when there is nothing at the address."""
        host = url.split("/")[2]
        for attempt in range(4):
            self.wait(host)
            try:
                answer = self.session.get(url, params=query, timeout=25)
            except requests.RequestException as error:
                raise Busy("%s: %s" % (host, type(error).__name__)) from None
            if answer.status_code in (403, 429, 503):
                pause = answer.headers.get("Retry-After", "")
                time.sleep(min(int(pause) if pause.isdigit() else 5 * 2 ** attempt, 120))
                continue
            return answer if answer.status_code == 200 else None
        raise Busy("%s: %d" % (host, answer.status_code))

    def json(self, url, **query):
        answer = self.get(url, **query)
        try:
            return (answer.json() if answer is not None else None) or {}
        except ValueError:
            return {}


def norm(text):
    """To compare names: without accents, case or punctuation."""
    text = unicodedata.normalize("NFKD", text or "")
    text = "".join(c for c in text if unicodedata.category(c) != "Mn").casefold()
    return " ".join(re.sub(r"[\W_]+", " ", text).split())


# Countries

def musicbrainz(internet, path, **query):
    return internet.json("https://musicbrainz.org/ws/2/" + path, fmt="json", **query)


def find_artist(internet, name):
    """ID and country code of an artist in MusicBrainz: the name has to be the same one."""
    answer = musicbrainz(internet, "artist", query='artist:"%s"' % name.replace('"', '\\"'), limit=5)
    for artist in answer.get("artists") or []:
        names = [artist.get("name"), artist.get("sort-name")] + [a.get("name") for a in artist.get("aliases") or []]
        if int(artist.get("score", 0)) >= 90 and norm(name) in map(norm, names):
            codes = (artist.get("area") or {}).get("iso-3166-1-codes") or [None]
            return artist["id"], artist.get("country") or codes[0]
    return None, None


def country(internet, website, artist):
    mbid, code = find_artist(internet, artist["name"])
    record = {"name": artist["name"], "country_checked_at": int(time.time())}
    if mbid:
        record["musicbrainz_id"] = mbid
    if code:
        record.update(country_code=code, country_source="musicbrainz")
    return {"artists": [record]}, bool(code)


# Photos

def fanart(internet, artist, mbid, key):
    if not mbid or not key:
        return None
    found = internet.json("https://webservice.fanart.tv/v3/music/" + mbid, api_key=key).get("artistthumb") or []
    best = max(found, key=lambda t: int(t.get("likes") or 0), default=None)
    return best and {"image": best.get("url"), "source": "fanart", "page": "https://fanart.tv/artist/%s/" % mbid}


def deezer(internet, artist, _mbid, _key):
    found = internet.json("https://api.deezer.com/search/artist", q=artist["name"], limit=10).get("data") or []
    same = [a for a in found if norm(a.get("name")) == norm(artist["name"])]
    mine, chosen = set(map(norm, artist["albums"])), None
    for candidate in same[:3] if mine else []:
        albums = internet.json("https://api.deezer.com/artist/%s/albums" % candidate["id"], limit=100).get("data") or []
        if mine & {norm(a.get("title")) for a in albums}:
            chosen = candidate
            break
    if chosen is None and len(same) == 1:
        chosen = same[0]
    image = (chosen or {}).get("picture_xl") or ""
    if "/artist//" in image:                     # the drawing of an artist without a photo
        return None
    return {"image": image, "source": "deezer", "page": chosen.get("link")} if image else None


def theaudiodb(internet, artist, mbid, _key):
    base = "https://www.theaudiodb.com/api/v1/json/123/"      # the public key for everyone
    found = internet.json(base + "artist-mb.php", i=mbid).get("artists") if mbid else None
    for one in found or internet.json(base + "search.php", s=artist["name"]).get("artists") or []:
        if norm(one.get("strArtist")) == norm(artist["name"]) and one.get("strArtistThumb"):
            return {"image": one["strArtistThumb"], "source": "theaudiodb",
                    "page": "https://www.theaudiodb.com/artist/%s" % one.get("idArtist")}
    return None


def wikimedia(internet, _artist, mbid, _key):
    if not mbid:
        return None
    question = 'SELECT ?image WHERE { ?artist wdt:P434 "%s"; wdt:P18 ?image } LIMIT 1' % mbid
    found = internet.json("https://query.wikidata.org/sparql", query=question, format="json")
    rows = (found.get("results") or {}).get("bindings") or []
    if not rows:
        return None
    file = requests.utils.unquote(rows[0]["image"]["value"].rsplit("/", 1)[-1])
    found = internet.json("https://commons.wikimedia.org/w/api.php", action="query", titles="File:" + file,
                          prop="imageinfo", iiprop="url|extmetadata", iiurlwidth=1200, format="json")
    page = next(iter(((found.get("query") or {}).get("pages") or {}).values()), {})
    info = (page.get("imageinfo") or [{}])[0]
    about = {k: re.sub(r"\s+", " ", re.sub(r"<[^>]+>", "", str(v.get("value") or ""))).strip()
             for k, v in (info.get("extmetadata") or {}).items()}
    return {"image": info.get("thumburl") or info.get("url"), "source": "wikimedia", "page": info.get("descriptionurl"),
            "author": about.get("Artist"), "license": about.get("LicenseShortName"),
            "license_url": about.get("LicenseUrl")}


def photo(internet, website, artist, key=None):
    mbid = artist["mbid"]
    record = {"name": artist["name"]}
    if not mbid:
        mbid = find_artist(internet, artist["name"])[0]
        if mbid:
            record["musicbrainz_id"] = mbid
    is_found = False
    for source in (fanart, deezer, theaudiodb, wikimedia):
        found = source(internet, artist, mbid, key)
        answer = internet.get(found["image"]) if found and found.get("image") else None
        try:
            images = pictures.photo(answer.content) if answer is not None else None
        except Exception:  # noqa: BLE001  not an image, or a damaged one
            images = None
        if images:
            for size, image in images.items():
                website.image(image, artist=artist["name"], size=size)
            record["photo"] = {k: v for k, v in found.items() if v and k != "image"}
            is_found = True
            break
    record["photo_checked_at"] = int(time.time())
    return {"artists": [record]}, is_found


# Links

VERSIONS = re.compile(r"\s*[\(\[][^\)\]]*(remaster|version|edit|mix|mono|stereo|feat|ft\.|live|single)[^\)\]]*[\)\]]"
                      r"|\s+-\s+.*(remaster|version|edit|mix|mono|stereo|live).*$", re.I)
GUESTS = re.compile(r"\s+(feat\.?|ft\.?|featuring|with|&|,|and|x|vs\.?)\s+.*$", re.I)


def likeness(one, other):
    if not one or not other:
        return 0.0
    if one in other or other in one:
        return 1.0
    return difflib.SequenceMatcher(None, one, other).ratio()


def score(song, title, artists, seconds):
    """From 0 to 1: 45 % title, 40 % artist and 15 % duration."""
    titles = likeness(norm(VERSIONS.sub("", song["title"])), norm(VERSIONS.sub("", title or "")))
    names = max((likeness(norm(GUESTS.sub("", song["artist"])), norm(GUESTS.sub("", a))) for a in artists if a),
                default=0.0)
    if not song.get("length") or not seconds:
        return round(0.45 * titles + 0.4 * names + 0.15 * 0.7, 3)
    apart = abs(song["length"] - seconds)
    length = 1.0 if apart <= 3 else 0.8 if apart <= 10 else 0.4 if apart <= 30 else 0.0
    total = round(0.45 * titles + 0.4 * names + 0.15 * length, 3)
    # The same title and artist with another duration is another version.
    return total if length else min(total, SURE_SCORE - 0.01)


# What a clip says that it is, when it is not the clip of the song as it was published
OTHER = {name: re.compile(r"\b(?:%s)\b" % words) for name, words in {
    "live": "live|ao vivo|en vivo|en directo|directo|unplugged|concert|concierto|top of the pops|tour|festival",
    "mix": r"re ?mix\w*|mix|dub|bootleg|mashup",
    "version": "acoustic|instrumental|karaoke|alternat\\w+|demo|cover|orchestral|sped up|slowed",
    "still": "lyrics?|letra|audio|visuali[sz]er|making of|behind the scenes|teaser|trailer",
}.items()}
BRACKETS = re.compile(r"\s*[\(\[][^\)\]]*[\)\]]")
DUET = re.compile(r"[\(\[]with ([^\)\]]+)[\)\]]", re.I)
NOISE = re.compile(r"\b(official|oficial|music|hd|4k|video ?clip|video)\b")


def is_clip(song, title, artists, seconds):
    """Whether an official video is the clip of a song, and not of a concert, of another version or only its lyrics."""
    names = [norm(GUESTS.sub("", a)) for a in artists if a] + [norm(a) for a in artists if a]
    if not {norm(song["artist"]), norm(GUESTS.sub("", song["artist"]))} & set(names):
        return False
    said, wanted = norm(title), norm(song["title"])
    duet = DUET.search(title)
    if duet and norm(duet[1]) not in norm(song["artist"] + " " + song["title"]):
        return False
    if any(words.search(said) and not words.search(wanted) for words in OTHER.values()):
        return False
    is_other = bool(OTHER["live"].search(wanted) or OTHER["mix"].search(wanted) or OTHER["version"].search(wanted))
    if is_other:
        # Of a mix or a concert, only the same one: with all the words of its name, and its duration.
        return set(NOISE.sub(" ", said).split()) == set(NOISE.sub(" ", wanted).split()) and abs((song.get("length") or 0) - seconds) <= 10

    def core(text):
        text = VERSIONS.sub("", BRACKETS.sub("", text) or text)
        parts = [p for p in re.split(r"\s+[-–—|]\s+", text) if norm(p) not in names]
        return " ".join(NOISE.sub(" ", norm(parts[0] if parts else text)).split())
    if difflib.SequenceMatcher(None, core(title), core(song["title"])).ratio() < 0.9:
        return False
    # Clips have scenes before and after the song, but not one as long as the song.
    return not song.get("length") or 0.6 <= seconds / song["length"] <= 1.7


def views(text):
    """The number in 312M, 4.5K or 147."""
    number = re.match(r"([\d.]+)([KMB]?)", (text or "").replace(",", ""))
    return float(number[1]) * {"": 1, "K": 1e3, "M": 1e6, "B": 1e9}[number[2]] if number else 0


def question(song):
    return "%s %s" % (GUESTS.sub("", song["artist"]), VERSIONS.sub("", song["title"]))


class Songs:
    """Finds songs in Apple Music and YouTube Music."""

    def __init__(self, internet):
        self.internet = internet
        self.region = music.region()
        self.youtube_music = None

    def apple(self, song):
        found = self.internet.json("https://itunes.apple.com/search", term=question(song), entity="song", limit=5,
                                   country=self.region)
        return [((s.get("trackViewUrl") or "").split("&uo=")[0], s.get("trackName"), [s.get("artistName")],
                 (s.get("trackTimeMillis") or 0) / 1000) for s in found.get("results") or []]

    def ask_youtube(self, song, kind):
        from ytmusicapi import YTMusic
        self.youtube_music = self.youtube_music or YTMusic(language="en")
        self.internet.wait("music.youtube.com")
        try:
            found = self.youtube_music.search(question(song), filter=kind, limit=5) or []
        except Exception as error:  # noqa: BLE001  an unofficial service fails in many ways
            raise Busy("music.youtube.com: %s" % type(error).__name__) from None
        return [f for f in found if f.get("videoId")]

    def youtube(self, song):
        return [("https://music.youtube.com/watch?v=" + s["videoId"], s.get("title"),
                 [a.get("name") for a in s.get("artists") or []], s.get("duration_seconds") or 0)
                for s in self.ask_youtube(song, "songs")]

    def clip(self, song):
        """The official video of a song, if other websites can show it."""
        clips = []
        for found in self.ask_youtube(song, "videos"):
            title, seconds = found.get("title") or "", found.get("duration_seconds") or 0
            artists = [a.get("name") for a in found.get("artists") or []]
            if found.get("videoType") == "MUSIC_VIDEO_TYPE_OMV" and is_clip(song, title, artists, seconds):
                clips.append((views(found.get("views")), found["videoId"]))
        # The clip that everybody knows, before a later one of the same song.
        for _, video in sorted(clips, reverse=True)[:3]:
            url = "https://www.youtube.com/watch?v=" + video
            if self.internet.get("https://www.youtube.com/oembed?format=json&url=" + requests.utils.quote(url, safe="")) is not None:
                return url
        return None

    def find_clip(self, song):
        url = self.clip(song)
        record = {"song": song["song"], "service": "clip", "checked_at": int(time.time())}
        return {"song-links": [dict(record, url=url) if url else record]}, bool(url)

    def find(self, song):
        records = []
        for service in song["services"]:
            found = [(score(song, title, artists, seconds), url)
                     for url, title, artists, seconds in getattr(self, service)(song) if url]
            best, url = max(found, default=(0, None))
            record = {"song": song["song"], "service": service, "checked_at": int(time.time())}
            records.append(dict(record, url=url, score=best) if best >= LEAST_SCORE else record)
        return {"song-links": records}, any("url" in r for r in records)


SPOTIFY = re.compile(r"^https?://open\.spotify\.com/album/[A-Za-z0-9]{22}")


def album_link(internet, album):
    """Address of an album in Spotify that MusicBrainz knows, for this release or another one of the same album."""
    releases = []
    if str(album["release"] or "").isdigit():
        address = "https://www.discogs.com/release/" + str(album["release"])
        found = musicbrainz(internet, "url", resource=address, inc="release-rels")
        releases = [r["release"]["id"] for r in found.get("relations") or [] if r.get("release")]
    if not releases:
        words = 'release:"%s"' % album["title"].replace('"', "")
        if not album["various"]:
            words += ' AND artist:"%s"' % album["artist"].replace('"', "")
        found = musicbrainz(internet, "release", query=words, limit=5)
        releases = [r["id"] for r in found.get("releases") or []
                    if int(r.get("score") or 0) >= 90 and likeness(norm(r.get("title")), norm(album["title"])) >= 0.9]

    def spotify(entity):
        addresses = (((r.get("url") or {}).get("resource") or "").split("?")[0] for r in entity.get("relations") or [])
        return next(filter(SPOTIFY.match, addresses), None)

    for release in releases[:3]:
        found = musicbrainz(internet, "release/" + release, inc="url-rels release-groups")
        url = spotify(found)
        group = (found.get("release-group") or {}).get("id")
        if not url and group:
            others = musicbrainz(internet, "release", **{"release-group": group, "inc": "url-rels", "limit": 50})
            url = next(filter(None, map(spotify, others.get("releases") or [])), None)
        if url:
            return url
    return None


def album(internet, album):
    url = album_link(internet, album)
    link = {"checked_at": int(time.time())}
    if url:
        link["url"] = url
    return {"albums": [{"artist": album["artist"], "title": album["title"], "links": {"spotify": link}}]}, bool(url)


# Rounds

def run(website, kind, fanart_key=None):
    """Looks up everything that is missing of one kind: countries, photos or links."""
    internet = Internet()
    songs = Songs(internet) if kind == "links" else None
    tasks = {
        "countries": [("countries", lambda item: country(internet, website, item))],
        "photos": [("photos", lambda item: photo(internet, website, item, fanart_key))],
        "links": [("links", lambda item: songs.find(item)), ("clips", lambda item: songs.find_clip(item)),
                  ("album-links", lambda item: album(internet, item))],
    }[kind]
    checked = found = 0
    website.report(kind, "running", checked=0, found=0)
    for task, look in tasks:
        failed = 0
        seen = set()
        while failed < 5:
            items = [i for i in website.work(task, BATCH) if repr(i) not in seen]
            if not items:
                break
            records = {}
            for item in items:
                seen.add(repr(item))
                try:
                    results, is_found = look(item)
                except Busy as error:
                    failed += 1
                    log("%s: %s" % (kind, error))
                    if failed >= 5:
                        break
                    continue
                failed = 0
                checked, found = checked + 1, found + is_found
                for name, rows in results.items():
                    records.setdefault(name, []).extend(rows)
            if records:
                website.send(records)
            website.report(kind, "running", checked=checked, found=found)
    website.report(kind, "done", checked=checked, found=found)
    return checked, found
