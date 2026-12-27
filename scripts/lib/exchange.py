"""Exchange of pages, templates, settings and menus between the local site and prod, in either direction.

One plan for all of them: read both sites, show the differences, wait for the code, keep the old version, write, compare.
"""
import hashlib
import json
import re
import shutil
import sys
from pathlib import Path

from layout import NEW, UPLOADS, fingerprints, layout, pictures, show_diff, site_ids, strings
from transfer import ROOT, STATE, address_left, answer, arguments, backup_folder, check_site, config, confirm, digest, fail, local_wp, php, readdress

# Kinds of each command: heading in the list of everything.
KINDS = {"page": {"page": "Страницы"}, "yootheme": {"template": "Шаблоны", "settings": "Настройки", "menu": "Меню"}}
CODE = {"page": ["page-export.php", "page-import.php"],
        "yootheme": ["yootheme-refs.php yootheme-export.php", "yootheme-refs.php yootheme-import.php"]}
FIELDS = {"title": "Заголовок", "status": "Статус", "excerpt": "Цитата", "order": "Порядок", "template": "Шаблон", "date": "Дата публикации, UTC", "password": "Пароль"}
STYLE = {"less", "style", "custom_less"}


class Route:
    """Direction of the exchange: what is read, what is written, and the words for both sides."""

    def __init__(self, prod, pull):
        self.prod, self.pull = prod, pull
        self.folder = ""  # Backup folder with the pictures, when a version is restored.
        sites = {"здесь": lambda code: answer(local_wp(["eval-file", "-"], code)), "на проде": lambda code: answer(prod.wp("eval-file -", code))}
        self.source, self.target = ("на проде", "здесь") if pull else ("здесь", "на проде")
        self.read, self.write = sites[self.source], sites[self.target]

    def rsync(self, options, files):
        """Copy files in this direction."""
        return self.prod.rsync(options, self.folder or (self.prod.path() if self.pull else "./"), "./" if self.pull else self.prod.path(), files)

    def fingerprints(self, files):
        """Contents of the files that will be copied."""
        if self.pull and not self.folder:
            return self.prod.shell("while IFS= read -r f; do cksum \"$f\"; done", "\n".join(files) + "\n")
        return fingerprints(files, Path(self.folder or ROOT))

    def split_files(self, files):
        """Files that the source has and does not have."""
        if self.pull and files:
            found = set(self.prod.shell('while IFS= read -r f; do [ -f "$f" ] && printf "%s\\n" "$f"; done; true', "\n".join(files) + "\n").splitlines())
        else:
            found = {f for f in files if (ROOT / f).is_file()}
        return sorted(found), sorted(set(files) - found)

    def from_backup(self, folder):
        """Take pictures from a backup folder instead of the other site; returns their names."""
        self.folder = f"{folder.resolve()}/"
        return sorted(str(f.relative_to(folder)) for f in (folder / UPLOADS).rglob("*") if f.is_file())

    def files_to_copy(self, files):
        """Files that differ: {path: "новый" or what it replaces}. Prints them."""
        copied = {}
        for line in self.rsync(["-lcRn"], files) if files else []:
            if line[:2] in ("<f", ">f"):
                flags, _, name = line.partition(" ")
                copied[name.strip()] = NEW if "+++" in flags else f"ЗАМЕНИТ другой файл {self.target}"
        print(f"Картинки: упомянуто {len(files)}, скопировать {len(copied)}")
        for name, what in copied.items():
            print(f"  {name}: {what}")
        return copied

    def keep_replaced(self, backup, copied):
        """Save the files of the target that will be replaced."""
        replaced = [f for f, what in copied.items() if what != NEW]
        if self.pull:
            for name in replaced:
                (backup / name).parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(ROOT / name, backup / name)
        elif replaced:
            self.prod.rsync(["-lR"], self.prod.path(), f"{backup.relative_to(ROOT)}/", replaced)


def title(kind, name, value):
    """Key with the name of the template or menu; pages and settings are known by their keys."""
    return f"{name} «{value.get('name', '')}»" if kind in ("template", "menu") else name


def show_all(kinds, route, source, target):
    """List everything on both sites with its state."""
    for kind, heading in kinds.items():
        print(f"\n{heading}:")
        ours, theirs = source[kind], target[kind]
        for name in dict.fromkeys([*ours, *theirs]):
            state = f"только {route.target}" if name not in ours else f"только {route.source}" if name not in theirs else "одинаково" if ours[name] == theirs[name] else "ОТЛИЧАЕТСЯ"
            print(f"  {state:16} {title(kind, name, ours.get(name, theirs.get(name)))}")
    common = [[key for key in side.get("template", {}) if key in source["template"] and key in target["template"]] for side in (source, target)] if "template" in kinds else [[], []]
    if common[0] != common[1]:
        print("\nВнимание: порядок шаблонов отличается, а срабатывает верхний подходящий. Порядок этой командой не переносится.")


def choose(what, names, source, route, usage):
    """What to write from the command line: (kind, {name: value})."""
    if names[0] == "restore" and len(names) == 2:
        saved = json.loads(Path(names[1]).read_text())
        saved["kind"] in KINDS[what] and saved.get("site") == route.target or fail(f"это копия не для этой команды: {saved['kind']}, {saved.get('site')}")
        return saved["kind"], {name: value for name, value in saved["values"].items() if value is not None}
    kind, keys = ("page", [name.strip("/") for name in names]) if what == "page" else (names[0], names[1:])
    if kind not in KINDS[what] or not keys or (kind in ("template", "menu") and len(keys) > 1):
        sys.exit(usage)
    ours = source[kind]
    if kind in ("template", "menu") and keys[0] not in ours:
        keys = [key for key, value in ours.items() if value.get("name") == keys[0]]
        len(keys) == 1 or fail(f"с названием «{names[1]}» найдено {route.source}: {len(keys)}. Взять ключ из списка: команда без параметров.")
    lost = [key for key in keys if key not in ours]
    lost and fail(f"{route.source} нет: {', '.join(lost)}")
    return kind, {key: ours[key] for key in keys}


def show(kind, values, route, target):
    """Print the differences and return the values that differ."""
    changed = {}
    for name, value in values.items():
        print(f"\n{title(kind, name, value)}")
        old = target[kind].get(name)
        if old == value:
            print(f"  {route.target} так же")
            continue
        changed[name] = value
        if old is None:
            print(f"  {route.target} нет, будет создано" + (f", статус {value['status']}" if kind == "page" else ""))
        elif kind != "page":
            show_diff(old, value, route.target, route.source, name)
        else:
            for key, label in FIELDS.items():
                if old.get(key) != value.get(key):
                    print(f"  {label}: {old.get(key)!r} -> {value.get(key)!r}")
            if old["content"] != value["content"] and not show_diff(layout(old["content"]) or old["content"], layout(value["content"]) or value["content"], route.target, route.source):
                print("  Макет: отличается только запасной HTML")
    return changed


def protect(values, route, target):
    """Never open a page that has a password: a new one becomes a draft, for an existing one a person sets the password."""
    for name, value in values.items():
        old = target.get(name)
        if old is None and value.get("password"):
            print(f"Внимание: {name}: страница с паролем. Пароль не переносится, {route.target} она будет черновиком: задать пароль там и опубликовать.")
            values[name] = {key: item for key, item in value.items() if key not in ("password", "date")} | {"status": "draft"}
        elif old is not None and bool(old.get("password")) != bool(value.get("password")):
            fail(f"{name}: пароль страницы задан только {route.source if value.get('password') else route.target}. Сделать одинаково в админке, затем повторить: сам пароль команда не переносит.")


def warn(kind, values, missing, route, source, target):
    """Print what the exchange leaves for a person to check."""
    for place in dict.fromkeys(p for text in strings(values) for p in address_left(text, source["home"], target["home"])):
        print(f"Внимание: остался адрес сайта, который {route.source}: …{place}…")
    for name in missing:
        print(f"Внимание: {route.source} нет файла {name}")
    parts = {name: layout(value["content"]) or value["content"] for name, value in values.items()} if kind == "page" else values
    for item in dict.fromkeys(site_ids(parts)):
        print(f"Внимание: этот ID взят {route.source}, {route.target} он может быть другим: {item[:160]}")
    for name in values if kind == "page" else []:
        info = source["info"].get(name, {})
        info.get("image") and print(f"Внимание: {name}: «Изображение записи» не переносится, выбрать {route.target}.")
        info.get("seo") and print(f"Внимание: {name}: Title и Description не переносятся, заполнить {route.target}.")
    if kind != "page" and source["version"] != target["version"]:
        print(f"Внимание: версии YOOtheme разные: {route.source} {source['version']}, {route.target} {target['version']}.")
    if kind == "settings" and STYLE & values.keys():
        print("Внимание: вид сайта берётся из готового CSS. " + ("После переноса открыть здесь кастомайзер и сохранить стиль." if route.pull else f"Вместе с этим перенести push-code {source['theme']}."))


def mark(value, home, prod_home):
    """Fingerprint of a value that is the same on both sites: addresses as on prod, http or https alike."""
    return digest(readdress(readdress(value, home, prod_home), prod_home, prod_home))


def check_edits(kind, old, route, target, prod_home, over):
    """Stop if the target was edited after the last exchange of the same things."""
    state = json.loads(STATE.read_text()) if STATE.is_file() else {}
    last = {name: state.get(name if kind == "page" else f"{kind}:{name}") for name in old}
    edited = [name for name, value in old.items() if value is not None and last[name] and last[name] != mark(value, target["home"], prod_home)]
    new = [name for name, value in old.items() if value is not None and not last[name]]
    if new:
        dates = [f"{name} ({target['info'][name]['modified']})" if kind == "page" else name for name in new]
        print(f"Этими командами ещё не переносили, чьи правки новее — неизвестно. Правка {route.target}: {', '.join(dates)}")
    if edited and not over:
        fail(f"{route.target} правили после последнего переноса: {', '.join(edited)}. Эти правки пропадут. Перенести их в другую сторону или заменить намеренно — {'--over-local' if route.pull else '--over-prod'}.")


def remember(kind, saved, target_home, prod_home, restored=False):
    """Write down that both sites are the same now. A restored version is not the same: forget it."""
    state = json.loads(STATE.read_text()) if STATE.is_file() else {}
    for name, value in saved.items():
        key = name if kind == "page" else f"{kind}:{name}"
        state.pop(key, None)
        if not restored:
            state[key] = mark(value, target_home, prod_home)
    STATE.write_text(json.dumps(state, indent=1, ensure_ascii=False) + "\n")


def import_data(kind, changed, source, target, route):
    """Data for the PHP that writes."""
    data = {"kind": kind, "where": route.target, "values": {name: json.dumps(value, ensure_ascii=False) for name, value in changed.items()}}
    if kind == "page":
        olds = {name: target["page"].get(name) for name in changed}
        return {**data, "md5": {name: hashlib.md5(old["content"].encode()).hexdigest() if old else "" for name, old in olds.items()}}
    first, order = next(iter(changed)), list(source["template"])
    before = [key for key in order[:order.index(first)] if key in target["template"]] if kind == "template" and first in order else []
    return {**data, "md5": target["md5"]["template" if kind == "template" else "settings"], "after": before[-1] if before else None}


def exchange(what, pull, usage):
    """The whole command: `what` is a key of KINDS."""
    names, code, over = arguments(usage)
    route = Route(config(), pull)
    read, write = CODE[what]
    source, target = route.read(php(read, {})), route.write(php(read, {}))
    prod_home = (source if pull else target)["home"]
    source.update({kind: readdress(source[kind], source["home"], target["home"]) for kind in KINDS[what]})
    print(f"{source['home']} -> {target['home']}")
    if not names:
        return show_all(KINDS[what], route, source, target)

    kind, values = choose(what, names, source, route, usage)
    if kind in ("settings", "menu"):
        target["ready"] or fail(f"{route.target} нет настроек YOOtheme: открыть там кастомайзер и сохранить один раз.")
        source["theme"] == target["theme"] or fail(f"темы разные: {route.source} {source['theme']}, {route.target} {target['theme']}. Настройки хранятся у каждой темы свои.")
    kind == "page" and protect(values, route, target["page"])
    changed = show(kind, values, route, target)
    restored = names[0] == "restore"
    files, missing = (route.from_backup(Path(names[1]).parent), []) if restored else route.split_files(pictures({name: layout(value["content"]) or value["content"] for name, value in values.items()} if kind == "page" else values))
    copied = route.files_to_copy(files)
    warn(kind, changed, missing, route, source, target)
    restored or remember(kind, {name: value for name, value in values.items() if name not in changed}, target["home"], prod_home)
    if not changed and not copied:
        print("\nПереносить нечего.")
        return

    old = {name: target[kind].get(name) for name in changed}
    if changed:
        data = import_data(kind, changed, source, target, route)
        route.write(php(write, {**data, "dry": True}))  # Stops if the target lacks something that is named.
        check_edits(kind, old, route, target, prod_home, over)
    command = [Path(sys.argv[0]).name, *(name if re.fullmatch(r"[\w./%-]+", name) else f"'{name}'" for name in names), *([f"--over-{'local' if pull else 'prod'}"] if over else [])]
    sums = route.fingerprints(copied) if copied else ""
    if not confirm([changed, old, copied, sums], code, " ".join(command), route.target):
        return

    backup = backup_folder("local" if pull else "prod")
    (backup / f"{what}.json").write_text(json.dumps({"kind": kind, "site": route.target, "values": old}, ensure_ascii=False, indent=1))
    route.keep_replaced(backup, copied)
    print(f"\nПрежняя версия, {route.target}: {backup.relative_to(ROOT)}/{what}.json")
    if copied:
        route.rsync(["-lcR"], list(copied))
    if changed:
        result = route.write(php(write, {**data, "dry": False}))
        result == "ok" or print(f"Внимание: {result}")
    after = route.write(php(read, {}))
    saved = {name: after[kind].get(name) for name in changed}
    remember(kind, saved, target["home"], prod_home, restored)
    left = [name for name, value in changed.items() if saved[name] != value]
    print("ОСТАЛИСЬ ОТЛИЧИЯ, показать их повторным запуском: " + ", ".join(left) if left else "Перенесено, отличий нет.")
    pull or route.prod.clear_page_cache()
    for url in [after["info"][name]["url"] for name in changed if after["page"][name]["status"] == "publish"] if kind == "page" else [target["home"]]:
        check_site(url)
