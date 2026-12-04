# mose-wordpress

WordPress side of [MOSE](https://github.com/Ardaganbao/Mose): the **WP Arda-Report** plugin, installed in the folder `multi-block`.

- **Report** and **Customer** post types, under the **Reports** menu.
- Report blocks: Title, Client, Introduction (context, author, revisions, customer address), Social, version, arda_MQ.
- The graphs of the MOSE Markdown reports: `view.js` draws the ``` blocks named `Volbarstacked`, `NasVolume`, `CommVaultJob`, `plotly`, `plotlybarstacked`, `Multiline`, `StorageEvolution` and `warningPie` with Chart.js, from the table inside them.
- The action tracker: `mose-actions.js` draws the ``` blocks named `mose-actions` as a Red / Orange / Green *Suivi des actions* table with a Synthèse line (no Chart.js).

## Install

1. Download `multi-block.zip` from the [latest release](https://github.com/Ardaganbao/mose-wordpress/releases/latest).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, install and activate. On a site that already has the plugin, WordPress offers to replace it: accept.

The site needs WordPress 6.1 and PHP 7.0 or later.

## Updates

From then on, a new release shows on the site's **Plugins** page like any other plugin update ([Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker), bundled in `plugin-update-checker/`). WordPress checks every 12 hours; **Dashboard → Updates → Check again** checks now.

A site with a version from before the updater (1.0.0) must install the zip once by hand, as above.

## Make a release

1. Change `Version:` in `multi-block.php` (e.g. `1.2.0`) and push to `main`.
2. Tag that commit and push the tag:

   ```powershell
   git tag -a v1.2.0 -m "WP Arda-Report 1.2.0"
   git push origin v1.2.0
   ```

The [Release workflow](.github/workflows/release.yml) checks that the tag matches the version, builds `multi-block.zip` and publishes the release. A tag with a suffix, like `v1.2.0-rc.1`, is a pre-release: the sites ignore it, so it can be tested by installing its zip by hand.

## Report style

`report.css` styles the reports on screen and for A4 print: numbered headings, tables, code blocks, the cover header, page breaks. It is loaded with the fonts Source Code Pro and Fira Sans on the Report pages and the Reports archive only, so the rest of the site keeps its theme.

The image behind the cover header is set per site in **Settings → General → Report header image** (a URL, e.g. copied from the Media Library).

A site that had this style in **Appearance → Customize → Additional CSS** can remove it from there once the plugin is updated: the plugin now brings it.

## Development

The blocks are in `src/<Block>/` (`block.json`, `edit.js`, `save.js`, `render.php`, styles) and compile to `build/`, which is what the sites run. Needs Node.js 22 or later.

```powershell
npm install
npm run start   # rebuilds build/ on every change
npm run build   # production build before a release
```

Commit `src/` and `build/` together: the release zip contains `build/`, not `src/`.

- The blocks are drawn by `render.php`. Do not change what `save.js` returns: the reports already contain that markup, and the editor would mark those blocks as invalid.
- `view.js` at the root is loaded on every page; `src/arda_MQ/view.js` is an identical copy, built into the arda_MQ block. Change both.
- `src/` was rebuilt from the development build, since the original was not kept.
- `mose-actions.js` at the root is a standalone script (not built from `src/`), enqueued by `my_admin_scripts()` right after `view.js` on the Report pages. Edit it directly.

## Graph blocks

A graph is a ``` block whose name is the graph type, with a Markdown table inside: the first row is the title then the labels, the `|---|` row is skipped, the other rows are the data.

````
```Volbarstacked
| Disk % | datastore1 |
|--------|------------|
| Free   |  34        |
```
````

| Block | Drawn as |
|---|---|
| `Volbarstacked`, one data row of free % | Used / free bar per column, used in teal, orange over 75 % and red over 85 %, with the used % written |
| `NasVolume` (rows: name, free, used) | Used / free bar per row, with the used % and size written |
| `SLA` (rows: name, met, missed) | Met / missed bar per row, met in green, missed in red, with the counts written |
| `CommVaultJob` | Stacked bars per column in the job status colors, with the total written above |
| `Volbarstacked`, `plotlybarstacked`, several rows | Stacked bars, one dataset per row, with the total written above |
| `Multiline`, `StorageEvolution` | Lines, one per row, with the last value written |
| `warningPie` | Doughnut of OK / warning / critical |
| `plotly` | Bars, with the values written |

## Action-tracker block

A ``` block named `mose-actions` holds a *Suivi des actions* follow-up table — a Red / Orange / Green list of issues and the actions to close them — not a graph. `mose-actions.js` builds it in the browser, on the Report pages only, with no Chart.js or Mermaid dependency.

````
```mose-actions
# Suivi des actions
Issue | Solution | Owner | Due date | Status | Comments
Garanties matériel expirées | Vérifier et régulariser |  | 27/06/2026 | Red | extension à enregistrer
```
````

- One row per line, columns separated by `|`; the leading/trailing `|` and a `---|---` divider line are optional, so a pasted Markdown table works. A line starting with `#` is the title. The header is optional and defaults to `Issue | Solution | Owner | Due date | Status | Comments`.
- The **Status** column (header containing `status`/`statut`, else the 5th column) tints the row and shows a coloured pill: 🔴 `red`/`rouge`/`critical`…, 🟠 `orange`/`warning`/`en cours`…, 🟢 `green`/`vert`/`ok`/`done`… (case-insensitive).
- A **Synthèse** line is added below with the total, the count per colour, how many rows have no owner and how many have a due date.

The PDF converter (`htmltoPDF.ps1` in report-to-PDF) builds the same table server-side, so the two builders must be kept in step: if you change the columns, colours or Synthèse in one, change the other to match. See the [MOSE wiki — Action tracker](https://github.com/Ardaganbao/Mose/wiki/Action-tracker) for how it is written in a report.

## Abilities (Claude through MCP)

`abilities.php` registers two read-only abilities of the WordPress Abilities API, so that Claude (or another MCP client) connected through the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) can find and read the reports:

| Ability | Input | Returns |
|---|---|---|
| `ardareport/list-reports` | `client` (category, customer or word in the title, e.g. `Eurover`), `search` (words in the title), `after` / `before` (YYYY-MM-DD), `per_page` (1–100, default 20), `page` | The reports, newest first: id, slug, title, date, last change, status, categories, customer, link |
| `ardareport/get-report` | `id` or `slug` (or the report link), `format`: `markdown` (default, the content as written), `text` (the page as shown, blocks filled in, tables as tab-separated rows) or `html` | The same fields, plus the report information (title, context), the author and the content |

- They only read: no ability changes a report. They run only for a user who may read private posts (Administrator, Editor), like the private reports in the admin.
- They need WordPress 6.9 or later and the WordPress MCP Adapter plugin, which offers them to its clients (`meta.mcp.public`). On an older site the file does nothing.
- To connect Claude: the MCP Adapter's endpoint is `https://<site>/wp-json/mcp/mcp-adapter-default-server`, or `https://<site>/?rest_route=/mcp/mcp-adapter-default-server` on a site with plain permalinks, and Claude signs in with an [application password](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/) (**Users → Profile → Application Passwords**).

## Known issues

- **The print link exposes the login session.** For a logged-in user, `front_print_footer_scripts()` writes a `spietopdf:` link at the bottom of every page with the value of the `wordpress_logged_in_*` cookie, for the PDF printer. Anyone who gets the page's HTML (cache, saved page, browser extension, script on the page) can use it to log in as that user. Kept on purpose until the PDF printer has another way to authenticate.
