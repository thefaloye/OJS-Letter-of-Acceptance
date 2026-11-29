<?php

/**
 * Minimal PSR-4 autoloader for the bundled mpdf/qrcode package (LGPL, see lib/mpdf-qrcode/LICENSE).
 * OJS ships mPDF but not its optional QR add-on, which mPDF needs for the verification QR code.
 * It is registered only when the class is not already provided by OJS.
 */
spl_autoload_register(function (string $class): void {
    $prefix = 'Mpdf\\QrCode\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/mpdf-qrcode/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
