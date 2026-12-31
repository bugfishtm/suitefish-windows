# Suitefish Web Interface

> [!IMPORTANT]
> This web interface will later move to the repository [bugfishtm/suitefish-cms](https://github.com/bugfishtm/suitefish-cms). Until then you find it here. Servers that are already running are not affected.

> [!NOTE]
> **Made with AI.** Like the Suitefish app, this web interface is made with the help of artificial intelligence (Claude by Anthropic). Mistakes are possible; please report anything that looks wrong.

A PHP website and admin panel that works as **your own store server** for the Suitefish Windows client and the Suitefish Android app. Neither client has to be changed.

## ✨ What it does

- **Home page** with the Windows and Android clients, their downloads and a selection of your software. Every section can be switched off, and texts, pictures, logo and colour can be changed.
- **Public lists** of Windows software and Android apps, with search and categories. Switch the website off and visitors only see an "internal" page.
- **Admin area** to upload, deploy, roll back and take offline Windows modules, Android apps and the Suitefish clients themselves.
- **Sign-in with 2FA** (authenticator app and recovery codes). It can be required for everyone. Roles: administrator, editor, member. Changes to users need your password again.
- **Impressum and privacy** links in the footer, forwarding to addresses you choose.

## 🚀 Installation

Needs PHP 8.1 or newer with `pdo_sqlite`, `zip` and `openssl`. No database server is needed.

1. Upload everything in this folder to the web space of your domain, including the hidden `.htaccess` files.
2. Make the `data` folder writable for the web server.
3. Open the site. The setup page asks for the key in `data/setup-key.txt`.
4. Switch on 2FA, then follow the list on the Overview page. If your site has https, also switch on "Always use https" under Settings.

The Android app only accepts a server that uses **https** and sits at the top of a domain (`https://store.example.com`, not `https://example.com/store`).

This works on Apache with `mod_rewrite`, which most web hosts use. **nginx** and other servers ignore `.htaccess` files: there, point the domain (document root) at the `public` folder. If you can choose the document root on Apache, do the same, because then `app` and `data` are outside the website. The site refuses to start if the `data` folder would be open to everyone.

## 🔄 Updating

Replace the folders `app` and `public` on your server and **keep the `data` folder**. It holds your settings, users and uploads. The database is updated at the first visit; a copy of the old one stays in `data` as `suitefish-before-1.1.0.sqlite`. Modules that are already uploaded get their preview pictures at the same time.

**Backup:** copy the `data` folder. It holds everything, including `secret.key`, without which 2FA stops working.

## 📱 Connect the clients

"Connect devices" in the admin area shows the exact values.

| Client | Where | Value |
|----|----|----|
| Windows | Settings: Software Store Server **and** Client Update Server | `https://store.example.com` |
| Android | Custom server | `store.example.com` |

## 📦 Modules

Upload the module ZIP from the `_releases` folder of a module repository, for example `_swhash-1.0.zip` (Windows, `sf-sw-*`) or `_android-1.0.2.zip` (Android, `sf-an-*`). Nothing has to be typed in:

| From the module | Used for |
|----|----|
| `preview.jpg` | Picture on the website, in the Android app and in the Windows client (from 1.1.0 on) |
| `version.php` | Identifier, version, name, description, author, license and links |
| `_changes/<version>.php` | "What is new" |
| `_lang/<code>.php` | Name and description in other languages |
| `app.apk` | (Android) the app. Package name and version are read from it. |

These details follow the version you deploy, also when you go back to an older one. Anything you change by hand in the admin area stays as you wrote it. A picture you upload replaces the `preview.jpg`.

**Windows:** the module is delivered exactly as uploaded. There are two exceptions:

- If you change details by hand, the same values are changed in the `version.php`, because the client shows them from there.
- If the software needs subfolders (such as `runtimes`), the package gets a small launcher, `Start-<identifier>.cmd`. Windows clients up to 1.0.1 delete subfolders when they update and do not restore them; the launcher unpacks them again at the next start. If all your clients are newer, you can turn this off per version ("Without launcher"). `__Config`, `__Persistent` and `__Output` are never touched by updates, so user data belongs there.

Any other ZIP works too: the folder and the `version.php` are added, and you enter the details by hand.

The catalog contains the SHA-256 of every package. Windows clients from 1.1.0 on refuse a download that does not match it.

**The Windows client itself:** upload the ZIP of a new release under "Suitefish clients" and deploy it. Clients from 1.1.0 on then update themselves, if your site uses https. Older ones only say that there is an update. "Offer updates of the Windows client itself" under Settings switches this off.

**Android:** the catalog contains the SHA-256 of every app. Version 1.0.5 of the Android app and newer refuse a download that does not match it. A plain APK works too. Clients compare the version inside the APK, so raise `versionName` for every release and put the new `app.apk` into the module. Sign every version with the same key, otherwise Android refuses the update.

## 🔒 Good to know

The clients cannot sign in. While a store is switched on, everyone who knows the address can load its list and files, even if the website is internal. Switch the store off under Settings if that is not wanted.

## 📁 Structure

| Folder | Content |
|----|----|
| `public` | Everything reachable from the web: website, `admin`, and `_api` for the clients |
| `app` | PHP code |
| `data` | Database, uploads and keys. Never put this online. |

🐟 Bugfish
