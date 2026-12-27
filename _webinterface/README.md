# Suitefish Web Interface

A PHP website and admin panel that works as **your own store server** for the Suitefish Windows client and the Suitefish Android app. Neither client has to be changed.

## ✨ What it does

- **Home page** with the Windows and Android clients, their downloads and a selection of your software. Every section can be switched off, and texts, pictures, logo and colour can be changed.
- **Public lists** of Windows software and Android apps, with search and categories. Switch the website off and visitors only see an "internal" page.
- **Admin area** to upload, deploy, roll back and take offline Windows modules, Android apps and the Suitefish clients themselves.
- **Sign-in with 2FA** (authenticator app and recovery codes). It can be required for everyone. Roles: administrator, editor, member.
- **Impressum and privacy** links in the footer, forwarding to addresses you choose.

## 🚀 Installation

Needs PHP 8.1 or newer with `pdo_sqlite`, `zip` and `openssl`. No database server is needed.

1. Upload everything in this folder to the web space of your domain, including the hidden `.htaccess` files.
2. Make the `data` folder writable for the web server.
3. Open the site. The setup page asks for the key in `data/setup-key.txt`.
4. Switch on 2FA, then follow the list on the Overview page.

The Android app only accepts a server that uses **https** and sits at the top of a domain (`https://store.example.com`, not `https://example.com/store`).

This works on Apache with `mod_rewrite`, which most web hosts use. **nginx** and other servers ignore `.htaccess` files: there, point the domain (document root) at the `public` folder. If you can choose the document root on Apache, do the same, because then `app` and `data` are outside the website. The site refuses to start if the `data` folder would be open to everyone.

**Backup:** copy the `data` folder. It holds everything, including `secret.key`, without which 2FA stops working.

## 📱 Connect the clients

"Connect devices" in the admin area shows the exact values.

| Client | Where | Value |
|----|----|----|
| Windows | Settings: Software Store Server **and** Client Update Server | `https://store.example.com` |
| Android | Custom server | `store.example.com` |

## 📦 Windows modules

Upload any ZIP. The folder structure and the `version.php` that the client needs are added for you; your original file is kept.

The Windows client (1.0.1) can only start programs in the top folder of a module, and its update deletes subfolders without restoring them. For software with subfolders the package therefore gets a small launcher, `Start-<identifier>.cmd`. It unpacks the subfolders at the first start after an install or update. You can turn this off per version ("Without launcher"). The folders `__Config`, `__Persistent` and `__Output` are never touched by updates, so user data belongs there.

## 📱 Android apps

Upload an APK, or a ZIP with one APK inside. Package name and version are read from the app. Sign every version with the same key, otherwise Android refuses the update.

## 🔒 Good to know

The clients cannot sign in. While a store is switched on, everyone who knows the address can load its list and files, even if the website is internal. Switch the store off under Settings if that is not wanted.

## 📁 Structure

| Folder | Content |
|----|----|
| `public` | Everything reachable from the web: website, `admin`, and `_api` for the clients |
| `app` | PHP code |
| `data` | Database, uploads and keys. Never put this online. |

🐟 Bugfish
