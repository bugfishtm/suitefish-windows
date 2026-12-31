#!/usr/bin/env python3
"""Checks a Suitefish software module and packs it into the ZIP for the store.

    python pack.py <module folder> [folder for the ZIP]     check, then pack
    python pack.py <module folder> --check                  only check

The module folder is the folder with version.php in it. Its name must be the
identifier ("rname"). The ZIP is called <identifier>-<version>.zip and goes to
"_releases" next to the module folder, if no other folder is given.

Errors stop the packing. Warnings do not, but read every one of them.
Needs Python 3.8 or newer and nothing else. The module is only read, never run.
"""
import hashlib
import os
import re
import struct
import sys
import zipfile

KEPT = ("__Config", "__Persistent", "__Output")
INFO = ("_changes", "_lang", "_licenses")
LANGS = ("de", "en", "es", "fr", "in", "it", "ja", "kr", "pt", "ru", "tr", "zh")
PICTURES = (("preview.jpg", b"\xff\xd8\xff"), ("preview.jpeg", b"\xff\xd8\xff"), ("preview.png", b"\x89PNG"))
STARTABLE = (".exe", ".cmd", ".bat")
STRING = r'"(?:[^"\\]|\\.)*"|\'(?:[^\'\\]|\\.)*\''
# How Suitefish before 1.1.0 reads version.php. What this finds, every version finds.
OLDEST = re.compile(r'\$x\[\s*"([^"]+)"\s*\]\s*=\s*(?:"|\')(.*?)(?:"|\');')
NEWEST = re.compile(r'\$x\[\s*["\']([^"\'\]]+)["\']\s*\]\s*=\s*(' + STRING + r')\s*;', re.S)

errors, warnings = [], []


def main():
    args = [a for a in sys.argv[1:] if a != "--check"]
    only_check = "--check" in sys.argv[1:]
    if not 1 <= len(args) <= 2 or any(a.startswith("-") for a in args):
        print(__doc__)
        return 2
    module = os.path.abspath(args[0])
    if not os.path.isfile(os.path.join(module, "version.php")):
        print("ERROR  There is no version.php in " + module)
        return 1
    out = os.path.abspath(args[1]) if len(args) > 1 else os.path.join(os.path.dirname(module), "_releases")

    files, folders = list_files(module)
    values = check_version_php(module)
    check_start_file(files, values)
    check_kept_folders(module, files, folders)
    check_names(files + folders)
    check_content(module, files)
    check_store_texts(module, files, values)
    check_programs(module, files, values)
    target = os.path.join(out, "{}-{}.zip".format(values.get("rname", ""), values.get("version", "")))
    check_older_releases(out, values, target)

    for text in errors:
        print("ERROR  " + text)
    for text in warnings:
        print("WARN   " + text)
    if errors:
        print("\nNot packed: {} error(s), {} warning(s).".format(len(errors), len(warnings)))
        return 1
    if only_check:
        print("\nReady to pack: 0 errors, {} warning(s).".format(len(warnings)))
    else:
        pack(module, files, folders, target)
    print("\nThis script cannot see where the program saves settings and data. Only an update test shows that: try_update.py")
    return 0


def list_files(module):
    """Relative paths with "/". Links are refused, because a ZIP cannot carry them safely."""
    files, folders = [], []
    for path, dirs, names in os.walk(module):
        dirs.sort()
        for name in dirs + sorted(names):
            full = os.path.join(path, name)
            relative = os.path.relpath(full, module).replace("\\", "/")
            if is_link(full):
                error("Links are not allowed in a module: " + relative)
            elif name in dirs:
                folders.append(relative)
            else:
                files.append(relative)
        dirs[:] = [d for d in dirs if not is_link(os.path.join(path, d))]
    return files, folders


def is_link(path):
    # 0x400 is a "reparse point": symbolic links and junctions of Windows.
    return os.path.islink(path) or bool(getattr(os.lstat(path), "st_file_attributes", 0) & 0x400)


def check_version_php(module):
    raw = read(module, "version.php")
    if raw.startswith(b"\xef\xbb\xbf"):
        error("version.php starts with a BOM. Save it as UTF-8 without BOM.")
    try:
        text = raw.decode("utf-8-sig").replace("\r\n", "\n")
    except UnicodeDecodeError:
        error("version.php is not UTF-8.")
        text = raw.decode("cp1252", "replace")
    # Suitefish does not know comments, so a line in a comment counts like any other.
    for key, value in OLDEST.findall(text):
        if value != dict(OLDEST.findall(without_comments(text))).get(key):
            error('version.php: $x["{}"] = "{}" is in a comment or written twice, but Suitefish reads it. Remove it.'.format(key, value))
    text = without_comments(text)
    values = dict(OLDEST.findall(text))
    whole = dict(NEWEST.findall(text))
    for key in [k for k in values if k not in whole]:
        error('version.php: "{}" must be one text in quotes, not several put together.'.format(key))
        del values[key]
    for key, quoted in whole.items():
        plain = unquote(quoted)
        if values.get(key) != plain:
            values[key] = plain
            warn('version.php: "{}" is written in a way that Suitefish before 1.1.0 cannot read. Use $x["{}"] = "text"; '
                 "on one line, without \\ and without quotes inside the text.".format(key, key))
    values = {k: v.strip() for k, v in values.items()}

    for key in ("rname", "version", "name", "description", "software_executable"):
        if not values.get(key):
            error('version.php: "{}" is missing or empty.'.format(key))
    for key in ("author", "license"):
        if not values.get(key):
            warn('version.php: "{}" is empty. The store shows it.'.format(key))
        elif "/" in values[key]:
            warn('version.php: "{}" contains a slash. Suitefish before 1.1.0 cuts the text there.'.format(key))
    kind = re.search(r'\$x\[\s*["\']type["\']\s*\]\s*=\s*["\']?(\d+)', text)
    if not kind or kind.group(1) != "4":
        error('version.php: "type" must be 4 (Windows). The web interface refuses other types.')

    ident = values.get("rname", "")
    if ident and (not re.match(r"^[A-Za-z0-9_][A-Za-z0-9_-]{1,63}\Z", ident) or re.match(r"^(con|prn|aux|nul|com\d|lpt\d)\Z", ident, re.I)):
        error('The identifier "{}" needs 2 to 64 letters, digits, - or _.'.format(ident))
    elif ident and ident != os.path.basename(module):
        error('The folder is called "{}", but the identifier (rname) is "{}". Both must be exactly the same.'.format(os.path.basename(module), ident))
    if ident.startswith("_"):
        warn('Identifiers that start with "_" are reserved for official Suitefish modules.')
    version = values.get("version", "")
    if version and not re.match(r"^\d{1,9}(\.\d{1,9}){1,3}\Z", version):
        error('The version "{}" needs 2 to 4 numbers with dots, for example 1.2.0.'.format(version))
    return values


def check_start_file(files, values):
    start = values.get("software_executable", "")
    if not start:
        return
    if start not in files:
        same = [f for f in files if f.lower() == start.lower().replace("\\", "/")]
        error('The start file "{}" is not in the module.{}'.format(start, ' Write it as "{}".'.format(same[0]) if same else ""))
    elif not start.lower().endswith(STARTABLE):
        warn('The start file "{}" is not an .exe, .cmd or .bat. Test that it opens on a PC without your tools.'.format(start))
    if "/" in start:
        warn("The start file is in a subfolder. Suitefish before 1.1.0 can only start files next to version.php; "
             "the web interface adds a launcher for it, unless that is switched off.")


def check_kept_folders(module, files, folders):
    """The most important check: what is in these folders is user data, and stays forever."""
    for name in KEPT:
        for relative in files + folders:
            parts = relative.split("/")
            for depth, part in enumerate(parts):
                if part.lower() == name.lower() and (depth > 0 or part != name):
                    error('"{}": only a folder that is called exactly "{}" and is next to version.php is kept by updates.'.format(
                        "/".join(parts[:depth + 1]), name))
                    break
        shipped = [f for f in files if f.startswith(name + "/") and f != name + "/index.php"]
        if shipped:
            error("{} must be empty in a package, but contains {}. An update keeps the folder of the user and drops yours, so these files "
                  "never reach anyone who has the software already. Ship defaults elsewhere and let the program create the file.".format(
                      name, ", ".join(shipped[:4]) + (" ..." if len(shipped) > 4 else "")))
        if name not in folders:
            warn("{} is missing. That is fine if the software creates the folder itself when it needs it.".format(name))
    errors[:] = list(dict.fromkeys(errors))  # one message per folder, not per file


def check_names(paths):
    seen = {}
    for path in paths:
        if re.search(r'[\x00-\x1f<>:"|?*\\]|(^|/)[^/]*[. ](/|$)|(^|/)(con|prn|aux|nul|com\d|lpt\d)(\.[^/]*)?(/|$)', path, re.I):
            error("Windows cannot create a file with this name: " + repr(path))
        if path.lower() in seen:
            error("Two names differ only in upper and lower case: {} and {}".format(seen[path.lower()], path))
        seen[path.lower()] = path
        if len(path) > 150:
            warn("Very long path ({} characters), some programs fail with it: {}".format(len(path), path))
        elif not path.isascii():
            warn("Use only plain letters in file names: " + path)
    if len(paths) > 100000:
        error("More than 100,000 files. The web interface refuses that.")


def check_content(module, files):
    """Things that do not belong into a public package."""
    secret = re.compile(r"(^|/)(\.env(\..*)?|id_(rsa|dsa|ecdsa|ed25519)|.*\.(pfx|p12|pem|key|kdbx|snk)|credentials.*|secrets?\..*|.*\.pubxml\.user)$", re.I)
    waste = re.compile(r"(^|/)(\.git|\.vs|\.svn|\.idea|node_modules/\.cache|__pycache__|obj)/|(^|/)(thumbs\.db|desktop\.ini|\.ds_store)$|\.(pdb|ilk|map|log|bak|tmp)$", re.I)
    data = re.compile(r"\.(db|sqlite3?|mdb)(-wal|-shm)?$|(^|/)(settings|config|user)\.(json|ini|xml)$", re.I)
    for text, pattern in (("Looks like a secret. Everyone can download a package", secret),
                          ("Not needed to run the software (debug files can also contain names of your PC)", waste),
                          ("Looks like settings or data of your own test run. If it is a default, it is overwritten by every update", data)):
        found = [f for f in files if pattern.search(f) and f.split("/")[0] not in INFO]
        if found:
            warn("{}: {}{}".format(text, ", ".join(found[:5]), " ..." if len(found) > 5 else ""))
    if any(f.lower().endswith(".msi") or re.search(r"(^|/)(setup|install(er)?)[^/]*\.exe$", f, re.I) for f in files):
        warn("Contains an installer. Suitefish cannot update or remove what an installer puts elsewhere. Pack the portable version instead.")


def check_store_texts(module, files, values):
    picture = next(((n, magic) for n, magic in PICTURES if n in files), None)
    if not picture:
        warn("preview.jpg is missing. The store shows a logo instead.")
    else:
        head = read(module, picture[0])
        if not head.startswith(picture[1]):
            error("{} is not a real {} file.".format(picture[0], picture[0].split(".")[1].upper()))
        if len(head) > 8 << 20:
            error(picture[0] + " is larger than 8 MB.")
    changes = "_changes/{}.php".format(values.get("version", ""))
    if changes not in files:
        warn(changes + ' is missing, so the store shows no "What is new".')
    elif not re.search(r'\$x\[\s*["\']rows["\']\s*\]\s*\[[^\n=;]*\]\s*=\s*(' + STRING + r')\s*;', read(module, changes).decode("utf-8", "replace")):
        warn(changes + ' contains no line like $x["rows"][] = "text";')
    for file in files:
        code = re.match(r"^_lang/([^/]+)\.php$", file)
        if not code or code.group(1) == "index":
            continue
        if code.group(1) not in LANGS:
            warn("{} is ignored. Known languages: {} (in = Hindi, kr = Korean).".format(file, ", ".join(LANGS)))
        text = read(module, file).decode("utf-8", "replace")
        for key in ("store_version_name", "store_version_description"):
            if not re.search(r"^[ \t]*" + key + r"[ \t]*=[ \t]*\S", text, re.M):
                warn("{} has no line {}=...".format(file, key))
    template = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "template", "xxxexample", "preview.jpg")
    if "preview.jpg" in files and os.path.isfile(template) and read(module, "preview.jpg") == read("", template):
        warn("preview.jpg is still the picture of the template.")
    for file in files:
        if file.lower().endswith((".php", ".md", ".lic")) and b"REPLACE-ME" in read(module, file):
            error(file + " still contains REPLACE-ME from the template.")
    if not any(f.lower().startswith("license") for f in files):
        warn("LICENSE.md is missing.")
    if "_licenses/example.lic" in files:
        warn("_licenses/example.lic is only the example of the template. Delete it, or replace it with real licenses.")


def check_programs(module, files, values):
    start = values.get("software_executable", "")
    if start in files and start.lower().endswith(".exe"):
        data = read(module, start)
        if not data.startswith(b"MZ"):
            error("{} is not a Windows program.".format(start))
            return
        at = struct.unpack_from("<I", data, 60)[0] if len(data) > 64 else 0
        if data[at:at + 4] == b"PE\0\0" and struct.unpack_from("<H", data, at + 4)[0] == 0xAA64:
            warn("{} is a program for ARM. It does not start on normal PCs.".format(start))
        found = re.search(r"\s*(\d+(?:\.\d+){1,3})", data.partition("FileVersion".encode("utf-16-le"))[2][:120].decode("utf-16-le", "ignore").replace("\0", ""))
        if found and numbers(found.group(1)) != numbers(values.get("version", "")):
            warn("{} says it is version {}, but version.php says {}. Suitefish only uses version.php.".format(start, found.group(1), values.get("version", "")))
    others = sorted({f.split("/")[0] for f in files if "/" in f} - set(KEPT) - set(INFO))
    if others:
        warn("The software has its own folders: {}. An update replaces them completely, so the program must not save anything there. "
             "The web interface adds a launcher for old clients (see references/module-format.md).".format(", ".join(others[:8])))


def check_older_releases(out, values, target):
    version = values.get("version", "")
    pattern = re.compile("^" + re.escape(values.get("rname", "")) + r"-(\d+(?:\.\d+){1,3})\.zip$", re.I)
    older = [m.group(1) for m in map(pattern.match, os.listdir(out) if os.path.isdir(out) else []) if m]
    newest = max(older, key=numbers, default="")
    if os.path.exists(target):
        error("{} exists already. If anyone has it already, raise the version: a released version must never change.".format(target))
    elif newest and version and numbers(version) <= numbers(newest):
        error("Version {} is not higher than {}, which is already packed. Nobody would get this update.".format(version, newest))


def pack(module, files, folders, target):
    top = os.path.basename(module) + "/"
    os.makedirs(os.path.dirname(target), exist_ok=True)
    part = target + ".part"
    try:
        with zipfile.ZipFile(part, "w", zipfile.ZIP_DEFLATED, compresslevel=9, strict_timestamps=False) as archive:
            archive.writestr(zipfile.ZipInfo(top), b"")
            for folder in folders:
                archive.writestr(zipfile.ZipInfo(top + folder + "/"), b"")
            for file in files:
                archive.write(os.path.join(module, file), top + file)
        # Read everything back, so that a damaged package is noticed here and not by the users.
        with zipfile.ZipFile(part) as archive:
            for file in files:
                if archive.read(top + file) != read(module, file):
                    raise SystemExit("ERROR  The ZIP does not contain what is on the disk: " + file)
        os.rename(part, target)
    finally:
        if os.path.exists(part):
            os.remove(part)
    with open(target, "rb") as ready:
        checksum = hashlib.sha256(ready.read()).hexdigest()
    print("\nPacked:   {}\nFiles:    {}\nSize:     {:,} bytes\nSHA-256:  {}\nWarnings: {}".format(
        target, len(files), os.path.getsize(target), checksum, len(warnings)))


def without_comments(php):
    """Example lines in comments must not count. Texts in quotes stay as they are."""
    return re.sub(STRING + r"|/\*.*?\*/|(?://|#)[^\n]*", lambda m: m.group() if m.group()[0] in "\"'" else " ", php, flags=re.S)


def unquote(quoted):
    if quoted[0] == "'":
        return re.sub(r"\\([\\'])", r"\1", quoted[1:-1])
    return re.sub(r'\\(["\\$nrt])', lambda m: {"n": "\n", "r": "", "t": " "}.get(m.group(1), m.group(1)), quoted[1:-1])


def numbers(version):
    parts = [int(n) for n in re.findall(r"\d+", version)[:4]]
    return parts + [0] * (4 - len(parts))


def read(module, file):
    with open(os.path.join(module, file), "rb") as f:
        return f.read()


def error(text):
    errors.append(text)


def warn(text):
    warnings.append(text)


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.exit(main())
