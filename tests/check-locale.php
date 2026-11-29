<?php

/**
 * Fails when the code or templates use a translation key that locale/en/locale.po does not define.
 *   php tests/check-locale.php
 */

$root = dirname(__DIR__);
$po = file_get_contents("$root/locale/en/locale.po");
preg_match_all('/^msgid "(plugins\.generic\.acceptanceLetter\.[^"]+)"/m', $po, $m);
$defined = array_flip($m[1]);

$prefix = 'plugins.generic.acceptanceLetter.';
$used = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $path = $file->getPathname();
    if (strpos($path, '/lib/') !== false || strpos($path, '/tests/') !== false || strpos($path, '/.git') !== false) {
        continue;
    }
    if (!preg_match('/\.(php|tpl)$/', $path)) {
        continue;
    }
    preg_match_all('/plugins\.generic\.acceptanceLetter\.[A-Za-z0-9_.]+/', file_get_contents($path), $mm);
    foreach ($mm[0] as $key) {
        if (substr($key, -1) === '.') {
            continue; // dynamic prefix, checked below
        }
        $used[$key] = $path;
    }
}

// Keys built at run time in the handler
$handler = file_get_contents("$root/classes/AcceptanceLetterHandler.php");
if (preg_match('/\$known = \[(.*?)\];/s', $handler, $k)) {
    preg_match_all("/'([A-Za-z]+)'/", $k[1], $names);
    foreach ($names[1] as $n) {
        $used[$prefix . 'notice.' . $n] = 'AcceptanceLetterHandler.php ($known)';
    }
}
foreach (['upload', 'image', 'noPdf'] as $n) {
    $used[$prefix . 'error.' . $n] = 'AcceptanceLetterHandler.php (error codes)';
}

$missing = array_diff_key($used, $defined);
foreach ($missing as $key => $where) {
    echo "MISSING  $key   (used in " . str_replace($root . '/', '', $where) . ")\n";
}
$unused = array_diff_key($defined, $used);
foreach (array_keys($unused) as $key) {
    echo "unused   $key\n";
}
echo count($used) . " keys used, " . count($defined) . " defined, " . count($missing) . " missing\n";
exit($missing ? 1 : 0);
