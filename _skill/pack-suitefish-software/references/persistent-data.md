# User data that survives updates

## What Suitefish does with the folder

Installed software is in `<Suitefish>/sf-apps/<number>/`, for example `sf-apps/100000/`. That folder is the content of your module folder, so `version.php` is directly inside.

| | What happens to the files |
|----|----|
| **Install** | The package is unpacked into a new folder with the next free number. |
| **Start** | The start file is opened. The current folder is the folder of the start file. |
| **Update** | The package becomes the new folder. `__Config`, `__Persistent` and `__Output` of the user are put in, **and those of the package are thrown away.** Other files next to `version.php` stay if the package has no file with that name. **Everything else is deleted**, also what the program saved in folders of its own. |
| **Delete** | The whole folder is deleted for good, **with** `__Config`, `__Persistent` and `__Output`. It is not in the recycle bin. |

An update is all or nothing: if it fails, the old version is back. It cannot run while the software is open.

All versions of Suitefish keep these three folders. What versions up to 1.0.1 lose are only the **other** folders of the package, see "Own folders" in [module-format.md](module-format.md).

What follows from this:

1. **Only these three folders are safe**, only next to `version.php`, and only spelled exactly `__Config`, `__Persistent`, `__Output`. `bin/__Config` and `__config` are not safe with every version of Suitefish.
2. **Files you ship in these folders reach only new users.** Everyone else keeps the old folder without your new file. So ship them empty, and let the program create what it needs.
3. **Changes to files that you ship are lost.** If `settings.ini` next to the program is part of the package, every update resets it.
4. **Old files next to the program can stay.** If a new version has no `old.dll` any more, it is still there after an update. The program must not load whatever it finds in its folder.
5. **The number and the path are not fixed.** The user can move the Suitefish folder to another place or PC, and can have the software twice. Never save absolute paths into the own folder. Save them relative to it.
6. **There is no uninstaller.** Nothing of yours runs when the software is deleted.

## What belongs where

| Data | Place |
|----|----|
| Settings, key bindings, themes, server addresses | `__Config` |
| Databases, profiles, sessions, history, license keys | `__Persistent` |
| Backups the program makes of its own data | `__Persistent/backup`, only the last few |
| Logs that help with problems | `__Persistent/logs`, with a limit in size |
| Exports, reports, downloads, pictures: what the user wants to have | `__Output`, or a place the user chooses |
| Cache that can be made again | `%TEMP%`, or a folder of its own. It is lost with an update, and that is right. |
| Defaults | inside the program, or in a file next to it such as `settings.default.ini` |
| Documents of the user | where the user saves them, never in the software's folder without asking |

Use these folders also if the software has always used `%APPDATA%`? Not necessarily. Data in `%APPDATA%` survives updates as well, and even the deletion of the software. Keep it if the software is not yours or if users already have data there. Use the three folders for new software: then everything is in one place, moves with the Suitefish folder and leaves nothing behind.

## What the program has to do at every start

```
1. home   = folder of my own program file        (not the current folder)
2. create home/__Config, __Persistent, __Output  if missing
3. settings = built-in defaults
4. if __Config/settings.json exists: read it, its values win over the defaults
      - not readable? rename it to settings.damaged.json, go on with the defaults, tell the user
      - written by an older version? convert it (see "New versions")
5. open the data in __Persistent
```

**Saving:** write to a new file in the same folder, then rename it over the old one. If the PC loses power, either the old or the new file is there, never half of one. A file that only grows, such as a log or a list with one entry per line, is better appended to.

**Closing:** close databases and files, end child processes. A program that stays in the tray needs a visible "Exit". As long as anything from the folder is open, Suitefish cannot update the software.

**Deleting:** because deleting the software deletes its data, offer an export for data that is hard to replace, and say so in the README.

**Secrets of the user:** the folders are normal files. Everyone who copies the Suitefish folder has them. Encrypt passwords and tokens: with a master password if the data has to move to other PCs, or with DPAPI of Windows (`ProtectedData`, current user) if not. Then they cannot be read on another PC or by another user, so the program must be able to ask for them again.

## How to find the own folder

| Technology | Folder of the program | Attention |
|----|----|----|
| .NET 6 or newer | `Path.GetDirectoryName(Environment.ProcessPath)` | Works for single-file programs, too. Started with `dotnet mytool.dll` it is the folder of .NET. |
| .NET Framework | `AppDomain.CurrentDomain.BaseDirectory` | |
| Python (PyInstaller) | `Path(sys.executable).parent` if `getattr(sys, "frozen", False)`, else `Path(__file__).parent` | `sys._MEIPASS` is a temporary folder that is deleted at the end |
| Electron | `path.dirname(process.execPath)` | The "portable" target of electron-builder runs from a temporary folder. Use the target `dir` or `zip`. |
| Java | `System.getProperty("jpackage.app-path")` with jpackage, or hand it over in the start file | |
| Go / Rust | `os.Executable()` / `std::env::current_exe()` | |
| C, C++ | `GetModuleFileNameW` | Use a buffer that is large enough for long paths |
| PowerShell | `$PSScriptRoot` | |
| Batch | `%~dp0` | Ends with a backslash. As the last thing in quotes write `"%~dp0."`, because `\"` breaks the parameter for many programs. |
| AutoHotkey / AutoIt | `A_ScriptDir` / `@ScriptDir` | |

If the program is in a folder of its own (`app/mytool.exe`), the three folders are **one level higher**, next to `version.php`. Look for `version.php` going up from the program, so it works during development, too.

### Settings systems that save somewhere else

- **.NET `Properties.Settings`** saves to `%LOCALAPPDATA%` in a folder whose name contains the path and the version of the program. After an update the settings look lost. Use your own file in `__Config`.
- **WebView2** creates `<program>.exe.WebView2` next to the program, which an update deletes, with all cookies and sign-ins. Set the user data folder to `__Persistent/webview`.
- **Electron**: call `app.setPath("userData", path.join(home, "__Persistent", "profile"))` before the app is ready.
- **SQLite**: the files `-wal` and `-shm` next to the database belong to it. Keep the database in a folder of the program, never single files of it.
- **Registry**: survives updates, but stays behind when the software is deleted. Avoid it.

## Example (C#)

```csharp
static class Data
{
    static readonly string Home = Path.GetDirectoryName(Environment.ProcessPath)!;
    static string Folder(string name) => Directory.CreateDirectory(Path.Combine(Home, name)).FullName;

    public static string Database => Path.Combine(Folder("__Persistent"), "data.db");
    static string SettingsFile => Path.Combine(Folder("__Config"), "settings.json");

    public static Settings Load()
    {
        if (!File.Exists(SettingsFile)) return new Settings();        // the defaults are in the class
        try
        {
            // Values that are missing in the file keep their default.
            return JsonSerializer.Deserialize<Settings>(File.ReadAllText(SettingsFile)) ?? new Settings();
        }
        catch (JsonException)
        {
            File.Move(SettingsFile, SettingsFile + ".damaged", true); // do not lose it, do not crash
            return new Settings();
        }
    }

    public static void Save(Settings settings)
    {
        string part = SettingsFile + ".new";
        File.WriteAllText(part, JsonSerializer.Serialize(settings));
        File.Move(part, SettingsFile, true);
    }
}
```

## Example (Python)

```python
import json, os, sys
from pathlib import Path

HOME = Path(sys.executable if getattr(sys, "frozen", False) else __file__).resolve().parent
CONFIG, DATA, OUTPUT = (HOME / name for name in ("__Config", "__Persistent", "__Output"))
for folder in (CONFIG, DATA, OUTPUT):
    folder.mkdir(exist_ok=True)

DEFAULTS = {"schema": 1, "language": "en", "autosave": True}

def load():
    file = CONFIG / "settings.json"
    try:
        return {**DEFAULTS, **json.loads(file.read_text(encoding="utf-8"))}
    except FileNotFoundError:
        return dict(DEFAULTS)
    except (ValueError, TypeError):
        os.replace(file, CONFIG / "settings.damaged.json")
        return dict(DEFAULTS)

def save(settings):
    part = CONFIG / "settings.json.new"
    part.write_text(json.dumps(settings, indent=2), encoding="utf-8")
    os.replace(part, CONFIG / "settings.json")
```

`template/xxxexample/start.cmd` shows the same as a batch file.

## Software that you cannot change

Look for one of these, in this order. Test it with `scripts/try_update.py`, do not trust the documentation alone.

1. **A parameter for the data folder.** Then the start file is a small `start.cmd` next to the program:

   ```bat
   @echo off
   if not exist "%~dp0__Persistent\" mkdir "%~dp0__Persistent"
   start "" "%~dp0tool.exe" --data-dir "%~dp0__Persistent"
   ```

   Browsers and Electron programs usually know `--user-data-dir`, Firefox and its relatives `-profile`.
2. **An environment variable**, set in the same `start.cmd`. For many programs this also works with `set "APPDATA=%~dp0__Persistent\AppData"` (create the folder first). It does not work for programs that ask Windows directly for the folder.
3. **A setting for the folder.** The program must accept a relative path, or `start.cmd` has to write the file with the current path at every start.
4. **Leave it in `%APPDATA%`.** It survives updates. Write in the README where the data is and that it stays when the software is deleted.

**Careful with a "portable mode".** It often saves in a folder such as `data/` next to the program. That folder does not survive an update. Portable mode is only right if the place can be changed to one of the three folders.

**Do not use links** (`mklink`, junctions, symbolic links) to send such a folder to `__Persistent`. A package cannot contain them, they hold an absolute path that is wrong as soon as the Suitefish folder is moved, and every update removes them. If the program then starts without its link, it makes a normal folder, and the next update deletes that one with all its data.

If nothing works, the software cannot be packed safely. Tell the user.

## New versions

Users skip versions. Someone can go from 1.0 directly to 3.0.

- Save a number for the format in every settings file and database, for example `"schema": 2`. In SQLite there is `PRAGMA user_version` for this. No number means the first format. Plain text files do not need one.
- At the start: is the number lower than the one this version knows? Then **copy the file to `__Persistent/backup` first**, convert step by step (1 to 2, 2 to 3), and save it with the new number. For databases do this in one transaction.
- Is the number **higher**? Then a newer version was here before. Do not overwrite anything. Say so and stop, or open the data only for reading.
- Keep values you do not know when you save, instead of dropping them.
- Never remove the conversion from old versions.
- Files directly next to `version.php` that the package does not contain are still there after an update. The new version can move them to one of the three folders.

## When the released version saves in the wrong place

This is the normal case when you repair software that is in the store already. If the old version saves its data in **folders of its own** (`data/`, `config/`), or in a file that the package brings, then **no new version can rescue it**: the update deletes or replaces it before the new version starts for the first time. A release in between does not help either, because it is an update itself.

Do this:

1. Prove it with `scripts/try_update.py`: old release, some data, new release. `DELETED` and `REPLACED` show what everyone will lose.
2. **Tell the user (the publisher) before the release** and let them decide. They may want to warn people first, or to wait.
3. Look for a way to save the data by hand **before** the update: an export that ends up next to `version.php` or outside of the folder, or copying the folders. The Suitefish client opens the folder of a software with "Open folder" (from 1.1.0 on).
4. Let the new version take over what was saved that way, for example folders that were put back, without overwriting newer data. Test exactly these steps.
5. Write the warning and the steps into the first line of `_changes/<version>.php`, because the client shows it in the details before the update, and into the README. Not everyone reads it before clicking, so do not call the data safe.

From this release on the data is in the right place, and later updates keep it.
