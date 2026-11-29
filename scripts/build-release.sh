#!/usr/bin/env bash
# Builds dist/acceptanceLetter-<version>.tar.gz, the file you upload in OJS
# (Settings > Website > Plugins > Upload A New Plugin). The archive's top-level folder
# must be named "acceptanceLetter", which OJS requires to match the plugin's directory.
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="$(sed -n 's:.*<release>\(.*\)</release>.*:\1:p' version.xml | head -n1 | sed 's/\.0$//')"
[ -n "$VERSION" ] || { echo "Cannot read <release> from version.xml" >&2; exit 1; }

OUT="dist/acceptanceLetter-${VERSION}.tar.gz"
mkdir -p dist
tar --transform 's,^,acceptanceLetter/,' -czf "$OUT" \
    AcceptanceLetterPlugin.php version.xml LICENSE README.md \
    classes css js lib locale templates

echo "Built $OUT ($(du -h "$OUT" | cut -f1))"
echo "$VERSION" > dist/VERSION
