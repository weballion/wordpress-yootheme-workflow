"""Shared code of setup-transfer and the push-… and pull-… commands: config of the site, calls to prod, plan codes, backups."""
import base64
import datetime
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

SKILL = Path(__file__).resolve().parents[2]
LIB = Path(__file__).resolve().parent
# Around the JSON that our PHP prints: other plugins may print warnings before and after it.
MARKS = ("[[transfer:", ":transfer]]")
ROOT = Path.cwd()
CONFIG = ROOT / ".claude/transfer.conf"
STATE = ROOT / ".claude/transfer-state.json"
BACKUPS = ROOT / ".claude/backups"
# One shared connection for all calls, keepalive against hung sessions, no password prompts.
SSH = ["ssh", "-o", "BatchMode=yes", "-o", "ConnectTimeout=15", "-o", "ControlMaster=auto", "-o", "ControlPath=~/.ssh/cm-%C",
       "-o", "ControlPersist=120", "-o", "ServerAliveInterval=15", "-o", "ServerAliveCountMax=4"]


def fail(message):
    """Stop with a message for the user."""
    sys.exit(f"Остановлено: {message}")


def run(cmd, stdin=None):
    """Run a command in the WordPress root and return stdout; stop on failure."""
    r = subprocess.run(cmd, cwd=ROOT, input=stdin, capture_output=True, encoding="utf-8", errors="surrogateescape", timeout=300)
    if r.returncode:
        fail(f"команда не выполнена: {cmd[0]} … (код {r.returncode})\n{r.stderr.strip() or r.stdout.strip()}")
    return r.stdout


def answer(output):
    """JSON that our PHP printed between the marks; anything else in the output is ignored."""
    _, start, rest = output.rpartition(MARKS[0])
    text, end, _ = rest.partition(MARKS[1])
    if not start or not end:
        fail(f"сайт не вернул ожидаемый ответ. Что пришло вместо него:\n{output.strip()[:600] or '(пусто)'}")
    return json.loads(text)


def php_answer(expression):
    """PHP code for "wp eval" that prints a value for answer(). No single quotes: it goes to a shell on prod."""
    return f'echo "{MARKS[0]}", json_encode( {expression} ), "{MARKS[1]}";'


class Prod:
    """The prod site: SSH alias, its folder, the WP-CLI command there and an optional command that clears the page cache."""

    def __init__(self, ssh, root, wp="wp", clear_cache=""):
        if not re.fullmatch(r"[A-Za-z0-9][\w.-]*", ssh):
            fail("имя подключения — это имя Host из ~/.ssh/config")
        if not re.fullmatch(r"/[\w./-]+", root) or ".." in root:
            fail("папка сайта на сервере — полный путь без пробелов")
        self.ssh, self.root, self.wp_command, self.clear_cache = ssh, root.rstrip("/"), wp, clear_cache

    def shell(self, command, stdin=None):
        """Run a shell command in the site folder on prod."""
        return run([*SSH, self.ssh, f"cd {self.root} && {command}"], stdin)

    def wp(self, command, stdin=None):
        """Run a WP-CLI command on prod."""
        return self.shell(f"{self.wp_command} {command}", stdin)

    def rsync(self, options, source, target, files=None):
        """rsync over the same connection; `files` is a list for --files-from. Returns the itemized lines."""
        cmd = ["rsync", "-e", " ".join(SSH), "--itemize-changes", *options]
        if files is not None:
            cmd.append("--files-from=-")
        out = run([*cmd, source, target], None if files is None else "\n".join(files) + "\n")
        # rsync prints some bytes of non-ASCII names as \#ooo (octal).
        raw = re.sub(rb"\\#(\d{3})", lambda m: bytes([int(m[1], 8)]), out.encode("utf-8", "surrogateescape"))
        return raw.decode("utf-8", "surrogateescape").splitlines()

    def path(self, relative=""):
        """rsync address of a path on prod."""
        return f"{self.ssh}:{self.root}/{relative}"

    def clear_page_cache(self):
        """Run the clear command from the config, if there is one."""
        if self.clear_cache:
            print("Кэш страниц:", self.shell(self.clear_cache).strip() or "сброшен")


def config():
    """Prod of this site from .claude/transfer.conf."""
    if not (ROOT / "wp-load.php").is_file():
        fail("запускать из корня WordPress")
    if not CONFIG.is_file():
        fail("перенос не настроен: сначала scripts/setup-transfer")
    return read_config() or fail("transfer.conf повреждён: запустить scripts/setup-transfer")


def read_config():
    """Prod from transfer.conf, None if the file is damaged."""
    lines = [line.split("=", 1) for line in CONFIG.read_text(errors="replace").splitlines() if "=" in line and not line.startswith("#")]
    values = {key.strip().lower(): value.strip() for key, value in lines if value.strip()}
    if not {"ssh", "root"} <= values.keys() <= {"ssh", "root", "wp", "clear_cache"}:
        return None
    try:
        return Prod(**values)
    except SystemExit:  # Prod refuses a wrong connection name or folder.
        return None


def local_wp(command, stdin=None):
    """Run WP-CLI on the local site."""
    return run([str(SKILL / "scripts/wp"), *command], stdin)


def php(files, data):
    """Code of a lib PHP file, or of several joined, with `data` available as $transfer_data."""
    payload = base64.b64encode(json.dumps(data, ensure_ascii=False).encode()).decode()
    marks = f"$transfer_marks = [ '{MARKS[0]}', '{MARKS[1]}' ];"
    return f"<?php $transfer_data = json_decode( base64_decode( '{payload}' ), true ); {marks} ?>\n" + "\n?>\n".join((LIB / file).read_text() for file in files.split())


def readdress(value, old_home, new_home):
    """Copy of a value with one site address replaced by another in all strings: http, https or //, also with slashes escaped."""
    if isinstance(value, dict):
        return {key: readdress(item, old_home, new_home) for key, item in value.items()}
    if isinstance(value, list):
        return [readdress(item, old_home, new_home) for item in value]
    if not isinstance(value, str):
        return value
    slash = r"(?P=esc)/"
    old = slash.join(map(re.escape, old_home.partition("://")[2].split("/")))
    pattern = rf"(?P<scheme>https?:|(?<![:\w\\/]))(?P<esc>\\*)/{slash}{old}(?![\w-]|:\d|\.\w)"

    def address(match):
        return (new_home if match["scheme"] else "//" + new_home.partition("://")[2]).replace("/", match["esc"] + "/")

    return re.sub(pattern, address, value, flags=re.I)


def address_left(text, old_home, new_home):
    """Places where the old address is still named, with some text around; e-mails do not count."""
    old, new = (home.partition("://")[2] for home in (old_home, new_home))
    if old.partition("/")[0] != new.partition("/")[0]:
        old, new = old.partition("/")[0], new.partition("/")[0]
    text = re.sub(re.escape(new), "…", text, flags=re.I)
    return [text[max(0, m.start() - 40):m.end() + 40].replace("\n", " ")
            for m in re.finditer(rf"(?:(?<![\w@-])|(?<=%2F)){re.escape(old)}(?![\w-]|\.\w)", text, re.I)]


def digest(value):
    """Short fingerprint of any JSON value."""
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=False).encode()).hexdigest()[:10]


def arguments(usage):
    """Command line: (names, plan code after --apply or None, whether replacing newer edits is allowed)."""
    names, code, over = [], None, False
    args = iter(sys.argv[1:])
    for arg in args:
        if arg == "--apply":
            code = next(args, "")
        elif arg in ("--over-prod", "--over-local"):
            over = True
        elif arg.startswith("-"):
            sys.exit(usage)
        else:
            names.append(arg)
    return names, code, over


def confirm(plan, code, command, where="на проде"):
    """True when `code` belongs to this very plan. Without a code show it, with another one stop: something has changed."""
    expected = digest(plan)
    if code is None:
        print(f"\n{where.capitalize()} ничего не изменено. После согласия: {command} --apply {expected}")
        return False
    if code != expected:
        fail("код не подходит: после показа отличий что-то изменилось здесь или на проде. Показать отличия заново.")
    return True


def backup_folder(site="prod"):
    """New folder for the version of a site that is about to be replaced; never gets into git."""
    folder = BACKUPS / f"{site}-{datetime.datetime.now():%Y%m%d-%H%M%S}"
    folder.mkdir(parents=True)
    (BACKUPS / ".gitignore").write_text("*\n")
    return folder


def check_site(url):
    """Open a page as a guest and print the result."""
    r = subprocess.run(["curl", "-sL", "-m", "40", "-H", "Accept: text/html", "-w", "\n%{http_code}", url], capture_output=True, text=True)
    body, _, status = r.stdout.rpartition("\n")
    broken = re.search(r"Fatal error|critical error|критическая ошибка", body, re.I)
    print(f"Проверка {url}: {status or 'нет ответа'}{', НА СТРАНИЦЕ ОШИБКА PHP' if broken else ''}")
