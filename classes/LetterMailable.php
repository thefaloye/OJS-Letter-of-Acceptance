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

use PKP\mail\Mailable;

class LetterMailable extends Mailable
{
    protected static ?string $name = 'plugins.generic.acceptanceLetter.mailable.name';
    protected static ?string $description = 'plugins.generic.acceptanceLetter.mailable.description';

    public function __construct()
    {
        parent::__construct([]);
    }
}
