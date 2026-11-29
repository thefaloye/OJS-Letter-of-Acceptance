<?php

/**
 * @file classes/TemplateEngine.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class TemplateEngine
 *
 * @brief Tiny, dependency-free template engine used for the letter and the email.
 *
 * Supported syntax:
 *   {placeholder}                 replaced with the (escaped) value
 *   [[flag]] ... [[/flag]]        block kept only when $flags['flag'] is truthy (nestable)
 *   **bold**                      bold text
 *   blank line                    starts a new paragraph
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

class TemplateEngine
{
    /**
     * Keep or drop [[flag]]...[[/flag]] blocks.
     */
    public static function resolveConditionals(string $template, array $flags): string
    {
        $pattern = '/\[\[([a-zA-Z0-9_]+)\]\](.*?)\[\[\/\1\]\]/s';
        $guard = 0;
        do {
            $before = $template;
            $template = preg_replace_callback(
                $pattern,
                fn (array $m) => !empty($flags[$m[1]]) ? $m[2] : '',
                $template
            );
            $guard++;
        } while ($template !== $before && $guard < 10);

        return (string) $template;
    }

    /**
     * Replace {name} tokens. Unknown tokens are left untouched so typos stay visible.
     */
    public static function replacePlaceholders(string $text, array $vars, ?callable $escape = null): string
    {
        return (string) preg_replace_callback(
            '/\{([a-zA-Z][a-zA-Z0-9_]*)\}/',
            function (array $m) use ($vars, $escape) {
                if (!array_key_exists($m[1], $vars)) {
                    return $m[0];
                }
                $value = (string) $vars[$m[1]];
                return $escape ? $escape($value) : $value;
            },
            $text
        );
    }

    /**
     * Render as plain text (used for email subjects and PDF metadata).
     */
    public static function renderText(string $template, array $vars, array $flags = []): string
    {
        $template = self::resolveConditionals($template, $flags);
        $text = self::replacePlaceholders($template, $vars);
        // Single-line output only (subjects, titles, header lines): collapse line breaks.
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $text));
    }

    /**
     * Render as safe HTML paragraphs.
     *
     * @param bool $linkify Turn bare URLs into links (email only)
     */
    public static function renderHtml(string $template, array $vars, array $flags = [], bool $linkify = false): string
    {
        $template = self::resolveConditionals($template, $flags);
        $template = str_replace(["\r\n", "\r"], "\n", $template);
        $paragraphs = preg_split('/\n{2,}/', trim($template)) ?: [];

        $escape = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = [];
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            // Escape the template text first, then bold, then inject escaped values.
            $paragraph = htmlspecialchars($paragraph, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $paragraph = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $paragraph);
            $paragraph = self::replacePlaceholders($paragraph, $vars, $escape);
            $paragraph = nl2br($paragraph, false);

            if (trim(strip_tags($paragraph)) === '') {
                continue; // paragraph only held empty placeholders
            }
            if ($linkify) {
                $paragraph = preg_replace(
                    '~(https?://[^\s<]*[^\s<.,;:!?)])~',
                    '<a href="$1">$1</a>',
                    $paragraph
                );
            }
            $html[] = '<p>' . $paragraph . '</p>';
        }

        return implode("\n", $html);
    }

    /**
     * Names of the placeholders the plugin knows about (used for the settings help text).
     *
     * @return string[]
     */
    public static function placeholderNames(): array
    {
        return [
            'authorName', 'authorGivenName', 'authorFamilyName', 'authorNames', 'authorEmail',
            'submissionId', 'manuscriptTitle',
            'journalName', 'journalAcronym', 'journalUrl', 'issn', 'contactName', 'contactEmail',
            'dateSubmitted', 'dateAccepted', 'letterDate',
            'letterNumber', 'verificationCode', 'verificationUrl', 'downloadUrl',
            'signatoryName', 'signatoryTitle',
            'apcAmount', 'apcDiscountedAmount', 'apcCurrency', 'apcDueDate', 'paymentInstructions',
        ];
    }
}
