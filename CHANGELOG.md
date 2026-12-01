# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.1.2] - 2026-12-01

### Fixed
- The author's email is no longer blocked by a bad copy address. Previously the journal contact
  email (and any extra BCC addresses) were added to the same message, and one rejected address
  (for example `550 No such recipient here`) made the mail server refuse the whole message,
  author included. The author now gets their own message; each copy is sent separately and a
  failed copy is shown as a warning on the Letters page.

## [1.1.1] - 2026-12-01

### Fixed
- **"Access Denied" on the PDF download and verification links.** These two public pages were
  protected by a login check and never marked as role-checked, so OJS refused them for everyone.
  They now use OJS's public access policy: the secret download link and the QR code work without
  an account.
- **Email reported as sent when nothing was delivered.** OJS's mailer swallows transport errors
  (SMTP login, rejected sender or recipient) and only logs them, so the plugin recorded "sent"
  regardless. It now waits for OJS's "message sent" event; otherwise the letter is marked
  *failed* and the Letters page shows the mail server's reason. Sandbox mode is reported too.
- The text `##plugins.generic.acceptanceLetter.downloads##` in the Email column of the Letters page.

### Added
- **Send from** (Email tab, optional): use another sender address when your mail server rejects
  the journal contact email.
- Letter emails are now created with the journal and manuscript, as OJS's own emails are, so
  per-journal mail settings such as the envelope sender apply.

## [1.1.0] - 2026-11-26

### Added
- Setup checklist on the settings page and a reminder banner on the Letters page.
- Five-tab settings page (When to send, Email, Letter, Signature & look, Payment) with the
  settings page remembering the tab you were on.
- Click-to-insert placeholder tags, grouped by Author / Manuscript / Journal / Letter / Signatory / Payment.
- "Save and send a test email to me" (sample email with the sample PDF attached).
- `tests/run.php`, GitHub Actions CI and a release build script.

### Changed
- Styles and scripts moved to `css/acceptanceLetter.css` and `js/acceptanceLetter.js`.
  OJS's backend (Vue) discards `<style>` and `<script>` tags written inside page templates,
  which left the 1.0.x pages unstyled.
- Rarely used options are folded into "Advanced options".

## [1.0.1] - 2026-11-26

### Fixed
- Fatal error `in_array(): Argument #2 ($haystack) must be of type array, null given` when opening the
  Letters or Settings page. The page handler now calls `setupTemplate()`, which assigns the `userRoles`
  variable that OJS's backend layout needs.

## [1.0.0] - 2026-11-25

### Added
- Letter of Acceptance issued when a manuscript is sent to production (or accepted, configurable):
  one-page PDF with letterhead, details table, scanned signature (paper background removed automatically)
  and a QR code to a public verification page.
- Personalised email to the corresponding author with the PDF attached and a download link.
- Letters page: resend, rebuild, revoke / restore, manual issue for existing manuscripts.
- Optional article processing charge wording with amounts, due date and payment instructions.
- Customisable subject, email, letter text, footer, accent colour, typeface, paper size and logo.
