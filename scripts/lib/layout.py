"""Layouts of YOOtheme: pictures, IDs of the site, differences."""
import difflib
import hashlib
import json
import re
import secrets
import urllib.parse

from transfer import ROOT

UPLOADS = "wp-content/uploads/"
SECRET = re.compile(r"api|key|token|secret|password", re.I)
SALT = secrets.token_hex(8)  # New on every run: the printed marks compare values and say nothing about them.
NEW = "новый"


def layout(content):
    """YOOtheme layout from the page content (JSON in the last HTML comment) or None."""
    match = re.search(r"<!--\s*(\{.*\})\s*-->\s*$", content, re.S)
    return json.loads(match.group(1)) if match else None


def strings(value):
    """All strings inside a layout."""
    if isinstance(value, str):
        yield value
    elif isinstance(value, (dict, list)):
        for item in value.values() if isinstance(value, dict) else value:
            yield from strings(item)


def pictures(value):
    """Files of uploads/ named in a layout or text."""
    found = set()
    for text in strings(value):
        if text.startswith(UPLOADS):
            found.add(text.partition("?")[0].partition("#")[0])
        else:
            found |= {urllib.parse.unquote(p) for p in re.findall(UPLOADS + r"[^\"'\s)<>?#]+", text)}
    return sorted(p for p in found if ".." not in p and "\n" not in p and not p.startswith(UPLOADS + "yootheme/cache/"))


def has_number(value):
    """Whether a source argument holds a number, which is most likely an ID."""
    if isinstance(value, (dict, list)):
        return any(map(has_number, value.values() if isinstance(value, dict) else value))
    return not isinstance(value, bool) and str(value).isdigit() and int(value) > 0


def site_ids(value, name=""):
    """Places in a layout that hold IDs of this site: sources, terms, menus, form shortcodes."""
    if isinstance(value, dict):
        for key, item in value.items():
            if key == "arguments" and isinstance(item, dict):
                found = {k: v for k, v in item.items() if k not in ("offset", "limit") and has_number(v)}
                if found:
                    yield f"источник {json.dumps(found, ensure_ascii=False)}"
            elif key in ("terms", "terms_filter") and has_number(item):
                yield f"рубрики {json.dumps(item)}"
            elif key == "menu" and has_number(item):
                yield f"меню {json.dumps(item, ensure_ascii=False)}"
            else:
                yield from site_ids(item, key)
    elif isinstance(value, list):
        for item in value:
            yield from site_ids(item, name)
    elif isinstance(value, str):
        yield from re.findall(r"\[[\w-]+ [^\]]*\bid=[^\]]+\]", value)


def fingerprints(files, folder=ROOT):
    """md5 of local files."""
    return {f: hashlib.md5((folder / f).read_bytes()).hexdigest() for f in files}


def masked(value, name=""):
    """Value for printing: keys and passwords of services are replaced by a mark, different for different values."""
    if SECRET.search(name) and value not in (None, "", [], {}) and not isinstance(value, bool):
        return "скрыто, метка " + hashlib.sha256((SALT + json.dumps(value, sort_keys=True)).encode()).hexdigest()[:6]
    if isinstance(value, dict):
        return {key: masked(item, key) for key, item in value.items()}
    return [masked(item) for item in value] if isinstance(value, list) else value


def show_diff(old, new, old_name, new_name, name=""):
    """Print differences of two values as lines of JSON, the first 60; returns whether there are any."""
    a, b = ((v if isinstance(v, str) else json.dumps(v, indent=1, ensure_ascii=False)).splitlines() for v in (masked(old, name), masked(new, name)))
    lines = list(difflib.unified_diff(a, b, old_name, new_name, lineterm="", n=1))
    for line in lines[:60]:
        print("  " + line[:200])
    if len(lines) > 60:
        print(f"  … и ещё строк: {len(lines) - 60}")
    return bool(lines)
