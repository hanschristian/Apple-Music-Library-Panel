"""Playlists of rules of the website, which the agent keeps in Music (docs/corrections.md).

The website says which songs each one has, in order. In Music they are normal playlists: the ones that the
agent makes are never sent to the website, which already has them.
"""
import music
import settings
from settings import Problem, log


def saved():
    """made: persistent ID in Music by ID of the website. mark: of what the website asked for the last time."""
    return settings.load("lists", {"made": {}, "mark": ""})


def run(website):
    """Returns how many have changed, or None when Music is closed: it is not opened for this."""
    answer = website.call("lists", seconds=120)
    state = saved()
    if answer["mark"] == state["mark"]:
        return 0
    wanted, made = answer["items"], state["made"]
    if (wanted or made) and not music.is_open():
        return None
    songs = {uid: song["pid"] for uid, song in settings.load("ids", {}).items()}
    changed, problem = 0, None
    for uid in [uid for uid in made if uid not in {w["uid"] for w in wanted}]:
        music.delete_playlist(made.pop(uid))
        settings.save("lists", state)
        website.call("lists", body={"items": [{"uid": uid, "pid": None}]})
        changed += 1
    for item in wanted:
        try:
            values = {k: item[k] for k in ("name", "description", "folder")}
            pid = made.get(item["uid"]) or item["pid"]
            if pid is None or not music.has_playlist(pid):
                pid = _make(website, state, item)
            error = music.change_list(pid, values)[1]
            if error == "top_level":             # it cannot be taken out of its folder: another one is made
                music.delete_playlist(pid)
                pid = _make(website, state, item)
                error = music.change_list(pid, values)[1]
            if error:
                raise Problem("unexpected", message=error)
            changed += music.set_songs(pid, [songs[s] for s in item["songs"] if s in songs])
        except Problem as error:                 # one of them must not stop the rest
            log("Playlist %s: %s" % (item["uid"], error))
            problem = error
    if problem:
        raise problem
    settings.save("lists", dict(state, mark=answer["mark"]))
    return changed


def _make(website, state, item):
    pid = music.make_playlist(item["name"])
    state["made"][item["uid"]] = pid
    settings.save("lists", state)                # at once: a second one must never be made
    website.call("lists", body={"items": [{"uid": item["uid"], "pid": pid}]})
    return pid
