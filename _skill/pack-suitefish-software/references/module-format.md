# The module format

## The ZIP

- Exactly **one folder** at the top, named exactly like `rname`, with `version.php` directly inside. Never the files without the folder, never a folder around it.
- Name of the ZIP: `<rname>-<version>.zip`.
- Slashes `/` in the names, no password, no links.
- No names that Windows cannot create: `< > : " | ? *`, a dot or space at the end, `con`, `nul`, `com1` and so on. No two names that differ only in upper and lower case. Suitefish refuses the whole package because of one such name.
- Paths below 150 characters, better plain English letters.
- No more than 100,000 files. The server has a limit for the size (2 GB unless it was changed).

If the web interface gets a proper module, it delivers it exactly as uploaded, and the clients compare the SHA-256.

## version.php

Suitefish and the web interface **search the text** of this file. They never run it. What counts is this form:

```php
$x["name"] = "My Tool";
```

| Works | Does not work |
|----|----|
| Everything on one line | A text over several lines (only from Suitefish 1.1.0 on) |
| Double quotes around the text | Single quotes around the **key** (only from 1.1.0 on) |
| `'` inside the text | `\"` inside the text, a backslash |
| Umlauts and other letters, as UTF-8 without BOM | Texts put together: `"My " . "Tool"`, variables, functions, `<<<` |
| `<br>` and `<li>` in the description | Any other HTML |
| | An example line in a comment. Comments are read as well! |

| Key | Needed | Meaning |
|----|----|----|
| `rname` | yes | The identifier. 2 to 64 letters, digits, `-`, `_`; keep it below 16. Same as the folder. **Never change it.** Starts with `xxx` if it is not registered with Suitefish. A leading `_` is only for official modules. |
| `version` | yes | 2 to 4 numbers with dots: `1.2.0`. Compared as numbers, so 1.10 is higher than 1.9, and 1.2 is the same as 1.2.0. No `v`, no `-beta`. |
| `name` | yes | Name in the store |
| `description` | yes | One or two sentences: what it does, for whom, what it needs. The first 100 characters are the most important ones, the store shows only the beginning. |
| `type` | yes | `4`, a number without quotes. Other types are for the CMS or Android and are refused. |
| `software_executable` | yes | The start file, relative to `version.php`, without `./`. Upper and lower case as on the disk. Without parameters: if you need some, use a `start.cmd`. |
| `author` | better | Shown in the store. No `/` in it. |
| `license` | better | For example `gplv3`, `mit`. No `/` in it. |
| `website`, `documentation`, `github`, `video` | no | Complete addresses with `https://`, or `false` |
| `mail` | no | Or `false` |
| `lang`, `build`, `custom_update_server`, `cms_version_min`, `dependencies`, `conflicts`, `parent_rname` | no | Only for the Suitefish CMS. Keep the values of the template. |

The first lines of the template (`if(!is_array(@$object)) ...`) stop a web server from showing the file. Keep them.

## Translations: _lang/<code>.php

Two lines after the first line of PHP, each text on **one** line, without quotes:

```
store_version_name=Mein Werkzeug
store_version_description=Was es macht, in einem Satz.
```

Codes: `de en es fr in it ja kr pt ru tr zh`. `in` is Hindi and `kr` is Korean. Other codes are ignored. Without a translation, the store shows the texts of `version.php`, so write those in English.

## What is new: _changes/<version>.php

The name of the file is exactly the version in `version.php`. One line per change, plain text:

```php
$x["rows"][$x["rows_counter"]++] = "Export as PDF.";
```

## Picture: preview.jpg

Square, about 500 x 500, below 8 MB, a real JPEG. The store shows it small, so a logo is better than a full screenshot. `preview.png` works as well.

## Own folders

Folders such as `runtimes/`, `resources/` or `app/` are allowed. Know this:

- Suitefish from 1.1.0 on installs, updates and starts them without problems.
- Suitefish 1.0.x can only start files next to `version.php`, and up to 1.0.1 it loses these folders when it updates. For these clients the web interface changes the package: it puts the folders into `sf-folders.zip` and adds `Start-<rname>.cmd`, which unpacks them at the first start. The program then starts a moment later through a black window. If all clients are 1.1.0 or newer, this can be switched off for each version in the web interface ("Without launcher").
- So a program without folders of its own is the simplest. For .NET:

  ```
  dotnet publish -c Release -r win-x64 --self-contained false -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -p:DebugType=none
  ```

  With `--self-contained true` the user does not need .NET, but the package is much larger.

## Licenses

`LICENSE.md` is the license of the software. `_licenses/<library>.lic` holds the license of each library in the package, with name, version and address of the project at the top. Many licenses (MIT, BSD, Apache-2.0) require this text to be there.

## Check without the script

- [ ] The ZIP contains one folder, named like `rname`, with `version.php` inside
- [ ] `version` is higher than in the last release, and the name of the ZIP matches
- [ ] `type` is `4`, and `software_executable` exists
- [ ] Only `index.php` is in `__Config`, `__Persistent` and `__Output`
- [ ] No `.pdb`, `.git`, `.env`, keys, logs, databases or settings of your test runs
- [ ] No text of the template is left (search for `REPLACE-ME`), no `_licenses/example.lic`
- [ ] `_changes/<version>.php`, `_lang/en.php`, `preview.jpg` and `LICENSE.md` are there and right
- [ ] The update was tested, and settings and data are still there
