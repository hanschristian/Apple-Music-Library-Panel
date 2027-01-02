"""The website, as the agent sees it: the addresses under api/ (docs/agent.md)."""
import gzip
import json
import secrets

import requests

from settings import VERSION, Problem

# Bytes of the records of one batch before they are compressed. Hosting services limit what they accept.
BATCH = 2 * 1024 * 1024


class Website:
    def __init__(self, config):
        self.address = config["address"]
        self.session = requests.Session()
        self.session.headers.update({
            "X-Agent-Token": config["token"], "User-Agent": "AppleMusicLibraryPanelAgent/" + VERSION})

    def call(self, name, query=None, body=None, seconds=60):
        """GET without a body, POST with one."""
        method = "GET" if body is None else "POST"
        if isinstance(body, dict):
            body = json.dumps(body).encode("utf-8")
        try:
            # A redirect would lose the body, and could take the token to another website.
            answer = self.session.request(method, self.address + "api/" + name, params=query, data=body,
                                          headers={"Content-Type": "application/octet-stream"} if body else None,
                                          timeout=(15, seconds), allow_redirects=False)
        except requests.RequestException as error:
            raise Problem("no_website", message=type(error).__name__) from None
        try:
            data = answer.json()
        except ValueError:
            data = {}
        if answer.status_code == 401:
            raise Problem("wrong_token")
        if answer.status_code != 200 or not isinstance(data, dict):
            raise Problem("website_error", status=answer.status_code,
                          message=str(data.get("message") or data.get("error") or "")[:300])
        return data

    def state(self):
        return self.call("state", {"version": VERSION})

    def work(self, task, limit=100):
        return self.call("work", {"task": task, "limit": limit}, seconds=120)["items"]

    def report(self, kind, state, **detail):
        self.call("report", body={"kind": kind, "state": state, "detail": detail}, seconds=300)

    def image(self, image, **query):
        self.call("image", query, body=image or b"")

    def now_playing(self, song):
        """Returns whether Music has to pause."""
        return self.call("now-playing", body={"song": song}, seconds=20).get("pause") is True

    def send(self, records, removed=None, played=()):
        """Sends the records, a list by kind, and applies them together. Returns the new revision.

        played: IDs of the plays of the website that Music has now.
        """
        sync, part = secrets.token_hex(16), 0
        for kind, items in records.items():
            for lines in batches(items):
                self.call("batch", {"sync": sync, "part": part, "kind": kind}, gzip.compress(lines), 120)
                part += 1
        order = {"sync": sync, "parts": part, "removed": removed or {}, "played": list(played)}
        return self.call("commit", body=order, seconds=600)["revision"]


def batches(items):
    lines, size = [], 0
    for item in items:
        line = json.dumps(item, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        if lines and size + len(line) > BATCH:
            yield b"\n".join(lines)
            lines, size = [], 0
        lines.append(line)
        size += len(line) + 1
    if lines:
        yield b"\n".join(lines)
