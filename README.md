# Acceptance Letter for OJS

An [Open Journal Systems](https://pkp.sfu.ca/software/ojs/) 3.5 plugin that issues a signed **Letter of Acceptance** the moment a manuscript is sent to production, and emails it to the author.

<p align="center">
  <img src="docs/sample-letter.png" alt="Sample Letter of Acceptance: letterhead, manuscript details table, body text, signature and QR code" width="520">
</p>

*A sample letter made from fictional data. The letterhead, wording, colours, typeface, signature and logo are all configurable.*

## Features

- **Automatic.** When an editor records *Send to Production* (or *Accept*, your choice), the plugin creates the letter and emails the corresponding author. One letter per manuscript; repeating the decision never duplicates or re-sends.
- **Personalised email** with the PDF attached and a private download link. The subject and message are yours to edit, with placeholders such as `{authorName}` and `{manuscriptTitle}`.
- **PDF letter** built with the mPDF library that already ships with OJS: letterhead, manuscript details table, body text, signature, footer and a QR code.
- **Scanned signature.** Upload a scan or photo of the signatory's signature. The white paper background is removed automatically so it sits cleanly on the letter, and the image is cropped and re-encoded.
- **Public verification page** (the QR code target) that confirms a letter is genuine, or shows that it was revoked. It never shows email addresses.
- **Letters page** for editors: email status, downloads, resend, rebuild the PDF, revoke or restore, and issue a letter by hand for manuscripts that were already in production.
- **Optional article processing charge** wording with amount, reduced amount, due date and payment instructions, in the email and optionally on the letter.
- **Easy to set up.** A setup checklist, five tabs, click-to-insert placeholder tags, a live preview and a "send me a test email" button.
- **Safe.** A failed email never blocks the editorial decision. Letters are stored outside the web root, forms are CSRF-protected, and all user text is escaped.
- **Unicode-ready.** Bundled fonts cover Latin diacritics (for example Yoruba, French, Portuguese).

## Requirements

- OJS **3.5.x**, PHP 8.2 or newer with the `gd` and `mbstring` extensions (both are required by OJS anyway)
- A working mail setup in `config.inc.php`

mPDF ships with OJS 3.5. Its optional QR add-on does not, so a small LGPL package is bundled in `lib/`.

## Install

**Option A: upload the release.**
1. Download `acceptanceLetter-<version>.tar.gz` from the [Releases](../../releases) page.
2. In OJS go to *Settings → Website → Plugins → Upload A New Plugin* and choose the file.

**Option B: from source.**
```bash
cd /path/to/ojs/plugins/generic
git clone https://github.com/<your-account>/ojs-acceptance-letter.git acceptanceLetter
```
The folder **must** be named `acceptanceLetter`.

Then enable **Acceptance Letter** under *Settings → Website → Plugins → Installed Plugins → Generic Plugins*. The database table is created on first enable.

> Try it on a staging copy first, and back up your database before enabling it on a live journal.

## First-time setup

1. Open **Acceptance Letters** in the left menu, then **Settings**.
2. Follow the **setup checklist** at the top: signatory name, signature scan, journal contact email.
3. Work through the tabs: **When to send**, **Email**, **Letter**, **Signature & look**, **Payment** (optional).
4. Press **Save and send a test email to me** and check your inbox. The live preview on the right shows the letter.

## How it works

1. An editor records the *Send to Production* decision.
2. The plugin builds one PDF per manuscript, stores it in `files_dir/acceptanceLetter/<journalId>/letters/`, and records it in the `acceptance_letters` table.
3. The corresponding author (the submission's primary contact, or the first author if none is set) receives the email. It is logged in the submission's activity log.
4. If sending fails, the letter still exists and the Letters page shows the reason and a **Resend email** button.

## Placeholders

Use these in the subject, email, letter text and footer:

| Group | Placeholders |
| --- | --- |
| Author | `{authorName}` `{authorGivenName}` `{authorFamilyName}` `{authorNames}` `{authorEmail}` |
| Manuscript | `{submissionId}` `{manuscriptTitle}` `{dateSubmitted}` `{dateAccepted}` |
| Journal | `{journalName}` `{journalAcronym}` `{journalUrl}` `{issn}` `{contactName}` `{contactEmail}` |
| Letter | `{letterNumber}` `{letterDate}` `{verificationCode}` `{verificationUrl}` `{downloadUrl}` |
| Signatory | `{signatoryName}` `{signatoryTitle}` |
| Payment | `{apcAmount}` `{apcDiscountedAmount}` `{apcCurrency}` `{apcDueDate}` `{paymentInstructions}` `{apcText}` |

Text syntax: a blank line starts a new paragraph; `**bold**`; and `[[hasApc]]…[[/hasApc]]` keeps the enclosed text only when that information exists (`hasApc`, `hasDiscount`, `hasDueDate`, `hasPaymentInstructions`, `hasSignatory`).

## Security and privacy

- Letters are private. They are served through a secret 192-bit link (the one in the email) or to Journal Managers and Site Administrators.
- The verification page shows the letter number, manuscript number and title, the corresponding author's name, the journal and the dates. **Revoke** a letter to make it report as withdrawn and block its download.
- The signature file is an image of a real signature. Restrict who can read the server's `files_dir`, as you would for any private file.
- Uploaded images are re-encoded rather than stored as sent, and only PNG/JPEG up to 4 MB are accepted.

## Troubleshooting

| Problem | What to check |
| --- | --- |
| The settings page is unstyled | Clear your browser cache and OJS's template cache (*Administration → Clear Template Cache*). The styles are loaded from `css/acceptanceLetter.css`. |
| "PDF library (mPDF) is not available" | OJS dependencies are missing. Check that `lib/pkp/lib/vendor/mpdf/mpdf` exists. |
| Email status says **failed** | The reason is shown on the Letters page; it is the mail server's own message. Typical causes: the sender address (journal contact email) is not allowed by your SMTP account (set **Send from** on the Email tab to the mailbox your SMTP account owns), wrong SMTP login, or `[general] sandbox = On`. Then press **Resend email**. |
| Status says **sent** but the author got nothing | Check the author's spam folder first. Mail from a domain that does not match your server's SPF/DKIM records is often filtered, especially by Gmail. Send from a mailbox on your own domain (**Send from**) and ask your host to set up SPF/DKIM. |
| Warning "the copy to … failed" | The author was emailed. The copy address (journal contact email or an extra address) was rejected by your mail server: fix or remove it under *When to send / Email* settings and the journal contact details. |
| "Access Denied" on the PDF or verify link | Fixed in 1.1.1. Upgrade, then clear *Administration → Clear Template Cache*. |
| No letter after Send to Production | Check *When to send* (the trigger) and that the plugin is enabled for that journal. Use *Issue a letter manually* on the Letters page for older manuscripts. |
| Letters do not appear in the menu | The menu item is shown to Journal Managers and Site Administrators only. |

## Customisation limits

- The interface is English. Add `locale/<xx_YY>/locale.po` to translate it. Email and letter wording are edited in the settings, so they can be in any language you type.
- Rebuilding a letter uses the *current* settings and keeps its number and verification code.
- The PDF is generated during the editor's request (about a second). If that is too slow on your host, switch off automatic sending and send from the Letters page.

## Development

```bash
php tests/run.php                              # template engine and signature processing
php tests/run.php /path/to/vendor/autoload.php # also renders PDFs (needs mpdf/mpdf, e.g. OJS's lib/pkp/lib/vendor/autoload.php)
php tests/check-locale.php                     # every translation key used is defined
scripts/build-release.sh                       # builds dist/acceptanceLetter-<version>.tar.gz
php scripts/make-sample-letter.php /path/to/vendor/autoload.php docs/sample.pdf
```

GitHub Actions lints the code, runs the tests (including PDF rendering) on PHP 8.2 and 8.3, and builds the archive. Pushing a tag such as `v1.1.2` publishes a release with the archive attached; the tag must match `<release>` in `version.xml`.

Layout:

```
AcceptanceLetterPlugin.php   plugin entry: hooks, menu, automatic trigger
classes/                     handler, service, renderer, template engine, signature processor, DB layer
templates/                   Smarty pages (settings, letters, public verification)
css/  js/                    page assets (OJS's backend discards inline <style>/<script>)
locale/en/                   translations
lib/mpdf-qrcode/             bundled QR add-on for mPDF (LGPL)
tests/  scripts/  docs/      tests, build tools, README image
```

## License

GNU General Public License v3.0, the same license as OJS. See [LICENSE](LICENSE).

`lib/mpdf-qrcode` is the [mpdf/qrcode](https://github.com/mpdf/qrcode) package, distributed under the GNU LGPL (its package metadata says 2.1 or later; the license text is in `lib/mpdf-qrcode/LICENSE`). It is bundled unmodified and is compatible with this plugin's GPL-3.0 license.
