"""Agent of Apple Music Library Panel: keeps the website up to date with Music. How it works: docs/agent.md.

    agent.py run                    until it is stopped: what the login item and "Start Agent" do
    agent.py sync                   one synchronisation now
    agent.py job KIND               countries, photos, links, discogs or discogs-full
    agent.py orders                 what the panel asks to change in Music
    agent.py covers                 the images of the playlists of Music, which only Terminal can read
    agent.py listen                 only sends the songs that someone listens to, for development
    agent.py tags copy              a copy of the tags of every song, without pictures
    agent.py tags restore FILE      puts back the tags of a copy
    agent.py plays restore FILE     puts back the plays of a copy in Music, with the agent paused in the panel
    agent.py ids check|write|remove own IDs in the tags of every song of Music
    agent.py lastfm FILE            sends an export of Last.fm
"""
import argparse
import fcntl
import os
import signal
import subprocess
import sys
import time

import listen
import music
import settings
from settings import Problem, log
from website import Website

TICK = 15                                        # seconds between two looks at what plays
ASK = 60                                         # between two questions to the website
LOOK = 300                                       # between two looks at the dates of the files
QUIET = 60                                       # without changes, before a synchronisation
LONGEST_WAIT = 300                               # even if there are changes all the time
USAGE_EVERY = 3600                               # when songs were only listened to
LISTED = 50                                      # songs left out that the log names, when they change
RETRY = (300, 900, 3600)                         # after a failure
DAY = 86400

LOOKUPS = ("countries", "photos", "links")
POSTPONED = 3                                    # exit code of a synchronisation that can wait


# One synchronisation

def manifest(website, revision):
    """What the website has. It is asked only when it is not what this agent left there."""
    saved = settings.load("manifest", {})
    if saved.get("address") == website.address and saved.get("revision") == revision:
        return saved
    return dict(website.call("manifest", seconds=120), address=website.address)


def synchronise(website, force=False):
    """Sends the differences. Returns False when they can wait."""
    import library
    import plays
    import station_time
    import web_plays
    state = website.state()
    if state["paused"]:
        return True
    started = time.time()
    server = manifest(website, state["revision"])
    # Music gets the plays of the website first, and then it is read with them.
    is_time = (state.get("plays") or state.get("behind")) and (force or started >= web_plays.next_time())
    played, counts = web_plays.bring(website) if is_time else ([], {})
    there = music.load()
    if is_time and state.get("behind"):
        counts.update(web_plays.level(website, there))
    web_plays.complete(there, counts)
    records, left_out = library.read(there, server)
    web_plays.send_again(records, server, counts)
    changed, removed = library.differences(records, server, state["accept_removals"])
    rows, times, last = plays.waiting(), station_time.waiting(), settings.load("last-sync", {"at": 0, "cores": {}})
    is_usage = library.is_only_usage(changed, removed, last["cores"])
    if not force and not played and not counts and (changed or rows or times) and is_usage and time.time() - last["at"] < USAGE_EVERY:
        return False
    counts = {"songs": len(records["songs"]), "changed": len(changed.get("songs", [])),
              "removed": len(removed.get("songs", [])), "left_out": len(left_out)}
    if changed or removed or rows or times or played:
        website.report("sync", "running", **counts)
        order = {kind: changed[kind] for kind in ("stations", "songs", "playlists") if kind in changed}
        if rows:
            order["plays"] = list(plays.records(rows))
        if times:
            order["station-time"] = times
        server["revision"] = website.send(order, removed, played)
        web_plays.mark_sent(played)
        plays.mark_sent(rows)
        station_time.mark_sent(times)
        for kind, items in records.items():
            server[kind] = {r["id"]: [r["sent"], r["persistent_id"]] if kind == "songs" else r["sent"] for r in items}
    settings.save("manifest", {k: server[k] for k in ("address", "revision", "songs", "playlists", "stations")})
    names = sorted("%s: %s" % (s["music"].get("title") or "?", s["path"] or "no file") for s in left_out)
    cores = {r["id"]: library.core(r) for kind in ("songs", "stations") for r in records[kind]}
    settings.save("last-sync", {"at": time.time(), "cores": cores, "left_out": names})
    settings.save("revision", server["revision"])
    covers = send_covers(website)
    send_playlist_covers(website)
    website.report("sync", "done", covers=covers, seconds=int(time.time() - started), **counts)
    log("Synchronised: %(songs)d songs, %(changed)d changed, %(removed)d removed" % counts)
    if names != last.get("left_out", []):
        for name in names[:LISTED]:
            log("Left out: " + name)
    return True


def send_playlist_covers(website):
    import pictures
    import playlist_covers
    tried = set()
    while True:
        items = [i for i in website.work("playlist-covers", 200) if (i["playlist"], i["hash"]) not in tried]
        if not items:
            return
        for item in items:
            tried.add((item["playlist"], item["hash"]))
            data = playlist_covers.read(item["hash"])
            try:
                images = pictures.cover(data) if data else {}
            except Exception as error:  # noqa: BLE001  not an image, or a damaged one
                log("Image of the playlist %s: %s" % (item["playlist"], error))
                images = {}
            for size, image in images.items():
                website.image(image, playlist=item["playlist"], hash=item["hash"], size=size)


def send_covers(website):
    import pictures
    import tags
    files = settings.load("ids", {})
    sent, tried = 0, set()
    while True:
        items = [i for i in website.work("covers", 200) if (i["album"], i["hash"]) not in tried]
        if not items:
            return sent
        for item in items:
            tried.add((item["album"], item["hash"]))
            data = tags.picture(files.get(item["song"], {}).get("path"))
            try:
                images = pictures.cover(data) if data else None
            except Exception as error:  # noqa: BLE001  not an image, or a damaged one
                log("Cover of %s: %s" % (item["song"], error))
                images = None
            for size, image in (images or {}).items():
                website.image(image, album=item["album"], hash=item["hash"], size=size)
            sent += bool(images)


# The other commands

def song_ids(action):
    """The bulk tool of song_ids.py, with the files that Music has and the IDs that are already in use."""
    import library
    import song_ids as tool
    songs = music.load()["songs"]
    files = library.read_files(songs)
    songs = [s for s in songs if s["path"] in files and "error" not in files[s["path"]]]
    songs, _ = library.merge(songs)
    if action != "remove":
        try:
            website = Website(settings.config())
            server = manifest(website, website.state()["revision"])["songs"]
        except Problem as problem:
            if action == "write":
                raise                            # other IDs would make every song a new one
            log("The website did not answer: %s" % problem)
            server = {}
        library.assign_ids(songs, files, server)
    paths = [s["path"] for s in songs]
    counts = tool.run(action, paths, settings.path("state", "ids.json") if action != "remove" else None, log,
                      progress=lambda n: print("%d of %d" % (n, len(paths)), end="\r", flush=True))
    for name, count in counts.items():
        print("%-12s %d" % (name, count))
    return 1 if counts["errors"] else 0


def orders(website):
    import orders as tool
    count = tool.run(website)
    website.report("orders", "done", changed=count)
    log("Changed in Music: %d" % count)


def tag_copies(action, file):
    import orders as tool
    if action == "copy":
        print(tool.back_up(force=True))
    else:
        tool.back_up(force=True)
        print("%d" % tool.restore(file))


def job(website, kind):
    if kind in LOOKUPS:
        import lookups
        lookups.run(website, kind, website.state().get("fanart_key"))
    else:
        import discogs
        discogs.run(website, full=kind == "discogs-full")
    log("Done: %s" % kind)


# The main process

class Agent:
    def __init__(self):
        self.website = Website(settings.config())
        self.children = {}                       # by place: sync or job. Each one can have one
        self.waiting = []                        # jobs to do
        self.is_paused = settings.load("paused", False)
        self.asked = self.looked = 0
        self.playing = None
        self.library = self.files = None
        self.first_change = self.last_change = time.time() - QUIET       # one when it starts
        self.failures, self.not_before = 0, 0
        self.usage_at = None                     # when what was only listened to is sent
        self.looked_up = settings.load("looked-up", 0)
        self.problems = {}
        self.has_orders = False
        self.orders_after = 0                    # not before, when the last time failed
        self.order_failures = 0
        self.listening = listen.Listening()

    def run(self):
        log("Started, version %s, for %s" % (settings.VERSION, self.website.address))
        self.listening.start()
        while True:
            for step in (self.collect, self.ask, self.watch, self.start, self.play):
                self.try_to(step, time.time())
            time.sleep(TICK)

    def try_to(self, step, now):
        """One step that fails does not stop the others."""
        if self.is_paused and step not in (self.collect, self.ask):
            return
        try:
            step(now)
            self.problems.pop(step.__name__, None)
        except Exception as error:  # noqa: BLE001
            text = str(error) if isinstance(error, Problem) else "%s: %s" % (type(error).__name__, error)
            if self.problems.get(step.__name__) != text:
                log(text)                        # once, not every few seconds
            self.problems[step.__name__] = text

    def ask(self, now):
        if now - self.asked < ASK:
            return
        self.asked = now
        state = self.website.state()
        if state["paused"] != self.is_paused:
            self.is_paused = state["paused"]
            settings.save("paused", self.is_paused)
            log("Paused" if self.is_paused else "Going on")
        self.listening.is_on = bool(state.get("listen")) and not self.is_paused
        if self.is_paused:
            self.stop()
            return
        self.has_orders = bool(state.get("orders"))
        if (state.get("plays") or state.get("behind")) and self.usage_at is None and "sync" not in self.children:
            import web_plays
            self.usage_at = max(web_plays.next_time(), self.not_before)
        for kind in state["jobs"]:
            if kind not in self.waiting and self.children.get("sync" if kind == "sync" else "job", ("",))[0] != kind:
                self.waiting.insert(0, kind)
        # Another import, or a new website.
        if state["revision"] != settings.load("revision") and "sync" not in self.children:
            self.first_change = self.first_change or now

    def play(self, now):
        import plays
        import station_time
        playing = music.playing()
        # A station is not a song that was listened to: only its time is noted.
        is_station = bool(playing and playing.get("stream"))
        if is_station and "orders" in self.children:
            return                               # one that is being added, which nobody listens to
        plays.note(dict(playing) if playing and not is_station else None, int(now))
        station_time.note(playing if is_station else None, int(now))
        if self.usage_at is None and "sync" not in self.children and station_time.waiting():
            # Music does not change its library while a station plays.
            self.usage_at = max(settings.load("last-sync", {"at": 0})["at"] + USAGE_EVERY, self.not_before)
        what = playing and (playing["pid"], playing.get("on_air"))
        # While something plays, the website is told at each look: the answer says whether the owner plays something
        # there since later. Then Music pauses, and the website knows it at once: the next play is a new one.
        if what or self.playing:
            has_to_pause = self.website.now_playing(playing)
            self.playing = what
            if what and has_to_pause and music.pause():
                self.website.now_playing(None)
                self.playing = None

    def watch(self, now):
        """Notes when the library or a file has changed."""
        library, files = music.changed_at(), self.files
        if now - self.looked >= LOOK:
            self.looked = now
            files = 0
            for path in settings.load("tags", {}):
                try:
                    info = os.stat(path)
                    files = hash((files, info.st_size, info.st_mtime))
                except OSError:
                    files = hash((files, path))
        if self.library is not None and (library, files) != (self.library, self.files) and self.files is not None:
            self.first_change, self.last_change = self.first_change or now, now
        self.library, self.files = library, files

    def start(self, now):
        """Starts what has to be done, as other processes that let the rest of the Mac go first."""
        # Orders go before the rest, and never at the same time as a synchronisation: both look at the files.
        if self.has_orders and now >= self.orders_after and not {"orders", "sync"} & set(self.children):
            self.has_orders = False
            self.launch("orders", "orders", "orders")
        if not {"orders", "sync"} & set(self.children):
            is_asked = "sync" in self.waiting
            is_due = self.first_change and now >= self.not_before and (
                now - self.last_change >= QUIET or now - self.first_change >= LONGEST_WAIT)
            if is_asked or is_due or (self.usage_at and now >= self.usage_at):
                if is_asked:
                    self.waiting.remove("sync")
                self.first_change = self.usage_at = None
                self.launch("sync", "sync", "sync", *(["--now"] if is_asked else []))
        if "job" not in self.children and not (self.first_change or "sync" in self.children):
            kind = next((k for k in self.waiting if k != "sync"), None)
            if kind:
                self.waiting.remove(kind)
                self.launch("job", kind, "job", kind)

    def launch(self, place, kind, *command):
        self.children[place] = (kind, subprocess.Popen(
            ["/usr/bin/nice", "-n", "10", sys.executable, os.path.abspath(__file__), *command]))

    def collect(self, now):
        for place, (kind, child) in list(self.children.items()):
            code = child.poll()
            if code is None:
                continue
            del self.children[place]
            if place == "orders":
                if code == 0:
                    self.order_failures = 0
                    if "sync" not in self.waiting:
                        self.waiting.append("sync")          # the website gets what the files have now
                else:
                    self.orders_after = now + RETRY[min(self.order_failures, len(RETRY) - 1)]
                    self.order_failures += 1
                continue
            if place == "job":
                if kind == LOOKUPS[-1] and code == 0:
                    self.looked_up = now
                    settings.save("looked-up", now)
                continue
            if code == POSTPONED:
                self.usage_at = settings.load("last-sync")["at"] + USAGE_EVERY
            elif code == 0:
                self.failures = 0
                if now - self.looked_up > DAY:
                    self.waiting += [k for k in LOOKUPS if k not in self.waiting]
            else:                                # the change is still there
                self.not_before = now + RETRY[min(self.failures, len(RETRY) - 1)]
                self.failures += 1
                self.first_change = self.first_change or now

    def stop(self):
        for _, child in self.children.values():
            child.terminate()
        self.children, self.playing = {}, None


def only_one():
    """The lock lasts as long as the process."""
    os.makedirs(settings.FOLDER, mode=0o700, exist_ok=True)
    lock = open(settings.path("agent.lock"), "w", encoding="utf-8")  # noqa: SIM115
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        raise Problem("already_running") from None
    return lock


def report_failure(kind, problem):
    try:
        Website(settings.config()).report(kind, "failed", code=problem.code, **problem.values)
    except Problem:
        pass                                     # the website is what fails


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("run")
    commands.add_parser("sync").add_argument("--now", action="store_true", help="also when it could wait")
    commands.add_parser("job").add_argument("kind", choices=(*LOOKUPS, "discogs", "discogs-full"))
    commands.add_parser("orders")
    commands.add_parser("covers")
    commands.add_parser("listen")
    copies = commands.add_parser("tags")
    copies.add_argument("action", choices=("copy", "restore"))
    copies.add_argument("file", nargs="?")
    counts = commands.add_parser("plays")
    counts.add_argument("action", choices=("restore",))
    counts.add_argument("file")
    commands.add_parser("ids").add_argument("action", choices=("check", "write", "remove"))
    commands.add_parser("lastfm").add_argument("file")
    args = parser.parse_args(argv)
    if args.command == "tags" and args.action == "restore" and not args.file:
        parser.error("restore needs the file of a copy")
    kind = {"sync": "sync", "orders": "orders", "job": getattr(args, "kind", None)}.get(args.command)
    signal.signal(signal.SIGTERM, lambda *_: sys.exit(0 if args.command == "run" else 1))
    try:
        if args.command == "run":
            lock = only_one()  # noqa: F841
            agent = Agent()
            try:
                agent.run()
            finally:
                agent.stop()
        elif args.command == "sync":
            return 0 if synchronise(Website(settings.config()), args.now) else POSTPONED
        elif args.command == "job":
            job(Website(settings.config()), args.kind)
        elif args.command == "listen":
            listen.Listening(is_on=True).run()
        elif args.command == "orders":
            orders(Website(settings.config()))
        elif args.command == "covers":
            import playlist_covers
            if not playlist_covers.can_be_read():
                return 1
            synchronise(Website(settings.config()), force=True)
        elif args.command == "tags":
            tag_copies(args.action, args.file)
        elif args.command == "plays":
            import web_plays
            print("%d" % web_plays.restore(args.file))
        elif args.command == "ids":
            return song_ids(args.action)
        elif args.command == "lastfm":
            import lastfm
            records = lastfm.read(args.file)
            Website(settings.config()).send(records)
            log("Sent: %s" % ", ".join("%d %s" % (len(rows), name) for name, rows in records.items()))
    except KeyboardInterrupt:
        return 0
    except Problem as problem:
        log(str(problem))
        if kind and problem.code not in ("no_website", "wrong_token", "no_config", "not_https"):
            report_failure(kind, problem)
        return 1
    except Exception as error:  # noqa: BLE001
        log("%s: %s" % (type(error).__name__, error))
        if kind:
            report_failure(kind, Problem("unexpected", message="%s: %s" % (type(error).__name__, str(error)[:200])))
        raise
    return 0


if __name__ == "__main__":
    sys.exit(main())
