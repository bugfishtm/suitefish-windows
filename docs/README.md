# 📖 Documentation

## 🌐 Web interface

The web interface in [`_webinterface`](../_webinterface) is the server side of Suitefish: a PHP website that Suitefish for Windows connects to in order to list, download and update software. With it you can run your own store instead of using `suitefish.com`. In the admin area you upload a package, choose which version is live, and go back to an older one if needed. You also upload new releases of the Suitefish apps there, manage users, and decide what the public home page shows. One server can serve Windows and Android devices at the same time.

**Set it up:** upload the content of the folder to a web server with PHP 8.1 or newer, make `data` writable, and open the site in a browser. The setup page guides you from there. All steps, including nginx, are in the [web interface README](../_webinterface/README.md).

**Connect the app:** In the Windows app, open **Settings** and enter the address of your server (for example `https://store.example.com`) as both **Software Store Server** and **Client Update Server**.

🐟 Bugfish
