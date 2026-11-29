<?php

/**
 * Standalone tests. They need no OJS install.
 *
 *   php tests/run.php                       template engine + signature processing (needs ext-gd, ext-mbstring)
 *   php tests/run.php /path/to/autoload.php also renders PDFs; point it at any composer autoload that provides
 *                                           mpdf/mpdf (OJS: lib/pkp/lib/vendor/autoload.php)
 *
 * Exit code is 0 when everything passes.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
foreach (['Defaults', 'TemplateEngine', 'SignatureProcessor', 'LetterRenderer'] as $c) {
    require_once "$root/classes/$c.php";
}

use APP\plugins\generic\acceptanceLetter\classes\Defaults;
use APP\plugins\generic\acceptanceLetter\classes\LetterRenderer;
use APP\plugins\generic\acceptanceLetter\classes\SignatureProcessor;
use APP\plugins\generic\acceptanceLetter\classes\TemplateEngine as T;

$failures = 0;
$checks = 0;
function check(string $name, bool $ok): void
{
    global $failures, $checks;
    $checks++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . "\n";
    if (!$ok) {
        $failures++;
    }
}

$tmp = $root . '/tests/tmp';
@mkdir($tmp, 0775, true);

// --------------------------------------------------------------------------
echo "Template engine\n";
check('conditional dropped', T::renderText('A[[x]]B[[/x]]C', [], ['x' => false]) === 'AC');
check('conditional kept', T::renderText('A[[x]]B[[/x]]C', [], ['x' => true]) === 'ABC');
check('nested conditional', T::renderText('[[a]]1[[b]]2[[/b]]3[[/a]]', [], ['a' => true, 'b' => false]) === '13');
check('outer false drops nested', T::renderText('[[a]]1[[b]]2[[/b]]3[[/a]]x', [], ['a' => false, 'b' => true]) === 'x');
check('unknown placeholder left visible', T::renderText('Hi {nope}', ['a' => 1]) === 'Hi {nope}');
check('single-line output strips line breaks', T::renderText('S {t}', ['t' => "a\nb\r\nc"]) === 'S a b c');

$html = T::renderHtml("Dear {n},\n\n**Title:** {t}", ['n' => '<script>alert(1)</script>', 't' => 'A & B "q"']);
check('HTML in values is escaped', strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false);
check('ampersand escaped', strpos($html, 'A &amp; B') !== false);
check('paragraphs and bold', substr_count($html, '<p>') === 2 && strpos($html, '<strong>Title:</strong>') !== false);
check('markup inside values is not interpreted', strpos(T::renderHtml('V: **{v}**', ['v' => '**x**']), '<strong>**x**</strong>') !== false);
$link = T::renderHtml('See {u}.', ['u' => 'https://x.test/a?b=1&c=2'], [], true);
check('links: trailing dot stays outside', strpos($link, '<a href="https://x.test/a?b=1&amp;c=2">') !== false && strpos($link, '</a>.') !== false);
check('paragraph with only empty values is dropped', trim(T::renderHtml("Hello\n\n{empty}", ['empty' => ''])) === '<p>Hello</p>');
check('defaults parse: apcText expands in both templates', strpos(Defaults::emailBody(), '{apcText}') !== false && strpos(Defaults::letterBody(), '{apcText}') !== false);

// --------------------------------------------------------------------------
echo "Signature processing\n";
if (!extension_loaded('gd')) {
    echo "  SKIP  ext-gd not loaded\n";
} else {
    mt_srand(7);
    $im = imagecreatetruecolor(1200, 500);
    for ($y = 0; $y < 500; $y++) {
        for ($x = 0; $x < 1200; $x++) {
            $n = 238 + mt_rand(-8, 8);
            imagesetpixel($im, $x, $y, imagecolorallocate($im, $n, $n, $n - 4));
        }
    }
    $ink = imagecolorallocate($im, 20, 30, 120);
    imagesetthickness($im, 7);
    imageline($im, 300, 300, 800, 200, $ink);
    imagejpeg($im, "$tmp/scan.jpg", 80);

    $r = SignatureProcessor::processSignature("$tmp/scan.jpg", "$tmp/sig.png");
    $out = imagecreatefrompng("$tmp/sig.png");
    $alpha = fn (int $x, int $y): int => (imagecolorat($out, $x, $y) >> 24) & 0x7F;
    check('paper background removed', $r['transparencyApplied'] === true && $alpha(1, 1) > 110);
    check('cropped to the ink', $r['width'] < 700 && $r['height'] < 250);
    $cx = intdiv($r['width'], 2);
    $found = false;
    for ($dy = -40; $dy <= 40 && !$found; $dy++) {
        $yy = intdiv($r['height'], 2) + $dy;
        if ($yy >= 0 && $yy < $r['height'] && $alpha($cx, $yy) < 20) {
            $found = true;
        }
    }
    check('ink stays opaque', $found);

    file_put_contents("$tmp/bad.png", 'not an image');
    $threw = false;
    try {
        SignatureProcessor::processSignature("$tmp/bad.png", "$tmp/x.png");
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    check('non-image upload rejected', $threw);
    check('unsafe colour falls back', LetterRenderer::safeColor('red;}</style><script>') === '#1f3a5f' && LetterRenderer::safeColor('#aabbcc') === '#aabbcc');
}

// --------------------------------------------------------------------------
echo "PDF rendering\n";
$autoload = $argv[1] ?? getenv('OJS_AUTOLOAD') ?: '';
if ($autoload === '' || !is_file($autoload)) {
    echo "  SKIP  pass the path to a composer autoload.php that provides mpdf/mpdf to enable\n";
} else {
    require_once $autoload;
    $base = [];
    foreach (Defaults::schema() as $k => [$v]) {
        $base[$k] = $v;
    }
    $vars = [
        'authorName' => 'Ọlátúndé Ṣógo', 'submissionId' => '77', 'manuscriptTitle' => 'Ìmọ̀ àti Ìwòye lórí Ìṣètò Ẹbí — naïve café',
        'journalName' => 'Test Journal', 'journalUrl' => 'https://j.test', 'contactEmail' => 'e@j.test',
        'dateAccepted' => 'November 25, 2026', 'letterDate' => 'November 25, 2026', 'letterNumber' => 'TJ/AL/2026/77',
        'verificationCode' => 'ABCD2345EFGH', 'verificationUrl' => 'https://j.test/index.php/tj/acceptanceLetter/verify/ABCD2345EFGH',
        'signatoryName' => 'A. Editor', 'signatoryTitle' => 'Editor-in-Chief', 'letterTitle' => 'Letter of Acceptance',
    ];
    $details = ['Manuscript Number' => '77', 'Manuscript Title' => $vars['manuscriptTitle'], 'Author(s)' => $vars['authorName']];
    $pages = function (string $pdf): int {
        return preg_match_all('/\/Type\s*\/Page[^s]/', $pdf);
    };

    foreach ([['serif', 'A4'], ['sans', 'Letter'], ['dejavu', 'A4']] as [$font, $paper]) {
        $s = $base;
        $s['font'] = $font;
        $s['paperSize'] = $paper;
        $pdf = (new LetterRenderer())->render([
            'settings' => $s, 'vars' => $vars, 'flags' => [], 'signaturePath' => is_file("$tmp/sig.png") ? "$tmp/sig.png" : null, 'logoPath' => null,
            'verificationUrl' => $vars['verificationUrl'], 'bodyTemplate' => $s['letterBody'], 'tempDir' => "$tmp/mpdf", 'details' => $details,
        ]);
        check("$font / $paper renders a one-page PDF", strncmp($pdf, '%PDF-', 5) === 0 && $pages($pdf) === 1);
    }

    $s = $base;
    $s['apcEnabled'] = true;
    $s['apcInLetter'] = true;
    $s['apcAmount'] = '970 USD';
    $s['paymentInstructions'] = "Bank: Example\nAccount: 0000";
    $apcFlags = ['hasApc' => true, 'hasDiscount' => false, 'hasDueDate' => true, 'hasPaymentInstructions' => true];
    $pdf = (new LetterRenderer())->render([
        'settings' => $s, 'vars' => $vars + ['apcAmount' => '970 USD', 'apcDueDate' => 'December 9, 2026', 'paymentInstructions' => "Bank: Example\nAccount: 0000"],
        'flags' => $apcFlags, 'signaturePath' => null, 'logoPath' => null, 'verificationUrl' => $vars['verificationUrl'],
        'bodyTemplate' => str_replace('{apcText}', $s['apcText'], $s['letterBody']), 'tempDir' => "$tmp/mpdf", 'details' => $details,
    ]);
    check('letter with payment text still fits on one page', $pages($pdf) === 1);
}

echo "\n$checks checks, $failures failure(s)\n";
exit($failures === 0 ? 0 : 1);
