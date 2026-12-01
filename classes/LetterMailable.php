<?php

/**
 * @file classes/LetterMailable.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class LetterMailable
 *
 * @brief Plain mailable carrying an already-rendered subject and body.
 *        Rendering is done by TemplateEngine so the editors' settings stay in one place.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;

class LetterMailable extends Mailable
{
    protected static ?string $name = 'plugins.generic.acceptanceLetter.mailable.name';
    protected static ?string $description = 'plugins.generic.acceptanceLetter.mailable.description';

    /**
     * Passing the journal (and manuscript) lets OJS apply its per-journal mail settings,
     * such as the envelope sender, exactly as it does for its own emails.
     */
    public function __construct(?Context $context = null, ?Submission $submission = null)
    {
        parent::__construct(array_values(array_filter([$context, $submission])));
    }
}
