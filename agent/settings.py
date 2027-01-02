"""Folder, settings and saved state of the agent.

Everything is in ~/Library/Application Support/Apple Music Library Panel/, except the login item.
config.json has the address of the website and the token, and only its owner can read it.
"""
import json
import os
import time
from urllib.parse import urlsplit

VERSION = "0.17.0"
FOLDER = os.environ.get("MUSIC_PANEL_AGENT_FOLDER") or os.path.expanduser(
    "~/Library/Application Support/Apple Music Library Panel")
LOG = "agent.log"
LARGEST_LOG = 2 * 1024 * 1024


class Problem(Exception):
    """Something that the panel explains. code is the name of its text, and values what the text needs."""

    def __init__(self, code, **values):
        super().__init__("%s %s" % (code, values or ""))
        self.code = code
        self.values = values


def path(*names):
    return os.path.join(FOLDER, *names)


def load(name, default=None):
    try:
        with open(path("state", name + ".json"), encoding="utf-8") as fh:
            return json.load(fh)
    except (OSError, ValueError):
        return default


def save(name, data):
    os.makedirs(path("state"), mode=0o700, exist_ok=True)
    file = path("state", name + ".json")
    with open(file + ".new", "w", encoding="utf-8") as fh:
        json.dump(data, fh, ensure_ascii=False, separators=(",", ":"))
    os.replace(file + ".new", file)


def config():
    """{"address": "https://example.com/music/", "token": "…"}"""
    try:
        with open(path("config.json"), encoding="utf-8") as fh:
            data = json.load(fh)
        address, token = str(data["address"]).rstrip("/") + "/", str(data["token"])
    except (OSError, ValueError, KeyError):
        raise Problem("no_config") from None
    parts = urlsplit(address)
    if parts.scheme != "https" and parts.hostname not in ("localhost", "127.0.0.1", "::1"):
        raise Problem("not_https")               # the token would travel without encryption
    return {"address": address, "token": token}


def log(text):
    line = "%s  %s" % (time.strftime("%Y-%m-%d %H:%M:%S"), text)
    print(line, flush=True)
    os.makedirs(FOLDER, mode=0o700, exist_ok=True)
    file = path(LOG)
    if os.path.exists(file) and os.path.getsize(file) > LARGEST_LOG:
        os.replace(file, file + ".old")
    with open(file, "a", encoding="utf-8") as fh:
        fh.write(line + "\n")
