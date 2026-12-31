# 📖 Documentation

## 🌐 Web interface

> [!IMPORTANT]
> The web interface will later move to the repository [bugfishtm/suitefish-cms](https://github.com/bugfishtm/suitefish-cms). Until then you find it here, in the [_webinterface](../_webinterface) folder. After the move, new versions will only appear there. Servers that are already running are not affected.

The web interface in [`_webinterface`](../_webinterface) is the server side of Suitefish: a PHP website that Suitefish for Windows connects to in order to list, download and update software. With it you can run your own store instead of using `suitefish.com`. In the admin area you upload a package, choose which version is live, and go back to an older one if needed. You also upload new releases of the Suitefish apps there, manage users, and decide what the public home page shows. One server can serve Windows and Android devices at the same time.

**Set it up:** upload the content of the folder to a web server with PHP 8.1 or newer, make `data` writable, and open the site in a browser. The setup page guides you from there. All steps, including nginx, are in the [web interface README](../_webinterface/README.md).

**Connect the app:** In the Windows app, open **Settings** and enter the address of your server (for example `https://store.example.com`) as both **Software Store Server** and **Client Update Server**.

## 🔑 First start: Windows SmartScreen

From version 1.1.0 on, the releases of the Windows app are signed with a **self-signed certificate** (publisher `Bugfish`), not with one from a certificate authority that Windows trusts. Windows therefore does not know the publisher, and SmartScreen may stop the first start with "Windows protected your PC". This is expected. Older versions are not signed at all; the same steps apply to them.

1. Make sure that you downloaded the release from the [official repository](https://github.com/bugfishtm/suitefish-windows).
2. Start `suitefish.exe`. When the message appears, click **More info** and then **Run anyway**.
3. If the app still does not start, right-click `suitefish.exe`, choose **Run as administrator** and confirm the question of Windows. It may show the publisher as unknown.

Suitefish does not need administrator rights for normal use. If you run it as administrator, the software you start from it gets these rights, too.

## 🔄 How the Windows app updates itself

From version 1.1.0 on, the app asks the Client Update Server for the live version at the start, every six hours and when you check by hand under **About**. A new version is offered in the window, or installed right at the start if **automatic updates** are switched on in the settings.

Before anything is replaced, the app checks the new version: it has to come over https, match the size and SHA-256 the server announced, really be Suitefish in the announced version, and pass a test start. If one of these checks fails, the installed version stays as it is. If the PC loses power in the short moment in which the files are replaced, the next start puts the old version back. Should Suitefish not start at all after that, copy the files of the release over it; settings and installed software stay. If the server announces no SHA-256 (an older web interface, for example), the app only offers the download page.

**Publish a new version on your own server:** build it with a higher `<Version>` in `_source/suitefish.csproj`, pack the output into a ZIP, and upload it in the admin area under **Suitefish clients**. The version is read from `suitefish.exe`.

## 📦 Pack your own software

How a package for the store looks, and how a program keeps its settings and data when it is updated, is described in the [packing skill](../_skill/pack-suitefish-software/SKILL.md). An AI assistant can follow it, and its scripts also work without one.

🐟 Bugfish
