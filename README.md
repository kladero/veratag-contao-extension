<div align="center">
  <a href="https://vera-tag.com">
    <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="250">
  </a>

  <h1>AI content disclosures, seamlessly connected to Contao.</h1>

  <p>
    The official <strong>vera[tag] Contao extension</strong> by <strong>Kladero GmbH</strong>.<br>
    Synchronize disclosure data from vera[tag], manage your connection in the Contao back end,
    and deliver language-aware AI content disclosures to website visitors.
  </p>

  <p>
    <a href="https://vera-tag.com"><strong>Explore vera[tag]</strong></a>
    &nbsp;·&nbsp;
    <a href="#getting-started"><strong>Get started</strong></a>
    &nbsp;·&nbsp;
    <a href="#build-from-source"><strong>Build from source</strong></a>
    &nbsp;·&nbsp;
    <a href="#how-it-works"><strong>How it works</strong></a>
  </p>

  <p>
    <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-0066FF?style=flat-square">
    <img alt="Contao 5.7" src="https://img.shields.io/badge/Contao-5.7-F47C00?style=flat-square&logo=contao&logoColor=white">
    <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
    <img alt="License GPL version 2 or later" src="https://img.shields.io/badge/license-GPLv2%2B-002255?style=flat-square">
    <img alt="Source available" src="https://img.shields.io/badge/source-available-10B981?style=flat-square">
  </p>
</div>

![vera[tag] Contao extension — product overview](docs/images/veratag-contao-banner.png)

> **Disclosure data belongs in one place.** Manage your AI content disclosures in the vera[tag] platform; let the Contao extension take care of synchronization and delivery on your website.

---

## At a glance

| Capability | Description |
| :-- | :-- |
| **Centralized disclosure management** | Connect a Contao site to its corresponding vera[tag] channel. |
| **Automatic synchronization** | Periodically fetch current disclosure data from the platform with Contao's cron. |
| **Optional push updates** | Receive authenticated changes from vera[tag] without waiting for the next scheduled pull. |
| **Language-aware delivery** | Use the page's language or visitors' preferred languages, according to the configured mode and available disclosure translations. |
| **Content visibility** | Review synchronized content, disclosure-related issues and render-script status in the back end. |
| **Integrated administration** | Manage connection settings, verification, synchronization and disclosure status under a dedicated **vera[tag]** menu entry. |

### Explore the admin experience

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/contao-general.png" alt="vera[tag] General page showing the channel and connection overview" width="100%"><br>
      <strong>01 — General</strong><br>
      <sub>Connection overview, channel information, and synchronization status.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/contao-content.png" alt="vera[tag] Content page with synchronized content and disclosure information" width="100%"><br>
      <strong>02 — Content</strong><br>
      <sub>Content overview, disclosure status, and render-script information.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/contao-synchronization.png" alt="vera[tag] Synchronization page showing pull and push activity" width="100%"><br>
      <strong>03 — Synchronization</strong><br>
      <sub>Latest pull and push activity, with status and diagnostics.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/contao-settings.png" alt="vera[tag] Settings page with extension configuration" width="100%"><br>
      <strong>04 — Settings</strong><br>
      <sub>Domain verification, API connection, optional push, language preferences, and setup status.</sub>
    </td>
  </tr>
</table>

---

## Getting started

### Requirements

| For a Contao installation | Requirement |
| :-- | :-- |
| **Contao** | **5.7.x** (`>=5.7.0 <5.8.0`), installed with Composer (for example the Managed Edition) |
| **PHP** | **8.4** (`>=8.4.0 <8.5.0`) with the `sodium` extension |
| **Database** | The MySQL or MariaDB database of your Contao installation |
| **Server** | A publicly reachable HTTPS site, outbound HTTPS, shell access with Composer, a way to run a cron job, and a way to set an environment variable |
| **Administrator** | A Contao back end user with administrator rights |
| **vera[tag]** | A vera[tag] account and a Contao-enabled channel |

> **Note:** Node.js is **not** required on a Contao server. It is needed only if you want to build the package ZIP from this source repository.

### 1. Install the extension

In your Contao project directory:

```bash
composer require kladero/veratag-contao-extension
php vendor/bin/contao-console contao:migrate
php vendor/bin/contao-console assets:install
php vendor/bin/contao-console cache:clear
```

If the package is not yet available from your package registry, add this repository first:

```bash
composer config repositories.veratag vcs https://github.com/kladero/veratag-contao-extension
```

**Prefer a ZIP?** Download the release ZIP from the [GitHub releases page](https://github.com/kladero/veratag-contao-extension/releases), unpack it into `packages/veratag` in your project, register that folder as a Composer path repository and require the package:

```bash
composer config repositories.veratag path packages/veratag
composer require "kladero/veratag-contao-extension:*@dev"
```

Then run the three `contao-console` commands above. The ZIP is a Composer package; it is not uploaded through the Contao Manager.

The migration creates the extension's database tables. The **vera[tag]** entry then appears in the **Content** section of the back end navigation.

### 2. Prepare the server (one-time)

Some steps are automatic and some need an administrator with server access:

| Step | Automatic? | What to do |
| :-- | :-- | :-- |
| Database tables | By `contao:migrate` | Nothing else. |
| Encryption key | **Manual, once** | Set the environment variable `VERATAG_ENCRYPTION_KEY` to a base64-encoded random **32-byte** value. |
| System cron | **Manual, once** | Run `php vendor/bin/contao-console contao:cron` **every minute**. |
| Public folders | Created by the extension | `public/.well-known` and `public/veratag/render-scripts` must be writable by the PHP user. |
| Script execution | **Manual, once** | Serve `public/veratag/render-scripts` as static files only. |
| `Authorization` header for push | **Manual** | Only needed for push. See [step 4](#4-choose-your-synchronization-setup). |

Generate an encryption key, then store it with your deployment's secret manager:

```bash
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Keep the key private and stable, and never commit it. If it is lost or changed, the stored credentials can no longer be read.

An example cron entry:

```cron
* * * * * cd /absolute/path/to/contao-project && /usr/bin/php vendor/bin/contao-console contao:cron >> /var/log/contao-cron.log 2>&1
```

If your deployment rebuilds the web root, for example in containers, keep `public/.well-known` and `public/veratag` on persistent storage. Otherwise the verification file and the cached renderers disappear with each release.

The **host setup** checklist under **Settings** shows what the extension can inspect: the encryption key and the two folders. Its button **Prepare writable directories** creates the folders. It cannot check the cron entry, your web-server rules or the `Authorization` header.

### 3. Connect your vera[tag] channel

1. Open **vera[tag]** in the Contao back end.
2. Copy the verification token from the [vera[tag] platform](https://vera-tag.com), enter it under **Settings → Verification File**, and configure it. The file is published at `/.well-known/veratag-verify-{token}.txt`.
3. Complete domain verification in the platform, which then issues the API key for your channel.
4. Save the API key under **Settings → Pull Synchronization API Key**. Saving the key starts the first pull synchronization.
5. Check **General** or **Synchronization** to confirm that the first pull succeeded.

### 4. Choose your synchronization setup

**Pull synchronization is the standard connection mechanism.** It runs when you save the API key, when you start it manually in the extension, and every 45 minutes through Contao's cron.

For more immediate updates, you can **optionally configure push synchronization** in Settings. The platform then sends authenticated updates to `POST /veratag/v1/push-api/receive`. This endpoint must be reachable from the platform. Push does not wait for the cron job, and the scheduled pull then acts as a regular catch-up.

<details>
<summary><strong>Push returns 401 Unauthorized? The <code>Authorization</code> header must reach PHP</strong></summary>

The platform authenticates each push with `Authorization: Bearer <secret>`. Many CGI and FastCGI setups, and some reverse proxies, do not pass that header on to PHP. Contao then sees no credential and rejects the push. On Apache, add one of the following to the `.htaccess` or the virtual host, then check that a push succeeds:

```apache
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

or

```apache
SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
```

On PHP-FPM or CGI, `CGIPassAuth On` is the usual equivalent. With PHP-FPM behind nginx, pass `fastcgi_param HTTP_AUTHORIZATION $http_authorization;`.

</details>

### 5. Configure disclosure language

Under **Settings → Visitor Disclosure Language**, choose how the disclosure language is selected:

- **Site-preferred:** Use the language of the Contao page being served.
- **Visitor-preferred:** Consider the visitor's preferred browser language and the configured fallback.

A disclosure is served in a language only when the relevant disclosure configuration contains the necessary texts in that language, and only when it is also complete in the fallback language.

### 6. Review the result

Use the **Content** page to review synchronized content and disclosure state. The extension adds the applicable disclosure data to the requested page, and the renderer script draws the disclosures for visitors. If a disclosed page shows nothing, check the render-script status on the **Content** page and that the page's URL matches the one shown on the **Content** page.

![Example of a vera[tag] disclosure displayed on a Contao site](docs/images/contao-frontend.png)

---

## How it works

The Contao extension connects your website to the matching vera[tag] channel. Disclosure information is managed in the vera[tag] platform, synchronized into Contao, and used to render the relevant disclosures for website visitors.

```mermaid
flowchart TD
    A["vera[tag] platform<br/>Channel & disclosure configuration"]
    B["Scheduled pull<br/>Contao → vera[tag]"]
    C["Optional authenticated push<br/>vera[tag] → Contao"]
    D["Contao extension<br/>Local disclosure storage"]
    E["Page request<br/>Match URL & language"]
    F["Frontend renderer<br/>Visitor-facing disclosures"]

    A --> B
    A --> C
    B --> D
    C --> D
    D --> E
    E --> F

    classDef platform fill:#002255,color:#fff,stroke:#002255;
    classDef process fill:#F0F6FF,color:#002255,stroke:#99C2FF;
    classDef output fill:#0066FF,color:#fff,stroke:#0066FF;
    class A platform;
    class B,C,D,E process;
    class F output;
```

**Behind the scenes:**

1. **Connect** — An administrator configures domain verification and the channel API key.
2. **Synchronize** — Contao's cron periodically fetches disclosure data; an optional authenticated push endpoint accepts platform-originated changes.
3. **Store** — The extension keeps disclosure and synchronization records in its own database tables. A failed pull leaves the previous data in place.
4. **Resolve** — On a page request, the extension matches the page URL, without its query string, and determines the language according to the configured mode.
5. **Render** — It adds the data to the HTML page and references the renderer script cached on your own site.

**Caching:** pages that carry disclosures are sent as `private, no-store`, because their language can differ between visitors. Pages that were cached before a synchronization, by Contao's HTTP cache or a CDN, can keep showing the earlier state until that cache expires or is cleared.

For further implementation detail, inspect [`src/php/Service/`](src/php/Service/), [`src/php/Listener/`](src/php/Listener/) and [`src/php/Repository/`](src/php/Repository/).

---

## Built for transparency

This repository contains the **readable PHP implementation**, the **React/TypeScript admin UI source**, the **public release builder**, and a **version-locked npm dependency graph**.

| What you can inspect | Where |
| :-- | :-- |
| Bundle registration and Contao Manager plugin | [`src/php/VeraTagContaoBundle.php`](src/php/VeraTagContaoBundle.php) · [`src/php/ContaoManager/`](src/php/ContaoManager/) |
| Back end pages, their API and the push receiver | [`src/php/Controller/`](src/php/Controller/) |
| Backend client and scheduled jobs | [`src/php/Backend/`](src/php/Backend/) · [`src/php/Cron/`](src/php/Cron/) |
| Synchronization, delivery, verification file and reset | [`src/php/Service/`](src/php/Service/) |
| Menu entry and page response handling | [`src/php/Listener/`](src/php/Listener/) |
| Persistence and database schema | [`src/php/Repository/`](src/php/Repository/) · [`src/php/Migration/`](src/php/Migration/) |
| Credential encryption | [`src/php/Security/`](src/php/Security/) |
| React admin UI and styles | [`src/ui/admin/`](src/ui/admin/) |
| Public, standalone ZIP builder | [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs) |
| Third-party dependencies and licenses | [`package-lock.json`](package-lock.json) · [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) |

### Security and service boundaries

- The extension communicates only with the configured vera[tag] backend, over **HTTPS** and without following redirects.
- The pull API key and the push secret are **encrypted at rest** with `VERATAG_ENCRYPTION_KEY`.
- The back end pages require a Contao **administrator**, and every API call carries Contao's request token.
- The push receiver accepts requests only while push is enabled, and checks a separate secret.
- The extension publishes a **publicly reachable verification file** so the platform can verify continued site control.
- Renderer scripts are downloaded by the extension, checked against their stored digest before use, and served as static files from your own site.
- Disclosure data added to a page is public to its visitors; credentials are never added.
- An active connection requires the external vera[tag] service. It is **not** a standalone disclosure-management platform.

> **Handling credentials:** Never put real API keys, push secrets, verification tokens, your encryption key, or personal information in screenshots, GitHub issues, pull requests, or example configuration files.

For precise request behavior and data handling, consult the relevant PHP classes. Before deploying, also review the applicable vera[tag] service terms and privacy documentation provided by Kladero GmbH.

---

## Build from source

Want to verify the public source or create your own installable ZIP? The repository includes everything needed for the **public release build**.

### Prerequisites

- **Node.js 22.13 or newer in the 22 series, or 24 or newer**, with npm
- An internet connection for the initial npm dependency installation

The ZIP build needs no Composer and no PHP, and the installed extension does not need Node.js.

### Build commands

```bash
# Install the exact dependencies from package-lock.json
npm ci

# Optional: lint the React/TypeScript admin UI
npm run lint:ui

# Compile the admin UI and create the installable ZIP
npm run zip:release
```

**Output**

```text
dist/
└── veratag-contao-extension-<version>.zip
```

The command runs the TypeScript/Vite UI build and then the standalone ZIP packager at [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs).

<details>
<summary><strong>What's inside the generated ZIP?</strong></summary>

```text
composer.json                    # Composer package kladero/veratag-contao-extension
config/                          # Services and routes
src/php/                         # PHP implementation
templates/                       # Back end template
translations/                    # Back end translations
public/                          # Compiled admin UI and brand assets
LICENSE
TRADEMARKS.md
THIRD_PARTY_NOTICES.txt
```

The version in the file name comes from `package.json`.

</details>

<details>
<summary><strong>How reproducible is the release build?</strong></summary>

- `npm ci` installs dependency versions locked in `package-lock.json`.
- Vite output can vary with the Node/npm version, operating system, or toolchain environment. Match the original build environment when comparing release hashes.
- The checked-in compiled admin assets are reference outputs; `npm run zip:release` rebuilds them from the included source.

</details>

### Repository map

```text
.
├── assets/                      # Compiled admin UI (build output)
├── config/                      # Services and routes
├── docs/                        # Changelog and README images
├── public/                      # Published bundle assets
├── scripts/
│   └── build-zip-release.mjs    # Standalone public release builder
├── src/
│   ├── php/                     # Extension implementation (PHP, PSR-4 classes)
│   │   ├── Backend/
│   │   ├── Bootstrap/
│   │   ├── ContaoManager/
│   │   ├── Controller/
│   │   ├── Cron/
│   │   ├── Decoder/
│   │   ├── Domain/
│   │   ├── Exception/
│   │   ├── Listener/
│   │   ├── Migration/
│   │   ├── Repository/
│   │   ├── Security/
│   │   └── Service/
│   └── ui/admin/                # React + TypeScript + Vite
├── templates/                   # Back end template
├── translations/                # Back end translations
├── composer.json                # Composer package definition
├── package.json                 # Build scripts and extension version
├── package-lock.json            # Locked npm dependency graph
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

---

## FAQ

<details>
<summary><strong>Is a vera[tag] account required?</strong></summary>

Yes. The extension connects a Contao installation to a channel on the external vera[tag] platform. You need the relevant channel and API key to synchronize disclosures.

</details>

<details>
<summary><strong>Do I need to enable push synchronization?</strong></summary>

No. Pull synchronization runs independently. Push synchronization is an optional mechanism for receiving platform changes more directly.

</details>

<details>
<summary><strong>Do disclosures update automatically?</strong></summary>

Yes, once the cron entry exists. Contao's cron checks what is due and the extension pulls every 45 minutes. Without a cron entry Contao can only run jobs when visitors trigger them, so updates on a quiet site may be late. Push updates arrive without waiting for cron, once push is enabled and configured.

</details>

<details>
<summary><strong>How do I check that the cron runs?</strong></summary>

Run `php vendor/bin/contao-console contao:cron` once by hand to see that it succeeds, then open **Synchronization** later and compare the time of the last pull. With a working cron entry that time advances about every 45 minutes.

</details>

<details>
<summary><strong>Domain verification fails although the file is configured. Why?</strong></summary>

The platform fetches `https://your-site/.well-known/veratag-verify-{token}.txt` from the outside. Make sure no web-server rule, firewall, redirect or maintenance page blocks the `/.well-known/` path, and that the file survived your last deployment.

</details>

<details>
<summary><strong>How do I disable script execution in the render-script folder?</strong></summary>

In Apache, deny PHP files for `public/veratag/render-scripts`, for example with `<FilesMatch "\.(php|phtml|phar)$">Require all denied</FilesMatch>` in the site configuration. In nginx, do not route that folder to PHP-FPM.

</details>

<details>
<summary><strong>Does the extension change my pages or articles?</strong></summary>

No. It keeps its own data in separate database tables and adds disclosure markup to the rendered HTML only.

</details>

<details>
<summary><strong>How do I disconnect?</strong></summary>

**Settings → Remove Extension Connection to the vera[tag] Platform** deletes the locally stored disclosures, keys, verification file and renderer scripts, and asks the platform to remove the push configuration. If the platform does not confirm that removal, the extension tells you. Other data on the vera[tag] platform is not deleted.

</details>

<details>
<summary><strong>What happens if my extension version is no longer supported?</strong></summary>

The admin UI includes a compatibility check against the vera[tag] backend. When the backend reports an unsupported version, the extension shows an update-required screen instead of opening the normal admin pages.

</details>

---

## Contributing and reporting issues

Source transparency is an important part of vera[tag]. You can inspect the implementation, reproduce the release build, and use this repository to discuss code-level issues or potential improvements. Please [open an issue](https://github.com/kladero/veratag-contao-extension/issues) for bug reports. See [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for release notes.

For a useful report, include your Contao and PHP versions, the vera[tag] extension version, the affected back end page or feature, and steps to reproduce the problem. **Redact all credentials and personal data.**

**Security issues:** Please report suspected vulnerabilities privately to Kladero GmbH through the [official company website](https://kladero.com), rather than publicly disclosing exploit details in an issue.

## Licensing and trademarks

The Contao extension is published under the **GNU General Public License, version 2 or later**. See [`LICENSE`](LICENSE) for the complete license text.

Additional details:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) lists relevant third-party components and their licenses.
- [`TRADEMARKS.md`](TRADEMARKS.md) explains the trademark and branding status of **vera[tag]** and **Kladero**.
- The extension is an integration with the separately operated vera[tag] service. Publishing the extension source does not mean that the service itself is part of this repository.

---

<div align="center">
  <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="155">
  <p><strong>Content transparency, connected.</strong></p>
  <p>
    Developed and maintained by <a href="https://kladero.com"><strong>Kladero GmbH</strong></a>.<br>
    <a href="https://vera-tag.com">vera-tag.com</a>
  </p>
</div>
