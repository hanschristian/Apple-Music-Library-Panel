"""Tests of agent/song_ids.py with audio files made here: silence, never a real song.

    python3 -m unittest discover tests
"""
import json
import os
import shutil
import struct
import sys
import tempfile
import unittest
from unittest import mock

sys.path.insert(0, os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "agent"))

import song_ids  # noqa: E402
from mutagen.id3 import APIC, ID3, TCON, TIT2, TPE1, USLT  # noqa: E402

UID = "a0000000-0000-4000-8000-000000000001"


def make_mp3(path, version=3, tags=True):
    with open(path, "wb") as fh:
        fh.write((b"\xff\xfb\x90\x00" + b"\0" * 413) * 20)       # 128 kbps, 44.1 kHz
    if tags:
        id3 = ID3()
        id3.add(TIT2(encoding=1, text=["夜の海"]))
        id3.add(TPE1(encoding=0, text=["The Lanterns"]))
        id3.add(TCON(encoding=0, text=["Dream Pop/ Electronic"]))
        id3.add(USLT(encoding=1, lang="XXX", desc="", text="Paper boats\non the water"))
        id3.add(APIC(encoding=0, mime="image/png", type=3, desc="", data=b"\x89PNG" + b"\1" * 3000))
        id3.save(path, v2_version=version, v1=2)
    return path


def make_aiff(path):
    comm = struct.pack(">hLh", 1, 100, 16) + b"\x40\x0e\xac\x44" + b"\0" * 6
    ssnd = b"\0" * 8 + b"\1\2" * 100
    body = b"AIFF" + b"COMM" + struct.pack(">L", len(comm)) + comm + b"SSND" + struct.pack(">L", len(ssnd)) + ssnd
    with open(path, "wb") as fh:
        fh.write(b"FORM" + struct.pack(">L", len(body)) + body)
    return path


class SongIds(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.folder)

    def path(self, name):
        return os.path.join(self.folder, name)

    def run_quietly(self, action, ids=None):
        self.lines = []
        return song_ids.run(action, [self.folder], ids, self.lines.append)

    def id_of(self, path):
        return song_ids.get_id(song_ids.open_audio(path))

    def test_write_keeps_everything_else(self):
        for version in (3, 4):
            path = make_mp3(self.path("v2%d.mp3" % version), version)
            tags, sound = song_ids.other_tags(song_ids.open_audio(path)), song_ids.audio_hash(path)
            song_ids.change(path, UID)
            after = song_ids.open_audio(path)
            self.assertEqual(self.id_of(path), UID)
            self.assertEqual(song_ids.other_tags(after), tags)
            self.assertEqual(song_ids.audio_hash(path), sound)
            self.assertEqual(after.tags.version[1], version)
            song_ids.change(path, None)
            self.assertIsNone(self.id_of(path))
            self.assertEqual(song_ids.other_tags(song_ids.open_audio(path)), tags)

    def test_files_without_tags(self):
        for path in (make_mp3(self.path("bare.mp3"), tags=False), make_aiff(self.path("bare.aiff"))):
            sound = song_ids.audio_hash(path)
            song_ids.change(path, UID)
            self.assertEqual(self.id_of(path), UID)
            self.assertEqual(song_ids.audio_hash(path), sound)

    def test_check_changes_nothing(self):
        path = make_mp3(self.path("a.mp3"))
        with open(path, "rb") as fh:
            before = fh.read()
        self.assertEqual(self.run_quietly("check")["without_id"], 1)
        with open(path, "rb") as fh:
            self.assertEqual(fh.read(), before)

    def test_second_write_keeps_the_ids(self):
        paths = [make_mp3(self.path(n)) for n in ("a.mp3", "b.mp3")]
        self.assertEqual(self.run_quietly("write")["written"], 2)
        ids = [self.id_of(p) for p in paths]
        self.assertEqual(len(set(ids)), 2)
        self.assertEqual(self.run_quietly("write")["written"], 0)
        self.assertEqual([self.id_of(p) for p in paths], ids)

    def test_ids_already_in_use(self):
        path = make_mp3(self.path("é.mp3"))
        ids = self.path("ids.json")
        with open(ids, "w", encoding="utf-8") as fh:
            json.dump({UID: {"path": path}}, fh)
        self.run_quietly("write", ids)
        self.assertEqual(self.id_of(path), UID)

    def test_copy_gets_its_own_id(self):
        path = make_mp3(self.path("Song.mp3"))
        song_ids.change(path, UID)
        copy = shutil.copy(path, self.path("Song copy.mp3"))
        self.assertEqual(self.run_quietly("write")["repeated"], 1)
        self.assertEqual(self.id_of(path), UID)
        self.assertNotIn(self.id_of(copy), (UID, None))

    def test_original_comes_back(self):
        path = make_mp3(self.path("a.mp3"))
        with open(path, "rb") as fh:
            before = fh.read()
        real = song_ids.audio_hash
        hashes = iter(["one", "another"])
        with mock.patch.object(song_ids, "audio_hash", lambda _p: next(hashes)):
            self.assertEqual(self.run_quietly("write")["errors"], 1)
        self.assertEqual(song_ids.audio_hash, real)
        with open(path, "rb") as fh:
            self.assertEqual(fh.read(), before)


if __name__ == "__main__":
    unittest.main()
