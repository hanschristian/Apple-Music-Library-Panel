"""Tests of what the agent changes: tags of files made here and an invented Music, never real ones.

    python3 -m unittest discover tests
"""
import json
import os
import shutil
import sqlite3
import subprocess
import unittest
from unittest import mock

import agent
import lists
import music
import orders
import playlist_covers
import settings
import song_ids
import tag_writer
import tags
from mutagen.id3 import COMM, ID3, TPOS, TRCK, TXXX, TYER
from mutagen.mp4 import MP4
from test_agent import ROOT, Case, WithTheWebsite, picture
from test_song_ids import UID, make_aiff, make_mp3

VALUES = {
    "title": "夜 & día", "artist": "Los Faroles", "album_artist": "Various", "album": "Luces", "genre": "Jazz/ Pop",
    "grouping": "One", "language": "es", "year": 1999, "original_year": 1997, "track": 3, "track_total": 12, "disc": 1,
    "disc_total": 2, "composer": "Ann", "lyricist": "Ben", "conductor": "Cid", "remixer": "Dan", "work": "Suite",
    "label": "Pier", "catalog_number": "P-1", "release_country": "GB", "copyright": "1999 Pier", "isrc": "GBAAA9900001",
    "bpm": 120, "musical_key": "Am", "comments": "Ñandú", "lyrics": "uno\ndos",
}


class Writing(Case):
    def files(self):
        yield make_mp3(os.path.join(self.folder, "3.mp3"), 3)
        yield make_mp3(os.path.join(self.folder, "4.mp3"), 4)
        yield make_mp3(os.path.join(self.folder, "bare.mp3"), tags=False)
        yield make_aiff(os.path.join(self.folder, "a.aiff"))
        if shutil.which("ffmpeg"):
            path = os.path.join(self.folder, "a.m4a")
            subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "anullsrc", "-t", "1", "-metadata", "title=Old",
                            path], check=True)
            yield path

    def test_every_field_and_back(self):
        for path in self.files():
            with self.subTest(os.path.basename(path)):
                before, sound = tags.read(path), song_ids.audio_hash(path)
                others = song_ids.other_tags(song_ids.open_audio(path))
                kind, copy = tag_writer.copy(path)
                tag_writer.write(path, VALUES)
                after = tags.read(path)
                self.assertEqual(VALUES, {k: after[k] for k in VALUES})
                self.assertEqual(before.get("cover_hash"), after.get("cover_hash"))
                song_ids.change(path, UID)
                tag_writer.restore(path, kind, copy)
                self.assertEqual(others, song_ids.other_tags(song_ids.open_audio(path)))
                self.assertEqual(UID, song_ids.get_id(song_ids.open_audio(path)))
                # Field by field, with what there was.
                tag_writer.write(path, VALUES)
                tag_writer.write(path, {k: before.get(k) for k in VALUES})
                self.assertEqual({k: before.get(k) for k in VALUES}, {k: tags.read(path).get(k) for k in VALUES})
                self.assertEqual(sound, song_ids.audio_hash(path))

    def test_one_field_keeps_the_rest(self):
        path = make_mp3(os.path.join(self.folder, "a.mp3"))
        file = ID3(path)
        for frame in (TRCK(encoding=0, text=["3/12"]), TPOS(encoding=0, text=["1"]), TYER(encoding=0, text=["1998"]),
                      COMM(encoding=0, lang="eng", desc="iTunNORM", text=["000"]), TXXX(encoding=0, desc="Mood", text=["x"])):
            file.add(frame)
        file.save(path, v2_version=3)
        tag_writer.write(path, {"track": 4, "year": 2001, "comments": "Mine"})
        file = ID3(path, translate=False)
        self.assertEqual(("4/12", "2001", ["000"], ["x"]),
                         (str(file["TRCK"]), str(file["TYER"]), file["COMM:iTunNORM:eng"].text, file["TXXX:Mood"].text))
        self.assertEqual((2, 3), file.version[:2])
        self.assertEqual("Mine", tags.read(path)["comments"])

    def test_several_comments_and_lyrics(self):
        path = make_mp3(os.path.join(self.folder, "a.mp3"))
        file = ID3(path)
        for frame in (COMM(encoding=0, lang="XXX", desc="", text=["www.example.com"]),
                      COMM(encoding=0, lang="eng", desc="", text=["7A"]), COMM(encoding=0, lang="deu", desc="", text=[" "])):
            file.add(frame)
        file.save(path, v2_version=3)
        self.assertEqual("7A", tags.read(path)["comments"])
        tag_writer.write(path, {"comments": "Mine", "lyrics": "one"})
        self.assertEqual(("Mine", "one"), tuple(tags.read(path)[k] for k in ("comments", "lyrics")))
        # In whatever order another program leaves them.
        for reverse in (False, True):
            frames = sorted(ID3(path).values(), key=lambda f: f.HashKey, reverse=reverse)
            file = ID3()
            for frame in frames:
                file.add(frame)
            self.assertEqual("Mine", tags._frames(file)["comments"])

    def test_the_original_comes_back(self):
        path = make_mp3(os.path.join(self.folder, "a.mp3"))
        with open(path, "rb") as fh:
            before = fh.read()
        with mock.patch.object(tag_writer, "_comparable", side_effect=lambda fields: object()):
            with self.assertRaises(settings.Problem) as caught:
                tag_writer.write(path, {"title": "Other"})
        self.assertEqual("not_the_same", caught.exception.code)
        with open(path, "rb") as fh:
            self.assertEqual(before, fh.read())


class InventedMusic:
    """Keeps what only Music has, and the playlists."""

    def __init__(self):
        self.own, self.lists, self.refreshed = {}, {}, []
        self.values = {}                         # of playlists, folders and stations

    def patch(self, case):
        for name in ("change", "make_playlist", "has_playlist", "delete_playlist", "make_folder", "is_empty",
                     "change_list", "change_station", "set_songs", "fill_playlist"):
            patch = mock.patch.object(music, name, getattr(self, name))
            patch.start()
            case.addCleanup(patch.stop)
        for name, answer in (("open_hidden", True), ("close_hidden", None), ("is_open", True)):
            patch = mock.patch.object(music, name, return_value=answer)
            patch.start()
            case.addCleanup(patch.stop)

    def change(self, items):
        answers = []
        for item in items:
            own = self.own.setdefault(item["pid"], {"loved": False, "album_loved": False, "rating": None})
            answers.append({"old": {k: own[k] for k in item["values"] if k in own}})
            own.update({k: v for k, v in item["values"].items() if k in own})
            self.refreshed.append(item["pid"])
        return answers

    def make_playlist(self, name):
        self.lists["L%d" % len(self.lists)] = []
        return "L%d" % (len(self.lists) - 1)

    def has_playlist(self, pid):
        return pid in self.lists

    def fill_playlist(self, pid, songs):
        self.lists[pid] += songs[len(self.lists[pid]):]

    def delete_playlist(self, pid):
        del self.lists[pid]

    def set_songs(self, pid, songs):
        old, self.lists[pid] = self.lists[pid], songs
        return old != songs

    def make_folder(self, name):
        return self.make_playlist(name)

    def is_empty(self, pid):
        return all(v.get("folder") != pid for v in self.values.values())

    def change_list(self, pid, values):
        own = self.values.setdefault(pid, {"name": "Old", "description": None, "folder": None})
        if own["folder"] and "folder" in values and not values["folder"]:
            return {}, "top_level"
        old = {k: own.get(k) for k in values}
        own.update(values)
        return old, ""

    change_station = change_list


CORRECT = """require '%s/src/autoload.php';
$orders = new MusicLibrary\\Storage\\OrderStore(new MusicLibrary\\Storage\\Db(getenv('MUSIC_STORAGE_DATABASE')));
$data = json_decode(stream_get_contents(STDIN), true);
echo json_encode($orders->{$data[0]}(...$data[1]));
""" % ROOT


class OrdersOfTheWebsite(WithTheWebsite):
    def setUp(self):
        super().setUp()
        patch = mock.patch.object(orders, "log", lambda text: None)
        patch.start()
        self.addCleanup(patch.stop)
        self.music = InventedMusic()
        self.music.patch(self)
        agent.synchronise(self.website)
        self.uids = {pid: uid for uid, (_, pid) in self.website.call("manifest")["songs"].items()}

    def panel(self, method, *values):
        done = subprocess.run(["php", "-r", CORRECT], input=json.dumps([method, values]), text=True, capture_output=True,
                              env=dict(os.environ, MUSIC_STORAGE_DATABASE=os.path.join(self.folder, "library.db")))
        self.assertEqual(("", 0), (done.stderr, done.returncode))
        return json.loads(done.stdout or "null")

    def path(self, pid):
        return next(s["path"] for s in self.library["songs"] if s["pid"] == pid)

    def test_correct_and_undo(self):
        self.assertEqual(0, self.website.state()["orders"])
        new = {"title": "Paper Ships", "genre": "Jazz", "album_artist": "Lanterns", "loved": True}
        self.assertEqual(1, self.panel("correct", {self.uids["A"]: new}, 5))
        self.assertEqual(200, self.page("song/the-lanterns/paper-boats/").status_code)      # not rebuilt by this test
        self.assertEqual(1, self.website.state()["orders"])
        self.assertEqual(1, orders.run(self.website))
        self.assertEqual(0, self.website.state()["orders"])
        read = tags.read(self.path("A"))
        self.assertEqual(("Paper Ships", "Jazz", "Lanterns"), tuple(read[k] for k in ("title", "genre", "album_artist")))
        self.assertTrue(self.music.own["A"]["loved"])
        self.assertEqual({}, settings.load("orders", {}))
        self.library["songs"][0]["loved"] = True
        agent.synchronise(self.website, force=True)
        self.assertEqual(200, self.page("song/lanterns/paper-ships/").status_code)

        batch = self.panel("batches", 1, 0, 10)[0]
        self.assertEqual((1, 1), (batch["done"], batch["canUndo"]))
        self.assertIsNone(batch["orders"][0]["old"]["album_artist"])       # the file had none
        self.assertEqual(1, self.panel("undo", batch["id"], 6))
        self.assertEqual(1, orders.run(self.website))
        read = tags.read(self.path("A"))
        self.assertEqual(("Paper Boats", "Dream Pop/ Electronic", None),
                         tuple(read.get(k) for k in ("title", "genre", "album_artist")))
        self.assertFalse(self.music.own["A"]["loved"])

    def test_stop_in_the_middle(self):
        self.panel("correct", {self.uids["A"]: {"title": "Paper Ships"}}, 5)
        call = self.website.call
        with mock.patch.object(self.website, "call", side_effect=lambda name, *a, **k: (
                call(name) if not k else (_ for _ in ()).throw(settings.Problem("no_website")))):
            with self.assertRaises(settings.Problem):
                orders.run(self.website)
        self.assertEqual("Paper Ships", tags.read(self.path("A"))["title"])
        # A synchronisation in between does not lose the correction nor the old value.
        agent.synchronise(self.website, force=True)
        orders.run(self.website)
        self.assertEqual({"title": "Paper Boats"}, self.panel("batches", 1, 0, 10)[0]["orders"][0]["old"])

    def test_problems(self):
        os.remove(self.path("B"))
        self.panel("correct", {self.uids["A"]: {"title": "One"}, self.uids["B"]: {"title": "Two"}}, 5)
        self.assertEqual(1, orders.run(self.website))
        batch = self.panel("batches", 1, 0, 10)[0]
        self.assertEqual((1, 1, "no_file"), (batch["done"], batch["failed"], batch["orders"][0]["problem"]["code"]))
        self.assertEqual(1, self.panel("retry", batch["id"], 6))

    def test_undo_what_failed_after_writing(self):
        self.panel("correct", {self.uids["A"]: {"title": "Paper Ships", "rating": 80}}, 5)
        with mock.patch.object(orders, "_check", side_effect=settings.Problem("music", message="title")):
            self.assertEqual(0, orders.run(self.website))
        batch = self.panel("batches", 1, 0, 10)[0]
        self.assertEqual((1, "music"), (batch["failed"], batch["orders"][0]["problem"]["code"]))
        self.panel("retry", batch["id"], 6)
        with mock.patch.object(orders, "_check", side_effect=settings.Problem("music", message="title")):
            orders.run(self.website)
        self.assertEqual({"title": "Paper Boats", "rating": None}, self.panel("batches", 1, 0, 10)[0]["orders"][0]["old"])
        self.panel("undo", batch["id"], 7)
        self.assertEqual(1, orders.run(self.website))
        self.assertEqual("Paper Boats", tags.read(self.path("A"))["title"])
        self.assertIsNone(self.music.own["A"]["rating"])
        self.assertEqual(0, self.website.state()["orders"])

    def test_error_of_music_after_writing(self):
        self.panel("correct", {self.uids["A"]: {"title": "Paper Ships"}}, 5)
        with mock.patch.object(music, "change", lambda items: [{"error": "x"} for _ in items]):
            orders.run(self.website)
        self.assertEqual("Paper Ships", tags.read(self.path("A"))["title"])
        self.panel("undo", self.panel("batches", 1, 0, 10)[0]["id"], 6)
        orders.run(self.website)
        self.assertEqual("Paper Boats", tags.read(self.path("A"))["title"])

    def test_playlist(self):
        self.panel("makePlaylist", "Mine", [self.uids["C"], self.uids["A"]], 5)
        self.assertEqual(1, orders.run(self.website))
        self.assertEqual({"L0": ["C", "A"]}, self.music.lists)
        self.panel("undo", self.panel("batches", 1, 0, 10)[0]["id"], 6)
        orders.run(self.website)
        self.assertEqual({}, self.music.lists)

    def test_playlists_folders_and_stations(self):
        self.library["playlists"] = [{"id": "00000000000000AA", "parent": None, "kind": "smart", "name": "Old",
                                      "description": None, "items": ["A"]}]
        agent.synchronise(self.website, force=True)
        self.panel("changeList", "00000000000000AA", {"name": "New", "description": "Text"}, 5)
        self.panel("makeFolder", "Folder", None, 5)
        self.panel("changeStation", "S", {"genre": "Jazz"}, {"genre": "Pop"}, 5)
        self.assertEqual(3, orders.run(self.website))
        self.assertEqual("New", self.music.values["00000000000000AA"]["name"])
        self.assertEqual("Pop", self.music.values["S"]["genre"])
        folder = next(iter(self.music.lists))
        self.music.values["inside"] = {"folder": folder}
        batches = self.panel("batches", 3, 0, 10)
        for batch in batches:
            self.panel("undo", batch["id"], 6)
        self.assertEqual(1, orders.run(self.website))
        self.assertEqual("Old", self.music.values["00000000000000AA"]["name"])
        self.assertEqual("not_empty", next(o["problem"]["code"] for b in self.panel("batches", 9, 0, 1)
                                           for o in b["orders"] if o["problem"]))
        self.assertIn(folder, self.music.lists)

    def test_playlist_out_of_its_folder(self):
        self.library["playlists"] = [{"id": "00000000000000AB", "parent": None, "kind": "folder", "name": "In",
                                      "description": None, "items": []},
                                     {"id": "00000000000000AA", "parent": "00000000000000AB", "kind": "smart",
                                      "name": "Old", "description": None, "items": ["A"]}]
        agent.synchronise(self.website, force=True)
        self.music.values["00000000000000AA"] = {"name": "Old", "description": None, "folder": "00000000000000AB"}
        self.panel("changeList", "00000000000000AA", {"folder": None}, 5)
        self.assertEqual(0, orders.run(self.website))
        batch = self.panel("batches", 1, 0, 1)[0]
        self.assertEqual("top_level", batch["orders"][0]["problem"]["code"])
        self.music.values["00000000000000AA"]["folder"] = None          # by hand, in Music
        self.panel("retry", batch["id"], 6)
        self.assertEqual(1, orders.run(self.website))

    def test_playlist_of_the_votes(self):
        sql = """$db = new PDO('sqlite:' . getenv('MUSIC_STORAGE_DATABASE')); $db->exec(getenv('SQL'));"""

        def on_the_website(text):
            subprocess.run(["php", "-r", sql], check=True, env=dict(
                os.environ, MUSIC_STORAGE_DATABASE=os.path.join(self.folder, "library.db"), SQL=text))
        self.assertEqual(0, lists.run(self.website))
        on_the_website("""INSERT INTO playlists (uid, kind, name, sort, rules, edited)
                          VALUES ('web:most-voted', 'web', 'Mine', 'mine', '{"sort": "title"}', 1)""")
        agent.synchronise(self.website, force=True)
        self.library["songs"][0]["play_count"] = 7
        agent.synchronise(self.website, force=True)
        self.assertNotEqual(lists.saved()["mark"], self.website.state()["lists"])
        with mock.patch.object(music, "is_open", lambda: False):
            self.assertIsNone(lists.run(self.website))
        self.assertEqual(1, lists.run(self.website))
        self.assertEqual({"L0": ["C", "A", "B"]}, self.music.lists)
        self.assertEqual(lists.saved()["mark"], self.website.state()["lists"])
        self.assertEqual(0, lists.run(self.website))
        # Music has it now, and the website does not get it back.
        self.library["playlists"] = [{"id": "L0", "parent": None, "kind": "manual", "name": "Mine", "description": None,
                                      "items": ["C", "A", "B"]}]
        agent.synchronise(self.website, force=True)
        self.assertEqual({}, self.manifest()["playlists"])
        # Out of its folder, where Music does not let it go: there is another one.
        self.music.values["L0"]["folder"] = "F"
        self.music.lists["other"] = []
        on_the_website("UPDATE playlists SET name = 'Other'")
        lists.run(self.website)
        self.assertEqual({"other": [], "L1": ["C", "A", "B"]}, self.music.lists)
        self.assertEqual({"web:most-voted": "L1"}, lists.saved()["made"])
        del self.music.lists["other"]
        on_the_website("DELETE FROM playlists WHERE uid = 'web:most-voted'")
        self.assertEqual(1, lists.run(self.website))
        self.assertEqual({}, self.music.lists)

    def test_covers_of_playlists(self):
        folder = os.path.join(self.folder, "agent")
        os.makedirs(os.path.join(folder, "artwork"))
        with open(os.path.join(folder, "artwork", "ABC_sk_60_cid_1.png"), "wb") as fh:
            fh.write(picture("red"))
        database = sqlite3.connect(os.path.join(folder, playlist_covers.DATABASE))
        database.executescript("""
            CREATE TABLE ZDATABASEITEMINFO (Z_PK, ZPERSISTENTID, ZSOURCEINFO); CREATE TABLE ZSOURCEINFO (Z_PK, ZIMAGEINFO);
            CREATE TABLE ZIMAGEINFO (Z_PK, ZHASHSTRING); CREATE TABLE ZCACHEITEM (Z_PK, ZIMAGEINFO, ZWIDTH);
            INSERT INTO ZDATABASEITEMINFO VALUES (1, -2, 5); INSERT INTO ZSOURCEINFO VALUES (5, 6);
            INSERT INTO ZIMAGEINFO VALUES (6, 'ABC'); INSERT INTO ZCACHEITEM VALUES (1, 6, 600);""")
        database.close()
        pid = "FFFFFFFFFFFFFFFE"
        with mock.patch.object(playlist_covers, "FOLDER", folder):
            self.assertEqual({pid: "ABC"}, playlist_covers.hashes([pid, "00000000000000AA"]))
            self.library["playlists"] = [{"id": pid, "parent": None, "kind": "folder", "name": "Mine", "cover": "ABC",
                                          "description": None, "items": []}]
            agent.synchronise(self.website, force=True)
        file = os.path.join(self.images, "playlist/mine/cover.jpg")
        self.assertTrue(os.path.exists(file))
        self.assertEqual([], self.website.work("playlist-covers"))
        with mock.patch.object(playlist_covers, "FOLDER", os.path.join(folder, "none")), \
                mock.patch.object(playlist_covers, "log", lambda text: None):
            self.assertEqual({pid: "ABC"}, playlist_covers.hashes([pid]))
        del self.library["playlists"][0]["cover"]
        agent.synchronise(self.website, force=True)
        self.assertFalse(os.path.exists(file))

    def test_copy_before_the_first_change(self):
        kinds = {p: tag_writer.copy(self.path(p)) for p in "ABC"}
        self.panel("correct", {u: {"genre": "Jazz"} for u in self.uids.values()}, 5)
        self.assertEqual(3, orders.run(self.website))
        copies = [n for n in os.listdir(settings.path("backups")) if n.endswith(".zip")]
        self.assertEqual(1, len(copies))
        self.assertEqual(3, orders.restore(os.path.join(settings.path("backups"), copies[0])))
        self.assertEqual(kinds, {p: tag_writer.copy(self.path(p)) for p in "ABC"})
        self.assertEqual(0, orders.restore(os.path.join(settings.path("backups"), copies[0])))

if __name__ == "__main__":
    unittest.main()
