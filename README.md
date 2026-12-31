# Suitefish Windows App

> [!TIP]
> No new features are currently planned for this project. However, users are welcome to create issues or feature requests, which will be reviewed and responded to within 1–3 weeks.

> [!NOTE]
> This release has been enhanced using AI (Claude Opus 5.0).

<img src="./_images/_language/de.png" width="25" height="20"> <img src="./_images/_language/en.png" width="25" height="20"> <img src="./_images/_language/es.png" width="25" height="20"> <img src="./_images/_language/fr.png" width="25" height="20"> <img src="./_images/_language/in.png" width="25" height="20"> <img src="./_images/_language/it.png" width="25" height="20"> <img src="./_images/_language/ja.png" width="25" height="20"> <img src="./_images/_language/kr.png" width="25" height="20"> <img src="./_images/_language/pt.png" width="25" height="20"> <img src="./_images/_language/ru.png" width="25" height="20"> <img src="./_images/_language/tr.png" width="25" height="20"> <img src="./_images/_language/zh.png" width="25" height="20"> 


## 🔍 What is this repository about?

Suitefish is a lightweight, free and open-source **software store client for Windows**. It connects to a Suitefish catalog server over HTTPS, lists the software modules published there, and lets you download, install and manage them directly on your PC — outside of the official app stores.

By default the app talks to the official `suitefish.com` catalog, but you can point it at **your own custom server** instead, making it a simple way to distribute and self-host Windows software. The app ships with no ads and adds no tracking of its own.

> [!Warning]
> Suitefish installs software from an online source outside of official app stores. Only connect to servers you fully trust. A wrong, malicious or misconfigured server can expose you to malware or data leaks — you use the app and any custom server entirely at your own risk.

> [!NOTE]
> Releases from version 1.1.0 on are signed with a **self-signed certificate**, so Windows does not know the publisher and SmartScreen may show "Windows protected your PC" at the first start. Click **More info** and then **Run anyway**. If the app still does not start, right-click `suitefish.exe` and choose **Run as administrator**. Details are in the [documentation](./docs/README.md#-first-start-windows-smartscreen).

This repository holds the full source code, build assets and release artifacts for the Windows app.

<img src="./_screenshots/demo.png" style="max-width: 100%;">

## ✨ Features

- **Store** — browse the remote catalog with pictures, search it, filter it by category, and see details such as description, version, author, license, website and what is new.
- **Library** — see which modules are installed locally, start them, update one or all of them, open their folder, or delete them. Works offline, too.
- **Download & install** — fetch ZIP packages from the store server, with progress and a cancel button, and extract them into managed local application folders. If anything goes wrong, the installed version stays as it was.
- **Updates itself** — the app installs new versions of itself with one click, or automatically if you switch that on in the settings. A download is only used if it came over https and its SHA-256 is right, and a new version that does not start is not installed.
- **Checked downloads** — software from servers that publish a SHA-256 is refused if the file does not match it.
- **Custom servers** — use the default `suitefish.com` store and update servers or connect to your own; each server is configured independently.
- **Privacy-friendly** — local SQLite-backed settings, no ads, no in-app tracking.
- **Settings** — switch the store and update servers, change the interface language, and choose automatic updates and the tray-on-close behaviour at any time.

## 🌐 Web interface: run your own server

> [!IMPORTANT]
> The web interface will later move to the repository [bugfishtm/suitefish-cms](https://github.com/bugfishtm/suitefish-cms). Until then you find it here, in the [_webinterface](./_webinterface) folder. After the move, new versions will only appear there. Servers that are already running are not affected.

The [`_webinterface`](./_webinterface) folder contains a PHP website that turns your own web space into a Suitefish server. You upload Windows software in its admin area, and the app then lists, installs and updates it from there, without any change to the app. It also hands out new versions of the app itself. The same server also works for the [Suitefish Android app](https://github.com/bugfishtm/suitefish-android). Visitors get a public home page with the downloads of both apps and lists of your software; every part of it can be customized, switched off, or made internal. Sign-in supports two-factor authentication, which you can require for everyone. It needs PHP 8.1 or newer and no database server. See the [web interface README](./_webinterface/README.md) for installation.

## 🚀 Building from source

The Windows project lives in the [`_source`](./_source) folder and uses the .NET SDK.

```bash
cd _source
dotnet build -c Release   # or open suitefish.sln in Visual Studio
```

The release build is written to `_source/bin/Release/net8.0-windows/`. Note that the build is **framework-dependent** by default — the target machine needs the .NET Desktop Runtime 8 or newer installed to run it.

- **Minimum Windows:** 10 (64-bit) · **Target framework:** .NET 8 (net8.0-windows)
- **Language:** C# · **Build system:** .NET SDK / MSBuild (WPF)

### Updating from 1.0.x

Versions before 1.1.0 cannot update themselves. Close Suitefish, unpack the new release and copy its files over the old ones once. Your settings (`settings.db`) and installed software (`sf-apps`) stay where they are. From then on Suitefish updates itself.

## ❓ Support Channels

If you encounter any issues or have questions while using this software, feel free to contact us:

- **GitHub Issues** is the main platform for reporting bugs, asking questions, or submitting feature requests: [https://github.com/bugfishtm/suitefish-windows/issues](https://github.com/bugfishtm/suitefish-windows/issues)
- **Discord Community** is available for live discussions, support, and connecting with other users: [Join us on Discord](https://discord.com/invite/xCj7AEMmye)  
- **Email support** is recommended only for urgent security-related issues: [security@bugfish.eu](mailto:security@bugfish.eu)

## 📁 Repository Structure 

This table provides an overview of key files and folders related to the repository. Click on the links to access each file for more detailed information. If certain folders are missing from the repository, they are irrelevant to this project.

| Document Type | Description |
|----|-----|
| .github | Folder containing GitHub configuration, issue/PR templates and workflow files. |
| [.github/CODE_OF_CONDUCT.md](./.github/CODE_OF_CONDUCT.md) | Community guidelines for participation. |
| .gitattributes | Git configuration file for repository attributes (dev use). |
| .gitignore | Git configuration file for ignored files/folders (dev use). |
| [_skill](./_skill) | Instructions for AI assistants (and people): how to pack software for the Suitefish store, with a template and scripts that check, pack and test it. |
| [_source](./_source) | The Visual Studio / .NET project — full app source code. |
| [_releases](./_releases) | Published release artifacts (Windows builds). |
| [_changelogs](./_changelogs) | Per-version changelog files. |
| [_screenshots](./_screenshots) | Screenshots of the app. |
| [_images](./_images) | Image and branding assets. |
| [_webinterface](./_webinterface) | PHP web interface to run your own Suitefish server for Windows and Android. |
| [docs](./docs) | Documentation. |
| [_licenses](./_licenses) | License texts for bundled third-party libraries. |
| _archive | Archived and test assets (dev use). |
| github_reset.bat | Batch script to reset the repository (dev use). |
| github_update.bat | Batch script to update the repository (dev use). |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Guidelines and instructions for contributors. |
| [CHANGELOG.md](CHANGELOG.md) | Main changelog file summarizing project changes. |
| [SECURITY.md](SECURITY.md) | Security policy and reporting instructions. |
| [LICENSE.md](LICENSE.md) | Project license and usage terms. |
| [README.md](README.md) | Main readme file (you are currently viewing this). |

## 🧩 Third-Party Components &amp; Licenses

The app is built on the following open-source libraries, which are bundled into the release build. Each remains under its own license — refer to the respective project for the full terms, and see the [`_licenses`](./_licenses) folder.

| Component | Used for | License |
|----|----|----|
| [Microsoft.Data.Sqlite](https://github.com/dotnet/dotnet) | ADO.NET data provider for SQLite | MIT |
| [SQLitePCLRaw](https://github.com/ericsink/SQLitePCL.raw) | Connects the data provider to SQLite | Apache-2.0 |

The [SQLite](https://www.sqlite.org/) database engine itself (public domain) is the one that comes with Windows, so Windows Update keeps it current. Additional runtime libraries are provided by the shared .NET Desktop Runtime. Both are **not** redistributed with the build. Versions before 1.1.0 used other libraries; their licenses are in the same folder.

## 📜 License Information

Suitefish is released under the **GNU General Public License v3.0**. The full license can be found in the [LICENSE.md](LICENSE.md) file. 

🐟 Bugfish 
