"""Layouts of YOOtheme for push-page and push-yootheme: pictures, IDs of the site, differences."""
import difflib
import hashlib
import json
import re
import urllib.parse

from transfer import ROOT, local_left

UPLOADS = "wp-content/uploads/"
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
    """Files of uploads/ named in a layout or text: (existing here, missing here)."""
    found = set()
    for text in strings(value):
        if text.startswith(UPLOADS):
            found.add(text.partition("?")[0].partition("#")[0])
        else:
            found |= {urllib.parse.unquote(p) for p in re.findall(UPLOADS + r"[^\"'\s)<>?#]+", text)}
    found = {p for p in found if ".." not in p and not p.startswith(UPLOADS + "yootheme/cache/")}
    here = {p for p in found if (ROOT / p).is_file()}
    return sorted(here), sorted(found - here)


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


def files_to_copy(prod, files):
    """Files that differ on prod: {path: "новый" or what it replaces}. Prints them."""
    copied = {}
    for line in prod.rsync(["-lcRn"], "./", prod.path(), files) if files else []:
        if line.startswith("<f"):
            flags, _, name = line.partition(" ")
            copied[name.strip()] = NEW if "+++" in flags else "ЗАМЕНИТ другой файл на проде"
    print(f"Картинки: упомянуто {len(files)}, скопировать {len(copied)}")
    for name, what in copied.items():
        print(f"  {name}: {what}")
    return copied


def warn(texts, value, missing, here, there):
    """Print what the transfer leaves for a person to check: local addresses, lost files, IDs."""
    for place in dict.fromkeys(p for text in texts for p in local_left(text, here, there)):
        print(f"Внимание: остался адрес локального сайта: …{place}…")
    for name in missing:
        print(f"Внимание: нет файла {name}")
    for item in dict.fromkeys(site_ids(value)):
        print(f"Внимание: ID этого сайта, на проде он может быть другим: {item[:160]}")


def fingerprints(files):
    """md5 of local files."""
    return {f: hashlib.md5((ROOT / f).read_bytes()).hexdigest() for f in files}


def keep_replaced(prod, backup, copied):
    """Save the prod versions of the files that will be replaced."""
    replaced = [f for f, what in copied.items() if what != NEW]
    if replaced:
        prod.rsync(["-lR"], prod.path(), f"{backup.relative_to(ROOT)}/", replaced)


def show_diff(old, new):
    """Print differences of two values as lines of JSON, the first 60; returns whether there are any."""
    a, b = ((v if isinstance(v, str) else json.dumps(v, indent=1, ensure_ascii=False)).splitlines() for v in (old, new))
    lines = list(difflib.unified_diff(a, b, "прод", "здесь", lineterm="", n=1))
    for line in lines[:60]:
        print("  " + line[:200])
    if len(lines) > 60:
        print(f"  … и ещё строк: {len(lines) - 60}")
    return bool(lines)
