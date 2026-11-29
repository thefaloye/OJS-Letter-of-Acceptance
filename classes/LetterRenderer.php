<?php

/**
 * @file classes/LetterRenderer.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class LetterRenderer
 *
 * @brief Builds the Letter of Acceptance PDF with mPDF (already bundled with OJS 3.5).
 *        Has no OJS dependencies: everything it needs is passed in, so it can be
 *        previewed and tested on its own.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use Mpdf\Mpdf;
use RuntimeException;

class LetterRenderer
{
    /**
     * @param array $d Data bag:
     *   settings (array), vars (array), flags (array),
     *   signaturePath, logoPath (nullable file paths),
     *   verificationUrl, authors (string[]), details (array label=>value),
     *   tempDir (writable dir)
     *
     * @return string Raw PDF bytes
     */
    public function render(array $d): string
    {
        // mPDF needs this small add-on for QR codes; OJS does not ship it, so we bundle it.
        if (!class_exists('Mpdf\\QrCode\\QrCode') && is_file(dirname(__DIR__) . '/lib/autoload.php')) {
            require_once dirname(__DIR__) . '/lib/autoload.php';
        }

        if (!class_exists(Mpdf::class)) {
            throw new RuntimeException('The mPDF library is not available. It ships with OJS 3.5; check that lib/pkp/lib/vendor is installed.');
        }

        $s = $d['settings'];
        $vars = $d['vars'];
        $flags = $d['flags'];
        $color = self::safeColor($s['primaryColor'] ?? '#1f3a5f');
        $font = self::fontFamily($s['font'] ?? 'serif');
        $paper = ($s['paperSize'] ?? 'A4') === 'Letter' ? 'Letter' : 'A4';

        $tempDir = $d['tempDir'];
        if (!is_dir($tempDir) && !@mkdir($tempDir, 0775, true) && !is_dir($tempDir)) {
            throw new RuntimeException('Cannot create the temporary directory for PDF generation.');
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $paper,
            'orientation' => 'P',
            'margin_left' => 22,
            'margin_right' => 22,
            'margin_top' => 12,
            'margin_bottom' => 22,
            'margin_footer' => 8,
            'tempDir' => $tempDir,
            'default_font' => $font,
            'default_font_size' => 10.5,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->SetTitle($vars['letterTitle'] ?? 'Letter of Acceptance');
        $mpdf->SetAuthor($vars['journalName'] ?? '');
        $mpdf->SetSubject('Letter of Acceptance - ' . ($vars['submissionId'] ?? ''));
        $mpdf->SetCreator('Acceptance Letter plugin for OJS');
        $mpdf->SetDisplayMode('fullpage');

        if (!empty($d['watermark'])) {
            $mpdf->SetWatermarkText((string) $d['watermark'], 0.08);
            $mpdf->showWatermarkText = true;
        }

        $mpdf->WriteHTML($this->css($color, $font), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($this->html($d, $color), \Mpdf\HTMLParserMode::HTML_BODY);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private function css(string $color, string $font): string
    {
        return <<<CSS
body { font-family: {$font}; color: #222222; line-height: 1.35; }
p { margin: 0 0 6.5pt 0; text-align: justify; }
.hdr td { vertical-align: middle; }
.jname { font-size: 17pt; font-weight: bold; color: {$color}; }
.hline { font-size: 9pt; color: #555555; }
.rule { border-top: 2.2pt solid {$color}; border-bottom: 0.6pt solid {$color}; height: 2pt; }
.title { text-align: center; font-size: 17pt; font-weight: bold; letter-spacing: 2pt; color: {$color}; margin: 8pt 0 1pt 0; }
.sub { text-align: center; font-size: 9.5pt; color: #666666; margin-bottom: 4pt; }
.ref td { font-size: 10pt; padding: 0; }
.detail { border-collapse: collapse; width: 100%; margin: 4pt 0 9pt 0; }
.detail td { border: 0.5pt solid #c9ced6; padding: 3pt 7pt; font-size: 9.5pt; vertical-align: top; }
.detail td.k { background-color: #f1f3f6; width: 32%; font-weight: bold; color: #333333; }
.sig-name { font-weight: bold; margin: 0; }
.sig-title { margin: 0; color: #444444; font-size: 10pt; }
.foot { font-size: 8pt; color: #666666; text-align: center; }
CSS;
    }

    private function html(array $d, string $color): string
    {
        $s = $d['settings'];
        $vars = $d['vars'];
        $flags = $d['flags'];
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // ---- Letterhead ------------------------------------------------
        $logoCell = '';
        $logoMm = max(10, min(60, (int) ($s['logoWidthMm'] ?? 28)));
        if (!empty($d['logoPath']) && is_file($d['logoPath'])) {
            $logoCell = '<td style="width:' . ($logoMm + 4) . 'mm;"><img src="' . $e($d['logoPath']) . '" style="width:' . $logoMm . 'mm;" /></td>';
        }
        $lines = '';
        foreach (['headerLine1', 'headerLine2'] as $k) {
            $line = TemplateEngine::renderText((string) ($s[$k] ?? ''), $vars, $flags);
            if ($line !== '') {
                $lines .= '<div class="hline">' . $e($line) . '</div>';
            }
        }
        $html = '<table class="hdr" width="100%"><tr>' . $logoCell
            . '<td><div class="jname">' . $e($vars['journalName'] ?? '') . '</div>' . $lines . '</td></tr></table>'
            . '<div class="rule"></div>';

        // ---- Title and reference ---------------------------------------
        $title = TemplateEngine::renderText((string) ($s['letterTitle'] ?? ''), $vars, $flags);
        $html .= '<div class="title">' . $e($title) . '</div>';
        $html .= '<div class="sub">Ref. ' . $e($vars['letterNumber'] ?? '') . '</div>';
        $html .= '<table class="ref" width="100%"><tr><td>&nbsp;</td><td style="text-align:right;">'
            . $e($vars['letterDate'] ?? '') . '</td></tr></table>';

        // ---- Details table ----------------------------------------------
        if (!empty($s['showDetailsTable']) && !empty($d['details'])) {
            $html .= '<table class="detail">';
            foreach ($d['details'] as $label => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $html .= '<tr><td class="k">' . $e($label) . '</td><td>' . nl2br($e($value), false) . '</td></tr>';
            }
            $html .= '</table>';
        }

        // ---- Body --------------------------------------------------------
        $html .= TemplateEngine::renderHtml((string) $d['bodyTemplate'], $vars, $flags);

        // ---- Signature block (kept together) -----------------------------
        $sig = '<p style="margin:6pt 0 2pt 0;">Sincerely,</p>';
        $sigMm = max(20, min(90, (int) ($s['signatureWidthMm'] ?? 45)));
        if (!empty($d['signaturePath']) && is_file($d['signaturePath'])) {
            $sig .= '<div style="height:3pt;"></div><img src="' . $e($d['signaturePath']) . '" style="width:' . $sigMm . 'mm;" /><br />';
        } else {
            $sig .= '<div style="height:22pt;"></div>';
        }
        if (($vars['signatoryName'] ?? '') !== '') {
            $sig .= '<p class="sig-name">' . $e($vars['signatoryName']) . '</p>';
        }
        if (($vars['signatoryTitle'] ?? '') !== '') {
            $sig .= '<p class="sig-title">' . $e($vars['signatoryTitle']) . '</p>';
        }
        $sig .= '<p class="sig-title">' . $e($vars['journalName'] ?? '') . '</p>';

        $qr = '';
        if (!empty($s['showQrCode']) && !empty($d['verificationUrl'])) {
            $qr = '<barcode code="' . $e($d['verificationUrl']) . '" type="QR" class="barcode" size="0.85" error="M" />'
                . '<div style="font-size:7pt;color:#666666;text-align:center;width:26mm;">Scan to verify<br />' . $e($vars['verificationCode'] ?? '') . '</div>';
        }
        $html .= '<table width="100%" style="page-break-inside:avoid;"><tr><td style="vertical-align:bottom;">' . $sig . '</td>'
            . '<td style="width:30mm;text-align:right;vertical-align:bottom;">' . $qr . '</td></tr></table>';

        // ---- Footer -------------------------------------------------------
        $footer = TemplateEngine::renderText((string) ($s['letterFooter'] ?? ''), $vars, $flags);
        $contact = trim(implode('  |  ', array_filter([
            $vars['journalUrl'] ?? '',
            $vars['contactEmail'] ?? '',
        ])));
        $html .= '<htmlpagefooter name="lf"><div class="rule"></div><div class="foot">'
            . ($contact !== '' ? $e($contact) . '<br />' : '') . $e($footer) . '</div></htmlpagefooter>'
            . '<sethtmlpagefooter name="lf" value="on" />';

        return $html;
    }

    public static function safeColor(string $c): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#1f3a5f';
    }

    public static function fontFamily(string $key): string
    {
        // FreeSerif / FreeSans / DejaVu ship with mPDF and cover Latin diacritics (e.g. Yoruba).
        return match ($key) {
            'sans' => 'freesans',
            'dejavu' => 'dejavuserif',
            default => 'freeserif',
        };
    }
}
