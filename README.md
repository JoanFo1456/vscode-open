# Open in VS Code

A [Pelican Panel](https://pelican.dev) plugin that adds an **Open in VS Code** button to a server's console, its file list (in the toolbar next to New file and Upload; it opens the current folder) and the file editor (it opens that file). It opens the server in the **Pelican Servers (unofficial)** VS Code extension (0.4.0 or newer) without you having to create and paste an API key.

## How it works

1. The button creates a random one-time code for you and that server. Only its hash is kept, in the cache, for 60 seconds.
2. Your browser opens `vscode://joanfo.pelican-servers/open?panel=<APP_URL>&server=<uuid>&code=<code>`.
3. If the extension is already signed in to the panel, it just opens the server. Otherwise it asks you to confirm the panel host, then sends the code to `POST /vscode-open/exchange`.
4. The panel returns a new client API key, once. The extension keeps it in VS Code's secret storage.

The key is never put in a URL or a log. It appears under your profile's **API Keys** as "VS Code (machine name)", counts against the account key limit, has no IP restriction, and creating it is recorded in your activity log. Delete it there to revoke access.

The exchange endpoint needs no login or CSRF token (the code is the credential), works once per code, and allows 10 requests per minute per address.

## What the key can do

It is an ordinary **client API key for your whole account**, not limited to the server you opened: it can do everything your account can do through the client API, on every server you can access, including account settings the API exposes. It does not expire. Only confirm a sign-in on your own computer, and delete the key from your profile if the computer is lost or shared.

The extension shows the account and server before keeping a key, and deletes the key again if you decline. A key can be left behind if VS Code is closed while that question is open.

## Reverse proxies

The exchange endpoint is rate limited per client address, and activity entries record it. Behind a reverse proxy or CDN, set `TRUSTED_PROXIES` to the proxy's addresses (or in the panel settings). Without it every user appears to come from the proxy and shares one limit. Do not use `*` unless the panel can only be reached through the proxy, because clients could then fake their address and avoid the limit.

## Install

Place this folder at `plugins/vscode-open` in your panel, then enable it from **Admin → Plugins** or run `php artisan p:plugin:install vscode-open`. If it was copied into a running panel, clear the cached routes and components (or restart):

```bash
php artisan route:clear
php artisan filament:clear-cached-components && php artisan filament:cache-components
```

No migrations, no build step. `APP_URL` must be the address your computer uses to reach the panel, and it must be HTTPS (plain HTTP is accepted only for `localhost` and `127.0.0.1`). The cache store must be shared by all web workers (the default file, database or Redis stores are).

## Tests

From the panel root:

```bash
vendor/bin/pest --bootstrap plugins/vscode-open/tests/bootstrap.php plugins/vscode-open/tests
```

## License

AGPL-3.0-or-later. See `LICENSE`.
