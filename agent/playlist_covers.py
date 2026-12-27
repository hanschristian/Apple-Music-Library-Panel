"""Images of the playlists and folders of Music.

Music has no command for them. They are in the cache of its helper, with a database that leads from the
persistent ID to the file. It is copied first, with the changes that are still in its journal.

macOS lets no program without a window read it. In Terminal, it asks the person: that is the option of the menu.
The login item goes on with what that option read the last time.
"""
import glob
import os
import shutil
import sqlite3
import tempfile

import settings
from settings import log

FOLDER = os.path.expanduser("~/Library/Containers/com.apple.AMPArtworkAgent/Data/Documents")
DATABASE = "artworkd.sqlite"

FIND = """
SELECT d.ZPERSISTENTID, i.ZHASHSTRING, MAX(c.ZWIDTH)
FROM ZDATABASEITEMINFO d JOIN ZSOURCEINFO s ON s.Z_PK = d.ZSOURCEINFO
JOIN ZIMAGEINFO i ON i.Z_PK = s.ZIMAGEINFO LEFT JOIN ZCACHEITEM c ON c.ZIMAGEINFO = i.Z_PK
WHERE i.ZHASHSTRING IS NOT NULL GROUP BY d.Z_PK ORDER BY d.Z_PK
"""


def hashes(pids):
    """Hash of the image by persistent ID. When they cannot be read, the ones of the last time."""
    known = settings.load("playlist-covers", {})
    try:
        with tempfile.TemporaryDirectory() as folder:
            for file in glob.glob(os.path.join(FOLDER, DATABASE + "*")) or [os.path.join(FOLDER, DATABASE)]:
                shutil.copy(file, folder)
            database = sqlite3.connect(os.path.join(folder, DATABASE))
            try:
                rows = database.execute(FIND).fetchall()
            finally:
                database.close()
    except (OSError, sqlite3.Error) as error:
        text = "%s: %s" % (type(error).__name__, error)
        if settings.load("playlist-covers-problem") != text:
            log("The images of the playlists cannot be read: %s" % text)
            settings.save("playlist-covers-problem", text)
        return known
    # The numbers of the database have a sign.
    found = {"%016X" % (number & 0xFFFFFFFFFFFFFFFF): name for number, name, _ in rows if number is not None}
    found = {pid: found[pid] for pid in pids if pid in found and _file(found[pid])}
    settings.save("playlist-covers", found)
    settings.save("playlist-covers-problem", None)
    return found


def can_be_read():
    try:
        with open(os.path.join(FOLDER, DATABASE), "rb") as fh:
            return bool(fh.read(1))
    except OSError:
        return False


def _file(name):
    """The largest file of an image."""
    files = glob.glob(os.path.join(FOLDER, "artwork", glob.escape(name) + "_*"))
    return max(files, key=os.path.getsize, default=None)


def read(name):
    """What the file of an image has, or None."""
    file = _file(name)
    if file is None:
        return None
    try:
        with open(file, "rb") as fh:
            return fh.read()
    except OSError:
        return None
