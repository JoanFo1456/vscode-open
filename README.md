# Open in VS Code

A [Pelican Panel](https://pelican.dev) plugin that adds an **Open in VS Code** button to a server's console, file list and file editor. It works with the [Pelican Servers (unofficial)](https://github.com/JoanFo1456/pelican-vscode) extension.


## Good to know

- The button signs VS Code in with a one-time code that lasts 60 seconds.
- VS Code gets an API key for your **whole account**, listed under **API Keys** as "VS Code (computer name)". Delete it there to revoke access.
- Behind a reverse proxy, set `TRUSTED_PROXIES`, or all users share one sign-in rate limit.

## Tests

From the panel root:

```bash
vendor/bin/pest --bootstrap plugins/vscode-open/tests/bootstrap.php plugins/vscode-open/tests
```

## License

AGPL-3.0-or-later
