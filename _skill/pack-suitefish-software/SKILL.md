---
name: pack-suitefish-software
description: Packs Windows software as a module for the Suitefish store (repositories sf-sw-*, version.php, ZIP in _releases), so that the Suitefish client can install, start and update it without losing user data. Use it to pack, package, release or update software for Suitefish, to create or check a Suitefish software module, to write its version.php, translations or changelog, or when a program loses its settings or data after a Suitefish update.
---

# Pack software for Suitefish

Suitefish is a software store for Windows. A **module** is a ZIP with one folder: the program, a `version.php` that describes it, a picture, translations and a changelog. Someone uploads the ZIP in the web interface of a Suitefish server, and the Suitefish client on the PCs installs, starts, updates and deletes it.

Your result is a tested file `_releases/<identifier>-<version>.zip`.

The scripts and paths below are relative to the folder of this file. Call the scripts with their full path.

**Two things go wrong most often. Read them before you start:**

1. **User data gets lost.** An update replaces the whole folder of the software. Only `__Config`, `__Persistent` and `__Output` survive. A program that saves its data anywhere else in its folder loses it with the first update. Read [references/persistent-data.md](references/persistent-data.md) for every software you pack, also for software that is not yours.
2. **Texts are read, not run.** Suitefish reads `version.php` as plain text with a simple search. PHP that is perfectly valid can still be unreadable for it. Read [references/module-format.md](references/module-format.md) before you write one.

## Rules for you

- Only pack software that the user may distribute. For software of others, read its license first, and tell the user if it forbids this or if you are not sure.
- Never put passwords, keys, tokens, `.env` files, or settings and databases of your own test runs into a package. Everyone can download it.
- Change nothing in the software without need. If it has to be changed so that it keeps user data, say what and why.
- Do not publish, upload, commit or push anything unless the user asks for exactly that. Your work ends with the ZIP.
- Run programs you did not build only if the user is fine with it.

## Steps

### 1. Understand the software

Find out and write down:

- **Start file:** which `.exe`, `.cmd` or `.bat` starts it?
- **What it needs:** a runtime (.NET, Java, Python, VC++), administrator rights, a certain Windows version, internet?
- **What it writes, and where:** search the source for file, folder, database, registry and settings access. Without source, run it in a test folder and compare the files before and after. Look into `%APPDATA%`, `%LOCALAPPDATA%` and `%PROGRAMDATA%`, too.
- **Does it update itself?** This must be switched off, because Suitefish does it. Otherwise both overwrite each other.
- **Does it need an installer?** Then use the portable version. Suitefish copies one folder and deletes one folder. It knows nothing about services, registry entries, drivers or shortcuts, and never removes them.

### 2. Create the module folder

Copy `template/xxxexample` and rename the folder to the identifier. In a repository it looks like this:

```
sf-sw-mytool/                    repository, name without the xxx or _
  xxxmytool/                     the module; the folder is named like the identifier
    version.php                  description, read by Suitefish
    mytool.exe                   the program and everything it needs
    settings.default.ini         defaults, if the program needs any
    preview.jpg                  picture for the store, square, about 500 x 500
    README.md, LICENSE.md
    __Config/                    settings of the user    (only index.php inside)
    __Persistent/                data of the user        (only index.php inside)
    __Output/                    files made for the user (only index.php inside)
    _changes/1.0.0.php           what is new, one file per version
    _lang/en.php, de.php ...     name and description per language
    _licenses/                   licenses of the libraries inside
  _changelogs/1.0.0.html         changelog for GitHub
  _releases/xxxmytool-1.0.0.zip  made by the script
```

If the module exists already, keep its identifier. It is how Suitefish recognizes installed software. With another one, nobody gets the update.

### 3. Put the program in

- Copy a **release build**: no debug files, no source, no test data.
- Best is everything next to `version.php`, without folders of its own. For .NET, publish as one file. It works with folders, too, see "Own folders" in [references/module-format.md](references/module-format.md).
- Either it brings its runtime with it (self-contained), or the description names what the user has to install.
- `start.cmd` and `settings.default.ini` of the template are an example. Delete them if you do not need them.

### 4. Make it keep the user's data

Follow [references/persistent-data.md](references/persistent-data.md). In short:

| Folder | For | Examples |
|----|----|----|
| `__Config` | Settings the user chooses | `settings.json`, key bindings |
| `__Persistent` | Data the program needs to keep | databases, profiles, sessions, licenses |
| `__Output` | Files made for the user | exports, reports, downloads |

- These folders are next to `version.php`, spelled exactly like this.
- The program finds them from **the place of its own file**, never from the current folder, and creates them if they are missing.
- In the package they are **empty** (only `index.php`). Files you ship in there reach nobody who has the software already.
- Defaults come from the program or from a file next to it. The program reads the defaults first, then the settings of the user.
- A new version must be able to read the settings and data of **every** older version.

### 5. Describe it

- `version.php`: all values, see [references/module-format.md](references/module-format.md).
- `_lang/<code>.php`: at least `en` and `de`. Suitefish knows `de en es fr in it ja kr pt ru tr zh`. Attention: `in` is Hindi and `kr` is Korean.
- `_changes/<version>.php`: what is new for the **user**, not a list of commits.
- `preview.jpg`: a real picture or logo of the software, below 8 MB. If there is none, draw a simple one and tell the user, or leave it out: then the store shows its own logo.
- `_changelogs/<version>.html`, next to the module folder: simple HTML for the release on GitHub, for example `<p><strong>New:</strong> Export as PDF.</p>`. Suitefish does not read it.
- `_licenses/`: one file per library that is in the package, with the original text from the library, never from memory. A runtime that you pack along counts, too.

### 6. Check and pack

```
python scripts/pack.py <module folder> [folder for the ZIP]
```

It checks everything a script can check, refuses to pack if something is wrong, makes the ZIP and reads it back. Fix every error. Read every warning and decide: fix it, or be able to tell the user why it is fine. With `--check` it only checks. It never overwrites a ZIP. As long as nobody has got it, you may delete your own ZIP and pack again; after that, raise the version.

Without Python, `tar.exe` of Windows can make the ZIP. Then go through the list at the end of [references/module-format.md](references/module-format.md) yourself:

```
tar -a -c -f _releases\xxxmytool-1.0.0.zip xxxmytool
```

### 7. Test it like a user

Do this for every release. It is the only proof that updates keep the data.

```
python scripts/try_update.py <new test folder> <ZIP of the last release>
```

1. This installs the old version like Suitefish does. Start it, change settings, create data, close it.
2. Call it again with the **new** ZIP. This updates like Suitefish does. `DELETED` and `REPLACED` are files the program has written and every user loses. If the **new** version saves them there, go back to step 4. If only the **old** release did, nothing in the new one can prevent it: read "When the released version saves in the wrong place" in [references/persistent-data.md](references/persistent-data.md) before you go on.
3. Start the new version. Are settings and data still there? Does it start with the number of the new version?
4. Start it from **another current folder**: make an empty folder, go there, and start the program with its full path. The folder must stay empty.
5. Rename the test folder and start it again. It must not depend on its old place.

"Start" in Suitefish opens the start file without parameters. A console program that only prints something and ends closes its window at once, so give it a `start.cmd` that keeps the window open.

For a first release, make a second package with a higher version from a copy of the module for this test, and delete it afterwards. Pack it into another folder than `_releases`. If the ZIP of the last release is gone, build that version again for the test, and never publish this copy.

### 8. Tell the user

- Where the ZIP is, its version and its SHA-256 (the script prints it)
- What you tested and what you could not test
- Every warning that is left, with the reason
- What was changed in the software, and what users have to install first
- The next step: in the admin area of the web interface, open **Windows modules**, choose the ZIP, leave all fields empty and save. For an update, open the entry there and upload the new ZIP. "Deploy now" makes it live for everyone at once.

## A new version of a module that exists

1. Raise `version` in `version.php`, and in the program itself.
2. Copy the new program files. Delete files that are not needed any more.
3. Write `_changes/<new version>.php` and `_changelogs/<new version>.html`. Keep the old ones.
4. Has the form of settings or data changed? Then the program must convert the old ones, see "New versions" in [references/persistent-data.md](references/persistent-data.md).
5. Continue with step 6. Test the update from the last release, and if possible from an older one, too.
