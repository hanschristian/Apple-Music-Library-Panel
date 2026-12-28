"""Tests of tools/song_languages.py, with invented lyrics and audio files made here.

    python3 -m unittest discover tests
"""
import csv
import io
import os
import shutil
import sys
import tempfile
import unittest
from contextlib import redirect_stdout
from unittest import mock

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path[:0] = [os.path.join(ROOT, "tools"), os.path.join(ROOT, "agent"), os.path.join(ROOT, "tests")]

import settings  # noqa: E402
import song_ids  # noqa: E402
import song_languages as tool  # noqa: E402
import tag_writer  # noqa: E402
import tags  # noqa: E402
from test_song_ids import make_mp3  # noqa: E402


def lyrics(word, lines=20):
    return "\n".join("%s %s %s" % (word, "abcdefghijklmnopqrstuvwxyz"[n], word) for n in range(lines))


def recognise(text):
    """As macOS does, for lyrics made of the codes of their language."""
    counts = {code: text.split().count(code) for code in ("en", "es", "sv", "tr")}
    total = sum(counts.values())
    return {code: n / total for code, n in counts.items() if n} if total else {}


class SongLanguages(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.folder)
        for target, name, value in (
            (settings, "FOLDER", self.folder), (tool, "FOLDER", self.folder),
            (tool, "LIST", os.path.join(self.folder, "languages.csv")),
        ):
            patch = mock.patch.object(target, name, value)
            patch.start()
            self.addCleanup(patch.stop)

    def judge(self, language=None, words=None, **song):
        return tool.judge(dict(song, language=language, lyrics=words), recognise)[:2]

    def test_codes(self):
        for text, codes in {
            "eng/English": ["eng"], "Español": ["spa"], "en": ["eng"], "spa/eng": ["spa", "eng"], "": [], None: [],
            "und/Undetermined": [], "zxx/No linguistic content; Not applicable": ["zxx"], "Klingon": None,
        }.items():
            self.assertEqual(codes, tool.current(text), text)

    def test_spelling(self):
        self.assertEqual(("right", "eng"), self.judge("eng", lyrics("en")))
        self.assertEqual(("spelling", "eng"), self.judge("eng/English", lyrics("en")))
        self.assertEqual(("spelling", "eng"), self.judge("English"))
        self.assertEqual(("spelling", "mul"), self.judge("spa/eng"))
        self.assertEqual(("doubtful", ""), self.judge("Klingon", lyrics("en")))

    def test_empty(self):
        self.assertEqual(("empty", "spa"), self.judge(None, lyrics("es")))
        self.assertEqual(("no lyrics", ""), self.judge())
        self.assertEqual("doubtful", self.judge(None, "en en en")[0])
        self.assertEqual("doubtful", self.judge(None, lyrics("es", 10) + "\n" + lyrics("en", 10))[0])
        self.assertEqual("doubtful", self.judge(None, lyrics("tr"))[0])

    def test_wrong(self):
        self.assertEqual(("wrong", "eng"), self.judge("Italian", lyrics("en")))
        self.assertEqual(("spelling", "ita"), self.judge("Italian", "en en en"))

    def test_instrumental(self):
        self.assertEqual(("instrumental", "zxx"), self.judge("English", "[Instrumental]"))
        self.assertEqual(("instrumental", "zxx"), self.judge(genre="Jazz/ Instrumental"))
        self.assertEqual(("instrumental", "zxx"), self.judge(title="Harbour (Instrumental Mix)"))
        self.assertEqual(("empty", "eng"), self.judge(None, lyrics("en"), genre="Instrumental"))
        self.assertEqual(("right", "zxx"), self.judge("zxx", "Instrumental"))

    def test_album(self):
        songs = [("/a/%d.mp3" % n, {"album": "A", "language": "Swedish", "lyrics": text})
                 for n, text in enumerate([lyrics("en"), None, "en"])] + [("/b/1.mp3", {"album": "B", "language": "Swedish"})]
        found = tool.doubt_albums(songs, [tool.judge(song, recognise) for _, song in songs])
        self.assertEqual([("wrong", "eng"), ("album", "none"), ("album", "none"), ("spelling", "swe")], [v[:2] for v in found])

    def test_write_and_undo(self):
        paths = [make_mp3(os.path.join(self.folder, "%d.mp3" % n)) for n in range(4)]
        for path, language in zip(paths, ["Italian", None, "Swedish", "English"]):
            if language:
                tag_writer.write(path, {"language": language})
        song = song_ids.audio_hash(paths[0])
        rows = [["", "Italian", "eng"], ["", "", "spa"], ["", "Swedish", "none"], ["", "French", "fra"]]
        with open(tool.LIST, "w", encoding="utf-8-sig", newline="") as fh:       # as Numbers can save it
            writer = csv.writer(fh, delimiter=";")
            writer.writerow(tool.COLUMNS)
            writer.writerows([*row, "", "", "", "", path] for row, path in zip(rows, paths))
        settings.save("ids", {str(n): {"path": path, "pid": "P%d" % n} for n, path in enumerate(paths)})
        languages = lambda: [tags.read(p).get("language") for p in paths]  # noqa: E731
        first = languages()
        out = io.StringIO()
        with redirect_stdout(out):
            with mock.patch("builtins.input", return_value=""):
                tool.write(tool.LIST)
            self.assertEqual(first, languages())
            with mock.patch("builtins.input", return_value="yes"):
                tool.write(tool.LIST)
                self.assertEqual(["eng", "spa", None, "English"], languages())       # the last one is not the one of the list
                self.assertEqual("夜の海", tags.read(paths[0])["title"])
                self.assertEqual(song, song_ids.audio_hash(paths[0]))
                self.assertEqual(1, len(os.listdir(os.path.join(self.folder, "backups"))))
                tool.undo()
        self.assertEqual(first, languages())
        self.assertIn("another language now", out.getvalue())

    def test_only_what_is_in_the_copy(self):
        path = make_mp3(os.path.join(self.folder, "a.mp3"))
        settings.save("ids", {})
        with open(tool.LIST, "w", encoding="utf-8", newline="") as fh:
            csv.writer(fh).writerows([tool.COLUMNS, ["", "", "eng", "", "", "", "", path]])
        with redirect_stdout(io.StringIO()), mock.patch("builtins.input", return_value="yes"):
            tool.write(tool.LIST)
        self.assertIsNone(tags.read(path).get("language"))

    def test_path_without_its_invisible_characters(self):
        paths = [os.path.join(self.folder, name) for name in ("A \u200e\u2013 b.mp3", "C\u200e.mp3", "C\u200f.mp3")]
        for path in paths:
            make_mp3(path)
        settings.save("tags", {path: {} for path in paths})
        lost = [path.replace("\u200e", "").replace("\u200f", "") for path in paths[:2]]
        with open(tool.LIST, "w", encoding="utf-8", newline="") as fh:
            csv.writer(fh).writerows([tool.COLUMNS, *(["", "", "srd", "", "", "", "", path] for path in lost)])
        # Two files would be the second one, so it is left as it is, and it does not exist.
        self.assertEqual([(paths[0], "", "srd"), (lost[1], "", "srd")], tool.read_list(tool.LIST))

    def test_unknown_code(self):
        with open(tool.LIST, "w", encoding="utf-8") as fh:
            fh.write(",".join(tool.COLUMNS) + "\n,English,xx,,,,,/a.mp3\n")
        with self.assertRaises(SystemExit):
            tool.read_list(tool.LIST)


if __name__ == "__main__":
    unittest.main()
