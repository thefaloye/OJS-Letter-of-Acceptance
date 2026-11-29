<?php

/**
 * Renders a sample letter from fictional data, for the README screenshot.
 *   php scripts/make-sample-letter.php /path/to/autoload.php out.pdf
 * (autoload.php must provide mpdf/mpdf, e.g. OJS's lib/pkp/lib/vendor/autoload.php)
 */

$root = dirname(__DIR__);
[$autoload, $out] = [$argv[1] ?? '', $argv[2] ?? 'sample-letter.pdf'];
if (!is_file($autoload)) {
    fwrite(STDERR, "Usage: php scripts/make-sample-letter.php /path/to/autoload.php [out.pdf]\n");
    exit(1);
}
require_once $autoload;
foreach (['Defaults', 'TemplateEngine', 'SignatureProcessor', 'LetterRenderer'] as $c) {
    require_once "$root/classes/$c.php";
}

use APP\plugins\generic\acceptanceLetter\classes\Defaults;
use APP\plugins\generic\acceptanceLetter\classes\LetterRenderer;

$tmp = sys_get_temp_dir() . '/al-sample-' . getmypid();
@mkdir($tmp, 0775, true);

// A drawn "signature" so the sample shows how a transparent signature sits on the letter.
$im = imagecreatetruecolor(900, 360);
imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
imagesavealpha($im, true);
$ink = imagecolorallocate($im, 25, 35, 110);
imagesetthickness($im, 6);
[$px, $py] = [60, 220];
for ($i = 0; $i <= 760; $i += 3) {
    $x = 60 + $i;
    $y = 200 + sin($i / 34) * 62 * cos($i / 190) - ($i > 380 ? ($i - 380) / 14 : 0);
    imageline($im, (int) $px, (int) $py, (int) $x, (int) $y, $ink);
    [$px, $py] = [$x, $y];
}
imagepng($im, "$tmp/sig.png");

$s = [];
foreach (Defaults::schema() as $k => [$v]) {
    $s[$k] = $v;
}
$s['signatoryName'] = 'Dr. A. Editor';
$s['headerLine1'] = 'Open access  |  Peer reviewed  |  ISSN 0000-0000';
$s['apcEnabled'] = true;

$vars = [
    'authorName' => 'Jane Sample', 'submissionId' => '1001',
    'manuscriptTitle' => 'A Sample Manuscript Title Showing How the Letter Will Look',
    'journalName' => 'Journal of Example Studies', 'journalUrl' => 'https://journal.example.org', 'contactEmail' => 'editor@journal.example.org',
    'dateAccepted' => 'November 25, 2026', 'letterDate' => 'November 25, 2026', 'letterNumber' => 'JES/AL/2026/1001',
    'verificationCode' => 'SAMPLE000000', 'verificationUrl' => 'https://journal.example.org/index.php/jes/acceptanceLetter/verify/SAMPLE000000',
    'signatoryName' => $s['signatoryName'], 'signatoryTitle' => $s['signatoryTitle'], 'letterTitle' => $s['letterTitle'],
];
$details = [
    'Manuscript Number' => '1001', 'Manuscript Title' => $vars['manuscriptTitle'], 'Author(s)' => 'Jane Sample, John Example',
    'Journal' => $vars['journalName'], 'Date Submitted' => 'September 20, 2026', 'Date of Acceptance' => 'November 25, 2026',
];

file_put_contents($out, (new LetterRenderer())->render([
    'settings' => $s, 'vars' => $vars, 'flags' => [], 'signaturePath' => "$tmp/sig.png", 'logoPath' => null, 'watermark' => 'SAMPLE',
    'verificationUrl' => $vars['verificationUrl'], 'bodyTemplate' => $s['letterBody'], 'tempDir' => "$tmp/mpdf", 'details' => $details,
]));
echo "Wrote $out\n";
