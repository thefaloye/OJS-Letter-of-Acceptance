<?php

/**
 * @file classes/AcceptanceLetterHandler.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class AcceptanceLetterHandler
 *
 * @brief Pages:
 *   /acceptanceLetter/index        letters list (managers)
 *   /acceptanceLetter/settings     settings form (managers)
 *   /acceptanceLetter/preview      sample PDF with the saved settings (managers)
 *   /acceptanceLetter/download/T   letter download by secret token (public link in the email)
 *   /acceptanceLetter/verify/CODE  public verification page (QR code target)
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\acceptanceLetter\AcceptanceLetterPlugin;
use APP\template\TemplateManager;
use PKP\core\PKPRequest;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\PKPPublicAccessPolicy;
use PKP\security\Role;

class AcceptanceLetterHandler extends Handler
{
    private const PUBLIC_OPS = ['download', 'verify'];
    private const MANAGER_OPS = ['index', 'settings', 'saveSettings', 'preview', 'issue', 'resend', 'regenerate', 'revoke', 'removeImage'];
    private const PAGE_SIZE = 20;

    public function __construct(private AcceptanceLetterPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN], self::MANAGER_OPS);
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $op = $request->getRouter()->getRequestedOp($request);
        if (in_array($op, self::PUBLIC_OPS, true)) {
            // Download (secret link) and verification (QR code) must work without logging in.
            // A public policy alone is not enough: OJS also insists that role assignments were
            // checked, and there are none for public operations.
            $this->addPolicy(new PKPPublicAccessPolicy($request, self::PUBLIC_OPS));
            $this->markRoleAssignmentsChecked();
        } else {
            $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        }

        return parent::authorize($request, $args, $roleAssignments);
    }

    // ------------------------------------------------------------------
    // Manager pages
    // ------------------------------------------------------------------

    public function index($args, $request)
    {
        $context = $request->getContext();
        $service = $this->plugin->service();
        $repo = new LetterRepository();

        $search = trim((string) $request->getUserVar('search'));
        $page = max(1, (int) $request->getUserVar('page'));
        $total = $repo->count($context->getId(), $search);
        $rows = $repo->getMany($context->getId(), ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE, $search);

        $dispatcher = $request->getDispatcher();
        $items = [];
        foreach ($rows as $row) {
            $submission = Repo::submission()->get((int) $row->submission_id);
            $publication = $submission?->getCurrentPublication();
            $items[] = [
                'id' => (int) $row->letter_id,
                'number' => $row->letter_number,
                'submissionId' => (int) $row->submission_id,
                'title' => $publication ? $publication->getLocalizedTitle(null, 'text') : '—',
                'recipient' => trim($row->recipient_name . ' <' . $row->recipient_email . '>'),
                'generated' => substr((string) $row->date_generated, 0, 10),
                'emailed' => $row->date_emailed ? substr((string) $row->date_emailed, 0, 16) : null,
                'emailStatus' => $row->email_status,
                'emailError' => $row->email_error,
                'emailCount' => (int) $row->email_count,
                'downloads' => (int) $row->download_count,
                'revoked' => (bool) $row->revoked,
                'downloadUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'acceptanceLetter', 'download', [$row->download_token]),
                'verifyUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'acceptanceLetter', 'verify', [$row->verification_code]),
                'workflowUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'dashboard', 'editorial', null, ['workflowSubmissionId' => $row->submission_id]),
            ];
        }

        $templateMgr = $this->backendPage($request, 'plugins.generic.acceptanceLetter.letters');
        $templateMgr->assign([
            'items' => $items,
            'search' => $search,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'total' => $total,
            'notice' => $this->notice($request),
            'settingsUrl' => $this->pageUrl($request, 'settings'),
            'indexUrl' => $this->pageUrl($request, 'index'),
            'checks' => array_filter($this->checklist($request, $service->settings((int) $context->getId())), fn ($c) => !$c['ok']),
            'pdfReady' => class_exists(\Mpdf\Mpdf::class),
        ]);

        return $templateMgr->display($this->plugin->getTemplateResource('letters.tpl'));
    }

    public function settings($args, $request)
    {
        $context = $request->getContext();
        $service = $this->plugin->service();
        $settings = $service->settings($context->getId());

        $templateMgr = $this->backendPage($request, 'plugins.generic.acceptanceLetter.settings');
        $templateMgr->assign([
            's' => $settings,
            'notice' => $this->notice($request),
            'error' => in_array((string) $request->getUserVar('error'), ['upload', 'image'], true) ? __('plugins.generic.acceptanceLetter.error.' . $request->getUserVar('error')) : null,
            'tagGroups' => $this->tagGroups(),
            'checks' => $this->checklist($request, $settings),
            'tab' => in_array((string) $request->getUserVar('tab'), ['sending', 'email', 'letter', 'look', 'payment'], true) ? (string) $request->getUserVar('tab') : 'sending',
            'userEmail' => $request->getUser() ? $request->getUser()->getEmail() : '',
            'hasSignature' => (bool) $service->imagePath($context->getId(), 'signature'),
            'hasLogo' => (bool) $service->imagePath($context->getId(), 'logo'),
            'saveUrl' => $this->pageUrl($request, 'saveSettings'),
            'previewUrl' => $this->pageUrl($request, 'preview', [], ['t' => time()]),
            'indexUrl' => $this->pageUrl($request, 'index'),
            'removeImageUrl' => $this->pageUrl($request, 'removeImage'),
            'tagsTemplate' => $this->plugin->getTemplateResource('tags.tpl'),
            'pdfReady' => class_exists(\Mpdf\Mpdf::class),
            'contactEmail' => $context->getData('contactEmail'),
        ]);

        return $templateMgr->display($this->plugin->getTemplateResource('settings.tpl'));
    }

    public function saveSettings($args, $request)
    {
        $this->requirePost($request);
        $context = $request->getContext();
        $contextId = (int) $context->getId();

        $existing = $this->plugin->service()->settings($contextId);
        foreach (Defaults::schema() as $key => [$default, $type]) {
            $raw = $request->getUserVar($key);
            switch ($type) {
                case 'bool':
                    $value = !empty($raw);
                    break;
                case 'int':
                    $value = max(0, min(1000, (int) $raw));
                    break;
                case 'color':
                    $value = LetterRenderer::safeColor(trim((string) $raw));
                    break;
                default:
                    $value = str_replace("\0", '', (string) $raw);
                    $value = str_replace(["\r\n", "\r"], "\n", $value);
                    $value = mb_substr(trim($value), 0, 20000);
            }
            // Constrained choices
            if ($key === 'trigger' && !in_array($value, [Defaults::TRIGGER_PRODUCTION, Defaults::TRIGGER_ACCEPT], true)) {
                $value = Defaults::TRIGGER_PRODUCTION;
            }
            if ($key === 'font' && !in_array($value, ['serif', 'sans', 'dejavu'], true)) {
                $value = 'serif';
            }
            if ($key === 'paperSize' && !in_array($value, ['A4', 'Letter'], true)) {
                $value = 'A4';
            }
            if (in_array($key, ['emailSubject', 'dateFormat', 'letterNumberFormat', 'letterTitle', 'headerLine1', 'headerLine2'], true)) {
                $value = trim(preg_replace('/\s+/', ' ', (string) $value));
            }
            if (in_array($key, ['signatureWidthMm', 'logoWidthMm'], true)) {
                $value = max(10, min(90, (int) $value ?: (int) $default));
            }
            if ($type === 'string' && $key !== 'emailSubject' && trim((string) $value) === '' && in_array($key, ['emailBody', 'letterBody', 'letterTitle', 'dateFormat', 'letterNumberFormat'], true)) {
                $value = $default; // never leave the essentials empty
            }
            $this->plugin->updateSetting($contextId, $key, $value, $type === 'color' ? 'string' : $type);
        }

        // Image uploads
        $error = null;
        foreach (['signature', 'logo'] as $kind) {
            $upload = $_FILES[$kind . 'Upload'] ?? null;
            if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                $error = 'upload';
                continue;
            }
            try {
                $dir = $this->plugin->service()->storageDir($contextId);
                $name = $kind . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.png';
                $dest = $dir . '/' . $name;
                if ($kind === 'signature') {
                    SignatureProcessor::processSignature($upload['tmp_name'], $dest, !empty($request->getUserVar('removeSignatureBackground')));
                } else {
                    SignatureProcessor::processImage($upload['tmp_name'], $dest);
                }
                $old = $this->plugin->getSetting($contextId, $kind . 'File');
                $this->plugin->updateSetting($contextId, $kind . 'File', $name, 'string');
                if ($old && preg_match('/^[a-z0-9_.-]+\.png$/i', $old) && is_file($dir . '/' . $old)) {
                    @unlink($dir . '/' . $old);
                }
            } catch (\Throwable $e) {
                error_log('[acceptanceLetter] image upload: ' . $e->getMessage());
                $error = 'image';
            }
        }

        $tab = (string) $request->getUserVar('alTab');
        $params = $error ? ['error' => $error] : ['msg' => 'saved'];
        if (in_array($tab, ['sending', 'email', 'letter', 'look', 'payment'], true)) {
            $params['tab'] = $tab;
        }

        if (!$error && $request->getUserVar('afterSave') === 'test') {
            $user = $request->getUser();
            try {
                $this->plugin->service()->sendTestEmail($context, (string) $user->getEmail(), (string) $user->getFullName());
                $params['msg'] = 'testSent';
            } catch (\Throwable $e) {
                error_log('[acceptanceLetter] test email: ' . $e->getMessage());
                $params['msg'] = 'testFailed';
            }
        }
        $request->redirectUrl($this->pageUrl($request, 'settings', [], $params));
    }

    public function removeImage($args, $request)
    {
        $this->requirePost($request);
        $contextId = (int) $request->getContext()->getId();
        $kind = (string) $request->getUserVar('kind');
        if (in_array($kind, ['signature', 'logo'], true)) {
            $file = $this->plugin->getSetting($contextId, $kind . 'File');
            $dir = $this->plugin->service()->storageDir($contextId);
            if ($file && preg_match('/^[a-z0-9_.-]+\.png$/i', $file) && is_file($dir . '/' . $file)) {
                @unlink($dir . '/' . $file);
            }
            $this->plugin->updateSetting($contextId, $kind . 'File', '', 'string');
        }
        $request->redirectUrl($this->pageUrl($request, 'settings', [], ['msg' => 'removed', 'tab' => 'look']));
    }

    /**
     * Sample letter using the current saved settings and invented manuscript data.
     */
    public function preview($args, $request)
    {
        $context = $request->getContext();
        try {
            $pdf = $this->plugin->service()->renderPreview($context);
        } catch (\Throwable $e) {
            error_log('[acceptanceLetter] preview: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'The preview could not be generated: ' . $e->getMessage();
            exit;
        }
        $this->sendPdf($pdf, 'Acceptance_Letter_PREVIEW.pdf', true);
    }

    public function issue($args, $request)
    {
        $this->requirePost($request);
        $context = $request->getContext();
        $submissionId = (int) $request->getUserVar('submissionId');
        $submission = $submissionId ? Repo::submission()->get($submissionId) : null;
        if (!$submission || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => 'notFound']));
        }

        $user = $request->getUser();
        $send = !empty($request->getUserVar('sendEmail'));
        $row = $this->plugin->service()->issue($submission, $context, (string) ($user ? $user->getId() : 'manual'), $send);
        $msg = !$send ? 'issued' : ($row->email_status === 'sent' ? 'issuedSent' : 'issuedFailed');
        $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => $msg]));
    }

    public function resend($args, $request)
    {
        $this->requirePost($request);
        [$row, $submission, $context] = $this->loadLetter($request);
        $ok = $this->plugin->service()->sendEmail($row, $submission, $context);
        $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => $ok ? 'sent' : 'sendFailed']));
    }

    public function regenerate($args, $request)
    {
        $this->requirePost($request);
        [$row, $submission, $context] = $this->loadLetter($request);
        $this->plugin->service()->generate($row, $submission, $context);
        $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => 'regenerated']));
    }

    public function revoke($args, $request)
    {
        $this->requirePost($request);
        [$row] = $this->loadLetter($request, false);
        (new LetterRepository())->update((int) $row->letter_id, ['revoked' => $row->revoked ? 0 : 1]);
        $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => $row->revoked ? 'restored' : 'revoked']));
    }

    // ------------------------------------------------------------------
    // Public pages
    // ------------------------------------------------------------------

    public function download($args, $request)
    {
        $token = (string) ($args[0] ?? '');
        $repo = new LetterRepository();
        $row = preg_match('/^[a-f0-9]{48}$/', $token) ? $repo->getByToken($token) : null;
        $context = $request->getContext();

        if (!$row || ($context && (int) $row->context_id !== (int) $context->getId()) || $row->revoked) {
            http_response_code(404);
            return $this->message($request, 'plugins.generic.acceptanceLetter.public.notFoundTitle', 'plugins.generic.acceptanceLetter.public.notFoundBody');
        }

        $path = $this->plugin->service()->letterPath($row);
        if (!is_file($path)) {
            // Rebuild on demand (e.g. file lost after a server migration).
            $submission = Repo::submission()->get((int) $row->submission_id);
            $ctx = app()->get('context')->get((int) $row->context_id);
            if (!$submission || !$ctx) {
                http_response_code(404);
                return $this->message($request, 'plugins.generic.acceptanceLetter.public.notFoundTitle', 'plugins.generic.acceptanceLetter.public.notFoundBody');
            }
            $this->plugin->service()->generate($row, $submission, $ctx);
        }
        $repo->incrementDownloads((int) $row->letter_id);
        $this->sendPdf((string) file_get_contents($path), 'Acceptance_Letter_' . (int) $row->submission_id . '.pdf', false);
    }

    public function verify($args, $request)
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($args[0] ?? '')));
        $repo = new LetterRepository();
        $row = $code !== '' ? $repo->getByCode($code) : null;
        $context = $request->getContext();
        if ($row && $context && (int) $row->context_id !== (int) $context->getId()) {
            $row = null;
        }

        $templateMgr = TemplateManager::getManager($request);
        $data = ['found' => false, 'code' => $code];
        if ($row) {
            $submission = Repo::submission()->get((int) $row->submission_id);
            $publication = $submission?->getCurrentPublication();
            $service = $this->plugin->service();
            $settings = $service->settings((int) $row->context_id);
            $data = [
                'found' => true,
                'code' => $code,
                'revoked' => (bool) $row->revoked,
                'letterNumber' => $row->letter_number,
                'submissionId' => (int) $row->submission_id,
                'title' => $publication ? $publication->getLocalizedTitle(null, 'text') : '',
                'recipient' => $row->recipient_name,
                'dateAccepted' => $service->formatDate($row->date_accepted, $settings),
                'dateIssued' => $service->formatDate($row->date_generated, $settings),
                'journal' => $context ? $context->getLocalizedName() : '',
            ];
        }
        $templateMgr->assign(['v' => $data, 'pageTitle' => 'plugins.generic.acceptanceLetter.public.verifyTitle']);

        return $templateMgr->display($this->plugin->getTemplateResource('verify.tpl'));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Setup checklist shown at the top of the settings and letters pages.
     *
     * @return array<int, array{ok: bool, label: string, hint: string}>
     */
    private function checklist($request, array $settings): array
    {
        $context = $request->getContext();
        $service = $this->plugin->service();
        $contextId = (int) $context->getId();
        $contact = (string) $context->getData('contactEmail');

        return [
            ['ok' => class_exists(\Mpdf\Mpdf::class), 'label' => __('plugins.generic.acceptanceLetter.check.pdf'), 'hint' => __('plugins.generic.acceptanceLetter.check.pdf.hint')],
            ['ok' => trim((string) $settings['signatoryName']) !== '', 'label' => __('plugins.generic.acceptanceLetter.check.signatory'), 'hint' => __('plugins.generic.acceptanceLetter.check.signatory.hint')],
            ['ok' => (bool) $service->imagePath($contextId, 'signature'), 'label' => __('plugins.generic.acceptanceLetter.check.signature'), 'hint' => __('plugins.generic.acceptanceLetter.check.signature.hint')],
            ['ok' => filter_var($contact, FILTER_VALIDATE_EMAIL) !== false, 'label' => __('plugins.generic.acceptanceLetter.check.contact'), 'hint' => __('plugins.generic.acceptanceLetter.check.contact.hint')],
        ];
    }

    /**
     * Placeholder tags grouped for the clickable tag picker.
     *
     * @return array<string, string[]>
     */
    private function tagGroups(): array
    {
        return [
            __('plugins.generic.acceptanceLetter.group.author') => ['authorName', 'authorGivenName', 'authorFamilyName', 'authorNames', 'authorEmail'],
            __('plugins.generic.acceptanceLetter.group.manuscript') => ['submissionId', 'manuscriptTitle', 'dateSubmitted', 'dateAccepted'],
            __('plugins.generic.acceptanceLetter.group.journal') => ['journalName', 'journalAcronym', 'journalUrl', 'issn', 'contactName', 'contactEmail'],
            __('plugins.generic.acceptanceLetter.group.letter') => ['letterNumber', 'letterDate', 'verificationCode', 'verificationUrl', 'downloadUrl'],
            __('plugins.generic.acceptanceLetter.group.signatory') => ['signatoryName', 'signatoryTitle'],
            __('plugins.generic.acceptanceLetter.group.payment') => ['apcAmount', 'apcDiscountedAmount', 'apcCurrency', 'apcDueDate', 'paymentInstructions', 'apcText'],
        ];
    }

    private function backendPage(PKPRequest $request, string $titleKey): TemplateManager
    {
        // setupTemplate() assigns the "userRoles" variable that the backend layout needs,
        // then calls setupBackendPage() because this flag is set.
        $this->_isBackendPage = true;
        $this->setupTemplate($request);

        $templateMgr = TemplateManager::getManager($request);
        // Styles and scripts MUST be external files: the backend's Vue layer discards <style>/<script> tags written in page templates.
        $base = rtrim($request->getBaseUrl(), '/') . '/' . $this->plugin->getPluginPath();
        $version = '1.1.2';
        $templateMgr->addStyleSheet('acceptanceLetter', $base . '/css/acceptanceLetter.css?v=' . $version, ['contexts' => 'backend']);
        $templateMgr->addJavaScript('acceptanceLetter', $base . '/js/acceptanceLetter.js?v=' . $version, ['contexts' => 'backend']);
        $templateMgr->assign([
            'pageTitle' => __($titleKey),
            'csrfToken' => $request->getSession()->token(),
        ]);

        return $templateMgr;
    }

    private function pageUrl(PKPRequest $request, string $op, array $path = [], array $params = []): string
    {
        return $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'acceptanceLetter', $op, $path ?: null, $params ?: null);
    }

    private function notice(PKPRequest $request): ?string
    {
        $msg = (string) $request->getUserVar('msg');
        $known = ['saved', 'removed', 'issued', 'issuedSent', 'issuedFailed', 'sent', 'sendFailed', 'regenerated', 'revoked', 'restored', 'notFound', 'testSent', 'testFailed'];

        return in_array($msg, $known, true) ? __('plugins.generic.acceptanceLetter.notice.' . $msg) : null;
    }

    private function requirePost(PKPRequest $request): void
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            http_response_code(403);
            exit('Invalid request.');
        }
    }

    /**
     * @return array{0: object, 1: ?object, 2: ?object}
     */
    private function loadLetter(PKPRequest $request, bool $needSubmission = true): array
    {
        $context = $request->getContext();
        $row = (new LetterRepository())->get((int) $context->getId(), (int) $request->getUserVar('letterId'));
        if (!$row) {
            $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => 'notFound']));
        }
        $submission = Repo::submission()->get((int) $row->submission_id);
        if ($needSubmission && !$submission) {
            $request->redirectUrl($this->pageUrl($request, 'index', [], ['msg' => 'notFound']));
        }

        return [$row, $submission, $context];
    }

    private function message(PKPRequest $request, string $titleKey, string $bodyKey)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(['pageTitle' => $titleKey, 'message' => $bodyKey, 'backLink' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE), 'backLinkLabel' => 'common.back']);

        return $templateMgr->display('frontend/pages/message.tpl');
    }

    private function sendPdf(string $bytes, string $filename, bool $inline): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }
}
