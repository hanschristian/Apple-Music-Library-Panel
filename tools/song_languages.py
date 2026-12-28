"""Corrects the language of the songs in their audio files, and nothing else of them.

    python tools/song_languages.py check            what would change; writes nothing in the music
    python tools/song_languages.py write [--file F] writes the languages of the list, after a question
    python tools/song_languages.py undo             puts back the languages from before the last time

"Song Languages.command", in the project folder, has the three of them in a menu, with the Python of the Mac agent.

check compares the language of each song with its own lyrics, never with its album, and leaves a list in
var/languages/languages.csv. The column "New language" is what write puts in the file: it can be changed or
emptied by hand before that. The languages are codes of ISO 639-2, such as eng or spa, zxx for a song without words
and mul for several languages. "none" takes the language out of the file, and an empty column leaves it as it is.

The lyrics are the ones that the files have, as the agent last read them. macOS recognises their language on
this Mac, so nothing is sent anywhere.
"""
import argparse
import collections
import concurrent.futures
import csv
import json
import os
import re
import sys
import time
import unicodedata
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(ROOT, "agent"))

import settings  # noqa: E402

FOLDER = os.path.join(ROOT, "var", "languages")
LIST = os.path.join(FOLDER, "languages.csv")
COLUMNS = ["Change", "Current language", "New language", "Reason", "Title", "Artist", "Album", "File"]

INSTRUMENTAL, SEVERAL = "zxx", "mul"
CODES = {
    "eng": ("en", "english"), "spa": ("es", "spanish", "español", "espanol", "castellano"),
    "por": ("pt", "portuguese", "português"), "fra": ("fr", "fre", "french", "français"),
    "ita": ("it", "italian", "italiano"), "deu": ("de", "ger", "german", "deutsch"), "jpn": ("ja", "japanese", "日本語"),
    "swe": ("sv", "swedish", "svenska"), "zho": ("zh", "zh-hans", "zh-hant", "chi", "chinese"), "ara": ("ar", "arabic"),
    "hin": ("hi", "hindi"), "kea": ("cape verdean creole",), "lat": ("la", "latin"), "nld": ("nl", "dut", "dutch"),
    "cat": ("ca", "catalan", "català"), "glg": ("gl", "galician", "galego"), "eus": ("eu", "baq", "basque", "euskara"),
    "kor": ("ko", "korean"), "rus": ("ru", "russian"), "ell": ("el", "gre", "greek"), "tur": ("tr", "turkish"),
    "heb": ("he", "hebrew"), "yor": ("yo", "yoruba"), "lin": ("ln", "lingala"), "swa": ("sw", "swahili"),
    "zul": ("zu", "zulu"), "xho": ("xh", "xhosa"), "dan": ("da", "danish"), "nor": ("no", "nb", "norwegian"),
    "fin": ("fi", "finnish"), "pol": ("pl", "polish"), "srd": ("sc", "sardinian"), "nap": ("neapolitan",),
    INSTRUMENTAL: ("instrumental", "no linguistic content", "not applicable", "no linguistic content; not applicable"),
    SEVERAL: ("multiple languages",),
}
CODE_OF = {name: code for code, names in CODES.items() for name in (code, *names)}
UNKNOWN = ("und", "undetermined", "unknown")

NONE = "none"                                    # in the list: the file is left without a language

# Below these, what the lyrics say is only a guess. To say that a language is wrong, they have to be clearer.
ENOUGH = [{"words": 20, "sure": 0.95, "share": 0.75}, {"words": 40, "sure": 0.6, "share": 0.9}]
CLEAR = [{"words": 40, "sure": 0.99, "share": 0.85}]
# Lyrics in any other language are often the ones of another song, so a person has to look at them.
USUAL = ("eng", "spa", "por", "fra", "ita", "deu", "jpn", "swe", "zho", "cat", "glg")

AGREED = "The lyrics agree"
NOT_COMPARED = "There are no lyrics to compare"
NO_WORDS = re.compile(r"\W*(?:this (?:song|track) is )?(?:an? )?instrumental(?: track| song| version)?\W*", re.I)
HEADING = re.compile(r"^\s*[\[(][^\])]*[\])]\s*$|https?://\S+|www\.\S+", re.M)
WIDE = re.compile("[\u3040-\u30ff\u3400-\u9fff\uac00-\ud7af]")


def current(text):
    """Codes of what a file has as its language: one, several, or none when it says nothing."""
    text = (text or "").strip()
    names = [text] if text.lower() in CODE_OF else re.split(r"[/;,\0]", text)
    names = [n.strip().lower() for n in names if n.strip() and n.strip().lower() not in UNKNOWN]
    if any(n not in CODE_OF for n in names):
        return None                              # something that this program does not know
    return list(dict.fromkeys(CODE_OF[n] for n in names))


def words(text):
    # Japanese, Chinese and Korean have no spaces: two characters count as a word.
    return len(re.findall(r"[^\W\d_]+", WIDE.sub(" ", text))) + len(WIDE.findall(text)) // 2


def recogniser():
    """Function that gives the languages of a text and how sure each one is, from macOS."""
    import objc
    names = {}
    objc.loadBundle("NaturalLanguage", names, bundle_path="/System/Library/Frameworks/NaturalLanguage.framework")

    def recognise(text):
        with objc.autorelease_pool():
            tool = names["NLLanguageRecognizer"].alloc().init()
            tool.processString_(text)
            return {str(k): float(v) for k, v in (tool.languageHypothesesWithMaximum_(3) or {}).items()}
    return recognise


def heard(lyrics, recognise):
    """What the lyrics say: {"code", "words", "sure", "share", "other"}. share: how much of them is in that language."""
    lines = list(dict.fromkeys(line.strip() for line in HEADING.sub("", lyrics).splitlines() if line.strip()))
    text = "\n".join(lines)
    total = words(text)
    guesses = recognise(text) if total else {}
    if not guesses:
        return {"code": None, "words": total, "sure": 0, "share": 0, "other": None}
    best = max(guesses, key=guesses.get)
    shares = collections.Counter()
    for start in range(0, len(lines), 4):        # a few lines at a time, to find a second language
        part = "\n".join(lines[start:start + 4])
        found = recognise(part)
        if found:
            shares[max(found, key=found.get)] += words(part)
    others = [(n, k) for k, n in shares.items() if k != best]
    return {
        "code": CODE_OF.get(best.lower()), "words": total, "sure": guesses[best],
        "share": shares[best] / max(1, sum(shares.values())), "other": CODE_OF.get(max(others)[1].lower()) if others else None,
    }


def is_at_least(found, limits):
    return found["code"] in USUAL and any(all(found[name] >= least for name, least in one.items()) for one in limits)


def judge(song, recognise):
    """Kind of change of a song, its new language ("" when there is none to propose) and the reason."""
    old = (song.get("language") or "").strip()
    codes = current(old)
    if codes is None:
        return "doubtful", "", "The language of the file is not known here"
    code = SEVERAL if len(codes) > 1 else codes[0] if codes else ""
    lyrics = (song.get("lyrics") or "").strip()
    says = "The lyrics say that it is instrumental" if NO_WORDS.fullmatch(lyrics) else None
    if not lyrics and not code and "instrumental" in (song.get("genre") or "").lower():
        says = "It has no lyrics and its genre is instrumental"
    if not lyrics and not code and re.search(r"[(\[][^)\]]*\binstrumental\b", song.get("title") or "", re.I):
        says = "It has no lyrics and its title says instrumental"
    if says:
        return ("right" if old == INSTRUMENTAL else "spelling" if code == INSTRUMENTAL else "instrumental"), INSTRUMENTAL, says

    same = ("right" if old == code else "spelling", code)
    if not lyrics:
        return (*same, NOT_COMPARED) if code else ("no lyrics", "", NOT_COMPARED)
    found = heard(lyrics, recognise)
    seen = "%s, %d words, %d%% sure, %d%% of the lines" % (
        found["code"] or "unknown", found["words"], int(found["sure"] * 100), int(found["share"] * 100))
    if found["other"] and found["share"] < 0.9:
        seen += ", with some %s" % found["other"]
    if not code:
        return ("empty", found["code"], "Lyrics: " + seen) if is_at_least(found, ENOUGH) else ("doubtful", "", "Lyrics: " + seen)
    if found["code"] == code:
        return (*same, AGREED)
    if not is_at_least(found, ENOUGH):
        return (*same, "Not certain. Lyrics: " + seen)
    if len(codes) == 1 and code != INSTRUMENTAL and is_at_least(found, CLEAR):
        return "wrong", found["code"], "Lyrics: " + seen
    return "doubtful", code if old != code else "", "It says %s. Lyrics: %s" % (code, seen)


def doubt_albums(songs, verdicts):
    """A language that somebody gave to a whole album: the lyrics of its other songs say that it is not theirs."""
    wrong, agree = collections.Counter(), collections.Counter()
    keys = [(s.get("album"), os.path.dirname(path), s.get("language")) for path, s in songs]
    for key, (kind, _, reason) in zip(keys, verdicts):
        wrong[key] += kind == "wrong"
        agree[key] += reason == AGREED
    for key, verdict in zip(keys, verdicts):
        is_seen = verdict[0] not in ("spelling", "right") or verdict[2] == AGREED or current(key[2]) in ([], [INSTRUMENTAL])
        if is_seen or wrong[key] <= agree[key]:
            yield verdict
        else:
            yield "album", NONE, "%s. It was wrong in %d songs of its album" % (verdict[2], wrong[key])


NAMES = {
    "wrong": "Wrong language, by the lyrics", "album": "Perhaps wrong, as in its album", "instrumental": "Instrumental", "empty": "Empty, found by the lyrics",
    "spelling": "Other spelling of the same", "doubtful": "Doubtful", "no lyrics": "Empty and without lyrics",
}


def start():
    global recognise_here
    recognise_here = recogniser()


def judge_one(song):
    return judge(song, recognise_here)


def judge_all(songs):
    """judge() of each song, in order, with some of the processors."""
    with concurrent.futures.ProcessPoolExecutor(max(1, min(4, (os.cpu_count() or 2) // 2)), initializer=start) as pool:
        yield from pool.map(judge_one, songs, chunksize=50)


def check():
    known = settings.load("tags", {})
    if not known:
        raise SystemExit("The Mac agent has not read the library yet. Start it first.")
    songs = [(path, item["tags"]) for path, item in known.items() if "error" not in (item.get("tags") or {"error": ""})]
    rows = []
    kinds = collections.Counter()
    forms = collections.Counter()
    compared = 0
    verdicts = []
    for verdict in judge_all([song for _, song in songs]):
        verdicts.append(verdict)
        if len(verdicts) % 100 == 0:
            print("%d of %d" % (len(verdicts), len(songs)), end="\r", flush=True)
    for (path, song), (kind, new, reason) in zip(songs, doubt_albums(songs, verdicts)):
        kinds[kind] += 1
        compared += kind == "spelling" and reason == AGREED
        old = song.get("language") or ""
        if kind != "right":
            rows.append([NAMES[kind], old, new, reason, *(song.get(k) or "" for k in ("title", "artist", "album")), path])
            if new and new != old:
                forms[(kind, old or "(empty)", new)] += 1
    order = list(NAMES.values())
    rows.sort(key=lambda r: (order.index(r[0]), r[1].lower(), r[2], r[5].lower(), r[6].lower()))
    os.makedirs(FOLDER, exist_ok=True)
    with open(LIST + ".new", "w", encoding="utf-8-sig", newline="") as fh:
        csv.writer(fh).writerows([COLUMNS, *rows])
    os.replace(LIST + ".new", LIST)

    print("%d songs. Nothing has been written in them.\n" % sum(kinds.values()))
    print("%6d  %s" % (kinds["right"], "Right as they are"))
    for kind, name in NAMES.items():
        print("%6d  %s" % (kinds[kind], name))
        for (of, old, new), count in forms.most_common():
            if of == kind:
                print("        %6d  %s > %s" % (count, old, new))
        if kind == "spelling":
            print("        The lyrics agree in %d. The others have none, or they are not clear." % compared)
    print("\nThe list is in %s" % LIST)


def read_list(file):
    """[(path, current language, new one)] of a list. Numbers and Excel may save it with semicolons."""
    with open(file, encoding="utf-8-sig", newline="") as fh:
        text = fh.read()
    mark = max(",;\t", key=text.split("\n", 1)[0].count)
    known = None
    changes, wrong = [], []
    for number, row in enumerate(csv.DictReader(text.splitlines(True), delimiter=mark), 2):
        try:
            path, old, new = (row[c].strip() if c != "File" else row[c] for c in ("File", "Current language", "New language"))
        except (KeyError, AttributeError):
            raise SystemExit("Line %d does not have the columns of the list." % number) from None
        if new and new != old:
            if new not in CODES and new != NONE:
                wrong.append("Line %d: %s is not a code that this program knows." % (number, new))
            if not os.path.exists(path):
                known = known or by_plain_path()
                path = known.get(plain(path)) or path
            if old or new != NONE:
                changes.append((path, old, "" if new == NONE else new))
    if wrong:
        raise SystemExit("\n".join(wrong))
    return changes


def plain(path):
    """A path without its invisible characters, which Numbers and Excel can lose."""
    return "".join(c for c in unicodedata.normalize("NFC", path) if unicodedata.category(c) != "Cf")


def by_plain_path():
    """The files that the agent knows, by plain(). None when two of them would be the same."""
    found = {}
    for path in settings.load("tags", {}):
        found[plain(path)] = None if plain(path) in found else path
    return found


def change(changes, done):
    """Writes each language when the file still has the one of the list. Adds what was done to done, to undo it."""
    import tag_writer
    import tags
    left = collections.Counter()
    for number, (path, old, new) in enumerate(changes, 1):
        try:
            before = tags.read(path)
            if "error" in before:
                raise OSError(before["error"])
            if (before.get("language") or "").strip() != old:
                left["the file has another language now"] += 1
            else:
                tag_writer.write(path, {"language": new or None})
                done.append([path, before.get("language") or "", new])
        except Exception as error:  # noqa: BLE001  one file does not stop the others
            left["%s: %s" % (type(error).__name__, str(error)[:100])] += 1
            print("Not changed: %s" % path)
        print("%d of %d" % (number, len(changes)), end="\r", flush=True)
    print("%d files changed.        " % len(done))
    for reason, count in left.items():
        print("%d not changed: %s" % (count, reason))


def keep(done):
    if done:
        os.makedirs(FOLDER, exist_ok=True)
        with open(os.path.join(FOLDER, "undo-%s.json" % time.strftime("%Y%m%d-%H%M%S")), "w", encoding="utf-8") as fh:
            json.dump(done, fh, ensure_ascii=False, indent=0)


def is_agreed(question):
    print(question)
    try:
        return input("Write yes to go on: ").strip().lower() == "yes"
    except EOFError:
        return False


def write(file):
    if not os.path.isfile(file):
        raise SystemExit("There is no list yet. Make it first.")
    changes = read_list(file)
    counts = collections.Counter((old or "(empty)", new) for _, old, new in changes)
    for (old, new), count in counts.most_common():
        print("%6d  %s > %s" % (count, old, new or "(empty)"))
    if not changes:
        print("There is nothing to change.")
        return
    if not is_agreed("\nThe language of %d files will be written. All their tags are copied first." % len(changes)):
        print("Nothing has been written.")
        return
    import orders
    print("Copying the tags of every song…")
    copy = orders.back_up(force=True)
    print(copy)
    with zipfile.ZipFile(copy) as fh:
        copied = set(json.loads(fh.read("index.json")).values())
    without = [path for path, _, _ in changes if path not in copied]
    for path in without:
        print("Not changed, because it is not in the copy: %s" % path)
    done = []
    try:
        change([c for c in changes if c[0] in copied], done)
    finally:
        keep(done)                               # also when it is stopped half way


def undo():
    files = sorted(n for n in os.listdir(FOLDER) if re.fullmatch(r"undo-[\d-]+\.json", n)) if os.path.isdir(FOLDER) else []
    if not files:
        print("There is nothing to undo.")
        return
    file = os.path.join(FOLDER, files[-1])
    with open(file, encoding="utf-8") as fh:
        done = json.load(fh)
    if is_agreed("%d files will have again the language that they had before %s." % (len(done), files[-1][5:-5])):
        change([(path, new, old) for path, old, new in done], [])
        os.replace(file, file + ".done")


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("action", choices=["check", "write", "undo"])
    parser.add_argument("--file", default=LIST, help="list to write, instead of the last one of check")
    options = parser.parse_args(argv)
    {"check": check, "write": lambda: write(options.file), "undo": undo}[options.action]()


if __name__ == "__main__":
    main()
