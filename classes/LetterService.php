<?php

/**
 * @file classes/LetterService.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class LetterService
 *
 * @brief Business logic: collects the data, issues the letter, builds the PDF, sends the email.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use APP\core\Application;
use APP\decision\Decision;
use APP\facades\Repo;
use APP\plugins\generic\acceptanceLetter\AcceptanceLetterPlugin;
use APP\submission\Submission;
use Exception;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PKP\mail\Mailable;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\Core;
use PKP\log\SubmissionEmailLogEventType;

class LetterService
{
    public function __construct(private AcceptanceLetterPlugin $plugin, private LetterRepository $repo)
    {
    }

    // ------------------------------------------------------------------
    // Settings and storage
    // ------------------------------------------------------------------

    /**
     * Stored settings merged over defaults.
     */
    public function settings(int $contextId): array
    {
        $out = [];
        foreach (Defaults::schema() as $key => [$default, $type]) {
            $stored = $this->plugin->getSetting($contextId, $key);
            $out[$key] = $stored === null ? $default : $this->cast($stored, $type);
        }

        return $out;
    }

    public function cast($value, string $type)
    {
        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $value,
            default => (string) $value,
        };
    }

    public function storageDir(int $contextId): string
    {
        return rtrim(Config::getVar('files', 'files_dir'), '/') . '/acceptanceLetter/' . $contextId;
    }

    public function imagePath(int $contextId, string $kind): ?string
    {
        $file = $this->plugin->getSetting($contextId, $kind . 'File');
        if (!$file || !preg_match('/^[a-z0-9_.-]+\.png$/i', $file)) {
            return null;
        }
        $path = $this->storageDir($contextId) . '/' . $file;

        return is_file($path) ? $path : null;
    }

    public function letterPath(object $row): string
    {
        return $this->storageDir((int) $row->context_id) . '/letters/' . (int) $row->letter_id . '.pdf';
    }

    // ------------------------------------------------------------------
    // Issuing
    // ------------------------------------------------------------------

    /**
     * Create (or return the existing) letter for a submission, generate the PDF and optionally email it.
     *
     * @param string $issuedBy 'auto' or a user id
     * @param bool $send Whether to email the author
     */
    public function issue(Submission $submission, Context $context, string $issuedBy, bool $send): object
    {
        $contextId = (int) $context->getId();
        $settings = $this->settings($contextId);

        $row = $this->repo->getBySubmission($contextId, (int) $submission->getId());
        if ($row && $issuedBy === 'auto') {
            // Automatic trigger fired again (e.g. back-and-forth between stages): never duplicate or re-send.
            return $row;
        }
        $isNew = !$row;

        if ($isNew) {
            $publication = $submission->getCurrentPublication();
            $author = $this->correspondingAuthor($submission);
            $id = $this->repo->insert([
                'context_id' => $contextId,
                'submission_id' => (int) $submission->getId(),
                'publication_id' => $publication?->getId(),
                'letter_number' => 'pending',
                'verification_code' => $this->repo->newVerificationCode(),
                'download_token' => $this->repo->newDownloadToken(),
                'recipient_name' => $author?->getFullName(),
                'recipient_email' => $author?->getEmail(),
                'date_accepted' => $this->acceptanceDate($submission),
                'date_generated' => Core::getCurrentDate(),
                'email_status' => 'pending',
                'issued_by' => $issuedBy,
            ]);
            $row = $this->repo->get($contextId, $id);
            $this->repo->update($id, ['letter_number' => $this->letterNumber($settings, $context, $submission, $row)]);
            $row = $this->repo->get($contextId, $id);
        }

        $this->generate($row, $submission, $context);

        if ($send && ($issuedBy !== 'auto' || $settings['autoSend'])) {
            $this->sendEmail($row, $submission, $context);
            $row = $this->repo->get($contextId, (int) $row->letter_id);
        }

        return $row;
    }

    /**
     * (Re)build the PDF for an existing letter row and store it privately.
     */
    public function generate(object $row, Submission $submission, Context $context): string
    {
        $pdf = $this->renderPdf($submission, $context, $row);
        $path = $this->letterPath($row);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new Exception('Cannot create the letter storage directory: ' . $dir);
        }
        if (file_put_contents($path, $pdf) === false) {
            throw new Exception('Cannot write the letter PDF: ' . $path);
        }
        $this->repo->update((int) $row->letter_id, [
            'file_name' => 'Acceptance_Letter_' . $submission->getId() . '.pdf',
            'date_generated' => Core::getCurrentDate(),
        ]);

        return $path;
    }

    // ------------------------------------------------------------------
    // Email
    // ------------------------------------------------------------------

    public function sendEmail(object $row, Submission $submission, Context $context): bool
    {
        $contextId = (int) $context->getId();
        $settings = $this->settings($contextId);
        $request = Application::get()->getRequest();

        try {
            $to = trim((string) $row->recipient_email);
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('The corresponding author has no valid email address.');
            }

            [$vars, $flags] = $this->buildVars($submission, $context, $row, $settings);
            $subject = TemplateEngine::renderText($settings['emailSubject'], $vars, $flags);
            $bodyTpl = $this->expandApc($settings['emailBody'], $settings);
            $body = TemplateEngine::renderHtml($bodyTpl, $vars, $flags, true);

            $attach = null;
            if ($settings['attachPdf']) {
                $attach = $this->letterPath($row);
                if (!is_file($attach)) {
                    $this->generate($row, $submission, $context);
                }
            }
            $replyTo = trim((string) $settings['emailReplyTo']);

            $make = function (string $address, string $name, string $subjectLine) use ($context, $submission, $settings, $body, $attach, $replyTo): LetterMailable {
                $m = new LetterMailable($context, $submission);
                $m->from(...$this->fromAddress($context, $settings))
                    ->to($address, $name)
                    ->subject($subjectLine)
                    ->body($body);
                if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                    $m->replyTo($replyTo);
                }
                if ($attach) {
                    $m->attach($attach, ['as' => 'Acceptance_Letter_' . $submission->getId() . '.pdf', 'mime' => 'application/pdf']);
                }

                return $m;
            };

            // The author's email goes out on its own, so a bad copy address can never stop it.
            $mailable = $make($to, (string) $row->recipient_name, $subject);
            $this->deliver($mailable);

            try {
                Repo::emailLogEntry()->logMailable(
                    SubmissionEmailLogEventType::EDITOR_NOTIFY_AUTHOR,
                    $mailable,
                    $submission
                );
            } catch (\Throwable $e) {
                error_log('[acceptanceLetter] email log failed: ' . $e->getMessage());
            }

            // Copies (journal contact, extra addresses): one message each; a failure is only a warning.
            $copies = [];
            if ($settings['copyContact']) {
                $copies[] = (string) $context->getData('contactEmail');
            }
            foreach (preg_split('/[,;\s]+/', (string) $settings['bccAddresses'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $addr) {
                $copies[] = $addr;
            }
            $warnings = [];
            foreach (array_diff(array_unique(array_filter($copies, fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))), [$to]) as $copyTo) {
                try {
                    $this->deliver($make($copyTo, '', '[Copy] ' . $subject));
                } catch (\Throwable $e) {
                    error_log('[acceptanceLetter] copy to ' . $copyTo . ' failed: ' . $e->getMessage());
                    $warnings[] = 'The author was emailed, but the copy to ' . $copyTo . ' failed: ' . $e->getMessage();
                }
            }

            $this->repo->update((int) $row->letter_id, [
                'email_status' => 'sent',
                'email_error' => $warnings ? mb_substr(implode(' ', $warnings), 0, 1000) : null,
                'date_emailed' => Core::getCurrentDate(),
                'email_count' => ((int) $row->email_count) + 1,
            ]);

            return true;
        } catch (\Throwable $e) {
            error_log('[acceptanceLetter] sending failed for submission ' . $submission->getId() . ': ' . $e->getMessage());
            $this->repo->update((int) $row->letter_id, [
                'email_status' => 'failed',
                'email_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            return false;
        }
    }

    // ------------------------------------------------------------------
    // Delivery
    // ------------------------------------------------------------------

    /**
     * Sender of the letter emails: the override from the settings, else the journal contact.
     *
     * @return array{0: string, 1: string}
     */
    private function fromAddress(Context $context, array $settings): array
    {
        $name = (string) ($context->getData('contactName') ?: $context->getLocalizedName());
        $override = trim((string) ($settings['emailFrom'] ?? ''));
        if ($override !== '' && filter_var($override, FILTER_VALIDATE_EMAIL)) {
            return [$override, (string) $context->getLocalizedName()];
        }

        return [(string) $context->getData('contactEmail'), $name];
    }

    /**
     * Shared counter fed by Laravel's MessageSent event (registered once per request).
     */
    private static function sendProbe(): object
    {
        static $probe = null;
        if ($probe === null) {
            $probe = (object) ['armed' => false, 'sent' => 0, 'works' => false];
            $class = 'Illuminate\\Mail\\Events\\MessageSent';
            if (class_exists($class)) {
                try {
                    Event::listen($class, function () use ($probe): void {
                        if ($probe->armed) {
                            $probe->sent++;
                        }
                    });
                    $probe->works = true;
                } catch (\Throwable $e) {
                    error_log('[acceptanceLetter] cannot listen for sent mail: ' . $e->getMessage());
                }
            }
        }

        return $probe;
    }

    /**
     * Send a mailable and make sure it really left OJS.
     *
     * OJS's mailer swallows transport errors (wrong SMTP login, rejected sender or recipient,
     * unreachable server) and only writes them to the PHP error log, so Mail::send() "succeeds"
     * even when nothing was sent. Here we watch for the "message sent" event and capture
     * whatever the mailer logged, so a failure is reported with its real reason.
     *
     * @throws Exception when the message was not sent
     */
    private function deliver(Mailable $mailable): void
    {
        if (Config::getVar('general', 'sandbox', false)) {
            throw new Exception('OJS is in sandbox mode ([general] sandbox = On in config.inc.php), so emails are only written to the log and never sent.');
        }

        $probe = self::sendProbe();
        $probe->sent = 0;
        $probe->armed = $probe->works;

        $logFile = @tempnam(sys_get_temp_dir(), 'alm');
        $previous = (string) ini_get('error_log');
        if ($logFile) {
            @ini_set('error_log', $logFile);
        }

        try {
            Mail::send($mailable);
        } finally {
            $probe->armed = false;
            if ($logFile) {
                if ($previous !== '') {
                    @ini_set('error_log', $previous);
                } else {
                    @ini_restore('error_log');
                }
            }
        }

        $logged = '';
        if ($logFile) {
            $logged = (string) @file_get_contents($logFile);
            @unlink($logFile);
        }

        if ($probe->works && $probe->sent < 1) {
            throw new Exception($this->describeMailFailure($logged));
        }
    }

    private function describeMailFailure(string $logged): string
    {
        $lines = [];
        foreach (preg_split('/\R/', $logged) ?: [] as $line) {
            // Drop the "[01-Dec-2026 10:00:00 UTC] PHP ..." prefix and the sandbox notice.
            $line = trim((string) preg_replace('/^\[[^\]]*\]\s*(PHP\s+\w+:\s*)?/', '', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        $reason = trim(implode(' ', array_slice($lines, -3)));
        if ($reason === '') {
            return 'OJS did not confirm that the message was sent. It may have been blocked by another plugin or by the mail settings in config.inc.php. Check the PHP error log.';
        }

        return 'The mail server did not accept the message: ' . mb_substr($reason, 0, 600);
    }

    // ------------------------------------------------------------------
    // PDF
    // ------------------------------------------------------------------

    public function renderPdf(Submission $submission, Context $context, object $row, ?array $settingsOverride = null): string
    {
        $contextId = (int) $context->getId();
        $settings = $settingsOverride ?? $this->settings($contextId);
        [$vars, $flags] = $this->buildVars($submission, $context, $row, $settings, true);
        $flags['hasApc'] = $flags['hasApc'] && !empty($settings['apcInLetter']);

        return $this->renderPdfFromBag($contextId, $settings, $vars, $flags, $this->details($submission, $context, $row, $vars, $settings), (string) $row->verification_code);
    }

    /**
     * Shared by real letters and by the settings-page preview.
     */
    public function renderPdfFromBag(int $contextId, array $settings, array $vars, array $flags, array $details, string $code, ?string $watermark = null): string
    {
        $logo = $this->imagePath($contextId, 'logo');
        if (!$logo && $settings['useJournalLogo']) {
            $logo = $this->journalLogoPath($contextId);
        }

        return (new LetterRenderer())->render([
            'watermark' => $watermark,
            'settings' => $settings,
            'vars' => $vars,
            'flags' => $flags,
            'signaturePath' => $this->imagePath($contextId, 'signature'),
            'logoPath' => $logo,
            'verificationUrl' => $vars['verificationUrl'],
            'bodyTemplate' => $this->expandApc($settings['letterBody'], $settings),
            'details' => $details,
            'tempDir' => $this->storageDir($contextId) . '/tmp',
        ]);
    }

    /**
     * Invented manuscript data used by the preview and the test email.
     *
     * @return array{0: array, 1: array, 2: array, 3: array, 4: object} [vars, flags, details, settings, row]
     */
    public function sampleBag(Context $context): array
    {
        $contextId = (int) $context->getId();
        $settings = $this->settings($contextId);
        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $now = Core::getCurrentDate();

        $row = (object) [
            'letter_number' => TemplateEngine::renderText($settings['letterNumberFormat'], [
                'journalAcronym' => $this->acronym($context), 'year' => date('Y'), 'month' => date('m'), 'submissionId' => '1001', 'letterId' => '0001',
            ]),
            'verification_code' => 'SAMPLE000000',
            'download_token' => str_repeat('a', 48),
            'date_accepted' => $now,
            'date_generated' => $now,
        ];
        $apcAmount = $this->money($settings['apcAmount'], $settings['apcCurrency']);
        $apcDiscount = $this->money($settings['apcDiscountedAmount'], $settings['apcCurrency']);
        $due = $settings['apcDueDays'] > 0 ? date($settings['dateFormat'] ?: 'F j, Y', strtotime('+' . (int) $settings['apcDueDays'] . ' days')) : '';
        $title = 'A Sample Manuscript Title Showing How Your Letter Will Look';
        $page = fn (string $op, string $arg) => $dispatcher->url($request, Application::ROUTE_PAGE, $context->getPath(), 'acceptanceLetter', $op, [$arg]);
        $vars = [
            'authorName' => 'Jane Sample', 'authorGivenName' => 'Jane', 'authorFamilyName' => 'Sample',
            'authorNames' => 'Jane Sample, John Example', 'authorEmail' => 'jane@example.org',
            'submissionId' => '1001', 'manuscriptTitle' => $title,
            'journalName' => (string) $context->getLocalizedName(), 'journalAcronym' => $this->acronym($context),
            'journalUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, $context->getPath()),
            'issn' => (string) ($context->getData('onlineIssn') ?: $context->getData('printIssn')),
            'contactName' => (string) $context->getData('contactName'), 'contactEmail' => (string) $context->getData('contactEmail'),
            'dateSubmitted' => $this->formatDate(date('Y-m-d', strtotime('-60 days')), $settings),
            'dateAccepted' => $this->formatDate($now, $settings), 'letterDate' => $this->formatDate($now, $settings),
            'letterNumber' => $row->letter_number, 'verificationCode' => $row->verification_code,
            'verificationUrl' => $page('verify', $row->verification_code),
            'downloadUrl' => $page('download', $row->download_token),
            'signatoryName' => (string) $settings['signatoryName'], 'signatoryTitle' => (string) $settings['signatoryTitle'],
            'apcAmount' => $apcAmount, 'apcDiscountedAmount' => $apcDiscount, 'apcCurrency' => (string) $settings['apcCurrency'],
            'apcDueDate' => $due, 'paymentInstructions' => trim((string) $settings['paymentInstructions']),
            'letterTitle' => (string) $settings['letterTitle'],
        ];
        $flags = [
            'hasApc' => !empty($settings['apcEnabled']) && $apcAmount !== '',
            'hasDiscount' => $apcDiscount !== '', 'hasDueDate' => $due !== '',
            'hasPaymentInstructions' => $vars['paymentInstructions'] !== '', 'hasSignatory' => $vars['signatoryName'] !== '', 'hasDoi' => false,
        ];
        $details = [
            __('plugins.generic.acceptanceLetter.field.manuscriptNumber') => '1001',
            __('plugins.generic.acceptanceLetter.field.manuscriptTitle') => $title,
            __('plugins.generic.acceptanceLetter.field.authors') => $vars['authorNames'],
            __('plugins.generic.acceptanceLetter.field.journal') => $vars['journalName'],
            __('plugins.generic.acceptanceLetter.field.dateSubmitted') => $vars['dateSubmitted'],
            __('plugins.generic.acceptanceLetter.field.dateAccepted') => $vars['dateAccepted'],
        ];

        return [$vars, $flags, $details, $settings, $row];
    }

    /**
     * Sample letter for the settings page: invented manuscript, real saved settings, SAMPLE watermark.
     */
    public function renderPreview(Context $context): string
    {
        [$vars, $flags, $details, $settings, $row] = $this->sampleBag($context);
        $flags['hasApc'] = $flags['hasApc'] && !empty($settings['apcInLetter']);

        return $this->renderPdfFromBag((int) $context->getId(), $settings, $vars, $flags, $details, $row->verification_code, 'SAMPLE');
    }

    /**
     * Send the sample email (with the sample PDF) to a manager so they can check the real thing in their inbox.
     *
     * @throws Exception when the email cannot be sent
     */
    public function sendTestEmail(Context $context, string $toEmail, string $toName): void
    {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Your account has no valid email address.');
        }
        [$vars, $flags, $details, $settings, $row] = $this->sampleBag($context);
        $vars['authorName'] = $toName !== '' ? $toName : $vars['authorName'];

        $subject = '[TEST] ' . TemplateEngine::renderText($settings['emailSubject'], $vars, $flags);
        $body = TemplateEngine::renderHtml($this->expandApc($settings['emailBody'], $settings), $vars, $flags, true);

        $mailable = new LetterMailable($context);
        $mailable
            ->from(...$this->fromAddress($context, $settings))
            ->to($toEmail, $toName)
            ->subject($subject)
            ->body($body);

        if ($settings['attachPdf']) {
            $letterFlags = $flags;
            $letterFlags['hasApc'] = $flags['hasApc'] && !empty($settings['apcInLetter']);
            $pdf = $this->renderPdfFromBag((int) $context->getId(), $settings, $vars, $letterFlags, $details, $row->verification_code, 'SAMPLE');
            $mailable->attachData($pdf, 'Acceptance_Letter_SAMPLE.pdf', ['mime' => 'application/pdf']);
        }

        $this->deliver($mailable);
    }

    private function journalLogoPath(int $contextId): ?string
    {
        try {
            $context = app()->get('context')->get($contextId);
            $logo = $context?->getLocalizedData('pageHeaderLogoImage');
            if (is_array($logo) && !empty($logo['uploadName'])) {
                $public = Config::getVar('files', 'public_files_dir');
                $path = rtrim($public, '/') . '/journals/' . $contextId . '/' . $logo['uploadName'];
                if (is_file($path) && @getimagesize($path)) {
                    $info = getimagesize($path);
                    if (in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                        return $path;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Logo is optional.
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    public function expandApc(string $template, array $settings): string
    {
        return str_replace('{apcText}', (string) $settings['apcText'], $template);
    }

    public function correspondingAuthor(Submission $submission): ?object
    {
        $publication = $submission->getCurrentPublication();
        if (!$publication) {
            return null;
        }
        $authors = $publication->getData('authors');
        if (!$authors || $authors->isEmpty()) {
            return null;
        }
        $primaryId = $publication->getData('primaryContactId');
        $primary = $primaryId ? $authors->first(fn ($a) => (int) $a->getId() === (int) $primaryId) : null;

        return $primary ?: $authors->first();
    }

    /**
     * Date of the most recent acceptance decision, falling back to now.
     */
    public function acceptanceDate(Submission $submission): string
    {
        try {
            $decisions = Repo::decision()->getCollector()
                ->filterBySubmissionIds([$submission->getId()])
                ->filterByDecisionTypes([Decision::ACCEPT, Decision::SKIP_EXTERNAL_REVIEW])
                ->getMany();
            $latest = null;
            foreach ($decisions as $decision) {
                $d = $decision->getData('dateDecided');
                if ($d && ($latest === null || $d > $latest)) {
                    $latest = $d;
                }
            }
            if ($latest) {
                return $latest;
            }
        } catch (\Throwable $e) {
            error_log('[acceptanceLetter] acceptanceDate: ' . $e->getMessage());
        }

        return Core::getCurrentDate();
    }

    private function letterNumber(array $settings, Context $context, Submission $submission, object $row): string
    {
        $when = strtotime((string) $row->date_accepted) ?: time();
        $vars = [
            'journalAcronym' => $this->acronym($context),
            'year' => date('Y', $when),
            'month' => date('m', $when),
            'submissionId' => (string) $submission->getId(),
            'letterId' => str_pad((string) $row->letter_id, 4, '0', STR_PAD_LEFT),
        ];

        return TemplateEngine::renderText($settings['letterNumberFormat'], $vars);
    }

    private function acronym(Context $context): string
    {
        $a = (string) $context->getLocalizedData('acronym');

        return $a !== '' ? $a : strtoupper((string) $context->getPath());
    }

    public function formatDate(?string $date, array $settings): string
    {
        $t = $date ? strtotime($date) : time();

        return date($settings['dateFormat'] ?: 'F j, Y', $t ?: time());
    }

    /**
     * @return array{0: array, 1: array} [placeholder values, conditional flags]
     */
    public function buildVars(Submission $submission, Context $context, object $row, array $settings, bool $forLetter = false): array
    {
        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $publication = $submission->getCurrentPublication();
        $author = $this->correspondingAuthor($submission);
        $authors = $publication ? $publication->getData('authors') : null;
        $authorNames = $authors ? $authors->map(fn ($a) => $a->getFullName())->values()->all() : [];

        $accepted = $row->date_accepted ?? null;
        $journalUrl = $dispatcher->url($request, Application::ROUTE_PAGE, $context->getPath());
        $verifyUrl = $dispatcher->url($request, Application::ROUTE_PAGE, $context->getPath(), 'acceptanceLetter', 'verify', [$row->verification_code]);
        $downloadUrl = $dispatcher->url($request, Application::ROUTE_PAGE, $context->getPath(), 'acceptanceLetter', 'download', [$row->download_token]);

        $apcAmount = $this->money($settings['apcAmount'], $settings['apcCurrency']);
        $apcDiscount = $this->money($settings['apcDiscountedAmount'], $settings['apcCurrency']);
        $dueDate = '';
        if ($settings['apcDueDays'] > 0 && $accepted) {
            $dueDate = date($settings['dateFormat'] ?: 'F j, Y', strtotime($accepted . ' +' . (int) $settings['apcDueDays'] . ' days'));
        }

        $vars = [
            'authorName' => $author ? $author->getFullName() : '',
            'authorGivenName' => $author ? (string) $author->getLocalizedGivenName() : '',
            'authorFamilyName' => $author ? (string) $author->getLocalizedFamilyName() : '',
            'authorNames' => implode(', ', $authorNames),
            'authorEmail' => $author ? (string) $author->getEmail() : '',
            'submissionId' => (string) $submission->getId(),
            'manuscriptTitle' => $publication ? (string) $publication->getLocalizedTitle(null, 'text') : '',
            'journalName' => (string) $context->getLocalizedName(),
            'journalAcronym' => $this->acronym($context),
            'journalUrl' => $journalUrl,
            'issn' => (string) ($context->getData('onlineIssn') ?: $context->getData('printIssn')),
            'contactName' => (string) $context->getData('contactName'),
            'contactEmail' => (string) $context->getData('contactEmail'),
            'dateSubmitted' => $this->formatDate($submission->getData('dateSubmitted'), $settings),
            'dateAccepted' => $this->formatDate($accepted, $settings),
            'letterDate' => $this->formatDate($row->date_generated ?? null, $settings),
            'letterNumber' => (string) $row->letter_number,
            'verificationCode' => (string) $row->verification_code,
            'verificationUrl' => $verifyUrl,
            'downloadUrl' => $downloadUrl,
            'signatoryName' => (string) $settings['signatoryName'],
            'signatoryTitle' => (string) $settings['signatoryTitle'],
            'apcAmount' => $apcAmount,
            'apcDiscountedAmount' => $apcDiscount,
            'apcCurrency' => (string) $settings['apcCurrency'],
            'apcDueDate' => $dueDate,
            'paymentInstructions' => trim((string) $settings['paymentInstructions']),
            'letterTitle' => TemplateEngine::renderText((string) $settings['letterTitle'], []),
        ];
        $flags = [
            'hasApc' => !empty($settings['apcEnabled']) && $apcAmount !== '',
            'hasDiscount' => $apcDiscount !== '',
            'hasDueDate' => $dueDate !== '',
            'hasPaymentInstructions' => $vars['paymentInstructions'] !== '',
            'hasSignatory' => $vars['signatoryName'] !== '',
            'hasDoi' => false,
        ];

        return [$vars, $flags];
    }

    public function details(Submission $submission, Context $context, object $row, array $vars, array $settings): array
    {
        $authors = $vars['authorNames'];
        if (empty($settings['showAllAuthors']) && $vars['authorName'] !== '') {
            $authors = $vars['authorName'];
        }

        return [
            __('plugins.generic.acceptanceLetter.field.manuscriptNumber') => $vars['submissionId'],
            __('plugins.generic.acceptanceLetter.field.manuscriptTitle') => $vars['manuscriptTitle'],
            __('plugins.generic.acceptanceLetter.field.authors') => $authors,
            __('plugins.generic.acceptanceLetter.field.journal') => $vars['journalName'],
            __('plugins.generic.acceptanceLetter.field.dateSubmitted') => $vars['dateSubmitted'],
            __('plugins.generic.acceptanceLetter.field.dateAccepted') => $vars['dateAccepted'],
        ];
    }

    private function money(string $amount, string $currency): string
    {
        $amount = trim($amount);

        return $amount === '' ? '' : trim($amount . ' ' . $currency);
    }
}
