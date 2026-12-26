"""Sends the songs that someone wants to listen to on the website (docs/listening.md).

The Mac accepts no connections: it asks the website, every few seconds while someone who can listen is there.
"""
import os
import subprocess
import tempfile
import threading
import time

import settings
import tags
from settings import Problem, log
from website import Website

PART = 1024 * 1024                               # as in src/Sync/AudioFiles.php
LONGEST = 300                                    # parts
IDLE, AWAKE, AFTER_FAILURE = 15, 2, 60           # seconds between two questions

# Kinds that every browser plays. The others are converted, only in the copy that is sent.
KINDS = {("MP3", ".mp3"): "mp3", ("AAC", ".m4a"): "m4a"}


def find(song):
    """The file of a song of the website, by its ID or by the one that Music gave to it."""
    ids = settings.load("ids", {})
    entry = ids.get(song["id"]) or next((e for e in ids.values() if e["pid"] == song["persistent_id"]), {})
    path = entry.get("path")
    return path if path and os.path.isfile(path) else None


def convert(path, folder):
    """A copy in AAC, made by macOS."""
    copy = os.path.join(folder, "song.m4a")
    subprocess.run(["/usr/bin/afconvert", "-f", "m4af", "-d", "aac", "-b", "256000", path, copy],
                   check=True, capture_output=True, timeout=120)
    return copy


def send(website, song):
    path = find(song)
    if path is None:
        website.call("audio", {"song": song["id"], "problem": "missing"}, body=b"")
        return
    kind = KINDS.get((tags.read(path).get("codec"), os.path.splitext(path)[1].lower()))
    with tempfile.TemporaryDirectory() as folder:
        try:
            file = path if kind else convert(path, folder)
            parts = -(-os.path.getsize(file) // PART)
        except (OSError, subprocess.SubprocessError) as error:
            log("Not sent to listen: %s: %s" % (os.path.basename(path), type(error).__name__))
            parts = 0
        if not 0 < parts <= LONGEST:
            website.call("audio", {"song": song["id"], "problem": "file"}, body=b"")
            return
        with open(file, "rb") as fh:
            for part in range(parts):
                website.call("audio", {"song": song["id"], "type": kind or "m4a", "part": part, "parts": parts},
                             body=fh.read(PART), seconds=120)


def attend(website):
    """Sends what is asked for now. Returns the seconds until the next time."""
    answer = website.call("listen", seconds=20)
    for song in answer["songs"]:
        send(website, song)
    return AWAKE if answer["awake"] else IDLE


class Listening(threading.Thread):
    """Apart from the rest, which can take minutes."""

    def __init__(self, is_on=False):
        super().__init__(daemon=True)
        self.is_on = is_on
        self.problem = None

    def run(self):
        website = Website(settings.config())
        while True:
            pause = IDLE
            if self.is_on:
                try:
                    pause = attend(website)
                    self.problem = None
                except Exception as error:  # noqa: BLE001  one failure does not end it
                    text = str(error) if isinstance(error, Problem) else "%s: %s" % (type(error).__name__, error)
                    if text != self.problem:
                        log("Listening: " + text)
                    self.problem, pause = text, AFTER_FAILURE
            time.sleep(pause)
