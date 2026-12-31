#!/usr/bin/env python3
"""Does with a package what the Suitefish client does, to test it without the client.

    python try_update.py <test folder> <package.zip>

The test folder must be empty or not exist yet; afterwards it belongs to this
script. The first call installs the package into <test folder>/sf-apps/100000.
Every further call updates that installation with the same rules as Suitefish:

  - the whole folder of the software is replaced
  - __Config, __Persistent and __Output of the user stay, those of the package are dropped
  - other files next to version.php stay, if the new package does not bring them
  - everything else is gone, also what the program saved in folders of its own

So: install the old version, start it, change settings, create data, close it,
update to the new version, start it again, and see if everything is still there.

An update prints what happened to every file that the program or the user has
written: "kept", "DELETED", or "REPLACED" by a file of the package.
Exit code: 0 = nothing was lost, 3 = updated, but files were lost, 1 or 2 = error.
"""
import hashlib
import json
import os
import re
import shutil
import sys
import zipfile

KEPT = ("__config", "__persistent", "__output")
WORK = "try-update-work"
RECORD = "try-update.json"  # what the package brought, to tell it from what was written later


def main():
    if len(sys.argv) != 3:
        print(__doc__)
        return 2
    test, package = map(os.path.abspath, sys.argv[1:])
    app, work, record = (os.path.join(test, *parts) for parts in (("sf-apps", "100000"), (WORK,), (RECORD,)))
    if os.path.exists(test) and (not os.path.isdir(test) or os.listdir(test) and not os.path.isfile(record)):
        print("ERROR  Use an empty folder for the test: " + test)
        return 1
    with zipfile.ZipFile(package) as archive:
        tops = {name.replace("\\", "/").split("/")[0] for name in archive.namelist()}
        if len(tops) != 1:
            print("ERROR  The package must contain exactly one folder, but contains: " + ", ".join(sorted(tops)))
            return 1
        os.makedirs(test, exist_ok=True)
        if not os.path.exists(record):
            save(record, {})
        if os.path.exists(os.path.join(work, "old")):
            print("ERROR  The last update was interrupted. Use a new test folder.")
            return 1
        if os.path.exists(work):
            shutil.rmtree(work)
        archive.extractall(os.path.join(work, "files"))
    new = os.path.join(work, "files", tops.pop())
    if not os.path.isfile(os.path.join(new, "version.php")):
        print("ERROR  There is no version.php in the folder of the package.")
        return 1
    brought = checksums(new)

    if not os.path.exists(app):
        os.makedirs(os.path.dirname(app), exist_ok=True)
        os.rename(new, app)
        save(record, brought)
        shutil.rmtree(work)
        print("Installed version {} in {}".format(version(app), app))
        return 0

    with open(record, encoding="utf-8") as file:
        before = json.load(file)
    present = checksums(app)
    written = {name for name, checksum in present.items() if before.get(name) != checksum}
    old_version, old = version(app), os.path.join(work, "old")
    try:
        os.rename(app, old)
    except OSError:
        print("ERROR  The software is still running, or one of its files or folders is open. Suitefish could not update it now.")
        return 1
    for name in os.listdir(old):
        source, target = os.path.join(old, name), os.path.join(new, name)
        if os.path.isdir(source):
            if name.lower() in KEPT:
                if os.path.exists(target):
                    shutil.rmtree(target)
                os.rename(source, target)
        elif not os.path.exists(target):
            os.rename(source, target)
    os.rename(new, app)

    after, lost = checksums(app), 0
    for name in sorted(written):
        if after.get(name) == present[name]:
            print("kept      " + name)
        else:
            lost += 1
            print(("REPLACED  " if name in after else "DELETED   ") + name)
    # Old files of the package that are still there are not from the user.
    save(record, {**{n: c for n, c in before.items() if after.get(n) == c}, **brought})
    shutil.rmtree(work)
    print("Updated from version {} to {} in {}".format(old_version, version(app), app))
    if lost:
        print("LOST: {} file(s) that the program or the user has written. Every user loses them with this update.".format(lost))
    return 3 if lost else 0


def checksums(folder):
    found = {}
    for path, _, files in os.walk(folder):
        for file in files:
            full = os.path.join(path, file)
            with open(full, "rb") as data:
                found[os.path.relpath(full, folder).replace("\\", "/")] = hashlib.sha256(data.read()).hexdigest()
    return found


def save(file, content):
    with open(file, "w", encoding="utf-8") as out:
        json.dump(content, out, indent=1)


def version(folder):
    with open(os.path.join(folder, "version.php"), encoding="utf-8", errors="replace") as file:
        found = re.findall(r'\$x\[\s*["\']version["\']\s*\]\s*=\s*["\']([^"\']*)["\']', file.read())
    return found[-1] if found else "?"


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    sys.exit(main())
