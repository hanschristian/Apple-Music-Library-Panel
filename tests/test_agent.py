"""Tests of the agent with an invented library and the real website, on this computer.

    python3 -m unittest discover tests

They need PHP and the libraries of agent/requirements.txt.
"""
import gzip
import io
import json
import os
import re
import shutil
import signal
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from concurrent import futures
from unittest import mock

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(ROOT, "agent"))
sys.path.insert(0, os.path.join(ROOT, "tests"))

import agent  # noqa: E402
import discogs  # noqa: E402
import lastfm  # noqa: E402
import library  # noqa: E402
import listen  # noqa: E402
import lookups  # noqa: E402
import music  # noqa: E402
import pictures  # noqa: E402
import orders  # noqa: E402
import plays  # noqa: E402
import settings  # noqa: E402
import station_time  # noqa: E402
import requests  # noqa: E402
import web_plays  # noqa: E402
import tags  # noqa: E402
from mutagen.id3 import APIC, ID3, TALB, TIT2, TPE1, TXXX  # noqa: E402
from PIL import Image  # noqa: E402
from test_song_ids import make_mp3  # noqa: E402
from website import Website  # noqa: E402

TOKEN = """require '%s/src/autoload.php';
$db = new MusicLibrary\\Storage\\Db(getenv('MUSIC_STORAGE_DATABASE'));
$db->migrate('%s/sql/sqlite');
echo (new MusicLibrary\\Sync\\Token(new MusicLibrary\\Storage\\AgentStore($db), getenv('MUSIC_SECURITY_SESSION_SECRET')))->value();
""" % (ROOT, ROOT)


def picture(colour, size=640):
    out = io.BytesIO()
    Image.new("RGB", (size, size), colour).save(out, "PNG")
    return out.getvalue()


class Case(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.folder)
        for patch in (mock.patch.object(settings, "FOLDER", os.path.join(self.folder, "agent")),
                      mock.patch.object(settings, "log", lambda text: None),
                      mock.patch.object(agent, "log", lambda text: None),
                      mock.patch.object(lookups, "log", lambda text: None)):
            patch.start()
            self.addCleanup(patch.stop)

    def song(self, pid, title="Paper Boats", album="Harbour Lights", colour="red", **more):
        path = os.path.join(self.folder, "%s.mp3" % title)
        if not os.path.exists(path):
            make_mp3(path)
            file = ID3(path)
            file.add(TIT2(encoding=3, text=[title]))
            file.add(TPE1(encoding=3, text=["The Lanterns"]))
            file.add(TALB(encoding=3, text=[album]))
            file.delall("APIC")
            if colour:
                file.add(APIC(encoding=0, mime="image/png", type=3, desc="", data=picture(colour)))
            file.save(path)
        return dict({"pid": pid, "path": path, "play_count": 1, "skip_count": 0, "last_played_at": None,
                     "added_at": 1700000000, "rating": None, "loved": False, "album_loved": False, "compilation": False,
                     "music": {}}, **more)


class Library(Case):
    def test_tags(self):
        read = tags.read(self.song("A")["path"])
        self.assertEqual(("Paper Boats", "The Lanterns", "Dream Pop/ Electronic", "MP3", 40),
                         tuple(read[k] for k in ("title", "artist", "genre", "codec", "cover_hash"))[:4] + (len(read["cover_hash"]),))
        self.assertEqual("Paper boats\non the water", read["lyrics"])
        self.assertEqual((3, 12), tags._pair("3/12"))
        self.assertEqual((3, None), tags._pair([(3, 0)]))
        self.assertEqual("one\n\ntwo", tags._lyrics("[00:01.10]one\n\n\n\n[ar: x][00:02]two"))
        self.assertIn("error", tags.read(__file__))

    def test_same_file_twice(self):
        one, two = self.song("A", play_count=2), self.song("B", play_count=3, added_at=1600000000, loved=True)
        songs, merged = library.merge([one, two])
        self.assertEqual((["B"], {"A": "B"}, 5, True), ([s["pid"] for s in songs], merged, songs[0]["play_count"], songs[0]["loved"]))
        lists = [{"id": "P", "kind": "manual", "name": "x", "items": ["A", "B", "S"]},
                 {"id": "Q", "kind": "manual", "name": "stations", "items": ["S"]},
                 {"id": "F", "kind": "folder", "name": "y", "items": ["A"]}]
        records = library.playlist_records(lists, {"B": "uid"}, merged, {"S"})
        self.assertEqual([["uid", "S"], ["A"]], [r["items"] for r in records])

    def test_ids(self):
        songs = [self.song(p, title=t) for p, t in (("A", "One"), ("B", "One copy"), ("C", "Two"), ("D", "Four"))]
        files = {s["path"]: {} for s in songs}
        files[songs[0]["path"]]["uid"] = files[songs[1]["path"]]["uid"] = "tag"
        ids = library.assign_ids(songs, files, {"server": ["x", "C"]})
        self.assertEqual(("tag", "server"), (ids["A"], ids["C"]))
        self.assertEqual(4, len(set(ids.values())))
        # Another persistent ID for the same file, as when it is added again to Music.
        songs[3] = dict(songs[3], pid="E")
        again = library.assign_ids(songs, files, {})
        self.assertEqual((ids["B"], ids["D"]), (again["B"], again["E"]))

    def test_missing_disk(self):
        server = {"songs": {str(i): ["x", None] for i in range(100)}, "playlists": {}, "stations": {}}
        records = {"songs": [{"id": "1", "sent": "x"}], "playlists": [], "stations": []}
        with self.assertRaises(settings.Problem) as caught:
            library.differences(records, server)
        self.assertEqual(("many_missing", 99), (caught.exception.code, caught.exception.values["n"]))
        self.assertEqual(99, len(library.differences(records, server, accept=True)[1]["songs"]))


class Plays(Case):
    def listen(self, *events):
        now = 1000
        for pid, seconds in events:
            for _ in range(0, seconds, 15):
                plays.note(pid and {"pid": pid, "title": pid, "artist": "X", "album": "", "length": 100}, now)
                now += 15
        plays.note(None, now)
        return [r["pid"] for r in plays.waiting()]

    def test_half_of_the_song(self):
        self.assertEqual(["A"], self.listen(("A", 60), ("B", 30), (None, 60)))

    def test_pause(self):
        self.assertEqual(["A"], self.listen(("A", 30), (None, 600), ("A", 45)))

    def test_long_pause_is_another_play(self):
        self.assertEqual([], self.listen(("A", 30), (None, 2000), ("A", 30)))

    def test_song_that_repeats(self):
        self.assertEqual(["A", "A"], self.listen(("A", 180)))

    def test_what_was_sent_is_not_sent_again(self):
        self.listen(("A", 60))
        plays.mark_sent(plays.waiting())
        self.assertEqual([], plays.waiting())


class StationTime(Case):
    def listen(self, now, *events):
        for pid, seconds in events:
            for _ in range(0, seconds, 15):
                station_time.note(pid and {"pid": pid, "stream": "https://example.com/" + pid}, now)
                now += 15
        station_time.note(None, now)
        return now

    def rows(self):
        return [(r["station"], r["seconds"]) for r in station_time.waiting()]

    def test_each_station(self):
        self.listen(1000, ("A", 600), ("B", 30), (None, 60), ("A", 45))
        self.assertEqual([("A", 600), ("B", 30), ("A", 45)], self.rows())

    def test_sleep_does_not_count(self):
        now = self.listen(1000, ("A", 60))
        station_time.note({"pid": "A", "stream": "x"}, now)
        station_time.note({"pid": "A", "stream": "x"}, now + 8 * 3600)
        station_time.note({"pid": "A", "stream": "x"}, now + 8 * 3600 + 15)
        self.assertEqual([("A", 60), ("A", station_time.LONGEST_GAP), ("A", 15)], self.rows())

    def test_what_was_sent_is_sent_again_only_when_it_grows(self):
        station = {"pid": "A", "stream": "x"}
        for now in (1000, 1015, 1030):
            station_time.note(station, now)
        sent = station_time.waiting()
        station_time.note(station, 1045)             # while it was being sent
        station_time.mark_sent(sent)
        self.assertEqual([("A", 45)], self.rows())
        station_time.mark_sent(station_time.waiting())
        self.assertEqual([], self.rows())
        station_time.note(station, 1060)
        self.assertEqual([(1000, 60)], [(r["at"], r["seconds"]) for r in station_time.waiting()])
        station_time.mark_sent(station_time.waiting())
        station_time.note(None, 1060)
        self.assertEqual([], settings.load("station-time")["rows"])


@unittest.skipUnless(os.path.exists("/usr/bin/osascript"), "only on a Mac")
class WhatMusicSays(Case):
    def playing(self, stream, length, stations):
        """The script of the agent, with a Music that is not the real one."""
        # The name Application cannot be given another value, except inside a function.
        fake = """(function (Application) { return eval(%s); })(function () {
            var say = function (value) { return function () { return value; }; }, given = %s;
            return {running: say(true), playerState: say("playing"), currentStreamURL: say(given.stream), currentStreamTitle: say("One"),
                currentTrack: {persistentID: say("R"), name: say("Night Bus"), artist: say(""), album: say(""), duration: say(given.length)},
                libraryPlaylists: [{urlTracks: {whose: function (wanted) {
                    return given.stations.filter(function (id) { return id === wanted.persistentID; })
                        .map(function (id) { return {address: say("https://example.com/" + id)}; });
                }}}]};
        });""" % (json.dumps(music.PLAYING), json.dumps({"stream": stream, "length": length, "stations": stations}))
        with mock.patch.object(music, "PLAYING", fake):
            said = music.playing()
        return said["stream"], said["on_air"]

    def test_station(self):
        self.assertEqual(("https://example.com/live", "One"), self.playing("https://example.com/live", None, []))

    def test_station_without_the_address_of_what_plays(self):
        self.assertEqual(("https://example.com/R", "One"), self.playing(None, None, ["Q", "R"]))

    def test_plays(self):
        fake = """(function (Application) { return eval(%s); })(function () {
            var track = function (count, date) {
                var made = {};
                Object.defineProperty(made, "playedCount", {get: function () { return function () { return count; }; }, set: function (v) { count = v; }});
                Object.defineProperty(made, "playedDate", {get: function () { return function () { return date; }; }, set: function (v) { date = v; }});
                return made;
            };
            var there = {A: track(3, null), B: track(9, new Date(5000000))};
            var tracks = {whose: function (wanted) { return function () {
                return there[wanted.persistentID] ? [there[wanted.persistentID]] : [];
            }; }};
            return {libraryPlaylists: [{fileTracks: tracks, urlTracks: tracks}]};
        });""" % json.dumps(music.PLAYS)
        with mock.patch.object(music, "PLAYS", fake):
            said = music.plays([{"pid": "A", "kind": "fileTracks"}, {"pid": "A", "kind": "fileTracks", "count": 5, "at": 7000},
                                {"pid": "B", "kind": "urlTracks", "count": 8, "at": 4000}, {"pid": "C", "kind": "urlTracks"}])
        self.assertEqual([{"count": 3, "at": 0}, {"count": 5, "at": 7000}, {"count": 9, "at": 5000}, {"error": "missing"}], said)

    def test_song(self):
        self.assertEqual(("", ""), self.playing(None, 100, ["R"]))
        self.assertEqual(("", ""), self.playing(None, None, ["Q"]))


class Playing(Case):
    def test_station(self):
        """What it plays is told when it changes, and it does not count as a song."""
        worker = agent.Agent.__new__(agent.Agent)
        worker.website, worker.playing = mock.Mock(), None
        worker.website.now_playing.return_value = False
        worker.usage_at, worker.children, worker.not_before = None, {}, 5000
        station = {"pid": "R", "title": "Night Bus", "artist": "", "album": "", "length": 0,
                   "stream": "https://example.com/live"}
        for now, on_air in ((1000, "One"), (1015, "One"), (1030, "Two"), (1300, "Two")):
            with mock.patch.object(music, "playing", lambda on_air=on_air: dict(station, on_air=on_air)):
                worker.play(now)
        self.assertEqual(["One", "One", "Two", "Two"],
                         [call.args[0]["on_air"] for call in worker.website.now_playing.call_args_list])
        self.assertEqual([], plays.waiting())
        self.assertEqual([90], [r["seconds"] for r in station_time.waiting()])
        # It is sent within an hour, but not before the next try when the website fails.
        self.assertEqual(5000, worker.usage_at)

    def test_pauses_when_the_website_starts_later(self):
        worker = agent.Agent.__new__(agent.Agent)
        worker.website, worker.playing = mock.Mock(), None
        worker.usage_at, worker.children, worker.not_before = None, {}, 0
        song = {"pid": "A", "title": "Paper Boats", "artist": "", "album": "", "length": 100, "stream": ""}
        for answers, can_pause, told in (([False], True, [song]), ([True, False], True, [song, None]), ([True], False, [song])):
            worker.website.now_playing.reset_mock()
            worker.website.now_playing.side_effect = answers
            with mock.patch.object(music, "playing", lambda: dict(song)), \
                    mock.patch.object(music, "pause", return_value=can_pause) as pause:
                worker.play(1000)
            self.assertEqual(told, [call.args[0] for call in worker.website.now_playing.call_args_list])
            self.assertEqual(answers[0], pause.called)
        # A station that is being added to Music is not something that the owner plays.
        worker.website.now_playing.reset_mock()
        worker.children = {"orders": None}
        with mock.patch.object(music, "playing", lambda: dict(song, stream="https://example.com/x")):
            worker.play(1015)
        worker.website.now_playing.assert_not_called()

    def test_station_without_the_website(self):
        """Nothing is lost when the website does not answer."""
        worker = agent.Agent.__new__(agent.Agent)
        worker.website, worker.playing = mock.Mock(), None
        worker.website.now_playing.return_value = False
        worker.usage_at, worker.children, worker.not_before = None, {}, 0
        worker.website.now_playing.side_effect = settings.Problem("no_website")
        with mock.patch.object(music, "playing", lambda: {"pid": "R", "stream": "https://example.com/live"}):
            for now in (1000, 1015, 1030):
                with self.assertRaises(settings.Problem):
                    worker.play(now)
        self.assertEqual([30], [r["seconds"] for r in station_time.waiting()])


class Lookups(Case):
    song = {"title": "Slow Tide (Remastered 2011)", "artist": "The Lanterns feat. X", "length": 200, "song": "u"}

    def test_score(self):
        self.assertEqual(1.0, lookups.score(self.song, "Slow Tide", ["The Lanterns"], 201))
        self.assertLess(lookups.score(self.song, "Slow Tide", ["The Lanterns"], 300), lookups.SURE_SCORE)
        self.assertLess(lookups.score(self.song, "Other", ["Nobody"], 200), lookups.LEAST_SCORE)

    def test_photo(self):
        images = pictures.photo(picture("blue", 700))
        self.assertEqual([600, 300], [Image.open(io.BytesIO(images[s])).width for s in (600, 300)])
        self.assertIsNone(pictures.photo(picture("blue", 100)))
        self.assertEqual(b"", pictures.cover(picture("blue", 400))[600])

    def test_services_do_not_get_the_token(self):
        internet = lookups.Internet()
        self.assertNotIn("X-Agent-Token", internet.session.headers)


class Discogs(Case):
    MASTERS = """<masters>
<master id="1"><main_release>11</main_release><artists><artist><id>5</id><name>Lanterns, The</name></artist></artists>
<genres><genre>Rock</genre></genres><styles><style>Dream Pop</style></styles><year>1997</year><title>Harbour Lights</title></master>
<master id="2"><artists><artist><id>6</id><name>Nobody</name></artist></artists><year>1990</year><title>Harbour Lights</title></master>
<master id="3"><artists><artist><id>5</id><name>Lanterns, The</name></artist></artists><year>1999</year><title>Twice</title></master>
<master id="4"><artists><artist><id>5</id><name>Lanterns, The</name></artist></artists><year>2001</year><title>Twice</title></master>
</masters>"""
    RELEASES = """<releases><release id="11"><title>Harbour Lights</title><labels><label name="Pier (2)" catno="P1"/></labels>
<extraartists><artist><name>Ann (3)</name><role>Producer [All]</role></artist></extraartists>
<formats><format name="Vinyl" qty="2"><descriptions><description>LP</description></descriptions></format></formats>
<country>UK</country><notes>By [a=Ann (3)]. [b]Loud[/b]</notes><master_id>1</master_id></release></releases>"""
    ARTISTS = """<artists><artist><id>5</id><name>Lanterns, The</name><profile>A band.</profile>
<members><id>7</id><name id="7">Ann (3)</name></members><urls><url>https://example.com/</url></urls></artist></artists>"""

    def test_run(self):
        sent, website = {}, mock.Mock()
        album = {"artist": "The Lanterns", "title": "Harbour Lights", "various": 0, "discogs_master": None,
                 "discogs_release": None, "chosen_master": None, "chosen_release": None}
        website.work.return_value = [album, dict(album, title="Twice"), dict(album, title="Unknown"),
                                     dict(album, title="Mine", chosen_master=2)]
        website.send.side_effect = sent.update
        contents = {"masters": self.MASTERS, "releases": self.RELEASES, "artists": self.ARTISTS}

        def download(url, file, *_):
            with gzip.open(file, "wb") as fh:
                fh.write(contents[url].encode())
        with mock.patch.multiple(discogs, newest=lambda kinds: ("20261201", {k: k for k in kinds}), download=download,
                                 ask=lambda *_, **__: mock.Mock(headers={})):
            discogs.run(website, full=True)
        one, twice, unknown, mine = sent["albums"]
        self.assertEqual(("auto", 1, 11, "2× Vinyl, LP", "Pier", "By Ann. Loud", [["Producer", ["Ann"]]]),
                         (one["discogs_status"],) + tuple(one["discogs"][k] for k in (
                             "master_id", "release_id", "format", "label", "notes", "credits")))
        self.assertEqual(("auto", 3, 1999), (twice["discogs_status"], twice["discogs"]["master_id"], twice["discogs"]["original_year"]))
        self.assertEqual(("none", None), (unknown["discogs_status"], unknown["discogs"]))
        self.assertEqual((2, 1990), (mine["chosen"]["master_id"], mine["chosen"]["original_year"]))
        self.assertEqual(("The Lanterns", ["Ann"]), (sent["artists"][0]["name"], sent["artists"][0]["discogs"]["members"]))
        self.assertEqual([], os.listdir(settings.path("discogs")))

    def test_matching(self):
        def record(tag, uid, artist, title, year, more="", number=5):
            return ("<%s id='%d'><artists><artist><id>%d</id><name>%s</name></artist></artists><title>%s</title>%s%s</%s>" % (
                tag, uid, number, artist, title, "<year>%s</year>" % year if tag == "master" else "<released>%s-01-02</released>" % year, more, tag))
        contents = {
            "masters": "<masters>%s</masters>" % "".join((
                record("master", 1, "Tide (6)", "Tide: El Huracán Mexicano", 1998), record("master", 2, "Tide (6)", "Up &amp; Down", 0),
                record("master", 3, "Tide (6)", "Up And Down", 2001), record("master", 4, "Tide (6)", "Up &amp; Down", 1999),
                record("master", 5, "Tide (6)", "Film", 1990), record("master", 6, "Tide (6)", "Harbour", 1991),
                record("master", 7, "潮", "Night", 1984, number=9), record("master", 8, "Various", "Café", 2001, number=194))),
            "releases": "<releases>%s</releases>" % "".join((
                record("release", 21, "Tide (6)", "Alone", 2005), record("release", 22, "Tide (6)", "Alone", 2003),
                record("release", 23, "Tide (6)", "Other Name", 2003, "<master_id>5</master_id>"))),
            "artists": "<artists><artist><id>5</id><name>Tide (6)</name></artist><artist><id>9</id><name>潮</name>"
                       "<namevariations><name>Ushio</name></namevariations></artist></artists>",
        }
        album = {"artist": "Tide", "various": 0, "discogs_master": None, "discogs_release": None,
                 "chosen_master": None, "chosen_release": None}
        titles = ["Tide - El Huracan Mexicano", "Up & Down", "Film (Original Motion Picture Soundtrack)", "Harbour (Live In Japan)",
                  "Café", "Alone", "Other Name", "Nothing"]
        sent, website = {}, mock.Mock()
        website.work.return_value = [dict(album, title=t) for t in titles] + [
            dict(album, artist="Ushio feat. Ann", title="Night")]
        website.send.side_effect = sent.update

        def download(url, file, *_):
            with gzip.open(file, "wb") as fh:
                fh.write(contents[url].encode())
        with mock.patch.multiple(discogs, newest=lambda kinds: ("20261201", {k: k for k in kinds}), download=download,
                                 ask=lambda *_, **__: mock.Mock(headers={})):
            discogs.run(website, full=True)
        found = [(a["discogs_status"], (a["discogs"] or {}).get("master_id") or (a["discogs"] or {}).get("candidates")
                  or (a["discogs"] or {}).get("release_id")) for a in sent["albums"]]
        self.assertEqual([("auto", 1), ("auto", 4), ("auto", 5), ("review", [6]), ("review", [8]), ("auto", 22), ("auto", 5),
                          ("none", None), ("auto", 7)], found)
        self.assertEqual(2003, sent["albums"][5]["discogs"]["original_year"])
        self.assertEqual(["Tide"], [a["name"] for a in sent["artists"]])

    def test_titles(self):
        def found(artist, title, names, record, various=False):
            albums = [{"artist": artist, "title": title, "various": various}]
            return dict(discogs.Titles(albums).find(names, record)).get(0, 9) < discogs.Titles.SAME
        film = "Original Motion Picture Score For The Long Tide"
        self.assertTrue(found("Tide", "The Long Tide (Original Motion Picture Score)", {"tide"}, film))
        self.assertFalse(found("Tide", "The Short Tide (Original Motion Picture Score)", {"tide"}, film))
        self.assertFalse(found("Tide", "The Score", {"tide"}, "Original Motion Picture Soundtrack"))
        self.assertTrue(found("Ann", "Night II", {"various"}, "Ann Presents Night Vol. 2"))
        self.assertFalse(found("Ann", "Night II", {"various"}, "Ann Presents Night Vol. 3"))
        self.assertFalse(found("Ann", "Night II", {"various"}, "Night II"))
        self.assertTrue(found("Ushio", "Night/ ナイト", {"ushio"}, "Night"))
        self.assertFalse(found("Ushio", "Night / Day", {"ushio"}, "Night"))
        ann = discogs.Titles([{"artist": "Ann", "title": title, "various": False, "year": 2001}
                              for title in ("Night of Tides", "Diva")])
        level = lambda *of: dict(ann.find(*of)).get(0, 9)  # noqa: E731
        self.assertEqual([discogs.Titles.SHARED, discogs.Titles.SHARED, discogs.Titles.OTHER, 9], [
            level({"ann and ben"}, "Night of Tides", 1990, {"ann", "ben"}), level({"various"}, "Night of Tides", 2002),
            level({"various"}, "Night of Tides", 1990), level({"ben"}, "Night of Tides", 2001)])
        self.assertEqual([(1, discogs.Titles.OTHER)], list(ann.find({"various"}, "Diva", 2001)))
        self.assertTrue(found("Ann & Rubén/Ann & Ruben", "Night", {discogs.group_key("Rubén, Ann")}, "Night"))


class LastFm(Case):
    def test_exports(self):
        file = os.path.join(self.folder, "x.json")
        track = {"artist": {"#text": "Us3"}, "name": "Cantaloop", "album": {"#text": "Y"}, "date": {"uts": "5"}}
        love = {"artist": {"name": "Molotov"}, "name": "Z", "date": {"uts": "7"}}
        with open(file, "w", encoding="utf-8") as fh:
            json.dump([{"track": [track, dict(track, date=None)]}, [love]], fh)
        self.assertEqual({
            "plays": [{"at": 5, "artist": "Us3", "title": "Cantaloop", "album": "Y", "source": "lastfm"}],
            "loved": [{"at": 7, "artist": "Molotov", "title": "Z"}],
        }, lastfm.read(file))


class Settings(Case):
    def test_token_needs_https(self):
        os.makedirs(settings.FOLDER)
        for address, code in (("http://example.com/music/", "not_https"), ("https://example.com/music", None),
                              ("http://localhost:8010/music/", None)):
            with open(settings.path("config.json"), "w", encoding="utf-8") as fh:
                json.dump({"address": address, "token": "x"}, fh)
            try:
                self.assertTrue(settings.config()["address"].endswith("/music/"))
                self.assertIsNone(code)
            except settings.Problem as problem:
                self.assertEqual(code, problem.code)


@unittest.skipUnless(shutil.which("php"), "PHP is not installed")
class WithTheWebsite(Case):
    """An agent and a website that has nothing yet."""

    def setUp(self):
        super().setUp()
        with socket.socket() as free:
            free.bind(("127.0.0.1", 0))
            port = free.getsockname()[1]
        address = "http://localhost:%d" % port
        self.images = os.path.join(self.folder, "images")
        environment = dict(
            os.environ, PHP_CLI_SERVER_WORKERS="4", MUSIC_SITE_ENVIRONMENT="production", MUSIC_SITE_BASE_URL=address, MUSIC_SITE_BASE_PATH="/music/",
            MUSIC_STORAGE_DATABASE=os.path.join(self.folder, "library.db"), MUSIC_STORAGE_IMAGES=self.images,
            MUSIC_STORAGE_CACHE=os.path.join(self.folder, "cache"), MUSIC_SECURITY_SESSION_SECRET="s" * 32)
        token = subprocess.run(["php", "-r", TOKEN], env=environment, capture_output=True, text=True, check=True).stdout
        self.environment = environment
        server = subprocess.Popen(["php", "-S", "localhost:%d" % port, os.path.join(ROOT, "public/index.php")],
                                  env=environment, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        self.addCleanup(server.wait)
        # The workers of PHP go on when only their server ends.
        self.addCleanup(lambda: os.killpg(server.pid, signal.SIGTERM))
        self.website = Website({"address": address + "/music/", "token": token})
        for _ in range(50):
            try:
                self.website.state()
                break
            except settings.Problem:
                time.sleep(0.1)
        self.library = {"stations": [], "playlists": [], "songs": [
            self.song("A"), self.song("B", "Slow Tide"), self.song("C", "Night Swim", "Other Album", "green")]}
        patch = mock.patch.object(music, "load", lambda: json.loads(json.dumps(self.library)))
        patch.start()
        self.addCleanup(patch.stop)

    def manifest(self):
        return self.website.call("manifest")

    def page(self, path):
        return self.website.session.get(self.website.address + path, timeout=10)


class Synchronisation(WithTheWebsite):
    def test_first_load_and_changes(self):
        self.library["stations"] = [{"id": "S", "name": "Radio", "stream": "https://example.com/x", "genre": None}]
        self.library["playlists"] = [{"id": "P", "parent": None, "kind": "smart", "name": "Mine", "description": "Text",
                                      "items": ["A", "S", "C"]}]
        self.assertTrue(agent.synchronise(self.website))
        there = self.manifest()
        self.assertEqual((3, ["P"], ["S"]), (len(there["songs"]), list(there["playlists"]), list(there["stations"])))
        self.assertEqual(200, self.page("album/the-lanterns/harbour-lights/").status_code)
        cover = os.path.join(self.images, "album/the-lanterns/harbour-lights")
        self.assertEqual(["cover-600.jpg", "cover.jpg"], sorted(os.listdir(cover)))
        self.assertTrue(os.path.exists(os.path.join(self.images, "playlist/mine/cover.jpg")))
        self.assertEqual([], self.website.work("covers"))

        # Nothing has changed: nothing is sent.
        with mock.patch.object(self.website, "send") as send:
            self.assertTrue(agent.synchronise(self.website))
            send.assert_not_called()

        # One more play can wait, unless it is asked for.
        self.library["songs"][0]["play_count"] = 9
        self.assertFalse(agent.synchronise(self.website))
        self.assertTrue(agent.synchronise(self.website, force=True))

        # Neither does a station that was listened to hurry it, and its time waits with it.
        self.library["stations"][0].update(play_count=2, last_played_at=1766000000)
        for now in (1000, 1015):
            station_time.note({"pid": "S", "stream": "https://example.com/x"}, now)
        self.assertFalse(agent.synchronise(self.website))
        self.assertEqual(1, len(station_time.waiting()))
        self.assertTrue(agent.synchronise(self.website, force=True))
        self.assertEqual([], station_time.waiting())
        self.assertIn("2 plays · 1 min", self.page("radio/").text)
        self.assertIn("1 min, counted since", self.page("radio/radio/").text)

        # Only the song that changed is sent.
        file = ID3(self.library["songs"][1]["path"])
        file.add(TIT2(encoding=3, text=["Fast Tide"]))
        file.save()
        real = self.website.send
        with mock.patch.object(self.website, "send", side_effect=real) as send:
            self.assertTrue(agent.synchronise(self.website))
            (order, removed, _), _ = send.call_args
            self.assertEqual((["Fast Tide"], ["songs"], {}), ([s["title"] for s in order["songs"]], list(order), removed))
        self.assertEqual(200, self.page("song/the-lanterns/fast-tide/").status_code)

        # A song leaves.
        del self.library["songs"][2]
        agent.synchronise(self.website)
        self.assertEqual(2, len(self.manifest()["songs"]))

        # An agent that starts from nothing recognises the songs of the website.
        shutil.rmtree(settings.FOLDER)
        with mock.patch.object(self.website, "send") as send:
            agent.synchronise(self.website)
            send.assert_not_called()

    def test_plays_of_the_website(self):
        self.library["stations"] = [{"id": "S", "name": "Radio", "stream": "https://example.com/x", "genre": None, "play_count": 4}]
        agent.synchronise(self.website)
        uid = next(uid for uid, entry in settings.load("ids").items() if entry["pid"] == "A")
        database = os.path.join(self.folder, "library.db")

        def play(kind, name, at):
            code = "require '%s/src/autoload.php'; (new MusicLibrary\\Storage\\PlayerStore(new MusicLibrary\\Storage\\Db($argv[1])))->%s;"
            call = "song($argv[2], (int) $argv[3])" if kind == "song" else "station($argv[2], (int) $argv[3], 90)"
            subprocess.run(["php", "-r", code % (ROOT, call), database, name, str(at)], check=True)

        def counts():
            code = "echo json_encode([%s]);" % ", ".join(
                "$d->query(\"SELECT play_count FROM %s WHERE uid = '%s'\")->fetchColumn()" % pair
                for pair in (("songs", uid), ("stations", "S")))
            done = subprocess.run(["php", "-r", "$d = new PDO('sqlite:' . $argv[1]); " + code, database], check=True, capture_output=True)
            return json.loads(done.stdout)

        told, there = [], {"A": 1, "S": 4}

        def in_music(items):
            for item in items:
                there[item["pid"]] = max(there[item["pid"]], item.get("count", 0))
            told.append(items)
            return [{"count": there[i["pid"]], "at": i.get("at", 0)} for i in items]

        now = int(time.time())
        play("song", uid, now - 900)
        play("song", uid, now - 900)                 # the same one, sent again
        play("song", uid, now - 300)
        play("station", "S", now - 200)
        self.assertEqual([3, 5], counts())
        self.assertEqual(3, self.website.state()["plays"])

        # Until Music has them, what it sends does not take them away.
        self.library["songs"][0]["play_count"] = there["A"] = 2
        with mock.patch.object(web_plays, "next_time", lambda: time.time() + 60), mock.patch.object(music, "plays", in_music):
            agent.synchronise(self.website)
            settings.save("last-sync", dict(settings.load("last-sync"), at=0))
            agent.synchronise(self.website)
        self.assertEqual(([], [4, 5]), (told, counts()))

        with mock.patch.object(music, "open_hidden", lambda: True), mock.patch.object(music, "plays", in_music):
            # The website does not answer after Music has them: the next time, they are not added again.
            with mock.patch.object(self.website, "send", side_effect=settings.Problem("no_website")):
                with self.assertRaises(settings.Problem):
                    agent.synchronise(self.website, force=True)
            self.assertEqual({"A": 4, "S": 5}, there)
            self.library["songs"][0]["play_count"] = 4
            settings.save("last-sync", dict(settings.load("last-sync"), at=0))
            agent.synchronise(self.website)          # it is not their time yet
            self.assertEqual(4, there["A"])
            agent.synchronise(self.website, force=True)
        self.assertEqual(({"A": 4, "S": 5}, [4, 5], 0), (there, counts(), self.website.state()["plays"]))
        self.assertEqual({}, settings.load("web-plays"))
        self.assertEqual(now - 300, next(i["at"] for i in told[1] if i["pid"] == "A"))

        # Music refuses, or cannot be opened: they wait.
        self.library["stations"][0]["play_count"] = 5
        play("song", uid, now - 100)
        with mock.patch.object(web_plays, "log", lambda text: None):
            with mock.patch.object(music, "open_hidden", lambda: True), \
                    mock.patch.object(music, "plays", lambda items: [{"error": "no"} if "count" in i else {"count": 4, "at": 0} for i in items]):
                agent.synchronise(self.website, force=True)
            self.assertEqual({}, settings.load("web-plays"))
            with mock.patch.object(music, "open_hidden", side_effect=settings.Problem("no_music")):
                agent.synchronise(self.website, force=True)
        self.assertEqual((1, [5, 5]), (self.website.state()["plays"], counts()))

    def test_the_higher_number_of_plays(self):
        path = self.library["songs"][0]["path"]
        self.library["songs"][0]["play_count"] = 2
        self.library["songs"].append(self.song("A2", play_count=3, added_at=1800000000))
        self.library["songs"][-1]["path"] = path     # the same file twice: 5 plays on the website
        self.library["stations"] = [{"id": "S", "name": "Radio", "stream": "https://example.com/x", "genre": None, "play_count": 4}]
        agent.synchronise(self.website)
        uids = {entry["pid"]: uid for uid, entry in settings.load("ids").items()}
        database = sqlite3.connect(os.path.join(self.folder, "library.db"), timeout=30)
        self.addCleanup(database.close)

        def count(pid):
            return database.execute("SELECT plays, music_count FROM songs WHERE uid = ?", (uids[pid],)).fetchone()

        # Last.fm has 9 plays of a song and 2 of another one, which Music has heard more.
        self.library["songs"][1]["play_count"] = 7
        self.website.send({"plays": [
            {"at": 1700000000 + i * 1000, "artist": "The Lanterns", "title": title, "album": "", "source": "lastfm", "song": uids[pid]}
            for pid, title, n in (("A", "Paper Boats", 9), ("B", "Slow Tide", 2)) for i in range(n)]})
        self.assertEqual(((9, 5), 2), (count("A"), self.website.state()["behind"]))

        there, told = {"A": 2, "A2": 3, "S": 4}, []

        def in_music(items):
            told.extend(items)
            for item in items:
                there[item["pid"]] = max(there[item["pid"]], item["count"])
            return [{"count": there[i["pid"]], "at": i["at"]} for i in items]

        with mock.patch.object(music, "open_hidden", lambda: True), mock.patch.object(music, "plays", in_music), \
                mock.patch.object(web_plays, "MANY", 0), mock.patch.object(web_plays, "log"):
            settings.save("plays", {"song": {"pid": "A"}, "rows": []})
            agent.synchronise(self.website, force=True)
            self.assertEqual([], told)               # it plays now: Music counts it when it ends
            settings.save("plays", {"song": None, "rows": []})
            agent.synchronise(self.website, force=True)
            self.assertEqual(([("A", 6)], {"A": 6, "A2": 3, "S": 4}), ([(i["pid"], i["count"]) for i in told], there))
            self.assertEqual(((9, 9), (7, 7), 0), (count("A"), count("B"), self.website.state()["behind"]))
            self.library["songs"][0]["play_count"] = 6
            agent.synchronise(self.website, force=True)
            self.assertEqual(1, len(told))           # nothing is added again

            # Music loses its plays: the website keeps them, and Music gets them back.
            self.library["songs"][1]["play_count"] = self.library["stations"][0]["play_count"] = 0
            there.update(B=0, S=0)
            settings.save("last-sync", dict(settings.load("last-sync"), at=0))
            agent.synchronise(self.website, force=True)
            self.assertEqual(((7, 0), 2), (count("B"), self.website.state()["behind"]))
            agent.synchronise(self.website, force=True)
            self.assertEqual(((7, 7), 7, 4, 0), (count("B"), there["B"], there["S"], self.website.state()["behind"]))

        copies = sorted(os.listdir(settings.path("backups")))
        self.assertTrue(copies)
        given = []
        with mock.patch.object(music, "plays", lambda items: given.extend(items) or [{"count": i["count"], "at": 0} for i in items]), \
                mock.patch.object(web_plays, "log"):
            self.library["songs"][0]["play_count"] = 1
            file = settings.path("backups", "a copy.json")
            with open(file, "w", encoding="utf-8") as copy:
                json.dump([{"pid": "A", "kind": "fileTracks", "count": 2, "at": 0}, {"pid": "A2", "kind": "fileTracks", "count": 3, "at": 0}], copy)
            self.assertEqual(1, web_plays.restore(file))
        self.assertEqual([("A", 2, True)], [(i["pid"], i["count"], i["exact"]) for i in given])

    def test_new_station(self):
        values = {"name": "Radio Nova", "stream": "https://example.com/nova", "genre": "Jazz", "loved": True}
        order = {"id": 7, "kind": "station-new", "uid": "web-radio-nova", "values": values}
        with mock.patch.object(music, "make_station", side_effect=settings.Problem("playing")):
            self.assertEqual("playing", orders.other(order)["code"])
        changed = mock.Mock(return_value=({}, ""))
        with mock.patch.object(music, "make_station", return_value="C0") as make, \
                mock.patch.object(music, "has_station", return_value=True), mock.patch.object(music, "change_station", changed):
            self.assertEqual({"id": 7, "old": {"pid": "C0"}}, orders.other(order))
            orders.other(order)                      # the website did not get the answer
            make.assert_called_once_with("Radio Nova", "https://example.com/nova")
        changed.assert_called_with("C0", {"name": "Radio Nova", "genre": "Jazz", "loved": True})

    def test_id_of_the_file(self):
        uid = "a0000000-0000-4000-8000-000000000001"
        file = ID3(self.library["songs"][0]["path"])
        file.add(TXXX(encoding=0, desc="MUSIC_LIBRARY_ID", text=[uid]))
        file.save()
        agent.synchronise(self.website)
        self.assertEqual("A", self.manifest()["songs"][uid][1])

    def test_plays_and_wrong_token(self):
        for now in range(1000, 1300, 15):
            plays.note({"pid": "A", "title": "Paper Boats", "artist": "The Lanterns", "album": "", "length": 400}, now)
        agent.synchronise(self.website)
        self.assertEqual([], plays.waiting())
        self.website.now_playing({"pid": "A", "title": "Paper Boats", "artist": "The Lanterns", "album": "Harbour Lights"})
        self.assertRegex(self.page("nowplaying").text, "Paper Boats")
        self.website.session.headers["X-Agent-Token"] = "x"
        with self.assertRaises(settings.Problem) as caught:
            self.website.state()
        self.assertEqual("wrong_token", caught.exception.code)

    def test_lookups(self):
        agent.synchronise(self.website)
        answers = {
            "musicbrainz.org": {"artists": [{"id": "m1", "name": "The Lanterns", "score": 100, "country": "GB"}]},
            "itunes.apple.com": {"results": [{"trackViewUrl": "https://music.apple.com/x&uo=4", "trackName": "Paper Boats",
                                              "artistName": "The Lanterns", "trackTimeMillis": 500}]},
            "api.deezer.com": {"data": [{"id": 1, "name": "The Lanterns", "picture_xl": "https://img.example.com/x"}]},
        }

        def get(_, url, **query):
            host = url.split("/")[2]
            return mock.Mock(content=picture("blue"), json=lambda: answers.get(host, {}))
        with mock.patch.object(lookups.Internet, "get", get), mock.patch.object(music, "region", lambda: "PT"), \
                mock.patch.object(lookups.Songs, "youtube", side_effect=lookups.Busy("x")):
            self.assertEqual((1, 1), lookups.run(self.website, "countries"))
            self.assertEqual((1, 1), lookups.run(self.website, "photos"))
            with mock.patch.object(lookups.Songs, "youtube", lambda *_: []):
                self.assertEqual(3 + 2, lookups.run(self.website, "links")[0])
        self.assertEqual(200, self.page("country/united-kingdom/").status_code)
        self.assertTrue(os.path.exists(os.path.join(self.images, "artist/the-lanterns/photo-600.webp")))
        self.assertRegex(self.page("song/the-lanterns/paper-boats/").text, re.escape("https://music.apple.com/x"))
        for task in ("countries", "photos", "links", "album-links"):
            self.assertEqual([], self.website.work(task), task)


GUEST = """require '%s/src/autoload.php';
$db = new MusicLibrary\\Storage\\Db(getenv('MUSIC_STORAGE_DATABASE'));
$db->run("INSERT INTO settings (name, value) VALUES ('listen.on', 'true')");
$store = new MusicLibrary\\Storage\\ListenStore($db);
$store->add('Ada', time());
$ada = $store->listeners()[0];
echo MusicLibrary\\Render\\Listening::code($ada['id'], $ada['key'], getenv('MUSIC_SECURITY_SESSION_SECRET'));
""" % ROOT


class Listening(WithTheWebsite):
    def setUp(self):
        super().setUp()
        agent.synchronise(self.website, force=True)
        code = subprocess.run(["php", "-r", GUEST], env=self.environment, capture_output=True, text=True, check=True).stdout
        self.cookies = {"listener": code}
        self.song_id = next(iter(settings.load("ids")))
        self.file = settings.load("ids")[self.song_id]["path"]
        self.assertEqual(listen.IDLE, listen.attend(self.website))

    def get(self, uid=None, **headers):
        return requests.get(self.website.address + "audio/" + (uid or self.song_id), cookies=self.cookies, headers=headers, timeout=60)

    def ask(self, uid=None):
        """Asks for a song while the agent looks for what to send."""
        with futures.ThreadPoolExecutor() as pool:
            answer = pool.submit(self.get, uid)
            time.sleep(0.5)     # a process of PHP's own server can accept two requests at once, and the first would hold the second
            for _ in range(100):
                pause = listen.attend(self.website)
                if answer.done():
                    break
                time.sleep(0.1)
            return answer.result(), pause

    def test_song(self):
        with open(self.file, "ab") as fh:
            fh.write(os.urandom(listen.PART * 2 + 5))           # more than one part
        with open(self.file, "rb") as fh:
            sound = fh.read()
        answer, pause = self.ask()
        self.assertEqual((200, "audio/mpeg", listen.AWAKE), (answer.status_code, answer.headers["Content-Type"], pause))
        self.assertEqual(sound, answer.content)
        part = self.get(Range="bytes=100-199")
        self.assertEqual((206, sound[100:200]), (part.status_code, part.content))
        self.assertEqual([], self.website.call("listen")["songs"])
        self.assertEqual(403, requests.get(self.website.address + "audio/" + self.song_id, timeout=10).status_code)

    def test_songs_that_cannot_be_sent(self):
        os.remove(self.file)
        answer, _ = self.ask()
        self.assertEqual((404, {"error": "file"}), (answer.status_code, answer.json()))
        self.assertEqual(404, self.get("nothing").status_code)

    def test_conversion(self):
        def convert(_path, folder):
            copy = os.path.join(folder, "song.m4a")
            with open(copy, "wb") as fh:
                fh.write(b"converted")
            return copy
        with mock.patch.object(tags, "read", lambda path: {"codec": "ALAC"}), mock.patch.object(listen, "convert", convert):
            answer, _ = self.ask()
        self.assertEqual((b"converted", "audio/mp4"), (answer.content, answer.headers["Content-Type"]))

if __name__ == "__main__":
    unittest.main()
