<?php

/**
 * @file classes/Defaults.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class Defaults
 *
 * @brief Default values for every customisable setting.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

class Defaults
{
    public const TRIGGER_PRODUCTION = 'production';
    public const TRIGGER_ACCEPT = 'accept';

    /**
     * Setting key => [default, type]. Types: bool, int, string, color.
     */
    public static function schema(): array
    {
        return [
            // General
            'trigger' => [self::TRIGGER_PRODUCTION, 'string'],
            'autoSend' => [true, 'bool'],
            'dateFormat' => ['F j, Y', 'string'],
            'letterNumberFormat' => ['{journalAcronym}/AL/{year}/{submissionId}', 'string'],

            // Email
            'emailSubject' => ['Acceptance Letter of Your Manuscript [{submissionId}]', 'string'],
            'emailBody' => [self::emailBody(), 'string'],
            'attachPdf' => [true, 'bool'],
            'copyContact' => [true, 'bool'],
            'bccAddresses' => ['', 'string'],
            'emailFrom' => ['', 'string'],
            'emailReplyTo' => ['', 'string'],

            // Letter content
            'letterTitle' => ['LETTER OF ACCEPTANCE', 'string'],
            'letterBody' => [self::letterBody(), 'string'],
            'letterFooter' => ['This letter was generated electronically and is valid without a stamp. Its authenticity can be verified at {verificationUrl}', 'string'],
            'showDetailsTable' => [true, 'bool'],
            'showAllAuthors' => [true, 'bool'],
            'showQrCode' => [true, 'bool'],
            'headerLine1' => ['', 'string'],
            'headerLine2' => ['', 'string'],

            // Signatory
            'signatoryName' => ['', 'string'],
            'signatoryTitle' => ['Editor-in-Chief', 'string'],
            'signatureWidthMm' => [45, 'int'],

            // Design
            'primaryColor' => ['#1f3a5f', 'color'],
            'font' => ['serif', 'string'],
            'paperSize' => ['A4', 'string'],
            'useJournalLogo' => [true, 'bool'],
            'logoWidthMm' => [28, 'int'],

            // Article processing charge
            'apcEnabled' => [false, 'bool'],
            'apcAmount' => ['', 'string'],
            'apcDiscountedAmount' => ['', 'string'],
            'apcCurrency' => ['USD', 'string'],
            'apcDueDays' => [14, 'int'],
            'paymentInstructions' => ['', 'string'],
            'apcInLetter' => [false, 'bool'],
            'apcText' => [self::apcText(), 'string'],
        ];
    }

    public static function get(string $key)
    {
        return self::schema()[$key][0] ?? null;
    }

    public static function emailBody(): string
    {
        return <<<'TXT'
Dear {authorName},

Congratulations!

Your manuscript has been accepted for publication in {journalName}. Your Letter of Acceptance is attached to this email. You can also download it here:
{downloadUrl}

**Manuscript Number:** {submissionId}
**Manuscript Title:** {manuscriptTitle}
**Journal:** {journalName}
**Date of Acceptance:** {dateAccepted}

[[hasApc]]{apcText}[[/hasApc]]

Your prompt reply is highly appreciated.

Best regards,
{signatoryName}
{signatoryTitle}
{journalName}
TXT;
    }

    public static function letterBody(): string
    {
        return <<<'TXT'
Dear {authorName},

We are pleased to inform you that, following peer review and editorial evaluation, your manuscript entitled **{manuscriptTitle}** (Manuscript Number: {submissionId}) has been **accepted for publication** in {journalName}.

The manuscript has now been passed to production, where it will be prepared for publication. We will contact you if any further information is needed.

[[hasApc]]{apcText}[[/hasApc]]

Congratulations, and thank you for choosing {journalName} as the home for your work.
TXT;
    }

    public static function apcText(): string
    {
        return <<<'TXT'
This journal follows an open access policy. All articles are freely available online upon publication, and authors retain copyright of their works. This publishing model is made possible by an Article Processing Charge that covers peer review management, journal production, and online hosting and archiving.

The article processing charge is {apcAmount}.[[hasDiscount]] Authors from eligible lower-income countries pay a reduced charge of {apcDiscountedAmount}.[[/hasDiscount]][[hasDueDate]] Please make the payment before {apcDueDate}.[[/hasDueDate]]

[[hasPaymentInstructions]]**Payment instructions**
{paymentInstructions}[[/hasPaymentInstructions]]
TXT;
    }
}
